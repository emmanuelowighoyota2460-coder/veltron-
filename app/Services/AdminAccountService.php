<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use Throwable;

/**
 * Single source of truth for administrator provisioning.
 *
 * Both `php bin/console admin:create` and the InfinityFree web installer call
 * this service, so validation, promotion and wallet creation cannot drift.
 */
final class AdminAccountService
{
    public const MIN_PASSWORD_LENGTH = 10;

    /**
     * Create an administrator, or promote an existing account with that email.
     *
     * @return array{ok:bool,message:string,created:bool,user_id:int|null}
     */
    public function createOrPromote(string $email, string $password, string $name = 'Platform Administrator'): array
    {
        $email = strtolower(trim($email));
        $name = trim($name);
        if ($name === '') {
            $name = 'Platform Administrator';
        }

        $invalid = $this->validateInput($email, $password);
        if ($invalid !== null) {
            return $this->failure($invalid);
        }

        $existing = Database::first('SELECT id FROM users WHERE email = :email', ['email' => $email]);
        if ($existing !== null) {
            $userId = (int) $existing['id'];
            Database::update('users', [
                'name' => $name,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'admin',
                'status' => 'active',
                'email_verified_at' => now(),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $userId]);
            $this->ensureWallet($userId);
            return [
                'ok' => true,
                'message' => 'Existing account promoted to administrator: ' . $email,
                'created' => false,
                'user_id' => $userId,
            ];
        }

        $userId = Database::insert('users', [
            'uuid' => uuid(),
            'name' => $name,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'admin',
            'status' => 'active',
            'email_verified_at' => now(),
            'kyc_status' => 'verified',
            'referral_code' => strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
            'currency' => $this->currency(),
            'timezone' => (string) Config::get('app.timezone', 'UTC'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->ensureWallet($userId);

        return [
            'ok' => true,
            'message' => 'Administrator created: ' . $email,
            'created' => true,
            'user_id' => $userId,
        ];
    }

    /**
     * Validate credentials without touching the database, so a caller can
     * reject bad input before running migrations or writing anything.
     *
     * @return string|null The error to show, or null when the input is valid.
     */
    public function validateInput(string $email, string $password): ?string
    {
        if (!filter_var(strtolower(trim($email)), FILTER_VALIDATE_EMAIL)) {
            return 'Enter a valid administrator email address.';
        }
        if (!$this->passwordIsStrong($password)) {
            return 'The password must be at least ' . self::MIN_PASSWORD_LENGTH . ' characters and include a letter and a number.';
        }
        return null;
    }

    public function passwordIsStrong(string $password): bool
    {
        return strlen($password) >= self::MIN_PASSWORD_LENGTH
            && preg_match('/[A-Za-z]/', $password) === 1
            && preg_match('/[0-9]/', $password) === 1;
    }

    private function ensureWallet(int $userId): void
    {
        try {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM wallets WHERE user_id = :id', ['id' => $userId]);
        } catch (Throwable) {
            return;
        }
        if ($exists > 0) {
            return;
        }
        Database::insert('wallets', [
            'user_id' => $userId,
            'currency' => $this->currency(),
            'balance_minor' => 0,
            'available_minor' => 0,
            'pending_minor' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function currency(): string
    {
        return (string) Config::get('app.currency', 'USD');
    }

    /** @return array{ok:false,message:string,created:false,user_id:null} */
    private function failure(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'created' => false, 'user_id' => null];
    }
}
