<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

function inventory_delete_response($status, $success, $message)
{
    http_response_code($status);
    echo json_encode([
        'success' => $success,
        'message' => $message
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    inventory_delete_response(405, false, 'Invalid request method.');
}

$user_type = strtolower($_SESSION['user_type'] ?? '');
if (in_array($user_type, ['purchasing officer', 'purchasing staff', 'purchasingstaff'], true)) {
    inventory_delete_response(403, false, 'You do not have permission to delete inventory items.');
}

$data = json_decode(file_get_contents('php://input'), true);
$inventory_id = filter_var(
    is_array($data) ? ($data['inventory_id'] ?? null) : null,
    FILTER_VALIDATE_INT
);
if ($inventory_id === false || $inventory_id === null || $inventory_id < 1) {
    inventory_delete_response(400, false, 'A valid inventory ID is required.');
}

$select_stmt = $conn->prepare(
    "SELECT item_name
     FROM inventory
     WHERE inventory_id = ?
       AND (receiver = 'Supply In-charge' OR receiver LIKE '%Supply In-charge%')"
);
if (!$select_stmt) {
    error_log('Unable to prepare inventory delete lookup: ' . $conn->error);
    inventory_delete_response(500, false, 'Unable to delete the inventory item. Please try again.');
}

$select_stmt->bind_param('i', $inventory_id);
if (!$select_stmt->execute()) {
    error_log('Unable to look up inventory item for deletion: ' . $select_stmt->error);
    inventory_delete_response(500, false, 'Unable to delete the inventory item. Please try again.');
}

$item_result = $select_stmt->get_result();
$item = $item_result ? $item_result->fetch_assoc() : null;
$select_stmt->close();
if (!$item) {
    inventory_delete_response(404, false, 'Supply inventory item not found.');
}

$maintenance_stmt = $conn->prepare(
    'SELECT 1 FROM maintenance_parts WHERE part_id = ? LIMIT 1'
);
if (!$maintenance_stmt) {
    error_log('Unable to prepare maintenance reference check: ' . $conn->error);
    inventory_delete_response(500, false, 'Unable to delete the inventory item. Please try again.');
}

$maintenance_stmt->bind_param('i', $inventory_id);
if (!$maintenance_stmt->execute()) {
    error_log('Unable to check maintenance references: ' . $maintenance_stmt->error);
    $maintenance_stmt->close();
    inventory_delete_response(500, false, 'Unable to delete the inventory item. Please try again.');
}

$maintenance_result = $maintenance_stmt->get_result();
$has_maintenance_references = $maintenance_result && $maintenance_result->num_rows > 0;
$maintenance_stmt->close();
if ($has_maintenance_references) {
    inventory_delete_response(
        409,
        false,
        'This item is used by a maintenance work order and cannot be deleted.'
    );
}

$delete_stmt = $conn->prepare(
    "DELETE FROM inventory
     WHERE inventory_id = ?
       AND (receiver = 'Supply In-charge' OR receiver LIKE '%Supply In-charge%')"
);
if (!$delete_stmt) {
    error_log('Unable to prepare inventory delete: ' . $conn->error);
    inventory_delete_response(500, false, 'Unable to delete the inventory item. Please try again.');
}

$delete_stmt->bind_param('i', $inventory_id);
if (!$delete_stmt->execute()) {
    error_log('Unable to delete inventory item: ' . $delete_stmt->error);
    $delete_stmt->close();
    inventory_delete_response(500, false, 'Unable to delete the inventory item. Please try again.');
}

$deleted = $delete_stmt->affected_rows;
$delete_stmt->close();
if ($deleted < 1) {
    inventory_delete_response(404, false, 'Supply inventory item not found.');
}

$item_name = $item['item_name'] ?? 'Inventory item';
inventory_delete_response(
    200,
    true,
    '"' . $item_name . '" and its stock movement history were deleted.'
);
