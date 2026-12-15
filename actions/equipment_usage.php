<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

function equipment_usage_redirect_error($message, $form = null)
{
    $_SESSION['equipment_usage_error'] = $message;
    if (is_array($form)) {
        $_SESSION['equipment_usage_form'] = $form;
    }
    header('Location: ../pages/equipment_usage.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: ../pages/equipment_usage.php');
    exit;
}

$operation = isset($_POST['operation']) && is_string($_POST['operation']) ? $_POST['operation'] : '';
$usage_id = filter_var($_POST['usage_id'] ?? null, FILTER_VALIDATE_INT);
$usage_id = $usage_id && $usage_id > 0 ? $usage_id : 0;

if ($operation === 'return') {
    if ($usage_id < 1) {
        $_SESSION['equipment_usage_error'] = 'Select a valid report to mark as returned.';
    } else {
        $stmt = $conn->prepare(
            "UPDATE equipment_usage_reports
             SET status = 'Returned', returned_at = COALESCE(returned_at, NOW())
             WHERE usage_id = ? AND status = 'Borrowed'"
        );
        if (!$stmt) {
            error_log('Unable to prepare equipment usage return update: ' . $conn->error);
            $_SESSION['equipment_usage_error'] = 'The report could not be marked as returned. Please try again.';
        } else {
            $stmt->bind_param('i', $usage_id);
            if (!$stmt->execute()) {
                error_log('Unable to mark equipment usage report as returned: ' . $stmt->error);
                $_SESSION['equipment_usage_error'] = 'The report could not be marked as returned. Please try again.';
            } elseif ($stmt->affected_rows > 0) {
                $_SESSION['equipment_usage_success'] = 'Equipment usage report marked as returned.';
            } else {
                $status_stmt = $conn->prepare('SELECT status FROM equipment_usage_reports WHERE usage_id = ?');
                if (!$status_stmt) {
                    error_log('Unable to verify equipment usage return status: ' . $conn->error);
                    $_SESSION['equipment_usage_error'] = 'The report could not be marked as returned. Please try again.';
                } else {
                    $status_stmt->bind_param('i', $usage_id);
                    if (!$status_stmt->execute()) {
                        error_log('Unable to verify equipment usage return status: ' . $status_stmt->error);
                        $_SESSION['equipment_usage_error'] = 'The report could not be marked as returned. Please try again.';
                    } else {
                        $status_result = $status_stmt->get_result();
                        $existing_report = $status_result ? $status_result->fetch_assoc() : null;
                        if ($existing_report && $existing_report['status'] === 'Returned') {
                            $_SESSION['equipment_usage_success'] = 'This equipment usage report is already marked as returned.';
                        } else {
                            $_SESSION['equipment_usage_error'] = 'That equipment usage report no longer exists.';
                        }
                    }
                    $status_stmt->close();
                }
            }
            $stmt->close();
        }
    }
    header('Location: ../pages/equipment_usage.php');
    exit;
}

if ($operation === 'delete') {
    if ($usage_id < 1) {
        $_SESSION['equipment_usage_error'] = 'Select a valid report to delete.';
    } else {
        $stmt = $conn->prepare('DELETE FROM equipment_usage_reports WHERE usage_id = ?');
        if (!$stmt) {
            error_log('Unable to prepare equipment usage report deletion: ' . $conn->error);
            $_SESSION['equipment_usage_error'] = 'The report could not be deleted. Please try again.';
        } else {
            $stmt->bind_param('i', $usage_id);
            if (!$stmt->execute()) {
                error_log('Unable to delete equipment usage report: ' . $stmt->error);
                $_SESSION['equipment_usage_error'] = 'The report could not be deleted. Please try again.';
            } elseif ($stmt->affected_rows < 1) {
                $_SESSION['equipment_usage_error'] = 'That report no longer exists.';
            } else {
                $_SESSION['equipment_usage_success'] = 'Equipment usage report deleted.';
            }
            $stmt->close();
        }
    }
    header('Location: ../pages/equipment_usage.php');
    exit;
}

if (!in_array($operation, ['create', 'update'], true) || ($operation === 'update' && $usage_id < 1)) {
    $_SESSION['equipment_usage_error'] = 'Choose a valid equipment usage operation.';
    header('Location: ../pages/equipment_usage.php');
    exit;
}

$fields = ['borrower_name', 'department', 'purpose', 'date_filed', 'borrowed_at', 'returned_at', 'remarks'];
$record = [];
foreach ($fields as $field) {
    $value = $_POST[$field] ?? '';
    $record[$field] = is_string($value) ? trim($value) : '';
}

$posted_items = $_POST['items'] ?? [];
$items = [];
$validation_error = '';
$character_length = static function ($value) {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
};
$is_valid_date = static function ($value) {
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};
$parse_datetime = static function ($value) {
    if ($value === '') {
        return null;
    }
    $date = DateTime::createFromFormat('!Y-m-d\TH:i', $value);
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
        return false;
    }
    return $date->format('Y-m-d H:i:s');
};

if (!is_array($posted_items) || count($posted_items) > 100) {
    $validation_error = 'Add no more than 100 equipment rows.';
} else {
    foreach ($posted_items as $posted_item) {
        if (!is_array($posted_item)) {
            continue;
        }
        $item = [];
        foreach (['equipment_unit', 'remarks'] as $field) {
            $value = $posted_item[$field] ?? '';
            $item[$field] = is_string($value) ? trim($value) : '';
        }
        $number_fields = ['quantity', 'good_condition', 'damaged', 'missing'];
        $numbers = [];
        foreach ($number_fields as $field) {
            $value = $posted_item[$field] ?? '';
            $value = is_string($value) || is_int($value) ? trim((string)$value) : '';
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_INT) === false) {
                $validation_error = 'Enter a whole number for the equipment quantity.';
                break 2;
            }
            $numbers[$field] = $value === '' ? 0 : (int)$value;
            if ($numbers[$field] < 0) {
                $validation_error = 'Equipment quantity and condition values cannot be negative.';
                break 2;
            }
        }
        if (
            $item['equipment_unit'] === ''
            && $numbers['quantity'] === 0
            && $numbers['good_condition'] === 0
            && $numbers['damaged'] === 0
            && $numbers['missing'] === 0
            && $item['remarks'] === ''
        ) {
            continue;
        }
        if ($item['equipment_unit'] === '' || $numbers['quantity'] < 1) {
            $validation_error = 'Each equipment row needs a name and a quantity greater than zero.';
            break;
        }
        if (
            $numbers['good_condition'] > 1
            || $numbers['damaged'] > 1
            || $numbers['missing'] > 1
        ) {
            $validation_error = 'Select equipment conditions using the checkboxes.';
            break;
        }
        if ($numbers['quantity'] > 4294967295) {
            $validation_error = 'Equipment quantity cannot exceed the supported maximum.';
            break;
        }
        if ($character_length($item['equipment_unit']) > 255 || $character_length($item['remarks']) > 255) {
            $validation_error = 'Equipment names and item remarks must not exceed 255 characters.';
            break;
        }
        $items[] = [
            'quantity' => $numbers['quantity'],
            'equipment_unit' => $item['equipment_unit'],
            'good_condition' => $numbers['good_condition'],
            'damaged' => $numbers['damaged'],
            'missing' => $numbers['missing'],
            'remarks' => $item['remarks'],
        ];
    }
}

if ($validation_error === '' && $record['borrower_name'] === '') {
    $validation_error = 'Enter the user’s name.';
} elseif ($validation_error === '' && $record['department'] === '') {
    $validation_error = 'Enter the department.';
} elseif ($validation_error === '' && !$is_valid_date($record['date_filed'])) {
    $validation_error = 'Enter a valid date filed.';
} elseif ($validation_error === '' && empty($items)) {
    $validation_error = 'Add at least one equipment item.';
}

$borrowed_at = $parse_datetime($record['borrowed_at']);
$returned_at = $parse_datetime($record['returned_at']);
if ($validation_error === '' && $borrowed_at === false) {
    $validation_error = 'Enter a valid date and time borrowed.';
} elseif ($validation_error === '' && $returned_at === false) {
    $validation_error = 'Enter a valid date and time of return.';
} elseif ($validation_error === '' && $borrowed_at !== null && $returned_at !== null && $returned_at < $borrowed_at) {
    $validation_error = 'The return time cannot be earlier than the borrowed time.';
}

foreach (['borrower_name', 'department', 'purpose'] as $field) {
    if ($validation_error === '' && $character_length($record[$field]) > 255) {
        $validation_error = 'Names, department, and purpose must not exceed 255 characters.';
    }
}
if ($validation_error === '' && $character_length($record['remarks']) > 2000) {
    $validation_error = 'Overall remarks must not exceed 2000 characters.';
}
if ($validation_error !== '') {
    equipment_usage_redirect_error($validation_error, [
        'record' => $record,
        'items' => is_array($posted_items) ? $posted_items : [],
        'edit_id' => $operation === 'update' ? $usage_id : 0,
    ]);
}

if (!$conn->begin_transaction()) {
    error_log('Unable to start equipment usage transaction: ' . $conn->error);
    equipment_usage_redirect_error('Equipment usage details could not be saved. Please try again.', [
        'record' => $record,
        'items' => $posted_items,
        'edit_id' => $operation === 'update' ? $usage_id : 0,
    ]);
}

$save_error = '';
if ($operation === 'create') {
    $stmt = $conn->prepare(
        'INSERT INTO equipment_usage_reports
            (borrower_name, department, purpose, date_filed, borrowed_at, returned_at, remarks, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        error_log('Unable to prepare equipment usage report insert: ' . $conn->error);
        $save_error = 'Equipment usage details could not be saved. Please try again.';
    } else {
        $status = $returned_at !== null ? 'Returned' : 'Borrowed';
        $stmt->bind_param(
            'ssssssss',
            $record['borrower_name'],
            $record['department'],
            $record['purpose'],
            $record['date_filed'],
            $borrowed_at,
            $returned_at,
            $record['remarks'],
            $status
        );
        if (!$stmt->execute()) {
            error_log('Unable to create equipment usage report: ' . $stmt->error);
            $save_error = 'Equipment usage details could not be saved. Please try again.';
        } else {
            $usage_id = (int)$conn->insert_id;
        }
        $stmt->close();
    }
} else {
    $stmt = $conn->prepare(
        'UPDATE equipment_usage_reports
         SET borrower_name = ?, department = ?, purpose = ?, date_filed = ?, borrowed_at = ?, returned_at = ?, remarks = ?, status = ?
         WHERE usage_id = ?'
    );
    if (!$stmt) {
        error_log('Unable to prepare equipment usage report update: ' . $conn->error);
        $save_error = 'Equipment usage details could not be saved. Please try again.';
    } else {
        $status = $returned_at !== null ? 'Returned' : 'Borrowed';
        $stmt->bind_param(
            'ssssssssi',
            $record['borrower_name'],
            $record['department'],
            $record['purpose'],
            $record['date_filed'],
            $borrowed_at,
            $returned_at,
            $record['remarks'],
            $status,
            $usage_id
        );
        if (!$stmt->execute()) {
            error_log('Unable to update equipment usage report: ' . $stmt->error);
            $save_error = 'Equipment usage details could not be saved. Please try again.';
        } else {
            $exists_stmt = $conn->prepare('SELECT usage_id FROM equipment_usage_reports WHERE usage_id = ?');
            if (!$exists_stmt) {
                error_log('Unable to verify equipment usage report: ' . $conn->error);
                $save_error = 'Equipment usage details could not be saved. Please try again.';
            } else {
                $exists_stmt->bind_param('i', $usage_id);
                if (!$exists_stmt->execute()) {
                    error_log('Unable to verify equipment usage report: ' . $exists_stmt->error);
                    $save_error = 'Equipment usage details could not be saved. Please try again.';
                } else {
                    $exists_result = $exists_stmt->get_result();
                    if (!$exists_result || !$exists_result->fetch_assoc()) {
                        $save_error = 'That equipment usage report no longer exists.';
                    }
                }
                $exists_stmt->close();
            }
        }
        $stmt->close();
    }
}

if ($save_error === '') {
    $delete_items_stmt = $conn->prepare('DELETE FROM equipment_usage_items WHERE usage_id = ?');
    if (!$delete_items_stmt) {
        error_log('Unable to prepare equipment usage item replacement: ' . $conn->error);
        $save_error = 'Equipment items could not be saved. Please try again.';
    } else {
        $delete_items_stmt->bind_param('i', $usage_id);
        if (!$delete_items_stmt->execute()) {
            error_log('Unable to replace equipment usage items: ' . $delete_items_stmt->error);
            $save_error = 'Equipment items could not be saved. Please try again.';
        }
        $delete_items_stmt->close();
    }
}

if ($save_error === '') {
    $item_stmt = $conn->prepare(
        'INSERT INTO equipment_usage_items
            (usage_id, quantity, equipment_unit, good_condition, damaged, missing, remarks)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$item_stmt) {
        error_log('Unable to prepare equipment usage item insert: ' . $conn->error);
        $save_error = 'Equipment items could not be saved. Please try again.';
    } else {
        foreach ($items as $item) {
            $item_stmt->bind_param(
                'iisiiis',
                $usage_id,
                $item['quantity'],
                $item['equipment_unit'],
                $item['good_condition'],
                $item['damaged'],
                $item['missing'],
                $item['remarks']
            );
            if (!$item_stmt->execute()) {
                error_log('Unable to save equipment usage item: ' . $item_stmt->error);
                $save_error = 'Equipment items could not be saved. Please try again.';
                break;
            }
        }
        $item_stmt->close();
    }
}

if ($save_error !== '') {
    $conn->rollback();
    equipment_usage_redirect_error($save_error, [
        'record' => $record,
        'items' => $posted_items,
        'edit_id' => $operation === 'update' ? $usage_id : 0,
    ]);
}

if (!$conn->commit()) {
    error_log('Unable to commit equipment usage report: ' . $conn->error);
    $conn->rollback();
    equipment_usage_redirect_error('Equipment usage details could not be saved. Please try again.', [
        'record' => $record,
        'items' => $posted_items,
        'edit_id' => $operation === 'update' ? $usage_id : 0,
    ]);
}

$_SESSION['equipment_usage_success'] = $operation === 'create'
    ? 'Equipment usage report saved successfully.'
    : 'Equipment usage report updated successfully.';
unset($_SESSION['equipment_usage_form']);
if ($operation === 'create') {
    header('Location: ../pages/equipment_usage.php');
} else {
    header('Location: ../pages/equipment_usage.php?edit=' . $usage_id);
}
exit;
