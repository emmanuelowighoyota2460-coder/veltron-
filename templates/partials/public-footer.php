<?php
$supportEmail = (string) settings('support_email', 'support@veltron.digital');
$year = date('Y');
?>
<footer class="site-footer">
    <div class="container-vd">
        <div class="footer-note">
            <strong>Provider services notice:</strong> digital services are fulfilled by third-party providers through the Tudowebs API.
            Availability depends on the platform API plan. Cryptocurrency prices are informational and Veltron Digital does not custody digital assets.
            Wallet balances are internal records, not bank deposits.
        </div>

        <div class="footer-grid">
            <div class="footer-brand">
                <a class="brand light" href="<?= e(url('/')) ?>">
                    <img class="brand-mark" src="<?= e(url('/assets/img/logo-mark.svg')) ?>" alt="" width="40" height="40">
                    <span class="brand-name"><?= e($appName) ?><span>Digital Ecosystem</span></span>
                </a>
                <p><?= e($appTagline) ?> One secure account for digital services, wallet movements, market intelligence and business reporting.</p>
                <div class="footer-social">
                    <a href="<?= e(url('/contact')) ?>" aria-label="Contact us"><i class="bi bi-envelope"></i></a>
                    <a href="<?= e(url('/help')) ?>" aria-label="Help centre"><i class="bi bi-life-preserver"></i></a>
                    <a href="<?= e(url('/faq')) ?>" aria-label="FAQ"><i class="bi bi-question-circle"></i></a>
                </div>
            </div>

            <div class="footer-col">
                <h5>Platform</h5>
                <a href="<?= e(url('/services')) ?>">Services</a>
                <a href="<?= e(url('/pricing')) ?>">Pricing</a>
                <a href="<?= e(url('/plans')) ?>">Subscription plans</a>
                <a href="<?= e(url('/crypto')) ?>">Crypto markets</a>
            </div>

            <div class="footer-col">
                <h5>Company</h5>
                <a href="<?= e(url('/about')) ?>">About Veltron</a>
                <a href="<?= e(url('/contact')) ?>">Contact</a>
                <a href="<?= e(url('/help')) ?>">Help centre</a>
                <a href="<?= e(url('/faq')) ?>">FAQ</a>
            </div>

            <div class="footer-col">
                <h5>Legal</h5>
                <a href="<?= e(url('/terms')) ?>">Terms of service</a>
                <a href="<?= e(url('/privacy')) ?>">Privacy policy</a>
                <a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a>
            </div>
        </div>

        <div class="footer-bottom">
            <span>&copy; <?= e($year) ?> <?= e($appName) ?>. All rights reserved.</span>
            <div class="legal-links">
                <a href="<?= e(url('/terms')) ?>">Terms</a>
                <a href="<?= e(url('/privacy')) ?>">Privacy</a>
                <a href="<?= e(url('/sitemap.xml')) ?>">Sitemap</a>
            </div>
        </div>
    </div>
</footer>
