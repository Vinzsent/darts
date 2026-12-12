<?php
require_once __DIR__ . '/../includes/auth.php';
session_start();
require_once __DIR__ . '/../includes/db.php';

// ── Role gate: Property Custodian / Supply In-charge / Admin issue slips ──
$raw_role = $_SESSION['user_type'] ?? ($_SESSION['user']['user_type'] ?? '');
$role = str_replace([' ', '-'], '', strtolower($raw_role));
$allowed_roles = ['propertycustodian', 'supplyincharge', 'admin', 'superadmin'];
if (!in_array($role, $allowed_roles, true)) {
    $_SESSION['error'] = 'Access denied. You do not have permission to create issuance slips.';
    header('Location: ../pages/property_issuance.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../pages/property_issuance.php');
    exit;
}

// ── Gather + validate the slip header ──────────────────────────────────────
$transferring_dept = trim($_POST['transferring_dept'] ?? '');
$receiving_dept    = trim($_POST['receiving_dept'] ?? '');
$reason_transfer   = trim($_POST['reason_transfer'] ?? '');
$transfer_date     = trim($_POST['transfer_date'] ?? '');
$transfer_time     = trim($_POST['transfer_time'] ?? '');
$items             = $_POST['items'] ?? [];

$errors = [];
if ($transferring_dept === '') $errors[] = 'Transferring Department/Unit/Office is required.';
if ($receiving_dept === '')    $errors[] = 'Receiving Department/Unit/Office is required.';
if ($reason_transfer === '')   $errors[] = 'Reason of Transfer is required.';

$dt = DateTime::createFromFormat('Y-m-d', $transfer_date);
if (!$dt || $dt->format('Y-m-d') !== $transfer_date) $errors[] = 'Date of Transfer is invalid.';
$tt = DateTime::createFromFormat('H:i', $transfer_time);
if (!$tt || $tt->format('H:i') !== $transfer_time) $errors[] = 'Time is invalid.';

if (!is_array($items) || count($items) === 0) $errors[] = 'At least one item is required.';
if (is_array($items) && count($items) > 100)  $errors[] = 'Too many item rows (max 100).';

// ── Parse + validate the manually entered item rows ─────────────────────────
$parsed = [];
if (is_array($items)) {
    foreach ($items as $row) {
        $qty = (int)($row['quantity'] ?? 0);
        $item_name = trim((string)($row['item_name'] ?? ''));
        if ($item_name === '' && $qty <= 0) continue;
        if ($item_name === '') {
            $errors[] = 'An item name is required.';
            break;
        }
        if ($qty < 1) {
            $errors[] = 'Item quantities must be at least 1.';
            break;
        }

        $parsed[] = [
            'item_name'         => $item_name,
            'qty'               => $qty,
            'description'       => trim((string)($row['description'] ?? '')),
            'serial_number'     => trim((string)($row['serial_number'] ?? '')),
            'transferring_code' => trim((string)($row['transferring_code'] ?? '')),
            'receiving_code'    => trim((string)($row['receiving_code'] ?? '')),
        ];
    }
}
if (count($parsed) === 0 && count($errors) === 0) $errors[] = 'At least one item is required.';

if (!empty($errors)) {
    $_SESSION['error'] = implode(' ', $errors);
    header('Location: ../pages/property_issuance.php');
    exit;
}

$created_by = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));

// ── Save the slip header and manual line items atomically ───────────────────
$conn->begin_transaction();
try {
    // 1) Slip header
    $stmt = $conn->prepare("INSERT INTO property_issuance
        (transferring_dept, receiving_dept, reason_transfer, transfer_date, transfer_time, created_by)
        VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('sssssi', $transferring_dept, $receiving_dept, $reason_transfer, $transfer_date, $transfer_time, $created_by);
    $stmt->execute();
    $stmt->close();
    $issuance_id = $conn->insert_id;

    // 2) Save unlinked manual items; this form does not change inventory stock.
    $insItem = $conn->prepare("INSERT INTO property_issuance_items
        (issuance_id, source, inventory_id, item_name, quantity, description, serial_number, transferring_code, receiving_code)
        VALUES (?, 'manual', NULL, ?, ?, ?, ?, ?, ?)");

    foreach ($parsed as $it) {
        $item_name = $it['item_name'];
        $qty = $it['qty'];
        $desc = $it['description'];
        $ser = $it['serial_number'];
        $tcode = $it['transferring_code'];
        $rcode = $it['receiving_code'];
        $insItem->bind_param('isissss', $issuance_id, $item_name, $qty, $desc, $ser, $tcode, $rcode);
        $insItem->execute();
    }

    $insItem->close();

    $conn->commit();

    $_SESSION['message'] = "Property Issuance/Transfer Slip #{$issuance_id} saved successfully.";
    header('Location: ../pages/property_issuance.php');
    exit;

} catch (Throwable $e) {
    // Discard the slip header and all line items.
    $conn->rollback();
    $_SESSION['error'] = 'Failed to save the issuance slip: ' . $e->getMessage();
    header('Location: ../pages/property_issuance.php');
    exit;
}
