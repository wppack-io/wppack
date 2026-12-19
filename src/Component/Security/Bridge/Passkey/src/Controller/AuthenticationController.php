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

namespace WPPack\Component\Security\Bridge\Passkey\Controller;

use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\TrustPath\EmptyTrustPath;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\Passkey\Ceremony\CeremonyManager;
use WPPack\Component\Security\Bridge\Passkey\Configuration\PasskeyConfiguration;
use WPPack\Component\Security\Bridge\Passkey\Storage\CredentialRepositoryInterface;
use WPPack\Component\Site\BlogContextInterface;

/**
 * REST endpoints for passkey authentication (assertion ceremony).
 *
 * All endpoints are public: unauthenticated users need these to log in.
 */
#[RestRoute(namespace: 'wppack/v1/passkey')]
#[Permission(public: true)]
final class AuthenticationController extends AbstractRestController
{
    /**
     * The second factor of the Two Factor plugin (wordpress.org/plugins/two-factor).
     */
    private const SECOND_FACTOR_CALLBACKS = [
        ['Two_Factor_Core', 'filter_authenticate'],
        ['Two_Factor_Core', 'wp_login'],
    ];

    public function __construct(
        private readonly CeremonyManager $ceremony,
        private readonly CredentialRepositoryInterface $repository,
        private readonly PasskeyConfiguration $config,
        private readonly AuthenticationSession $authenticationSession,
        private readonly LoggerInterface $logger,
        private readonly ?BlogContextInterface $blogContext = null,
    ) {}

    /**
     * Generate authentication options (challenge).
     */
    #[RestRoute(route: '/authenticate/options', methods: HttpMethod::POST)]
    public function options(\WP_REST_Request $request): JsonResponse
    {
        $result = $this->ceremony->createAuthenticationOptions();

        $serializer = $this->createSerializer();
        $json = $serializer->serialize($result['options'], 'json');

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        $decoded['challengeKey'] = $result['challengeKey'];

        return $this->json($decoded);
    }

    /**
     * Verify assertion response and establish a WordPress session.
     */
    #[RestRoute(route: '/authenticate/verify', methods: HttpMethod::POST)]
    public function verify(\WP_REST_Request $request): JsonResponse
    {
        $params = $request->get_json_params();

        $challengeKey = $params['challengeKey'] ?? '';
        $challengeData = $this->ceremony->consumeChallenge($challengeKey);
        if ($challengeData === null || $challengeData['type'] !== 'authentication') {
            return $this->json(['error' => 'Invalid or expired challenge.'], 400);
        }

        /** @var \Webauthn\PublicKeyCredentialRequestOptions $requestOptions */
        $requestOptions = $this->ceremony->deserializeOptions(
            $challengeData['options'],
            $challengeData['optionsClass'],
        );

        try {
            $serializer = $this->createSerializer();
            $credential = $serializer->deserialize(
                json_encode($params, \JSON_THROW_ON_ERROR),
                PublicKeyCredential::class,
                'json',
            );

            $response = $credential->response;
            if (!$response instanceof AuthenticatorAssertionResponse) {
                return $this->json(['error' => 'Invalid assertion response.'], 400);
            }

            $rawId = $credential->rawId;
            $credentialIdB64 = rtrim(strtr(base64_encode($rawId), '+/', '-_'), '=');
            $stored = $this->repository->findByCredentialId($credentialIdB64);

            if ($stored === null) {
                return $this->json(['error' => 'Unknown credential.'], 400);
            }

            $credentialRecord = CredentialRecord::create(
                publicKeyCredentialId: $rawId,
                type: PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                transports: $stored->transports,
                attestationType: 'none',
                trustPath: EmptyTrustPath::create(),
                aaguid: Uuid::fromString($stored->aaguid),
                credentialPublicKey: base64_decode($stored->publicKey),
                userHandle: (string) $stored->userId,
                counter: $stored->counter,
            );

            $rpId = $this->resolveRpId();

            $ceFactory = $this->ceremony->createCeremonyStepManagerFactory($rpId);

            $validator = AuthenticatorAssertionResponseValidator::create($ceFactory->requestCeremony());
            $updatedRecord = $validator->check(
                credentialRecord: $credentialRecord,
                authenticatorAssertionResponse: $response,
                publicKeyCredentialRequestOptions: $requestOptions,
                host: $rpId,
                userHandle: null,
            );

            $this->repository->updateCounter($stored->id, $updatedRecord->counter);
            $this->repository->updateLastUsed($stored->id);

            $user = get_user_by('ID', $stored->userId);
            if (!$user instanceof \WP_User) {
                return $this->json(['error' => 'User not found.'], 400);
            }

            // A passkey the user verified (PIN, biometrics) is two factors
            // already: the Two Factor plugin's would refuse the REST login, or
            // print its form into the JSON. Without user verification it
            // still applies, and refuses the login.
            $skipSecondFactor = static fn(array $callbacks): array => [...$callbacks, ...self::SECOND_FACTOR_CALLBACKS];
            $userVerified = $response->authenticatorData->isUserVerified();
            if ($userVerified) {
                add_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skipSecondFactor);
            }

            try {
                // The checks wp_signon() runs: a spam or otherwise blocked user does not log in
                $error = $this->authenticationSession->checkLogin($user);
                if ($error !== null) {
                    return $this->json(['error' => 'Passkey authentication failed.'], 403);
                }

                $this->authenticationSession->completeLogin($user, secure: is_ssl());
            } finally {
                remove_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skipSecondFactor);
            }

            return $this->json([
                'success' => true,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Passkey authentication failed.', [
                'exception' => $e,
            ]);

            return $this->json(['error' => 'Passkey authentication failed.'], 400);
        }
    }

    private function resolveRpId(): string
    {
        if ($this->config->rpId !== '') {
            return $this->config->rpId;
        }

        $blogId = ($this->blogContext !== null && $this->blogContext->isMultisite())
            ? $this->blogContext->getMainSiteId()
            : null;

        return parse_url(get_home_url($blogId), \PHP_URL_HOST) ?: 'localhost';
    }

    private function createSerializer(): \Symfony\Component\Serializer\SerializerInterface
    {
        $factory = new WebauthnSerializerFactory(AttestationStatementSupportManager::create());

        return $factory->create();
    }
}
