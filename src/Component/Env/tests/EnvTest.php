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

namespace WPPack\Component\Env\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Env\Env;

#[CoversClass(Env::class)]
final class EnvTest extends TestCase
{
    private const NAME = 'WPPACK_ENV_TEST';

    protected function tearDown(): void
    {
        unset($_ENV[self::NAME]);
        putenv(self::NAME);
    }

    #[Test]
    public function settingThatIsNotSetIsNull(): void
    {
        self::assertNull(Env::string(self::NAME));
        self::assertNull(Env::bool(self::NAME));
        self::assertNull(Env::int(self::NAME));
        self::assertNull(Env::json(self::NAME));
        self::assertNull(Env::source(self::NAME));
    }

    #[Test]
    public function readsVariablesOfTheProcess(): void
    {
        putenv(self::NAME . '=process');

        self::assertSame('process', Env::string(self::NAME));
        self::assertSame(Env::VARIABLE, Env::source(self::NAME));
    }

    #[Test]
    public function superglobalComesBeforeTheProcess(): void
    {
        putenv(self::NAME . '=process');
        $_ENV[self::NAME] = 'superglobal';

        self::assertSame('superglobal', Env::string(self::NAME));
    }

    #[Test]
    public function constantComesBeforeTheVariable(): void
    {
        $name = self::constant('constant');
        putenv($name . '=variable');

        try {
            self::assertSame('constant', Env::string($name));
            self::assertSame(Env::CONSTANT, Env::source($name));
        } finally {
            putenv($name);
        }
    }

    #[Test]
    public function emptyStringIsNotSet(): void
    {
        $_ENV[self::NAME] = '';
        self::assertNull(Env::string(self::NAME));
        self::assertNull(Env::bool(self::NAME));
        self::assertNull(Env::source(self::NAME));

        $name = self::constant('');
        putenv($name . '=variable');

        try {
            self::assertSame('variable', Env::string($name));
            self::assertSame(Env::VARIABLE, Env::source($name));
        } finally {
            putenv($name);
        }
    }

    #[Test]
    #[DataProvider('bools')]
    public function readsBools(string $value, bool $expected): void
    {
        $_ENV[self::NAME] = $value;

        self::assertSame($expected, Env::bool(self::NAME));
        self::assertSame($expected, Env::bool(self::constant($value)));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function bools(): iterable
    {
        foreach (['1', 'true', 'TRUE', 'yes', 'on'] as $value) {
            yield $value => [$value, true];
        }

        foreach (['0', 'false', 'no', 'off', 'other'] as $value) {
            yield $value => [$value, false];
        }
    }

    #[Test]
    public function readsConstantsOfTheirType(): void
    {
        self::assertFalse(Env::bool(self::constant(false)));
        self::assertTrue(Env::bool(self::constant(1)));
        self::assertSame(300, Env::int(self::constant(300)));
        self::assertSame('300', Env::string(self::constant(300)));
        self::assertSame(Env::CONSTANT, Env::source(self::constant(false)));
        self::assertNull(Env::string(self::constant(false)));
        self::assertNull(Env::string(self::constant(['a'])));
    }

    #[Test]
    public function textThatIsNoNumberIsNoInt(): void
    {
        $_ENV[self::NAME] = '300';
        self::assertSame(300, Env::int(self::NAME));

        $_ENV[self::NAME] = 'many';
        self::assertNull(Env::int(self::NAME));
    }

    #[Test]
    public function readsArrays(): void
    {
        $_ENV[self::NAME] = '{"timeout":5}';

        self::assertSame(['timeout' => 5], Env::json(self::NAME));
        self::assertSame(['timeout' => 5], Env::json(self::constant('{"timeout":5}')));
        self::assertSame(['timeout' => 5], Env::json(self::constant(['timeout' => 5])));
    }

    #[Test]
    public function warnsOfWhatIsNoArray(): void
    {
        $_ENV[self::NAME] = 'timeout';
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, \E_USER_WARNING);

        try {
            self::assertNull(Env::json(self::NAME));
        } finally {
            restore_error_handler();
        }

        self::assertSame([self::NAME . ' has to be an array, or JSON of one. It is ignored.'], $warnings);
    }

    /**
     * Defines a constant that no other test uses.
     *
     * @param scalar|array<mixed> $value
     */
    private static function constant(int|float|string|bool|array $value): string
    {
        static $count = 0;
        $name = self::NAME . '_CONSTANT_' . ++$count;
        \define($name, $value);

        return $name;
    }

    #[Test]
    public function textFromAConstantThatIsFalseIsReadFromTheVariable(): void
    {
        // define('CACHE_DSN', getenv('CACHE_DSN'))
        $name = self::constant(false);
        $_ENV[$name] = 'variable';

        try {
            self::assertSame('variable', Env::string($name));
            self::assertFalse(Env::bool($name));
        } finally {
            unset($_ENV[$name]);
        }
    }
}
