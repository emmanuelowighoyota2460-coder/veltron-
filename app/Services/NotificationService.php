<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;

final class NotificationService
{
    public function __construct(private readonly MailService $mail)
    {
    }

    /**
     * Record an in-app notification and optionally email the user according to
     * their preferences. Never throws: a failed notification must not roll back
     * a financial transaction.
     */
    public function notify(
        int $userId,
        string $type,
        string $title,
        string $body,
        array $data = [],
        bool $email = false
    ): void {
        try {
            Database::insert('notifications', [
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => $data === [] ? null : json_encode($data, JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
            ]);

            if ($email && $this->emailAllowed($userId, $type)) {
                $user = Database::first('SELECT email, name FROM users WHERE id = :id', ['id' => $userId]);
                if ($user !== null) {
                    $this->mail->send(
                        (string) $user['email'],
                        $title . ' — Veltron Digital',
                        $this->mail->template($title, [e($body)], ['label' => 'Open your dashboard', 'url' => url('/dashboard')])
                    );
                }
            }
        } catch (\Throwable $e) {
            Logger::error('notifications', 'Unable to deliver notification', ['exception' => $e->getMessage()]);
        }
    }

    public function notifyAdmins(string $type, string $title, string $body, array $data = []): void
    {
        try {
            foreach (Database::all("SELECT id FROM users WHERE role IN ('admin', 'finance') AND status = 'active'") as $admin) {
                Database::insert('notifications', [
                    'user_id' => (int) $admin['id'],
                    'type' => $type,
                    'title' => $title,
                    'body' => $body,
                    'data' => $data === [] ? null : json_encode($data, JSON_UNESCAPED_SLASHES),
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Logger::error('notifications', 'Unable to notify administrators', ['exception' => $e->getMessage()]);
        }
    }

    public function unreadCount(int $userId): int
    {
        return (int) Database::scalar(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :id AND read_at IS NULL',
            ['id' => $userId]
        );
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $userId, int $limit = 8): array
    {
        return Database::all(
            'SELECT * FROM notifications WHERE user_id = :id ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)),
            ['id' => $userId]
        );
    }

    /** @return array<string,bool> */
    public function preferences(int $userId): array
    {
        $row = Database::first('SELECT preferences, email_opt_in FROM notification_preferences WHERE user_id = :id', ['id' => $userId]);
        $defaults = [
            'inapp_transactions' => true,
            'inapp_orders' => true,
            'inapp_security' => true,
            'inapp_savings' => true,
            'email_transactions' => true,
            'email_orders' => true,
            'email_security' => true,
            'email_savings' => true,
            'email_product' => false,
        ];
        if ($row === null) {
            return $defaults;
        }
        $stored = json_decode((string) ($row['preferences'] ?? '{}'), true);
        if (!is_array($stored)) {
            $stored = [];
        }
        return array_merge($defaults, array_intersect_key($stored, $defaults));
    }

    public function updatePreferences(int $userId, array $preferences): void
    {
        $allowed = $this->preferences($userId);
        $clean = [];
        foreach (array_keys($allowed) as $key) {
            $clean[$key] = (bool) ($preferences[$key] ?? false);
        }
        $existing = Database::first('SELECT id FROM notification_preferences WHERE user_id = :id', ['id' => $userId]);
        $payload = [
            'preferences' => json_encode($clean),
            'email_opt_in' => $clean['email_transactions'] || $clean['email_security'] ? 1 : 0,
            'updated_at' => now(),
        ];
        if ($existing === null) {
            $payload['user_id'] = $userId;
            $payload['created_at'] = now();
            Database::insert('notification_preferences', $payload);
            return;
        }
        Database::update('notification_preferences', $payload, 'user_id = :id', ['id' => $userId]);
    }

    public function emailAllowed(int $userId, string $type): bool
    {
        $preferences = $this->preferences($userId);
        if (str_starts_with($type, 'security') || str_contains($type, 'password') || str_contains($type, 'two_factor')) {
            return $preferences['email_security'];
        }
        if (str_starts_with($type, 'order')) {
            return $preferences['email_orders'];
        }
        if (str_starts_with($type, 'savings')) {
            return $preferences['email_savings'];
        }
        if (str_contains($type, 'product') || str_contains($type, 'marketing')) {
            return $preferences['email_product'];
        }
        return $preferences['email_transactions'];
    }
}
