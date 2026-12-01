<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Logger;

/**
 * RFC 6238 TOTP, one-time backup codes and Telegram verification.
 */
final class TwoFactorService
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** @return array{secret:string,uri:string} */
    public function beginSetup(array $user): array
    {
        $secret = $this->generateSecret();
        $encrypted = Crypto::encrypt($secret);
        $existing = Database::first('SELECT id FROM two_factor_auth WHERE user_id = :id', ['id' => $user['id']]);
        if ($existing === null) {
            Database::insert('two_factor_auth', [
                'user_id' => (int) $user['id'],
                'secret' => $encrypted,
                'enabled' => 0,
                'updated_at' => now(),
            ]);
        } else {
            Database::update('two_factor_auth', [
                'secret' => $encrypted,
                'enabled' => 0,
                'confirmed_at' => null,
                'updated_at' => now(),
            ], 'user_id = :id', ['id' => $user['id']]);
        }
        return ['secret' => $secret, 'uri' => $this->provisioningUri($secret, (string) $user['email'])];
    }

    /** @return array{ok:bool,codes:array<int,string>,message:string} */
    public function confirmSetup(int $userId, string $code): array
    {
        $row = Database::first('SELECT * FROM two_factor_auth WHERE user_id = :id', ['id' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'codes' => [], 'message' => 'Start two-factor setup first.'];
        }
        $secret = Crypto::decrypt((string) $row['secret']);
        if ($secret === null || !$this->verifyCode($secret, $code)) {
            return ['ok' => false, 'codes' => [], 'message' => 'That code is not valid. Check your authenticator app and try again.'];
        }
        Database::update('two_factor_auth', [
            'enabled' => 1,
            'confirmed_at' => now(),
            'updated_at' => now(),
        ], 'user_id = :id', ['id' => $userId]);

        return ['ok' => true, 'codes' => $this->generateBackupCodes($userId), 'message' => 'Two-factor authentication is now active.'];
    }

    public function disable(int $userId): void
    {
        Database::update('two_factor_auth', ['enabled' => 0, 'confirmed_at' => null, 'updated_at' => now()], 'user_id = :id', ['id' => $userId]);
        Database::execute('DELETE FROM backup_codes WHERE user_id = :id', ['id' => $userId]);
    }

    public function isEnabled(int $userId): bool
    {
        return (int) Database::scalar('SELECT enabled FROM two_factor_auth WHERE user_id = :id', ['id' => $userId]) === 1;
    }

    /** Verify a TOTP code, backup code, or Telegram code. */
    public function verifyForLogin(int $userId, string $code): bool
    {
        $code = trim($code);
        if ($code === '') {
            return false;
        }
        $row = Database::first('SELECT * FROM two_factor_auth WHERE user_id = :id', ['id' => $userId]);
        if ($row === null || (int) $row['enabled'] !== 1) {
            return false;
        }

        $secret = Crypto::decrypt((string) $row['secret']);
        if ($secret !== null && $this->verifyCode($secret, $code)) {
            return true;
        }
        if ($this->consumeBackupCode($userId, $code)) {
            return true;
        }
        return $this->verifyTelegramCode($userId, $code);
    }

    /** @return array<int,string> */
    public function generateBackupCodes(int $userId): array
    {
        Database::execute('DELETE FROM backup_codes WHERE user_id = :id', ['id' => $userId]);
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $code = strtoupper(bin2hex(random_bytes(4)));
            $codes[] = substr($code, 0, 4) . '-' . substr($code, 4, 4);
            Database::insert('backup_codes', [
                'user_id' => $userId,
                'code_hash' => password_hash($this->normaliseBackupCode($code), PASSWORD_DEFAULT),
                'created_at' => now(),
            ]);
        }
        return $codes;
    }

    private function consumeBackupCode(int $userId, string $code): bool
    {
        $normalised = $this->normaliseBackupCode($code);
        if ($normalised === '') {
            return false;
        }
        $rows = Database::all('SELECT id, code_hash FROM backup_codes WHERE user_id = :id AND used_at IS NULL', ['id' => $userId]);
        foreach ($rows as $row) {
            if (password_verify($normalised, (string) $row['code_hash'])) {
                Database::update('backup_codes', ['used_at' => now()], 'id = :id', ['id' => $row['id']]);
                return true;
            }
        }
        return false;
    }

    private function normaliseBackupCode(string $code): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        return strlen($clean) === 8 ? $clean : '';
    }

    // ---------------------------------------------------------------- Telegram

    /**
     * Generate a Telegram verification code and deliver it through the bot when
     * TELEGRAM_BOT_TOKEN is configured.
     *
     * @return array{ok:bool,message:string}
     */
    public function startTelegram(int $userId, string $chatId): array
    {
        $chatId = preg_replace('/[^0-9\-]/', '', $chatId) ?? '';
        if ($chatId === '') {
            return ['ok' => false, 'message' => 'Enter a valid Telegram chat ID.'];
        }
        $token = (string) Config::get('app.telegram.bot_token', '');
        if ($token === '') {
            return ['ok' => false, 'message' => 'Telegram verification is not configured on this platform yet.'];
        }

        $code = (string) random_int(100000, 999999);
        $row = Database::first('SELECT id FROM two_factor_auth WHERE user_id = :id', ['id' => $userId]);
        $payload = [
            'telegram_chat_id' => $chatId,
            'telegram_code_hash' => password_hash($code, PASSWORD_DEFAULT),
            'telegram_expires_at' => date('Y-m-d H:i:s', time() + 600),
            'updated_at' => now(),
        ];
        if ($row === null) {
            $payload['user_id'] = $userId;
            $payload['secret'] = Crypto::encrypt($this->generateSecret());
            $payload['enabled'] = 0;
            Database::insert('two_factor_auth', $payload);
        } else {
            Database::update('two_factor_auth', $payload, 'user_id = :id', ['id' => $userId]);
        }

        $sent = $this->sendTelegramMessage($token, $chatId, "Your Veltron Digital verification code is {$code}. It expires in 10 minutes.");
        if (!$sent) {
            return ['ok' => false, 'message' => 'Telegram could not deliver the code. Check the chat ID and that you have started the bot.'];
        }
        return ['ok' => true, 'message' => 'A verification code was sent to your Telegram account.'];
    }

    public function verifyTelegramCode(int $userId, string $code): bool
    {
        $row = Database::first(
            'SELECT telegram_code_hash, telegram_expires_at FROM two_factor_auth WHERE user_id = :id',
            ['id' => $userId]
        );
        if ($row === null || empty($row['telegram_code_hash']) || empty($row['telegram_expires_at'])) {
            return false;
        }
        if (strtotime((string) $row['telegram_expires_at']) < time()) {
            return false;
        }
        if (!password_verify(trim($code), (string) $row['telegram_code_hash'])) {
            return false;
        }
        Database::update('two_factor_auth', [
            'telegram_code_hash' => null,
            'telegram_expires_at' => null,
        ], 'user_id = :id', ['id' => $userId]);
        return true;
    }

    public function sendTelegramChallenge(int $userId): bool
    {
        $token = (string) Config::get('app.telegram.bot_token', '');
        $row = Database::first('SELECT telegram_chat_id FROM two_factor_auth WHERE user_id = :id', ['id' => $userId]);
        if ($token === '' || $row === null || empty($row['telegram_chat_id'])) {
            return false;
        }
        $code = (string) random_int(100000, 999999);
        Database::update('two_factor_auth', [
            'telegram_code_hash' => password_hash($code, PASSWORD_DEFAULT),
            'telegram_expires_at' => date('Y-m-d H:i:s', time() + 600),
        ], 'user_id = :id', ['id' => $userId]);
        return $this->sendTelegramMessage($token, (string) $row['telegram_chat_id'], "Your Veltron Digital sign-in code is {$code}. It expires in 10 minutes.");
    }

    private function sendTelegramMessage(string $token, string $chatId, string $text): bool
    {
        $ch = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['chat_id' => $chatId, 'text' => $text]),
            CURLOPT_TIMEOUT => 15,
        ]);
        $result = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($result === false || $status !== 200) {
            Logger::warning('two_factor', 'Telegram delivery failed', ['status' => $status]);
            return false;
        }
        return true;
    }

    // ---------------------------------------------------------------- TOTP core

    public function generateSecret(int $length = 32): string
    {
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }
        return $secret;
    }

    public function provisioningUri(string $secret, string $email, string $issuer = 'Veltron Digital'): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
            rawurlencode($issuer),
            rawurlencode($email),
            $secret,
            rawurlencode($issuer)
        );
    }

    public function verifyCode(string $secret, string $code, int $window = 1): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $timeSlice = (int) floor(time() / 30);
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals($this->totp($secret, $timeSlice + $i), $code)) {
                return true;
            }
        }
        return false;
    }

    private function totp(string $secret, int $timeSlice): string
    {
        $key = $this->base32Decode($secret);
        $binaryTime = pack('N*', 0) . pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $binaryTime, $key, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $value = substr($hash, $offset, 4);
        $unpacked = unpack('N', $value);
        $number = ($unpacked[1] ?? 0) & 0x7FFFFFFF;
        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $bits = '';
        foreach (str_split($secret) as $character) {
            $position = strpos(self::ALPHABET, $character);
            if ($position === false) {
                continue;
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }
        $output = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $output .= chr((int) bindec($byte));
            }
        }
        return $output;
    }
}
