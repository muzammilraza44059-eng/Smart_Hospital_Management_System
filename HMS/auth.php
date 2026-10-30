<?php

function requireLogin(string $loginPath = 'login.php'): void
{
    if (!isset($_SESSION['user_id'], $_SESSION['user_role'])) {
        header('Location: ' . $loginPath);
        exit;
    }
}

function requireRole(array $allowedRoles, string $loginPath = '../login.php'): string
{
    requireLogin($loginPath);

    $role = strtolower((string)($_SESSION['user_role'] ?? ''));
    if (!in_array($role, $allowedRoles, true)) {
        header('Location: portal.php?error=unauthorized');
        exit;
    }

    return $role;
}

function currentUserId(): int
{
    return (int)($_SESSION['user_id'] ?? 0);
}

function currentRole(): string
{
    return strtolower((string)($_SESSION['user_role'] ?? ''));
}
