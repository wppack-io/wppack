<?php

/*
 * This file is part of the WPPack package.
 *
 * (c) Tsuyoshi Tsurushima
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WPPack\Plugin\OAuthLoginPlugin;

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthorizeController;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolver;
use WPPack\Component\User\UserRepositoryInterface;
use WPPack\Plugin\OAuthLoginPlugin\Configuration\OAuthLoginConfiguration;
use WPPack\Plugin\OAuthLoginPlugin\Configuration\ProviderConfiguration;

/**
 * The "Linked accounts" section of the user's own profile: link an OAuth
 * account to the logged-in user, or unlink it.
 *
 * Linking after logging in is how an existing user connects an account that
 * a login does not link by itself (see the provider's link_existing_users).
 *
 * On an SSO-only site, the user's last linked account is their only way
 * in unless the provider's logins link existing users by any email:
 * unlinking it is refused.
 */
final class OAuthAccountLinks
{
    public const UNLINK_ACTION = 'wppack_oauth_unlink';

    /**
     * @param list<ProviderConfiguration> $providers
     */
    public function __construct(
        private readonly array $providers,
        private readonly OAuthLoginConfiguration $config,
        private readonly UserRepositoryInterface $userRepository,
        private readonly Request $request,
        private readonly BrowserBinding $browserBinding = new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME),
    ) {}

    /**
     * wp_logout: a link the user started and left at the IdP must not
     * complete for whoever signs in there next in this browser. Early, as
     * the SAML single logout (priority 5) leaves for the IdP and exits.
     */
    #[AsEventListener(event: 'wp_logout', priority: 1)]
    public function forgetBrowser(): void
    {
        $this->browserBinding->forget();
    }

    /**
     * show_user_profile: the user (WP_User) is the hook's first argument.
     */
    #[AsEventListener(event: 'show_user_profile')]
    public function render(WordPressEvent $event): void
    {
        $user = $event->args[0] ?? null;

        if ($this->providers === [] || !$user instanceof \WP_User) {
            return;
        }

        $returnTo = admin_url('profile.php');
        $rows = '';

        foreach ($this->providers as $provider) {
            $linked = $this->linkedSubject($user, $provider) !== null;

            if ($linked && $this->isOnlyLogin($user, $provider)) {
                $status = esc_html__('Linked', 'wppack-oauth-login');
                $button = \sprintf('<p class="description">%s</p>', esc_html__('You log in with this account, so it cannot be unlinked.', 'wppack-oauth-login'));
            } elseif ($linked) {
                $url = wp_nonce_url(
                    add_query_arg(['action' => self::UNLINK_ACTION, 'provider' => $provider->name], admin_url('admin-post.php')),
                    self::unlinkNonceAction($provider->name),
                );
                $status = esc_html__('Linked', 'wppack-oauth-login');
                $button = \sprintf('<a class="button" href="%s">%s</a>', esc_url($url), esc_html__('Unlink', 'wppack-oauth-login'));
            } elseif (!is_ssl() && $this->returnsCrossSite($provider)) {
                $status = esc_html__('Not linked', 'wppack-oauth-login');
                $button = \sprintf('<p class="description">%s</p>', esc_html__('Linking this account needs an HTTPS site.', 'wppack-oauth-login'));
            } else {
                $url = add_query_arg([
                    'link' => '1',
                    'return_to' => $returnTo,
                    '_wpnonce' => wp_create_nonce(OAuthAuthorizeController::LINK_NONCE_ACTION),
                ], home_url($this->config->getAuthorizePath($provider->name)));
                $status = esc_html__('Not linked', 'wppack-oauth-login');
                $button = \sprintf('<a class="button" href="%s">%s</a>', esc_url($url), esc_html__('Link', 'wppack-oauth-login'));
            }

            $rows .= \sprintf(
                '<tr><th scope="row">%s</th><td>%s %s</td></tr>',
                esc_html($provider->label),
                $status,
                $button,
            );
        }

        printf(
            '<h2>%s</h2><table class="form-table" role="presentation"><tbody>%s</tbody></table>',
            esc_html__('Linked Accounts', 'wppack-oauth-login'),
            $rows,
        );
    }

    /**
     * admin-post.php?action=wppack_oauth_unlink&provider=…: unlink the
     * logged-in user's account of that provider.
     */
    #[AsEventListener(event: 'admin_post_' . self::UNLINK_ACTION)]
    public function unlink(): void
    {
        $name = $this->request->query->getString('provider');
        $provider = $this->provider($name);
        $user = wp_get_current_user();

        if ($provider === null || $user->ID === 0) {
            wp_die(esc_html__('Unknown provider.', 'wppack-oauth-login'), '', ['response' => 400]);
        }

        check_admin_referer(self::unlinkNonceAction($provider->name));

        if ($this->isOnlyLogin($user, $provider)) {
            wp_die(esc_html__('You log in with this account, so it cannot be unlinked.', 'wppack-oauth-login'), '', ['response' => 403]);
        }

        $this->userRepository->deleteMeta($user->ID, OAuthUserResolver::subjectMetaKey($provider->name));

        wp_safe_redirect(add_query_arg('oauth_unlinked', '1', admin_url('profile.php')));

        exit;
    }

    #[AsEventListener(event: 'admin_notices')]
    public function renderNotice(): void
    {
        $notice = match (true) {
            $this->request->query->has('oauth_linked') => ['success', __('The account was linked.', 'wppack-oauth-login')],
            $this->request->query->has('oauth_unlinked') => ['success', __('The account was unlinked.', 'wppack-oauth-login')],
            $this->request->query->has('oauth_link_error') => ['error', __('The account could not be linked. It may be linked to another user, or you may need to unlink another account of this provider first.', 'wppack-oauth-login')],
            default => null,
        };

        if ($notice === null) {
            return;
        }

        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($notice[0]), esc_html($notice[1]));
    }

    /**
     * Whether the user could not log in again without this account: the
     * site is SSO-only, a login of this provider would not surely link them
     * again (verified_email needs a verified-email claim, which many
     * providers never send), and no other provider is linked.
     */
    private function isOnlyLogin(\WP_User $user, ProviderConfiguration $provider): bool
    {
        if (!$this->config->ssoOnly || $provider->linkExistingUsers === ExistingUserLinking::Email) {
            return false;
        }

        foreach ($this->providers as $other) {
            if ($other->name !== $provider->name && $this->linkedSubject($user, $other) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the provider's login comes back with a POST from another
     * origin (Apple's form_post, the main site of a multisite), which brings
     * the binding cookie only on an HTTPS site.
     */
    private function returnsCrossSite(ProviderConfiguration $provider): bool
    {
        if ($provider->type === 'apple') {
            return true;
        }

        return is_multisite()
            && parse_url(get_home_url(get_main_site_id()), \PHP_URL_HOST) !== parse_url(home_url(), \PHP_URL_HOST);
    }

    private function linkedSubject(\WP_User $user, ProviderConfiguration $provider): ?string
    {
        $subject = $this->userRepository->getMeta($user->ID, OAuthUserResolver::subjectMetaKey($provider->name), true);

        return \is_string($subject) && $subject !== '' ? $subject : null;
    }

    private function provider(string $name): ?ProviderConfiguration
    {
        foreach ($this->providers as $provider) {
            if ($provider->name === $name) {
                return $provider;
            }
        }

        return null;
    }

    private static function unlinkNonceAction(string $provider): string
    {
        return self::UNLINK_ACTION . '_' . $provider;
    }
}
