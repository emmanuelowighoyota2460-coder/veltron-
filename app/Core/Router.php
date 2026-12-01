<?php
declare(strict_types=1);

namespace App\Core;

use Closure;

final class Router
{
    /** @var array<int,array{method:string,pattern:string,regex:string,handler:mixed,middleware:array<int,string>,csrf:bool}> */
    private array $routes = [];

    public function __construct(private readonly Container $container)
    {
    }

    public function get(string $path, mixed $handler, array $middleware = [], bool $csrf = true): void
    {
        $this->add('GET', $path, $handler, $middleware, $csrf);
    }

    public function post(string $path, mixed $handler, array $middleware = [], bool $csrf = true): void
    {
        $this->add('POST', $path, $handler, $middleware, $csrf);
    }

    public function put(string $path, mixed $handler, array $middleware = [], bool $csrf = true): void
    {
        $this->add('PUT', $path, $handler, $middleware, $csrf);
    }

    public function delete(string $path, mixed $handler, array $middleware = [], bool $csrf = true): void
    {
        $this->add('DELETE', $path, $handler, $middleware, $csrf);
    }

    private function add(string $method, string $path, mixed $handler, array $middleware, bool $csrf): void
    {
        $normalised = '/' . trim($path, '/');
        if ($normalised !== '/') {
            $normalised = rtrim($normalised, '/');
        }
        $regex = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $normalised);
        $this->routes[] = [
            'method' => $method,
            'pattern' => $normalised,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'middleware' => $middleware,
            'csrf' => $csrf,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path(), $matches)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $request->method()) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            if (!in_array($request->method(), ['GET', 'HEAD'], true) && $route['csrf']) {
                if (!Csrf::verify($request->header('x-csrf-token') ?? $request->input('_token'))) {
                    Logger::warning('security', 'CSRF token mismatch', ['path' => $request->path(), 'ip' => $request->ip()]);
                    if ($request->wantsJson()) {
                        return Response::json(['error' => 'csrf_failed', 'message' => 'Your session expired. Please refresh the page.'], 419);
                    }
                    Session::flash('danger', 'Your session expired. Please refresh the page and try again.');
                    return Response::redirect(url('/'));
                }
            }

            $destination = function (Request $req) use ($route, $params): Response {
                return $this->invoke($route['handler'], $params);
            };

            $pipeline = array_reduce(
                array_reverse($route['middleware']),
                fn (Closure $next, string $middleware): Closure => $this->wrap($middleware, $next),
                $destination
            );

            return $pipeline($request);
        }

        if ($pathMatched) {
            throw new HttpException(405);
        }
        throw new HttpException(404);
    }

    private function invoke(mixed $handler, array $params): Response
    {
        if (is_array($handler)) {
            [$class, $method] = $handler;
            $instance = $this->container->get($class);
            $result = $instance->{$method}(...array_values($params));
        } elseif (is_callable($handler)) {
            $result = $handler(...array_values($params));
        } else {
            throw new HttpException(500, 'Invalid route handler.');
        }

        if ($result instanceof Response) {
            return $result;
        }
        if (is_string($result)) {
            return Response::html($result);
        }
        if (is_array($result)) {
            return Response::json($result);
        }
        throw new HttpException(500, 'Route handler returned no response.');
    }

    /** @param Closure(Request):Response $next */
    private function wrap(string $middlewareClass, Closure $next): Closure
    {
        return function (Request $request) use ($middlewareClass, $next): Response {
            $middleware = $this->container->get($middlewareClass);
            if (!method_exists($middleware, 'handle')) {
                throw new HttpException(500, 'Middleware is invalid.');
            }
            return $middleware->handle($request, $next);
        };
    }

}
