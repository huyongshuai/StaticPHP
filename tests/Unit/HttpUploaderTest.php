<?php

declare(strict_types=1);

use App\Config\Config;
use App\Scanner\FileCandidate;
use App\Upload\HttpUploader;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

it('uploads files as multipart data without the curl extension', function (): void {
    $root = createTemporaryDirectory();

    try {
        $config = Config::load(createTestConfig($root, [
            'http' => [
                'url' => 'https://example.com/upload',
                'file_field' => 'payload',
                'headers' => ['Authorization' => 'Bearer test-token'],
                'fields' => ['source' => 'machine-01'],
                'success_status_codes' => [201],
            ],
        ]));
        $path = $root.'/files/2026061010-report.txt';
        file_put_contents($path, 'test payload');
        $timestamp = (new DateTimeImmutable(
            '2026-06-10 10:00:00',
            new DateTimeZone('Asia/Shanghai'),
        ))->getTimestamp();
        $file = new FileCandidate(
            $path,
            basename($path),
            filesize($path),
            filemtime($path),
            $timestamp,
        );

        $requestOptions = [];
        $requestBody = '';
        $client = new MockHttpClient(
            function (string $method, string $url, array $options) use (&$requestBody, &$requestOptions): MockResponse {
                $requestOptions = $options;
                $readBody = $options['body'];
                while ('' !== $chunk = $readBody(16372)) {
                    $requestBody .= $chunk;
                }

                expect($method)->toBe('POST')
                    ->and($url)->toBe('https://example.com/upload');

                return new MockResponse('{"ok":true}', ['http_code' => 201]);
            },
        );

        $response = (new HttpUploader($config, $client))->upload($file);

        expect($response->successful)->toBeTrue()
            ->and($response->httpStatus)->toBe(201)
            ->and($response->body)->toBe('{"ok":true}')
            ->and($requestOptions['normalized_headers']['authorization'][0])->toBe('Authorization: Bearer test-token')
            ->and($requestOptions['normalized_headers']['content-type'][0])->toContain('multipart/form-data; boundary=')
            ->and($requestBody)->toContain('name="payload"; filename="2026061010-report.txt"')
            ->and($requestBody)->toContain('test payload')
            ->and($requestBody)->toContain('name="source"')
            ->and($requestBody)->toContain('machine-01')
            ->and($requestBody)->toContain('name="file_timestamp"')
            ->and($requestBody)->toContain('2026-06-10T10:00:00+08:00')
            ->and($requestBody)->toContain('name="file_size"');
    } finally {
        removeTestDirectory($root);
    }
});
