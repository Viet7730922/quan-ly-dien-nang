<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

$routes = require __DIR__ . '/config/routes.php';
$router = new Router($routes);

$page = (string) ($_GET['page'] ?? 'dashboard');
$router->dispatch($page);
