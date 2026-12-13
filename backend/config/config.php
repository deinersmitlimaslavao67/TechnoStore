<?php

declare(strict_types=1);

/**
 * Factoría de configuración compartida sin constantes globales ni variables globales.
 */

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Core\Config;

return Config::fromEnv($_SERVER);
