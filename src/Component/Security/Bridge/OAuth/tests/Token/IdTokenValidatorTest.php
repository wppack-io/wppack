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

namespace WPPack\Component\Security\Bridge\OAuth\Tests\Token;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Security\Bridge\OAuth\Token\IdTokenValidator;

#[CoversClass(IdTokenValidator::class)]
final class IdTokenValidatorTest extends TestCase
{
    private IdTokenValidator $validator;
    private \OpenSSLAsymmetricKey $privateKey;

    /** @var array<string, mixed> */
    private array $jwks;

    private string $kid = 'test-key-1';
    private string $issuer = 'https://idp.example.com';
    private string $clientId = 'test-client-id';
    private string $nonce = 'test-nonce-abc';

    protected function setUp(): void
    {
        if (!class_exists(JWT::class)) {
            self::markTestSkipped('firebase/php-jwt is not installed.');
        }

        $this->validator = new IdTokenValidator();

        $resource = openssl_pkey_new([
            'digest_alg' => 'sha256',
            'private_key_bits' => 2048,
            'private_key_type' => \OPENSSL_KEYTYPE_RSA,
        ]);
        \assert($resource instanceof \OpenSSLAsymmetricKey);
        $this->privateKey = $resource;

        $details = openssl_pkey_get_details($this->privateKey);
        \assert(\is_array($details));

        $this->jwks = [
            [
                'kty' => 'RSA',
                'kid' => $this->kid,
                'use' => 'sig',
                'alg' => 'RS256',
                'n' => rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '='),
                'e' => rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '='),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createIdToken(array $overrides = []): string
    {
        $payload = array_merge([
            'iss' => $this->issuer,
            'aud' => $this->clientId,
            'sub' => 'user-123',
            'exp' => time() + 3600,
            'iat' => time() - 10,
            'nonce' => $this->nonce,
        ], $overrides);

        return JWT::encode($payload, $this->privateKey, 'RS256', $this->kid);
    }

    #[Test]
    public function validTokenReturnsDecodedClaims(): void
    {
        $token = $this->createIdToken();

        $claims = $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );

        self::assertSame($this->issuer, $claims['iss']);
        self::assertSame($this->clientId, $claims['aud']);
        self::assertSame('user-123', $claims['sub']);
        self::assertSame($this->nonce, $claims['nonce']);
    }

    #[Test]
    public function aKeyWithoutAlgIsAnRs256Key(): void
    {
        // Microsoft's JWKS keys carry no "alg"
        $jwks = $this->jwks;
        unset($jwks[0]['alg']);

        $claims = $this->validator->validate($this->createIdToken(), $this->nonce, $this->clientId, $this->issuer, $jwks);

        self::assertSame('user-123', $claims['sub']);
    }

    #[Test]
    public function aMultiTenantIssuerTakesTheTokensTenant(): void
    {
        $tenant = '72f988bf-86f1-41af-91ab-2d7cd011db47';
        $template = 'https://login.microsoftonline.com/{tenantid}/v2.0';
        $token = $this->createIdToken(['iss' => 'https://login.microsoftonline.com/' . $tenant . '/v2.0', 'tid' => $tenant]);

        $claims = $this->validator->validate($token, $this->nonce, $this->clientId, $template, $this->jwks);

        self::assertSame($tenant, $claims['tid']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrongTenantProvider(): iterable
    {
        $tenant = '72f988bf-86f1-41af-91ab-2d7cd011db47';
        $iss = 'https://login.microsoftonline.com/' . $tenant . '/v2.0';

        yield 'no tid' => [['iss' => $iss]];
        yield 'another tid' => [['iss' => $iss, 'tid' => '00000000-0000-0000-0000-000000000001']];
        yield 'a tid that is not a GUID' => [['iss' => 'https://login.microsoftonline.com/x/v2.0', 'tid' => 'x']];
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[Test]
    #[DataProvider('wrongTenantProvider')]
    public function aMultiTenantIssuerMustMatchTheTokensTenant(array $claims): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('issuer validation failed');

        $this->validator->validate(
            $this->createIdToken($claims),
            $this->nonce,
            $this->clientId,
            'https://login.microsoftonline.com/{tenantid}/v2.0',
            $this->jwks,
        );
    }

    #[Test]
    public function expiredTokenThrowsException(): void
    {
        $token = $this->createIdToken(['exp' => time() - 3600]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ID token validation failed.');

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function wrongNonceThrowsException(): void
    {
        $token = $this->createIdToken();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('nonce validation failed');

        $this->validator->validate(
            $token,
            'wrong-nonce',
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function wrongIssuerThrowsException(): void
    {
        $token = $this->createIdToken();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('issuer validation failed');

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            'https://wrong-issuer.example.com',
            $this->jwks,
        );
    }

    #[Test]
    public function wrongAudienceThrowsException(): void
    {
        $token = $this->createIdToken();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('audience validation failed');

        $this->validator->validate(
            $token,
            $this->nonce,
            'wrong-client-id',
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function missingNonceThrowsException(): void
    {
        $payload = [
            'iss' => $this->issuer,
            'aud' => $this->clientId,
            'sub' => 'user-123',
            'exp' => time() + 3600,
            'iat' => time() - 10,
        ];
        $token = JWT::encode($payload, $this->privateKey, 'RS256', $this->kid);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('nonce validation failed');

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function iatInFarFutureThrowsException(): void
    {
        $token = $this->createIdToken(['iat' => time() + 600]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ID token validation failed.');

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function arrayAudienceWithMatchingClientId(): void
    {
        $token = $this->createIdToken([
            'aud' => [$this->clientId, 'other-client'],
        ]);

        $claims = $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );

        self::assertSame([$this->clientId, 'other-client'], $claims['aud']);
    }

    #[Test]
    public function azpValidationWithMultipleAudiences(): void
    {
        $token = $this->createIdToken([
            'aud' => [$this->clientId, 'other-client'],
            'azp' => $this->clientId,
        ]);

        $claims = $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );

        self::assertSame($this->clientId, $claims['azp']);
    }

    #[Test]
    public function azpMismatchWithMultipleAudiencesThrowsException(): void
    {
        $token = $this->createIdToken([
            'aud' => [$this->clientId, 'other-client'],
            'azp' => 'other-client',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('authorized party validation failed');

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function invalidJwkThrowsException(): void
    {
        $token = $this->createIdToken();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ID token validation failed.');

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            [['kty' => 'RSA', 'kid' => 'wrong-key', 'n' => 'invalid', 'e' => 'AQAB']],
        );
    }

    #[Test]
    public function missingIssuerThrowsException(): void
    {
        $payload = [
            'aud' => $this->clientId,
            'sub' => 'user-123',
            'exp' => time() + 3600,
            'iat' => time() - 10,
            'nonce' => $this->nonce,
        ];
        $token = JWT::encode($payload, $this->privateKey, 'RS256', $this->kid);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('issuer validation failed');

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function missingAudienceThrowsException(): void
    {
        $payload = [
            'iss' => $this->issuer,
            'sub' => 'user-123',
            'exp' => time() + 3600,
            'iat' => time() - 10,
            'nonce' => $this->nonce,
        ];
        $token = JWT::encode($payload, $this->privateKey, 'RS256', $this->kid);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('missing the "aud" claim');

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function missingExpirationThrowsException(): void
    {
        $payload = [
            'iss' => $this->issuer,
            'aud' => $this->clientId,
            'sub' => 'user-123',
            'iat' => time() - 10,
            'nonce' => $this->nonce,
        ];
        $token = JWT::encode($payload, $this->privateKey, 'RS256', $this->kid);

        // JWT library also validates exp, so it may throw before our validation
        $this->expectException(\RuntimeException::class);

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function missingIssuedAtThrowsException(): void
    {
        $payload = [
            'iss' => $this->issuer,
            'aud' => $this->clientId,
            'sub' => 'user-123',
            'exp' => time() + 3600,
            'nonce' => $this->nonce,
        ];
        $token = JWT::encode($payload, $this->privateKey, 'RS256', $this->kid);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('missing the "iat" claim');

        $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function azpWithSingleAudienceIsAccepted(): void
    {
        // When azp is present but aud is a single value, azp validation is skipped
        $token = $this->createIdToken([
            'azp' => 'other-client',
        ]);

        $claims = $this->validator->validate(
            $token,
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );

        self::assertSame('other-client', $claims['azp']);
    }

    #[Test]
    public function completelyInvalidTokenThrowsException(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ID token validation failed.');

        $this->validator->validate(
            'completely-invalid-token',
            $this->nonce,
            $this->clientId,
            $this->issuer,
            $this->jwks,
        );
    }

    #[Test]
    public function expiredTokenCaughtByOwnValidation(): void
    {
        // Set JWT leeway high enough so the library doesn't throw,
        // allowing our own validateExpiration to catch it
        $originalLeeway = JWT::$leeway;
        JWT::$leeway = 999999;

        try {
            $token = $this->createIdToken(['exp' => time() - 10]);

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('ID token has expired.');

            $this->validator->validate(
                $token,
                $this->nonce,
                $this->clientId,
                $this->issuer,
                $this->jwks,
            );
        } finally {
            JWT::$leeway = $originalLeeway;
        }
    }

    #[Test]
    public function iatInFutureCaughtByOwnValidation(): void
    {
        // Set JWT leeway high enough so the library doesn't throw for iat in the future,
        // but our own IAT_LEEWAY_SECONDS (300) will still catch it
        $originalLeeway = JWT::$leeway;
        JWT::$leeway = 999999;

        try {
            // iat 600 seconds in the future exceeds our IAT_LEEWAY_SECONDS of 300
            $token = $this->createIdToken(['iat' => time() + 600]);

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('"iat" claim is in the future');

            $this->validator->validate(
                $token,
                $this->nonce,
                $this->clientId,
                $this->issuer,
                $this->jwks,
            );
        } finally {
            JWT::$leeway = $originalLeeway;
        }
    }
}
