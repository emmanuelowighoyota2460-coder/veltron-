<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Services\PaymentService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\WebhookService;

final class WebhookController extends Controller
{
    public function __construct(
        Request $request,
        private readonly WebhookService $webhooks,
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways
    ) {
        parent::__construct($request);
    }

    public function tudowebs(): Response
    {
        $headers = [
            'x-webhook-signature' => $this->request->header('x-webhook-signature'),
            'x-webhook-timestamp' => $this->request->header('x-webhook-timestamp'),
        ];
        $headers = array_filter($headers, static fn ($value): bool => $value !== null);

        $result = $this->webhooks->handleTudowebs($this->request->rawBody(), $headers);
        return Response::json($result['body'], $result['status']);
    }

    public function payment(string $gateway): Response
    {
        $handler = $this->gateways->get($gateway);
        if ($handler === null) {
            return Response::json(['error' => 'unknown_gateway'], 404);
        }

        $headers = [
            'verif-hash' => $this->request->header('verif-hash'),
            'x-paystack-signature' => $this->request->header('x-paystack-signature'),
        ];
        $event = $handler->verifyWebhook($this->request->rawBody(), $headers);
        if ($event === null) {
            Logger::warning('payments', 'Invalid payment webhook signature', ['gateway' => $gateway]);
            return Response::json(['error' => 'invalid_signature'], 401);
        }

        try {
            $exists = Database::first(
                'SELECT id, status FROM payment_webhook_events WHERE gateway = :gateway AND event_id = :event',
                ['gateway' => $gateway, 'event' => $event['event_id']]
            );
            if ($exists !== null && $exists['status'] === 'processed') {
                return Response::json(['received' => true, 'duplicate' => true], 200);
            }
            if ($exists === null) {
                Database::insert('payment_webhook_events', [
                    'gateway' => $gateway,
                    'event_id' => $event['event_id'],
                    'reference' => $event['reference'],
                    'payload' => substr($this->request->rawBody(), 0, 65000),
                    'status' => 'received',
                    'created_at' => now(),
                ]);
            }

            if ($event['status'] !== 'success' || $event['reference'] === null) {
                Database::execute(
                    "UPDATE payment_webhook_events SET status = 'ignored', processed_at = :now WHERE gateway = :gateway AND event_id = :event",
                    ['now' => now(), 'gateway' => $gateway, 'event' => $event['event_id']]
                );
                return Response::json(['received' => true], 200);
            }

            $result = $this->payments->verifyAndConfirm($gateway, (string) $event['reference']);
            Database::execute(
                'UPDATE payment_webhook_events SET status = :status, processed_at = :now WHERE gateway = :gateway AND event_id = :event',
                [
                    'status' => $result['ok'] ? 'processed' : 'failed',
                    'now' => now(),
                    'gateway' => $gateway,
                    'event' => $event['event_id'],
                ]
            );

            return Response::json(
                ['received' => true, 'status' => $result['status']],
                $result['ok'] || $result['status'] === 'pending' ? 200 : 202
            );
        } catch (\Throwable $e) {
            Logger::error('payments', 'Payment webhook failed', ['gateway' => $gateway, 'exception' => $e->getMessage()]);
            return Response::json(['error' => 'processing_failed'], 500);
        }
    }
}
