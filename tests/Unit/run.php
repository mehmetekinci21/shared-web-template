<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\RequestException;
use App\Core\Response;
use App\Core\Router;

require_once dirname(__DIR__, 2) . '/private/src/Core/Request.php';
require_once dirname(__DIR__, 2) . '/private/src/Core/Response.php';
require_once dirname(__DIR__, 2) . '/private/src/Core/Router.php';

/** @throws RuntimeException */
function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @throws RuntimeException */
function same(mixed $expected, mixed $actual, string $message): void
{
    check($expected === $actual, $message);
}

/** @var list<array{string, Closure(): void}> $tests */
$tests = [];
$tests[] = ['JSON parsing and null distinction', static function (): void {
    $jsonRequest = new Request('post', '/api/v1/items', [], [], 'application/json; charset=utf-8', '{"name":"test"}');
    same('POST', $jsonRequest->method(), 'Request methods must be normalized.');
    check($jsonRequest->hasJsonBody(), 'A JSON object must be marked present.');
    check($jsonRequest->jsonBody() instanceof stdClass, 'JSON objects must remain objects.');

    $emptyRequest = new Request('POST', '/api/v1/items');
    check(!$emptyRequest->hasJsonBody(), 'An empty body must not be a JSON body.');
    same(null, $emptyRequest->jsonBody(), 'An empty body accessor returns null.');

    $nullRequest = new Request('POST', '/api/v1/items', [], [], 'application/json', 'null');
    check($nullRequest->hasJsonBody(), 'JSON null must be distinguished from an empty body.');
    same(null, $nullRequest->jsonBody(), 'JSON null must decode to null.');
}];
$tests[] = ['URL-encoded parsing', static function (): void {
    $request = new Request(
        'POST',
        '/api/v1/items?source=query',
        [],
        [],
        'application/x-www-form-urlencoded',
        'title=hello+world&enabled=1',
    );
    same('query', $request->query()['source'] ?? null, 'URI query parameters must be represented.');
    same('hello world', $request->form()['title'] ?? null, 'URL-encoded values must be parsed.');
    same('1', $request->form()['enabled'] ?? null, 'URL-encoded scalar values must be preserved.');
}];
$tests[] = ['Stable request parsing errors', static function (): void {
    foreach (
        [
            ['application/json', '{', 400, 'INVALID_JSON'],
            ['multipart/form-data; boundary=unit', 'file=x', 415, 'UNSUPPORTED_MEDIA_TYPE'],
        ] as [$contentType, $body, $status, $code]
    ) {
        try {
            new Request('POST', '/api/v1/items', [], [], $contentType, $body);
            throw new RuntimeException('Invalid request input was accepted.');
        } catch (RequestException $exception) {
            same($status, $exception->httpStatus, 'Request errors must use stable statuses.');
            same($code, $exception->errorCode, 'Request errors must use stable codes.');
        }
    }

    try {
        new Request('POST', '/api/v1/items', [], [], 'application/json', '12345', 4);
        throw new RuntimeException('An oversized body was accepted.');
    } catch (RequestException $exception) {
        same(413, $exception->httpStatus, 'Oversized bodies must use 413.');
        same('PAYLOAD_TOO_LARGE', $exception->errorCode, 'Oversized bodies must use a stable code.');
    }
}];
$tests[] = ['Bounded request stream reading ignores Content-Length', static function (): void {
    $originalServer = $_SERVER;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/api/v1/items';
    $_SERVER['CONTENT_TYPE'] = 'application/json';
    $_SERVER['CONTENT_LENGTH'] = '1';

    $stream = fopen('php://memory', 'r+');
    if ($stream === false) {
        throw new RuntimeException('Unable to create an in-memory stream.');
    }

    fwrite($stream, '{"long":"body"}');
    rewind($stream);

    try {
        Request::fromGlobals(4, $stream);
        throw new RuntimeException('An oversized streamed body was accepted.');
    } catch (RequestException $exception) {
        same('PAYLOAD_TOO_LARGE', $exception->errorCode, 'The body limit must be authoritative.');
        same(5, ftell($stream), 'The body reader must consume no more than limit + 1 bytes.');
    } finally {
        fclose($stream);
        $_SERVER = $originalServer;
    }
}];
$tests[] = ['Response envelope, empty objects, headers and encoding failures', static function (): void {
    $response = Response::success(['status' => 'ok']);
    $envelope = json_decode($response->body());
    check($envelope instanceof stdClass, 'The response envelope must be a JSON object.');
    same(true, $envelope->ok, 'Success responses must set ok=true.');
    check($envelope->meta instanceof stdClass, 'Empty meta must serialize as an object.');
    same(null, $envelope->error, 'Success responses must set error=null.');
    same('application/json; charset=utf-8', $response->headers()['Content-Type'] ?? null, 'JSON content type is required.');
    same('no-store', $response->headers()['Cache-Control'] ?? null, 'Responses must not be cached.');
    same('nosniff', $response->headers()['X-Content-Type-Options'] ?? null, 'nosniff is required.');
    same('no-referrer', $response->headers()['Referrer-Policy'] ?? null, 'Referrer-Policy is required.');
    same(
        "default-src 'none'; frame-ancestors 'none'",
        $response->headers()['Content-Security-Policy'] ?? null,
        'The API CSP must match the contract.',
    );

    $error = json_decode(Response::error(400, 'INVALID_JSON', 'Invalid JSON request body.')->body());
    check($error instanceof stdClass && $error->error->fields instanceof stdClass, 'Empty error fields must serialize as an object.');

    try {
        Response::success(NAN);
        throw new RuntimeException('JSON encoding failure was silently accepted.');
    } catch (JsonException) {
        // Expected: encoding errors must remain explicit.
    }
}];
$tests[] = ['Exact routing, 404, 405 Allow and HEAD', static function (): void {
    $router = new Router();
    $calls = 0;
    $router->map('GET', '/api/v1/health', static function () use (&$calls): Response {
        $calls++;
        return Response::success(['status' => 'ok']);
    });
    $router->map('POST', '/api/v1/write', static fn (Request $request): Response => Response::success(null));

    $get = $router->dispatch(new Request('GET', '/api/v1/health'));
    same(200, $get->status(), 'GET must dispatch to its exact route.');
    same(1, $calls, 'A matching handler must run once.');

    $head = $router->dispatch(new Request('HEAD', '/api/v1/health'));
    same(200, $head->status(), 'HEAD must use the GET route status.');
    same('', $head->body(), 'HEAD responses must be bodyless.');
    same($get->headers(), $head->headers(), 'HEAD must preserve GET response headers.');
    same(2, $calls, 'HEAD must invoke the GET handler once.');

    $missing = $router->dispatch(new Request('GET', '/api/v1/missing'));
    same(404, $missing->status(), 'Unknown paths must return 404.');
    same('', $router->dispatch(new Request('HEAD', '/api/v1/missing'))->body(), 'Unknown HEAD paths must be bodyless.');

    $wrongMethod = $router->dispatch(new Request('POST', '/api/v1/health'));
    same(405, $wrongMethod->status(), 'Known paths with an unsupported method must return 405.');
    same('GET, HEAD', $wrongMethod->headers()['Allow'] ?? null, '405 must include the supported methods.');
    $headMethodError = $router->dispatch(new Request('HEAD', '/api/v1/write'));
    same(405, $headMethodError->status(), 'HEAD without a GET route must remain method-not-allowed.');
    same('', $headMethodError->body(), 'HEAD method errors must be bodyless.');
}];

$passed = 0;
foreach ($tests as [$name, $test]) {
    $test();
    $passed++;
    printf("[ OK ] %s\n", $name);
}

printf("Passed %d focused HTTP core tests.\n", $passed);
