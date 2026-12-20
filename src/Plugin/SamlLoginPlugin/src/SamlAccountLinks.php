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

namespace WPPack\Plugin\SamlLoginPlugin;

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;
use WPPack\Component\User\UserRepositoryInterface;

/**
 * The "Single Sign-On" section of the user's own profile: link the SAML
 * account to the logged-in user, or unlink it.
 *
 * Linking after logging in is how an existing user connects a SAML account
 * that a login does not link by itself (see linkExistingUsers).
 *
 * On an SSO-only site whose logins never link existing users, the link is
 * the user's only way in: unlinking it is refused.
 *
 * Does nothing until SAML is configured.
 */
final class SamlAccountLinks
{
    public const LINK_ACTION = 'wppack_saml_link';
    public const UNLINK_ACTION = 'wppack_saml_unlink';

    public function __construct(
        private readonly SamlEntryPoint $entryPoint,
        private readonly UserRepositoryInterface $userRepository,
        private readonly Request $request,
        private readonly bool $linkIsTheOnlyLogin = false,
        private readonly BrowserBinding $browserBinding = new BrowserBinding(SamlEntryPoint::BINDING_COOKIE_NAME),
        private readonly bool $enabled = true,
    ) {}

    /**
     * wp_logout: a link the user started and left at the IdP must not
     * complete for whoever signs in there next in this browser. Early, as
     * the SAML single logout (priority 5) leaves for the IdP and exits.
     */
    #[AsEventListener(event: 'wp_logout', priority: 1)]
    public function forgetBrowser(): void
    {
        if ($this->enabled) {
            $this->browserBinding->forget();
        }
    }

    /**
     * show_user_profile: the user (WP_User) is the hook's first argument.
     */
    #[AsEventListener(event: 'show_user_profile')]
    public function render(WordPressEvent $event): void
    {
        $user = $event->args[0] ?? null;

        if (!$this->enabled || !$user instanceof \WP_User) {
            return;
        }

        $linked = $this->linkedNameId($user) !== null;
        $action = $linked ? self::UNLINK_ACTION : self::LINK_ACTION;
        $url = wp_nonce_url(add_query_arg('action', $action, admin_url('admin-post.php')), $action);
        $control = match (true) {
            $linked && $this->linkIsTheOnlyLogin => \sprintf('<p class="description">%s</p>', esc_html__('You log in with this account, so it cannot be unlinked.', 'wppack-saml-login')),
            // The link is tied to the browser by a Secure cookie
            !$linked && !is_ssl() => \sprintf('<p class="description">%s</p>', esc_html__('Linking a SAML account needs an HTTPS site.', 'wppack-saml-login')),
            default => \sprintf(' <a class="button" href="%s">%s</a>', esc_url($url), $linked ? esc_html__('Unlink', 'wppack-saml-login') : esc_html__('Link', 'wppack-saml-login')),
        };

        printf(
            '<h2>%s</h2><table class="form-table" role="presentation"><tbody><tr><th scope="row">%s</th><td>%s%s</td></tr></tbody></table>',
            esc_html__('Single Sign-On', 'wppack-saml-login'),
            esc_html__('SAML account', 'wppack-saml-login'),
            $linked ? esc_html__('Linked', 'wppack-saml-login') : esc_html__('Not linked', 'wppack-saml-login'),
            $control,
        );
    }

    /**
     * admin-post.php?action=wppack_saml_link: send the logged-in user to the
     * IdP to link the account they sign in with.
     */
    #[AsEventListener(event: 'admin_post_' . self::LINK_ACTION)]
    public function link(): void
    {
        if (!$this->enabled) {
            return;
        }

        check_admin_referer(self::LINK_ACTION);

        $user = wp_get_current_user();

        if ($user->ID === 0) {
            wp_die(esc_html__('You need to log in to link an account.', 'wppack-saml-login'), '', ['response' => 403]);
        }

        if (!is_ssl()) {
            wp_die(esc_html__('Linking a SAML account needs an HTTPS site.', 'wppack-saml-login'), '', ['response' => 400]);
        }

        // The IdP is another host
        wp_redirect($this->entryPoint->getLinkUrl($user, admin_url('profile.php')));

        exit;
    }

    /**
     * admin-post.php?action=wppack_saml_unlink: unlink the logged-in user's
     * SAML account.
     */
    #[AsEventListener(event: 'admin_post_' . self::UNLINK_ACTION)]
    public function unlink(): void
    {
        if (!$this->enabled) {
            return;
        }

        check_admin_referer(self::UNLINK_ACTION);

        $user = wp_get_current_user();

        if ($user->ID === 0) {
            wp_die(esc_html__('You need to log in to unlink an account.', 'wppack-saml-login'), '', ['response' => 403]);
        }

        if ($this->linkIsTheOnlyLogin) {
            wp_die(esc_html__('You log in with this account, so it cannot be unlinked.', 'wppack-saml-login'), '', ['response' => 403]);
        }

        $this->userRepository->deleteMeta($user->ID, SamlUserResolver::NAMEID_META_KEY);

        wp_safe_redirect(add_query_arg('saml_unlinked', '1', admin_url('profile.php')));

        exit;
    }

    #[AsEventListener(event: 'admin_notices')]
    public function renderNotice(): void
    {
        if (!$this->enabled) {
            return;
        }

        $notice = match (true) {
            $this->request->query->has('saml_linked') => ['success', __('The SAML account was linked.', 'wppack-saml-login')],
            $this->request->query->has('saml_unlinked') => ['success', __('The SAML account was unlinked.', 'wppack-saml-login')],
            $this->request->query->has('saml_link_error') => ['error', __('The SAML account could not be linked. It may be linked to another user, or you may need to unlink your current SAML account first.', 'wppack-saml-login')],
            default => null,
        };

        if ($notice === null) {
            return;
        }

        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($notice[0]), esc_html($notice[1]));
    }

    private function linkedNameId(\WP_User $user): ?string
    {
        $nameId = $this->userRepository->getMeta($user->ID, SamlUserResolver::NAMEID_META_KEY, true);

        return \is_string($nameId) && $nameId !== '' ? $nameId : null;
    }
}
