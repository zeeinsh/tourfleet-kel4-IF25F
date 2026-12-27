<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

function requireLogin(string $redirectTo = 'login.php'): void
{
    if (!isLoggedIn()) {
        header("Location: {$redirectTo}");
        exit;
    }
}

function requireRole(string $requiredRole, string $redirectTo = 'index.php'): void
{
    requireLogin($redirectTo);

    $currentRole = $_SESSION['role'] ?? '';
    if ($currentRole !== $requiredRole) {
        header("Location: {$redirectTo}");
        exit;
    }
}