<?php

declare(strict_types=1);

namespace App\Upload;

use App\Config\Config;
use App\Scanner\FileCandidate;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Component\HttpClient\NativeHttpClient;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class HttpUploader implements Uploader
{
    private readonly HttpClientInterface $httpClient;

    public function __construct(
        private readonly Config $config,
        ?HttpClientInterface $httpClient = null,
    ) {
        $this->httpClient = $httpClient ?? new NativeHttpClient;
    }

    public function upload(FileCandidate $file): UploadResponse
    {
        $fields = array_map(
            static fn (bool|float|int|string $value): string => (string) $value,
            $this->config->httpFields,
        );
        $fields[$this->config->fileField] = DataPart::fromPath(
            $file->path,
            $file->name,
            mime_content_type($file->path) ?: 'application/octet-stream',
        );
        $fields['file_timestamp'] = (new DateTimeImmutable('@'.$file->fileTimestamp))
            ->setTimezone(new DateTimeZone($this->config->timezone))
            ->format(DATE_ATOM);
        $fields['file_size'] = (string) $file->size;

        $formData = new FormDataPart($fields);
        $headers = [
            ...$this->config->httpHeaders,
            ...$formData->getPreparedHeaders()->toArray(),
        ];

        try {
            $response = $this->httpClient->request('POST', $this->config->uploadUrl, [
                'headers' => $headers,
                'body' => $formData->bodyToIterable(),
                'timeout' => $this->config->connectTimeoutSeconds,
                'max_duration' => $this->config->timeoutSeconds,
                'max_redirects' => 0,
            ]);
            $httpStatus = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (TransportExceptionInterface $exception) {
            return new UploadResponse(false, 0, '', $exception->getMessage());
        }

        return new UploadResponse(
            in_array($httpStatus, $this->config->successStatusCodes, true),
            $httpStatus,
            $body,
            '',
        );
    }
}
