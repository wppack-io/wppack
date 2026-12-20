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
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;

/**
 * The login page: the SSO button, its errors, and, on an SSO-only site,
 * the redirect to the IdP. Does nothing until SAML is configured.
 */
final class SamlLoginForm
{
    public function __construct(
        private readonly SamlEntryPoint $entryPoint,
        private readonly AuthenticationSession $authSession,
        private readonly Request $request,
        private readonly bool $enabled = true,
        private readonly bool $ssoOnly = false,
    ) {}

    public const LOGIN_ACTION = 'saml_login';

    /**
     * SSO-only: wp-login.php sends the browser to the IdP. Before the other
     * login_init listeners (priority 10), so that ?saml_error shows its
     * error page.
     */
    #[AsEventListener(event: 'login_init', priority: 9)]
    public function redirectToIdp(): void
    {
        if ($this->enabled && $this->ssoOnly) {
            $this->entryPoint->onLoginInit();
        }
    }

    #[AsEventListener(event: 'login_init')]
    public function redirectLoggedInUser(): void
    {
        if (!$this->enabled
            || !$this->authSession->isLoggedIn()
            || !$this->request->isMethod('GET')
            || $this->request->query->has('action')
            || $this->request->query->has('loggedout')
            || $this->request->query->has('interim-login')
            // wp-admin did not accept the session (auth_redirect()): sending
            // the user back would loop; wp-login.php asks them to log in again
            || $this->request->query->has('reauth')
        ) {
            return;
        }

        $redirectTo = $this->request->query->getString('redirect_to');
        $destination = $redirectTo !== ''
            ? wp_validate_redirect($redirectTo, admin_url())
            : admin_url();
        wp_safe_redirect($destination);
        exit;
    }

    /**
     * wp-login.php?action=saml_login: send the browser to the IdP. The
     * AuthnRequest is made here, before any output, so that the browser can
     * be given the cookie that ties the Response to it.
     */
    #[AsEventListener(event: 'login_init')]
    public function startLogin(): void
    {
        if (!$this->enabled || $this->request->query->getString('action') !== self::LOGIN_ACTION) {
            return;
        }

        $redirectTo = $this->request->query->getString('redirect_to');

        $this->entryPoint->start($redirectTo !== '' ? wp_validate_redirect($redirectTo, admin_url()) : admin_url());
    }

    #[AsEventListener(event: 'login_footer')]
    public function renderButton(): void
    {
        if (!$this->enabled) {
            return;
        }

        $redirectTo = $this->request->query->getString('redirect_to');
        $url = esc_url(add_query_arg(
            // add_query_arg() does not encode values
            array_filter(['action' => self::LOGIN_ACTION, 'redirect_to' => $redirectTo !== '' ? rawurlencode($redirectTo) : null]),
            wp_login_url(),
        ));
        $label = esc_html(sprintf(__('Login with %s', 'wppack-saml-login'), 'SSO'));
        $target = $this->request->query->has('interim-login') ? ' target="_blank"' : '';

        $or = esc_html(__('or', 'wppack-saml-login'));
        $separator = $this->ssoOnly ? '' : '<div style="display:flex;align-items:center;gap:8px;padding:16px 0;color:#72777c;"><span style="flex:1;border-top:1px solid #c3c4c7;"></span>' . $or . '<span style="flex:1;border-top:1px solid #c3c4c7;"></span></div>';

        echo <<<HTML
        <div id="wppack-saml-login" style="display:none;clear:both;">
            {$separator}
            <p>
                <a href="{$url}"{$target} style="display:flex;align-items:center;justify-content:center;width:100%;height:36px;box-sizing:border-box;border-radius:4px;background:#fff;color:#1d2327;border:1px solid #ddd;text-decoration:none;font-size:13px;font-weight:500;cursor:pointer;transition:filter .15s;"
                   onmouseover="this.style.filter='brightness(.92)'" onmouseout="this.style.filter=''">{$label}</a>
            </p>
        </div>
        <script>
        (function(){
            var ssoBox=document.getElementById('wppack-saml-login');
            var loginForm=document.getElementById('loginform');
            if(ssoBox&&loginForm){
                loginForm.appendChild(ssoBox);
                ssoBox.style.display='';
            }
            if({$this->ssoOnlyJs()}&&loginForm){
                Array.from(loginForm.children).forEach(function(el){
                    if(el.id!=='wppack-saml-login')el.style.display='none';
                });
            }
        })();
        </script>
        HTML;
    }

    private function ssoOnlyJs(): string
    {
        return $this->ssoOnly ? 'true' : 'false';
    }

    /**
     * wp_login_errors: the errors (WP_Error) are the filter's value.
     */
    #[AsEventListener(event: 'wp_login_errors')]
    public function addSamlError(WordPressEvent $event): void
    {
        $errors = $event->filterValue;

        if ($this->enabled && $errors instanceof \WP_Error && $this->request->query->has('saml_error')) {
            $errors->add('saml_error', 'SAML authentication failed. Please try again.');
        }
    }
}
