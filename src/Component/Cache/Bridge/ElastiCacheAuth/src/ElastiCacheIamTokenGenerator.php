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

namespace WPPack\Component\Cache\Bridge\ElastiCacheAuth;

use AsyncAws\Core\Configuration;
use AsyncAws\Core\Credentials\ChainProvider;
use AsyncAws\Core\Credentials\CredentialProvider;
use AsyncAws\Core\Request;
use AsyncAws\Core\RequestContext;
use AsyncAws\Core\Signer\SignerV4;
use AsyncAws\Core\Stream\StringStream;

final class ElastiCacheIamTokenGenerator
{
    private SignerV4 $signer;
    private CredentialProvider $credentialProvider;

    public function __construct(
        private readonly string $region,
        private readonly string $userId,
        ?CredentialProvider $credentialProvider = null,
    ) {
        $this->signer = new SignerV4('elasticache', $region);
        $this->credentialProvider = $credentialProvider ?? ChainProvider::createDefaultChain();
    }

    /**
     * Generate a short-lived IAM auth token.
     *
     * @param string $cacheName  The ID of the replication group or the name of the serverless cache, not its endpoint
     * @param bool   $serverless Whether it is a serverless cache; ElastiCache refuses a token that says the wrong one
     */
    public function generateToken(string $cacheName, bool $serverless = false): string
    {
        $credentials = $this->credentialProvider->getCredentials(
            Configuration::create(['region' => $this->region]),
        );

        if ($credentials === null) {
            throw new \RuntimeException('Unable to resolve AWS credentials for ElastiCache IAM authentication.');
        }

        // Build presign request
        // ElastiCache IAM token = presigned URL for "Action=connect&User=<userId>"
        $request = new Request('GET', '/', [], [], StringStream::create(''));
        $request->setEndpoint('http://' . strtolower($cacheName));
        $request->setQueryAttribute('Action', 'connect');
        $request->setQueryAttribute('User', $this->userId);
        if ($serverless) {
            $request->setQueryAttribute('ResourceType', 'ServerlessCache');
        }

        $context = new RequestContext([
            'expirationDate' => new \DateTimeImmutable('+15 minutes'),
        ]);

        $this->signer->presign($request, $credentials, $context);

        // Token = signed URL without "http://" prefix
        $endpoint = $request->getEndpoint();

        return str_replace('http://', '', $endpoint);
    }

    /**
     * Create a credential_provider closure for use with WPPACK_CACHE_OPTIONS.
     *
     * @return \Closure(): array{string, string} the user and their token
     */
    public function createProvider(string $cacheName, bool $serverless = false): \Closure
    {
        return fn(): array => [$this->userId, $this->generateToken($cacheName, $serverless)];
    }
}
