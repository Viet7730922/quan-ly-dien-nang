<?php

declare(strict_types=1);

/**
 * Bảng định tuyến URL (tương đương RouteConfig trong ASP.NET MVC - Học phần 08).
 * Ánh xạ tham số ?page=... sang Controller và Action tương ứng.
 */
return [
    'login' => [
        'controller' => 'AuthController',
        'action' => 'login',
        'title' => 'Đăng nhập',
        'public' => true,
    ],
    'register' => [
        'controller' => 'AuthController',
        'action' => 'register',
        'title' => 'Đăng ký tài khoản',
        'public' => true,
    ],
    'account' => [
        'controller' => 'AccountController',
        'action' => 'index',
        'title' => 'Thông tin tài khoản',
    ],
    'logout' => [
        'controller' => 'AuthController',
        'action' => 'logout',
        'title' => 'Đăng xuất',
    ],
    'account' => [
        'controller' => 'AuthController',
        'action' => 'account',
        'title' => 'Thông tin tài khoản',
    ],
    'dashboard' => [
        'controller' => 'DashboardController',
        'action' => 'index',
        'title' => 'Tổng quan năng lượng',
    ],
    'rooms' => [
        'controller' => 'RoomController',
        'action' => 'index',
        'title' => 'Phòng & thiết bị',
    ],
    'anomalies' => [
        'controller' => 'AnomalyController',
        'action' => 'index',
        'title' => 'Cảnh báo bất thường',
    ],
    'reports' => [
        'controller' => 'ReportController',
        'action' => 'index',
        'title' => 'Báo cáo tiêu thụ',
    ],
    'theme' => [
        'controller' => 'ThemeController',
        'action' => 'index',
        'title' => 'Tùy chỉnh giao diện',
    ],
    'settings' => [
        'controller' => 'SettingsController',
        'action' => 'index',
        'title' => 'Cấu hình hệ thống',
        'roles' => ['admin'],
    ],
    'users' => [
        'controller' => 'UserController',
        'action' => 'index',
        'title' => 'Phân quyền & Tài khoản',
        'roles' => ['admin'],
    ],
];
