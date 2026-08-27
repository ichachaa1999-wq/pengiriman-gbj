<?php
/**
 * Proses autentikasi (login).
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/index.php?page=login');
    exit;
}

if (!csrf_valid()) {
    flash_set('Permintaan tidak valid (CSRF).', 'danger');
    header('Location: ' . BASE_URL . '/index.php?page=login');
    exit;
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($username === '' || $password === '') {
    flash_set('Username dan password wajib diisi.', 'danger');
    header('Location: ' . BASE_URL . '/index.php?page=login');
    exit;
}

if (do_login($username, $password)) {
    header('Location: ' . BASE_URL . '/index.php?page=dashboard');
    exit;
}

flash_set('Username atau password salah.', 'danger');
header('Location: ' . BASE_URL . '/index.php?page=login');
exit;
