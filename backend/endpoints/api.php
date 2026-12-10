<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use App\Core\Kernel;

Kernel::boot()->handle(require __DIR__ . '/routes.php');
