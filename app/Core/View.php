<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    /** @var array<string,mixed> */
    private static array $shared = [];

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    public static function render(string $template, array $data = [], string $layout = 'public'): string
    {
        $data = array_merge(self::$shared, $data);
        $data['authUser'] = Auth::user();
        $data['flashes'] = Session::flashes();
        $data['validationErrors'] = Session::pullErrors();
        $data['old'] = Session::oldInput();

        // Helpers old()/error_for() read these globals from inside templates.
        $GLOBALS['__view_old'] = $data['old'];
        $GLOBALS['__view_errors'] = $data['validationErrors'];

        $content = self::capture(BASE_PATH . '/templates/pages/' . $template . '.php', $data);
        $data['validationErrors'] = [];
        $GLOBALS['__view_errors'] = [];
        if ($layout === 'none') {
            return $content;
        }
        $data['content'] = $content;
        return self::capture(BASE_PATH . '/templates/layouts/' . $layout . '.php', $data);
    }

    public static function partial(string $template, array $data = []): string
    {
        return self::capture(BASE_PATH . '/templates/partials/' . $template . '.php', array_merge(self::$shared, $data));
    }

    private static function capture(string $file, array $data): string
    {
        if (!is_file($file)) {
            throw new HttpException(500, 'Template not found: ' . basename($file));
        }
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
