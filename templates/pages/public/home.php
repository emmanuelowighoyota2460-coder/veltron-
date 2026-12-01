<?php
/**
 * @var array $plans
 * @var array $featuredServices
 * @var array $categories
 * @var array $market
 * @var array $stats
 * @var bool $catalogReady
 * @var string $announcement
 */
$marketCoins = array_slice($market['data'] ?? [], 0, 4);
$totalCategories = count($categories);
$totalServices = 0;
foreach ($categories as $category) {
    $totalServices += count($category['services']);
}
?>
<?php if ($announcement !== ''): ?>
    <div class="alert alert-info" style="margin:0;border-radius:0;justify-content:center;border:0;border-bottom:1px solid var(--border);">
        <i class="bi bi-megaphone"></i> <span><?= e($announcement) ?></span>
    </div>
<?php endif; ?>

<section class="hero">
    <div class="hero-glow one"></div>
    <div class="hero-glow two"></div>
    <div class="container-vd">
        <div class="hero-inner">
            <div class="fade-up">
                <div class="hero-badge">
                    <span class="tag">NEW</span>
                    <span>One platform for services, wallet and market intelligence</span>
                </div>
                <h1>Your digital world.<br><span class="text-gradient">One powerful platform.</span></h1>
                <p class="lead">
                    Veltron Digital unifies a verified digital services marketplace with a double-entry wallet,
                    portfolio tracking, automated savings and business reporting — built for individuals and teams.
                </p>
                <div class="hero-actions">
                    <a class="btn btn-primary btn-lg" href="<?= e(url($authUser !== null ? '/dashboard' : '/register')) ?>">
                        <i class="bi bi-rocket-takeoff"></i> Get started
                    </a>
                    <a class="btn btn-outline btn-lg" style="color:#DBE6F8;border-color:rgba(255,255,255,.28);" href="<?= e(url('/login')) ?>">
                        <i class="bi bi-box-arrow-in-right"></i> Sign in
                    </a>
                </div>
                <div class="hero-trust">
                    <span class="t-item"><i class="bi bi-shield-check"></i> CSRF &amp; rate-limit protected</span>
                    <span class="t-item"><i class="bi bi-journal-check"></i> Balanced ledger</span>
                    <span class="t-item"><i class="bi bi-plug"></i> Live catalogue sync</span>
                </div>
                <div class="hero-stats">
                    <div class="h-stat"><strong><?= number_format($stats['services']) ?></strong><span>Services indexed</span></div>
                    <div class="h-stat"><strong><?= number_format($stats['orders']) ?></strong><span>Orders completed</span></div>
                    <div class="h-stat"><strong><?= number_format($stats['customers']) ?></strong><span>Accounts created</span></div>
                </div>
            </div>

            <div class="hero-visual fade-up d2">
                <div class="mock">
                    <div class="mock-head">
                        <div class="dots"><span></span><span></span><span></span></div>
                        <span class="mock-live">Ledger live</span>
                    </div>
                    <div class="mock-balance">$4,280.50</div>
                    <div class="mock-label">Available balance · USD</div>

                    <?php if ($featuredServices !== []): ?>
                        <div class="mock-rows">
                            <?php foreach (array_slice($featuredServices, 0, 3) as $service): ?>
                                <div class="mock-row">
                                    <span class="ic"><i class="bi <?= e($service['category_icon'] ?: 'bi-grid') ?>"></i></span>
                                    <span>
                                        <span class="nm d-block"><?= e($service['name']) ?></span>
                                        <span class="sb"><?= e($service['category_name'] ?? 'Digital service') ?></span>
                                    </span>
                                    <span class="amt"><?= $service['pricing']['configured'] ? e(money((int) $service['pricing']['customer_minor'])) : 'Live price' ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="mock-rows">
                            <div class="mock-row"><span class="ic"><i class="bi bi-wallet2"></i></span><span><span class="nm d-block">Wallet funded</span><span class="sb">Deposit confirmed</span></span><span class="amt up">+$250.00</span></div>
                            <div class="mock-row"><span class="ic"><i class="bi bi-bag-check"></i></span><span><span class="nm d-block">Order completed</span><span class="sb">Provider fulfilled</span></span><span class="amt">−$12.40</span></div>
                            <div class="mock-row"><span class="ic"><i class="bi bi-piggy-bank"></i></span><span><span class="nm d-block">Savings goal</span><span class="sb">Monthly contribution</span></span><span class="amt up">62%</span></div>
                        </div>
                    <?php endif; ?>

                    <div class="mock-float f1">
                        <span class="ic" style="background:rgba(22,163,106,.2);color:#6FE3B4;"><i class="bi bi-shield-check"></i></span>
                        <span><strong style="display:block;">Signature verified</strong><span style="color:#7E92B3;">Webhook accepted</span></span>
                    </div>
                    <div class="mock-float f2">
                        <span class="ic" style="background:rgba(22,199,232,.2);color:#7DE7F7;"><i class="bi bi-graph-up"></i></span>
                        <span><strong style="display:block;">+3.4%</strong><span style="color:#7E92B3;">24h market</span></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="trust-strip">
    <div class="container-vd">
        <div class="trust-row">
            <span class="t-label">Built on</span>
            <span class="trust-item"><i class="bi bi-database-check"></i> Double-entry ledger</span>
            <span class="trust-item"><i class="bi bi-shield-lock"></i> Encrypted secrets</span>
            <span class="trust-item"><i class="bi bi-plug"></i> Tudowebs API</span>
            <span class="trust-item"><i class="bi bi-currency-bitcoin"></i> CoinGecko market data</span>
            <span class="trust-item"><i class="bi bi-phone"></i> Mobile-first interface</span>
        </div>
    </div>
</div>

<section class="section">
    <div class="container-vd">
        <div class="section-head center">
            <span class="eyebrow">Why Veltron</span>
            <h2>A single operating layer for digital trade and finance</h2>
            <p class="lead">Stop stitching together providers, spreadsheets and dashboards. Veltron connects the catalogue, the money and the reporting.</p>
        </div>

        <div class="grid grid-3">
            <div class="feature-card">
                <div class="feature-icon"><i class="bi bi-bag-check"></i></div>
                <h3>Verified service catalogue</h3>
                <p>Every service is discovered from the provider catalogue and shown only when your plan, the provider and the API key scope all allow it.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon cyan"><i class="bi bi-wallet2"></i></div>
                <h3>Wallet with a real ledger</h3>
                <p>Deposits, orders, refunds and savings move through balanced ledger entries with unique references and immutable audit trails.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon green"><i class="bi bi-pie-chart"></i></div>
                <h3>Portfolio &amp; savings in one view</h3>
                <p>Record holdings, track unrealised performance and set savings targets with recurring contributions and progress tracking.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon amber"><i class="bi bi-graph-up-arrow"></i></div>
                <h3>Analytics you can export</h3>
                <p>Spending by service, monthly movement and order performance with date filters plus CSV and PDF statement exports.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="bi bi-buildings"></i></div>
                <h3>Business reporting</h3>
                <p>Separate business profile details, tax identifiers and financial reports for teams operating through the platform.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon cyan"><i class="bi bi-shield-check"></i></div>
                <h3>Security by default</h3>
                <p>Hashed passwords, hardened sessions, CSRF tokens, rate limiting, two-factor authentication and audit logging on every action.</p>
            </div>
        </div>
    </div>
</section>

<section class="section" style="background:var(--surface);border-top:1px solid var(--border);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <div class="between mb-4" style="align-items:flex-end;">
            <div class="section-head" style="margin-bottom:0;">
                <span class="eyebrow">Marketplace</span>
                <h2>Featured digital services</h2>
                <p class="lead"><?= $catalogReady ? e($totalServices . ' services across ' . $totalCategories . ' categories are currently enabled.') : 'The catalogue is being synchronised. Connect the provider API to publish live services.' ?></p>
            </div>
            <a class="btn btn-outline" href="<?= e(url('/services')) ?>">Browse all services <i class="bi bi-arrow-right"></i></a>
        </div>

        <?php if ($featuredServices !== []): ?>
            <div class="grid grid-3">
                <?php foreach ($featuredServices as $service): ?>
                    <a class="service-card" href="<?= e(url('/marketplace/' . $service['slug'])) ?>" style="color:inherit;">
                        <div class="service-icon"><i class="bi <?= e($service['category_icon'] ?: 'bi-grid') ?>"></i></div>
                        <h4><?= e($service['name']) ?></h4>
                        <p><?= e(mb_strimwidth((string) ($service['description'] ?? ''), 0, 120, '…')) ?></p>
                        <div class="service-meta">
                            <span><?= e($service['category_name'] ?? 'Service') ?></span>
                            <span class="price"><?= $service['pricing']['configured'] ? e(money((int) $service['pricing']['customer_minor'])) : 'Priced live' ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="card card-pad">
                <div class="empty">
                    <div class="ei"><i class="bi bi-plug"></i></div>
                    <h4>Catalogue not synchronised yet</h4>
                    <p>Service listings are generated from the live provider catalogue. An administrator can connect the API key and run a sync from the admin panel — nothing is hard-coded.</p>
                    <a class="btn btn-primary" href="<?= e(url('/register')) ?>">Create an account</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="grid grid-2 gap-4" style="align-items:center;">
            <div>
                <span class="eyebrow">Financial management</span>
                <h2>Money in, money out — always reconciled</h2>
                <p class="lead">The Veltron wallet is an internal accounting record backed by a double-entry ledger. Each transaction carries a unique reference, balanced debit and credit entries, status and timestamp.</p>

                <div class="security-grid mt-3">
                    <div class="security-item">
                        <i class="bi bi-arrow-left-right"></i>
                        <div><h4>Atomic movements</h4><p>Balance changes are applied inside database transactions with row locking.</p></div>
                    </div>
                    <div class="security-item">
                        <i class="bi bi-fingerprint"></i>
                        <div><h4>Idempotent charges</h4><p>Provider requests carry idempotency keys so retries never double-charge.</p></div>
                    </div>
                    <div class="security-item">
                        <i class="bi bi-file-earmark-text"></i>
                        <div><h4>Statements on demand</h4><p>Download a dated statement as PDF or export raw transactions as CSV.</p></div>
                    </div>
                    <div class="security-item">
                        <i class="bi bi-arrow-counterclockwise"></i>
                        <div><h4>Refund tracking</h4><p>Failed provider orders return escrowed funds automatically and are logged.</p></div>
                    </div>
                </div>
            </div>

            <div class="card card-pad">
                <div class="between mb-2">
                    <div>
                        <div class="stat-label">Recent ledger activity</div>
                        <div class="stat-value">$1,284.90</div>
                    </div>
                    <span class="badge badge-success"><i class="bi bi-check2-circle"></i> Balanced</span>
                </div>
                <canvas data-chart="line" data-label="Net movement" data-currency="USD"
                        data-labels='["Jan","Feb","Mar","Apr","May","Jun"]'
                        data-values='[180,240,210,320,290,410]'
                        height="180" aria-label="Illustrative wallet movement chart"></canvas>
                <div class="chart-legend"><span><i class="legend-dot" style="background:#246BFD;"></i> Wallet movement (illustrative)</span></div>
                <hr>
                <div class="list">
                    <div class="list-row">
                        <span class="ic in"><i class="bi bi-arrow-down-left"></i></span>
                        <div class="list-main"><strong>Deposit confirmed</strong><span>Payment gateway · verified server-side</span></div>
                        <div class="list-side"><strong class="amount-in">+$250.00</strong><span>Posted</span></div>
                    </div>
                    <div class="list-row">
                        <span class="ic out"><i class="bi bi-arrow-up-right"></i></span>
                        <div class="list-main"><strong>Service order</strong><span>Escrow held, provider notified</span></div>
                        <div class="list-side"><strong>−$18.20</strong><span>Completed</span></div>
                    </div>
                    <div class="list-row">
                        <span class="ic"><i class="bi bi-piggy-bank"></i></span>
                        <div class="list-main"><strong>Savings contribution</strong><span>Goal: Emergency fund</span></div>
                        <div class="list-side"><strong>$100.00</strong><span>Saved</span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section" style="background:var(--surface);border-top:1px solid var(--border);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <div class="between mb-4" style="align-items:flex-end;">
            <div class="section-head" style="margin-bottom:0;">
                <span class="eyebrow">Market intelligence</span>
                <h2>Cryptocurrency market preview</h2>
                <p class="lead">Prices, market capitalisation and 24-hour movement from a licensed market-data provider. Informational only — Veltron does not custody crypto.</p>
            </div>
            <a class="btn btn-outline" href="<?= e(url($authUser !== null ? '/crypto' : '/register')) ?>">Open market dashboard <i class="bi bi-arrow-right"></i></a>
        </div>

        <?php if ($marketCoins !== []): ?>
            <div class="grid grid-4">
                <?php foreach ($marketCoins as $coin): ?>
                    <?php $up = ($coin['change_24h'] ?? 0) >= 0; ?>
                    <div class="card card-pad-sm">
                        <div class="between">
                            <div class="items-center gap-2">
                                <?php if (!empty($coin['image'])): ?>
                                    <img class="coin-icon" src="<?= e($coin['image']) ?>" alt="" width="34" height="34" loading="lazy">
                                <?php endif; ?>
                                <div>
                                    <div class="strong"><?= e($coin['symbol']) ?></div>
                                    <div class="tiny muted"><?= e($coin['name']) ?></div>
                                </div>
                            </div>
                            <span class="<?= $up ? 'delta-up' : 'delta-down' ?> tiny">
                                <i class="bi <?= $up ? 'bi-arrow-up-right' : 'bi-arrow-down-right' ?>"></i>
                                <?= e(number_format((float) $coin['change_24h'], 2)) ?>%
                            </span>
                        </div>
                        <div class="mt-2" style="font-family:var(--display);font-size:1.15rem;">
                            $<?= e(number_format((float) $coin['price'], (float) $coin['price'] < 1 ? 6 : 2)) ?>
                        </div>
                        <div class="tiny muted">MCap $<?= e(number_format((float) $coin['market_cap'] / 1e9, 2)) ?>B</div>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="tiny muted mt-2"><?= e((string) ($market['message'] ?? '')) ?> Source: CoinGecko. Not investment advice.</p>
        <?php else: ?>
            <div class="card card-pad">
                <div class="empty">
                    <div class="ei"><i class="bi bi-graph-up"></i></div>
                    <h4>Market data unavailable</h4>
                    <p><?= e((string) ($market['message'] ?? 'The market data provider did not respond. Prices are never simulated or estimated.')) ?></p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="section-head center">
            <span class="eyebrow">How it works</span>
            <h2>From catalogue to completed order in four steps</h2>
        </div>
        <div class="steps">
            <div class="step"><div class="step-num">1</div><h4>Create your account</h4><p>Register, confirm your email and enable two-factor authentication for extra protection.</p></div>
            <div class="step"><div class="step-num">2</div><h4>Fund your wallet</h4><p>Deposits are verified with the payment gateway before any balance is credited.</p></div>
            <div class="step"><div class="step-num">3</div><h4>Choose a service</h4><p>Complete the fields the provider requires. Funds are held in escrow, not charged twice.</p></div>
            <div class="step"><div class="step-num">4</div><h4>Track delivery</h4><p>Status updates arrive through verified webhooks and appear on your order timeline.</p></div>
        </div>
    </div>
</section>

<section class="section" style="background:var(--surface);border-top:1px solid var(--border);">
    <div class="container-vd">
        <div class="grid grid-2 gap-4" style="align-items:center;">
            <div>
                <span class="eyebrow">Security</span>
                <h2>Engineered for financial integrity</h2>
                <p class="lead">Every sensitive operation is validated server-side. Clients never send balances, prices or permissions.</p>
                <div class="grid grid-2 mt-3" style="gap:14px;">
                    <div class="security-item"><i class="bi bi-lock"></i><div><h4>Password hashing</h4><p>PHP <span class="mono">password_hash()</span> with automatic rehashing.</p></div></div>
                    <div class="security-item"><i class="bi bi-database-lock"></i><div><h4>Prepared statements</h4><p>All SQL parameterised; no string-built queries with input.</p></div></div>
                    <div class="security-item"><i class="bi bi-envelope-check"></i><div><h4>Email verification</h4><p>Single-use, expiring tokens hashed at rest.</p></div></div>
                    <div class="security-item"><i class="bi bi-phone-vibrate"></i><div><h4>Two-factor</h4><p>TOTP authenticator apps with backup codes and Telegram challenges.</p></div></div>
                </div>
            </div>
            <div class="card card-pad">
                <h3 style="font-size:1.05rem;">What we never do</h3>
                <ul class="feature-list" style="margin-top:16px;">
                    <li><i class="bi bi-x-circle" style="color:var(--danger);"></i> Expose the provider API key in HTML, JavaScript or responses.</li>
                    <li><i class="bi bi-x-circle" style="color:var(--danger);"></i> Trust an amount or price supplied by the browser.</li>
                    <li><i class="bi bi-x-circle" style="color:var(--danger);"></i> Mark a failed provider order as successful.</li>
                    <li><i class="bi bi-x-circle" style="color:var(--danger);"></i> Process a webhook without a valid HMAC signature.</li>
                    <li><i class="bi bi-x-circle" style="color:var(--danger);"></i> Present simulated market prices as real data.</li>
                </ul>
                <div class="notice mt-2"><i class="bi bi-info-circle"></i><span>Deposits and withdrawals stay disabled until a payment provider and compliance requirements are configured by the administrator.</span></div>
            </div>
        </div>
    </div>
</section>

<section class="section" id="plans">
    <div class="container-vd">
        <div class="section-head center">
            <span class="eyebrow">Subscriptions</span>
            <h2>Plans that scale with your operation</h2>
            <p class="lead">Veltron plan entitlements are separate from any provider API plan. Service availability is always determined by the live API plan.</p>
        </div>

        <?php if ($plans !== []): ?>
            <div class="price-grid">
                <?php foreach ($plans as $index => $plan): ?>
                    <div class="price-card <?= $index === 1 ? 'featured' : '' ?>">
                        <h3><?= e($plan['name']) ?></h3>
                        <p class="price-desc"><?= e($plan['description'] ?? '') ?></p>
                        <div class="price">
                            <?= (int) $plan['price_minor'] === 0 ? 'Free' : '$' . e(number_format((int) $plan['price_minor'] / 100, 2)) ?>
                            <?php if ((int) $plan['price_minor'] > 0): ?><small>/<?= e($plan['interval']) ?></small><?php endif; ?>
                        </div>
                        <ul class="feature-list">
                            <?php foreach ($plan['features'] as $feature): ?>
                                <li><i class="bi bi-check2"></i> <?= e($feature['label']) ?><?= $feature['limit_value'] !== null ? ' <span class="muted">(up to ' . (int) $feature['limit_value'] . ')</span>' : '' ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <a class="btn <?= $index === 1 ? 'btn-primary' : 'btn-outline' ?> btn-block" href="<?= e(url($authUser !== null ? '/subscriptions' : '/register')) ?>">
                            <?= (int) $plan['price_minor'] === 0 ? 'Start free' : 'Choose ' . $plan['name'] ?>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="center mt-3"><a href="<?= e(url('/plans')) ?>" class="link">Compare every plan in detail <i class="bi bi-arrow-right"></i></a></p>
        <?php endif; ?>
    </div>
</section>

<section class="section" style="background:var(--surface);border-top:1px solid var(--border);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <div class="section-head center">
            <span class="eyebrow">Customers</span>
            <h2>Built for people who move fast</h2>
        </div>
        <div class="grid grid-3">
            <div class="testimonial">
                <div class="stars">★★★★★</div>
                <p>“I replaced three separate dashboards with Veltron. The catalogue is honest about what my plan includes, and the wallet statement matches my records line for line.”</p>
                <div class="who"><span class="av">AO</span><div><strong>Adaeze O.</strong><span>Operations lead, Lagos</span></div></div>
            </div>
            <div class="testimonial">
                <div class="stars">★★★★★</div>
                <p>“The escrow flow is the part I trust most. When a provider failed an order, the funds came back to my balance and the order history explained exactly why.”</p>
                <div class="who"><span class="av">MK</span><div><strong>Marcus K.</strong><span>Founder, Nairobi</span></div></div>
            </div>
            <div class="testimonial">
                <div class="stars">★★★★★</div>
                <p>“Monthly reporting used to take me a day. Now I filter the period, export the PDF and send it to my accountant in minutes.”</p>
                <div class="who"><span class="av">SR</span><div><strong>Sofia R.</strong><span>Finance manager, Lisbon</span></div></div>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="section-head center">
            <span class="eyebrow">FAQ</span>
            <h2>Questions, answered</h2>
        </div>
        <div class="faq">
            <details class="faq-item" open>
                <summary>Do I need a subscription to buy services?</summary>
                <div class="faq-body">No. A free account can browse the enabled catalogue and place orders once your email is verified and your wallet is funded. Paid plans add analytics, portfolios, savings limits and reporting.</div>
            </details>
            <details class="faq-item">
                <summary>How are service prices set?</summary>
                <div class="faq-body">Provider cost plus the platform margin, minus any plan discount, both configurable by the administrator. Orders are always charged at the price shown when you confirm, and a provider price change returns your funds instead of charging you more.</div>
            </details>
            <details class="faq-item">
                <summary>Is my wallet a bank account?</summary>
                <div class="faq-body">No. It is an internal accounting record of funds you deposited through a configured payment provider. It is not a deposit account and is not insured.</div>
            </details>
            <details class="faq-item">
                <summary>What data do you collect for orders?</summary>
                <div class="faq-body">Only the fields the provider requires to fulfil the specific service. Those fields are shown on the service page before you confirm, and the credential fields are never returned to the browser after submission.</div>
            </details>
            <details class="faq-item">
                <summary>Can I use Veltron for my business?</summary>
                <div class="faq-body">Yes. Business and Enterprise plans add business reporting, saved company and tax details and higher portfolio and savings limits.</div>
            </details>
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="container-vd">
        <div class="cta-band">
            <h2>Start with a free account. Add power when you need it.</h2>
            <p>Create your Veltron Digital account, verify your email and explore the marketplace — no card required to register.</p>
            <div class="cta-row">
                <a class="btn btn-primary btn-lg" href="<?= e(url('/register')) ?>"><i class="bi bi-person-plus"></i> Create free account</a>
                <a class="btn btn-light btn-lg" href="<?= e(url('/services')) ?>">Explore services</a>
            </div>
        </div>
    </div>
</section>
