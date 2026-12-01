<?php
/**
 * Standalone 500 page (loaded directly by the bootstrap exception handler).
 */
$appName = 'Veltron Digital';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Something went wrong — <?= htmlspecialchars($appName, ENT_QUOTES) ?></title>
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="/assets/vendor/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<div class="section">
    <div class="container-vd">
        <div class="card card-pad" style="max-width:620px;margin:0 auto;text-align:center;">
            <div class="feature-icon" style="margin:0 auto 18px;"><i class="bi bi-server"></i></div>
            <div class="eyebrow" style="justify-content:center;">Error 500</div>
            <h1 style="font-size:2rem;">Something went wrong on our side</h1>
            <p class="lead">The request could not be completed. Our team has been notified and is looking into it.</p>
            <div class="cta-row" style="justify-content:center;margin-top:24px;">
                <a class="btn btn-primary" href="/">Return to the homepage</a>
            </div>
            <p class="small muted" style="margin:18px 0 0;">If the problem continues, contact support and reference the time of the error.</p>
        </div>
    </div>
</div>
</body>
</html>
