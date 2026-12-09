<?php
$pageTitle = 'Borrowers';
include '../includes/auth.php';
include '../includes/db.php';

$user_type = $_SESSION['user_type'] ?? $_SESSION['user']['user_type'] ?? '';
$can_update_status = in_array(strtolower(trim($user_type)), ['admin', 'property custodian'], true);

$success_message = $_SESSION['success'] ?? '';
$error_message = $_SESSION['error'] ?? '';
unset($_SESSION['success']);
unset($_SESSION['error']);

$search_term = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$status_filter = isset($_GET['status']) && is_string($_GET['status'])
    ? strtolower($_GET['status'])
    : 'all';
if (!in_array($status_filter, ['all', 'borrowed', 'overdue', 'returned'], true)) {
    $status_filter = 'all';
}
$open_borrower_key = isset($_GET['open_borrower']) && is_string($_GET['open_borrower'])
    ? $_GET['open_borrower']
    : '';
$today = date('Y-m-d');

$borrowers_by_name = [];
$query = "
    SELECT
        bf.borrowers_form_id,
        bf.user_id,
        bf.deparment AS department,
        bf.purpose,
        bf.date AS date_borrowed,
        bf.date_returned,
        bf.Item_name AS item_name,
        bf.quantity,
        bf.specific_description,
        bf.remarks,
        bf.status AS record_status,
        bf.prepared_by AS borrower_name
    FROM borrowers_forms bf
    ORDER BY bf.date DESC, bf.borrowers_form_id DESC
";
$result = $conn->query($query);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $borrower_name = trim((string)($row['borrower_name'] ?? ''));
        if ($borrower_name === '') {
            $borrower_name = 'Borrower #' . $row['user_id'];
        }
        $row['record_status'] = strtolower((string)($row['record_status'] ?? 'borrowed')) === 'returned'
            ? 'Returned'
            : 'Borrowed';
        $row['status'] = $row['record_status'] === 'Returned'
            ? 'Returned'
            : (!empty($row['date_returned']) && $row['date_returned'] < $today ? 'Overdue' : 'Borrowed');

        if ($status_filter !== 'all' && strtolower($row['status']) !== $status_filter) {
            continue;
        }

        if ($search_term !== '') {
            $searchable_values = [
                $borrower_name,
                $row['department'],
                $row['purpose'],
                $row['date_borrowed'],
                $row['date_returned'],
                $row['item_name'],
                $row['quantity'],
                $row['specific_description'],
                $row['remarks'],
            ];
            $searchable_text = implode(' ', array_map('strval', $searchable_values));
            $search_position = function_exists('mb_stripos')
                ? mb_stripos($searchable_text, $search_term, 0, 'UTF-8')
                : stripos($searchable_text, $search_term);
            if ($search_position === false) {
                continue;
            }
        }

        $borrower_key = function_exists('mb_strtolower')
            ? mb_strtolower($borrower_name, 'UTF-8')
            : strtolower($borrower_name);

        if (!isset($borrowers_by_name[$borrower_key])) {
            $borrowers_by_name[$borrower_key] = [
                'name' => $borrower_name,
                'key' => $borrower_key,
                'items' => [],
            ];
        }
        $borrowers_by_name[$borrower_key]['items'][] = $row;
    }
    $result->free();
} else {
    error_log('Unable to load borrower records: ' . $conn->error);
}
$borrowers = array_values($borrowers_by_name);

include '../includes/header.php';
include '../includes/sidebar.php';

function borrowers_h($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<style>
    .borrowers-content {
        min-height: 100vh;
        margin-left: 280px;
        padding: 28px 32px 48px;
        background: #f4f6f5;
    }

    .borrowers-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 22px;
    }

    .borrowers-header h1 {
        margin: 0;
        color: #173425;
        font-size: 26px;
        font-weight: 750;
    }

    .borrowers-header p {
        margin: 5px 0 0;
        color: #718078;
    }

    .borrowers-card {
        overflow: hidden;
        border: 1px solid #e3e8e5;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 12px 30px rgba(37, 61, 48, 0.06);
    }

    .borrower-items-wrap {
        overflow-x: auto;
    }

    .borrower-list {
        padding: 0;
    }

    .borrower-entry + .borrower-entry {
        border-top: 1px solid #edf0ee;
    }

    .borrower-entry summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 17px 20px;
        color: #173425;
        cursor: pointer;
        list-style: none;
    }

    .borrower-entry summary::-webkit-details-marker {
        display: none;
    }

    .borrower-entry summary:focus-visible {
        outline: 3px solid rgba(23, 107, 58, 0.3);
        outline-offset: -3px;
    }

    .borrower-name {
        font-weight: 700;
    }

    .borrower-entry summary i {
        color: #718078;
        transition: transform 0.15s ease;
    }

    .borrower-entry[open] summary i {
        transform: rotate(180deg);
    }

    .borrower-details {
        padding: 0 16px 16px;
    }

    .borrower-items-wrap {
        overflow-x: auto;
    }

    .borrower-items-table {
        width: 100%;
        margin: 0;
        border-collapse: collapse;
    }

    .borrower-items-table th,
    .borrower-items-table td {
        padding: 11px 13px;
        border-bottom: 1px solid #edf0ee;
        text-align: left;
        vertical-align: top;
    }

    .borrower-items-table th {
        background: #f7faf8;
        color: #52665a;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .borrower-items-table td {
        color: #33463a;
        font-size: 14px;
    }

    .borrower-items-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .borrowers-filters {
        display: flex;
        align-items: flex-end;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 16px;
        padding: 16px;
        border: 1px solid #e3e8e5;
        border-radius: 12px;
        background: #fff;
    }

    .borrowers-filter-field {
        display: flex;
        flex: 1 1 220px;
        flex-direction: column;
        gap: 6px;
    }

    .borrowers-filter-field label {
        color: #52665a;
        font-size: 13px;
        font-weight: 700;
    }

    .borrowers-filter-field input,
    .borrowers-filter-field select {
        min-height: 40px;
        padding: 8px 10px;
        border: 1px solid #d5dfd8;
        border-radius: 8px;
        background: #fff;
        color: #33463a;
    }

    .borrowers-filter-actions {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .borrower-status {
        display: inline-block;
        padding: 4px 9px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }

    .borrower-status-borrowed {
        background: #e8f5eb;
        color: #176b3a;
    }

    .borrower-status-overdue {
        background: #fdecec;
        color: #a52a2a;
    }

    .borrower-status-returned {
        background: #e8eefc;
        color: #3453a3;
    }

    .borrower-status-edit-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-top: 7px;
        padding: 5px 9px;
        border: 1px solid #d5dfd8;
        border-radius: 7px;
        color: #52665a;
        cursor: pointer;
        font-size: 12px;
        font-weight: 700;
        background: #fff;
        transition: background 0.15s ease, border-color 0.15s ease;
    }

    .borrower-status-edit-btn:hover {
        border-color: #9ab8a3;
        background: #f4f8f5;
    }

    .borrower-status-modal .modal-content {
        overflow: hidden;
        border: 1px solid #e3e8e5;
        border-radius: 16px;
        box-shadow: 0 24px 70px rgba(20, 45, 30, 0.22);
    }

    .borrower-status-modal .modal-header {
        align-items: flex-start;
        border-bottom: 1px solid #edf0ee;
        padding: 20px 22px 16px;
    }

    .borrower-status-modal .modal-title {
        color: #173425;
        font-size: 18px;
        font-weight: 750;
    }

    .borrower-status-modal .modal-item-name {
        margin: 4px 0 0;
        color: #718078;
        font-size: 13px;
    }

    .borrower-status-modal .modal-body {
        padding: 20px 22px;
    }

    .borrower-status-modal .form-label {
        color: #52665a;
        font-size: 13px;
        font-weight: 700;
    }

    .borrower-status-modal .form-select {
        min-height: 44px;
        border: 1px solid #d5dfd8;
        border-radius: 9px;
    }

    .borrower-status-modal .modal-footer {
        border-top: 1px solid #edf0ee;
        padding: 14px 22px;
    }

    .borrowers-empty {
        padding: 38px 18px;
        color: #718078;
        text-align: center;
    }

    @media (max-width: 767px) {
        .borrowers-content {
            margin-left: 0;
            padding: 72px 16px 28px;
        }

        .borrowers-header {
            align-items: flex-start;
            flex-direction: column;
        }
    }
</style>

<main class="borrowers-content">
    <header class="borrowers-header">
        <div>
            <h1>Borrowers</h1>
            <p>View borrowers and the items they have borrowed.</p>
        </div>
        <a class="btn btn-success" href="borrowers_forms.php">
            <i class="fas fa-plus" aria-hidden="true"></i>
            Add Another Borrower
        </a>
    </header>

    <?php if ($success_message !== ''): ?>
        <div class="alert alert-success" role="status"><?= borrowers_h($success_message) ?></div>
    <?php endif; ?>
    <?php if ($error_message !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= borrowers_h($error_message) ?></div>
    <?php endif; ?>

    <form class="borrowers-filters" method="get" action="borrowers.php">
        <div class="borrowers-filter-field">
            <label for="borrowerSearch">Search borrowers or items</label>
            <input
                id="borrowerSearch"
                name="search"
                type="search"
                value="<?= borrowers_h($search_term) ?>"
                placeholder="Name, item, description..."
            >
        </div>
        <div class="borrowers-filter-field">
            <label for="borrowerStatus">Filter by status</label>
            <select id="borrowerStatus" name="status">
                <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All statuses</option>
                <option value="borrowed" <?= $status_filter === 'borrowed' ? 'selected' : '' ?>>Borrowed</option>
                <option value="overdue" <?= $status_filter === 'overdue' ? 'selected' : '' ?>>Overdue</option>
                <option value="returned" <?= $status_filter === 'returned' ? 'selected' : '' ?>>Returned</option>
            </select>
        </div>
        <div class="borrowers-filter-actions">
            <button type="submit" class="btn btn-success">
                <i class="fas fa-search" aria-hidden="true"></i> Search
            </button>
            <a class="btn btn-outline-secondary" href="borrowers.php">Clear</a>
        </div>
    </form>

    <section class="borrowers-card" aria-label="Borrower records">
        <?php if ($result === false): ?>
            <div class="alert alert-danger m-3" role="alert">
                Borrower records could not be loaded. Please try again later.
            </div>
        <?php elseif (empty($borrowers)): ?>
            <div class="borrowers-empty">
                <?= ($search_term !== '' || $status_filter !== 'all')
                    ? 'No borrower records match your search and status filter.'
                    : 'No borrower records have been added yet.' ?>
            </div>
        <?php else: ?>
            <div class="borrower-list">
                <?php foreach ($borrowers as $borrower): ?>
                    <details class="borrower-entry" <?= $open_borrower_key === $borrower['key'] ? 'open' : '' ?>>
                        <summary>
                            <span class="borrower-name"><?= borrowers_h($borrower['name']) ?></span>
                            <i class="fas fa-chevron-down" aria-hidden="true"></i>
                        </summary>
                        <div class="borrower-details">
                            <div class="borrower-items-wrap">
                                <table class="borrower-items-table">
                                    <thead>
                                        <tr>
                                            <th>Item/Material</th>
                                            <th>Quantity</th>
                                            <th>Description</th>
                                            <th>Remarks</th>
                                            <th>Date Borrowed</th>
                                            <th>Expected Return</th>
                                            <th>Status</th>
                                            <?php if ($can_update_status): ?>
                                                <th>Action</th>
                                            <?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($borrower['items'] as $item): ?>
                                            <tr>
                                                <td><?= borrowers_h($item['item_name']) ?></td>
                                                <td><?= borrowers_h($item['quantity']) ?></td>
                                                <td><?= borrowers_h($item['specific_description']) ?></td>
                                                <td><?= borrowers_h($item['remarks']) ?></td>
                                                <td><?= borrowers_h($item['date_borrowed']) ?></td>
                                                <td><?= borrowers_h($item['date_returned']) ?></td>
                                                <td>
                                                    <span class="borrower-status <?= $item['status'] === 'Overdue' ? 'borrower-status-overdue' : ($item['status'] === 'Returned' ? 'borrower-status-returned' : 'borrower-status-borrowed') ?>">
                                                        <?= borrowers_h($item['status']) ?>
                                                    </span>
                                                </td>
                                                <?php if ($can_update_status): ?>
                                                    <td>
                                                        <button
                                                            type="button"
                                                            class="borrower-status-edit-btn"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#borrowerStatusModal"
                                                            data-record-id="<?= (int)$item['borrowers_form_id'] ?>"
                                                            data-item-name="<?= borrowers_h($item['item_name']) ?>"
                                                            data-current-status="<?= borrowers_h($item['record_status']) ?>"
                                                            data-borrower-key="<?= borrowers_h($borrower['key']) ?>"
                                                        >
                                                            <i class="fas fa-pen" aria-hidden="true"></i> Edit
                                                        </button>
                                                    </td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<?php if ($can_update_status): ?>
    <div class="modal fade" id="borrowerStatusModal" tabindex="-1" aria-labelledby="borrowerStatusModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content borrower-status-modal">
                <form method="post" action="../actions/update_borrower_status.php">
                    <div class="modal-header">
                        <div>
                            <h2 class="modal-title" id="borrowerStatusModalTitle">Update Borrower Status</h2>
                            <p class="modal-item-name" id="borrowerStatusItemName"></p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="borrowers_form_id" id="borrowersFormId">
                        <input type="hidden" name="return_search" value="<?= borrowers_h($search_term) ?>">
                        <input type="hidden" name="return_borrower_key" id="returnBorrowerKey">
                        <label class="form-label" for="borrowerStatusSelect">Status</label>
                        <select class="form-select" name="borrower_status" id="borrowerStatusSelect" required>
                            <option value="Borrowed">Borrowed</option>
                            <option value="Returned">Returned</option>
                        </select>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success" name="update_borrower_status" value="1">
                            <i class="fas fa-save" aria-hidden="true"></i> Save Status
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var statusModal = document.getElementById('borrowerStatusModal');
            statusModal.addEventListener('show.bs.modal', function (event) {
                var trigger = event.relatedTarget;
                if (!trigger) return;

                document.getElementById('borrowersFormId').value = trigger.getAttribute('data-record-id') || '';
                document.getElementById('borrowerStatusItemName').textContent = trigger.getAttribute('data-item-name') || '';
                document.getElementById('returnBorrowerKey').value = trigger.getAttribute('data-borrower-key') || '';
                document.getElementById('borrowerStatusSelect').value =
                    trigger.getAttribute('data-current-status') === 'Returned' ? 'Returned' : 'Borrowed';
            });
        });
    </script>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
