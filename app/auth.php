<?php
declare(strict_types=1);

function current_account(): ?array
{
    static $account = false;

    if ($account !== false) {
        return $account;
    }
    if (empty($_SESSION['account_id'])) {
        $account = null;
        return null;
    }

    $account = db_one('SELECT * FROM alumni_accounts WHERE id = ?', [(int) $_SESSION['account_id']]);
    if ($account === null) {
        unset($_SESSION['account_id'], $_SESSION['account_email']);
    }

    return $account;
}

function login_account(array $account): void
{
    session_regenerate_id(true);
    $_SESSION['account_id'] = (int) $account['id'];
    $_SESSION['account_email'] = $account['email'];
}

function logout_account(): void
{
    unset($_SESSION['account_id'], $_SESSION['account_email']);
    session_regenerate_id(true);
}

function require_alumni(): array
{
    $account = current_account();
    if ($account === null) {
        flash('error', 'Please log in to open your alumni account.');
        redirect('login.php');
    }
    return $account;
}

function current_admin(): ?array
{
    static $admin = false;

    if ($admin !== false) {
        return $admin;
    }
    if (empty($_SESSION['admin_id'])) {
        $admin = null;
        return null;
    }

    $admin = db_one(
        'SELECT * FROM admins WHERE id = ? AND is_active = 1',
        [(int) $_SESSION['admin_id']]
    );
    if ($admin === null) {
        unset($_SESSION['admin_id']);
    }

    return $admin;
}

function login_admin(array $admin): void
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
}

function logout_admin(): void
{
    unset($_SESSION['admin_id']);
    session_regenerate_id(true);
}

function require_admin(): array
{
    $admin = current_admin();
    if ($admin === null) {
        flash('error', 'Please log in as an administrator.');
        redirect('admin/login.php');
    }
    return $admin;
}

/**
 * Simple per-session throttle for login and verification forms.
 */
function too_many_attempts(string $key, int $max = 6, int $windowSeconds = 300): bool
{
    $now = time();
    $attempts = $_SESSION['attempts'][$key] ?? [];
    $attempts = array_values(array_filter(
        $attempts,
        static fn ($timestamp) => is_int($timestamp) && ($now - $timestamp) < $windowSeconds
    ));
    $_SESSION['attempts'][$key] = $attempts;

    return count($attempts) >= $max;
}

function record_attempt(string $key): void
{
    $_SESSION['attempts'][$key][] = time();
}

function clear_attempts(string $key): void
{
    unset($_SESSION['attempts'][$key]);
}
