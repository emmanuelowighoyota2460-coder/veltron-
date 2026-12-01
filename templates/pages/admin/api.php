<?php
/**
 * @var array $summary
 * @var array $services
 * @var array $syncs
 * @var array $logs
 * @var int $errorCount
 * @var string $keySource
 * @var bool $envOverride
 * @var bool $webhookSecretConfigured
 * @var string $baseUrl
 */
$plan = $summary['plan'] ?? null;
$grace = $summary['grace'] ?? null;
?>
<div class="page-head">
    <div>
        <h1>API management</h1>
        <p>Server-side Tudowebs integration. Credentials are never exposed to the browser.</p>
    </div>
    <div class="page-actions">
        <form method="post" action="<?= e(url('/admin/api/test')) ?>"><?= csrf_field() ?><button class="btn btn-outline" type="submit"><i class="bi bi-activity"></i> Test connection</button></form>
        <form method="post" action="<?= e(url('/admin/api/sync')) ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit"><i class="bi bi-arrow-repeat"></i> Synchronise catalogue</button></form>
    </div>
</div>

<div class="stat-grid mb-3">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">API key</span><span class="stat-icon <?= $summary['configured'] ? 'green' : 'red' ?>"><i class="bi bi-key"></i></span></div>
        <div class="stat-value" style="font-size:1rem;"><?= e($keySource) ?></div>
        <div class="stat-note"><?= $envOverride ? 'Environment variable takes precedence' : 'Stored encrypted if saved below' ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Plan</span><span class="stat-icon blue"><i class="bi bi-award"></i></span></div>
        <div class="stat-value" style="font-size:1.1rem;"><?= e($summary['plan_name'] ?: 'Unknown') ?></div>
        <div class="stat-note">
            <?php if ($grace !== null): ?>
                <?= $grace['in_grace'] ? 'In grace period' : 'Active' ?><?= !empty($grace['expires_at']) ? ' · expires ' . e(dt((string) $grace['expires_at'], 'd M Y')) : '' ?>
            <?php else: ?>Not synchronised yet<?php endif; ?>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Services in plan</span><span class="stat-icon cyan"><i class="bi bi-bag-check"></i></span></div>
        <div class="stat-value"><?= (int) $summary['services_available'] ?> <span class="muted" style="font-size:.85rem;">/ <?= (int) $summary['services_total'] ?></span></div>
        <div class="stat-note">Available vs synced</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Errors (24h)</span><span class="stat-icon <?= $errorCount > 0 ? 'red' : 'green' ?>"><i class="bi bi-exclamation-triangle"></i></span></div>
        <div class="stat-value"><?= (int) $errorCount ?></div>
        <div class="stat-note">HTTP 4xx/5xx from the provider</div>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.3fr 1fr;gap:18px;align-items:start;">
    <div>
        <div class="card card-pad mb-2">
            <h3 style="font-size:1.02rem;">Connection</h3>
            <div class="list mt-1">
                <div class="list-row"><div class="list-main"><span>Base URL</span></div><div class="list-side"><strong class="mono small"><?= e($baseUrl) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Write access</span></div><div class="list-side"><?= $summary['can_write'] ? status_badge('enabled') : status_badge('read_only') ?></div></div>
                <div class="list-row"><div class="list-main"><span>Sandbox mode</span></div><div class="list-side"><?= $summary['sandbox'] ? status_badge('sandbox') : status_badge('live') ?></div></div>
                <div class="list-row"><div class="list-main"><span>Plan version</span></div><div class="list-side"><strong class="mono small"><?= e($summary['version'] ?: '—') ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Last synchronised</span></div><div class="list-side"><strong class="small"><?= e($summary['last_synced'] ?: 'Never') ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Webhook secret</span></div><div class="list-side"><?= $webhookSecretConfigured ? status_badge('configured') : status_badge('missing') ?></div></div>
                <?php if ($summary['key'] !== null): ?>
                    <div class="list-row"><div class="list-main"><span>Key ID / scopes</span></div><div class="list-side"><strong class="mono tiny">#<?= (int) $summary['key']['id'] ?> · <?= count((array) $summary['key']['scopes']) ?> scope(s)</strong></div></div>
                <?php endif; ?>
            </div>

            <?php if ($summary['key'] !== null && !empty($summary['key']['scopes'])): ?>
                <div class="chip-list mt-2">
                    <?php foreach ((array) $summary['key']['scopes'] as $scope): ?><span class="chip mono tiny"><?= e((string) $scope) ?></span><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card card-pad mb-2">
            <h3 style="font-size:1.02rem;">API key</h3>
            <?php if ($envOverride): ?>
                <div class="notice mb-2"><i class="bi bi-lock"></i><span><span class="mono">TUDOWEBS_API_KEY</span> is set in the environment and takes precedence. Remove it from the environment to manage the key here.</span></div>
            <?php endif; ?>
            <form method="post" action="<?= e(url('/admin/api/key')) ?>">
                <?= csrf_field() ?>
                <div class="field">
                    <label class="label" for="api_key">Paste the provider API key</label>
                    <input class="input mono" type="password" id="api_key" name="api_key" required minlength="20"
                           autocomplete="off" placeholder="gg_live_…" <?= $envOverride ? 'disabled' : '' ?>>
                    <div class="hint">Stored encrypted with APP_KEY. The value is never returned to the browser.</div>
                </div>
                <div class="cta-row">
                    <button class="btn btn-primary" type="submit" <?= $envOverride ? 'disabled' : '' ?>>Save key</button>
                </div>
            </form>
            <form method="post" action="<?= e(url('/admin/api/key/delete')) ?>" class="mt-2" data-confirm="Remove the stored API key?">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-outline" type="submit" <?= $envOverride ? 'disabled' : '' ?>>Remove stored key</button>
            </form>
        </div>

        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Recent API errors</h3><p class="card-sub">Latest provider calls</p></div><a class="link small" href="<?= e(url('/admin/api/logs')) ?>">Full log</a></div>
            <div class="card-body">
                <?php if ($logs === []): ?>
                    <p class="small muted mb-0">No API calls logged yet.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($logs as $log): ?>
                            <div class="list-row">
                                <span class="ic <?= (int) $log['status_code'] >= 400 ? 'out' : 'in' ?>"><i class="bi bi-plug"></i></span>
                                <div class="list-main">
                                    <strong class="mono small"><?= e($log['method']) ?> <?= e($log['endpoint']) ?></strong>
                                    <span><?= (int) $log['status_code'] ?> · <?= (int) $log['duration_ms'] ?>ms · <?= e((string) ($log['error_code'] ?? '')) ?></span>
                                </div>
                                <div class="list-side"><span><?= e(dt($log['created_at'], 'd M H:i')) ?></span></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Synchronisation history</h3><p class="card-sub">Catalogue and plan reads</p></div></div>
            <div class="card-body">
                <?php if ($syncs === []): ?>
                    <p class="small muted mb-0">No synchronisations yet.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($syncs as $sync): ?>
                            <div class="list-row">
                                <span class="ic"><i class="bi bi-arrow-repeat"></i></span>
                                <div class="list-main">
                                    <strong><?= e($sync['kind']) ?> · <?= (int) $sync['services_count'] ?> service(s)</strong>
                                    <span><?= e(dt($sync['created_at'])) ?><?= $sync['version'] ? ' · ' . e((string) $sync['version']) : '' ?></span>
                                </div>
                                <div class="list-side"><?= status_badge((string) $sync['status']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Plan capabilities</h3><p class="card-sub">As reported by GET /v1/plan</p></div></div>
            <div class="card-body">
                <div class="list">
                    <div class="list-row"><div class="list-main"><span>Websites in plan</span></div><div class="list-side"><strong><?= !empty($summary['websites']['in_plan']) ? 'Yes' : 'No' ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Custom domain</span></div><div class="list-side"><strong><?= !empty($summary['capabilities']['custom_domain']) ? 'Yes' : 'No' ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Grace period</span></div><div class="list-side"><strong><?= !empty($grace['in_grace']) ? 'Active' : 'No' ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Auto-renew</span></div><div class="list-side"><strong><?= !empty($grace['auto_renew']) ? 'On' : 'Off' ?></strong></div></div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Service entitlements</h3><p class="card-sub"><?= count($services) ?> synced</p></div></div>
            <div class="card-body">
                <?php if ($services === []): ?>
                    <p class="small muted mb-0">Run a catalogue sync to populate services.</p>
                <?php else: ?>
                    <div class="list" style="max-height:400px;overflow-y:auto;">
                        <?php foreach ($services as $service): ?>
                            <div class="list-row">
                                <div class="list-main">
                                    <strong class="small"><?= e($service['name']) ?></strong>
                                    <span class="mono tiny"><?= e($service['provider_slug']) ?></span>
                                </div>
                                <div class="list-side">
                                    <?= (int) $service['in_plan'] === 1 ? status_badge('included') : status_badge('not_in_plan') ?>
                                    <?= (int) $service['key_has_scope'] === 1 ? '' : status_badge('missing_scope') ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="notice mt-2"><i class="bi bi-shield-lock"></i><span>The API key is encrypted at rest and only read server-side. Rotate it from the provider dashboard if it has ever been shared, and register <span class="mono"><?= e(url('/webhooks/tudowebs')) ?></span> as the webhook endpoint.</span></div>
