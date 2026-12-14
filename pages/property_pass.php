<?php
$pageTitle = 'Property Pass';
require_once '../includes/auth.php';
require_once '../includes/db.php';

function property_pass_h($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$success_message = $_SESSION['property_pass_success'] ?? '';
$error_message = $_SESSION['property_pass_error'] ?? '';
unset($_SESSION['property_pass_success'], $_SESSION['property_pass_error']);

$pass_id = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$pass_id = $pass_id && $pass_id > 0 ? $pass_id : 0;
$record = ['borrower_name' => '', 'department_unit' => ''];
$form_items = [];
$load_error = '';

if ($pass_id > 0) {
    $stmt = $conn->prepare('SELECT borrower_name, department_unit FROM property_passes WHERE pass_id = ?');
    if (!$stmt) {
        error_log('Unable to prepare property pass lookup: ' . $conn->error);
        $load_error = 'The selected property pass could not be loaded.';
    } else {
        $stmt->bind_param('i', $pass_id);
        if (!$stmt->execute()) {
            error_log('Unable to load property pass: ' . $stmt->error);
            $load_error = 'The selected property pass could not be loaded.';
        } else {
            $result = $stmt->get_result();
            $loaded_record = $result ? $result->fetch_assoc() : null;
            if ($loaded_record) {
                $record = $loaded_record;
                $items_stmt = $conn->prepare(
                    'SELECT item_name, quantity, specific_description, reason_for_release, return_date, remarks
                     FROM property_pass_items WHERE pass_id = ? ORDER BY item_id ASC'
                );
                if ($items_stmt) {
                    $items_stmt->bind_param('i', $pass_id);
                    if ($items_stmt->execute()) {
                        $items_result = $items_stmt->get_result();
                        while ($items_result && ($item = $items_result->fetch_assoc())) {
                            $form_items[] = $item;
                        }
                    } else {
                        error_log('Unable to load property pass items: ' . $items_stmt->error);
                        $load_error = 'The property pass items could not be loaded.';
                    }
                    $items_stmt->close();
                } else {
                    error_log('Unable to prepare property pass items lookup: ' . $conn->error);
                    $load_error = 'The property pass items could not be loaded.';
                }
            } else {
                $load_error = 'The selected property pass was not found.';
                $pass_id = 0;
            }
        }
        $stmt->close();
    }
}

$saved_form = $_SESSION['property_pass_form'] ?? null;
if (is_array($saved_form)) {
    $record = array_merge($record, $saved_form['record'] ?? []);
    $form_items = is_array($saved_form['items'] ?? null) ? $saved_form['items'] : $form_items;
    $pass_id = (int)($saved_form['pass_id'] ?? $pass_id);
    unset($_SESSION['property_pass_form']);
}
if (!$form_items) {
    $form_items = [[
        'item_name' => '',
        'quantity' => '',
        'specific_description' => '',
        'reason_for_release' => '',
        'return_date' => '',
        'remarks' => '',
    ]];
}

$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$page_value = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$current_page = $page_value && $page_value > 0 ? $page_value : 1;
$per_page = 5;
$total_records = 0;
$passes = [];
$query_ready = true;

if ($search !== '') {
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total FROM property_passes
         WHERE borrower_name LIKE ? OR department_unit LIKE ?
            OR EXISTS (SELECT 1 FROM property_pass_items i WHERE i.pass_id = property_passes.pass_id AND i.item_name LIKE ?)'
    );
    if (!$stmt) {
        error_log('Unable to prepare property pass count: ' . $conn->error);
        $load_error = 'Property pass records could not be loaded.';
        $query_ready = false;
    } else {
        $pattern = '%' . $search . '%';
        $stmt->bind_param('sss', $pattern, $pattern, $pattern);
        if (!$stmt->execute()) {
            error_log('Unable to count property passes: ' . $stmt->error);
            $load_error = 'Property pass records could not be loaded.';
            $query_ready = false;
        } else {
            $result = $stmt->get_result();
            $total_records = (int)($result ? ($result->fetch_assoc()['total'] ?? 0) : 0);
        }
        $stmt->close();
    }
} else {
    $result = $conn->query('SELECT COUNT(*) AS total FROM property_passes');
    if ($result) {
        $total_records = (int)($result->fetch_assoc()['total'] ?? 0);
        $result->free();
    } else {
        error_log('Unable to count property passes: ' . $conn->error);
        $load_error = 'Property pass records could not be loaded.';
        $query_ready = false;
    }
}

$total_pages = max(1, (int)ceil($total_records / $per_page));
$current_page = min($current_page, $total_pages);
$offset = ($current_page - 1) * $per_page;
if ($query_ready) {
    $sql = 'SELECT p.pass_id, p.borrower_name, p.department_unit, p.created_at,
                   (SELECT COUNT(*) FROM property_pass_items i WHERE i.pass_id = p.pass_id) AS item_count
            FROM property_passes p';
    if ($search !== '') {
        $sql .= ' WHERE p.borrower_name LIKE ? OR p.department_unit LIKE ?
                  OR EXISTS (SELECT 1 FROM property_pass_items i WHERE i.pass_id = p.pass_id AND i.item_name LIKE ?)';
    }
    $sql .= ' ORDER BY p.pass_id DESC LIMIT ? OFFSET ?';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log('Unable to prepare property pass listing: ' . $conn->error);
        $load_error = 'Property pass records could not be loaded.';
    } else {
        if ($search !== '') {
            $pattern = '%' . $search . '%';
            $stmt->bind_param('sssii', $pattern, $pattern, $pattern, $per_page, $offset);
        } else {
            $stmt->bind_param('ii', $per_page, $offset);
        }
        if (!$stmt->execute()) {
            error_log('Unable to load property passes: ' . $stmt->error);
            $load_error = 'Property pass records could not be loaded.';
        } else {
            $result = $stmt->get_result();
            while ($result && ($row = $result->fetch_assoc())) {
                $passes[] = $row;
            }
        }
        $stmt->close();
    }
}

$header_stmt = $conn->prepare('SELECT * FROM printer_header_settings WHERE id = 2');
$print_header = null;
if ($header_stmt) {
    if ($header_stmt->execute()) {
        $header_result = $header_stmt->get_result();
        $print_header = $header_result ? $header_result->fetch_assoc() : null;
    }
    $header_stmt->close();
}
if (!$print_header || empty($print_header['school_name'])) {
    $header_stmt = $conn->prepare('SELECT * FROM printer_header_settings WHERE id = 1');
    if ($header_stmt && $header_stmt->execute()) {
        $header_result = $header_stmt->get_result();
        $print_header = $header_result ? $header_result->fetch_assoc() : null;
        $header_stmt->close();
    }
}
$school_logo = '../assets/images/DCC2.png';
if (!empty($print_header['logo_path']) && file_exists(__DIR__ . '/../' . $print_header['logo_path'])) {
    $school_logo = '../' . ltrim($print_header['logo_path'], '/\\');
}

include '../includes/header.php';
include '../includes/sidebar.php';
?>

<style>
    .pass-content{min-height:100vh;margin-left:280px;padding:28px 32px 48px;background:#f4f6f5}
    .pass-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:22px}
    .pass-heading h1{margin:0;color:#173425;font-size:27px;font-weight:750;letter-spacing:-.03em}
    .pass-heading p{margin:5px 0 0;color:#718078}
    .pass-layout{display:grid;grid-template-columns:minmax(420px,1fr) minmax(420px,1fr);align-items:start;gap:18px}
    .pass-card{overflow:visible;border:1px solid #e3e8e5;border-radius:14px;background:#fff;box-shadow:0 12px 30px rgba(37,61,48,.06)}
    .pass-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:17px 19px;border-bottom:1px solid #edf0ee}
    .pass-card-head h2{margin:0;color:#173425;font-size:16px;font-weight:750}
    .pass-card-body{padding:18px}
    .pass-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
    .pass-field{display:flex;min-width:0;flex-direction:column;gap:6px}
    .pass-field-wide{grid-column:1/-1}
    .pass-field label{color:#52665a;font-size:12px;font-weight:700}
    .pass-field input{width:100%;min-height:39px;padding:8px 10px;border:1px solid #d5dfd8;border-radius:8px;background:#fff;color:#33463a}
    .pass-items-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:19px 0 9px;color:#173425;font-size:13px;font-weight:750}
    .pass-item-list{display:grid;gap:9px}
    .pass-item-row{padding:11px;border:1px solid #e6ece8;border-radius:10px;background:#fbfcfb}
    .pass-item-grid{display:grid;grid-template-columns:minmax(120px,1.1fr) 80px minmax(120px,1.4fr);gap:8px}
    .pass-item-grid .pass-field label{font-size:10px}
    .pass-item-grid input{min-height:36px;padding:6px 8px;font-size:12px}
    .pass-item-bottom{display:grid;grid-template-columns:1fr 1fr auto;gap:8px;margin-top:8px}
    .pass-item-bottom input{min-height:36px;padding:6px 8px;border:1px solid #d5dfd8;border-radius:8px;font-size:12px}
    .pass-remove{min-height:36px;border:1px solid #f0d7d7;border-radius:8px;background:white;color:#a52a2a}
    .pass-form-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}
    .pass-search{display:flex;gap:8px}
    .pass-search input{min-width:0;min-height:38px;padding:7px 10px;border:1px solid #d5dfd8;border-radius:8px}
    .pass-table-wrap{overflow:visible}
    .pass-table{width:100%;margin:0;border-collapse:collapse}
    .pass-table th,.pass-table td{padding:11px 12px;border-bottom:1px solid #edf0ee;color:#33463a;text-align:left;vertical-align:middle;font-size:13px}
    .pass-table th{background:#f7faf8;color:#52665a;font-size:11px;text-transform:uppercase;letter-spacing:.04em}
    .pass-empty{padding:28px 18px;color:#718078;text-align:center}
    .pass-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 18px;color:#718078;font-size:12px}
    .pass-preview{display:none}
    .pass-print-copy--duplicate{display:none}
    .pass-print-cutline{display:none}
    .pass-print-document{color:#111;font-family:Arial,sans-serif}
    .pass-print-head{display:grid;grid-template-columns:100px 1fr 120px;align-items:center;gap:12px;text-align:center}
    .pass-print-logo{width:82px;height:82px;object-fit:contain}
    .pass-print-school{margin:0;color:#7dbb80;font-size:30px;font-weight:700;letter-spacing:.03em}
    .pass-print-office{margin:0;color:#7dbb80;font-size:20px;font-weight:700}
    .pass-print-address{margin:5px 0 0;color:#7dbb80;font-size:14px}
    .pass-print-code{border:1px solid #888;padding:7px 5px;color:#555;font-size:11px;line-height:1.55}
    .pass-print-banner{display:flex;justify-content:space-around;gap:8px;margin:8px 0 5px;padding:6px 8px;background:#80bd83;color:white;font-size:11px;font-weight:600}
    .pass-print-title{margin:5px 0 2px;text-align:center;font-size:17px;font-weight:700}
    .pass-print-intro{text-align:center;font-size:11px;line-height:1.4}
    .pass-print-note{margin:3px 0;font-size:11px}
    .pass-print-auth{display:flex;align-items:flex-end;gap:6px;margin-bottom:14px;font-size:12px}
    .pass-print-field{position:relative;display:inline-block;flex:0 0 190px;height:15px}
    .pass-print-underline{display:block;width:100%;height:15px;border-bottom:1px solid #111;text-align:center}
    .pass-print-role{position:absolute;top:100%;left:0;width:100%;line-height:14px;text-align:center;font-weight:700;font-style:italic}
    .pass-print-table{width:100%;margin-top:5px;border-collapse:collapse;table-layout:fixed;font-size:11px}
    .pass-print-table th,.pass-print-table td{border:1px solid #111;padding:3px 5px;text-align:center;overflow-wrap:anywhere}
    .pass-print-table th{font-weight:700}
    .pass-print-table td{box-sizing:border-box;height:30px}
    .pass-signatures{display:grid;grid-template-columns:1fr 1fr 1fr 1fr 1.35fr;gap:10px;margin-top:7px;text-align:center;font-size:11px}
    .pass-sign-title{height:15px;font-weight:700;font-style:italic}
    .pass-sign-line{height:18px;border-bottom:1px solid #111}
    .pass-sign-role{padding-top:2px}
    .pass-print-actions{display:flex;justify-content:flex-end;gap:8px;margin:14px 0}
    @media(max-width:1100px){.pass-layout{grid-template-columns:1fr}.pass-content{margin-left:280px}}
    @media(max-width:700px){.pass-content{margin-left:0;padding:20px 14px}.pass-heading{align-items:flex-start;flex-direction:column}.pass-grid{grid-template-columns:1fr}.pass-item-grid{grid-template-columns:1fr 80px}.pass-item-grid .pass-field:nth-child(3){grid-column:1/-1}.pass-item-bottom{grid-template-columns:1fr}.pass-card-head{align-items:flex-start;flex-direction:column}.pass-search{width:100%}.pass-search input{flex:1}.pass-table-wrap{overflow-x:auto}.pass-table{min-width:650px}}
    @media print{
        @page{size:8.5in 13in;margin:.28in}
        body{margin:0!important;padding:0!important;background:#fff!important}
        body *{visibility:hidden!important}
        .pass-preview,.pass-preview *{visibility:visible!important}
        .pass-preview{display:flex!important;position:absolute;top:0;left:0;width:100%;height:100vh;box-sizing:border-box;flex-direction:column;justify-content:space-between;padding:0!important;background:#fff!important}
        .pass-print-actions{display:none!important}
        .pass-print-document{width:100%;font-size:11px}
        .pass-print-copy{flex:0 0 auto;padding-top:.16in;box-sizing:border-box;break-inside:avoid;page-break-inside:avoid}
        .pass-print-copy--duplicate{display:block!important;margin-top:0}
        .pass-print-title{margin:20px 0 6px!important}
        .pass-print-cutline{display:block!important;position:absolute;top:50%;left:0;width:100%;height:0;border-top:1px dashed #666;text-align:center;line-height:0}
        .pass-print-cutline:after{content:"CUT HERE";position:relative;top:-.55em;padding:0 8px;background:#fff;color:#555;font-size:9px;line-height:1}
        .pass-print-table tr{break-inside:avoid;page-break-inside:avoid}
        *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
    }
</style>

<main class="pass-content">
    <header class="pass-heading">
        <div>
            <h1>Property Pass</h1>
            <p>Create, manage, and print PC-004 property pass forms.</p>
        </div>
        <span class="badge rounded-pill text-bg-success px-3 py-2"><i class="fas fa-file-signature me-1"></i> PC-004 · Rev. 4</span>
    </header>

    <?php if ($success_message !== ''): ?><div class="alert alert-success"><?= property_pass_h($success_message) ?></div><?php endif; ?>
    <?php if ($error_message !== ''): ?><div class="alert alert-danger"><?= property_pass_h($error_message) ?></div><?php endif; ?>
    <?php if ($load_error !== ''): ?><div class="alert alert-danger"><?= property_pass_h($load_error) ?></div><?php endif; ?>

    <div class="pass-layout">
        <section class="pass-card" id="pass-form">
            <div class="pass-card-head">
                <h2><?= $pass_id > 0 ? 'Edit property pass' : 'New property pass' ?></h2>
                <span class="text-secondary small">Fields marked required must be filled.</span>
            </div>
            <div class="pass-card-body">
                <form id="propertyPassForm" method="post" action="../actions/property_pass.php">
                    <input type="hidden" name="csrf_token" value="<?= property_pass_h($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="operation" value="<?= $pass_id > 0 ? 'update' : 'create' ?>">
                    <input type="hidden" name="pass_id" value="<?= (int)$pass_id ?>">
                    <div class="pass-grid">
                        <div class="pass-field">
                            <label for="passBorrower">Borrower name</label>
                            <input id="passBorrower" name="borrower_name" type="text" maxlength="255" value="<?= property_pass_h($record['borrower_name']) ?>" required>
                        </div>
                        <div class="pass-field">
                            <label for="passDepartment">Department / Unit</label>
                            <input id="passDepartment" name="department_unit" type="text" maxlength="255" value="<?= property_pass_h($record['department_unit']) ?>" required>
                        </div>
                    </div>

                    <div class="pass-items-head">
                        <span>Items for release</span>
                        <button class="btn btn-sm btn-outline-success" type="button" id="addPassItem"><i class="fas fa-plus me-1"></i>Add item</button>
                    </div>
                    <div class="pass-item-list" id="passItemList">
                        <?php foreach ($form_items as $index => $item): ?>
                            <div class="pass-item-row">
                                <div class="pass-item-grid">
                                    <div class="pass-field"><label>Item</label><input name="items[<?= (int)$index ?>][item_name]" type="text" maxlength="255" value="<?= property_pass_h($item['item_name'] ?? '') ?>"></div>
                                    <div class="pass-field"><label>Quantity</label><input name="items[<?= (int)$index ?>][quantity]" type="number" min="1" step="1" value="<?= property_pass_h($item['quantity'] ?? '') ?>"></div>
                                    <div class="pass-field"><label>Specific description</label><input name="items[<?= (int)$index ?>][specific_description]" type="text" maxlength="500" value="<?= property_pass_h($item['specific_description'] ?? '') ?>"></div>
                                </div>
                                <div class="pass-item-bottom">
                                    <input name="items[<?= (int)$index ?>][reason_for_release]" type="text" maxlength="255" aria-label="Reason for release" placeholder="Reason for release" value="<?= property_pass_h($item['reason_for_release'] ?? '') ?>">
                                    <input name="items[<?= (int)$index ?>][return_date]" type="date" aria-label="Date of return" value="<?= property_pass_h($item['return_date'] ?? '') ?>">
                                    <div class="d-flex gap-2">
                                        <input name="items[<?= (int)$index ?>][remarks]" type="text" maxlength="255" aria-label="Remarks" placeholder="Remarks" value="<?= property_pass_h($item['remarks'] ?? '') ?>">
                                        <button class="pass-remove px-2" type="button" aria-label="Remove item row"><i class="fas fa-trash"></i></button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="pass-form-actions">
                        <button class="btn btn-success" type="submit"><i class="fas fa-save me-1"></i><?= $pass_id > 0 ? 'Update pass' : 'Save pass' ?></button>
                        <button class="btn btn-outline-success" type="button" id="previewPass"><i class="fas fa-print me-1"></i>Print preview</button>
                        <?php if ($pass_id > 0): ?><a class="btn btn-outline-secondary" href="property_pass.php"><i class="fas fa-times me-1"></i>Cancel edit</a><?php endif; ?>
                    </div>
                </form>
            </div>
        </section>

        <section class="pass-card" aria-label="Property pass records">
            <div class="pass-card-head">
                <h2>Saved passes <span class="text-secondary fw-normal">(<?= $total_records ?>)</span></h2>
                <form class="pass-search" method="get" action="property_pass.php">
                    <input type="search" name="search" aria-label="Search property passes" placeholder="Borrower, unit, item..." value="<?= property_pass_h($search) ?>">
                    <button class="btn btn-success btn-sm" type="submit">Search</button>
                    <?php if ($search !== ''): ?><a class="btn btn-outline-secondary btn-sm" href="property_pass.php">Clear</a><?php endif; ?>
                </form>
            </div>
            <div class="pass-table-wrap">
                <?php if (!$passes): ?>
                    <div class="pass-empty"><?= $search !== '' ? 'No property passes match your search.' : 'No property passes have been recorded yet.' ?></div>
                <?php else: ?>
                    <table class="pass-table">
                        <thead><tr><th>Borrower</th><th>Department / Unit</th><th>Items</th><th>Created</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($passes as $pass): ?>
                            <tr>
                                <td class="fw-semibold"><?= property_pass_h($pass['borrower_name']) ?></td>
                                <td><?= property_pass_h($pass['department_unit']) ?></td>
                                <td><?= (int)$pass['item_count'] ?></td>
                                <td><?= property_pass_h(date('M j, Y', strtotime($pass['created_at']))) ?></td>
                                <td>
                                    <div class="dropdown">
                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Actions</button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li><a class="dropdown-item" href="property_pass.php?edit=<?= (int)$pass['pass_id'] ?>#pass-form"><i class="fas fa-pen me-2"></i>Edit</a></li>
                                            <li><a class="dropdown-item" href="property_pass_print.php?id=<?= (int)$pass['pass_id'] ?>" target="_blank" rel="noopener"><i class="fas fa-print me-2"></i>Print</a></li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form method="post" action="../actions/property_pass.php" onsubmit="return confirm('Delete this property pass?');">
                                                    <input type="hidden" name="csrf_token" value="<?= property_pass_h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="operation" value="delete">
                                                    <input type="hidden" name="pass_id" value="<?= (int)$pass['pass_id'] ?>">
                                                    <button class="dropdown-item text-danger" type="submit"><i class="fas fa-trash me-2"></i>Delete</button>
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
            <?php if ($total_records > 0): ?>
                <div class="pass-pagination">
                    <span>Showing <?= $offset + 1 ?>–<?= $offset + count($passes) ?> of <?= $total_records ?></span>
                    <?php if ($total_pages > 1): ?>
                        <div class="d-flex gap-2">
                            <?php if ($current_page > 1): ?><a class="btn btn-sm btn-outline-success" href="?page=<?= $current_page - 1 ?>&amp;search=<?= rawurlencode($search) ?>">Previous</a><?php endif; ?>
                            <span class="align-self-center"><?= $current_page ?> / <?= $total_pages ?></span>
                            <?php if ($current_page < $total_pages): ?><a class="btn btn-sm btn-outline-success" href="?page=<?= $current_page + 1 ?>&amp;search=<?= rawurlencode($search) ?>">Next</a><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<template id="passItemTemplate">
    <div class="pass-item-row">
        <div class="pass-item-grid">
            <div class="pass-field"><label>Item</label><input data-field="item_name" type="text" maxlength="255"></div>
            <div class="pass-field"><label>Quantity</label><input data-field="quantity" type="number" min="1" step="1"></div>
            <div class="pass-field"><label>Specific description</label><input data-field="specific_description" type="text" maxlength="500"></div>
        </div>
        <div class="pass-item-bottom">
            <input data-field="reason_for_release" type="text" maxlength="255" aria-label="Reason for release" placeholder="Reason for release">
            <input data-field="return_date" type="date" aria-label="Date of return">
            <div class="d-flex gap-2"><input data-field="remarks" type="text" maxlength="255" aria-label="Remarks" placeholder="Remarks"><button class="pass-remove px-2" type="button" aria-label="Remove item row"><i class="fas fa-trash"></i></button></div>
        </div>
    </div>
</template>

<div class="pass-preview" id="passPreview">
    <div class="pass-print-copy">
    <div class="pass-print-document">
        <div class="pass-print-head">
            <img class="pass-print-logo" src="<?= property_pass_h($school_logo) ?>" alt="College seal">
            <div>
                <h1 class="pass-print-school"><?= property_pass_h(strtoupper($print_header['school_name'] ?? 'DAVAO CENTRAL COLLEGE')) ?></h1>
                <p class="pass-print-office"><?= property_pass_h(strtoupper($print_header['office_name'] ?? 'PROPERTY CUSTODIAN')) ?></p>
                <p class="pass-print-address"><?= property_pass_h($print_header['school_address'] ?? 'Juan dela Cruz St., Toril, Davao City, Philippines') ?></p>
            </div>
            <div class="pass-print-code"><strong>PC-004</strong><br>Revision: 4<br>Date Revised:<br>July 2025</div>
        </div>
        <div class="pass-print-banner">
            <span>• Office Email: <?= property_pass_h($print_header['office_email'] ?? 'dccpropertycustodian@gmail.com') ?></span>
            <span>• Email Address: <?= property_pass_h($print_header['email_address'] ?? 'davaocentralcollege2011@gmail.com') ?></span>
            <span>• Website: <?= property_pass_h($print_header['website'] ?? 'www.dcc.edu.ph') ?></span>
        </div>
        <h2 class="pass-print-title">PROPERTY PASS</h2>
        <div class="pass-print-intro">(This form is being used to authorize the borrower to take out an item outside the campus.<br>Present this form to the Security Guard upon exit.)</div>
        <p class="pass-print-note"><strong style="color:#d00">NOTE:</strong> Lost/Damage item/materials should be replaced immediately based on computation by Purchasing Officer and Finance Officer.</p>
        <div class="pass-print-auth">
            <span>This will authorize</span>
            <span class="pass-print-field"><span class="pass-print-underline" id="previewBorrower"></span><span class="pass-print-role">(Borrower)</span></span>
            <span>of the</span>
            <span class="pass-print-field"><span class="pass-print-underline" id="previewDepartment"></span><span class="pass-print-role">(Department/Unit)</span></span>
            <span>to take out</span>
        </div>
        <div>the following items:</div>
        <table class="pass-print-table">
            <thead><tr><th style="width:16%">Item</th><th style="width:9%">Quantity</th><th style="width:25%">Specific Description</th><th style="width:19%">Reason for Release</th><th style="width:15%">Date of Return</th><th style="width:16%">Remarks</th></tr></thead>
            <tbody id="previewItems"></tbody>
        </table>
        <div class="pass-signatures">
            <div><div class="pass-sign-title">Prepared by:</div><div class="pass-sign-line"></div><div class="pass-sign-role">Borrower</div></div>
            <div><div class="pass-sign-title">Noted by:</div><div class="pass-sign-line"></div><div class="pass-sign-role">Immediate Head</div></div>
            <div><div class="pass-sign-title">&nbsp;</div><div class="pass-sign-line"></div><div class="pass-sign-role">General Service Head</div></div>
            <div><div class="pass-sign-title">Recommending Approval:</div><div class="pass-sign-line"></div><div class="pass-sign-role">Property Custodian</div></div>
            <div><div class="pass-sign-title">Approved by:</div><div class="pass-sign-line"></div><div class="pass-sign-role">VP for Finance and Administration</div></div>
        </div>
    </div>
    </div>
    <div class="pass-print-cutline" aria-hidden="true"></div>
    <div class="pass-print-actions"><button type="button" class="btn btn-success" onclick="window.print()"><i class="fas fa-print me-1"></i>Print</button><button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('passPreview').style.display='none'">Close preview</button></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var list = document.getElementById('passItemList');
    var template = document.getElementById('passItemTemplate');
    var nextIndex = 0;
    list.querySelectorAll('input[name^="items["]').forEach(function (input) {
        var match = input.name.match(/^items\[(\d+)\]/);
        if (match) nextIndex = Math.max(nextIndex, parseInt(match[1], 10) + 1);
    });

    function addRow() {
        var row = template.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[data-field]').forEach(function (input) {
            input.name = 'items[' + nextIndex + '][' + input.getAttribute('data-field') + ']';
        });
        nextIndex += 1;
        list.appendChild(row);
    }

    document.getElementById('addPassItem').addEventListener('click', addRow);
    list.addEventListener('click', function (event) {
        var removeButton = event.target.closest('.pass-remove');
        if (removeButton) {
            if (list.querySelectorAll('.pass-item-row').length > 1) removeButton.closest('.pass-item-row').remove();
        }
    });

    document.getElementById('previewPass').addEventListener('click', function () {
        var form = document.getElementById('propertyPassForm');
        if (!form.reportValidity()) return;
        var cleanText = function (value) { return value.trim(); };
        document.getElementById('previewBorrower').textContent = cleanText(form.elements.borrower_name.value);
        document.getElementById('previewDepartment').textContent = cleanText(form.elements.department_unit.value);
        var tbody = document.getElementById('previewItems');
        tbody.replaceChildren();
        var filledRows = Array.from(list.querySelectorAll('.pass-item-row')).filter(function (row) {
            return Array.from(row.querySelectorAll('input')).some(function (input) { return input.value.trim() !== ''; });
        });
        var rows = [];
        for (var rowIndex = 0; rowIndex < filledRows.length; rowIndex += 1) {
            var itemName = filledRows[rowIndex].querySelector('[name$="[item_name]"]').value.trim();
            var quantity = filledRows[rowIndex].querySelector('[name$="[quantity]"]').value.trim();
            if (!itemName || !/^[1-9]\d*$/.test(quantity)) {
                window.alert('Complete the item name and a valid quantity for each filled row before previewing.');
                return;
            }
            rows.push(filledRows[rowIndex]);
        }
        if (rows.length === 0) {
            window.alert('Add at least one item before previewing the property pass.');
            return;
        }
        rows.forEach(function (row) {
            var cells = ['item_name', 'quantity', 'specific_description', 'reason_for_release', 'return_date', 'remarks'];
            var tr = document.createElement('tr');
            cells.forEach(function (name) {
                var cell = document.createElement('td');
                var input = row.querySelector('[name$="[' + name + ']"]');
                if (input && input.value) {
                    cell.textContent = name === 'return_date' ? input.value.split('-').reverse().join('/') : input.value;
                }
                tr.appendChild(cell);
            });
            tbody.appendChild(tr);
        });
        while (tbody.rows.length < 6) {
            var blankRow = document.createElement('tr');
            for (var index = 0; index < 6; index += 1) blankRow.appendChild(document.createElement('td'));
            tbody.appendChild(blankRow);
        }
        var existingCopy = document.querySelector('.pass-print-copy--duplicate');
        if (existingCopy) existingCopy.remove();
        var duplicate = document.querySelector('.pass-print-copy').cloneNode(true);
        duplicate.classList.add('pass-print-copy--duplicate');
        duplicate.querySelectorAll('[id]').forEach(function (element) { element.removeAttribute('id'); });
        document.querySelector('.pass-print-copy').after(duplicate);
        document.getElementById('passPreview').style.display = 'block';
        window.print();
    });
});
</script>

<?php include '../includes/footer.php'; ?>
