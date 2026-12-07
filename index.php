<?php

declare(strict_types=1);

require_once __DIR__ . '/backend/bootstrap.php';

$routes = require BACKEND_PATH . '/config/routes.php';
$router = new Router($routes);

$page = (string) ($_GET['page'] ?? 'dashboard');
$router->dispatch($page);
