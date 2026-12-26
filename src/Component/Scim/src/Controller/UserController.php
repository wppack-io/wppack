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

namespace WPPack\Component\Scim\Controller;

use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Scim\Event\UserDeactivatedEvent;
use WPPack\Component\Scim\Event\UserDeletedEvent;
use WPPack\Component\Scim\Event\UserProvisionedEvent;
use WPPack\Component\Scim\Event\UserReactivatedEvent;
use WPPack\Component\Scim\Event\UserUpdatedEvent;
use WPPack\Component\Scim\Exception\InvalidValueException;
use WPPack\Component\Scim\Exception\MutabilityException;
use WPPack\Component\Scim\Exception\ResourceConflictException;
use WPPack\Component\Scim\Exception\ResourceNotFoundException;
use WPPack\Component\Scim\Exception\ScimException;
use WPPack\Component\Scim\Filter\FilterParser;
use WPPack\Component\Scim\Mapping\UserAttributeMapperInterface;
use WPPack\Component\Scim\Patch\PatchProcessor;
use WPPack\Component\Scim\Patch\PatchRequest;
use WPPack\Component\Scim\Repository\ScimUserRepository;
use WPPack\Component\Scim\Schema\ScimConstants;
use WPPack\Component\Scim\Serialization\ErrorSerializer;
use WPPack\Component\Scim\Serialization\ListResponseSerializer;
use WPPack\Component\Scim\Serialization\ScimUserSerializer;

#[RestRoute(namespace: 'scim/v2', route: '/Users')]
#[IsGranted(ScimConstants::CAPABILITY_PROVISION)]
final class UserController extends AbstractRestController
{
    use ScimBodyDecoderTrait;

    public function __construct(
        private readonly ScimUserRepository $userRepository,
        private readonly UserAttributeMapperInterface $mapper,
        private readonly ScimUserSerializer $serializer,
        private readonly PatchProcessor $patchProcessor,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly FilterParser $filterParser,
        private readonly int $maxResults = 100,
        private readonly string $baseUrl = '',
        private readonly string $defaultRole = 'subscriber',
        private readonly bool $allowUserDeletion = false,
        private readonly bool $autoProvision = true,
    ) {}

    #[RestRoute(methods: [HttpMethod::GET])]
    public function list(Request $request): JsonResponse
    {
        try {
            $filter = $request->query->get('filter');
            $startIndex = max(1, $request->query->getInt('startIndex', 1));
            $count = min($this->maxResults, max(1, $request->query->getInt('count', $this->maxResults)));

            $filterNode = null;
            if ($filter !== null && $filter !== '') {
                $filterNode = $this->filterParser->parse($filter);
            }

            $result = $this->userRepository->findFiltered($filterNode, $startIndex, $count);

            $resources = [];
            foreach ($result['users'] as $user) {
                $resources[] = $this->serializer->serialize($user, $this->baseUrl);
            }

            return $this->json(
                ListResponseSerializer::serialize($resources, $result['totalResults'], $startIndex, $count),
                headers: ['Content-Type' => ScimConstants::CONTENT_TYPE],
            );
        } catch (ScimException $e) {
            return $this->json(ErrorSerializer::fromException($e), $e->getHttpStatus(), ['Content-Type' => ScimConstants::CONTENT_TYPE]);
        }
    }

    #[RestRoute(route: '/{id}', methods: [HttpMethod::GET], requirements: ['id' => '\d+'])]
    public function get(int $id): JsonResponse
    {
        try {
            $user = $this->userRepository->find($id);

            if ($user === null) {
                throw new ResourceNotFoundException(sprintf('User "%d" not found.', $id));
            }

            return $this->json(
                $this->serializer->serialize($user, $this->baseUrl),
                headers: ['Content-Type' => ScimConstants::CONTENT_TYPE],
            );
        } catch (ScimException $e) {
            return $this->json(ErrorSerializer::fromException($e), $e->getHttpStatus(), ['Content-Type' => ScimConstants::CONTENT_TYPE]);
        }
    }

    #[RestRoute(methods: [HttpMethod::POST])]
    public function create(Request $request): JsonResponse
    {
        try {
            if (!$this->autoProvision) {
                throw new ScimException('User provisioning is disabled.', 403);
            }

            $body = self::withBooleanActive($this->decodeBody($request));

            if (!isset($body['userName'])) {
                throw new InvalidValueException('userName is required.');
            }

            if (!isset($body['emails']) || !\is_array($body['emails']) || $body['emails'] === []) {
                throw new InvalidValueException('emails is required and must contain at least one email.');
            }

            $mapped = $this->mapper->toWordPress($body);
            $this->validateMappedEmail($mapped);

            $userLogin = $mapped['data']['user_login'] ?? '';
            if ($userLogin === '') {
                throw new InvalidValueException('userName must produce a valid login name.');
            }

            if (isset($body['externalId'])) {
                $byExtId = $this->userRepository->findByExternalId($body['externalId']);
                if ($byExtId !== null) {
                    throw new ResourceConflictException(sprintf('User with externalId "%s" already exists.', $body['externalId']));
                }
            }

            // Check if user_login already exists
            $existingUser = $this->userRepository->findByLogin($userLogin);
            if ($existingUser !== null) {
                throw new ResourceConflictException(sprintf('User with userName "%s" already exists.', $body['userName']));
            }

            // Assign default role
            if (!isset($mapped['data']['role'])) {
                $mapped['data']['role'] = $this->defaultRole;
            }

            $userId = $this->userRepository->create($mapped['data'], $mapped['meta']);

            // Deactivate before dispatching provisioned event so listeners see final state
            $shouldDeactivate = isset($body['active']) && $body['active'] === false;

            if ($shouldDeactivate) {
                $this->userRepository->deactivate($userId);
            }

            $user = $this->userRepository->find($userId);
            if ($user === null) {
                throw new ScimException('Failed to create user.', 500);
            }

            $this->dispatcher->dispatch(new UserProvisionedEvent($user, $body));

            if ($shouldDeactivate) {
                $this->dispatcher->dispatch(new UserDeactivatedEvent($user));
            }

            return $this->json(
                $this->serializer->serialize($user, $this->baseUrl),
                201,
                ['Content-Type' => ScimConstants::CONTENT_TYPE, 'Location' => $this->baseUrl . '/scim/v2/Users/' . $userId],
            );
        } catch (ScimException $e) {
            return $this->json(ErrorSerializer::fromException($e), $e->getHttpStatus(), ['Content-Type' => ScimConstants::CONTENT_TYPE]);
        }
    }

    #[RestRoute(route: '/{id}', methods: [HttpMethod::PUT], requirements: ['id' => '\d+'])]
    public function replace(int $id, Request $request): JsonResponse
    {
        try {
            $user = $this->userRepository->find($id);

            if ($user === null) {
                throw new ResourceNotFoundException(sprintf('User "%d" not found.', $id));
            }

            $body = self::withBooleanActive($this->decodeBody($request));

            // userName immutability check
            if (isset($body['userName']) && sanitize_user((string) $body['userName'], true) !== $user->user_login) {
                throw new MutabilityException('userName is immutable after creation.');
            }

            // externalId uniqueness check
            if (isset($body['externalId'])) {
                $byExtId = $this->userRepository->findByExternalId($body['externalId']);
                if ($byExtId !== null && $byExtId->ID !== $id) {
                    throw new ResourceConflictException(sprintf('User with externalId "%s" already exists.', $body['externalId']));
                }
            }

            $wasActive = $this->isActive($user);
            $mapped = $this->mapper->toWordPress($body);
            $this->validateMappedEmail($mapped);
            $this->userRepository->update($id, $mapped['data'], $mapped['meta']);

            $this->handleActiveFlag($id, $body, $wasActive);

            $updatedUser = $this->userRepository->find($id);
            if ($updatedUser === null) {
                throw new ScimException('Failed to retrieve updated user.', 500);
            }

            $this->dispatcher->dispatch(new UserUpdatedEvent($updatedUser, $body));

            return $this->json(
                $this->serializer->serialize($updatedUser, $this->baseUrl),
                headers: ['Content-Type' => ScimConstants::CONTENT_TYPE, 'Location' => $this->baseUrl . '/scim/v2/Users/' . $id],
            );
        } catch (ScimException $e) {
            return $this->json(ErrorSerializer::fromException($e), $e->getHttpStatus(), ['Content-Type' => ScimConstants::CONTENT_TYPE]);
        }
    }

    #[RestRoute(route: '/{id}', methods: [HttpMethod::PATCH], requirements: ['id' => '\d+'])]
    public function patch(int $id, Request $request): JsonResponse
    {
        try {
            $user = $this->userRepository->find($id);

            if ($user === null) {
                throw new ResourceNotFoundException(sprintf('User "%d" not found.', $id));
            }

            $body = $this->decodeBody($request);
            $patchRequest = PatchRequest::fromArray($body);

            // Get current SCIM representation, apply patches, then map back
            $currentScim = $this->mapper->toScim($user);
            $patched = $this->patchProcessor->apply($currentScim, $patchRequest);

            if (isset($patched['externalId'])) {
                $byExtId = $this->userRepository->findByExternalId($patched['externalId']);
                if ($byExtId !== null && $byExtId->ID !== $id) {
                    throw new ResourceConflictException(sprintf('User with externalId "%s" already exists.', $patched['externalId']));
                }
            }

            $wasActive = $this->isActive($user);
            $patched = self::withBooleanActive($patched);
            $mapped = $this->mapper->toWordPress($patched);
            $this->validateMappedEmail($mapped);
            $this->userRepository->update($id, $mapped['data'], $mapped['meta']);

            $this->handleActiveFlag($id, $patched, $wasActive);

            $updatedUser = $this->userRepository->find($id);
            if ($updatedUser === null) {
                throw new ScimException('Failed to retrieve updated user.', 500);
            }

            $this->dispatcher->dispatch(new UserUpdatedEvent($updatedUser, $patched));

            return $this->json(
                $this->serializer->serialize($updatedUser, $this->baseUrl),
                headers: ['Content-Type' => ScimConstants::CONTENT_TYPE, 'Location' => $this->baseUrl . '/scim/v2/Users/' . $id],
            );
        } catch (ScimException $e) {
            return $this->json(ErrorSerializer::fromException($e), $e->getHttpStatus(), ['Content-Type' => ScimConstants::CONTENT_TYPE]);
        }
    }

    #[RestRoute(route: '/{id}', methods: [HttpMethod::DELETE], requirements: ['id' => '\d+'])]
    public function delete(int $id): Response
    {
        try {
            $user = $this->userRepository->find($id);

            if ($user === null) {
                throw new ResourceNotFoundException(sprintf('User "%d" not found.', $id));
            }

            if ($this->allowUserDeletion) {
                $userLogin = $user->user_login;
                $this->userRepository->delete($id);
                $this->dispatcher->dispatch(new UserDeletedEvent($id, $userLogin));
            } else {
                $this->userRepository->deactivate($id);
                $deactivatedUser = $this->userRepository->find($id);
                if ($deactivatedUser !== null) {
                    $this->dispatcher->dispatch(new UserDeactivatedEvent($deactivatedUser));
                }
            }

            return $this->noContent();
        } catch (ScimException $e) {
            return $this->json(ErrorSerializer::fromException($e), $e->getHttpStatus(), ['Content-Type' => ScimConstants::CONTENT_TYPE]);
        }
    }

    /**
     * Entra ID sends active as the string "True" or "False".
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    private static function withBooleanActive(array $attributes): array
    {
        if (isset($attributes['active'])) {
            $attributes['active'] = filter_var($attributes['active'], \FILTER_VALIDATE_BOOLEAN);
        }

        return $attributes;
    }

    /**
     * @param array{data: array<string, mixed>, meta: array<string, mixed>} $mapped
     */
    private function validateMappedEmail(array $mapped): void
    {
        $email = $mapped['data']['user_email'] ?? '';
        if ($email !== '' && !is_email($email)) {
            throw new InvalidValueException('A valid email address is required.');
        }
    }

    private function isActive(\WP_User $user): bool
    {
        return $this->userRepository->isActive($user->ID);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function handleActiveFlag(int $id, array $data, bool $wasActive): void
    {
        if (!isset($data['active'])) {
            return;
        }

        if ($data['active'] === false && $wasActive) {
            $this->userRepository->deactivate($id);
            $user = $this->userRepository->find($id);
            if ($user !== null) {
                $this->dispatcher->dispatch(new UserDeactivatedEvent($user));
            }
        } elseif ($data['active'] === true && !$wasActive) {
            $this->userRepository->reactivate($id, $this->defaultRole);
            $user = $this->userRepository->find($id);
            if ($user !== null) {
                $this->dispatcher->dispatch(new UserReactivatedEvent($user));
            }
        }
    }
}
