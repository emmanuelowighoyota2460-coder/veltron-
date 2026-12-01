<?php
declare(strict_types=1);

use App\Core\App;

// Supports both layouts: the document root at /public (VPS, cPanel) and a
// flattened web root that also contains app/ (InfinityFree requires it).
$basePath = is_dir(__DIR__ . '/app') ? __DIR__ : dirname(__DIR__);
require $basePath . '/app/bootstrap.php';

$app = App::boot();
App::run($app);
