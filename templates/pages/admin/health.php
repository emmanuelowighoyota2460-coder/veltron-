<?php
/**
 * @var array $checks
 * @var array $info
 */
$passing = count(array_filter($checks, static fn (array $c): bool => $c['ok']));
$total = max(1, count($checks));
$percent = (int) round(($passing / $total) * 100);
?>
<div class="page-head">
    <div>
        <h1>System health</h1>
        <p><?= $passing ?> of <?= count($checks) ?> checks passing.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/healthz')) ?>" target="_blank" rel="noopener">Public health endpoint</a>
        <a class="btn btn-outline" href="<?= e(url('/admin/logs')) ?>">Logs</a>
    </div>
</div>

<div class="card card-pad mb-3">
    <div class="between mb-1"><span class="stat-label">Readiness</span><strong><?= $percent ?>%</strong></div>
    <div class="progress"><div class="progress-bar <?= $percent === 100 ? 'green' : '' ?>" style="width:<?= $percent ?>%;"></div></div>
</div>

<div class="grid" style="grid-template-columns:1.3fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Checks</h3><p class="card-sub">Configuration and integrity verification</p></div></div>
        <div class="card-body">
            <?php foreach ($checks as $check): ?>
                <div class="health-row">
                    <span class="health-icon <?= $check['ok'] ? 'ok' : 'bad' ?>"><i class="bi bi-<?= $check['ok'] ? 'check-lg' : 'x-lg' ?>"></i></span>
                    <div class="list-main">
                        <strong><?= e($check['label']) ?></strong>
                        <span><?= e((string) ($check['detail'] ?? '')) ?></span>
                    </div>
                    <div class="list-side"><?= $check['ok'] ? status_badge('ok') : status_badge('attention') ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Environment</h3><p class="card-sub">Runtime information</p></div></div>
        <div class="card-body">
            <div class="list">
                <?php foreach ($info as $label => $value): ?>
                    <div class="list-row">
                        <div class="list-main"><span><?= e((string) $label) ?></span></div>
                        <div class="list-side"><strong class="small"><?= e((string) $value) ?></strong></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <hr>
            <p class="tiny muted mb-0">
                Wallet balances are reconciled against the ledger. Run <span class="mono">php bin/console ledger:verify</span> on a schedule and investigate any discrepancy before enabling payouts.
            </p>
        </div>
    </div>
</div>

<div class="notice mt-2"><i class="bi bi-info-circle"></i><span>Signing secret, mail transport and gateway checks report configuration state only. No secret value is ever displayed.</span></div>
