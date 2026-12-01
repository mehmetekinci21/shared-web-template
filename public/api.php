<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\RequestException;
use App\Core\Response;
use App\Core\Router;

require_once dirname(__DIR__) . '/private/src/Core/Request.php';
require_once dirname(__DIR__) . '/private/src/Core/Response.php';
require_once dirname(__DIR__) . '/private/src/Core/Router.php';

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? '';
$isHeadRequest = is_string($requestMethod) && strtoupper($requestMethod) === 'HEAD';

try {
    $request = Request::fromGlobals();
    $router = new Router();
    $router->map(
        'GET',
        '/api/v1/health',
        static fn (Request $healthRequest): Response => Response::success(['status' => 'ok']),
    );

    $response = $router->dispatch($request);
    if ($request->method() === 'HEAD') {
        $isHeadRequest = true;
    }
} catch (RequestException $exception) {
    $messages = [
        'INVALID_JSON' => 'Invalid JSON request body.',
        'PAYLOAD_TOO_LARGE' => 'Request body exceeds the allowed size.',
        'UNSUPPORTED_MEDIA_TYPE' => 'Unsupported media type.',
    ];
    $response = Response::error(
        $exception->httpStatus,
        $exception->errorCode,
        $messages[$exception->errorCode] ?? 'Invalid request.',
    );
} catch (\Throwable) {
    $response = Response::error(
        500,
        'INTERNAL_ERROR',
        'An unexpected error occurred.',
    );
}

$response->emit($isHeadRequest);
if ($isHeadRequest) {
    exit;
}
