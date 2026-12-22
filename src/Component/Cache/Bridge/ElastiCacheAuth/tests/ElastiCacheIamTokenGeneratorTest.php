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

namespace WPPack\Component\Cache\Bridge\ElastiCacheAuth\Tests;

use AsyncAws\Core\Credentials\Credentials;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Cache\Bridge\ElastiCacheAuth\ElastiCacheIamTokenGenerator;

final class ElastiCacheIamTokenGeneratorTest extends TestCase
{
    #[Test]
    public function generateTokenReturnsSignedUrl(): void
    {
        $credentials = new Credentials('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
        $generator = new ElastiCacheIamTokenGenerator(
            region: 'ap-northeast-1',
            userId: 'my-iam-user',
            credentialProvider: $credentials,
        );

        $token = $generator->generateToken('My-Cluster');

        // The cache's name in lower case, without the http:// prefix
        self::assertStringStartsWith('my-cluster/?', $token);

        // ElastiCache refuses it for a replication group
        self::assertStringNotContainsString('ResourceType', $token);
        self::assertStringContainsString('&ResourceType=ServerlessCache&', $generator->generateToken('my-cache', true));

        // Only the host is signed
        self::assertStringContainsString('X-Amz-SignedHeaders=host&', $token);

        // Token must contain the connect action
        self::assertStringContainsString('Action=connect', $token);

        // Token must contain the user
        self::assertStringContainsString('User=my-iam-user', $token);

        // Token must contain SigV4 signature
        self::assertStringContainsString('X-Amz-Signature', $token);

        // Token must have 900 second expiry (15 minutes)
        self::assertStringContainsString('X-Amz-Expires=900', $token);
    }

    #[Test]
    public function createProviderReturnsClosure(): void
    {
        $credentials = new Credentials('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
        $generator = new ElastiCacheIamTokenGenerator(
            region: 'ap-northeast-1',
            userId: 'my-iam-user',
            credentialProvider: $credentials,
        );

        $provider = $generator->createProvider('my-cluster');

        self::assertInstanceOf(\Closure::class, $provider);

        [$user, $token] = $provider();
        self::assertSame('my-iam-user', $user);
        self::assertStringContainsString('X-Amz-Signature', $token);
    }

    #[Test]
    public function throwsWhenCredentialsCannotBeResolved(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to resolve AWS credentials');

        // Expired credentials will return null from getCredentials()
        $expiredCredentials = new Credentials(
            'AKIAIOSFODNN7EXAMPLE',
            'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
            null,
            new \DateTimeImmutable('-1 hour'),
        );

        $generator = new ElastiCacheIamTokenGenerator(
            region: 'ap-northeast-1',
            userId: 'my-iam-user',
            credentialProvider: $expiredCredentials,
        );

        $generator->generateToken('my-cluster');
    }
}
