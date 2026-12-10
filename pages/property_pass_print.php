<?php
$pageTitle = 'Print Property Pass';
require_once '../includes/auth.php';
require_once '../includes/db.php';

function property_pass_print_h($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$pass_id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$pass_id || $pass_id < 1) {
    http_response_code(400);
    exit('A valid property pass ID is required.');
}

$stmt = $conn->prepare('SELECT borrower_name, department_unit FROM property_passes WHERE pass_id = ?');
if (!$stmt) {
    error_log('Unable to prepare property pass print lookup: ' . $conn->error);
    http_response_code(500);
    exit('The property pass could not be loaded.');
}
$stmt->bind_param('i', $pass_id);
if (!$stmt->execute()) {
    error_log('Unable to load property pass for printing: ' . $stmt->error);
    http_response_code(500);
    exit('The property pass could not be loaded.');
}
$result = $stmt->get_result();
$pass = $result ? $result->fetch_assoc() : null;
$stmt->close();
if (!$pass) {
    http_response_code(404);
    exit('The property pass was not found.');
}

$items = [];
$stmt = $conn->prepare(
    'SELECT item_name, quantity, specific_description, reason_for_release, return_date, remarks
     FROM property_pass_items WHERE pass_id = ? ORDER BY item_id ASC'
);
if (!$stmt) {
    error_log('Unable to prepare property pass print items: ' . $conn->error);
    http_response_code(500);
    exit('The property pass items could not be loaded.');
}
$stmt->bind_param('i', $pass_id);
if (!$stmt->execute()) {
    error_log('Unable to load property pass print items: ' . $stmt->error);
    http_response_code(500);
    exit('The property pass items could not be loaded.');
}
$items_result = $stmt->get_result();
while ($items_result && ($item = $items_result->fetch_assoc())) {
    $items[] = $item;
}
$stmt->close();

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
$print_rows = max(6, count($items));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= property_pass_print_h($pageTitle) ?></title>
    <style>
        body{margin:0;background:#eef2ef;color:#111;font-family:Arial,sans-serif}
        .print-actions{display:flex;justify-content:flex-end;gap:8px;max-width:1248px;margin:16px auto}
        .btn{display:inline-block;padding:8px 13px;border:1px solid transparent;border-radius:6px;font-size:14px;text-decoration:none;cursor:pointer}
        .btn-success{background:#176b3a;color:#fff}
        .btn-success:hover{background:#12572f;color:#fff}
        .btn-outline-secondary{border-color:#9aa59e;background:#fff;color:#34443a}
        .document{max-width:1248px;margin:0 auto 24px;padding:24px;background:#fff}
        .head{display:grid;grid-template-columns:100px 1fr 120px;align-items:center;gap:12px;text-align:center}
        .logo{width:82px;height:82px;object-fit:contain}
        .school{margin:0;color:#7dbb80;font-size:30px;font-weight:700;letter-spacing:.03em}
        .office{margin:0;color:#7dbb80;font-size:20px;font-weight:700}
        .address{margin:5px 0 0;color:#7dbb80;font-size:14px}
        .code{border:1px solid #888;padding:7px 5px;color:#555;font-size:11px;line-height:1.55}
        .banner{display:flex;justify-content:space-around;gap:8px;margin:8px 0 5px;padding:6px 8px;background:#80bd83;color:white;font-size:11px;font-weight:600}
        .title{margin:5px 0 2px;text-align:center;font-size:17px;font-weight:700}
        .intro{text-align:center;font-size:11px;line-height:1.4}
        .note{margin:3px 0;font-size:11px}
        .authline{display:flex;align-items:flex-end;gap:6px;margin-bottom:14px;font-size:12px}
        .auth-field{position:relative;display:inline-block;flex:0 0 190px;height:15px}
        .underline{display:block;width:100%;height:15px;border-bottom:1px solid #111;text-align:center}
        .role{position:absolute;top:100%;left:0;width:100%;line-height:14px;text-align:center;font-weight:700;font-style:italic}
        table{width:100%;margin-top:5px;border-collapse:collapse;table-layout:fixed;font-size:11px}
        th,td{border:1px solid #111;padding:3px 5px;text-align:center;overflow-wrap:anywhere}
        th{font-weight:700} td{box-sizing:border-box;height:30px}
        .signatures{display:grid;grid-template-columns:1fr 1fr 1fr 1fr 1.35fr;gap:10px;margin-top:7px;text-align:center;font-size:11px}
        .sign-title{height:15px;font-weight:700;font-style:italic}
        .sign-line{height:18px;border-bottom:1px solid #111}
        .sign-role{padding-top:2px}
        .document-duplicate{display:none}
        .cutline{display:none}
        @media(max-width:700px){.document{padding:12px;overflow-x:auto}.head{grid-template-columns:60px 1fr 90px}.logo{width:56px;height:56px}.school{font-size:18px}.office{font-size:13px}.address{font-size:10px}.banner{font-size:8px}.authline{flex-wrap:wrap}.underline{min-width:100px}}
        @media print{
            @page{size:8.5in 13in;margin:.28in}
            body{margin:0;background:#fff}
            .print-actions{display:none}
            .print-layout{position:relative;display:flex;height:100vh;flex-direction:column;justify-content:space-between}
            .document{max-width:none;flex:0 0 auto;margin:0;padding:0}
            .document-duplicate{display:block;margin:0}
            .cutline{display:block;position:absolute;top:50%;left:0;width:100%;height:0;border-top:1px dashed #666;text-align:center;line-height:0}
            .cutline:after{content:"CUT HERE";position:relative;top:-.55em;padding:0 8px;background:#fff;color:#555;font-size:9px;line-height:1}
            .document,tr{break-inside:avoid;page-break-inside:avoid}
            *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
        }
    </style>
</head>
<body>
    <div class="print-actions">
        <a class="btn btn-outline-secondary" href="property_pass.php">Back to Property Pass</a>
        <button class="btn btn-success" type="button" onclick="window.print()">Print</button>
    </div>
    <div class="print-layout">
    <?php for ($copy = 0; $copy < 2; $copy++): ?>
    <main class="document<?= $copy === 1 ? ' document-duplicate' : '' ?>">
        <div class="head">
            <img class="logo" src="<?= property_pass_print_h($school_logo) ?>" alt="College seal">
            <div>
                <h1 class="school"><?= property_pass_print_h(strtoupper($print_header['school_name'] ?? 'DAVAO CENTRAL COLLEGE')) ?></h1>
                <p class="office"><?= property_pass_print_h(strtoupper($print_header['office_name'] ?? 'PROPERTY CUSTODIAN')) ?></p>
                <p class="address"><?= property_pass_print_h($print_header['school_address'] ?? 'Juan dela Cruz St., Toril, Davao City, Philippines') ?></p>
            </div>
            <div class="code"><strong>PC-004</strong><br>Revision: 4<br>Date Revised:<br>July 2025</div>
        </div>
        <div class="banner">
            <span>• Office Email: <?= property_pass_print_h($print_header['office_email'] ?? 'dccpropertycustodian@gmail.com') ?></span>
            <span>• Email Address: <?= property_pass_print_h($print_header['email_address'] ?? 'davaocentralcollege2011@gmail.com') ?></span>
            <span>• Website: <?= property_pass_print_h($print_header['website'] ?? 'www.dcc.edu.ph') ?></span>
        </div>
        <h2 class="title">PROPERTY PASS</h2>
        <div class="intro">(This form is being used to authorize the borrower to take out an item outside the campus.<br>Present this form to the Security Guard upon exit.)</div>
        <p class="note"><strong style="color:#d00">NOTE:</strong> Lost/Damage item/materials should be replaced immediately based on computation by Purchasing Officer and Finance Officer.</p>
        <div class="authline">
            <span>This will authorize</span>
            <span class="auth-field"><span class="underline"><?= property_pass_print_h($pass['borrower_name']) ?></span><span class="role">(Borrower)</span></span>
            <span>of the</span>
            <span class="auth-field"><span class="underline"><?= property_pass_print_h($pass['department_unit']) ?></span><span class="role">(Department/Unit)</span></span>
            <span>to take out</span>
        </div>
        <div>the following items:</div>
        <table>
            <thead><tr><th style="width:16%">Item</th><th style="width:9%">Quantity</th><th style="width:25%">Specific Description</th><th style="width:19%">Reason for Release</th><th style="width:15%">Date of Return</th><th style="width:16%">Remarks</th></tr></thead>
            <tbody>
                <?php for ($index = 0; $index < $print_rows; $index++): $item = $items[$index] ?? null; ?>
                    <tr>
                        <td><?= property_pass_print_h($item['item_name'] ?? '') ?></td>
                        <td><?= property_pass_print_h($item['quantity'] ?? '') ?></td>
                        <td><?= property_pass_print_h($item['specific_description'] ?? '') ?></td>
                        <td><?= property_pass_print_h($item['reason_for_release'] ?? '') ?></td>
                        <td><?= !empty($item['return_date']) ? property_pass_print_h(date('m/d/Y', strtotime($item['return_date']))) : '' ?></td>
                        <td><?= property_pass_print_h($item['remarks'] ?? '') ?></td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
        <div class="signatures">
            <div><div class="sign-title">Prepared by:</div><div class="sign-line"></div><div class="sign-role">Borrower</div></div>
            <div><div class="sign-title">Noted by:</div><div class="sign-line"></div><div class="sign-role">Immediate Head</div></div>
            <div><div class="sign-title">&nbsp;</div><div class="sign-line"></div><div class="sign-role">General Service Head</div></div>
            <div><div class="sign-title">Recommending Approval:</div><div class="sign-line"></div><div class="sign-role">Property Custodian</div></div>
            <div><div class="sign-title">Approved by:</div><div class="sign-line"></div><div class="sign-role">VP for Finance and Administration</div></div>
        </div>
    </main>
    <?php endfor; ?>
    <div class="cutline" aria-hidden="true"></div>
    </div>
</body>
</html>
