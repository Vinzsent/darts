<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: ../pages/equipment_transfer_request.php');
    exit;
}

$post_string = static function ($key) {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};

$posted_types = $_POST['transfer_type'] ?? [];
$form_values = [
    'description' => $post_string('description'),
    'serial_model' => $post_string('serial_model'),
    'reason_transfer' => $post_string('reason_transfer'),
    'transfer_date' => $post_string('transfer_date'),
    'return_date' => $post_string('return_date'),
    'from_department' => $post_string('from_department'),
    'from_property_code' => $post_string('from_property_code'),
    'from_building_room' => $post_string('from_building_room'),
    'to_department' => $post_string('to_department'),
    'to_property_code' => $post_string('to_property_code'),
    'to_building_room' => $post_string('to_building_room'),
    'transfer_type' => is_array($posted_types)
        ? array_values(array_intersect(['permanent', 'temporary'], array_filter($posted_types, 'is_string')))
        : [],
];

$session_user = is_array($_SESSION['user'] ?? null) ? $_SESSION['user'] : [];
$raw_user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? $session_user['id'] ?? $session_user['user_id'] ?? 0;
$user_id = filter_var($raw_user_id, FILTER_VALIDATE_INT);
if (!$user_id || $user_id < 1) {
    $_SESSION['error'] = 'Your account could not be identified. Please sign in again.';
    $_SESSION['transfer_form_values'] = $form_values;
    header('Location: ../pages/equipment_transfer_request.php');
    exit;
}

try {
    if (!is_array($posted_types)) {
        throw new RuntimeException('Select one transfer type.');
    }
    $transfer_types = $form_values['transfer_type'];
    if (count($transfer_types) !== 1) {
        throw new RuntimeException('Select exactly one transfer type.');
    }
    $transfer_type = ucfirst($transfer_types[0]);
    $description = $form_values['description'];
    $serial_model = $form_values['serial_model'];
    $reason_transfer = $form_values['reason_transfer'];
    $transfer_date = $form_values['transfer_date'];
    $return_date = $form_values['return_date'];
    $from_department = $form_values['from_department'];
    $from_property_code = $form_values['from_property_code'];
    $from_building_room = $form_values['from_building_room'];
    $to_department = $form_values['to_department'];
    $to_property_code = $form_values['to_property_code'];
    $to_building_room = $form_values['to_building_room'];

    $user_name = trim(($session_user['first_name'] ?? '') . ' ' . ($session_user['last_name'] ?? ''));
    $created_by = $user_name !== ''
        ? $user_name
        : trim((string)($_SESSION['name'] ?? $session_user['username'] ?? ''));
    if ($created_by === '') {
        $created_by = 'User ' . $user_id;
    }

    if (
        $description === '' ||
        $reason_transfer === '' ||
        $transfer_date === '' ||
        $from_department === '' ||
        $to_department === ''
    ) {
        throw new RuntimeException('Please fill in all required fields.');
    }
    if ($from_department === $to_department) {
        throw new RuntimeException('Source and destination departments must be different.');
    }
    if (!DateTime::createFromFormat('!Y-m-d', $transfer_date)) {
        throw new RuntimeException('Enter a valid transfer date.');
    }
    if ($transfer_type === 'Temporary' && $return_date === '') {
        throw new RuntimeException('Please specify the date of return for a temporary transfer.');
    }
    if ($return_date !== '' && !DateTime::createFromFormat('!Y-m-d', $return_date)) {
        throw new RuntimeException('Enter a valid return date.');
    }

    $check_stmt = $conn->prepare('SELECT transfer_id FROM transfer_requests WHERE transfer_number = ?');
    if (!$check_stmt) {
        error_log('Unable to prepare transfer request number check: ' . $conn->error);
        throw new RuntimeException('Transfer request could not be saved. Please try again.');
    }

    do {
        $transfer_number = 'TR-' . date('Y') . '-' . str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $check_stmt->bind_param('s', $transfer_number);
        if (!$check_stmt->execute()) {
            error_log('Unable to check transfer request number: ' . $check_stmt->error);
            $check_stmt->close();
            throw new RuntimeException('Transfer request could not be saved. Please try again.');
        }
        $check_result = $check_stmt->get_result();
        if (!$check_result) {
            error_log('Unable to read transfer request number check result: ' . $check_stmt->error);
            $check_stmt->close();
            throw new RuntimeException('Transfer request could not be saved. Please try again.');
        }
        $number_exists = $check_result->num_rows > 0;
        $check_result->free();
    } while ($number_exists);
    $check_stmt->close();

    $sql = "INSERT INTO transfer_requests (
                transfer_number, description, serial_model, transfer_type,
                reason_transfer, transfer_date, from_department, from_property_code,
                from_building_room, to_department, to_property_code, to_building_room,
                return_date, status, created_by, user_id, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, ''), 'Pending', ?, ?, NOW())";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log('Unable to prepare transfer request insert: ' . $conn->error);
        throw new RuntimeException('Transfer request could not be saved. Please try again.');
    }

    $stmt->bind_param(
        'ssssssssssssssi',
        $transfer_number,
        $description,
        $serial_model,
        $transfer_type,
        $reason_transfer,
        $transfer_date,
        $from_department,
        $from_property_code,
        $from_building_room,
        $to_department,
        $to_property_code,
        $to_building_room,
        $return_date,
        $created_by,
        $user_id
    );

    if (!$stmt->execute()) {
        error_log('Unable to save transfer request: ' . $stmt->error);
        $stmt->close();
        throw new RuntimeException('Transfer request could not be saved. Please try again.');
    }
    $stmt->close();

    unset($_SESSION['transfer_form_values']);
    $_SESSION['message'] = 'Your transfer was successfully submitted.   Request Number: ' . $transfer_number;
} catch (RuntimeException $e) {
    $_SESSION['error'] = $e->getMessage();
    $_SESSION['transfer_form_values'] = $form_values;
} catch (mysqli_sql_exception $e) {
    error_log('Database error saving transfer request: ' . $e->getMessage());
    $_SESSION['error'] = 'Transfer request could not be saved. Please try again.';
    $_SESSION['transfer_form_values'] = $form_values;
}

header('Location: ../pages/equipment_transfer_request.php');
exit;
