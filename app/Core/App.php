<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class App
{
    public static function boot(): Container
    {
        // Publish credentials saved on Admin → Secrets & credentials into the
        // config tree. Environment values always win; a missing table (fresh
        // install) or unreadable value simply leaves the config untouched.
        try {
            \App\Services\SecretsService::applyToConfig();
        } catch (Throwable) {
            // Environment values remain in effect.
        }

        Session::start();

        $container = new Container();
        $container->instance(Container::class, $container);
        $container->instance(Request::class, Request::capture());

        $router = new Router($container);
        $container->instance(Router::class, $router);

        $routes = require BASE_PATH . '/routes/web.php';
        if (is_callable($routes)) {
            $routes($router);
        }

        View::share('appName', (string) Config::get('app.name', 'Veltron Digital'));
        View::share('appTagline', (string) Config::get('app.tagline', 'Your Digital World. One Powerful Platform.'));

        Auth::touch();

        return $container;
    }

    public static function run(Container $container): void
    {
        $request = $container->get(Request::class);

        try {
            $response = $container->get(Router::class)->dispatch($request);
        } catch (ValidationException $e) {
            $response = $request->wantsJson()
                ? Response::json(['error' => 'validation_error', 'errors' => $e->errors()], 422)
                : self::errorPage(422, $e->getMessage(), $e->errors());
        } catch (HttpException $e) {
            $response = $request->wantsJson()
                ? Response::json(['error' => strtolower(str_replace(' ', '_', $e->getMessage()))], $e->statusCode())
                : self::errorPage($e->statusCode(), $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('app', 'Request failed', [
                'path' => $request->path(),
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
            ]);
            $response = $request->wantsJson()
                ? Response::json(['error' => 'server_error'], 500)
                : self::errorPage(500, Config::get('app.debug') ? $e->getMessage() : 'Something went wrong on our side.');
        }

        self::securityHeaders($response)->send();
    }

    private static function securityHeaders(Response $response): Response
    {
        return $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'SAMEORIGIN')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->withHeader('X-Permitted-Cross-Domain-Policies', 'none')
            ->withHeader(
                'Content-Security-Policy',
                "default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self' https://cdn.jsdelivr.net; " .
                "font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'"
            );
    }

    private static function errorPage(int $status, string $message, array $errors = []): Response
    {
        $titles = [
            401 => 'Sign in required',
            403 => 'Access denied',
            404 => 'Page not found',
            405 => 'Method not allowed',
            419 => 'Session expired',
            422 => 'Check your details',
            429 => 'Slow down',
            500 => 'Something went wrong',
            503 => 'Service unavailable',
        ];
        $safe = [
            'title' => $titles[$status] ?? 'Error',
            'status' => $status,
            'message' => $message,
            'errors' => $errors,
            'authUser' => Auth::user(),
            'flashes' => [],
            'validationErrors' => [],
            'old' => [],
            'appName' => (string) Config::get('app.name', 'Veltron Digital'),
            'content' => '',
        ];
        $html = View::render('errors/status', $safe, 'public');
        return Response::html($html, $status);
    }
}
