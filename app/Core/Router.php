<?php

declare(strict_types=1);

/**
 * Bộ định tuyến URL (Routing Engine - Học phần 08).
 * Đối chiếu tham số ?page=... với bảng routes để gọi đúng Controller và Action.
 */
final class Router
{
    private array $routes;

    public function __construct(array $routes)
    {
        $this->routes = $routes;
    }

    public function dispatch(string $page): void
    {
        $activePage = $page;
        if (!isset($this->routes[$activePage])) {
            http_response_code(404);
            $activePage = 'dashboard';
        }

        $route = $this->routes[$activePage];
        $controllerName = $route['controller'];
        $actionName = $route['action'];

        $controller = new $controllerName();
        $controller->$actionName([
            'activePage' => $activePage,
            'pageTitle' => $route['title'],
        ]);
    }
}
