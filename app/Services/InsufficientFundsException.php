<?php
declare(strict_types=1);

namespace App\Services;

final class InsufficientFundsException extends \RuntimeException
{
    public function __construct(string $message = 'Your available wallet balance is too low for this transaction.')
    {
        parent::__construct($message);
    }
}
