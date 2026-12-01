<?php
declare(strict_types=1);

namespace App\Core;

final class HttpException extends \RuntimeException
{
    public function __construct(private readonly int $statusCode, string $message = '')
    {
        parent::__construct($message !== '' ? $message : self::defaultMessage($statusCode), $statusCode);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    private static function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => 'The request could not be understood.',
            401 => 'Authentication is required.',
            403 => 'You do not have permission to perform this action.',
            404 => 'The page you requested could not be found.',
            405 => 'That action is not allowed here.',
            409 => 'The request conflicts with the current state.',
            419 => 'Your session has expired. Please refresh and try again.',
            422 => 'The submitted information is invalid.',
            429 => 'Too many requests. Please slow down and try again.',
            503 => 'The service is temporarily unavailable.',
            default => 'Something went wrong.',
        };
    }
}
