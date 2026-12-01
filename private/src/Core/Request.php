<?php

declare(strict_types=1);

namespace App\Core;

use JsonException;
use RuntimeException;

final class RequestException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $errorCode,
    ) {
        parent::__construct($errorCode);
    }
}

final class Request
{
    public const int DEFAULT_MAX_BODY_BYTES = 1_048_576;

    private readonly string $method;

    private readonly string $path;

    /** @var array<array-key, mixed> */
    private readonly array $query;

    /** @var array<array-key, mixed> */
    private array $form;

    private bool $hasJsonBody;

    private mixed $jsonBody;

    /**
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $form
     */
    public function __construct(
        string $method,
        string $uri,
        array $query = [],
        array $form = [],
        string $contentType = '',
        string $rawBody = '',
        int $maxBodyBytes = self::DEFAULT_MAX_BODY_BYTES,
    ) {
        self::assertBodyLimit($maxBodyBytes);

        if (strlen($rawBody) > $maxBodyBytes) {
            throw new RequestException(413, 'PAYLOAD_TOO_LARGE');
        }

        $this->method = strtoupper($method);

        $parsedUri = parse_url($uri);
        $path = is_array($parsedUri) ? ($parsedUri['path'] ?? '/') : '/';
        $this->path = $path !== '' ? $path : '/';

        $uriQuery = [];
        if (is_array($parsedUri) && isset($parsedUri['query'])) {
            parse_str($parsedUri['query'], $uriQuery);
        }
        $this->query = array_replace($uriQuery, $query);

        $mediaType = strtolower(trim(explode(';', $contentType, 2)[0]));
        $this->hasJsonBody = false;
        $this->jsonBody = null;
        $this->form = $form;

        if ($rawBody === '' && $mediaType === '') {
            return;
        }

        if ($mediaType !== 'application/json' && $mediaType !== 'application/x-www-form-urlencoded') {
            throw new RequestException(415, 'UNSUPPORTED_MEDIA_TYPE');
        }

        if ($rawBody === '') {
            return;
        }

        if ($mediaType === 'application/json') {
            try {
                $this->jsonBody = json_decode($rawBody, false, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RequestException(400, 'INVALID_JSON');
            }

            $this->hasJsonBody = true;
            return;
        }

        parse_str($rawBody, $parsedForm);
        $this->form = $parsedForm;
    }

    /**
     * Read at most maxBodyBytes + 1 bytes from the request stream.
     *
     * @param resource|null $inputStream Optional stream used by focused tests.
     */
    public static function fromGlobals(
        int $maxBodyBytes = self::DEFAULT_MAX_BODY_BYTES,
        mixed $inputStream = null,
    ): self {
        self::assertBodyLimit($maxBodyBytes);

        $ownsStream = $inputStream === null;
        $stream = $inputStream;

        if ($ownsStream) {
            $stream = fopen('php://input', 'rb');
        }

        if (!is_resource($stream)) {
            throw new RuntimeException('Unable to read the request body.');
        }

        try {
            $rawBody = stream_get_contents($stream, $maxBodyBytes + 1);
        } finally {
            if ($ownsStream) {
                fclose($stream);
            }
        }

        if (!is_string($rawBody)) {
            throw new RuntimeException('Unable to read the request body.');
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        return new self(
            is_string($method) ? $method : 'GET',
            is_string($uri) ? $uri : '/',
            $_GET,
            $_POST,
            is_string($contentType) ? $contentType : '',
            $rawBody,
            $maxBodyBytes,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** @return array<array-key, mixed> */
    public function query(): array
    {
        return $this->query;
    }

    /** @return array<array-key, mixed> */
    public function form(): array
    {
        return $this->form;
    }

    public function hasJsonBody(): bool
    {
        return $this->hasJsonBody;
    }

    public function jsonBody(): mixed
    {
        return $this->jsonBody;
    }

    private static function assertBodyLimit(int $maxBodyBytes): void
    {
        if ($maxBodyBytes < 0 || $maxBodyBytes >= PHP_INT_MAX) {
            throw new RuntimeException('The request body limit is invalid.');
        }
    }
}
