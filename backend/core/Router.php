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

        AuthService::startSession();
        $auth = new AuthService();
        $currentUser = $auth->currentUser();

        if (!empty($route['public'])) {
            $controller = new $controllerName();
            $controller->$actionName([
                'activePage' => $activePage,
                'pageTitle' => $route['title'],
            ]);
            return;
        }

        if ($currentUser === null) {
            header('Location: index.php?page=login&next=' . rawurlencode($activePage));
            exit;
        }

        if (!empty($route['roles']) && !AuthService::userHasRole($currentUser, $route['roles'])) {
            http_response_code(403);
            exit('Bạn không có quyền truy cập chức năng này.');
        }
        $csrfToken = AuthService::csrfToken();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $controller = new $controllerName();
        $controller->$actionName([
            'activePage' => $activePage,
            'pageTitle' => $route['title'],
            'currentUser' => $currentUser,
            'csrfToken' => $csrfToken,
        ]);
    }
}
