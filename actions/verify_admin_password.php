<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

$redirect_to_verification = function ($message) {
    $_SESSION['error'] = $message;
    header("Location: ../dashboard.php?verify_user_accounts=1");
    exit;
};

// Only Admin / Superadmin accounts may verify for user management
$raw_role = $_SESSION['user_type'] ?? ($_SESSION['user']['user_type'] ?? '');
$role = str_replace([' ', '-'], '', strtolower(trim($raw_role)));
if (!in_array($role, ['admin', 'administrator', 'superadmin'], true)) {
    $redirect_to_verification('Access denied. Only administrators can verify this password.');
}

// No password submitted - redirect back
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['admin_password'])) {
    $redirect_to_verification('Please enter your administrator password to continue.');
}

// CSRF check (token is rendered inside the dashboard password prompt)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
// CSRF check (token is rendered inside the dashboard password prompt; AJAX
// callers may send it via the X-CSRF-Token header instead).
$sent_token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sent_token) || $sent_token === '' ||
    !hash_equals($_SESSION['csrf_token'], $sent_token)) {
    $redirect_to_verification('Security validation failed. Please try again.');
}

// Verify the submitted password against the LOGGED-IN ADMIN'S real password
// hash in the `user` table. (This previously compared against a hardcoded
// string, which anyone with code access could read from version control.)
$user_id = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$entered_password = (string)($_POST['admin_password'] ?? '');

$ok = false;
if ($user_id > 0 && $entered_password !== '') {
    $stmt = $conn->prepare("SELECT password FROM `user` WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $user_id);
        if ($stmt->execute()) {
            $row = $stmt->get_result()->fetch_assoc();
            if ($row && !empty($row['password'])) {
                $ok = password_verify($entered_password, $row['password']);
            }
        } else {
            error_log('Admin password verification query failed: ' . $stmt->error);
        }
        $stmt->close();
    } else {
        error_log('Could not prepare admin password verification query: ' . $conn->error);
    }
}

// Small random delay on failure to slow brute-force attempts
if (!$ok) {
    usleep(random_int(200000, 500000));
    $redirect_to_verification('Password verification failed. Use the password for the administrator account you are signed in with.');
}

// Set admin session flag and continue to the settings page
$_SESSION['admin_verified'] = true;
$_SESSION['admin_verified_time'] = time();
session_write_close();
header("Location: ../pages/users.php");
exit;
