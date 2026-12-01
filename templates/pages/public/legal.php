<?php
/** @var string $heading */
/** @var string $updated */
/** @var array $sections */
?>
<section class="section-sm" style="background:var(--surface);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <span class="eyebrow">Legal</span>
        <h1><?= e($heading) ?></h1>
        <p class="small muted">Last updated <?= e($updated) ?></p>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="grid" style="grid-template-columns:240px 1fr;gap:40px;align-items:start;">
            <aside class="card card-pad-sm" style="position:sticky;top:96px;">
                <div class="side-section" style="padding-top:0;">On this page</div>
                <?php foreach ($sections as $index => [$title]): ?>
                    <a class="side-link" href="#s-<?= $index + 1 ?>"><i class="bi bi-dot"></i> <?= e($title) ?></a>
                <?php endforeach; ?>
                <hr>
                <a class="side-link" href="<?= e(url('/terms')) ?>"><i class="bi bi-file-text"></i> Terms</a>
                <a class="side-link" href="<?= e(url('/privacy')) ?>"><i class="bi bi-shield-check"></i> Privacy</a>
            </aside>

            <div class="legal prose">
                <?php foreach ($sections as $index => [$title, $body]): ?>
                    <h2 id="s-<?= $index + 1 ?>"><?= e($title) ?></h2>
                    <p><?= nl2br(e($body)) ?></p>
                <?php endforeach; ?>

                <hr>
                <p class="small muted">
                    Questions about this document? Email
                    <a href="mailto:<?= e((string) settings('support_email', 'support@veltron.digital')) ?>"><?= e((string) settings('support_email', 'support@veltron.digital')) ?></a>
                    or open a support ticket from your dashboard.
                </p>
            </div>
        </div>
    </div>
</section>
