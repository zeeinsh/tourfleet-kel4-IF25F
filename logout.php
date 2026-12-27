<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Kosongkan seluruh data session
$_SESSION = [];

// Hapus cookie session dari browser jika aktif
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Hancurkan session di server
session_destroy();

// Arahkan kembali ke beranda dengan tanda notifikasi logout
header('Location: index.php?logout=1');
exit;