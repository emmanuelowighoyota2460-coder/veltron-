<?php
declare(strict_types=1);

namespace App\Services\Payments;

interface PaymentGateway
{
    public function slug(): string;

    public function label(): string;

    /** A gateway is usable only when every credential it needs is configured. */
    public function isConfigured(): bool;

    /**
     * Start a deposit. Returns a checkout URL when the gateway hosts payment,
     * or instructions for a manual transfer.
     *
     * @return array{ok:bool,checkout_url:?string,instructions:?string,reference:?string,message:string}
     */
    public function initialize(array $deposit, array $user): array;

    /**
     * Server-side verification of a payment reference. Never trust a redirect or
     * webhook body alone: the amount and status must be confirmed with the gateway.
     *
     * @return array{ok:bool,status:string,amount_minor:int,currency:string,gateway_reference:?string,event_id:?string,message:string}
     */
    public function verifyPayment(string $reference): array;

    /**
     * Validate an incoming webhook with the gateway's signature scheme.
     *
     * @return array{event_id:string,reference:?string,status:string}|null null when the signature is invalid
     */
    public function verifyWebhook(string $rawBody, array $headers): ?array;
}
