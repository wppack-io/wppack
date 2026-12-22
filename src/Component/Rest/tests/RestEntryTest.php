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

namespace WPPack\Component\Rest\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpFoundation\BinaryFileResponse;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\RestEntry;
use WPPack\Component\Rest\RestParamEntry;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Role\Exception\AccessDeniedException;

final class RestEntryTest extends TestCase
{
    #[Test]
    public function storesAllProperties(): void
    {
        $permission = new Permission(public: true);
        $params = [new RestParamEntry('id', 'integer', true, null, null)];
        $handler = static fn() => null;

        $entry = new RestEntry(
            'my-plugin/v1',
            '/products',
            ['GET'],
            $permission,
            $params,
            $handler,
        );

        self::assertSame('my-plugin/v1', $entry->namespace);
        self::assertSame('/products', $entry->route);
        self::assertSame(['GET'], $entry->methods);
        self::assertSame($permission, $entry->permission);
        self::assertSame($params, $entry->params);
    }

    #[Test]
    public function registerCallsRegisterRoute(): void
    {
        $entry = new RestEntry(
            'test/v1',
            '/items',
            ['GET'],
            new Permission(public: true),
            [],
            static fn() => ['data' => []],
        );

        $entry->register();

        $routes = rest_get_server()->get_routes();
        self::assertArrayHasKey('/test/v1/items', $routes);
    }

    #[Test]
    public function callbackConvertsResponseToWpRestResponse(): void
    {

        $response = new \WPPack\Component\HttpFoundation\Response('', 200, ['X-Custom' => 'yes']);
        $entry = new RestEntry(
            'test/v1',
            '/response-items',
            ['GET'],
            new Permission(public: true),
            [],
            static fn(\WP_REST_Request $request) => $response,
        );

        $entry->register();

        $request = new \WP_REST_Request('GET', '/test/v1/response-items');
        $routes = rest_get_server()->get_routes();
        $route = $routes['/test/v1/response-items'][0];
        $result = call_user_func($route['callback'], $request);

        self::assertInstanceOf(\WP_REST_Response::class, $result);
        self::assertNull($result->get_data());
        self::assertSame(200, $result->get_status());
    }

    #[Test]
    public function callbackConvertsJsonResponseToWpRestResponse(): void
    {

        $response = new \WPPack\Component\HttpFoundation\JsonResponse(['id' => 1], 201);
        $entry = new RestEntry(
            'test/v1',
            '/created',
            ['POST'],
            new Permission(public: true),
            [],
            static fn(\WP_REST_Request $request) => $response,
        );

        $entry->register();

        $request = new \WP_REST_Request('POST', '/test/v1/created');
        $routes = rest_get_server()->get_routes();
        $route = $routes['/test/v1/created'][0];
        $result = call_user_func($route['callback'], $request);

        self::assertInstanceOf(\WP_REST_Response::class, $result);
        self::assertSame(['id' => 1], $result->get_data());
        self::assertSame(201, $result->get_status());
    }

    #[Test]
    public function callbackReturnsArrayAsRestResponse(): void
    {
        $entry = new RestEntry(
            'test/v1',
            '/array',
            ['GET'],
            new Permission(public: true),
            [],
            static fn(\WP_REST_Request $request) => ['items' => [1, 2, 3]],
        );

        $entry->register();

        $request = new \WP_REST_Request('GET', '/test/v1/array');
        $routes = rest_get_server()->get_routes();
        $route = $routes['/test/v1/array'][0];
        $result = call_user_func($route['callback'], $request);

        self::assertInstanceOf(\WP_REST_Response::class, $result);
        self::assertSame(['items' => [1, 2, 3]], $result->get_data());
    }

    #[Test]
    public function callbackReturnsNoContentForNull(): void
    {

        $entry = new RestEntry(
            'test/v1',
            '/delete',
            ['DELETE'],
            new Permission(public: true),
            [],
            static fn(\WP_REST_Request $request) => null,
        );

        $entry->register();

        $request = new \WP_REST_Request('DELETE', '/test/v1/delete');
        $routes = rest_get_server()->get_routes();
        $route = $routes['/test/v1/delete'][0];
        $result = call_user_func($route['callback'], $request);

        self::assertInstanceOf(\WP_REST_Response::class, $result);
        self::assertSame(204, $result->get_status());
    }

    #[Test]
    public function callbackConvertsHttpExceptionToWpError(): void
    {

        $entry = new RestEntry(
            'test/v1',
            '/error',
            ['GET'],
            new Permission(public: true),
            [],
            static function (\WP_REST_Request $request): never {
                throw new \WPPack\Component\HttpFoundation\Exception\NotFoundException('Item not found.');
            },
        );

        $entry->register();

        $request = new \WP_REST_Request('GET', '/test/v1/error');
        $routes = rest_get_server()->get_routes();
        $route = $routes['/test/v1/error'][0];
        $result = call_user_func($route['callback'], $request);

        self::assertInstanceOf(\WP_Error::class, $result);
        self::assertSame('http_not_found', $result->get_error_code());
        self::assertSame('Item not found.', $result->get_error_message());
        self::assertSame(['status' => 404], $result->get_error_data());
    }

    #[Test]
    public function callbackSetsResponseHeaders(): void
    {

        $response = new \WPPack\Component\HttpFoundation\Response('', 200, ['X-Rate-Limit' => '100']);
        $entry = new RestEntry(
            'test/v1',
            '/headers',
            ['GET'],
            new Permission(public: true),
            [],
            static fn(\WP_REST_Request $request) => $response,
        );

        $entry->register();

        $request = new \WP_REST_Request('GET', '/test/v1/headers');
        $routes = rest_get_server()->get_routes();
        $route = $routes['/test/v1/headers'][0];
        $result = call_user_func($route['callback'], $request);

        self::assertInstanceOf(\WP_REST_Response::class, $result);
        $headers = $result->get_headers();
        self::assertSame('100', $headers['X-Rate-Limit']);
    }

    #[Test]
    public function extractParamsFromPath(): void
    {
        self::assertSame(['id'], RestEntry::extractParams('/items/{id}'));
        self::assertSame(['year', 'month'], RestEntry::extractParams('/events/{year}/{month}'));
        self::assertSame([], RestEntry::extractParams('/static'));
    }

    #[Test]
    public function registerRefusesPermissionCallbackWithoutController(): void
    {
        $entry = new RestEntry(
            'test/v1',
            '/guarded',
            ['GET'],
            new Permission(callback: 'canAccess'),
            [],
            static fn() => ['data' => []],
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('REST route "test/v1/guarded" declares a permission callback but has no controller');

        $entry->register();
    }

    #[Test]
    public function responseKeepsItsContentAndAccessDeniedIsForbidden(): void
    {
        $handlers = [
            'json' => static fn() => new Response('{"a":1}'),
            'text' => static fn() => new Response('plain'),
            'denied' => static fn() => throw new AccessDeniedException('No.'),
        ];

        foreach ($handlers as $name => $handler) {
            (new RestEntry('test/v1', '/' . $name, ['GET'], new Permission(public: true), [], $handler))->register();
        }

        $request = static fn(string $name): \WP_REST_Response => rest_get_server()->dispatch(new \WP_REST_Request('GET', '/test/v1/' . $name));

        self::assertSame('{"a":1}', json_encode($request('json')->get_data()));
        self::assertSame('plain', $request('text')->get_data());
        self::assertSame(403, $request('denied')->get_status());
    }

    /**
     * A request through the REST server of WordPress, up to the output.
     *
     * @param array<string, string> $query
     * @return array{body: string, headers: array<string, string>, status: int}
     */
    private function serve(Response $response, string $method = 'GET', array $query = [], ?RestEntry $entry = null, string $path = '/test/v1/raw'): array
    {
        $server = new class extends \WP_REST_Server {
            /** @var array<string, string> */
            public array $sent = [];
            public int $status = 0;

            public function send_header($key, $value): void
            {
                $this->sent[$key] = $value;
            }

            public function remove_header($key): void
            {
                unset($this->sent[$key]);
            }

            protected function set_status($code): void
            {
                $this->status = $code;
            }
        };

        [$previousServer, $previousMethod, $previousGet] = [$GLOBALS['wp_rest_server'] ?? null, $_SERVER['REQUEST_METHOD'] ?? null, $_GET];
        $GLOBALS['wp_rest_server'] = $server;
        $_SERVER['REQUEST_METHOD'] = $method;
        $_GET = $query;

        try {
            do_action('rest_api_init', $server);
            ($entry ?? new RestEntry('test/v1', '/raw', ['GET'], new Permission(public: true), [], static fn(\WP_REST_Request $request) => $response))->register();

            ob_start();
            $server->serve_request($path);

            return ['body' => (string) ob_get_clean(), 'headers' => $server->sent, 'status' => $server->status];
        } finally {
            [$GLOBALS['wp_rest_server'], $_SERVER['REQUEST_METHOD'], $_GET] = [$previousServer, $previousMethod, $previousGet];
            remove_all_filters('rest_pre_serve_request');
        }
    }

    #[Test]
    public function responseWithAnotherContentTypeIsSentAsItIs(): void
    {
        $response = new Response("id,name\n1,\"A\"\n", 201, ['content-type' => 'text/csv', 'Cache-Control' => 'max-age=60']);

        $served = $this->serve($response);
        self::assertSame("id,name\n1,\"A\"\n", $served['body']);
        self::assertSame('text/csv', $served['headers']['content-type']);
        self::assertSame(201, $served['status']);

        self::assertSame('', $this->serve($response, 'HEAD')['body']);
        self::assertSame("id,name\n1,\"A\"\n", json_decode($this->serve($response, 'GET', ['_envelope' => '1'])['body'], true)['body']);
    }

    #[Test]
    public function jsonResponseBodyIsStillEncoded(): void
    {
        self::assertSame('{"id":1}', $this->serve(new Response('{"id":1}'))['body']);
        self::assertSame('{"id":1}', $this->serve(new Response('{"id":1}', 200, ['Content-Type' => 'application/problem+json; charset=UTF-8']))['body']);
        self::assertSame('"text"', $this->serve(new Response('text'))['body']);
    }

    #[Test]
    public function fileIsSent(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'wppack_rest_');
        file_put_contents($path, "\x00\xffPDF");

        try {
            $served = $this->serve(new BinaryFileResponse($path, 'report.pdf', headers: ['Content-Type' => 'application/pdf']));
        } finally {
            unlink($path);
        }

        self::assertSame("\x00\xffPDF", $served['body']);
        self::assertSame('application/pdf', $served['headers']['Content-Type']);
        self::assertSame('attachment; filename="report.pdf"', $served['headers']['Content-Disposition']);
        self::assertSame('5', $served['headers']['Content-Length']);
    }

    /**
     * The body and the headers of the response must not get out, whatever the
     * method and the form of the request.
     *
     * @param array<string, string> $query
     */
    #[Test]
    #[TestWith(['GET'])]
    #[TestWith(['HEAD'])]
    #[TestWith(['OPTIONS'])]
    #[TestWith(['POST'])]
    #[TestWith(['PUT'])]
    #[TestWith(['DELETE'])]
    #[TestWith(['POST', ['_method' => 'GET']])]
    #[TestWith(['POST', ['_method' => 'HEAD']])]
    #[TestWith(['GET', ['_method' => 'HEAD']])]
    #[TestWith(['HEAD', ['_method' => 'GET']])]
    #[TestWith(['GET', ['_envelope' => '1']])]
    #[TestWith(['GET', ['_jsonp' => 'callback']])]
    public function rawResponseIsNotSentWithoutPermission(string $method, array $query = []): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'wppack_rest_');
        file_put_contents($path, 'SECRET');
        $responses = [
            new Response('SECRET', 200, ['Content-Type' => 'text/csv', 'X-Secret' => 'SECRET']),
            new BinaryFileResponse($path, 'SECRET.pdf'),
        ];
        $controller = new class {
            public function canRead(\WP_REST_Request $request): bool
            {
                return current_user_can('manage_options');
            }
        };
        wp_set_current_user(0);

        try {
            foreach ($responses as $response) {
                $called = false;
                $handler = static function (\WP_REST_Request $request) use ($response, &$called): Response {
                    $called = true;

                    return $response;
                };

                $entries = [
                    '#[Permission]' => new RestEntry('test/v1', '/raw', ['GET'], new Permission('canRead'), [], $handler, $controller),
                    '#[IsGranted]' => new RestEntry('test/v1', '/raw', ['GET'], null, [], $handler, $controller, [new IsGranted('manage_options')]),
                    'denyAccessUnlessGranted()' => new RestEntry('test/v1', '/raw', ['GET'], new Permission(public: true), [], static function (\WP_REST_Request $request) use ($response): Response {
                        return current_user_can('manage_options') ? $response : throw new AccessDeniedException('No.');
                    }),
                ];

                foreach ($entries as $name => $entry) {
                    $served = $this->serve($response, $method, $query, $entry);

                    self::assertStringNotContainsString('SECRET', $served['body'] . json_encode($served['headers']), $name);
                    self::assertFalse($called, $name);

                    // OPTIONS describes the route, and an envelope has the status in its body
                    if ($method !== 'OPTIONS') {
                        $status = isset($query['_envelope']) ? json_decode($served['body'], true)['status'] : $served['status'];
                        self::assertContains($status, [401, 403, 404], $name);
                    }
                }
            }
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function rawResponseIsSentWithPermissionAndNotCached(): void
    {
        $response = new Response('SECRET', 200, ['Content-Type' => 'text/csv', 'Cache-Control' => 'public, max-age=3600']);
        $entry = new RestEntry('test/v1', '/raw', ['GET'], null, [], static fn(\WP_REST_Request $request) => $response, new \stdClass(), [new IsGranted('manage_options')]);
        wp_set_current_user(1);

        try {
            $get = $this->serve($response, entry: $entry);
            $head = $this->serve($response, 'HEAD', entry: $entry);
        } finally {
            wp_set_current_user(0);
        }

        self::assertSame('SECRET', $get['body']);
        self::assertSame('', $head['body']);
        self::assertSame(200, $head['status']);

        foreach ([$get, $head] as $served) {
            // WordPress's own header for a logged-in user wins
            self::assertStringContainsString('no-store', $served['headers']['Cache-Control']);
            self::assertSame('nosniff', $served['headers']['X-Content-Type-Options']);
        }
    }

    #[Test]
    public function rawResponseIsNotSentWhenAuthenticationFailsOrForAnotherRequest(): void
    {
        $response = new Response('SECRET', 200, ['Content-Type' => 'text/csv']);
        $refuse = static fn(): \WP_Error => new \WP_Error('refused', 'No.', ['status' => 401]);
        add_filter('rest_authentication_errors', $refuse);

        try {
            $served = $this->serve($response);
        } finally {
            remove_filter('rest_authentication_errors', $refuse);
        }

        self::assertSame(401, $served['status']);
        self::assertStringNotContainsString('SECRET', $served['body']);

        // A controller that calls the route itself and answers with something else
        $entry = new RestEntry('test/v1', '/outer', ['GET'], new Permission(public: true), [], static function (\WP_REST_Request $request) use ($response): array {
            (new RestEntry('test/v1', '/inner', ['GET'], new Permission(public: true), [], static fn(\WP_REST_Request $request) => $response))->register();
            self::assertSame('SECRET', rest_do_request('/test/v1/inner')->get_data());

            return ['ok' => true];
        });
        self::assertSame('{"ok":true}', $this->serve($response, entry: $entry, path: '/test/v1/outer')['body']);
    }

    #[Test]
    public function fileNameCannotAddHeaders(): void
    {
        $served = $this->serve(new BinaryFileResponse(__FILE__, "a\"; x=\"b\r\nX-Injected: 1.pdf"));

        self::assertSame('attachment; filename="a; x=bX-Injected: 1.pdf"', $served['headers']['Content-Disposition']);
    }
}
