<?php

use App\Middleware\CorsMiddleware;
use App\Middleware\ErrorMiddleware;
use App\Middleware\LimiteSimultaneo;
use AppConfig\Env;

require_once __DIR__ . '/../vendor/autoload.php';

// Los errores nunca se imprimen en la respuesta: van al log y el cliente
// recibe el JSON generico del ErrorMiddleware. No depende del php.ini.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');

ErrorMiddleware::handle();
Env::load();
CorsMiddleware::handle();
LimiteSimultaneo::porIp($_SERVER['REMOTE_ADDR'] ?? '');

$router = require_once __DIR__ . "/../src/Routes/Api.php";
$router->dispatch();
