<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

function property_pass_action_redirect($message, $is_error = false, $form = null)
{
    $_SESSION[$is_error ? 'property_pass_error' : 'property_pass_success'] = $message;
    if (is_array($form)) {
        $_SESSION['property_pass_form'] = $form;
    }
    header('Location: ../pages/property_pass.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: ../pages/property_pass.php');
    exit;
}

$operation = isset($_POST['operation']) && is_string($_POST['operation']) ? $_POST['operation'] : '';
$pass_id = filter_var($_POST['pass_id'] ?? null, FILTER_VALIDATE_INT);
$pass_id = $pass_id && $pass_id > 0 ? $pass_id : 0;

if ($operation === 'delete') {
    if ($pass_id < 1) {
        property_pass_action_redirect('Select a valid property pass to delete.', true);
    }
    $stmt = $conn->prepare('DELETE FROM property_passes WHERE pass_id = ?');
    if (!$stmt) {
        error_log('Unable to prepare property pass deletion: ' . $conn->error);
        property_pass_action_redirect('The property pass could not be deleted. Please try again.', true);
    }
    $stmt->bind_param('i', $pass_id);
    if (!$stmt->execute()) {
        error_log('Unable to delete property pass: ' . $stmt->error);
        $stmt->close();
        property_pass_action_redirect('The property pass could not be deleted. Please try again.', true);
    }
    $deleted = $stmt->affected_rows;
    $stmt->close();
    property_pass_action_redirect(
        $deleted > 0 ? 'Property pass deleted.' : 'That property pass no longer exists.',
        $deleted < 1
    );
}

if (!in_array($operation, ['create', 'update'], true) || ($operation === 'update' && $pass_id < 1)) {
    property_pass_action_redirect('Choose a valid property pass operation.', true);
}

$record = [];
foreach (['borrower_name', 'department_unit'] as $field) {
    $value = $_POST[$field] ?? '';
    $record[$field] = is_string($value) ? trim($value) : '';
}
$posted_items = $_POST['items'] ?? [];
$items = [];
$error = '';
$length = static function ($value) {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
};
$valid_date = static function ($value) {
    if ($value === '') return true;
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};

if (!is_array($posted_items) || count($posted_items) > 100) {
    $error = 'Add no more than 100 item rows.';
} else {
    foreach ($posted_items as $posted_item) {
        if (!is_array($posted_item)) continue;
        $item = [];
        foreach (['item_name', 'specific_description', 'reason_for_release', 'return_date', 'remarks'] as $field) {
            $value = $posted_item[$field] ?? '';
            $item[$field] = is_string($value) ? trim($value) : '';
        }
        $quantity_value = $posted_item['quantity'] ?? '';
        $quantity_value = is_string($quantity_value) || is_int($quantity_value) ? trim((string)$quantity_value) : '';
        if ($quantity_value !== '' && filter_var($quantity_value, FILTER_VALIDATE_INT) === false) {
            $error = 'Enter a whole number for each item quantity.';
            break;
        }
        $quantity = $quantity_value === '' ? 0 : (int)$quantity_value;
        if (
            $item['item_name'] === '' && $quantity === 0 && $item['specific_description'] === ''
            && $item['reason_for_release'] === '' && $item['return_date'] === '' && $item['remarks'] === ''
        ) continue;
        if ($item['item_name'] === '' || $quantity < 1 || $quantity > 4294967295) {
            $error = 'Each item row needs an item name and a valid quantity greater than zero.';
            break;
        }
        if (!$valid_date($item['return_date'])) {
            $error = 'Enter a valid date of return.';
            break;
        }
        if (
            $length($item['item_name']) > 255 || $length($item['specific_description']) > 500
            || $length($item['reason_for_release']) > 255 || $length($item['remarks']) > 255
        ) {
            $error = 'Item details exceed the allowed length.';
            break;
        }
        $items[] = $item + ['quantity' => $quantity];
    }
}

if ($error === '' && $record['borrower_name'] === '') $error = 'Enter the borrower name.';
if ($error === '' && $record['department_unit'] === '') $error = 'Enter the department or unit.';
if ($error === '' && ($length($record['borrower_name']) > 255 || $length($record['department_unit']) > 255)) {
    $error = 'Borrower and department names must not exceed 255 characters.';
}
if ($error === '' && !$items) $error = 'Add at least one complete item row.';
if ($error !== '') {
    property_pass_action_redirect($error, true, [
        'record' => $record,
        'items' => is_array($posted_items) ? $posted_items : [],
        'pass_id' => $operation === 'update' ? $pass_id : 0,
    ]);
}

if (!$conn->begin_transaction()) {
    error_log('Unable to start property pass transaction: ' . $conn->error);
    property_pass_action_redirect('Property pass details could not be saved. Please try again.', true, [
        'record' => $record, 'items' => $posted_items, 'pass_id' => $operation === 'update' ? $pass_id : 0,
    ]);
}

$save_error = '';
if ($operation === 'create') {
    $stmt = $conn->prepare('INSERT INTO property_passes (borrower_name, department_unit) VALUES (?, ?)');
    if (!$stmt) {
        error_log('Unable to prepare property pass insert: ' . $conn->error);
        $save_error = 'Property pass details could not be saved. Please try again.';
    } else {
        $stmt->bind_param('ss', $record['borrower_name'], $record['department_unit']);
        if (!$stmt->execute()) {
            error_log('Unable to create property pass: ' . $stmt->error);
            $save_error = 'Property pass details could not be saved. Please try again.';
        } else {
            $pass_id = (int)$conn->insert_id;
        }
        $stmt->close();
    }
} else {
    $stmt = $conn->prepare('UPDATE property_passes SET borrower_name = ?, department_unit = ? WHERE pass_id = ?');
    if (!$stmt) {
        error_log('Unable to prepare property pass update: ' . $conn->error);
        $save_error = 'Property pass details could not be saved. Please try again.';
    } else {
        $stmt->bind_param('ssi', $record['borrower_name'], $record['department_unit'], $pass_id);
        if (!$stmt->execute()) {
            error_log('Unable to update property pass: ' . $stmt->error);
            $save_error = 'Property pass details could not be saved. Please try again.';
        } elseif ($stmt->affected_rows === 0) {
            $exists = $conn->prepare('SELECT pass_id FROM property_passes WHERE pass_id = ?');
            if (!$exists) {
                $save_error = 'Property pass details could not be saved. Please try again.';
                error_log('Unable to verify property pass update: ' . $conn->error);
            } else {
                $exists->bind_param('i', $pass_id);
                if (!$exists->execute() || !$exists->get_result()->fetch_assoc()) {
                    $save_error = 'That property pass no longer exists.';
                }
                $exists->close();
            }
        }
        $stmt->close();
    }
}

if ($save_error === '') {
    $stmt = $conn->prepare('DELETE FROM property_pass_items WHERE pass_id = ?');
    if (!$stmt) {
        error_log('Unable to prepare property pass item replacement: ' . $conn->error);
        $save_error = 'Property pass items could not be saved. Please try again.';
    } else {
        $stmt->bind_param('i', $pass_id);
        if (!$stmt->execute()) {
            error_log('Unable to replace property pass items: ' . $stmt->error);
            $save_error = 'Property pass items could not be saved. Please try again.';
        }
        $stmt->close();
    }
}
if ($save_error === '') {
    $stmt = $conn->prepare(
        'INSERT INTO property_pass_items
         (pass_id, item_name, quantity, specific_description, reason_for_release, return_date, remarks)
         VALUES (?, ?, ?, ?, ?, NULLIF(?, \'\'), ?)'
    );
    if (!$stmt) {
        error_log('Unable to prepare property pass item insert: ' . $conn->error);
        $save_error = 'Property pass items could not be saved. Please try again.';
    } else {
        foreach ($items as $item) {
            $stmt->bind_param(
                'isissss',
                $pass_id,
                $item['item_name'],
                $item['quantity'],
                $item['specific_description'],
                $item['reason_for_release'],
                $item['return_date'],
                $item['remarks']
            );
            if (!$stmt->execute()) {
                error_log('Unable to save property pass item: ' . $stmt->error);
                $save_error = 'Property pass items could not be saved. Please try again.';
                break;
            }
        }
        $stmt->close();
    }
}

if ($save_error !== '') {
    $conn->rollback();
    property_pass_action_redirect($save_error, true, [
        'record' => $record, 'items' => $posted_items, 'pass_id' => $operation === 'update' ? $pass_id : 0,
    ]);
}
if (!$conn->commit()) {
    error_log('Unable to commit property pass: ' . $conn->error);
    $conn->rollback();
    property_pass_action_redirect('Property pass details could not be saved. Please try again.', true, [
        'record' => $record, 'items' => $posted_items, 'pass_id' => $operation === 'update' ? $pass_id : 0,
    ]);
}

$_SESSION['property_pass_success'] = $operation === 'create'
    ? 'Property pass saved successfully.'
    : 'Property pass updated successfully.';
unset($_SESSION['property_pass_form']);
header('Location: ../pages/property_pass.php' . ($operation === 'update' ? '?edit=' . $pass_id : ''));
exit;
