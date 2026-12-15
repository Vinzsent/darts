<?php
$pageTitle = 'Equipment Usage';
include '../includes/auth.php';
include '../includes/db.php';

function equipment_usage_h($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function equipment_usage_page_url($page, $search)
{
    $params = ['page' => (int)$page];
    if ($search !== '') {
        $params['search'] = $search;
    }
    return 'equipment_usage.php?' . http_build_query($params);
}

$success_message = $_SESSION['equipment_usage_success'] ?? '';
$error_message = $_SESSION['equipment_usage_error'] ?? '';
unset($_SESSION['equipment_usage_success'], $_SESSION['equipment_usage_error']);

$edit_id = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$edit_id = $edit_id && $edit_id > 0 ? $edit_id : 0;
$record = [
    'borrower_name' => '',
    'department' => '',
    'purpose' => '',
    'date_filed' => date('Y-m-d'),
    'borrowed_at' => '',
    'returned_at' => '',
    'remarks' => '',
];
$form_items = [];
$load_error = '';

if ($edit_id > 0) {
    $stmt = $conn->prepare('SELECT * FROM equipment_usage_reports WHERE usage_id = ?');
    if (!$stmt) {
        error_log('Unable to prepare equipment usage report lookup: ' . $conn->error);
        $load_error = 'The selected report could not be loaded.';
    } else {
        $stmt->bind_param('i', $edit_id);
        if (!$stmt->execute()) {
            error_log('Unable to load equipment usage report: ' . $stmt->error);
            $load_error = 'The selected report could not be loaded.';
        } else {
            $result = $stmt->get_result();
            $loaded_record = $result ? $result->fetch_assoc() : null;
            if ($loaded_record) {
                $record = array_merge($record, $loaded_record);
                foreach (['borrowed_at', 'returned_at'] as $date_field) {
                    if (!empty($record[$date_field])) {
                        $record[$date_field] = str_replace(' ', 'T', substr($record[$date_field], 0, 16));
                    }
                }
                $items_stmt = $conn->prepare(
                    'SELECT quantity, equipment_unit, good_condition, damaged, missing, remarks
                     FROM equipment_usage_items WHERE usage_id = ? ORDER BY item_id ASC'
                );
                if ($items_stmt) {
                    $items_stmt->bind_param('i', $edit_id);
                    if ($items_stmt->execute()) {
                        $items_result = $items_stmt->get_result();
                        while ($items_result && ($item = $items_result->fetch_assoc())) {
                            $form_items[] = $item;
                        }
                    } else {
                        error_log('Unable to load equipment usage items: ' . $items_stmt->error);
                        $load_error = 'The report items could not be loaded.';
                    }
                    $items_stmt->close();
                } else {
                    error_log('Unable to prepare equipment usage items lookup: ' . $conn->error);
                    $load_error = 'The report items could not be loaded.';
                }
            } else {
                $load_error = 'The selected report could not be found.';
                $edit_id = 0;
            }
        }
        $stmt->close();
    }
}

$saved_form = $_SESSION['equipment_usage_form'] ?? null;
if (is_array($saved_form)) {
    $record = array_merge($record, $saved_form['record'] ?? []);
    $form_items = is_array($saved_form['items'] ?? null) ? $saved_form['items'] : $form_items;
    $edit_id = (int)($saved_form['edit_id'] ?? $edit_id);
    unset($_SESSION['equipment_usage_form']);
}
if (!$form_items) {
    $form_items = [[
        'quantity' => '',
        'equipment_unit' => '',
        'good_condition' => '',
        'damaged' => '',
        'missing' => '',
        'remarks' => '',
    ]];
}

$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$page_value = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$current_page = $page_value && $page_value > 0 ? $page_value : 1;
$reports_per_page = 5;
$total_reports = 0;
$reports = [];
$reports_query_ready = true;

if ($search !== '') {
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total
         FROM equipment_usage_reports
         WHERE borrower_name LIKE ? OR department LIKE ? OR purpose LIKE ?'
    );
    if (!$stmt) {
        error_log('Unable to prepare equipment usage report count: ' . $conn->error);
        $load_error = 'Equipment usage reports could not be loaded.';
        $reports_query_ready = false;
    } else {
        $search_pattern = '%' . $search . '%';
        $stmt->bind_param('sss', $search_pattern, $search_pattern, $search_pattern);
        if (!$stmt->execute()) {
            error_log('Unable to count equipment usage reports: ' . $stmt->error);
            $load_error = 'Equipment usage reports could not be loaded.';
            $reports_query_ready = false;
        } else {
            $result = $stmt->get_result();
            if ($result) {
                $row = $result->fetch_assoc();
                $total_reports = (int)($row['total'] ?? 0);
            }
        }
        $stmt->close();
    }
} else {
    $result = $conn->query('SELECT COUNT(*) AS total FROM equipment_usage_reports');
    if ($result) {
        $row = $result->fetch_assoc();
        $total_reports = (int)($row['total'] ?? 0);
        $result->free();
    } else {
        error_log('Unable to count equipment usage reports: ' . $conn->error);
        $load_error = 'Equipment usage reports could not be loaded.';
        $reports_query_ready = false;
    }
}

$total_pages = max(1, (int)ceil($total_reports / $reports_per_page));
$current_page = min($current_page, $total_pages);
$reports_offset = ($current_page - 1) * $reports_per_page;
$pagination_start = max(1, $current_page - 2);
$pagination_end = min($total_pages, $current_page + 2);

if ($reports_query_ready) {
    if ($search !== '') {
        $stmt = $conn->prepare(
            'SELECT usage_id, borrower_name, department, purpose, date_filed, borrowed_at, returned_at, status
             FROM equipment_usage_reports
             WHERE borrower_name LIKE ? OR department LIKE ? OR purpose LIKE ?
             ORDER BY usage_id DESC
             LIMIT ? OFFSET ?'
        );
        if (!$stmt) {
            error_log('Unable to prepare equipment usage report search: ' . $conn->error);
            $load_error = 'Equipment usage reports could not be loaded.';
        } else {
            $search_pattern = '%' . $search . '%';
            $stmt->bind_param('sssii', $search_pattern, $search_pattern, $search_pattern, $reports_per_page, $reports_offset);
            if (!$stmt->execute()) {
                error_log('Unable to search equipment usage reports: ' . $stmt->error);
                $load_error = 'Equipment usage reports could not be loaded.';
            } else {
                $result = $stmt->get_result();
                while ($result && ($row = $result->fetch_assoc())) {
                    $reports[] = $row;
                }
            }
            $stmt->close();
        }
    } else {
        $stmt = $conn->prepare(
            'SELECT usage_id, borrower_name, department, purpose, date_filed, borrowed_at, returned_at, status
             FROM equipment_usage_reports
             ORDER BY usage_id DESC
             LIMIT ? OFFSET ?'
        );
        if (!$stmt) {
            error_log('Unable to prepare equipment usage report list: ' . $conn->error);
            $load_error = 'Equipment usage reports could not be loaded.';
        } else {
            $stmt->bind_param('ii', $reports_per_page, $reports_offset);
            if (!$stmt->execute()) {
                error_log('Unable to load equipment usage reports: ' . $stmt->error);
                $load_error = 'Equipment usage reports could not be loaded.';
            } else {
                $result = $stmt->get_result();
                while ($result && ($row = $result->fetch_assoc())) {
                    $reports[] = $row;
                }
            }
            $stmt->close();
        }
    }
}

include '../includes/header.php';
include '../includes/sidebar.php';
?>

<style>
    .usage-content {
        min-height: 100vh;
        margin-left: 280px;
        padding: 28px 32px 48px;
        background: #f4f6f5;
    }
    .usage-header {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 22px;
    }
    .usage-header h1 {
        margin: 0;
        color: #173425;
        font-size: 27px;
        font-weight: 750;
        letter-spacing: -.03em;
    }
    .usage-header p {
        margin: 5px 0 0;
        color: #718078;
    }
    .usage-layout {
        display: grid;
        grid-template-columns: minmax(340px, .82fr) minmax(480px, 1.18fr);
        align-items: start;
        gap: 18px;
    }
    .usage-card {
        overflow: visible;
        border: 1px solid #e3e8e5;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 12px 30px rgba(37, 61, 48, .06);
    }
    .usage-card-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 17px 19px;
        border-bottom: 1px solid #edf0ee;
    }
    .usage-card-heading h2 {
        margin: 0;
        color: #173425;
        font-size: 16px;
        font-weight: 750;
    }
    .usage-card-body {
        padding: 18px;
    }
    .usage-form-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
    .usage-field {
        display: flex;
        min-width: 0;
        flex-direction: column;
        gap: 6px;
    }
    .usage-field-wide {
        grid-column: 1 / -1;
    }
    .usage-field label {
        color: #52665a;
        font-size: 12px;
        font-weight: 700;
    }
    .usage-field input,
    .usage-field textarea {
        width: 100%;
        min-height: 40px;
        padding: 8px 10px;
        border: 1px solid #d5dfd8;
        border-radius: 8px;
        background: #fff;
        color: #33463a;
    }
    .usage-field textarea {
        min-height: 66px;
        resize: vertical;
    }
    .usage-items-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin: 19px 0 9px;
        color: #173425;
        font-size: 13px;
        font-weight: 750;
    }
    .usage-item-list {
        display: grid;
        gap: 9px;
    }
    .usage-item-row {
        padding: 11px;
        border: 1px solid #e6ece8;
        border-radius: 10px;
        background: #fbfcfb;
    }
    .usage-item-row-grid {
        display: grid;
        grid-template-columns: 72px minmax(100px, 1fr) repeat(3, 66px);
        gap: 7px;
    }
    .usage-item-row-grid .usage-field label {
        font-size: 10px;
    }
    .usage-item-row-grid input {
        min-height: 36px;
        padding: 6px 7px;
        font-size: 12px;
    }
    .usage-item-row-grid .usage-field input[type="checkbox"] {
        align-self: center;
        width: 18px;
        height: 18px;
        min-height: 18px;
        padding: 0;
        accent-color: #176b3a;
        cursor: pointer;
    }
    .usage-item-bottom {
        display: grid;
        grid-template-columns: 1fr auto;
        gap: 8px;
        align-items: end;
        margin-top: 8px;
    }
    .usage-item-bottom input {
        min-height: 36px;
        padding: 6px 8px;
        border: 1px solid #d5dfd8;
        border-radius: 8px;
        font-size: 12px;
    }
    .usage-remove-row {
        min-height: 36px;
        border: 1px solid #f0d7d7;
        border-radius: 8px;
        background: #fff;
        color: #a52a2a;
    }
    .usage-form-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 16px;
    }
    .usage-record-search {
        display: flex;
        gap: 8px;
    }
    .usage-record-search input {
        min-width: 0;
        min-height: 38px;
        padding: 7px 10px;
        border: 1px solid #d5dfd8;
        border-radius: 8px;
    }
    .usage-table-wrap {
        overflow: visible;
    }
    .usage-table {
        width: 100%;
        margin: 0;
        border-collapse: collapse;
    }
    .usage-table th,
    .usage-table td {
        padding: 11px 12px;
        border-bottom: 1px solid #edf0ee;
        color: #33463a;
        text-align: left;
        vertical-align: middle;
        font-size: 13px;
    }
    .usage-table th {
        background: #f7faf8;
        color: #52665a;
        font-size: 11px;
        font-weight: 750;
        letter-spacing: .04em;
        text-transform: uppercase;
        white-space: nowrap;
    }
    .usage-table tbody tr:last-child td {
        border-bottom: 0;
    }
    .usage-record-actions {
        display: flex;
        justify-content: flex-start;
        white-space: nowrap;
    }
    .usage-record-actions .dropdown-menu {
        min-width: 10rem;
        padding: 5px;
        border: 1px solid #e3e8e5;
        border-radius: 9px;
        box-shadow: 0 10px 24px rgba(37, 61, 48, .14);
    }
    .usage-record-actions .dropdown-item {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 8px 10px;
        border-radius: 6px;
        color: #33463a;
        font-size: 13px;
    }
    .usage-record-actions .dropdown-item i {
        width: 15px;
        color: #718078;
        text-align: center;
    }
    .usage-record-actions .dropdown-item-danger,
    .usage-record-actions .dropdown-item-danger i {
        color: #a52a2a;
    }
    .usage-record-actions .dropdown-item-danger:hover {
        background: #fff1f1;
    }
    .usage-status {
        display: inline-block;
        padding: 5px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }
    .usage-status-borrowed {
        background: #fff4d6;
        color: #825b00;
    }
    .usage-status-returned {
        background: #e2f4e8;
        color: #176b3a;
    }
    .usage-empty {
        padding: 36px 16px;
        color: #718078;
        text-align: center;
    }
    .usage-pagination {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        padding: 12px 16px;
        border-top: 1px solid #edf0ee;
    }
    .usage-pagination-summary {
        color: #718078;
        font-size: 12px;
    }
    .usage-pagination .pagination {
        margin: 0;
    }
    @media (max-width: 1150px) {
        .usage-layout {
            grid-template-columns: 1fr;
        }
    }
    @media (max-width: 767px) {
        .usage-content {
            margin-left: 0;
            padding: 72px 15px 28px;
        }
        .usage-header {
            align-items: flex-start;
            flex-direction: column;
        }
        .usage-card-heading {
            align-items: flex-start;
            flex-direction: column;
        }
        .usage-record-search {
            width: 100%;
        }
    }
    @media (max-width: 480px) {
        .usage-form-grid {
            grid-template-columns: 1fr;
        }
        .usage-field-wide {
            grid-column: auto;
        }
        .usage-item-row-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        .usage-item-row-grid .usage-field:nth-child(2) {
            grid-column: span 2;
        }
    }
</style>

<main class="usage-content">
    <header class="usage-header">
        <div>
            <h1>Equipment Usage</h1>
            <p>Record equipment condition after use and print the completed report.</p>
        </div>
    </header>

    <?php if ($success_message !== ''): ?>
        <div class="alert alert-success" role="status"><?= equipment_usage_h($success_message) ?></div>
    <?php endif; ?>
    <?php if ($error_message !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= equipment_usage_h($error_message) ?></div>
    <?php endif; ?>
    <?php if ($load_error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= equipment_usage_h($load_error) ?></div>
    <?php endif; ?>

    <div class="usage-layout">
        <section class="usage-card" id="usage-form">
            <div class="usage-card-heading">
                <h2><?= $edit_id > 0 ? 'Edit usage report' : 'New usage report' ?></h2>
                <?php if ($edit_id > 0): ?>
                    <a class="btn btn-sm btn-outline-secondary" href="equipment_usage.php">Cancel edit</a>
                <?php endif; ?>
            </div>
            <div class="usage-card-body">
                <form method="post" action="../actions/equipment_usage.php" id="equipmentUsageForm">
                    <input type="hidden" name="operation" value="<?= $edit_id > 0 ? 'update' : 'create' ?>">
                    <input type="hidden" name="usage_id" value="<?= (int)$edit_id ?>">
                    <div class="usage-form-grid">
                        <div class="usage-field">
                            <label for="usageBorrower">User's Name</label>
                            <input id="usageBorrower" name="borrower_name" type="text" maxlength="255" value="<?= equipment_usage_h($record['borrower_name']) ?>" required>
                        </div>
                        <div class="usage-field">
                            <label for="usageDepartment">Department</label>
                            <input id="usageDepartment" name="department" type="text" maxlength="255" value="<?= equipment_usage_h($record['department']) ?>" required>
                        </div>
                        <div class="usage-field usage-field-wide">
                            <label for="usagePurpose">Purpose</label>
                            <input id="usagePurpose" name="purpose" type="text" maxlength="255" value="<?= equipment_usage_h($record['purpose']) ?>">
                        </div>
                        <div class="usage-field">
                            <label for="usageDateFiled">Date Filed</label>
                            <input id="usageDateFiled" name="date_filed" type="date" value="<?= equipment_usage_h($record['date_filed']) ?>" required>
                        </div>
                        <div class="usage-field">
                            <label for="usageBorrowedAt">Date/Time Borrowed</label>
                            <input id="usageBorrowedAt" name="borrowed_at" type="datetime-local" value="<?= equipment_usage_h($record['borrowed_at']) ?>">
                        </div>
                        <div class="usage-field">
                            <label for="usageReturnedAt">Date/Time Return</label>
                            <input id="usageReturnedAt" name="returned_at" type="datetime-local" value="<?= equipment_usage_h($record['returned_at']) ?>">
                        </div>
                    </div>

                    <div class="usage-items-heading">
                        <span>Equipment and condition</span>
                        <button class="btn btn-sm btn-outline-success" type="button" id="addUsageItem">
                            <i class="fas fa-plus" aria-hidden="true"></i> Add item
                        </button>
                    </div>
                    <div class="usage-item-list" id="usageItemList">
                        <?php foreach ($form_items as $index => $item): ?>
                            <div class="usage-item-row">
                                <div class="usage-item-row-grid">
                                    <div class="usage-field">
                                        <label>Quantity</label>
                                        <input name="items[<?= (int)$index ?>][quantity]" type="number" min="1" step="1" value="<?= equipment_usage_h($item['quantity'] ?? '') ?>">
                                    </div>
                                    <div class="usage-field">
                                        <label>Equipment/unit</label>
                                        <input name="items[<?= (int)$index ?>][equipment_unit]" type="text" maxlength="255" value="<?= equipment_usage_h($item['equipment_unit'] ?? '') ?>">
                                    </div>
                                    <div class="usage-field">
                                        <label>Good</label>
                                        <input name="items[<?= (int)$index ?>][good_condition]" type="checkbox" value="1" aria-label="In good condition" <?= !empty($item['good_condition']) ? 'checked' : '' ?>>
                                    </div>
                                    <div class="usage-field">
                                        <label>Damaged</label>
                                        <input name="items[<?= (int)$index ?>][damaged]" type="checkbox" value="1" aria-label="Damaged" <?= !empty($item['damaged']) ? 'checked' : '' ?>>
                                    </div>
                                    <div class="usage-field">
                                        <label>Missing</label>
                                        <input name="items[<?= (int)$index ?>][missing]" type="checkbox" value="1" aria-label="Missing" <?= !empty($item['missing']) ? 'checked' : '' ?>>
                                    </div>
                                </div>
                                <div class="usage-item-bottom">
                                    <input name="items[<?= (int)$index ?>][remarks]" type="text" maxlength="255" aria-label="Item remarks" placeholder="Item remarks" value="<?= equipment_usage_h($item['remarks'] ?? '') ?>">
                                    <button class="usage-remove-row" type="button" aria-label="Remove item row"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="usage-field usage-field-wide" style="margin-top: 14px;">
                        <label for="usageRemarks">Overall Remarks</label>
                        <textarea id="usageRemarks" name="remarks" maxlength="2000"><?= equipment_usage_h($record['remarks']) ?></textarea>
                    </div>
                    <div class="usage-form-actions">
                        <button class="btn btn-success" type="submit">
                            <i class="fas fa-save" aria-hidden="true"></i>
                            <?= $edit_id > 0 ? 'Update report' : 'Save report' ?>
                        </button>
                        <?php if ($edit_id > 0): ?>
                            <a class="btn btn-outline-secondary" href="equipment_usage_print.php?id=<?= (int)$edit_id ?>" target="_blank" rel="noopener">
                                <i class="fas fa-print" aria-hidden="true"></i> Print
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </section>

        <section class="usage-card" aria-label="Equipment usage reports">
            <div class="usage-card-heading">
                <h2>Usage reports <span class="text-secondary fw-normal">(<?= $total_reports ?>)</span></h2>
                <form class="usage-record-search" method="get" action="equipment_usage.php">
                    <input type="search" name="search" aria-label="Search reports" placeholder="Borrower, department..." value="<?= equipment_usage_h($search) ?>">
                    <button class="btn btn-success btn-sm" type="submit">Search</button>
                    <?php if ($search !== ''): ?>
                        <a class="btn btn-outline-secondary btn-sm" href="equipment_usage.php">Clear</a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="usage-table-wrap">
                <?php if (!$reports): ?>
                    <div class="usage-empty">
                        <?= $search !== '' ? 'No reports match your search.' : 'No equipment usage reports have been recorded yet.' ?>
                    </div>
                <?php else: ?>
                    <table class="usage-table">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Department</th>
                                <th>Date filed</th>
                                <th>Purpose</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reports as $report): ?>
                                <tr>
                                    <td class="fw-semibold"><?= equipment_usage_h($report['borrower_name']) ?></td>
                                    <td><?= equipment_usage_h($report['department']) ?></td>
                                    <td><?= equipment_usage_h($report['date_filed']) ?></td>
                                    <td><?= equipment_usage_h($report['purpose']) ?></td>
                                    <td>
                                        <span class="usage-status <?= $report['status'] === 'Returned' ? 'usage-status-returned' : 'usage-status-borrowed' ?>">
                                            <?= equipment_usage_h($report['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="dropdown usage-record-actions">
                                            <button
                                                class="btn btn-sm btn-outline-secondary dropdown-toggle"
                                                type="button"
                                                data-bs-toggle="dropdown"
                                                aria-expanded="false"
                                                aria-label="Actions for report <?= (int)$report['usage_id'] ?>"
                                            >
                                                <i class="fas fa-ellipsis-vertical me-1" aria-hidden="true"></i>Actions
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li>
                                                    <a class="dropdown-item" href="equipment_usage.php?edit=<?= (int)$report['usage_id'] ?>#usage-form">
                                                        <i class="fas fa-pen" aria-hidden="true"></i> Edit
                                                    </a>
                                                </li>
                                                <li>
                                                    <a class="dropdown-item" href="equipment_usage_print.php?id=<?= (int)$report['usage_id'] ?>" target="_blank" rel="noopener">
                                                        <i class="fas fa-print" aria-hidden="true"></i> Print
                                                    </a>
                                                </li>
                                                <li>
                                                    <?php if ($report['status'] === 'Borrowed'): ?>
                                                        <form method="post" action="../actions/equipment_usage.php" onsubmit="return confirm('Mark this equipment usage report as returned?');">
                                                            <input type="hidden" name="operation" value="return">
                                                            <input type="hidden" name="usage_id" value="<?= (int)$report['usage_id'] ?>">
                                                            <input type="hidden" name="csrf_token" value="<?= equipment_usage_h($_SESSION['csrf_token']) ?>">
                                                            <button class="dropdown-item" type="submit">
                                                                <i class="fas fa-rotate-left" aria-hidden="true"></i> Return
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <span class="dropdown-item text-secondary" aria-disabled="true">
                                                            <i class="fas fa-check" aria-hidden="true"></i> Returned
                                                        </span>
                                                    <?php endif; ?>
                                                </li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <form method="post" action="../actions/equipment_usage.php" onsubmit="return confirm('Delete this equipment usage report?');">
                                                        <input type="hidden" name="operation" value="delete">
                                                        <input type="hidden" name="usage_id" value="<?= (int)$report['usage_id'] ?>">
                                                        <button class="dropdown-item dropdown-item-danger" type="submit">
                                                            <i class="fas fa-trash" aria-hidden="true"></i> Delete
                                                        </button>
                                                    </form>
                                                </li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            <?php if ($total_reports > 0 && $reports): ?>
                <nav class="usage-pagination" aria-label="Usage reports pagination">
                    <span class="usage-pagination-summary">
                        Showing <?= $reports_offset + 1 ?>&ndash;<?= $reports_offset + count($reports) ?> of <?= $total_reports ?> reports
                    </span>
                    <?php if ($total_pages > 1): ?>
                        <ul class="pagination pagination-sm">
                            <li class="page-item <?= $current_page <= 1 ? 'disabled' : '' ?>">
                                <?php if ($current_page <= 1): ?>
                                    <span class="page-link">Previous</span>
                                <?php else: ?>
                                    <a class="page-link" href="<?= equipment_usage_h(equipment_usage_page_url($current_page - 1, $search)) ?>">Previous</a>
                                <?php endif; ?>
                            </li>
                            <?php if ($pagination_start > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="<?= equipment_usage_h(equipment_usage_page_url(1, $search)) ?>">1</a>
                                </li>
                                <?php if ($pagination_start > 2): ?>
                                    <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php for ($page_number = $pagination_start; $page_number <= $pagination_end; $page_number++): ?>
                                <li class="page-item <?= $page_number === $current_page ? 'active' : '' ?>">
                                    <?php if ($page_number === $current_page): ?>
                                        <span class="page-link" aria-current="page"><?= $page_number ?></span>
                                    <?php else: ?>
                                        <a class="page-link" href="<?= equipment_usage_h(equipment_usage_page_url($page_number, $search)) ?>"><?= $page_number ?></a>
                                    <?php endif; ?>
                                </li>
                            <?php endfor; ?>
                            <?php if ($pagination_end < $total_pages): ?>
                                <?php if ($pagination_end < $total_pages - 1): ?>
                                    <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                                <?php endif; ?>
                                <li class="page-item">
                                    <a class="page-link" href="<?= equipment_usage_h(equipment_usage_page_url($total_pages, $search)) ?>"><?= $total_pages ?></a>
                                </li>
                            <?php endif; ?>
                            <li class="page-item <?= $current_page >= $total_pages ? 'disabled' : '' ?>">
                                <?php if ($current_page >= $total_pages): ?>
                                    <span class="page-link">Next</span>
                                <?php else: ?>
                                    <a class="page-link" href="<?= equipment_usage_h(equipment_usage_page_url($current_page + 1, $search)) ?>">Next</a>
                                <?php endif; ?>
                            </li>
                        </ul>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    </div>
</main>

<template id="usageItemTemplate">
    <div class="usage-item-row">
        <div class="usage-item-row-grid">
            <div class="usage-field"><label>Quantity</label><input data-field="quantity" type="number" min="1" step="1"></div>
            <div class="usage-field"><label>Equipment/unit</label><input data-field="equipment_unit" type="text" maxlength="255"></div>
            <div class="usage-field"><label>Good</label><input data-field="good_condition" type="checkbox" value="1" aria-label="In good condition"></div>
            <div class="usage-field"><label>Damaged</label><input data-field="damaged" type="checkbox" value="1" aria-label="Damaged"></div>
            <div class="usage-field"><label>Missing</label><input data-field="missing" type="checkbox" value="1" aria-label="Missing"></div>
        </div>
        <div class="usage-item-bottom">
            <input data-field="remarks" type="text" maxlength="255" aria-label="Item remarks" placeholder="Item remarks">
            <button class="usage-remove-row" type="button" aria-label="Remove item row"><i class="fas fa-trash" aria-hidden="true"></i></button>
        </div>
    </div>
</template>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var list = document.getElementById('usageItemList');
    var template = document.getElementById('usageItemTemplate');
    var nextIndex = 0;
    list.querySelectorAll('input[name^="items["]').forEach(function (input) {
        var match = input.name.match(/^items\[(\d+)\]/);
        if (match) {
            nextIndex = Math.max(nextIndex, parseInt(match[1], 10) + 1);
        }
    });

    function addRow() {
        var row = template.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[data-field]').forEach(function (input) {
            input.name = 'items[' + nextIndex + '][' + input.getAttribute('data-field') + ']';
        });
        nextIndex += 1;
        list.appendChild(row);
    }

    document.getElementById('addUsageItem').addEventListener('click', addRow);
    list.addEventListener('click', function (event) {
        var button = event.target.closest('.usage-remove-row');
        if (button && list.querySelectorAll('.usage-item-row').length > 1) {
            button.closest('.usage-item-row').remove();
        }
    });
});
</script>

<?php include '../includes/footer.php'; ?>
