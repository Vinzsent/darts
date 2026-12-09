<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($_POST['save_borrower'])) {
    header('Location: ../pages/borrowers_forms.php');
    exit;
}

$form_values = [
    'borrower_name' => '',
    'date_borrowed' => '',
    'department_unit' => '',
    'expected_return' => '',
    'purpose' => '',
];
foreach ($form_values as $field => $default_value) {
    $posted_value = $_POST[$field] ?? '';
    $form_values[$field] = is_string($posted_value) ? trim($posted_value) : '';
}

$empty_item = [
    'material' => '',
    'quantity' => '',
    'description' => '',
    'remarks' => '',
];
$form_items = [];
$posted_items = $_POST['items'] ?? [];
if (is_array($posted_items)) {
    foreach ($posted_items as $posted_item) {
        if (!is_array($posted_item)) {
            continue;
        }

        $item = [];
        foreach ($empty_item as $field => $default_value) {
            $posted_value = $posted_item[$field] ?? '';
            $item[$field] = is_string($posted_value) ? trim($posted_value) : '';
        }
        $form_items[] = $item;
    }
}
if (count($form_items) < 10) {
    $form_items = array_pad($form_items, 10, $empty_item);
}

$save_error = '';
$is_valid_date = static function ($value) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }
    $parts = explode('-', $value);
    return checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0]);
};
$character_length = static function ($value) {
    $matches = [];
    $length = preg_match_all('/./us', $value, $matches);
    return $length === false ? PHP_INT_MAX : $length;
};

$items_to_save = [];
foreach ($form_items as $item) {
    if ($item['material'] === '' && $item['quantity'] === '' && $item['description'] === '' && $item['remarks'] === '') {
        continue;
    }
    if ($item['material'] === '' || filter_var($item['quantity'], FILTER_VALIDATE_INT) === false || (int)$item['quantity'] < 1) {
        $save_error = 'Each item needs a name and a quantity greater than zero.';
        break;
    }
    $items_to_save[] = $item;
}

if ($save_error === '' && $form_values['borrower_name'] === '') {
    $save_error = 'Enter the borrower’s name.';
} elseif ($save_error === '' && !$is_valid_date($form_values['date_borrowed'])) {
    $save_error = 'Enter a valid date borrowed.';
} elseif ($save_error === '' && $form_values['expected_return'] !== '' && !$is_valid_date($form_values['expected_return'])) {
    $save_error = 'Enter a valid expected return date.';
} elseif ($save_error === '' && $form_values['expected_return'] !== '' && $form_values['expected_return'] < $form_values['date_borrowed']) {
    $save_error = 'The expected return date cannot be earlier than the borrowed date.';
} elseif ($save_error === '' && empty($items_to_save)) {
    $save_error = 'Add at least one borrowed item before saving.';
}

if ($save_error === '') {
    $text_values = [
        $form_values['borrower_name'],
        $form_values['department_unit'],
        $form_values['purpose'],
    ];
    foreach ($items_to_save as $item) {
        $text_values[] = $item['material'];
        $text_values[] = $item['quantity'];
        $text_values[] = $item['description'];
        $text_values[] = $item['remarks'];
    }
    foreach ($text_values as $text_value) {
        if ($character_length($text_value) > 255) {
            $save_error = 'Text fields must not exceed 255 characters.';
            break;
        }
    }
}

$session_user = $_SESSION['user'] ?? [];
$raw_user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? (is_array($session_user) ? ($session_user['id'] ?? 0) : 0);
$user_id = filter_var($raw_user_id, FILTER_VALIDATE_INT);
if ($save_error === '' && (!$user_id || $user_id < 1)) {
    $save_error = 'Your account could not be identified. Please sign in again.';
}

if ($save_error === '') {
    $stmt = $conn->prepare("
        INSERT INTO borrowers_forms
            (user_id, deparment, purpose, date, date_returned, Item_name, quantity,
             specific_description, remarks, prepared_by, prepared_date, noted_date)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)
    ");

    if (!$stmt) {
        error_log('Unable to prepare borrower record insert: ' . $conn->error);
        $save_error = 'Borrower details could not be saved. Please try again.';
    } elseif (!$conn->begin_transaction()) {
        error_log('Unable to start borrower record transaction: ' . $conn->error);
        $stmt->close();
        $save_error = 'Borrower details could not be saved. Please try again.';
    } else {
        $expected_return = $form_values['expected_return'] !== '' ? $form_values['expected_return'] : null;
        foreach ($items_to_save as $item) {
            $quantity = (string)(int)$item['quantity'];
            $stmt->bind_param(
                'issssssssss',
                $user_id,
                $form_values['department_unit'],
                $form_values['purpose'],
                $form_values['date_borrowed'],
                $expected_return,
                $item['material'],
                $quantity,
                $item['description'],
                $item['remarks'],
                $form_values['borrower_name'],
                $form_values['date_borrowed']
            );

            if (!$stmt->execute()) {
                error_log('Unable to save borrower item: ' . $stmt->error);
                $save_error = 'Borrower details could not be saved. Please try again.';
                break;
            }
        }

        $stmt->close();
        if ($save_error !== '') {
            $conn->rollback();
        } elseif (!$conn->commit()) {
            error_log('Unable to commit borrower records: ' . $conn->error);
            $conn->rollback();
            $save_error = 'Borrower details could not be saved. Please try again.';
        } else {
            unset($_SESSION['borrower_form_error'], $_SESSION['borrower_form_values'], $_SESSION['borrower_form_items']);
            $_SESSION['success'] = 'Borrower details saved successfully.';
            header('Location: ../pages/borrowers.php');
            exit;
        }
    }
}

$_SESSION['borrower_form_error'] = $save_error;
$_SESSION['borrower_form_values'] = $form_values;
$_SESSION['borrower_form_items'] = $form_items;
header('Location: ../pages/borrowers_forms.php');
exit;
