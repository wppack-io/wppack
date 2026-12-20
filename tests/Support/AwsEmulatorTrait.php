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

namespace WPPack\Tests\Support;

use Symfony\Component\HttpClient\HttpClient;

/**
 * Runs a test against AWS Emulator (https://github.com/aws/aws-emulator).
 *
 * `bin/test-services up` starts it, and `eval "$(bin/test-services env)"`
 * sets the two variables read here. The tests are skipped without them.
 */
trait AwsEmulatorTrait
{
    /**
     * @template T of \AsyncAws\Core\AbstractApi
     *
     * @param class-string<T> $client
     *
     * @return T
     */
    private static function awsClient(string $client): object
    {
        $endpoint = getenv('WPPACK_TEST_AWS_ENDPOINT');
        $ca = getenv('WPPACK_TEST_AWS_CA');

        if (!\is_string($endpoint) || $endpoint === '' || !\is_string($ca) || !is_file($ca)) {
            self::markTestSkipped('Requires AWS Emulator: bin/test-services up && eval "$(bin/test-services env)"');
        }

        return new $client(
            [
                'region' => 'us-east-1',
                'endpoint' => $endpoint,
                'accessKeyId' => 'test',
                'accessKeySecret' => 'test',
                'pathStyleEndpoint' => true,
            ],
            null,
            HttpClient::create(['cafile' => $ca]),
        );
    }

    /**
     * Calls an operation of a service WPPack has no client for, e.g. to
     * create the resource under test.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private static function awsJson(string $service, string $target, array $payload): array
    {
        return self::awsRequest($service, '/', [
            'content-type' => 'application/x-amz-json-1.1',
            'x-amz-target' => $target,
        ], json_encode($payload, \JSON_THROW_ON_ERROR))->toArray();
    }

    /**
     * @param array<string, string> $headers
     */
    private static function awsRequest(string $service, string $path, array $headers, string $body): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        // The emulator runs with --auth off: it picks the service from the
        // credential scope and does not check the signature.
        $headers['authorization'] = sprintf(
            'AWS4-HMAC-SHA256 Credential=test/%s/us-east-1/%s/aws4_request, SignedHeaders=host, Signature=0',
            gmdate('Ymd'),
            $service,
        );

        return HttpClient::create(['cafile' => (string) getenv('WPPACK_TEST_AWS_CA')])
            ->request('POST', getenv('WPPACK_TEST_AWS_ENDPOINT') . $path, ['headers' => $headers, 'body' => $body]);
    }

    /**
     * @param array<string, string> $parameters
     */
    private static function awsQuery(string $service, string $version, string $action, array $parameters): string
    {
        return self::awsRequest(
            $service,
            '/',
            ['content-type' => 'application/x-www-form-urlencoded'],
            http_build_query(['Action' => $action, 'Version' => $version] + $parameters),
        )->getContent();
    }

    /**
     * Sends a browser-style upload: multipart/form-data with the fields, then
     * the file as "file", as S3 POST Object expects.
     *
     * @param array<string, string> $fields
     */
    private static function awsPostForm(string $url, array $fields, string $contents, string $filename = 'file'): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        $boundary = '----wppack' . bin2hex(random_bytes(8));
        $body = '';

        foreach ($fields as $name => $value) {
            $body .= sprintf("--%s\r\nContent-Disposition: form-data; name=\"%s\"\r\n\r\n%s\r\n", $boundary, $name, $value);
        }

        $body .= sprintf(
            "--%s\r\nContent-Disposition: form-data; name=\"file\"; filename=\"%s\"\r\nContent-Type: %s\r\n\r\n%s\r\n--%s--\r\n",
            $boundary,
            $filename,
            $fields['Content-Type'] ?? 'application/octet-stream',
            $contents,
            $boundary,
        );

        return HttpClient::create(['cafile' => (string) getenv('WPPACK_TEST_AWS_CA')])->request('POST', $url, [
            'headers' => ['content-type' => 'multipart/form-data; boundary=' . $boundary],
            'body' => $body,
        ]);
    }

    /**
     * Returns the secret ARN of an Aurora cluster with the Data API, and
     * creates the cluster the first time. The cluster is kept for the next
     * run: the emulator's Data API serves at most 16 clusters, and deleting
     * one does not give its place back.
     */
    private static function dataApiCluster(string $cluster, string $engine): string
    {
        try {
            return (string) self::awsJson('secretsmanager', 'secretsmanager.DescribeSecret', ['SecretId' => $cluster])['ARN'];
        } catch (\Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface) {
            // Not created yet
        }

        self::awsQuery('rds', '2014-10-31', 'CreateDBCluster', [
            'DBClusterIdentifier' => $cluster,
            'Engine' => $engine,
            'MasterUsername' => 'wppack',
            'MasterUserPassword' => 'wppack-password',
            'DatabaseName' => 'wppack',
            'EnableHttpEndpoint' => 'true',
        ]);
        self::awsQuery('rds', '2014-10-31', 'CreateDBInstance', [
            'DBInstanceIdentifier' => $cluster . '-1',
            'DBClusterIdentifier' => $cluster,
            'Engine' => $engine,
            'DBInstanceClass' => 'db.r6g.large',
        ]);

        // The secret comes last, so that finding it means the cluster is there
        return (string) self::awsJson('secretsmanager', 'secretsmanager.CreateSecret', [
            'Name' => $cluster,
            'ClientRequestToken' => bin2hex(random_bytes(16)),
            'SecretString' => '{"username":"wppack","password":"wppack-password"}',
        ])['ARN'];
    }

    private static function uniqueName(string $prefix): string
    {
        return $prefix . '-' . bin2hex(random_bytes(4));
    }
}
