<?php

declare(strict_types=1);

class AccountController extends BaseController
{
    public function index(array $context): void
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT username, role, created_at, last_login_at
             FROM users
             WHERE id = ? AND is_active = 1
             LIMIT 1'
        );
        $statement->execute([$context['currentUser']['id']]);
        $account = $statement->fetch();

        if (!$account) {
            throw new RuntimeException('Không tìm thấy tài khoản đang đăng nhập.');
        }

        $this->render('auth/account', [
            'activePage' => 'account',
            'pageTitle' => $context['pageTitle'],
            'currentUser' => $context['currentUser'],
            'csrfToken' => $context['csrfToken'],
            'account' => $account,
        ]);
    }
}
