<?php
$pageTitle = 'Borrower Form';
include '../includes/auth.php';
include '../includes/db.php';

$save_error = $_SESSION['borrower_form_error'] ?? '';
if (!is_string($save_error)) {
    $save_error = '';
}

$default_form_values = [
    'borrower_name' => '',
    'date_borrowed' => '',
    'department_unit' => '',
    'expected_return' => '',
    'purpose' => '',
];
$form_values = $_SESSION['borrower_form_values'] ?? [];
if (!is_array($form_values)) {
    $form_values = [];
}
foreach ($default_form_values as $field => $default_value) {
    if (!isset($form_values[$field]) || !is_string($form_values[$field])) {
        $form_values[$field] = $default_value;
    }
}

$empty_item = [
    'material' => '',
    'quantity' => '',
    'description' => '',
    'remarks' => '',
];
$saved_form_items = $_SESSION['borrower_form_items'] ?? [];
$form_items = [];
if (is_array($saved_form_items)) {
    foreach ($saved_form_items as $saved_item) {
        if (!is_array($saved_item)) {
            continue;
        }
        $item = [];
        foreach ($empty_item as $field => $default_value) {
            $item[$field] = isset($saved_item[$field]) && is_string($saved_item[$field])
                ? $saved_item[$field]
                : $default_value;
        }
        $form_items[] = $item;
    }
}
if (count($form_items) < 10) {
    $form_items = array_pad($form_items, 10, $empty_item);
}
unset($_SESSION['borrower_form_error'], $_SESSION['borrower_form_values'], $_SESSION['borrower_form_items']);

$header_result = $conn->query("SELECT * FROM printer_header_settings WHERE id = 2");
$print_header = $header_result ? $header_result->fetch_assoc() : null;
if (!$print_header) {
    $header_result = $conn->query("SELECT * FROM printer_header_settings WHERE id = 1");
    $print_header = $header_result ? $header_result->fetch_assoc() : null;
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
    :root {
        --dcc-green: #80bf83;
        --dcc-green-text: #b7daba;
        --dcc-dark-green: #073b1d;
        --paper-border: #b7b7b7;
        --surface-border: #e3e8e5;
    }

    body {
        background:
            radial-gradient(circle at top right, rgba(128, 191, 131, 0.09), transparent 28rem),
            #f4f6f5;
        color: #111;
        font-family: Arial, Helvetica, sans-serif;
    }

    .main-content {
        min-height: 100vh;
        margin-left: 280px;
        padding: 28px 32px 48px;
    }

    .borrower-page-header {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        width: 100%;
        margin: 0 auto 18px;
    }

    .page-heading {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .page-heading-icon {
        display: grid;
        width: 44px;
        height: 44px;
        place-items: center;
        border-radius: 12px;
        background: var(--dcc-dark-green);
        color: #fff;
        box-shadow: 0 8px 20px rgba(7, 59, 29, 0.16);
    }

    .page-heading h1 {
        margin: 0;
        color: #173425;
        font-size: 24px;
        font-weight: 750;
        letter-spacing: -0.02em;
    }

    .page-heading p {
        margin: 3px 0 0;
        color: #718078;
        font-size: 13px;
    }

    .document-status {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 10px;
        border: 1px solid #dfe6e1;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.86);
        color: #587064;
        font-size: 12px;
        font-weight: 700;
    }

    .document-status::before {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #55a56a;
        content: "";
    }

    .borrower-workspace {
        width: 100%;
        min-height: calc(100vh - 160px);
        margin: 0 auto;
        padding: 18px 24px 24px;
        border: 1px solid var(--surface-border);
        border-radius: 18px;
        background: rgba(255, 255, 255, 0.92);
        box-shadow: 0 16px 40px rgba(37, 61, 48, 0.07);
        box-sizing: border-box;
    }

    .form-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin: 0 0 14px;
    }

    .toolbar-label {
        color: #718078;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
    }

    .toolbar-actions {
        display: flex;
        gap: 8px;
    }

    .form-toolbar button {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        border: 1px solid transparent;
        border-radius: 9px;
        padding: 9px 14px;
        background: #fff;
        color: #31483b;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 2px 8px rgba(31, 55, 43, 0.07);
        transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
    }

    .form-toolbar button:hover {
        transform: translateY(-1px);
        border-color: #d5dfd8;
        box-shadow: 0 6px 14px rgba(31, 55, 43, 0.11);
    }

    .add-item-button {
        border-color: #d4e5d7 !important;
        background: #eef7f0 !important;
        color: #176b3a !important;
    }

    .remove-item-button {
        border-color: #e1e5e2 !important;
    }

    .print-button {
        border-color: #073b1d !important;
        background: #073b1d !important;
        color: #fff !important;
    }

    .save-button {
        border-color: #176b3a !important;
        background: #176b3a !important;
        color: #fff !important;
    }

    .borrower-sheet {
        width: 100%;
        max-width: none;
        margin: 0 auto;
        border: 0;
        border-radius: 0;
        background: #fff;
        box-shadow: none;
        overflow: hidden;
    }

    .print-copies {
        display: none;
    }

    .borrower-sheet .letterhead,
    .borrower-sheet .contact-bar,
    .borrower-sheet .form-heading,
    .borrower-sheet .form-subtitle {
        display: none;
    }

    .letterhead {
        display: grid;
        grid-template-columns: 150px minmax(0, 1fr) 120px;
        align-items: center;
        gap: 12px;
        padding: 14px 18px 10px;
        text-align: center;
    }

    .letterhead-brand {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
    }

    .letterhead-logo {
        width: 86px;
        height: 75px;
        object-fit: contain;
    }

    .accreditation {
        margin-top: 2px;
        color: #8dbb8f;
        font-size: 10px;
        font-weight: 700;
    }

    .letterhead-title h1 {
        margin: 0;
        color: var(--dcc-green-text);
        font-size: clamp(20px, 3vw, 34px);
        font-weight: 700;
        letter-spacing: 0.4px;
        line-height: 1;
        text-transform: uppercase;
    }

    .letterhead-title h2 {
        margin: 4px 0 2px;
        color: var(--dcc-green-text);
        font-size: clamp(14px, 1.8vw, 20px);
        font-weight: 700;
        line-height: 1.1;
        text-transform: uppercase;
    }

    .letterhead-title p {
        margin: 0;
        color: #80b985;
        font-size: 14px;
    }

    .document-control {
        justify-self: end;
        width: 98px;
        padding: 7px 4px;
        border: 1px solid #222;
        font-size: 11px;
        line-height: 1.55;
    }

    .contact-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        min-height: 28px;
        margin: 0 14px;
        padding: 6px 14px;
        background: var(--dcc-green);
        color: #fff;
        font-size: 11px;
        font-weight: 600;
    }

    .contact-bar span {
        white-space: nowrap;
    }

    .borrower-content {
        padding: 0;
    }

    .form-heading {
        margin: 14px 0 2px;
        text-align: center;
        font-size: 18px;
        font-weight: 700;
    }

    .form-subtitle {
        margin: 0 0 3px;
        text-align: center;
        font-size: 14px;
        font-style: italic;
    }

    .borrower-fields {
        display: grid;
        grid-template-columns: 1.25fr 0.9fr;
        column-gap: 16px;
        row-gap: 12px;
        margin: 0 0 22px;
    }

    .field-row {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        min-width: 0;
        gap: 6px;
        font-size: 12px;
        line-height: 1.35;
    }

    .field-row label {
        flex: 0 0 auto;
        color: #607067;
        font-size: 12px;
        font-weight: 750;
        white-space: nowrap;
    }

    .field-row input {
        width: 100%;
        min-width: 0;
        height: 42px;
        padding: 9px 11px;
        border: 1px solid #dfe6e1;
        border-radius: 8px;
        outline: 0;
        background: #fafcfb;
        color: #173425;
        font: 13px Arial, Helvetica, sans-serif;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
    }

    .field-row input[type="date"]:not(.has-date)::-webkit-datetime-edit {
        color: transparent;
    }

    .field-row input:focus {
        border-color: #80bf83;
        background: #fff;
        box-shadow: 0 0 0 3px rgba(128, 191, 131, 0.14);
    }

    .field-purpose {
        grid-column: 1 / -1;
    }

    .borrower-items {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        font-size: 13px;
        overflow: hidden;
        border: 1px solid #dfe6e1;
        border-radius: 10px;
        background: #fff;
    }

    .borrower-items th,
    .borrower-items td {
        border-right: 1px solid #e7ece9;
        border-bottom: 1px solid #e7ece9;
    }

    .borrower-items th {
        height: 44px;
        padding: 8px 10px;
        border-right: 1px solid rgba(255, 255, 255, 0.16);
        border-bottom: 1px solid #073b1d;
        background: linear-gradient(135deg, #073b1d 0%, #0a4f27 100%);
        color: #fff;
        font-size: 12px;
        font-weight: 750;
        text-align: center;
    }

    .borrower-items td {
        height: 46px;
        padding: 4px 6px;
        background: #fff;
    }

    .borrower-items tbody tr:last-child td {
        border-bottom: 0;
    }

    .borrower-items th:last-child,
    .borrower-items td:last-child {
        border-right: 0;
    }

    .borrower-items input {
        display: block;
        width: 100%;
        height: 36px;
        padding: 7px 8px;
        border: 1px solid transparent;
        border-radius: 6px;
        outline: 0;
        background: transparent;
        color: #173425;
        font: 13px Arial, Helvetica, sans-serif;
    }

    .borrower-items input:focus {
        border-color: #80bf83;
        background: #f7fbf8;
        box-shadow: 0 0 0 3px rgba(128, 191, 131, 0.1);
    }

    .quantity-cell input {
        text-align: center;
    }

    .replacement-note {
        margin: 18px 0;
        text-align: center;
        color: #5d6d64;
        font-size: 12px;
        line-height: 1.45;
    }

    .replacement-note strong {
        color: #f00;
    }

    .signature-section {
        display: grid;
        grid-template-columns: 1fr 1fr 2.2fr 1.45fr;
        gap: 12px;
        align-items: start;
        padding-top: 16px;
        border-top: 1px solid #edf0ee;
    }

    .signature-block {
        min-width: 0;
        text-align: center;
    }

    .signature-title {
        min-height: 28px;
        margin-bottom: 8px;
        font-size: 12px;
        font-style: italic;
        font-weight: 700;
        text-align: left;
    }

    .signature-line {
        height: 16px;
        margin: 0 0 3px;
        border-bottom: 1px solid #111;
    }

    .signature-role {
        font-size: 12px;
        line-height: 1.2;
    }

    .signature-person {
        display: block;
        text-align: center;
        font-size: 11px;
        line-height: 1.1;
    }

    .signature-person:empty {
        display: none;
    }

    .recommendation-signers {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }

    .recommendation-signer {
        min-width: 0;
    }

    .recommendation-signer .signature-title {
        min-height: 32px;
        margin-bottom: 6px;
        font-size: 10px;
        text-align: center;
    }

    @media (max-width: 1100px) {
        .main-content {
            margin-left: 0;
            padding: 16px;
        }

        .borrower-page-header,
        .borrower-workspace {
            max-width: 100%;
        }

        .letterhead {
            grid-template-columns: 100px minmax(0, 1fr) 100px;
            gap: 8px;
            padding-right: 10px;
            padding-left: 10px;
        }

        .letterhead-logo {
            width: 72px;
            height: 66px;
        }

        .contact-bar {
            flex-wrap: wrap;
            justify-content: center;
        }

        .borrower-content {
            padding-right: 24px;
            padding-left: 24px;
        }
    }

    @media (max-width: 650px) {
        .main-content {
            padding: 12px 8px;
        }

        .borrower-page-header {
            align-items: center;
        }

        .page-heading-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
        }

        .page-heading h1 {
            font-size: 20px;
        }

        .page-heading p {
            max-width: 210px;
        }

        .document-status {
            display: none;
        }

        .borrower-workspace {
            padding: 10px 8px 12px;
            border-radius: 12px;
        }

        .form-toolbar {
            flex-wrap: wrap;
        }

        .toolbar-label {
            width: 100%;
        }

        .toolbar-actions {
            width: 100%;
        }

        .toolbar-actions button {
            flex: 1;
            justify-content: center;
            padding: 9px 8px;
            font-size: 12px;
        }

        .letterhead {
            grid-template-columns: 68px minmax(0, 1fr) 72px;
            gap: 5px;
        }

        .letterhead-logo {
            width: 58px;
            height: 54px;
        }

        .accreditation {
            font-size: 7px;
        }

        .document-control {
            width: 72px;
            padding: 4px 2px;
            font-size: 9px;
        }

        .letterhead-title p {
            font-size: 10px;
        }

        .contact-bar {
            align-items: flex-start;
            flex-direction: column;
            gap: 4px;
            font-size: 9px;
        }

        .contact-bar span {
            white-space: normal;
        }

        .borrower-content {
            padding: 8px 12px 18px;
        }

        .borrower-fields {
            grid-template-columns: 1fr;
            gap: 6px;
        }

        .field-purpose {
            grid-column: auto;
        }

        .borrower-items {
            font-size: 11px;
        }

        .borrower-items th {
            font-size: 11px;
        }

        .signature-section {
            grid-template-columns: 1fr 1fr;
            row-gap: 16px;
        }

        .recommendation-block {
            grid-column: 1 / -1;
        }
    }

    @media print {
        @page {
            size: A4 portrait;
            margin: 6mm;
        }

        html,
        body {
            width: 100%;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
            color: #111 !important;
            font-family: Arial, Helvetica, sans-serif !important;
            font-size: 9pt !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .sidebar,
        .mobile-sidebar-toggle,
        .mobile-sidebar-backdrop,
        .mobile-sidebar-drawer,
        .main-content {
            display: none !important;
        }

        .print-copies {
            display: grid !important;
            width: 198mm !important;
            height: 284mm !important;
            margin: 0 auto !important;
            grid-template-rows: repeat(2, minmax(0, 1fr)) !important;
            box-sizing: border-box !important;
        }

        .borrower-sheet.print-copy {
            display: block !important;
            width: 100% !important;
            height: 142mm !important;
            max-width: none !important;
            min-height: 0 !important;
            margin: 0 !important;
            padding: 0 0.5mm !important;
            overflow: hidden !important;
            box-sizing: border-box !important;
            border: 0 !important;
            border-radius: 0 !important;
            background: #fff !important;
            box-shadow: none !important;
            break-inside: avoid !important;
            page-break-inside: avoid !important;
        }

        .borrower-sheet.print-copy .letterhead {
            display: grid !important;
        }

        .borrower-sheet.print-copy .contact-bar {
            display: flex !important;
        }

        .borrower-sheet.print-copy .form-heading,
        .borrower-sheet.print-copy .form-subtitle {
            display: block !important;
        }

        .borrower-sheet.print-copy:first-child {
            border-bottom: 0.3mm dashed #555 !important;
            padding-bottom: 1mm !important;
        }

        .borrower-sheet.print-copy:last-child {
            padding-top: 1mm !important;
        }

        .letterhead {
            grid-template-columns: 23mm minmax(0, 1fr) 24mm !important;
            gap: 1mm !important;
            padding: 0.7mm 0 !important;
        }

        .letterhead-logo {
            width: 18mm !important;
            height: 15mm !important;
        }

        .accreditation {
            margin-top: 0.3mm !important;
            font-size: 4.5pt !important;
        }

        .letterhead-title h1 {
            font-size: 16pt !important;
            line-height: 1 !important;
        }

        .letterhead-title h2 {
            margin: 0.7mm 0 0.3mm !important;
            font-size: 9pt !important;
        }

        .letterhead-title p {
            font-size: 7pt !important;
        }

        .document-control {
            width: 22mm !important;
            padding: 0.8mm 0.5mm !important;
            font-size: 5.5pt !important;
            line-height: 1.3 !important;
        }

        .contact-bar {
            min-height: 4.5mm !important;
            margin: 0 !important;
            padding: 1mm 1.5mm !important;
            gap: 1mm !important;
            font-size: 6pt !important;
        }

        .borrower-content {
            padding: 1mm 4mm 0 !important;
        }

        .form-heading {
            margin: 5mm 0 0.5mm !important;
            font-size: 11pt !important;
            line-height: 1.1 !important;
        }

        .form-subtitle {
            margin: 0 0 0.8mm !important;
            font-size: 7.5pt !important;
        }

        .borrower-fields {
            grid-template-columns: 1.25fr 0.9fr !important;
            column-gap: 7mm !important;
            row-gap: 0 !important;
            margin: 0 0 1.5mm !important;
        }

        .field-row {
            flex-direction: row !important;
            align-items: baseline !important;
            gap: 0.7mm !important;
            font-size: 8pt !important;
            line-height: 1.3 !important;
        }

        .field-row label {
            color: #111 !important;
            font-size: 8pt !important;
            font-weight: 600 !important;
        }

        .field-row input {
            height: 4.5mm !important;
            min-height: 4.5mm !important;
            padding: 0 0.5mm !important;
            border: 0 !important;
            border-top: 0 !important;
            border-right: 0 !important;
            border-left: 0 !important;
            border-bottom: 0.25mm solid #111 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            background: transparent !important;
            color: #111 !important;
            font-size: 8pt !important;
            appearance: none !important;
            -webkit-appearance: none !important;
        }

        .field-row input::placeholder,
        .borrower-items input::placeholder {
            color: transparent !important;
        }

        .borrower-sheet.print-copy .field-row input[type="date"]::-webkit-calendar-picker-indicator {
            display: none !important;
            -webkit-appearance: none !important;
        }

        .borrower-items {
            border: 0 !important;
            border-collapse: collapse !important;
            border-radius: 0 !important;
            font-size: 8pt !important;
        }

        .borrower-items th,
        .borrower-items td {
            border: 0.2mm solid #111 !important;
            border-right: 0.2mm solid #111 !important;
            border-bottom: 0.2mm solid #111 !important;
            background: #fff !important;
            color: #111 !important;
        }

        .borrower-items th {
            height: 5.5mm !important;
            padding: 0.3mm 0.5mm !important;
            font-size: 8pt !important;
        }

        .borrower-items td {
            height: 5.5mm !important;
            padding: 0 !important;
        }

        .borrower-items input {
            height: 5.2mm !important;
            padding: 0 0.5mm !important;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            font-size: 8pt !important;
        }

        .replacement-note {
            margin: 2mm 0 4mm !important;
            font-size: 8pt !important;
            line-height: 1.2 !important;
        }

        .signature-section {
            grid-template-columns: 1fr 1fr 2.2fr 1.45fr !important;
            gap: 2.5mm !important;
            margin-top: 0 !important;
            padding-top: 0 !important;
            border-top: 0 !important;
            overflow: visible !important;
        }

        .signature-title {
            min-height: 4mm !important;
            margin: 0 0 1mm !important;
            font-size: 7.5pt !important;
        }

        .signature-person {
            margin: 0 0 0.3mm !important;
            font-size: 6.5pt !important;
            line-height: 1.1 !important;
        }

        .signature-line {
            height: 3.5mm !important;
            margin-bottom: 0.7mm !important;
            border-bottom: 0.2mm solid #111 !important;
        }

        .signature-role {
            display: block !important;
            color: #111 !important;
            font-size: 6.5pt !important;
            line-height: 1.2 !important;
            white-space: normal !important;
        }

        .recommendation-signers {
            gap: 2mm !important;
        }

        .recommendation-signer .signature-title {
            min-height: 5mm !important;
            margin: 0 0 0.5mm !important;
            font-size: 6pt !important;
            line-height: 1.05 !important;
            text-align: center !important;
        }

        .item-row,
        .print-padding-row {
            break-inside: avoid !important;
            page-break-inside: avoid !important;
        }
    }
</style>

<?php include '../includes/sidebar.php'; ?>

<main class="main-content">
    <header class="borrower-page-header">
        <div class="page-heading">
            <span class="page-heading-icon" aria-hidden="true"><i class="fas fa-file-signature"></i></span>
            <div>
                <h1>Borrower Form</h1>
                <p>Create and print a property borrowing record</p>
            </div>
        </div>
    </header>

    <?php if ($save_error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($save_error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="borrower-workspace">
        <div class="form-toolbar" aria-label="Borrower form actions">
            <span class="toolbar-label">Borrower document</span>
            <div class="toolbar-actions">
                <button type="submit" class="save-button" form="borrowerForm" name="save_borrower" value="1">
                    <i class="fas fa-save" aria-hidden="true"></i> Save
                </button>
                <button type="button" class="add-item-button" onclick="addItemRow()">
                    <i class="fas fa-plus" aria-hidden="true"></i> Add Item
                </button>
                <button type="button" class="remove-item-button" onclick="removeItemRow()">
                    <i class="fas fa-minus" aria-hidden="true"></i> Remove Item
                </button>
                <button type="button" class="print-button" onclick="printBorrowerForm()">
                    <i class="fas fa-print" aria-hidden="true"></i> Print
                </button>
            </div>
        </div>

        <section class="borrower-sheet" aria-label="Borrower's form">
        <header class="letterhead">
            <div class="letterhead-brand">
                <img class="letterhead-logo" src="<?= htmlspecialchars($school_logo, ENT_QUOTES, 'UTF-8') ?>" alt="Davao Central College seal">
                <span class="accreditation">ACSCU-ACI ACCREDITED</span>
            </div>
            <div class="letterhead-title">
                <h1><?= htmlspecialchars($school_name, ENT_QUOTES, 'UTF-8') ?></h1>
                <h2>Property Custodian</h2>
                <p><?= htmlspecialchars($school_address, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="document-control">
                <div>PC-001</div>
                <div>Revision: 4</div>
                <div>Date Revised:</div>
                <div>July 2025</div>
            </div>
        </header>

        <div class="contact-bar">
            <span>• Office Email: dccpropertycustodians@gmail.com</span>
            <span>• Email Address: <?= htmlspecialchars($school_email, ENT_QUOTES, 'UTF-8') ?></span>
            <span>• Website: <?= htmlspecialchars($school_website, ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <div class="borrower-content">
            <h2 class="form-heading">BORROWER’S FORM</h2>
            <p class="form-subtitle">(This form is used to borrow items/materials.)</p>

            <form id="borrowerForm" method="post" action="../actions/add_borrower.php" autocomplete="off">
                <div class="borrower-fields">
                    <div class="field-row">
                        <label for="borrowerName">Borrower’s Name:</label>
                        <input id="borrowerName" name="borrower_name" type="text" maxlength="255" value="<?= htmlspecialchars($form_values['borrower_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                    <div class="field-row">
                        <label for="dateBorrowed">Date Borrowed:</label>
                        <input id="dateBorrowed" name="date_borrowed" type="date" value="<?= htmlspecialchars($form_values['date_borrowed'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                    <div class="field-row">
                        <label for="departmentUnit">Department/Unit:</label>
                        <input id="departmentUnit" name="department_unit" type="text" maxlength="255" value="<?= htmlspecialchars($form_values['department_unit'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="field-row">
                        <label for="expectedReturn">Expected Date of Return:</label>
                        <input id="expectedReturn" name="expected_return" type="date" value="<?= htmlspecialchars($form_values['expected_return'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="field-row field-purpose">
                        <label for="purpose">Purpose:</label>
                        <input id="purpose" name="purpose" type="text" maxlength="255" value="<?= htmlspecialchars($form_values['purpose'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>

                <table class="borrower-items">
                    <colgroup>
                        <col style="width: 31%">
                        <col style="width: 11%">
                        <col style="width: 42%">
                        <col style="width: 16%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Item/Material</th>
                            <th scope="col">Quantity</th>
                            <th scope="col">Specific Description</th>
                            <th scope="col">Remarks</th>
                        </tr>
                    </thead>
                    <tbody id="borrowerItems">
                        <?php foreach ($form_items as $row => $item): ?>
                            <tr class="item-row">
                                <td><input type="text" maxlength="255" name="items[<?= $row ?>][material]" aria-label="Item or material" value="<?= htmlspecialchars($item['material'], ENT_QUOTES, 'UTF-8') ?>"></td>
                                <td class="quantity-cell"><input type="number" min="1" name="items[<?= $row ?>][quantity]" aria-label="Quantity" value="<?= htmlspecialchars($item['quantity'], ENT_QUOTES, 'UTF-8') ?>"></td>
                                <td><input type="text" maxlength="255" name="items[<?= $row ?>][description]" aria-label="Specific description" value="<?= htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8') ?>"></td>
                                <td><input type="text" maxlength="255" name="items[<?= $row ?>][remarks]" aria-label="Remarks" value="<?= htmlspecialchars($item['remarks'], ENT_QUOTES, 'UTF-8') ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <p class="replacement-note">
                    <strong>NOTE:</strong> Lost/Damage item/materials should be replaced immediately based on computation by<br>
                    Purchasing Officer and Finance Officer.
                </p>

                <section class="signature-section" aria-label="Approval signatures">
                    <div class="signature-block">
                        <div class="signature-title">Prepared by:</div>
                        <span class="signature-person" id="preparedByName"></span>
                        <div class="signature-line"></div>
                        <div class="signature-role">Borrower</div>
                    </div>
                    <div class="signature-block">
                        <div class="signature-title">Noted by:</div>
                        <div class="signature-line"></div>
                        <div class="signature-role">Immediate Head</div>
                    </div>
                    <div class="signature-block recommendation-block">
                        <div class="recommendation-signers">
                            <div class="recommendation-signer">
                                <div class="signature-title">Recommending Approval by:</div>
                                <div class="signature-line"></div>
                                <div class="signature-role">General Service Head</div>
                            </div>
                            <div class="recommendation-signer">
                                <div class="signature-title">Recommending Approval by:</div>
                                <div class="signature-line"></div>
                                <div class="signature-role">Property Custodian</div>
                            </div>
                        </div>
                    </div>
                    <div class="signature-block">
                        <div class="signature-title">Approved by:</div>
                        <div class="signature-line"></div>
                        <div class="signature-role">VP for Finance and Administration</div>
                    </div>
                </section>
            </form>
        </div>
        </section>
    </div>
</main>

<div id="printCopies" class="print-copies" aria-hidden="true"></div>

<script>
    let nextItemIndex = <?= count($form_items) ?>;
    let printPaddingRows = [];
    const printCopies = document.getElementById('printCopies');
    const borrowerNameInput = document.getElementById('borrowerName');
    const preparedByName = document.getElementById('preparedByName');
    const dateInputs = document.querySelectorAll('#borrowerForm input[type="date"]');

    function syncPreparedByName() {
        preparedByName.textContent = borrowerNameInput.value.trim();
    }

    function syncDateInput(input) {
        input.classList.toggle('has-date', input.value !== '');
    }

    dateInputs.forEach(function(input) {
        syncDateInput(input);
        input.addEventListener('input', function() {
            syncDateInput(input);
        });
        input.addEventListener('change', function() {
            syncDateInput(input);
        });
    });

    borrowerNameInput.addEventListener('input', syncPreparedByName);
    syncPreparedByName();

    function addItemRow() {
        const row = document.createElement('tr');
        row.className = 'item-row';
        row.innerHTML = `
            <td><input type="text" maxlength="255" name="items[${nextItemIndex}][material]" aria-label="Item or material"></td>
            <td class="quantity-cell"><input type="number" min="1" name="items[${nextItemIndex}][quantity]" aria-label="Quantity"></td>
            <td><input type="text" maxlength="255" name="items[${nextItemIndex}][description]" aria-label="Specific description"></td>
            <td><input type="text" maxlength="255" name="items[${nextItemIndex}][remarks]" aria-label="Remarks"></td>
        `;
        document.getElementById('borrowerItems').appendChild(row);
        nextItemIndex++;
    }

    function removeItemRow() {
        const rows = document.querySelectorAll('#borrowerItems .item-row');
        if (rows.length > 1) {
            rows[rows.length - 1].remove();
        }
    }

    function preparePrintCopies() {
        syncPreparedByName();

        if (printCopies.childElementCount > 0) {
            return;
        }

        const tbody = document.getElementById('borrowerItems');
        const rowCount = tbody.querySelectorAll('.item-row').length;
        const rowsToAdd = Math.max(0, 10 - rowCount);

        for (let i = 0; i < rowsToAdd; i++) {
            const row = document.createElement('tr');
            row.className = 'print-padding-row';
            for (let column = 0; column < 4; column++) {
                row.insertCell();
            }
            tbody.appendChild(row);
            printPaddingRows.push(row);
        }

        const source = document.querySelector('.borrower-sheet');
        const sourceInputs = source.querySelectorAll('input');

        for (let copyIndex = 0; copyIndex < 2; copyIndex++) {
            const copy = source.cloneNode(true);
            copy.classList.add('print-copy');
            copy.removeAttribute('aria-label');
            copy.querySelectorAll('[id]').forEach(function(element) {
                element.removeAttribute('id');
            });

            const copyInputs = copy.querySelectorAll('input');
            sourceInputs.forEach(function(input, index) {
                copyInputs[index].value = input.value;
                copyInputs[index].checked = input.checked;
                if (copyInputs[index].type === 'date') {
                    syncDateInput(copyInputs[index]);
                }
            });

            printCopies.appendChild(copy);
        }
    }

    function cleanupPrintCopies() {
        printPaddingRows.forEach(function(row) {
            row.remove();
        });
        printPaddingRows = [];
        printCopies.replaceChildren();
    }

    window.addEventListener('beforeprint', preparePrintCopies);
    window.addEventListener('afterprint', cleanupPrintCopies);

    function printBorrowerForm() {
        preparePrintCopies();

        window.print();
    }
</script>

<?php include '../includes/footer.php'; ?>
