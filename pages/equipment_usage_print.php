<?php
$pageTitle = 'Print Equipment Usage Report';
include '../includes/auth.php';
include '../includes/db.php';

function equipment_usage_print_h($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function equipment_usage_print_date($value, $format)
{
    if (!is_string($value) || $value === '') {
        return '';
    }
    $date = DateTime::createFromFormat($format === 'date' ? '!Y-m-d' : '!Y-m-d H:i:s', $value);
    if (!$date) {
        return $value;
    }
    return $date->format($format === 'date' ? 'F j, Y' : 'F j, Y g:i A');
}

$usage_id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$usage_id || $usage_id < 1) {
    http_response_code(400);
    exit('A valid equipment usage report ID is required.');
}

$stmt = $conn->prepare('SELECT * FROM equipment_usage_reports WHERE usage_id = ?');
if (!$stmt) {
    error_log('Unable to prepare equipment usage print lookup: ' . $conn->error);
    http_response_code(500);
    exit('The equipment usage report could not be loaded.');
}
$stmt->bind_param('i', $usage_id);
if (!$stmt->execute()) {
    error_log('Unable to load equipment usage print report: ' . $stmt->error);
    http_response_code(500);
    exit('The equipment usage report could not be loaded.');
}
$result = $stmt->get_result();
$report = $result ? $result->fetch_assoc() : null;
$stmt->close();
if (!$report) {
    http_response_code(404);
    exit('The equipment usage report was not found.');
}

$items = [];
$items_stmt = $conn->prepare(
    'SELECT quantity, equipment_unit, good_condition, damaged, missing, remarks
     FROM equipment_usage_items WHERE usage_id = ? ORDER BY item_id ASC'
);
if (!$items_stmt) {
    error_log('Unable to prepare equipment usage print items: ' . $conn->error);
    http_response_code(500);
    exit('The equipment usage report items could not be loaded.');
}
$items_stmt->bind_param('i', $usage_id);
if (!$items_stmt->execute()) {
    error_log('Unable to load equipment usage print items: ' . $items_stmt->error);
    http_response_code(500);
    exit('The equipment usage report items could not be loaded.');
}
$items_result = $items_stmt->get_result();
while ($items_result && ($item = $items_result->fetch_assoc())) {
    $items[] = $item;
}
$items_stmt->close();

$header_id = 2;
$header_stmt = $conn->prepare('SELECT * FROM printer_header_settings WHERE id = ?');
$print_header = null;
if ($header_stmt) {
    $header_stmt->bind_param('i', $header_id);
    if ($header_stmt->execute()) {
        $header_result = $header_stmt->get_result();
        $print_header = $header_result ? $header_result->fetch_assoc() : null;
    }
    $header_stmt->close();
}
if (!$print_header && $header_id === 2) {
    $header_stmt = $conn->prepare('SELECT * FROM printer_header_settings WHERE id = 1');
    if ($header_stmt && $header_stmt->execute()) {
        $header_result = $header_stmt->get_result();
        $print_header = $header_result ? $header_result->fetch_assoc() : null;
        $header_stmt->close();
    }
}

$school_name = $print_header['school_name'] ?? 'DAVAO CENTRAL COLLEGE';
$school_address = $print_header['address'] ?? 'Juan dela Cruz St., Toril, Davao City, Philippines';
$school_email = $print_header['email_address'] ?? 'davaocentralcollege2011@gmail.com';
$school_website = $print_header['website'] ?? 'www.dcc.edu.ph';
$school_logo = '../assets/images/DCC2.png';
if (!empty($print_header['logo_path']) && file_exists(__DIR__ . '/../' . $print_header['logo_path'])) {
    $school_logo = '../' . ltrim($print_header['logo_path'], '/\\');
}

include '../includes/header.php';
?>

<style>
    body {
        background: #edf1ee;
        color: #111;
        font-family: Arial, Helvetica, sans-serif;
    }
    .print-toolbar {
        display: flex;
        justify-content: center;
        gap: 10px;
        padding: 18px;
    }
    .usage-sheet {
        width: min(100% - 32px, 820px);
        min-height: 1120px;
        margin: 0 auto 30px;
        padding: 12px 18px 18px;
        border: 1px solid #d6ddd8;
        background: #fff;
        box-shadow: 0 12px 34px rgba(20, 45, 30, .12);
        box-sizing: border-box;
    }
    .usage-copy {
        padding: 8px 0 18px;
    }
    .usage-copy + .usage-copy {
        padding-top: 18px;
        border-top: 1px dashed #87928b;
    }
    .usage-copy-content {
        transform-origin: top left;
    }
    .usage-letterhead {
        display: grid;
        grid-template-columns: 150px minmax(0, 1fr) 110px;
        align-items: center;
        gap: 8px;
        min-height: 90px;
        text-align: center;
    }
    .usage-brand {
        display: flex;
        flex-direction: column;
        align-items: center;
    }
    .usage-logo {
        width: 88px;
        height: 68px;
        object-fit: contain;
    }
    .usage-accreditation {
        color: #17852b;
        font-size: 10px;
        font-weight: 700;
    }
    .usage-school-name {
        margin: 0;
        color: #07851a;
        font-size: clamp(20px, 3.3vw, 32px);
        font-weight: 750;
        line-height: 1.05;
        text-transform: uppercase;
    }
    .usage-office-name {
        margin: 2px 0 0;
        color: #07851a;
        font-size: 17px;
        font-weight: 700;
        text-transform: uppercase;
    }
    .usage-school-address {
        margin: 0;
        color: #07851a;
        font-size: 13px;
    }
    .usage-document-control {
        padding: 7px 3px;
        border: 1px solid #111;
        font-size: 10px;
        line-height: 1.55;
    }
    .usage-contact-bar {
        display: flex;
        justify-content: space-between;
        gap: 8px;
        margin: 3px -6px 0;
        padding: 6px 10px;
        background: #00880d;
        color: #fff;
        font-size: 10px;
        font-weight: 700;
    }
    .usage-title {
        width: max-content;
        max-width: 100%;
        margin: 5px auto 2px;
        padding: 3px 8px;
        background: #d3d3d3;
        font-size: 16px;
        font-weight: 750;
        text-align: center;
        text-transform: uppercase;
    }
    .usage-subtitle {
        margin: 0 0 2px;
        font-size: 13px;
        font-style: italic;
        text-align: center;
    }
    .usage-details {
        display: grid;
        grid-template-columns: 2fr .95fr;
        border: 1px solid #111;
    }
    .usage-detail {
        min-height: 21px;
        padding: 2px 8px;
        border-bottom: 1px solid #111;
        font-size: 12px;
        line-height: 1.25;
    }
    .usage-detail:nth-child(odd) {
            border-right: 1px solid #111;
    }
    .usage-detail strong {
        font-weight: 700;
    }
    .usage-condition-label {
        grid-column: 1 / -1;
        min-height: 21px;
        padding: 2px 8px;
        font-size: 12px;
        font-weight: 700;
    }
    .usage-items-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        font-size: 11px;
    }
    .usage-items-table th,
    .usage-items-table td {
        height: 24px;
        padding: 3px 4px;
        border: 1px solid #111;
        text-align: center;
        overflow-wrap: anywhere;
    }
    .usage-items-table th {
        height: 34px;
        font-weight: 700;
    }
    .usage-items-table td:last-child {
        text-align: left;
    }
    .usage-remarks-label {
        margin: 18px 0 0;
        color: #f00;
        font-size: 12px;
        font-weight: 700;
    }
    .usage-remarks {
        min-height: 32px;
        padding: 4px 0 2px;
        border-bottom: 1px solid #111;
        font-size: 12px;
        white-space: pre-wrap;
    }
    .usage-signatures {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr;
        gap: 12px;
        margin-top: 14px;
        font-size: 12px;
    }
    .usage-signature-label {
        margin-bottom: 17px;
        white-space: nowrap;
    }
    .usage-signature-name {
        min-height: 16px;
        margin-bottom: 2px;
        font-weight: 700;
        overflow-wrap: anywhere;
    }
    .usage-signature-line {
        width: 78%;
        margin-bottom: 4px;
        border-top: 1px solid #111;
    }
    .usage-signature-role {
        font-weight: 700;
    }
    @media (max-width: 650px) {
        .usage-sheet {
            width: calc(100% - 16px);
            padding: 9px;
        }
        .usage-letterhead {
            grid-template-columns: 76px minmax(0, 1fr) 76px;
            gap: 4px;
        }
        .usage-logo {
            width: 64px;
        }
        .usage-office-name {
            font-size: 12px;
        }
        .usage-school-address {
            font-size: 10px;
        }
        .usage-contact-bar {
            flex-direction: column;
            gap: 2px;
        }
        .usage-signatures {
            gap: 8%;
            font-size: 10px;
        }
    }
    @page {
        size: 8.5in 13in;
        margin: 0.15in;
    }
    @media print {
        body {
            margin: 0 !important;
            background: #fff !important;
            font-size: 12px !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .print-toolbar {
            display: none !important;
        }
        .usage-sheet {
            width: 100%;
            min-height: auto;
            margin: 0;
            padding: 0;
            border: 0;
            box-shadow: none;
        }
        .usage-copy {
            height: 6.1in;
            padding: 3px 4px 5px;
            box-sizing: border-box;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .usage-copy:not(:last-child) {
            border-bottom: 1px dashed #777;
        }
        .usage-copy + .usage-copy {
            padding-top: 5px;
            border-top: 0;
        }
        .usage-letterhead {
            grid-template-columns: 130px minmax(0, 1fr) 100px;
            min-height: 70px;
        }
        .usage-logo {
            width: 74px;
            height: 56px;
        }
        .usage-accreditation {
            font-size: 11px;
        }
        .usage-school-name {
            font-size: 34px;
        }
        .usage-office-name {
            font-size: 18px;
        }
        .usage-school-address {
            font-size: 12px;
        }
        .usage-document-control {
            padding: 4px 3px;
            font-size: 11px;
        }
        .usage-contact-bar {
            gap: 5px;
            padding: 4px 8px;
            font-size: 10px;
        }
        .usage-title {
            margin: 14px auto 1px;
            padding: 2px 6px;
            background: transparent !important;
            font-size: 16px;
        }
        .usage-subtitle {
            margin-bottom: 2px;
            font-size: 12px;
        }
        .usage-detail {
            min-height: 18px;
            padding: 1px 6px;
            font-size: 11px;
        }
        .usage-condition-label {
            min-height: 18px;
            padding: 1px 6px;
            font-size: 11px;
        }
        .usage-items-table {
            font-size: 10px;
        }
        .usage-items-table th,
        .usage-items-table td {
            height: 21px;
            padding: 2px 3px;
        }
        .usage-items-table th {
            height: 30px;
        }
        .usage-remarks-label {
            margin-top: 8px;
            font-size: 11px;
        }
        .usage-remarks {
            min-height: 22px;
            padding: 3px 0 1px;
            font-size: 11px;
        }
        .usage-signatures {
            gap: 10px;
            margin-top: 8px;
            font-size: 11px;
        }
        .usage-signature-label {
            margin-bottom: 10px;
        }
        .usage-signature-name {
            min-height: 12px;
            font-size: 11px;
        }
        .usage-signature-line {
            margin-bottom: 3px;
        }
        .usage-signature-role {
            font-size: 11px;
        }
        .usage-contact-bar,
        .usage-title {
            print-color-adjust: exact;
            -webkit-print-color-adjust: exact;
        }
    }
</style>

<div class="print-toolbar">
    <button class="btn btn-success" type="button" onclick="window.print()">
        <i class="fas fa-print" aria-hidden="true"></i> Print report
    </button>
    <a class="btn btn-outline-secondary" href="equipment_usage.php">Back to Equipment Usage</a>
</div>

<main class="usage-sheet">
    <?php for ($copy_number = 0; $copy_number < 2; $copy_number++): ?>
    <section class="usage-copy" aria-label="Equipment usage report copy <?= $copy_number + 1 ?>">
    <div class="usage-copy-content">
    <header class="usage-letterhead">
        <div class="usage-brand">
            <img class="usage-logo" src="<?= equipment_usage_print_h($school_logo) ?>" alt="Davao Central College seal">
            <span class="usage-accreditation">ACSCU-ACI ACCREDITED</span>
        </div>
        <div>
            <h1 class="usage-school-name"><?= equipment_usage_print_h($school_name) ?></h1>
            <p class="usage-office-name">Property Custodian</p>
            <p class="usage-school-address"><?= equipment_usage_print_h($school_address) ?></p>
        </div>
        <div class="usage-document-control">
            <div>PC-002</div>
            <div>Revision: 4</div>
            <div>Date Revised:</div>
            <div>July 2025</div>
        </div>
    </header>
    <div class="usage-contact-bar">
        <span>• Office Email: dccpropertycustodians@gmail.com</span>
        <span>• Email Address: <?= equipment_usage_print_h($school_email) ?></span>
        <span>• Website: <?= equipment_usage_print_h($school_website) ?></span>
    </div>

    <h2 class="usage-title">Equipment Usage Report</h2>
    <p class="usage-subtitle">(This form is to report the equipment usage after use of the equipment/unit.)</p>

    <section class="usage-details" aria-label="Equipment usage report details">
        <div class="usage-detail"><strong>User’s Name:</strong> <?= equipment_usage_print_h($report['borrower_name']) ?></div>
        <div class="usage-detail"><strong>Date File:</strong> <?= equipment_usage_print_h(equipment_usage_print_date($report['date_filed'], 'date')) ?></div>
        <div class="usage-detail"><strong>Department:</strong> <?= equipment_usage_print_h($report['department']) ?></div>
        <div class="usage-detail"><strong>Date/Time Borrowed:</strong> <?= equipment_usage_print_h(equipment_usage_print_date($report['borrowed_at'], 'datetime')) ?></div>
        <div class="usage-detail"><strong>Purpose:</strong> <?= equipment_usage_print_h($report['purpose']) ?></div>
        <div class="usage-detail"><strong>Date/Time Return:</strong> <?= equipment_usage_print_h(equipment_usage_print_date($report['returned_at'], 'datetime')) ?></div>
        <div class="usage-condition-label">Condition of Equipment after usage:</div>
    </section>
    <table class="usage-items-table">
        <colgroup>
            <col style="width:12%">
            <col style="width:26%">
            <col style="width:15%">
            <col style="width:15%">
            <col style="width:15%">
            <col style="width:17%">
        </colgroup>
        <thead>
            <tr>
                <th>Quantity</th>
                <th>Equipment/unit</th>
                <th>In Good<br>Condition</th>
                <th>Damaged</th>
                <th>Missing</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $print_rows = max(6, count($items));
            for ($index = 0; $index < $print_rows; $index++):
                $item = $items[$index] ?? [];
            ?>
                <tr>
                    <td><?= equipment_usage_print_h($item['quantity'] ?? '') ?></td>
                    <td><?= equipment_usage_print_h($item['equipment_unit'] ?? '') ?></td>
                    <td><?= !empty($item['good_condition']) ? '&#10003;' : '' ?></td>
                    <td><?= !empty($item['damaged']) ? '&#10003;' : '' ?></td>
                    <td><?= !empty($item['missing']) ? '&#10003;' : '' ?></td>
                    <td><?= equipment_usage_print_h($item['remarks'] ?? '') ?></td>
                </tr>
            <?php endfor; ?>
        </tbody>
    </table>

    <p class="usage-remarks-label">REMARKS:</p>
    <div class="usage-remarks"><?= equipment_usage_print_h($report['remarks']) ?></div>
    <div class="usage-signatures">
        <div>
            <div class="usage-signature-label">Prepared by:</div>
            <div class="usage-signature-name"><?= equipment_usage_print_h($report['borrower_name']) ?></div>
            <div class="usage-signature-line"></div>
            <div class="usage-signature-role">Borrower</div>
        </div>
        <div>
            <div class="usage-signature-label">Noted by:</div>
            <div class="usage-signature-line"></div>
            <div class="usage-signature-role">Immediate Head</div>
        </div>
        <div>
            <div class="usage-signature-label">Checked by:</div>
            <div class="usage-signature-line"></div>
            <div class="usage-signature-role">Property Custodian</div>
        </div>
    </div>
    </div>
    </section>
    <?php endfor; ?>
</main>

<script>
function fitUsageCopiesForPrint() {
    document.querySelectorAll('.usage-copy').forEach(function (copy) {
        var content = copy.querySelector('.usage-copy-content');
        if (!content) {
            return;
        }

        content.style.transform = '';
        content.style.width = '100%';

        var copyStyles = window.getComputedStyle(copy);
        var verticalPadding = parseFloat(copyStyles.paddingTop) + parseFloat(copyStyles.paddingBottom);
        var availableHeight = copy.clientHeight - verticalPadding;
        var contentHeight = content.scrollHeight;

        if (availableHeight > 0 && contentHeight > availableHeight) {
            var scale = availableHeight / contentHeight;
            content.style.width = (100 / scale) + '%';
            content.style.transform = 'scale(' + scale + ')';
        }
    });
}

function resetUsageCopiesAfterPrint() {
    document.querySelectorAll('.usage-copy-content').forEach(function (content) {
        content.style.transform = '';
        content.style.width = '';
    });
}

window.addEventListener('beforeprint', fitUsageCopiesForPrint);
window.addEventListener('afterprint', resetUsageCopiesAfterPrint);
window.addEventListener('load', function () {
    window.setTimeout(function () { window.print(); }, 250);
});
</script>
<?php include '../includes/footer.php'; ?>
