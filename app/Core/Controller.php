<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    public function __construct(protected Request $request)
    {
    }

    protected function view(string $template, array $data = [], string $layout = 'public'): Response
    {
        return Response::html(View::render($template, $data, $layout));
    }

    protected function redirect(string $path, int $status = 302): Response
    {
        return Response::redirect(url($path), $status);
    }

    protected function back(string $fallback = '/dashboard'): Response
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $host = parse_url((string) Config::get('app.url'), PHP_URL_HOST);
        $refHost = $referer !== '' ? parse_url($referer, PHP_URL_HOST) : null;
        if ($referer !== '' && $refHost === $host) {
            return Response::redirect($referer);
        }
        return $this->redirect($fallback);
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function validate(array $rules): array
    {
        return $this->request->validate($rules);
    }

    protected function user(): ?array
    {
        return Auth::user();
    }

    protected function requireUser(): array
    {
        $user = Auth::user();
        if ($user === null) {
            throw new HttpException(401, 'Please sign in to continue.');
        }
        return $user;
    }

    protected function flash(string $type, string $message): void
    {
        Session::flash($type, $message);
    }

    protected function abort(int $status, string $message = ''): never
    {
        throw new HttpException($status, $message);
    }

    protected function authorize(string $permission): void
    {
        if (!Auth::can($permission)) {
            throw new HttpException(403, 'You do not have permission to perform this action.');
        }
    }

    /** Persist old input + validation errors, then redirect back. */
    protected function failedValidation(ValidationException $e): Response
    {
        Session::errors($e->errors());
        Session::flashInput($this->request->all());
        $this->flash('danger', array_values($e->errors())[0] ?? 'Please check the form and try again.');
        return $this->back();
    }
}
