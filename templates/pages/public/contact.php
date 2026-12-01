<?php
$supportEmail = (string) settings('support_email', 'support@veltron.digital');
$supportPhone = (string) settings('support_phone', '');
$address = (string) settings('company_address', '');
?>
<section class="section-sm" style="background:var(--surface);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <span class="eyebrow">Contact</span>
        <h1>Talk to the Veltron team</h1>
        <p class="lead">Account questions, order issues or partnership enquiries — we reply within one business day.</p>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="grid grid-2 gap-4">
            <div class="card card-pad">
                <h3 style="font-size:1.1rem;">Send a message</h3>
                <p class="small muted">Fields marked with <span style="color:var(--danger);">*</span> are required.</p>

                <form method="post" action="<?= e(url('/contact')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="form-grid">
                        <div class="field">
                            <label class="label" for="name">Full name <span class="req">*</span></label>
                            <input class="input" type="text" id="name" name="name" value="<?= e(old('name')) ?>" required maxlength="120" autocomplete="name">
                            <?php if (error_for('name')): ?><div class="error-text"><?= e(error_for('name')) ?></div><?php endif; ?>
                        </div>
                        <div class="field">
                            <label class="label" for="email">Email address <span class="req">*</span></label>
                            <input class="input" type="email" id="email" name="email" value="<?= e(old('email')) ?>" required maxlength="190" autocomplete="email">
                            <?php if (error_for('email')): ?><div class="error-text"><?= e(error_for('email')) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="field">
                        <label class="label" for="subject">Subject <span class="req">*</span></label>
                        <input class="input" type="text" id="subject" name="subject" value="<?= e(old('subject')) ?>" required maxlength="190">
                        <?php if (error_for('subject')): ?><div class="error-text"><?= e(error_for('subject')) ?></div><?php endif; ?>
                    </div>
                    <div class="field">
                        <label class="label" for="message">Message <span class="req">*</span></label>
                        <textarea class="textarea" id="message" name="message" required maxlength="4000" rows="6"><?= e(old('message')) ?></textarea>
                        <div class="hint">Please include order references if your message concerns a purchase.</div>
                        <?php if (error_for('message')): ?><div class="error-text"><?= e(error_for('message')) ?></div><?php endif; ?>
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Send message</button>
                </form>
            </div>

            <div>
                <div class="card card-pad mb-2">
                    <h3 style="font-size:1.05rem;">Direct channels</h3>
                    <div class="list mt-1">
                        <div class="list-row">
                            <span class="ic"><i class="bi bi-envelope"></i></span>
                            <div class="list-main"><strong>Email</strong><span>Usually answered within a business day</span></div>
                            <div class="list-side"><a class="link small" href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a></div>
                        </div>
                        <?php if ($supportPhone !== ''): ?>
                            <div class="list-row">
                                <span class="ic"><i class="bi bi-telephone"></i></span>
                                <div class="list-main"><strong>Phone</strong><span>Business hours</span></div>
                                <div class="list-side"><span class="small"><?= e($supportPhone) ?></span></div>
                            </div>
                        <?php endif; ?>
                        <div class="list-row">
                            <span class="ic"><i class="bi bi-life-preserver"></i></span>
                            <div class="list-main"><strong>Support tickets</strong><span>Fastest route for account-specific issues</span></div>
                            <div class="list-side"><a class="link small" href="<?= e(url($authUser !== null ? '/support' : '/login')) ?>">Open</a></div>
                        </div>
                    </div>
                    <?php if ($address !== ''): ?>
                        <hr>
                        <p class="small muted mb-0"><i class="bi bi-geo-alt"></i> <?= nl2br(e($address)) ?></p>
                    <?php endif; ?>
                </div>

                <div class="notice"><i class="bi bi-shield-exclamation"></i><span>Never send passwords, API keys, card numbers or one-time codes by email or through this form. Veltron staff will never ask for them.</span></div>
            </div>
        </div>
    </div>
</section>
