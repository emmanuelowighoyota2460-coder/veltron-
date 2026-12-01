<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Veltron subscription entitlements. These are deliberately separate from the
 * Tudowebs API plan: Veltron plans govern platform features, the API plan
 * governs which provider services are available.
 */
final class SubscriptionService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly NotificationService $notifications
    ) {
    }

    /** @return array<int,array<string,mixed>> */
    public function plans(): array
    {
        $plans = Database::all('SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY sort ASC');
        foreach ($plans as &$plan) {
            $plan['features'] = Database::all(
                'SELECT feature_key, label, limit_value FROM subscription_features WHERE plan_id = :id ORDER BY id',
                ['id' => $plan['id']]
            );
        }
        unset($plan);
        return $plans;
    }

    public function planBySlug(string $slug): ?array
    {
        $plan = Database::first('SELECT * FROM subscription_plans WHERE slug = :slug AND is_active = 1', ['slug' => $slug]);
        if ($plan === null) {
            return null;
        }
        $plan['features'] = Database::all('SELECT * FROM subscription_features WHERE plan_id = :id', ['id' => $plan['id']]);
        return $plan;
    }

    /**
     * @return array{subscription:?array,plan:array,plan_slug:string}
     */
    public function current(int $userId): array
    {
        $subscription = Database::first(
            "SELECT s.*, p.slug AS plan_slug, p.name AS plan_name, p.price_minor, p.interval
             FROM subscriptions s
             JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.user_id = :id AND s.status IN ('active', 'trialing')
             ORDER BY s.id DESC LIMIT 1",
            ['id' => $userId]
        );

        if ($subscription !== null && $subscription['ends_at'] !== null && strtotime((string) $subscription['ends_at']) < time()) {
            Database::update('subscriptions', ['status' => 'expired', 'updated_at' => now()], 'id = :id', ['id' => $subscription['id']]);
            $subscription = null;
        }

        if ($subscription === null) {
            $free = $this->planBySlug('free');
            return [
                'subscription' => null,
                'plan' => $free ?? [],
                'plan_slug' => $free['slug'] ?? 'free',
            ];
        }

        $plan = $this->planBySlug((string) $subscription['plan_slug']) ?? [];
        $plan['price_minor'] = $subscription['price_minor'];
        return ['subscription' => $subscription, 'plan' => $plan, 'plan_slug' => $subscription['plan_slug']];
    }

    /** @return array{ok:bool,message:string,subscription:?array} */
    public function subscribe(int $userId, string $planSlug): array
    {
        $plan = $this->planBySlug($planSlug);
        if ($plan === null) {
            return ['ok' => false, 'message' => 'That plan is not available.', 'subscription' => null];
        }

        $current = $this->current($userId);
        if ($current['plan_slug'] === $planSlug && $current['subscription'] !== null) {
            return ['ok' => false, 'message' => 'You are already on the ' . $plan['name'] . ' plan.', 'subscription' => $current['subscription']];
        }

        $price = (int) $plan['price_minor'];
        $previous = Database::scalar(
            'SELECT COUNT(*) FROM subscriptions WHERE user_id = :id AND plan_id = :plan',
            ['id' => $userId, 'plan' => $plan['id']]
        );
        $trialDays = (int) $plan['trial_days'];
        $isTrial = $trialDays > 0 && (int) $previous === 0;

        if (!$isTrial && $price > 0) {
            try {
                $this->wallet->debit(
                    $userId,
                    $price,
                    'subscription.fee',
                    'Subscription: ' . $plan['name'],
                    null,
                    'subscription:' . $userId . ':' . $planSlug . ':' . date('Ymd'),
                    null,
                    'platform:revenue',
                    'revenue'
                );
            } catch (InsufficientFundsException) {
                return [
                    'ok' => false,
                    'message' => 'Your wallet balance is too low for this plan. Top up your wallet and try again.',
                    'subscription' => null,
                ];
            }
        }

        Database::execute(
            "UPDATE subscriptions SET status = 'cancelled', cancelled_at = :now, auto_renew = 0, updated_at = :now2
             WHERE user_id = :id AND status IN ('active', 'trialing')",
            ['now' => now(), 'now2' => now(), 'id' => $userId]
        );

        $starts = time();
        $ends = $plan['interval'] === 'year' ? strtotime('+1 year', $starts) : strtotime('+1 month', $starts);
        $subscriptionId = Database::insert('subscriptions', [
            'uuid' => uuid(),
            'user_id' => $userId,
            'plan_id' => (int) $plan['id'],
            'status' => $isTrial ? 'trialing' : 'active',
            'starts_at' => date('Y-m-d H:i:s', $starts),
            'ends_at' => date('Y-m-d H:i:s', $isTrial ? strtotime('+' . $trialDays . ' days', $starts) : $ends),
            'trial_ends_at' => $isTrial ? date('Y-m-d H:i:s', strtotime('+' . $trialDays . ' days', $starts)) : null,
            'auto_renew' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->notifications->notify(
            $userId,
            'subscription.updated',
            'Subscription updated',
            'You are now on the ' . $plan['name'] . ' plan' . ($isTrial ? ' (trial).' : '.'),
            ['plan' => $planSlug],
            true
        );

        return [
            'ok' => true,
            'message' => 'Your subscription is now on the ' . $plan['name'] . ' plan' . ($isTrial ? ' with a ' . $trialDays . '-day trial.' : '.'),
            'subscription' => Database::first('SELECT * FROM subscriptions WHERE id = :id', ['id' => $subscriptionId]),
        ];
    }

    public function cancel(int $userId): array
    {
        $current = $this->current($userId);
        if ($current['subscription'] === null) {
            return ['ok' => false, 'message' => 'You do not have an active paid subscription.'];
        }
        Database::update('subscriptions', [
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'auto_renew' => 0,
            'updated_at' => now(),
        ], 'id = :id', ['id' => $current['subscription']['id']]);

        $this->notifications->notify(
            $userId,
            'subscription.cancelled',
            'Subscription cancelled',
            'Your subscription has been cancelled and your account is now on the Free plan.',
            [],
            true
        );

        return ['ok' => true, 'message' => 'Your subscription has been cancelled. You are now on the Free plan.'];
    }

    public function hasFeature(int $userId, string $featureKey): bool
    {
        $current = $this->current($userId);
        foreach (($current['plan']['features'] ?? []) as $feature) {
            if ($feature['feature_key'] === $featureKey) {
                return true;
            }
        }
        return false;
    }

    public function limit(int $userId, string $featureKey): ?int
    {
        $current = $this->current($userId);
        foreach (($current['plan']['features'] ?? []) as $feature) {
            if ($feature['feature_key'] === $featureKey) {
                return $feature['limit_value'] === null ? null : (int) $feature['limit_value'];
            }
        }
        return 0;
    }

    public function ensureDefault(int $userId): void
    {
        $exists = Database::scalar('SELECT COUNT(*) FROM subscriptions WHERE user_id = :id', ['id' => $userId]);
        if ((int) $exists > 0) {
            return;
        }
        $free = $this->planBySlug('free');
        if ($free === null) {
            return;
        }
        Database::insert('subscriptions', [
            'uuid' => uuid(),
            'user_id' => $userId,
            'plan_id' => (int) $free['id'],
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => null,
            'auto_renew' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
