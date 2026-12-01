<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\AuditService;
use App\Services\MailService;
use App\Services\NotificationService;
use App\Services\ReferralService;
use App\Services\SubscriptionService;
use App\Services\TwoFactorService;

final class AuthController extends Controller
{
    public function __construct(
        Request $request,
        private readonly MailService $mail,
        private readonly NotificationService $notifications,
        private readonly ReferralService $referrals,
        private readonly SubscriptionService $subscriptions,
        private readonly TwoFactorService $twoFactor
    ) {
        parent::__construct($request);
    }

    public function showLogin(): Response
    {
        return $this->view('auth/login', [
            'pageTitle' => 'Sign in',
            'metaDescription' => 'Sign in to your Veltron Digital account.',
            'ref' => $this->request->query('ref', ''),
        ], 'auth');
    }

    public function login(): Response
    {
        $email = strtolower($this->request->string('email'));
        $limit = RateLimiter::hit('login:' . $this->request->ip() . ':' . $email, (int) Config::get('app.security.login_attempts', 5), (int) Config::get('app.security.login_window', 15));
        if (!$limit['allowed']) {
            Session::flash('danger', 'Too many sign-in attempts. Please try again in ' . ceil($limit['retry_after'] / 60) . ' minute(s).');
            return $this->back('/login');
        }

        try {
            $data = $this->validate([
                'email' => 'required|email|max:190',
                'password' => 'required|max:255',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $result = Auth::attempt($data['email'], (string) $this->request->input('password'));
        if (is_string($result)) {
            $messages = [
                'invalid_credentials' => 'Those credentials do not match our records.',
                'account_suspended' => 'This account is suspended. Contact support for help.',
                'account_closed' => 'This account has been closed.',
            ];
            Session::flash('danger', $messages[$result] ?? 'Unable to sign in.');
            AuditService::log(null, 'auth.login_failed', 'user', null, ['email' => $email]);
            return $this->back('/login');
        }

        RateLimiter::clear('login:' . $this->request->ip() . ':' . $email);

        if ($this->twoFactor->isEnabled((int) $result['id'])) {
            Session::set('_2fa_user_id', (int) $result['id']);
            Session::set('_2fa_started_at', time());
            Session::flash('info', 'Enter the code from your authenticator app to finish signing in.');
            return $this->redirect('/two-factor');
        }

        Auth::login($result);
        Session::flash('success', 'Welcome back, ' . $result['name'] . '.');

        $intended = Session::get('_intended');
        Session::forget('_intended');
        if (is_string($intended) && $intended !== '' && str_starts_with($intended, '/') && !str_starts_with($intended, '//')) {
            return $this->redirect($intended);
        }
        return $this->redirect(Auth::isStaff() ? '/admin' : '/dashboard');
    }

    public function showRegister(): Response
    {
        if (!Config::get('app.registration.enabled', true) || settings('registration_enabled', '1') !== '1') {
            Session::flash('info', 'Registration is temporarily closed. Please try again later.');
            return $this->redirect('/login');
        }
        return $this->view('auth/register', [
            'pageTitle' => 'Create your account',
            'metaDescription' => 'Create a Veltron Digital account to access digital services, wallet tools and financial management.',
            'ref' => $this->request->query('ref', ''),
        ], 'auth');
    }

    public function register(): Response
    {
        if (!Config::get('app.registration.enabled', true) || settings('registration_enabled', '1') !== '1') {
            return $this->redirect('/login');
        }
        $limit = RateLimiter::hit('register:' . $this->request->ip(), 5, 60);
        if (!$limit['allowed']) {
            Session::flash('danger', 'Too many registration attempts. Please try again later.');
            return $this->redirect('/register');
        }

        try {
            $data = $this->validate([
                'name' => 'required|min:2|max:120',
                'email' => 'required|email|max:190',
                'password' => 'required|password|confirmed',
                'terms' => 'required',
                'ref' => 'nullable|max:24',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $email = strtolower($data['email']);
        if (Database::first('SELECT id FROM users WHERE email = :email', ['email' => $email]) !== null) {
            Session::flash('danger', 'An account with that email already exists. Try signing in instead.');
            Session::flashInput($this->request->all());
            return $this->redirect('/register');
        }

        $requiresVerification = (bool) Config::get('app.registration.require_email_verification', true);
        $userId = Database::transaction(function () use ($data, $email, $requiresVerification): int {
            do {
                $referralCode = strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
            } while (Database::scalar('SELECT COUNT(*) FROM users WHERE referral_code = :code', ['code' => $referralCode]) > 0);

            $id = Database::insert('users', [
                'uuid' => uuid(),
                'name' => $data['name'],
                'email' => $email,
                'password_hash' => password_hash((string) $this->request->input('password'), PASSWORD_DEFAULT),
                'role' => 'user',
                'status' => $requiresVerification ? 'pending' : 'active',
                'email_verified_at' => $requiresVerification ? null : now(),
                'kyc_status' => 'none',
                'referral_code' => $referralCode,
                'currency' => (string) Config::get('app.currency', 'USD'),
                'timezone' => (string) Config::get('app.timezone', 'UTC'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            Database::insert('wallets', [
                'user_id' => $id,
                'currency' => (string) Config::get('app.currency', 'USD'),
                'balance_minor' => 0,
                'available_minor' => 0,
                'pending_minor' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            Database::insert('user_profiles', [
                'user_id' => $id,
                'preferences' => json_encode(['theme' => 'light']),
                'updated_at' => now(),
            ]);

            return $id;
        });

        $this->subscriptions->ensureDefault($userId);
        $this->referrals->register($data['ref'] ?? null, $userId);
        $this->sendVerificationEmail($userId, $email);

        $this->notifications->notify(
            $userId,
            'security.welcome',
            'Welcome to Veltron Digital',
            'Your account is ready. Verify your email to unlock deposits and marketplace orders.',
            [],
            false
        );
        AuditService::log($userId, 'auth.registered', 'user', $userId, ['email' => $email]);

        if ($requiresVerification) {
            Session::flash('success', 'Account created. Check your inbox for the verification link.');
            return $this->redirect('/login');
        }

        $user = Database::first('SELECT * FROM users WHERE id = :id', ['id' => $userId]);
        if ($user !== null) {
            Auth::login($user);
        }
        Session::flash('success', 'Welcome to Veltron Digital. Your account is ready.');
        return $this->redirect('/dashboard');
    }

    public function logout(): Response
    {
        Auth::logout();
        Session::flash('success', 'You have been signed out.');
        return $this->redirect('/login');
    }

    public function showForgot(): Response
    {
        return $this->view('auth/forgot', [
            'pageTitle' => 'Reset your password',
            'metaDescription' => 'Request a password reset link for your Veltron Digital account.',
        ], 'auth');
    }

    public function forgot(): Response
    {
        $limit = RateLimiter::hit('forgot:' . $this->request->ip(), 4, 30);
        if (!$limit['allowed']) {
            Session::flash('danger', 'Too many reset requests. Please try again later.');
            return $this->redirect('/forgot-password');
        }

        try {
            $data = $this->validate(['email' => 'required|email|max:190']);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $user = Database::first('SELECT id, name, email FROM users WHERE email = :email', ['email' => strtolower($data['email'])]);
        if ($user !== null) {
            $token = bin2hex(random_bytes(32));
            Database::insert('password_resets', [
                'user_id' => (int) $user['id'],
                'email' => $user['email'],
                'token_hash' => hash('sha256', $token),
                'expires_at' => date('Y-m-d H:i:s', time() + 3600),
                'ip_address' => $this->request->ip(),
                'created_at' => now(),
            ]);
            $this->mail->send(
                (string) $user['email'],
                'Reset your Veltron Digital password',
                $this->mail->template('Password reset requested', [
                    'Hello ' . e((string) $user['name']) . ',',
                    'We received a request to reset your password. This link expires in one hour.',
                ], ['label' => 'Choose a new password', 'url' => url('/reset-password/' . $token)], 'If you did not request this, no action is needed — your password has not changed.')
            );
            AuditService::log((int) $user['id'], 'auth.password_reset_requested', 'user', (int) $user['id']);
        }

        Session::flash('success', 'If that email is registered, a reset link has been sent.');
        return $this->redirect('/forgot-password');
    }

    public function showReset(string $token): Response
    {
        return $this->view('auth/reset', [
            'pageTitle' => 'Choose a new password',
            'token' => $token,
        ], 'auth');
    }

    public function reset(): Response
    {
        $limit = RateLimiter::hit('reset:' . $this->request->ip(), 5, 30);
        if (!$limit['allowed']) {
            Session::flash('danger', 'Too many attempts. Please try again later.');
            return $this->redirect('/forgot-password');
        }

        try {
            $data = $this->validate([
                'token' => 'required|min:32|max:128',
                'password' => 'required|password|confirmed',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $reset = Database::first(
            'SELECT * FROM password_resets WHERE token_hash = :hash AND used_at IS NULL LIMIT 1',
            ['hash' => hash('sha256', $data['token'])]
        );
        if ($reset === null || strtotime((string) $reset['expires_at']) < time()) {
            Session::flash('danger', 'That reset link is invalid or has expired. Request a new one.');
            return $this->redirect('/forgot-password');
        }

        Database::transaction(function () use ($reset): void {
            Database::update('users', [
                'password_hash' => password_hash((string) $this->request->input('password'), PASSWORD_DEFAULT),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $reset['user_id']]);
            Database::update('password_resets', ['used_at' => now()], 'id = :id', ['id' => $reset['id']]);
            Database::execute('UPDATE user_sessions SET revoked_at = :now WHERE user_id = :id AND revoked_at IS NULL', [
                'now' => now(),
                'id' => $reset['user_id'],
            ]);
        });

        $this->notifications->notify(
            (int) $reset['user_id'],
            'security.password_changed',
            'Password changed',
            'Your password was reset. If this was not you, contact support immediately.',
            [],
            true
        );
        AuditService::log((int) $reset['user_id'], 'auth.password_reset', 'user', (int) $reset['user_id']);

        Session::flash('success', 'Your password has been updated. Sign in with your new password.');
        return $this->redirect('/login');
    }

    public function verifyEmail(string $token): Response
    {
        $record = Database::first(
            'SELECT * FROM email_verifications WHERE token_hash = :hash AND used_at IS NULL LIMIT 1',
            ['hash' => hash('sha256', $token)]
        );
        if ($record === null || strtotime((string) $record['expires_at']) < time()) {
            Session::flash('danger', 'That verification link is invalid or has expired.');
            return $this->redirect(Auth::check() ? '/verify-email' : '/login');
        }

        $user = Database::first('SELECT * FROM users WHERE id = :id', ['id' => $record['user_id']]);
        if ($user === null) {
            Session::flash('danger', 'Account not found.');
            return $this->redirect('/login');
        }

        $newEmail = strtolower((string) $record['email']);
        $conflict = Database::first('SELECT id FROM users WHERE email = :email AND id <> :id', ['email' => $newEmail, 'id' => $user['id']]);

        Database::transaction(function () use ($record, $user, $newEmail, $conflict): void {
            $updates = [
                'email_verified_at' => now(),
                'status' => $user['status'] === 'pending' ? 'active' : $user['status'],
                'updated_at' => now(),
            ];
            if ($user['email'] !== $newEmail && $conflict === null) {
                $updates['email'] = $newEmail;
            }
            Database::update('users', $updates, 'id = :id', ['id' => $user['id']]);
            Database::update('email_verifications', ['used_at' => now()], 'id = :id', ['id' => $record['id']]);
        });

        $this->notifications->notify((int) $user['id'], 'security.email_verified', 'Email verified', 'Your email address has been confirmed.', [], true);
        AuditService::log((int) $user['id'], 'auth.email_verified', 'user', (int) $user['id']);

        Session::flash('success', 'Email verified. You can now use every feature of your account.');
        if (Auth::check()) {
            return $this->redirect('/dashboard');
        }
        return $this->redirect('/login');
    }

    public function verifyNotice(): Response
    {
        $user = $this->requireUser();
        return $this->view('auth/verify-notice', [
            'pageTitle' => 'Verify your email',
            'user' => $user,
        ], 'auth');
    }

    public function resendVerification(): Response
    {
        $user = $this->requireUser();
        $limit = RateLimiter::hit('verify-resend:' . $user['id'], 3, 15);
        if (!$limit['allowed']) {
            Session::flash('danger', 'Please wait before requesting another verification email.');
            return $this->back('/verify-email');
        }
        if (!empty($user['email_verified_at'])) {
            Session::flash('info', 'Your email is already verified.');
            return $this->redirect('/dashboard');
        }
        $this->sendVerificationEmail((int) $user['id'], (string) $user['email']);
        Session::flash('success', 'A fresh verification link is on its way.');
        return $this->back('/verify-email');
    }

    public function showTwoFactor(): Response
    {
        $userId = Session::get('_2fa_user_id');
        if (!is_int($userId)) {
            return $this->redirect('/login');
        }
        $user = Database::first('SELECT id, email, name FROM users WHERE id = :id', ['id' => $userId]);
        if ($user === null) {
            Session::forget('_2fa_user_id');
            return $this->redirect('/login');
        }
        return $this->view('auth/two-factor', [
            'pageTitle' => 'Two-factor verification',
            'email' => $user['email'],
        ], 'auth');
    }

    public function twoFactor(): Response
    {
        $userId = Session::get('_2fa_user_id');
        if (!is_int($userId) || (time() - (int) Session::get('_2fa_started_at', 0)) > 900) {
            Session::forget('_2fa_user_id');
            Session::flash('danger', 'Your verification window expired. Sign in again.');
            return $this->redirect('/login');
        }
        $limit = RateLimiter::hit('2fa:' . $userId, 6, 15);
        if (!$limit['allowed']) {
            Session::flash('danger', 'Too many code attempts. Try again in a few minutes.');
            return $this->redirect('/two-factor');
        }

        try {
            $data = $this->validate(['code' => 'required|min:6|max:20']);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        if (!$this->twoFactor->verifyForLogin($userId, (string) $data['code'])) {
            Session::flash('danger', 'That code is not valid.');
            return $this->redirect('/two-factor');
        }

        $user = Database::first('SELECT * FROM users WHERE id = :id', ['id' => $userId]);
        if ($user === null || $user['status'] !== 'active') {
            Session::forget('_2fa_user_id');
            return $this->redirect('/login');
        }
        Session::forget('_2fa_user_id');
        Session::forget('_2fa_started_at');
        Auth::login($user);
        Session::flash('success', 'Welcome back, ' . $user['name'] . '.');
        return $this->redirect(Auth::isStaff() ? '/admin' : '/dashboard');
    }

    public function twoFactorTelegram(): Response
    {
        $userId = Session::get('_2fa_user_id');
        if (!is_int($userId)) {
            return $this->redirect('/login');
        }
        if ($this->twoFactor->sendTelegramChallenge($userId)) {
            Session::flash('success', 'A sign-in code was sent to your Telegram account.');
        } else {
            Session::flash('danger', 'Telegram verification is not available for this account.');
        }
        return $this->redirect('/two-factor');
    }

    private function sendVerificationEmail(int $userId, string $email): void
    {
        $token = bin2hex(random_bytes(32));
        Database::insert('email_verifications', [
            'user_id' => $userId,
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + 86400),
            'created_at' => now(),
        ]);

        $user = Database::first('SELECT name FROM users WHERE id = :id', ['id' => $userId]);
        $this->mail->send(
            $email,
            'Verify your Veltron Digital email',
            $this->mail->template('Confirm your email address', [
                'Hello ' . e((string) ($user['name'] ?? 'there')) . ',',
                'Confirm this email address to activate deposits, marketplace orders and security features.',
            ], ['label' => 'Verify email', 'url' => url('/verify-email/' . $token)], 'This link expires in 24 hours.')
        );
    }
}
