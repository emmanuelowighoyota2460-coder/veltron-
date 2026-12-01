<?php
declare(strict_types=1);

use App\Core\App;

require dirname(__DIR__) . '/app/bootstrap.php';

$app = App::boot();
App::run($app);
