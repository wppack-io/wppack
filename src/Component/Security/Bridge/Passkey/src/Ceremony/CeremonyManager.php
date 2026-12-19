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

namespace WPPack\Component\Security\Bridge\Passkey\Ceremony;

use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;
use WPPack\Component\Security\Bridge\Passkey\Configuration\PasskeyConfiguration;
use WPPack\Component\Security\Bridge\Passkey\Storage\CredentialRepositoryInterface;
use WPPack\Component\Security\Bridge\Passkey\Storage\PasskeyCredential;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Component\Transient\TransientManager;

final class CeremonyManager
{
    private const CHALLENGE_PREFIX = 'wppack_passkey_challenge_';
    private const CHALLENGE_TTL = 300;

    public function __construct(
        private readonly PasskeyConfiguration $config,
        private readonly CredentialRepositoryInterface $repository,
        private readonly TransientManager $transients,
        private readonly ?BlogContextInterface $blogContext = null,
    ) {}

    /**
     * Create registration options for a logged-in user.
     *
     * @return array{options: PublicKeyCredentialCreationOptions, challengeKey: string}
     */
    public function createRegistrationOptions(\WP_User $user): array
    {
        $rpEntity = PublicKeyCredentialRpEntity::create(
            name: $this->config->rpName ?: get_bloginfo('name'),
            id: $this->config->rpId ?: $this->extractDomain(),
        );

        $userEntity = PublicKeyCredentialUserEntity::create(
            name: $user->user_login,
            id: (string) $user->ID,
            displayName: $user->display_name,
        );

        $existingCredentials = $this->repository->findByUserId($user->ID);
        $excludeCredentials = array_map(
            static fn(PasskeyCredential $c): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create(
                type: PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                id: base64_decode(strtr($c->credentialId, '-_', '+/')),
                transports: $c->transports,
            ),
            $existingCredentials,
        );

        $authenticatorSelection = AuthenticatorSelectionCriteria::create(
            authenticatorAttachment: $this->config->authenticatorAttachment !== '' ? $this->config->authenticatorAttachment : null,
            residentKey: $this->config->residentKey,
            userVerification: $this->config->userVerification,
        );

        $pubKeyCredParams = array_map(
            static fn(int $alg): PublicKeyCredentialParameters => PublicKeyCredentialParameters::create(
                type: PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                alg: $alg,
            ),
            $this->config->algorithms ?: [-7, -257],
        );

        $options = PublicKeyCredentialCreationOptions::create(
            rp: $rpEntity,
            user: $userEntity,
            challenge: random_bytes(32),
            pubKeyCredParams: $pubKeyCredParams,
            authenticatorSelection: $authenticatorSelection,
            attestation: $this->config->attestation,
            excludeCredentials: $excludeCredentials,
            timeout: $this->config->timeout > 0 ? $this->config->timeout : null,
        );

        $serializer = $this->createSerializer();
        $challengeKey = self::CHALLENGE_PREFIX . bin2hex(random_bytes(16));
        $this->transients->set($challengeKey, [
            'options' => $serializer->serialize($options, 'json'),
            'optionsClass' => PublicKeyCredentialCreationOptions::class,
            'userId' => $user->ID,
            'type' => 'registration',
        ], self::CHALLENGE_TTL);

        return ['options' => $options, 'challengeKey' => $challengeKey];
    }

    /**
     * Create authentication options (for login).
     *
     * @return array{options: PublicKeyCredentialRequestOptions, challengeKey: string}
     */
    public function createAuthenticationOptions(): array
    {
        $options = PublicKeyCredentialRequestOptions::create(
            challenge: random_bytes(32),
            rpId: $this->config->rpId ?: $this->extractDomain(),
            userVerification: $this->config->userVerification,
            timeout: $this->config->timeout > 0 ? $this->config->timeout : null,
        );

        $serializer = $this->createSerializer();
        $challengeKey = self::CHALLENGE_PREFIX . bin2hex(random_bytes(16));
        $this->transients->set($challengeKey, [
            'options' => $serializer->serialize($options, 'json'),
            'optionsClass' => PublicKeyCredentialRequestOptions::class,
            'type' => 'authentication',
        ], self::CHALLENGE_TTL);

        return ['options' => $options, 'challengeKey' => $challengeKey];
    }

    /**
     * The ceremony steps for $rpId. Only a localhost RP ID accepts an http
     * origin, as browsers treat localhost as a secure context: for any other
     * host, an http origin is refused.
     */
    public function createCeremonyStepManagerFactory(string $rpId): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory();

        if (self::isLocalhost($rpId)) {
            $factory->setSecuredRelyingPartyId([$rpId]);
        }

        return $factory;
    }

    public static function isLocalhost(string $rpId): bool
    {
        return $rpId === 'localhost' || str_ends_with($rpId, '.localhost');
    }

    /**
     * Retrieve and consume stored ceremony data by key.
     *
     * @return array{options: string, optionsClass: class-string, userId?: int, type: string}|null
     */
    public function consumeChallenge(string $challengeKey): ?array
    {
        $data = $this->transients->get($challengeKey);
        if (!\is_array($data)) {
            return null;
        }

        // Only the request that deletes the challenge uses it: two requests
        // with the same challenge could both have read it
        if (!$this->transients->delete($challengeKey)) {
            return null;
        }

        $options = $data['options'] ?? null;
        $optionsClass = $data['optionsClass'] ?? null;
        $type = $data['type'] ?? null;

        if (!\is_string($options) || !\is_string($optionsClass) || !\class_exists($optionsClass) || !\is_string($type)) {
            return null;
        }

        $result = ['options' => $options, 'optionsClass' => $optionsClass, 'type' => $type];

        if (isset($data['userId']) && \is_int($data['userId'])) {
            $result['userId'] = $data['userId'];
        }

        return $result;
    }

    /**
     * Deserialize stored ceremony options from JSON.
     */
    public function deserializeOptions(string $json, string $class): object
    {
        return $this->createSerializer()->deserialize($json, $class, 'json');
    }

    private function createSerializer(): \Symfony\Component\Serializer\SerializerInterface
    {
        return (new WebauthnSerializerFactory(AttestationStatementSupportManager::create()))->create();
    }

    private function extractDomain(): string
    {
        $blogId = ($this->blogContext !== null && $this->blogContext->isMultisite())
            ? $this->blogContext->getMainSiteId()
            : null;

        return parse_url(get_home_url($blogId), PHP_URL_HOST) ?: 'localhost';
    }

}
