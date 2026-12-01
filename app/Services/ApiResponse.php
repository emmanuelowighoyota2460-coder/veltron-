<?php
declare(strict_types=1);

namespace App\Services;

final class ApiResponse
{
    public function __construct(
        public readonly int $status,
        public readonly array $data,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        public readonly int $retryAfter = 0,
        public readonly int $durationMs = 0,
        public readonly ?string $requestId = null
    ) {
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function isPlanError(): bool
    {
        return $this->errorCode !== null && str_ends_with($this->errorCode, '_not_in_plan');
    }

    public function isPriceChanged(): bool
    {
        return $this->errorCode === 'price_changed';
    }

    public function currentPriceUsd(): ?float
    {
        $price = $this->data['price_usd'] ?? ($this->data['current_price_usd'] ?? null);
        return is_numeric($price) ? (float) $price : null;
    }

    public function message(): string
    {
        if ($this->errorMessage !== null && $this->errorMessage !== '') {
            return $this->errorMessage;
        }
        return match ($this->status) {
            401 => 'The API key was rejected. Check the configured key.',
            403 => 'This service is not included in the current API plan.',
            402 => 'The provider wallet balance is too low for this request.',
            404 => 'The provider could not find that resource.',
            409 => 'The provider reported a conflict for this request.',
            422 => 'The provider rejected one or more fields.',
            429 => 'The provider rate limit was reached. Please try again shortly.',
            502, 503, 424 => 'The provider could not complete this request.',
            default => 'The provider request failed.',
        };
    }
}
