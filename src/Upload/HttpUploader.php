<?php

declare(strict_types=1);

namespace App\Upload;

use App\Config\Config;
use App\Scanner\FileCandidate;
use CURLFile;
use DateTimeImmutable;
use DateTimeZone;

final class HttpUploader implements Uploader
{
    public function __construct(private readonly Config $config) {}

    public function upload(FileCandidate $file): UploadResponse
    {
        $handle = curl_init($this->config->uploadUrl);
        if ($handle === false) {
            throw new \RuntimeException('Unable to initialize curl.');
        }

        $headers = [];
        foreach ($this->config->httpHeaders as $name => $value) {
            $headers[] = "{$name}: {$value}";
        }
        $fields = $this->config->httpFields;
        $fields[$this->config->fileField] = new CURLFile(
            $file->path,
            mime_content_type($file->path) ?: 'application/octet-stream',
            $file->name,
        );
        $fields['file_timestamp'] = (new DateTimeImmutable('@'.$file->fileTimestamp))
            ->setTimezone(new DateTimeZone($this->config->timezone))
            ->format(DATE_ATOM);
        $fields['file_size'] = (string) $file->size;

        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $fields,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $this->config->connectTimeoutSeconds,
            CURLOPT_TIMEOUT => $this->config->timeoutSeconds,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $body = curl_exec($handle);
        $error = curl_error($handle);
        $httpStatus = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return new UploadResponse(
            $body !== false && in_array($httpStatus, $this->config->successStatusCodes, true),
            $httpStatus,
            $body === false ? '' : $body,
            $error,
        );
    }
}
