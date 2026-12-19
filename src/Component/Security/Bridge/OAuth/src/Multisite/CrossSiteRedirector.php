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

namespace WPPack\Component\Security\Bridge\OAuth\Multisite;

use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Component\Site\SiteRepositoryInterface;
use WPPack\Component\Transient\SiteTransientManager;

/**
 * Completes a login on the site where it started, when the IdP callback
 * arrived at another one (the main site).
 *
 * Tokens are kept for the network, since the main site issues them and the
 * other site verifies them, and they carry the browser binding of the
 * login: only the browser that started it can use the token.
 */
final class CrossSiteRedirector
{
    private const TOKEN_TTL = 120;
    private const TRANSIENT_PREFIX = '_wppack_oauth_xsite_';

    /**
     * @param list<string> $allowedHosts
     */
    public function __construct(
        private readonly BlogContextInterface $blogContext,
        private readonly SiteRepositoryInterface $siteRepository,
        private readonly SiteTransientManager $transientManager,
        private readonly array $allowedHosts = [],
        private readonly string $verifyPath = '/oauth/verify',
        private readonly BrowserBinding $browserBinding = new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME),
    ) {}

    public function needsRedirect(string $targetUrl): bool
    {
        $targetHost = parse_url($targetUrl, \PHP_URL_HOST);

        if ($targetHost === null || $targetHost === false) {
            return false;
        }

        $currentHost = parse_url(site_url(), \PHP_URL_HOST);

        if ($currentHost === null) {
            return false;
        }

        return $targetHost !== $currentHost;
    }

    /**
     * Generate HMAC-signed one-time token, store in transient, output auto-submit form.
     *
     * @param string                                                 $browserBinding The binding hash of the login's state
     * @param array{subject: string, claims: array<string, mixed>}|null $link           For a link, what to link to the user once the
     *                                                                                  browser that started it presents the token
     *
     * @return never
     */
    public function redirect(string $targetUrl, int $userId, string $returnTo, string $browserBinding, ?array $link = null): never
    {
        $targetHost = parse_url($targetUrl, \PHP_URL_HOST);

        if ($targetHost === null || $targetHost === false) {
            throw new \RuntimeException('Invalid target URL for cross-site redirect.');
        }

        if (!$this->isHostAllowed($targetHost)) {
            throw new \RuntimeException(\sprintf('Host "%s" is not allowed for cross-site redirect.', $targetHost));
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $timestamp = time();

        $hmac = wp_hash(self::payload($userId, $timestamp, $browserBinding, $token, $link));

        $this->transientManager->set(
            self::TRANSIENT_PREFIX . hash('sha256', $token),
            [
                'user_id' => $userId,
                'hmac' => $hmac,
                'created_at' => $timestamp,
                'browser_binding' => $browserBinding,
                'link' => $link,
            ],
            self::TOKEN_TTL,
        );

        do_action('wppack_oauth_cross_site_redirect', $targetUrl);

        $verifyUrl = $this->resolveVerifyUrl($targetUrl);

        echo $this->buildAutoSubmitForm($verifyUrl, $token, $returnTo);

        exit;
    }

    /**
     * Verify a cross-site token. One-time use (deleted when read).
     *
     * @param Request $request The request presenting it: it must come from
     *                         the browser that started the login
     *
     * @return int|null User ID or null if invalid
     */
    public function verifyToken(string $token, Request $request): ?int
    {
        return $this->verify($token, $request)?->userId;
    }

    /**
     * Verify a cross-site token, as verifyToken() does, and return what it
     * carries: the user, and for a link what to link to them.
     *
     * @param Request $request The request presenting it: it must come from
     *                         the browser that started the login
     */
    public function verify(string $token, Request $request): ?CrossSiteLogin
    {
        $key = self::TRANSIENT_PREFIX . hash('sha256', $token);
        $data = $this->transientManager->get($key);

        // Of two requests presenting it at the same time, only the one that
        // deleted it goes on
        if (!\is_array($data) || !$this->transientManager->delete($key)) {
            return null;
        }

        $userId = (int) ($data['user_id'] ?? 0);
        $storedHmac = (string) ($data['hmac'] ?? '');
        $createdAt = (int) ($data['created_at'] ?? 0);
        $browserBinding = (string) ($data['browser_binding'] ?? '');
        $link = self::link($data['link'] ?? null);

        // Check expiry
        if ((time() - $createdAt) > self::TOKEN_TTL) {
            return null;
        }

        // Verify HMAC
        $expectedHmac = wp_hash(self::payload($userId, $createdAt, $browserBinding, $token, $link));

        if (!hash_equals($expectedHmac, $storedHmac)) {
            return null;
        }

        // No binding: a login on a site that is not HTTPS (OAuthEntryPoint).
        // A link always has one (OAuthAuthenticator)
        if (($browserBinding !== '' || $link !== null) && !$this->browserBinding->matches($request, $browserBinding)) {
            return null;
        }

        if ($userId <= 0) {
            return null;
        }

        return new CrossSiteLogin($userId, $link['subject'] ?? null, $link['claims'] ?? []);
    }

    /**
     * @param array{subject: string, claims: array<string, mixed>}|null $link
     */
    private static function payload(int $userId, int $createdAt, string $browserBinding, string $token, ?array $link): string
    {
        $payload = $userId . '|' . $createdAt . '|' . $browserBinding . '|' . $token;

        return $link !== null ? $payload . '|' . (string) json_encode($link) : $payload;
    }

    /**
     * @return array{subject: string, claims: array<string, mixed>}|null
     */
    private static function link(mixed $link): ?array
    {
        if (!\is_array($link) || !\is_string($link['subject'] ?? null) || $link['subject'] === '' || !\is_array($link['claims'] ?? null)) {
            return null;
        }

        /** @var array<string, mixed> $claims */
        $claims = $link['claims'];

        return ['subject' => $link['subject'], 'claims' => $claims];
    }

    /**
     * Whether the URL is on a host of the network (or an allowed host).
     */
    public function isNetworkUrl(string $url): bool
    {
        $host = parse_url($url, \PHP_URL_HOST);

        return \is_string($host) && $this->isHostAllowed($host);
    }

    public function resolveBlogId(string $url): ?int
    {
        if (!$this->blogContext->isMultisite()) {
            return null;
        }

        $host = parse_url($url, \PHP_URL_HOST);
        $path = parse_url($url, \PHP_URL_PATH) ?: '/';

        if ($host === null || $host === false) {
            return null;
        }

        $site = $this->siteRepository->findByUrl($host, $path);

        return $site !== null ? (int) $site->blog_id : null;
    }

    private function isHostAllowed(string $host): bool
    {
        if (in_array($host, $this->allowedHosts, true)) {
            return true;
        }

        if ($this->blogContext->isMultisite()) {
            $domains = $this->siteRepository->getAllDomains();

            if (in_array($host, $domains, true)) {
                return true;
            }
        }

        return false;
    }

    private function resolveVerifyUrl(string $targetUrl): string
    {
        $parsed = parse_url($targetUrl);
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';

        // http only on a network that is not HTTPS: never downgrade a POST
        // from an HTTPS site
        $scheme = ($parsed['scheme'] ?? '') === 'http' && !is_ssl() ? 'http' : 'https';

        return $scheme . '://' . $host . $port . $this->verifyPath;
    }

    private function buildAutoSubmitForm(string $actionUrl, string $token, string $returnTo): string
    {
        $escapedUrl = htmlspecialchars($actionUrl, \ENT_QUOTES, 'UTF-8');
        $escapedToken = htmlspecialchars($token, \ENT_QUOTES, 'UTF-8');
        $escapedReturnTo = htmlspecialchars($returnTo, \ENT_QUOTES, 'UTF-8');

        return <<<HTML
            <!DOCTYPE html>
            <html>
            <head><title>Redirecting...</title></head>
            <body>
            <form id="oauth-redirect" method="POST" action="{$escapedUrl}">
            <input type="hidden" name="_wppack_oauth_token" value="{$escapedToken}" />
            <input type="hidden" name="returnTo" value="{$escapedReturnTo}" />
            <noscript><button type="submit">Continue</button></noscript>
            </form>
            <script>document.getElementById('oauth-redirect').submit();</script>
            </body>
            </html>
            HTML;
    }
}
