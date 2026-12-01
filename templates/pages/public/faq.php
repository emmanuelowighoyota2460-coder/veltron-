<?php
/** @var array $faqs */
?>
<section class="section-sm" style="background:var(--surface);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <span class="eyebrow">FAQ</span>
        <h1>Frequently asked questions</h1>
        <p class="lead">Everything about wallets, orders, providers, security and subscriptions.</p>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="faq">
            <?php foreach ($faqs as $index => $faq): ?>
                <details class="faq-item" <?= $index === 0 ? 'open' : '' ?>>
                    <summary><?= e($faq['q']) ?></summary>
                    <div class="faq-body"><?= e($faq['a']) ?></div>
                </details>
            <?php endforeach; ?>
        </div>

        <div class="card card-pad mt-4" style="max-width:860px;margin-inline:auto;">
            <div class="between">
                <div>
                    <h3 style="font-size:1.05rem;margin-bottom:4px;">Still have a question?</h3>
                    <p class="small muted mb-0">Our support team replies within one business day.</p>
                </div>
                <a class="btn btn-primary" href="<?= e(url('/contact')) ?>">Contact support</a>
            </div>
        </div>
    </div>
</section>
