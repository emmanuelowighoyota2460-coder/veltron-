<?php
/**
 * @var array<string,array<int,array<string,mixed>>> $groups
 * @var bool $appKeyConfigured
 */
?>
<div class="page-head">
    <div>
        <h1>Secrets &amp; credentials</h1>
        <p>Set every API key, webhook secret and SMTP password from one place. Values are encrypted at rest and never shown again.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/admin/api')) ?>">API management</a>
        <a class="btn btn-outline" href="<?= e(url('/admin/health')) ?>">System health</a>
    </div>
</div>

<?php if (!$appKeyConfigured): ?>
    <div class="notice mb-2" style="border-color:var(--danger);color:var(--danger);">
        <i class="bi bi-exclamation-octagon"></i>
        <span><strong>APP_KEY is not configured.</strong> Secrets cannot be encrypted until it is. Run <span class="mono">php bin/console key:generate</span> on the server first.</span>
    </div>
<?php endif; ?>

<div class="notice mb-3">
    <i class="bi bi-shield-lock"></i>
    <span>Each secret is stored encrypted in <span class="mono">system_settings</span> using <span class="mono">APP_KEY</span>. An environment variable of the same name always takes precedence, so server-managed credentials stay locked here. An empty field leaves the saved value unchanged.</span>
</div>

<form method="post" action="<?= e(url('/admin/secrets')) ?>">
    <?= csrf_field() ?>
    <div class="grid" style="grid-template-columns:1fr 1fr;gap:18px;align-items:start;">
        <?php foreach ($groups as $groupName => $rows): ?>
            <div class="card card-pad">
                <h3 style="font-size:1.02rem;"><?= e((string) $groupName) ?></h3>
                <p class="tiny muted">Configure what this group needs, then save once at the end.</p>

                <?php foreach ($rows as $secret): ?>
                    <?php $fieldId = 'secret_' . $secret['key']; ?>
                    <div class="field">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
                            <label class="label mb-0" for="<?= e($fieldId) ?>"><?= e((string) $secret['label']) ?></label>
                            <?php if ($secret['managed_by_env']): ?>
                                <span class="badge badge-info">Environment</span>
                            <?php elseif ($secret['configured']): ?>
                                <span class="badge badge-success">Stored</span>
                            <?php else: ?>
                                <span class="badge badge-muted">Not set</span>
                            <?php endif; ?>
                        </div>
                        <input class="input mono" type="password" id="<?= e($fieldId) ?>"
                               name="secrets[<?= e((string) $secret['key']) ?>]"
                               autocomplete="new-password" spellcheck="false"
                               placeholder="<?= e((string) $secret['placeholder']) ?>"
                               maxlength="<?= (int) $secret['max_length'] ?>"
                               <?= $secret['managed_by_env'] ? 'disabled' : '' ?>>
                        <div class="hint">
                            <?= e((string) $secret['description']) ?>
                            Environment: <span class="mono"><?= e((string) $secret['env']) ?></span>
                            <?php if ($secret['source'] === 'database' && !empty($secret['updated_at'])): ?>
                                · updated <?= e(dt((string) $secret['updated_at'], 'd M Y H:i')) ?>
                            <?php endif; ?>
                        </div>
                        <?php if ($secret['source'] === 'database'): ?>
                            <label class="switch mt-1"><input type="checkbox" name="clear[<?= e((string) $secret['key']) ?>]" value="1"><span class="track"></span> Remove stored value</label>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

        <div class="card card-pad">
            <h3 style="font-size:1.02rem;">Save</h3>
            <p class="small muted">Changes apply immediately to new requests. Every save and removal is written to the audit log — names only, never values.</p>
            <button class="btn btn-primary btn-block" type="submit" <?= $appKeyConfigured ? '' : 'disabled' ?>><i class="bi bi-shield-lock"></i> Save secrets</button>
            <hr>
            <p class="tiny muted mb-0">Rotating <span class="mono">APP_KEY</span> makes stored secrets unreadable; re-enter them afterwards. Prefer environment variables for production deployments.</p>
        </div>
    </div>
</form>
