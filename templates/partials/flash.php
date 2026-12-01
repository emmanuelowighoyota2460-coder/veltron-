<?php
/** @var array<string,array<int,string>> $flashes */
$map = ['success' => 'bi-check-circle', 'danger' => 'bi-exclamation-octagon', 'warning' => 'bi-exclamation-triangle', 'info' => 'bi-info-circle'];
$hasFlash = false;
foreach ($map as $type => $icon) {
    if (!empty($flashes[$type])) {
        $hasFlash = true;
    }
}
?>
<?php if ($hasFlash): ?>
    <div class="toast-stack" role="status" aria-live="polite">
        <?php foreach ($map as $type => $icon): ?>
            <?php foreach (($flashes[$type] ?? []) as $message): ?>
                <div class="toast-card <?= e($type) ?>">
                    <i class="bi <?= e($icon) ?>"></i>
                    <div><?= e($message) ?></div>
                    <button class="alert-close" type="button" data-dismiss aria-label="Dismiss"><i class="bi bi-x"></i></button>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
