<?php
/** @var array $faqs */
$guides = [
    ['Getting started', 'bi-rocket-takeoff', [
        'Create an account with a valid email address and a strong password.',
        'Open the verification email and confirm the address — deposits and orders unlock after that.',
        'Enable two-factor authentication in Settings → Security.',
    ]],
    ['Funding your wallet', 'bi-wallet2', [
        'Open Add Funds and choose an available payment gateway.',
        'Deposits are only credited after the gateway confirms the payment server-side.',
        'If a payment succeeds but the balance does not update, contact support with the reference.',
    ]],
    ['Placing an order', 'bi-bag-check', [
        'Choose a service from the marketplace and review the price shown.',
        'Complete every required field — the provider needs them to fulfil the order.',
        'Confirm the order; funds are held in escrow until the provider responds.',
    ]],
    ['Savings goals', 'bi-piggy-bank', [
        'Create a goal with a target amount and optional deadline.',
        'Contribute from your available wallet balance at any time.',
        'Closing a goal returns its balance to your wallet.',
    ]],
];
?>
<section class="section-sm" style="background:var(--surface);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <span class="eyebrow">Help centre</span>
        <h1>Guides to get the most out of Veltron</h1>
        <p class="lead">Short, practical answers. If you need a person, support is one click away.</p>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="grid grid-2 gap-4">
            <?php foreach ($guides as [$title, $icon, $steps]): ?>
                <div class="card card-pad">
                    <div class="items-center gap-2 mb-2">
                        <span class="feature-icon" style="width:42px;height:42px;margin:0;"><i class="bi <?= e($icon) ?>"></i></span>
                        <h3 style="font-size:1.08rem;margin:0;"><?= e($title) ?></h3>
                    </div>
                    <ol class="small" style="color:var(--text-2);line-height:1.8;margin:0;padding-left:18px;">
                        <?php foreach ($steps as $step): ?><li><?= e($step) ?></li><?php endforeach; ?>
                    </ol>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="section-head center mt-4">
            <h2>Common questions</h2>
        </div>
        <div class="faq">
            <?php foreach ($faqs as $index => $faq): ?>
                <details class="faq-item" <?= $index === 0 ? 'open' : '' ?>>
                    <summary><?= e($faq['q']) ?></summary>
                    <div class="faq-body"><?= e($faq['a']) ?></div>
                </details>
            <?php endforeach; ?>
        </div>

        <div class="cta-band mt-4">
            <h2>Need a human?</h2>
            <p>Open a support ticket from your dashboard for account-specific help, or send us a message.</p>
            <div class="cta-row">
                <a class="btn btn-primary btn-lg" href="<?= e(url($authUser !== null ? '/support' : '/contact')) ?>">
                    <?= $authUser !== null ? 'Open a ticket' : 'Contact us' ?>
                </a>
                <a class="btn btn-light btn-lg" href="<?= e(url('/faq')) ?>">Read the full FAQ</a>
            </div>
        </div>
    </div>
</section>
