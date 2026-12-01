<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use InvalidArgumentException;

final class Router
{
    /**
     * @var array<string, array<string, Closure(Request): Response>>
     */
    private array $routes = [];

    /** @param callable(Request): Response $handler */
    public function map(string $method, string $path, callable $handler): void
    {
        $method = strtoupper($method);

        if ($path === '' || $path[0] !== '/' || str_contains($path, '?')) {
            throw new InvalidArgumentException('Routes require an exact absolute path.');
        }

        if (preg_match('/^[A-Z]+$/', $method) !== 1) {
            throw new InvalidArgumentException('The route method is invalid.');
        }

        $this->routes[$path][$method] = Closure::fromCallable($handler);
    }

    public function dispatch(Request $request): Response
    {
        $pathRoutes = $this->routes[$request->path()] ?? null;
        $isHeadRequest = $request->method() === 'HEAD';

        if ($pathRoutes === null) {
            $response = Response::error(404, 'NOT_FOUND', 'Route not found.');
            return $isHeadRequest ? $response->withoutBody() : $response;
        }

        $method = $request->method();
        $handler = $isHeadRequest
            ? ($pathRoutes['HEAD'] ?? $pathRoutes['GET'] ?? null)
            : ($pathRoutes[$method] ?? null);

        if ($handler instanceof Closure) {
            $response = $handler($request);
            return $isHeadRequest ? $response->withoutBody() : $response;
        }

        $allowedMethods = array_keys($pathRoutes);
        if (isset($pathRoutes['GET']) && !isset($pathRoutes['HEAD'])) {
            $allowedMethods[] = 'HEAD';
        }

        $methodOrder = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];
        usort(
            $allowedMethods,
            static function (string $left, string $right) use ($methodOrder): int {
                $leftPosition = array_search($left, $methodOrder, true);
                $rightPosition = array_search($right, $methodOrder, true);

                return ($leftPosition === false ? PHP_INT_MAX : $leftPosition)
                    <=> ($rightPosition === false ? PHP_INT_MAX : $rightPosition);
            },
        );

        $response = Response::error(
            405,
            'METHOD_NOT_ALLOWED',
            'Method not allowed.',
            ['Allow' => implode(', ', $allowedMethods)],
        );

        return $isHeadRequest ? $response->withoutBody() : $response;
    }
}
