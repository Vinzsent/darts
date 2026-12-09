<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($_POST['update_borrower_status'])) {
    header('Location: ../pages/borrowers.php');
    exit;
}

$user_type = $_SESSION['user_type'] ?? $_SESSION['user']['user_type'] ?? '';
$can_update_status = is_string($user_type)
    && in_array(strtolower(trim($user_type)), ['admin', 'property custodian'], true);
$record_id = filter_var($_POST['borrowers_form_id'] ?? null, FILTER_VALIDATE_INT);
$new_status = $_POST['borrower_status'] ?? '';
$return_search = isset($_POST['return_search']) && is_string($_POST['return_search'])
    ? trim($_POST['return_search'])
    : '';
$return_borrower_key = isset($_POST['return_borrower_key']) && is_string($_POST['return_borrower_key'])
    ? trim($_POST['return_borrower_key'])
    : '';
$update_error = '';

if (!$can_update_status) {
    $update_error = 'You do not have permission to change borrower status.';
} elseif (!$record_id || $record_id < 1 || !in_array($new_status, ['Borrowed', 'Returned'], true)) {
    $update_error = 'Select a valid borrower status.';
} else {
    $check_stmt = $conn->prepare('SELECT borrowers_form_id FROM borrowers_forms WHERE borrowers_form_id = ?');
    if (!$check_stmt) {
        error_log('Unable to prepare borrower status check: ' . $conn->error);
        $update_error = 'Borrower status could not be updated. Please try again.';
    } else {
        $check_stmt->bind_param('i', $record_id);
        if (!$check_stmt->execute()) {
            error_log('Unable to check borrower record before status update: ' . $check_stmt->error);
            $update_error = 'Borrower status could not be updated. Please try again.';
        } else {
            $check_stmt->store_result();
            if ($check_stmt->num_rows === 0) {
                $update_error = 'That borrower record no longer exists.';
            }
        }
        $check_stmt->close();
    }

    if ($update_error === '') {
        $update_stmt = $conn->prepare('UPDATE borrowers_forms SET status = ? WHERE borrowers_form_id = ?');
        if (!$update_stmt) {
            error_log('Unable to prepare borrower status update: ' . $conn->error);
            $update_error = 'Borrower status could not be updated. Please try again.';
        } else {
            $update_stmt->bind_param('si', $new_status, $record_id);
            if (!$update_stmt->execute()) {
                error_log('Unable to update borrower status: ' . $update_stmt->error);
                $update_error = 'Borrower status could not be updated. Please try again.';
            }
            $update_stmt->close();
        }
    }
}

if ($update_error !== '') {
    $_SESSION['error'] = $update_error;
} else {
    $_SESSION['success'] = 'Borrower status updated successfully.';
}

$redirect_params = [];
if ($return_search !== '') {
    $redirect_params['search'] = $return_search;
}
if ($return_borrower_key !== '') {
    $redirect_params['open_borrower'] = $return_borrower_key;
}
$redirect_query = $redirect_params ? '?' . http_build_query($redirect_params) : '';
header('Location: ../pages/borrowers.php' . $redirect_query);
exit;
