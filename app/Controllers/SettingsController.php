<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\AuditService;
use App\Services\MailService;
use App\Services\NotificationService;
use App\Services\SubscriptionService;
use App\Services\TwoFactorService;
use App\Services\WalletService;

final class SettingsController extends Controller
{
    public function __construct(
        Request $request,
        private readonly MailService $mail,
        private readonly TwoFactorService $twoFactor,
        private readonly NotificationService $notifications,
        private readonly SubscriptionService $subscriptions,
        private readonly WalletService $wallet
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $profile = Database::first('SELECT * FROM user_profiles WHERE user_id = :id', ['id' => $user['id']]);

        return $this->view('dashboard/settings', [
            'pageTitle' => 'Settings',
            'user' => $user,
            'profile' => $profile ?? [],
            'wallet' => $this->wallet->walletFor((int) $user['id']),
            'subscription' => $this->subscriptions->current((int) $user['id']),
            'preferences' => $this->notifications->preferences((int) $user['id']),
        ], 'dashboard');
    }

    public function updateProfile(): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate([
                'name' => 'required|min:2|max:120',
                'phone' => 'nullable|phone|max:32',
                'country' => 'nullable|max:2',
                'company' => 'nullable|max:160',
                'business_name' => 'nullable|max:160',
                'tax_id' => 'nullable|max:60',
                'address' => 'nullable|max:255',
                'city' => 'nullable|max:80',
                'state' => 'nullable|max:80',
                'postal_code' => 'nullable|max:20',
                'date_of_birth' => 'nullable|date',
                'bio' => 'nullable|max:1000',
                'timezone' => 'nullable|max:64',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        Database::transaction(function () use ($user, $data): void {
            Database::update('users', [
                'name' => (string) $data['name'],
                'phone' => $data['phone'] ?? null,
                'country' => $data['country'] !== null && $data['country'] !== '' ? strtoupper((string) $data['country']) : null,
                'timezone' => $data['timezone'] ?? $user['timezone'],
                'updated_at' => now(),
            ], 'id = :id', ['id' => $user['id']]);

            $profileData = [
                'company' => $data['company'] ?? null,
                'business_name' => $data['business_name'] ?? null,
                'tax_id' => $data['tax_id'] ?? null,
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'state' => $data['state'] ?? null,
                'postal_code' => $data['postal_code'] ?? null,
                'date_of_birth' => !empty($data['date_of_birth']) ? date('Y-m-d', strtotime((string) $data['date_of_birth'])) : null,
                'bio' => $data['bio'] ?? null,
                'updated_at' => now(),
            ];
            $existing = Database::first('SELECT id FROM user_profiles WHERE user_id = :id', ['id' => $user['id']]);
            if ($existing === null) {
                $profileData['user_id'] = (int) $user['id'];
                Database::insert('user_profiles', $profileData);
            } else {
                Database::update('user_profiles', $profileData, 'user_id = :id', ['id' => $user['id']]);
            }
        });

        Auth::refresh();
        AuditService::log((int) $user['id'], 'profile.updated', 'user', (int) $user['id']);
        Session::flash('success', 'Profile updated.');
        return $this->redirect('/settings');
    }

    public function updatePassword(): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate([
                'current_password' => 'required',
                'password' => 'required|password|confirmed',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        if (!password_verify((string) $this->request->input('current_password'), (string) $user['password_hash'])) {
            Session::flash('danger', 'Your current password is not correct.');
            return $this->redirect('/settings');
        }

        $token = Session::get('_session_token');
        Database::transaction(function () use ($user, $data, $token): void {
            Database::update('users', [
                'password_hash' => password_hash((string) $this->request->input('password'), PASSWORD_DEFAULT),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $user['id']]);
            Database::execute(
                'UPDATE user_sessions SET revoked_at = :now WHERE user_id = :id AND revoked_at IS NULL AND token_hash <> :token',
                ['now' => now(), 'id' => $user['id'], 'token' => is_string($token) ? hash('sha256', $token) : '']
            );
        });

        $this->notifications->notify(
            (int) $user['id'],
            'security.password_changed',
            'Password changed',
            'Your password was changed and other sessions were signed out.',
            [],
            true
        );
        AuditService::log((int) $user['id'], 'security.password_changed', 'user', (int) $user['id']);
        Session::flash('success', 'Password updated. Other devices were signed out.');
        return $this->redirect('/settings');
    }

    public function updateEmail(): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate([
                'current_password' => 'required',
                'email' => 'required|email|max:190',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        if (!password_verify((string) $this->request->input('current_password'), (string) $user['password_hash'])) {
            Session::flash('danger', 'Your current password is not correct.');
            return $this->redirect('/settings');
        }

        $newEmail = strtolower((string) $data['email']);
        if ($newEmail === strtolower((string) $user['email'])) {
            Session::flash('info', 'That is already your email address.');
            return $this->redirect('/settings');
        }
        if (Database::first('SELECT id FROM users WHERE email = :email', ['email' => $newEmail]) !== null) {
            Session::flash('danger', 'That email address is already registered.');
            return $this->redirect('/settings');
        }

        $token = bin2hex(random_bytes(32));
        Database::insert('email_verifications', [
            'user_id' => (int) $user['id'],
            'email' => $newEmail,
            'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + 86400),
            'created_at' => now(),
        ]);

        $this->mail->send(
            $newEmail,
            'Confirm your new Veltron Digital email',
            $this->mail->template('Confirm your new email address', [
                'Hello ' . e((string) $user['name']) . ',',
                'Confirm this address to make it your Veltron Digital sign-in email. Your current email stays active until you confirm.',
            ], ['label' => 'Confirm new email', 'url' => url('/verify-email/' . $token)], 'This link expires in 24 hours.')
        );
        AuditService::log((int) $user['id'], 'security.email_change_requested', 'user', (int) $user['id'], ['new_email' => $newEmail]);

        Session::flash('success', 'A confirmation link was sent to the new address. Your email changes once confirmed.');
        return $this->redirect('/settings');
    }

    public function updatePreferences(): Response
    {
        $user = $this->requireUser();
        $this->notifications->updatePreferences((int) $user['id'], $this->request->all());
        Session::flash('success', 'Notification preferences saved.');
        return $this->redirect('/settings');
    }

    public function security(): Response
    {
        $user = $this->requireUser();
        $twoFactor = Database::first('SELECT * FROM two_factor_auth WHERE user_id = :id', ['id' => $user['id']]);

        return $this->view('dashboard/security', [
            'pageTitle' => 'Security',
            'user' => $user,
            'twoFactor' => $twoFactor,
            'twoFactorEnabled' => (int) ($twoFactor['enabled'] ?? 0) === 1,
            'backupCodesLeft' => (int) Database::scalar(
                'SELECT COUNT(*) FROM backup_codes WHERE user_id = :id AND used_at IS NULL',
                ['id' => $user['id']]
            ),
            'sessions' => $this->activeSessions((int) $user['id']),
            'telegramConfigured' => (string) Config::get('app.telegram.bot_token', '') !== '',
            'telegramChatId' => $twoFactor['telegram_chat_id'] ?? null,
            'setup' => null,
            'newCodes' => [],
        ], 'dashboard');
    }

    public function startTwoFactor(): Response
    {
        $user = $this->requireUser();
        $setup = $this->twoFactor->beginSetup($user);
        $twoFactor = Database::first('SELECT * FROM two_factor_auth WHERE user_id = :id', ['id' => $user['id']]);

        return $this->view('dashboard/security', [
            'pageTitle' => 'Security',
            'user' => $user,
            'twoFactor' => $twoFactor,
            'twoFactorEnabled' => false,
            'backupCodesLeft' => 0,
            'sessions' => $this->activeSessions((int) $user['id']),
            'telegramConfigured' => (string) Config::get('app.telegram.bot_token', '') !== '',
            'telegramChatId' => $twoFactor['telegram_chat_id'] ?? null,
            'setup' => $setup,
            'newCodes' => [],
        ], 'dashboard');
    }

    public function confirmTwoFactor(): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate(['code' => 'required|min:6|max:10']);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $result = $this->twoFactor->confirmSetup((int) $user['id'], (string) $data['code']);
        if (!$result['ok']) {
            Session::flash('danger', $result['message']);
            return $this->redirect('/settings/security');
        }

        $twoFactor = Database::first('SELECT * FROM two_factor_auth WHERE user_id = :id', ['id' => $user['id']]);
        AuditService::log((int) $user['id'], 'security.2fa_enabled', 'user', (int) $user['id']);
        $this->notifications->notify((int) $user['id'], 'security.2fa_enabled', 'Two-factor enabled', 'Two-factor authentication is now protecting your account.', [], true);

        return $this->view('dashboard/security', [
            'pageTitle' => 'Security',
            'user' => $user,
            'twoFactor' => $twoFactor,
            'twoFactorEnabled' => true,
            'backupCodesLeft' => count($result['codes']),
            'sessions' => $this->activeSessions((int) $user['id']),
            'telegramConfigured' => (string) Config::get('app.telegram.bot_token', '') !== '',
            'telegramChatId' => $twoFactor['telegram_chat_id'] ?? null,
            'setup' => null,
            'newCodes' => $result['codes'],
        ], 'dashboard');
    }

    public function disableTwoFactor(): Response
    {
        $user = $this->requireUser();
        if (!password_verify((string) $this->request->input('password'), (string) $user['password_hash'])) {
            Session::flash('danger', 'Password confirmation failed.');
            return $this->redirect('/settings/security');
        }
        $this->twoFactor->disable((int) $user['id']);
        AuditService::log((int) $user['id'], 'security.2fa_disabled', 'user', (int) $user['id']);
        $this->notifications->notify((int) $user['id'], 'security.2fa_disabled', 'Two-factor disabled', 'Two-factor authentication was disabled on your account.', [], true);
        Session::flash('success', 'Two-factor authentication disabled.');
        return $this->redirect('/settings/security');
    }

    public function telegram(): Response
    {
        $user = $this->requireUser();
        $result = $this->twoFactor->startTelegram((int) $user['id'], (string) $this->request->string('chat_id'));
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/settings/security');
    }

    public function backupCodes(): Response
    {
        $user = $this->requireUser();
        if (!password_verify((string) $this->request->input('password'), (string) $user['password_hash'])) {
            Session::flash('danger', 'Password confirmation failed.');
            return $this->redirect('/settings/security');
        }
        if (!$this->twoFactor->isEnabled((int) $user['id'])) {
            Session::flash('danger', 'Enable two-factor authentication first.');
            return $this->redirect('/settings/security');
        }
        $codes = $this->twoFactor->generateBackupCodes((int) $user['id']);
        AuditService::log((int) $user['id'], 'security.backup_codes_regenerated', 'user', (int) $user['id']);

        $twoFactor = Database::first('SELECT * FROM two_factor_auth WHERE user_id = :id', ['id' => $user['id']]);
        return $this->view('dashboard/security', [
            'pageTitle' => 'Security',
            'user' => $user,
            'twoFactor' => $twoFactor,
            'twoFactorEnabled' => true,
            'backupCodesLeft' => count($codes),
            'sessions' => $this->activeSessions((int) $user['id']),
            'telegramConfigured' => (string) Config::get('app.telegram.bot_token', '') !== '',
            'telegramChatId' => $twoFactor['telegram_chat_id'] ?? null,
            'setup' => null,
            'newCodes' => $codes,
        ], 'dashboard');
    }

    public function sessions(): Response
    {
        $user = $this->requireUser();
        return $this->view('dashboard/sessions', [
            'pageTitle' => 'Active sessions',
            'user' => $user,
            'sessions' => $this->activeSessions((int) $user['id']),
            'currentHash' => $this->currentSessionHash(),
        ], 'dashboard');
    }

    public function revokeSession(string $id): Response
    {
        $user = $this->requireUser();
        $session = Database::first('SELECT * FROM user_sessions WHERE id = :id AND user_id = :uid', [
            'id' => (int) $id,
            'uid' => $user['id'],
        ]);
        if ($session === null) {
            Session::flash('danger', 'Session not found.');
            return $this->redirect('/settings/sessions');
        }
        Database::update('user_sessions', ['revoked_at' => now()], 'id = :id', ['id' => $session['id']]);
        AuditService::log((int) $user['id'], 'security.session_revoked', 'user_session', (int) $session['id']);

        if (hash_equals((string) $session['token_hash'], $this->currentSessionHash())) {
            Auth::logout();
            Session::flash('success', 'You signed out of this device.');
            return $this->redirect('/login');
        }
        Session::flash('success', 'Session revoked.');
        return $this->redirect('/settings/sessions');
    }

    /** @return array<int,array<string,mixed>> */
    private function activeSessions(int $userId): array
    {
        return Database::all(
            'SELECT id, ip_address, user_agent, last_activity, created_at, token_hash
             FROM user_sessions
             WHERE user_id = :id AND revoked_at IS NULL AND last_activity >= :since
             ORDER BY last_activity DESC',
            ['id' => $userId, 'since' => date('Y-m-d H:i:s', time() - 30 * 86400)]
        );
    }

    private function currentSessionHash(): string
    {
        $token = Session::get('_session_token');
        return is_string($token) ? hash('sha256', $token) : '';
    }
}
