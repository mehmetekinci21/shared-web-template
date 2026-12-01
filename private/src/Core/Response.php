<?php

declare(strict_types=1);

namespace App\Core;

use JsonException;
use stdClass;

final class Response
{
    /** @param array<string, string> $headers */
    private function __construct(
        private readonly int $status,
        private readonly string $body,
        private readonly array $headers,
    ) {
    }

    public static function success(mixed $data, mixed $meta = null): self
    {
        return self::fromEnvelope(200, [
            'ok' => true,
            'data' => $data,
            'meta' => $meta ?? new stdClass(),
            'error' => null,
        ]);
    }

    /** @param array<string, string> $additionalHeaders */
    public static function error(
        int $status,
        string $code,
        string $message,
        array $additionalHeaders = [],
    ): self {
        return self::fromEnvelope($status, [
            'ok' => false,
            'data' => null,
            'meta' => new stdClass(),
            'error' => [
                'code' => $code,
                'message' => $message,
                'fields' => new stdClass(),
            ],
        ], $additionalHeaders);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function withoutBody(): self
    {
        return new self($this->status, '', $this->headers);
    }

    public function emit(bool $headRequest = false): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value, true);
        }

        if (!$headRequest) {
            echo $this->body;
        }
    }

    /**
     * @param array<string, mixed> $envelope
     * @param array<string, string> $additionalHeaders
     */
    private static function fromEnvelope(
        int $status,
        array $envelope,
        array $additionalHeaders = [],
    ): self {
        $body = json_encode(
            $envelope,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return new self(
            $status,
            $body,
            array_replace($additionalHeaders, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
                'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            ]),
        );
    }
}
