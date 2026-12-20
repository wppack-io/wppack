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

namespace WPPack\Plugin\PasskeyLoginPlugin\Profile;

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Plugin\PasskeyLoginPlugin\Configuration\PasskeyLoginConfiguration;

final class PasskeyProfileSection
{
    private string $pluginFile;

    public function __construct(
        private readonly PasskeyLoginConfiguration $config,
    ) {}

    public function setPluginFile(string $pluginFile): void
    {
        $this->pluginFile = $pluginFile;
    }

    /**
     * admin_enqueue_scripts (before the page body): the page's hook suffix is
     * the hook's first argument.
     */
    #[AsEventListener(event: 'admin_enqueue_scripts')]
    public function enqueueOnProfilePage(WordPressEvent $event): void
    {
        $hookSuffix = $event->args[0] ?? null;

        // Passkeys off: their REST routes are not registered either
        if (!$this->config->enabled) {
            return;
        }

        if ($hookSuffix !== 'profile.php' && $hookSuffix !== 'user-edit.php') {
            return;
        }

        $buildDir = \dirname($this->pluginFile) . '/build/scripts/profile';
        $assetFile = $buildDir . '/index.min.asset.php';

        if (!file_exists($assetFile)) {
            return;
        }

        /** @var array{dependencies: list<non-empty-string>, version: string} $asset */
        $asset = require $assetFile;
        $suffix = \defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min';

        wp_enqueue_script(
            'wppack-passkey-login-profile',
            plugins_url('build/scripts/profile/index' . $suffix . '.js', $this->pluginFile),
            $asset['dependencies'],
            $asset['version'],
            true,
        );

        wp_enqueue_style(
            'wppack-passkey-login-profile',
            plugins_url('build/styles/profile/style' . $suffix . '.css', $this->pluginFile),
            ['wp-components'],
            $asset['version'],
        );
        wp_style_add_data('wppack-passkey-login-profile', 'rtl', 'replace');
        wp_style_add_data('wppack-passkey-login-profile', 'suffix', $suffix);

        wp_set_script_translations(
            'wppack-passkey-login-profile',
            'wppack-passkey-login',
            \dirname($this->pluginFile) . '/languages',
        );
    }

    /**
     * Rendered inside the profile form, then moved after it by the script.
     * The user (WP_User) is the hook's first argument.
     */
    #[AsEventListener(event: 'show_user_profile')]
    #[AsEventListener(event: 'edit_user_profile')]
    public function render(WordPressEvent $event): void
    {
        $user = $event->args[0] ?? null;

        if (!$this->config->enabled || !$user instanceof \WP_User) {
            return;
        }

        if (get_current_user_id() !== $user->ID && !current_user_can('manage_options')) {
            return;
        }

        wp_localize_script('wppack-passkey-login-profile', 'wppPasskeyProfile', [
            'restUrl' => rest_url('wppack/v1/passkey'),
            'nonce' => wp_create_nonce('wp_rest'),
            'userId' => $user->ID,
            'maxCredentials' => $this->config->maxCredentialsPerUser,
        ]);

        // Output inside the form; JS will relocate after the form within #wpbody-content
        echo '<div id="wppack-passkey-profile-wrapper" style="display:none">';
        echo '<h2>' . esc_html__('Passkeys', 'wppack-passkey-login') . '</h2>';
        echo '<div id="wppack-passkey-profile"></div>';
        echo '</div>';
    }
}
