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

namespace WPPack\Component\Security\Tests\Authentication;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;

final class BrowserBindingTest extends TestCase
{
    /** @var array<string, array{value: string, options: array<string, mixed>}> */
    private array $written = [];

    #[Test]
    public function aBrowserWithoutTheCookieGetsOne(): void
    {
        $hash = $this->binding(secure: true)->bind(new Request());

        self::assertArrayHasKey('test_binding', $this->written);
        self::assertSame(hash('sha256', $this->written['test_binding']['value']), $hash);
    }

    #[Test]
    public function onHttpsTheCookieComesBackFromOtherOrigins(): void
    {
        $this->binding(secure: true)->bind(new Request());

        self::assertTrue($this->written['test_binding']['options']['secure']);
        self::assertSame('None', $this->written['test_binding']['options']['samesite']);
        self::assertTrue($this->written['test_binding']['options']['httponly']);
    }

    #[Test]
    public function onHttpTheCookieIsLax(): void
    {
        $this->binding(secure: false)->bind(new Request());

        self::assertFalse($this->written['test_binding']['options']['secure']);
        self::assertSame('Lax', $this->written['test_binding']['options']['samesite']);
    }

    #[Test]
    public function theBrowsersCookieIsReused(): void
    {
        $cookie = str_repeat('ab', 32);
        $binding = $this->binding(secure: true);

        $first = $binding->bind(new Request(cookies: ['test_binding' => $cookie]));
        $second = $binding->bind(new Request());

        self::assertSame([], $this->written);
        self::assertSame(hash('sha256', $cookie), $first);
        self::assertSame($first, $second);
    }

    #[Test]
    public function aCrossSiteBindingNeedsHttps(): void
    {
        self::assertNull($this->binding(secure: false)->bindCrossSite(new Request()));
        self::assertSame([], $this->written);
        self::assertNotNull($this->binding(secure: true)->bindCrossSite(new Request()));
    }

    #[Test]
    public function onlyTheBoundBrowserMatches(): void
    {
        $cookie = str_repeat('ab', 32);
        $binding = $this->binding(secure: true);
        $hash = $binding->bind(new Request(cookies: ['test_binding' => $cookie]));

        self::assertTrue($binding->matches(new Request(cookies: ['test_binding' => $cookie]), $hash));
        self::assertFalse($binding->matches(new Request(cookies: ['test_binding' => str_repeat('cd', 32)]), $hash));
        self::assertFalse($binding->matches(new Request(cookies: ['other_binding' => $cookie]), $hash));
        self::assertFalse($binding->matches(new Request(), $hash));
        self::assertFalse($binding->matches(new Request(cookies: ['test_binding' => $cookie]), null));
        self::assertFalse($binding->matches(new Request(cookies: ['test_binding' => $cookie]), ''));
    }

    #[Test]
    public function aMalformedCookieIsIgnored(): void
    {
        $binding = $this->binding(secure: true);
        $binding->bind(new Request(cookies: ['test_binding' => 'not-a-binding']));

        self::assertArrayHasKey('test_binding', $this->written);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->written['test_binding']['value']);
    }

    #[Test]
    public function aForgottenBrowserGetsANewCookie(): void
    {
        $binding = $this->binding(secure: true);
        $old = $binding->bind(new Request());

        $binding->forget();

        self::assertSame('', $this->written['test_binding']['value']);
        self::assertSame(1, $this->written['test_binding']['options']['expires'], 'expired');
        self::assertNotSame($old, $binding->bind(new Request()), 'what was bound before no longer matches');
    }

    private function binding(bool $secure): BrowserBinding
    {
        return new BrowserBinding('test_binding', function (string $name, string $value, array $options): void {
            $this->written[$name] = ['value' => $value, 'options' => $options];
        }, $secure);
    }
}
