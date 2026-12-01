<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;

/**
 * Dynamic service discovery.
 *
 * GET /catalog describes every service and its actions; GET /plan states which
 * of them the key's plan includes and which are switched on. Nothing about a
 * service is hard-coded: new catalogue entries appear automatically after sync.
 */
final class CatalogService
{
    public function __construct(private readonly TudowebsClient $client)
    {
    }

    /**
     * @return array{ok:bool,services:int,version:?string,message:string}
     */
    public function sync(): array
    {
        $catalogResponse = $this->client->get('/v1/catalog');
        if (!$catalogResponse->ok()) {
            $this->recordSync('catalog', null, 'failed', 0, $catalogResponse->message());
            return ['ok' => false, 'services' => 0, 'version' => null, 'message' => $catalogResponse->message()];
        }

        $planResponse = $this->client->get('/v1/plan');
        if (!$planResponse->ok()) {
            $this->recordSync('plan', null, 'failed', 0, $planResponse->message());
            return ['ok' => false, 'services' => 0, 'version' => null, 'message' => 'Plan lookup failed: ' . $planResponse->message()];
        }

        $catalog = $catalogResponse->data;
        $plan = $planResponse->data;
        $planServices = [];
        foreach (($plan['services'] ?? []) as $entry) {
            if (isset($entry['slug'])) {
                $planServices[(string) $entry['slug']] = $entry;
            }
        }

        $count = 0;
        foreach (($catalog['services'] ?? []) as $service) {
            if (!is_array($service) || empty($service['slug'])) {
                continue;
            }
            $this->upsertService($service, $planServices[(string) $service['slug']] ?? null);
            $count++;
        }

        $this->putSetting('tudowebs_catalog', (string) json_encode($catalog, JSON_UNESCAPED_SLASHES));
        foreach ([
            'tudowebs_plan' => (string) json_encode($plan, JSON_UNESCAPED_SLASHES),
            'tudowebs_plan_version' => (string) ($plan['version'] ?? ''),
            'tudowebs_plan_name' => (string) ($plan['plan']['name'] ?? ''),
            'tudowebs_synced_at' => now(),
        ] as $key => $value) {
            $this->putSetting($key, $value);
        }

        $version = isset($plan['version']) ? (string) $plan['version'] : null;
        $this->recordSync('catalog', $version, 'success', $count, null);
        Logger::info('catalog', 'Catalogue synchronised', ['services' => $count, 'version' => $version]);

        return ['ok' => true, 'services' => $count, 'version' => $version, 'message' => 'Catalogue synchronised.'];
    }

    private function upsertService(array $service, ?array $planEntry): void
    {
        $providerSlug = (string) $service['slug'];
        $categoryName = (string) ($service['category'] ?? 'Other Services');
        $categoryId = $this->ensureCategory($categoryName);

        $actions = isset($service['actions']) && is_array($service['actions']) ? $service['actions'] : [];
        $scopes = isset($service['scopes']) && is_array($service['scopes']) ? $service['scopes'] : [];

        $inPlan = (bool) ($planEntry['in_plan'] ?? false);
        $available = (bool) ($planEntry['available'] ?? false);
        $hasScope = (bool) ($planEntry['key_has_scope'] ?? false);
        $discount = isset($planEntry['discount_pct']) && is_numeric($planEntry['discount_pct']) ? (float) $planEntry['discount_pct'] : 0.0;

        $existing = Database::first('SELECT * FROM services WHERE provider_slug = :slug', ['slug' => $providerSlug]);

        $data = [
            'name' => (string) ($service['name'] ?? ucwords(str_replace(['_', '-'], ' ', $providerSlug))),
            'category_id' => $categoryId,
            'provider_base' => isset($service['base']) ? (string) $service['base'] : null,
            'scopes' => $scopes === [] ? null : json_encode($scopes),
            'actions' => $actions === [] ? null : json_encode($actions),
            'in_plan' => $inPlan ? 1 : 0,
            'available' => $available ? 1 : 0,
            'key_has_scope' => $hasScope ? 1 : 0,
            'discount_pct' => $discount,
            'last_synced_at' => now(),
            'updated_at' => now(),
        ];

        if ($existing === null) {
            $data['slug'] = $providerSlug;
            $data['provider_slug'] = $providerSlug;
            $data['icon'] = $this->iconFor($categoryName);
            $data['description'] = $this->descriptionFor($service, $categoryName);
            $data['is_enabled'] = 1;
            $data['is_featured'] = 0;
            $data['sort'] = 0;
            $data['created_at'] = now();
            $serviceId = Database::insert('services', $data);

            $defaultMargin = (float) (settings('default_margin_pct', '15') ?: 15);
            Database::insert('service_pricing', [
                'service_id' => $serviceId,
                'cost_usd_minor' => 0,
                'margin_pct' => $defaultMargin,
                'fixed_fee_minor' => 0,
                'currency' => (string) Config::get('app.currency', 'USD'),
                'updated_at' => now(),
            ]);
            return;
        }

        Database::update('services', $data, 'id = :id', ['id' => $existing['id']]);
    }

    private function ensureCategory(string $name): int
    {
        $slug = $this->slugify($name);
        $existing = Database::first('SELECT id FROM service_categories WHERE slug = :slug', ['slug' => $slug]);
        if ($existing !== null) {
            return (int) $existing['id'];
        }
        return Database::insert('service_categories', [
            'slug' => $slug,
            'name' => $name,
            'icon' => $this->iconFor($name),
            'description' => null,
            'sort' => 50,
            'created_at' => now(),
        ]);
    }

    public function slugify(string $value): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $value) ?? ''));
        return trim($slug, '-') !== '' ? trim($slug, '-') : 'other';
    }

    private function iconFor(string $category): string
    {
        $map = [
            'sms' => 'bi-chat-square-text', 'email' => 'bi-envelope-check', 'esim' => 'bi-sim',
            'card' => 'bi-credit-card-2-front', 'domain' => 'bi-globe2', 'hosting' => 'bi-hdd-network',
            'website' => 'bi-window-stack', 'proxy' => 'bi-shield-lock', 'photo' => 'bi-magic',
            'ai' => 'bi-stars', 'marketplace' => 'bi-bag-check', 'crypto' => 'bi-currency-bitcoin',
            'account' => 'bi-person-badge', 'call' => 'bi-telephone-outbound', 'mail' => 'bi-envelope',
        ];
        $lower = strtolower($category);
        foreach ($map as $needle => $icon) {
            if (str_contains($lower, $needle)) {
                return $icon;
            }
        }
        return 'bi-grid';
    }

    private function descriptionFor(array $service, string $category): string
    {
        $name = (string) ($service['name'] ?? 'this service');
        return sprintf('%s delivered through our verified provider network in the %s category.', $name, $category);
    }

    /** @return array<int,array<string,mixed>> */
    public function services(bool $onlyAvailable = true): array
    {
        $sql = 'SELECT s.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon,
                       p.cost_usd_minor, p.margin_pct, p.fixed_fee_minor, p.currency AS pricing_currency
                FROM services s
                LEFT JOIN service_categories c ON c.id = s.category_id
                LEFT JOIN service_pricing p ON p.service_id = s.id';
        if ($onlyAvailable) {
            $sql .= ' WHERE s.is_enabled = 1 AND s.in_plan = 1 AND s.available = 1 AND s.key_has_scope = 1';
        }
        $sql .= ' ORDER BY s.is_featured DESC, c.sort ASC, s.name ASC';
        return array_map([$this, 'decorate'], Database::all($sql));
    }

    /** Every synced service, including ones the plan does not include (for admin display). */
    public function allServices(): array
    {
        return $this->services(false);
    }

    public function find(string $slug): ?array
    {
        $row = Database::first(
            'SELECT s.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon,
                    p.cost_usd_minor, p.margin_pct, p.fixed_fee_minor, p.currency AS pricing_currency
             FROM services s
             LEFT JOIN service_categories c ON c.id = s.category_id
             LEFT JOIN service_pricing p ON p.service_id = s.id
             WHERE s.slug = :slug OR s.provider_slug = :provider LIMIT 1',
            ['slug' => $slug, 'provider' => $slug]
        );
        return $row === null ? null : $this->decorate($row);
    }

    public function decorate(array $row): array
    {
        $row['actions_list'] = json_decode((string) ($row['actions'] ?? '[]'), true) ?: [];
        $row['scopes_list'] = json_decode((string) ($row['scopes'] ?? '[]'), true) ?: [];
        $row['is_available'] = (int) $row['is_enabled'] === 1
            && (int) $row['in_plan'] === 1
            && (int) $row['available'] === 1
            && (int) $row['key_has_scope'] === 1;
        $row['pricing'] = $this->priceFor($row);
        $row['writer_action'] = $this->primaryAction($row);
        return $row;
    }

    /** The first POST action exposed by the catalogue for this service. */
    public function primaryAction(array $service): ?array
    {
        foreach ($service['actions_list'] as $action) {
            if (is_array($action) && strtoupper((string) ($action['method'] ?? '')) === 'POST' && !empty($action['path'])) {
                return $action;
            }
        }
        foreach ($service['actions_list'] as $action) {
            if (is_array($action) && !empty($action['path'])) {
                return $action;
            }
        }
        return null;
    }

    /**
     * Customer price = provider cost − plan discount + Veltron margin + fixed fee.
     *
     * @return array{cost_minor:int,discount_minor:int,customer_minor:int,margin_pct:float,discount_pct:float,configured:bool}
     */
    public function priceFor(array $service): array
    {
        $cost = (int) ($service['cost_usd_minor'] ?? 0);
        $margin = (float) ($service['margin_pct'] ?? 0);
        $fixed = (int) ($service['fixed_fee_minor'] ?? 0);
        $discountPct = (float) ($service['discount_pct'] ?? 0);

        $discountedCost = (int) round($cost * (1 - ($discountPct / 100)));
        $customer = (int) round($discountedCost * (1 + ($margin / 100))) + $fixed;

        return [
            'cost_minor' => $cost,
            'discount_minor' => $cost - $discountedCost,
            'customer_minor' => $customer,
            'margin_pct' => $margin,
            'discount_pct' => $discountPct,
            'configured' => $cost > 0,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function categories(): array
    {
        $categories = Database::all('SELECT * FROM service_categories ORDER BY sort ASC, name ASC');
        $services = $this->services(true);
        foreach ($categories as &$category) {
            $category['services'] = array_values(array_filter(
                $services,
                static fn (array $service): bool => (int) ($service['category_id'] ?? 0) === (int) $category['id']
            ));
        }
        unset($category);
        return array_values(array_filter($categories, static fn (array $c): bool => $c['services'] !== []));
    }

    public function planSnapshot(): array
    {
        $raw = Database::scalar("SELECT setting_value FROM system_settings WHERE setting_key = 'tudowebs_plan'");
        $plan = $raw ? json_decode((string) $raw, true) : null;
        return is_array($plan) ? $plan : [];
    }

    public function summary(): array
    {
        $plan = $this->planSnapshot();
        $services = $this->allServices();
        return [
            'configured' => $this->client->configured(),
            'sandbox' => $this->client->sandbox(),
            'can_write' => $this->client->canWrite(),
            'plan' => $plan['plan'] ?? null,
            'plan_name' => (string) (settings('tudowebs_plan_name', '') ?: ($plan['plan']['name'] ?? '')),
            'version' => (string) (settings('tudowebs_plan_version', '') ?: ($plan['version'] ?? '')),
            'last_synced' => (string) (settings('tudowebs_synced_at', '') ?: ''),
            'services_total' => count($services),
            'services_available' => count(array_filter($services, static fn (array $s): bool => $s['is_available'])),
            'services_out_of_plan' => count(array_filter($services, static fn (array $s): bool => !$s['is_available'])),
            'websites' => $plan['websites'] ?? null,
            'capabilities' => $plan['capabilities'] ?? null,
            'key' => isset($plan['key']['id']) ? ['id' => $plan['key']['id'], 'scopes' => $plan['key']['scopes'] ?? []] : null,
            'grace' => isset($plan['plan']) ? [
                'in_grace' => (bool) ($plan['plan']['in_grace'] ?? false),
                'expires_at' => $plan['plan']['expires_at'] ?? null,
                'auto_renew' => $plan['plan']['auto_renew'] ?? null,
            ] : null,
        ];
    }

    private function putSetting(string $key, string $value, bool $secret = false): void
    {
        $existing = Database::first('SELECT id FROM system_settings WHERE setting_key = :key', ['key' => $key]);
        if ($existing === null) {
            Database::insert('system_settings', [
                'setting_key' => $key,
                'setting_value' => $value,
                'setting_group' => 'api',
                'is_secret' => $secret ? 1 : 0,
                'updated_at' => now(),
            ]);
            return;
        }
        Database::update('system_settings', ['setting_value' => $value, 'updated_at' => now()], 'id = :id', ['id' => $existing['id']]);
    }

    public function recordSync(string $kind, ?string $version, string $status, int $count, ?string $message): void
    {
        Database::insert('api_syncs', [
            'kind' => $kind,
            'version' => $version,
            'status' => $status,
            'services_count' => $count,
            'message' => $message,
            'created_at' => now(),
        ]);
    }
}
