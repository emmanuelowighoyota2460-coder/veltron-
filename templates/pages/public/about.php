<?php
/** @var array $stats */
?>
<section class="section-sm" style="background:var(--surface);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <span class="eyebrow">About Veltron</span>
        <h1 style="max-width:780px;">A digital services marketplace and financial management platform in one account</h1>
        <p class="lead" style="max-width:720px;">Veltron Digital exists because buying digital services and keeping the money side straight are usually two separate jobs. We put the catalogue, the ledger and the reporting on one platform.</p>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="grid grid-2 gap-4">
            <div class="prose">
                <h2>What we do</h2>
                <p>Veltron Digital gives individuals and businesses a single verified account to purchase digital services, hold an internal balance, track orders and understand their financial activity.</p>
                <p>Services are not hard-coded. The platform reads the provider catalogue at runtime — service names, categories, scopes, required fields and availability — then publishes only what the active API plan, the provider and the API key permissions allow.</p>
                <p>Every financial movement is written to a balanced double-entry ledger. Wallet balances are computed from that ledger on the server, never from anything the browser sends.</p>

                <h2>How we work with providers</h2>
                <p>Digital fulfilment is delivered by third-party providers through the Tudowebs API. When you confirm an order we hold the amount in escrow, submit the provider request with an idempotency key, and settle or refund based on the provider's verified response and webhook events.</p>
                <p>Provider plan entitlements are separate from Veltron subscription entitlements. A Veltron plan changes platform features; it never implies that a provider service is included.</p>
            </div>

            <div>
                <div class="card card-pad mb-2">
                    <h3 style="font-size:1.05rem;">Platform at a glance</h3>
                    <div class="grid grid-3 mt-2" style="gap:12px;">
                        <div><div class="stat-label">Services indexed</div><div class="stat-value"><?= number_format($stats['services']) ?></div></div>
                        <div><div class="stat-label">Orders completed</div><div class="stat-value"><?= number_format($stats['orders']) ?></div></div>
                        <div><div class="stat-label">Accounts</div><div class="stat-value"><?= number_format($stats['customers']) ?></div></div>
                    </div>
                </div>

                <div class="card card-pad mb-2">
                    <h3 style="font-size:1.05rem;">What we are not</h3>
                    <ul class="feature-list" style="margin-top:14px;">
                        <li><i class="bi bi-dash-circle" style="color:var(--muted);"></i> Not a bank. Wallet balances are internal records, not insured deposits.</li>
                        <li><i class="bi bi-dash-circle" style="color:var(--muted);"></i> Not a crypto custodian. Market data is informational; portfolios are manually recorded.</li>
                        <li><i class="bi bi-dash-circle" style="color:var(--muted);"></i> Not an investment adviser. Nothing on the platform is financial advice.</li>
                        <li><i class="bi bi-dash-circle" style="color:var(--muted);"></i> Not the provider. Service delivery, stock and provider availability remain theirs.</li>
                    </ul>
                </div>

                <div class="notice"><i class="bi bi-shield-check"></i><span>Regulated payment flows are enabled by the administrator only after the gateway and compliance requirements are in place.</span></div>
            </div>
        </div>
    </div>
</section>

<section class="section" style="background:var(--surface);border-top:1px solid var(--border);">
    <div class="container-vd">
        <div class="section-head center">
            <span class="eyebrow">Principles</span>
            <h2>How we build</h2>
        </div>
        <div class="grid grid-3">
            <div class="feature-card"><div class="feature-icon"><i class="bi bi-bounding-box"></i></div><h3>Modular by design</h3><p>Services, controllers and integrations are separate layers so a new provider capability never requires rebuilding the platform.</p></div>
            <div class="feature-card"><div class="feature-icon green"><i class="bi bi-check2-square"></i></div><h3>Honest states</h3><p>Features awaiting configuration say so. Simulated data is labelled. Unavailable services explain exactly why they are unavailable.</p></div>
            <div class="feature-card"><div class="feature-icon amber"><i class="bi bi-shield-lock"></i></div><h3>Security first</h3><p>Server-side validation, hashed credentials, encrypted secrets, signed webhooks and full audit logging.</p></div>
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="container-vd">
        <div class="cta-band">
            <h2>Talk to us about your use case</h2>
            <p>Whether you need a services marketplace for your team or a reporting workflow for your business, we can help you scope it.</p>
            <div class="cta-row">
                <a class="btn btn-primary btn-lg" href="<?= e(url('/contact')) ?>">Contact Veltron</a>
                <a class="btn btn-light btn-lg" href="<?= e(url('/services')) ?>">See our services</a>
            </div>
        </div>
    </div>
</section>
