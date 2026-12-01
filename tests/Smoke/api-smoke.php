<?php

declare(strict_types=1);

/** @throws RuntimeException */
function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$projectRoot = dirname(__DIR__, 2);
$publicDirectory = $projectRoot . '/public';
$listener = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if ($listener === false) {
    throw new RuntimeException('Could not reserve a loopback port.');
}

$address = stream_socket_get_name($listener, false);
fclose($listener);
if (!is_string($address) || !str_contains($address, ':')) {
    throw new RuntimeException('Could not determine the loopback port.');
}

$port = substr($address, strrpos($address, ':') + 1);
$baseUrl = 'http://127.0.0.1:' . $port;
$process = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $publicDirectory, $publicDirectory . '/api.php'],
    [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ],
    $pipes,
    $projectRoot,
);

if (!is_resource($process)) {
    throw new RuntimeException('Could not start the loopback PHP development server.');
}

fclose($pipes[0]);
stream_set_blocking($pipes[1], false);
stream_set_blocking($pipes[2], false);

/**
 * @return array{body: string, headers: list<string>, status: int}
 *
 * @throws RuntimeException
 */
$request = static function (string $method, string $path, ?string $contentType = null, ?string $body = null) use ($baseUrl): array {
    $headers = [];
    if ($contentType !== null) {
        $headers[] = 'Content-Type: ' . $contentType;
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body ?? '',
            'ignore_errors' => true,
            'timeout' => 3,
        ],
    ]);

    $responseBody = @file_get_contents($baseUrl . $path, false, $context);
    $responseHeaders = $http_response_header ?? [];
    if (!is_string($responseBody) || $responseHeaders === []) {
        throw new RuntimeException('The loopback API did not return an HTTP response.');
    }

    $status = 0;
    if (preg_match('/\s(\d{3})(?:\s|$)/', $responseHeaders[0], $matches) === 1) {
        $status = (int) $matches[1];
    }

    return ['body' => $responseBody, 'headers' => $responseHeaders, 'status' => $status];
};

/** @param list<string> $headers */
$hasHeader = static function (array $headers, string $expected) : bool {
    foreach ($headers as $header) {
        if (strcasecmp($header, $expected) === 0) {
            return true;
        }
    }

    return false;
};

try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $serverOutput = stream_get_contents($pipes[1]);
        $serverErrors = stream_get_contents($pipes[2]);
        unset($serverOutput, $serverErrors);

        $probe = @file_get_contents($baseUrl . '/api/v1/health');
        if (is_string($probe)) {
            $ready = true;
            break;
        }

        usleep(100_000);
    }
    expect($ready, 'The PHP development server did not become ready on loopback.');

    $health = $request('GET', '/api/v1/health');
    expect($health['status'] === 200, 'Health endpoint must return 200.');
    $payload = json_decode($health['body']);
    expect(
        $payload instanceof stdClass
        && $payload->ok === true
        && $payload->data->status === 'ok'
        && $payload->meta instanceof stdClass
        && $payload->error === null,
        'Health endpoint must return the standard response envelope.',
    );

    foreach (
        [
            'Content-Type: application/json; charset=utf-8',
            'Cache-Control: no-store',
            'X-Content-Type-Options: nosniff',
            'Referrer-Policy: no-referrer',
            "Content-Security-Policy: default-src 'none'; frame-ancestors 'none'",
        ] as $requiredHeader
    ) {
        expect($hasHeader($health['headers'], $requiredHeader), 'Missing API security header: ' . $requiredHeader);
    }

    $head = $request('HEAD', '/api/v1/health');
    expect($head['status'] === 200 && $head['body'] === '', 'HEAD must match GET status and omit its body.');

    $headError = $request('HEAD', '/api/v1/health', 'application/json', '{');
    expect($headError['status'] === 400 && $headError['body'] === '', 'HEAD errors must also omit their body.');

    $missing = $request('GET', '/api/v1/missing');
    expect($missing['status'] === 404, 'Unknown paths must return 404.');

    $methodNotAllowed = $request('POST', '/api/v1/health');
    expect($methodNotAllowed['status'] === 405, 'Wrong methods must return 405.');
    expect($hasHeader($methodNotAllowed['headers'], 'Allow: GET, HEAD'), '405 responses must include Allow.');

    $invalidJson = $request('POST', '/api/v1/health', 'application/json', '{');
    $invalidPayload = json_decode($invalidJson['body']);
    expect(
        $invalidJson['status'] === 400
        && $invalidPayload instanceof stdClass
        && $invalidPayload->error->code === 'INVALID_JSON',
        'Malformed JSON must return its stable client error.',
    );

    $unsupportedMedia = $request('POST', '/api/v1/health', 'text/plain', 'status=ok');
    $unsupportedPayload = json_decode($unsupportedMedia['body']);
    expect(
        $unsupportedMedia['status'] === 415
        && $unsupportedPayload instanceof stdClass
        && $unsupportedPayload->error->code === 'UNSUPPORTED_MEDIA_TYPE',
        'Unsupported media types must return their stable client error.',
    );

    $oversizedBody = str_repeat('x', 1_048_577);
    $oversized = $request('POST', '/api/v1/health', 'application/json', $oversizedBody);
    $oversizedPayload = json_decode($oversized['body']);
    expect(
        $oversized['status'] === 413
        && $oversizedPayload instanceof stdClass
        && $oversizedPayload->error->code === 'PAYLOAD_TOO_LARGE',
        'Oversized request bodies must return their stable client error.',
    );

    printf("[ OK ] Loopback HTTP smoke passed on 127.0.0.1:%s.\n", $port);
} finally {
    proc_terminate($process);
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
}
