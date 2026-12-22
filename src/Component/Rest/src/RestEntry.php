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

namespace WPPack\Component\Rest;

use WPPack\Component\HttpFoundation\BinaryFileResponse;
use WPPack\Component\HttpFoundation\Exception\HttpException;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Mime\MimeTypes;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Role\Authorization\IsGrantedChecker;
use WPPack\Component\Role\Exception\AccessDeniedException;

final class RestEntry
{
    /**
     * @param list<string> $methods
     * @param list<RestParamEntry> $params
     * @param list<IsGranted> $isGrantedAttributes
     */
    public function __construct(
        public readonly string $namespace,
        public readonly string $route,
        public readonly array $methods,
        public readonly ?Permission $permission,
        public readonly array $params,
        private readonly \Closure $handler,
        private readonly ?object $controller = null,
        public readonly array $isGrantedAttributes = [],
        public readonly string $name = '',
        public readonly string $path = '',
        private readonly ?IsGrantedChecker $isGrantedChecker = null,
    ) {}

    /**
     * Extracts parameter names from a path pattern.
     *
     * @return list<string>
     */
    public static function extractParams(string $path): array
    {
        preg_match_all('/\{([^}]+)\}/', $path, $matches);

        return $matches[1];
    }

    public function register(): void
    {
        register_rest_route($this->namespace, $this->route, [
            'methods' => $this->methods,
            'callback' => $this->createCallback(),
            'permission_callback' => $this->createPermissionCallback(),
            'args' => $this->createArgs(),
        ]);
    }

    /**
     * Whether the body is for WordPress to send, which encodes it as JSON.
     */
    private static function isJson(Response $response): bool
    {
        $contentType = array_change_key_case($response->headers)['content-type'] ?? null;

        return $contentType === null || preg_match('#[/+]json\b#i', $contentType) === 1;
    }

    /**
     * A response whose body is sent as it is. WordPress sends the status and
     * the headers, and adds its own, such as those against caching.
     */
    private static function createRawResponse(Response $response): \WP_REST_Response
    {
        $wpResponse = new \WP_REST_Response($response->content !== '' ? $response->content : null, $response->statusCode);

        if ($response instanceof BinaryFileResponse) {
            $filename = str_replace(['"', "\r", "\n"], '', $response->filename ?? basename($response->path));
            $wpResponse->header('Content-Type', MimeTypes::getDefault()->guessMimeType($response->path) ?? 'application/octet-stream');
            $wpResponse->header('Content-Disposition', $response->disposition . '; filename="' . $filename . '"');
            $wpResponse->header('Content-Length', (string) filesize($response->path));
        }

        foreach ($response->headers as $name => $value) {
            $wpResponse->header($name, $value);
        }

        add_filter('rest_pre_serve_request', static function (bool $served, \WP_HTTP_Response $result, \WP_REST_Request $request) use ($response, $wpResponse): bool {
            // Another response, such as the envelope of "?_envelope"
            if ($served || $result !== $wpResponse || $request->get_method() === 'HEAD') {
                return $served;
            }

            if ($response instanceof BinaryFileResponse) {
                readfile($response->path);
            } else {
                echo $response->content;
            }

            return true;
        }, 10, 3);

        return $wpResponse;
    }

    /**
     * @return \Closure(\WP_REST_Request): (\WP_REST_Response|\WP_Error)
     */
    private function createCallback(): \Closure
    {
        $handler = $this->handler;
        $params = $this->params;

        return static function (\WP_REST_Request $wpRequest) use ($handler, $params): \WP_REST_Response|\WP_Error {
            try {
                $args = [];
                foreach ($params as $param) {
                    $args[] = $wpRequest->get_param($param->name);
                }

                $response = $handler($wpRequest, ...$args);

                if ($response === null) {
                    return new \WP_REST_Response(null, 204);
                }

                if ($response instanceof JsonResponse) {
                    $wpResponse = new \WP_REST_Response($response->data, $response->statusCode);
                    foreach ($response->headers as $name => $value) {
                        $wpResponse->header($name, $value);
                    }

                    return $wpResponse;
                }

                if ($response instanceof BinaryFileResponse || ($response instanceof Response && !self::isJson($response))) {
                    return self::createRawResponse($response);
                }

                if ($response instanceof Response) {
                    $wpResponse = new \WP_REST_Response($response->content !== '' ? (json_decode($response->content) ?? $response->content) : null, $response->statusCode);
                    foreach ($response->headers as $name => $value) {
                        $wpResponse->header($name, $value);
                    }

                    return $wpResponse;
                }

                if (is_array($response)) {
                    return rest_ensure_response($response);
                }

                return rest_ensure_response($response);
            } catch (AccessDeniedException $e) {
                // denyAccessUnlessGranted() in the controller
                return new \WP_Error('http_forbidden', $e->getMessage(), ['status' => 403]);
            } catch (HttpException $e) {
                return new \WP_Error(
                    $e->getErrorCode(),
                    $e->getMessage(),
                    ['status' => $e->getStatusCode()],
                );
            }
        };
    }

    /**
     * @return \Closure(\WP_REST_Request): bool|string
     */
    private function createPermissionCallback(): \Closure|string
    {
        $permission = $this->permission;
        $isGranted = $this->createIsGrantedCheck();

        // No #[Permission] or #[Permission(public: true)]: only #[IsGranted]
        // can restrict the route.
        if ($permission === null || $permission->public) {
            return $isGranted !== null
                ? static fn(\WP_REST_Request $request): bool => $isGranted()
                : '__return_true';
        }

        // Permission's constructor guarantees a callback when not public.
        // Without a controller there is nothing to call it on; refuse to
        // register rather than silently opening the route to everyone.
        $method = $permission->callback;
        $controller = $this->controller;
        if ($method === null || $controller === null) {
            throw new \LogicException(\sprintf(
                'REST route "%s/%s" declares a permission callback but has no controller to call it on.',
                $this->namespace,
                ltrim($this->route, '/'),
            ));
        }

        if ($isGranted === null) {
            return static fn(\WP_REST_Request $request): bool => $controller->{$method}($request);
        }

        return static fn(\WP_REST_Request $request): bool => $controller->{$method}($request) && $isGranted();
    }

    /**
     * Builds the #[IsGranted] check, or null when the route has none.
     *
     * @return (\Closure(): bool)|null
     */
    private function createIsGrantedCheck(): ?\Closure
    {
        $isGrantedAttributes = $this->isGrantedAttributes;
        if ($isGrantedAttributes === []) {
            return null;
        }

        $checker = $this->isGrantedChecker;
        if ($checker !== null) {
            return static fn(): bool => $checker->isAllGranted($isGrantedAttributes);
        }

        return static function () use ($isGrantedAttributes): bool {
            foreach ($isGrantedAttributes as $grant) {
                if ($grant->subject !== null ? !current_user_can($grant->attribute, $grant->subject) : !current_user_can($grant->attribute)) {
                    return false;
                }
            }

            return true;
        };
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function createArgs(): array
    {
        $args = [];
        foreach ($this->params as $param) {
            $paramArgs = $param->toArgs();

            if ($param->param !== null && $param->param->validate !== null && $this->controller !== null) {
                $controller = $this->controller;
                $method = $param->param->validate;
                $paramArgs['validate_callback'] = static fn(mixed $value, \WP_REST_Request $request, string $key): bool => $controller->{$method}($value, $request, $key);
            }

            if ($param->param !== null && $param->param->sanitize !== null && $this->controller !== null) {
                $controller = $this->controller;
                $method = $param->param->sanitize;
                $paramArgs['sanitize_callback'] = static fn(mixed $value, \WP_REST_Request $request, string $key): mixed => $controller->{$method}($value, $request, $key);
            }

            $args[$param->name] = $paramArgs;
        }

        return $args;
    }
}
