<?php
$pageTitle = 'DARTS';
include 'includes/auth.php';
// db.php provides $conn â€” required by the profile card query further down.
include 'includes/db.php';
include 'includes/header.php';

// CSRF token for the admin password prompt (verified by actions/verify_admin_password.php)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get user type from session and normalize it (remove spaces and hyphens, convert to lowercase)
$raw_user_type = $_SESSION['user_type'] ?? $_SESSION['user']['user_type'] ?? '';
$user_type = str_replace([' ', '-'], '', strtolower($raw_user_type));
$verify_user_accounts = isset($_GET['verify_user_accounts']) && $_GET['verify_user_accounts'] === '1';
$user_accounts_error = '';
if ($verify_user_accounts && isset($_SESSION['error'])) {
    $user_accounts_error = (string) $_SESSION['error'];
    unset($_SESSION['error']);
}

// Purchasing Officer/Staff stats
$po_stats = [];
if (in_array($user_type, ['purchasingofficer', 'purchasingstaff', 'purcashingstaff', 'purchsingstaff'])) {
    $r = $conn->query("SELECT COUNT(*) as total, COALESCE(SUM(total_amount),0) as sum FROM purchase_orders");
    $po_stats['total_po'] = $r ? (int)$r->fetch_assoc()['total'] : 0;
    $r = $conn->query("SELECT COUNT(*) as cnt FROM purchase_orders WHERE status = 'Draft'");
    $po_stats['draft'] = $r ? (int)$r->fetch_assoc()['cnt'] : 0;
    $r = $conn->query("SELECT COUNT(*) as cnt FROM purchase_orders WHERE status = 'Received'");
    $po_stats['received'] = $r ? (int)$r->fetch_assoc()['cnt'] : 0;
    $r = $conn->query("SELECT COUNT(*) as cnt FROM purchase_orders WHERE DATE(created_at) = CURDATE()");
    $po_stats['today'] = $r ? (int)$r->fetch_assoc()['cnt'] : 0;
    $r = $conn->query("SELECT COUNT(*) as cnt FROM offices WHERE status = 'Active'");
    $po_stats['offices'] = $r ? (int)$r->fetch_assoc()['cnt'] : 0;
}
?>
<?php include('./includes/navbar.php'); ?>

<style>
  :root {
    --primary-color: #073b1d;
    --primary-light: #0a4f28;
    --primary-dark: #052915;
    --accent-color: #28a745;
    --text-light: #ffffff;
    --text-dark: #333333;
    --card-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
    --card-hover-shadow: 0 12px 35px rgba(0, 0, 0, 0.15);
    --border-radius: 12px;
    --transition: all 0.3s ease;
  }

  body {
    background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-light) 100%);
    min-height: 100vh;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
  }

  .dashboard-container {
    padding: 1.5rem 0;
    margin-top: 65px;
  }

  .dashboard-header {
    text-align: center;
    margin-bottom: 2rem;
    color: var(--text-light);
  }

  .dashboard-header h1 {
    font-size: 1.75rem;
    font-weight: 700;
    margin-bottom: 0.25rem;
    text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
  }

  .dashboard-header p {
    font-size: 0.95rem;
    opacity: 0.9;
    max-width: 600px;
    margin: 0 auto;
  }

  .menu-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 1rem;
    max-width: 1300px;
    margin: 0 auto;
    padding: 0 1rem;
  }

  .admin-dashboard-search {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem;
    max-width: 1300px;
    margin: 0 auto 1.5rem;
    padding: 1rem 1.25rem;
    border: 1px solid rgba(255, 255, 255, 0.18);
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.12);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
    backdrop-filter: blur(10px);
  }

  .admin-dashboard-search-field {
    flex: 1;
    max-width: 620px;
  }

  .admin-dashboard-search-field label {
    display: block;
    margin-bottom: 0.45rem;
    color: #fff;
    font-size: 0.9rem;
    font-weight: 700;
  }

  .admin-dashboard-search-field input {
    width: 100%;
    min-height: 46px;
    padding: 0.7rem 0.9rem;
    border: 1px solid rgba(7, 59, 29, 0.15);
    border-radius: 10px;
    background: #fff;
    color: #25352b;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.08);
  }

  .admin-dashboard-search-field input:focus {
    border-color: #eaca26;
    outline: 3px solid rgba(234, 202, 38, 0.25);
  }

  .admin-dashboard-search-count {
    min-width: 110px;
    padding-bottom: 0.75rem;
    color: rgba(255, 255, 255, 0.85);
    font-size: 0.85rem;
    text-align: right;
  }

  .admin-dashboard-category {
    max-width: 1300px;
    margin: 0 auto 1.75rem;
  }

  .admin-dashboard-category[hidden] {
    display: none !important;
  }

  .admin-dashboard-category-heading {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    margin: 0 1rem 0.85rem;
    padding-bottom: 0.65rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.24);
    color: #fff;
    font-size: 1.15rem;
    font-weight: 700;
    letter-spacing: 0.01em;
  }

  .admin-dashboard-category-heading i {
    color: #eaca26;
    font-size: 1rem;
  }

  .admin-dashboard-category-count {
    margin-left: auto;
    color: rgba(255, 255, 255, 0.72);
    font-size: 0.78rem;
    font-weight: 500;
  }

  .admin-dashboard-empty {
    padding: 1.5rem;
    color: #fff;
    text-align: center;
  }

  .menu-card {
    background: rgba(255, 255, 255, 0.95);
    border-radius: var(--border-radius);
    padding: 1.25rem;
    box-shadow: var(--card-shadow);
    transition: var(--transition);
    border: none;
    position: relative;
    overflow: hidden;
    backdrop-filter: blur(10px);
  }

  .menu-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--accent-color), #17a2b8);
    transform: scaleX(0);
    transition: var(--transition);
  }

  .menu-card:hover {
    transform: translateY(-5px);
    box-shadow: var(--card-hover-shadow);
  }

  .menu-card:hover::before {
    transform: scaleX(1);
  }

  .menu-card .card-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 1rem;
    font-size: 1.4rem;
    color: white;
  }

  .menu-card .card-title {
    font-size: 1.15rem;
    font-weight: 600;
    margin-bottom: 0.5rem;
    color: var(--text-dark);
    line-height: 1.2;
  }

  .menu-card .card-description {
    color: #666;
    margin-bottom: 1.25rem;
    line-height: 1.5;
    font-size: 0.85rem;
  }

  .menu-card .card-button {
    background: #EACA26;
    color: black;
    border: none;
    padding: 0.5rem 1.25rem;
    border-radius: 20px;
    font-weight: 500;
    font-size: 0.85rem;
    text-decoration: none;
    display: inline-block;
    transition: var(--transition);
    box-shadow: 0 4px 10px rgba(7, 59, 29, 0.2);
  }

  .menu-card .card-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(7, 59, 29, 0.4);
    color: white;
    text-decoration: none;
  }

  /* Card color themes */
  .card-success .card-icon {
    background: linear-gradient(135deg, #28a745, #20c997);
  }

  .card-warning .card-icon {
    background: linear-gradient(135deg, #ffc107, #fd7e14);
  }

  .card-primary .card-icon {
    background: linear-gradient(135deg, #007bff, #6610f2);
  }

  .card-info .card-icon {
    background: linear-gradient(135deg, #17a2b8, #6f42c1);
  }

  .card-dark .card-icon {
    background: linear-gradient(135deg, #343a40, #495057);
  }

  .card-danger .card-icon {
    background: linear-gradient(135deg, #dc3545, #e83e8c);
  }

  /* Profile card â€” gold gradient accent */
  .card-profile {
    background: linear-gradient(135deg, rgba(255, 255, 255, .97) 0%, rgba(255, 251, 230, .97) 100%);
    border: 1px solid rgba(234, 202, 38, .25);
  }

  .card-profile .card-icon {
    background: linear-gradient(135deg, #EACA26, #f5a623);
    color: #073b1d;
    box-shadow: 0 4px 14px rgba(234, 202, 38, .45);
    position: relative;
  }

  .card-profile::before {
    background: linear-gradient(90deg, #EACA26, #f5a623) !important;
  }

  .card-profile .card-button {
    background: linear-gradient(135deg, #073b1d, #0a4f28);
    color: #EACA26;
    font-weight: 600;
    letter-spacing: .3px;
  }

  .card-profile .card-button:hover {
    color: #fff;
    box-shadow: 0 6px 20px rgba(7, 59, 29, .4);
  }

  /* Profile info pills inside the card */
  .profile-pill {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    background: rgba(7, 59, 29, .07);
    border: 1px solid rgba(7, 59, 29, .12);
    color: #073b1d;
    font-size: .78rem;
    font-weight: 600;
    padding: .25rem .7rem;
    border-radius: 100px;
    margin: .2rem .15rem 0;
  }

  /* Modal Styles */
  .modal-custom {
    display: none;
    position: fixed;
    z-index: 1050;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(0, 0, 0, 0.6);
    backdrop-filter: blur(5px);
  }

  .modal-content-custom {
    background: white;
    margin: 3% auto;
    padding: 1.5rem;
    border-radius: var(--border-radius);
    max-width: 450px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    border: none;
    position: relative;
  }

  .modal-content-custom h4 {
    color: var(--primary-color);
    font-weight: 600;
    margin-bottom: 0.75rem;
    font-size: 1.25rem;
  }

  .modal-content-custom .form-control {
    border: 2px solid #e9ecef;
    border-radius: 6px;
    padding: 0.6rem 0.8rem;
    font-size: 0.9rem;
    transition: var(--transition);
  }

  .modal-content-custom .form-control:focus {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 0.2rem rgba(7, 59, 29, 0.25);
  }

  .btn-primary-custom {
    background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
    border: none;
    border-radius: 25px;
    padding: 0.75rem 1.5rem;
    font-weight: 500;
    transition: var(--transition);
  }

  .btn-primary-custom:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(7, 59, 29, 0.4);
  }

  /* Request Type Modal Styles */
  .request-type-modal {
    max-width: 500px;
    padding: 1.5rem;
  }

  .request-type-icon {
    width: 60px;
    height: 60px;
    background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.5rem;
    margin: 0 auto 1rem;
  }

  .request-type-options {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
  }

  .request-option {
    display: flex;
    align-items: center;
    padding: 1rem;
    border: 2px solid #e9ecef;
    border-radius: 10px;
    cursor: pointer;
    transition: var(--transition);
    background: #f8f9fa;
    position: relative;
    overflow: hidden;
  }

  .request-option::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--accent-color), #17a2b8);
    transform: scaleX(0);
    transition: var(--transition);
  }

  .request-option:hover {
    border-color: var(--primary-color);
    background: white;
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(7, 59, 29, 0.15);
  }

  .request-option:hover::before {
    transform: scaleX(1);
  }

  .request-option:hover .option-icon {
    background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
    transform: scale(1.1);
  }

  .request-option:hover .option-arrow {
    color: var(--primary-color);
    transform: translateX(5px);
  }

  .option-icon {
    width: 45px;
    height: 45px;
    background: linear-gradient(135deg, #6c757d, #495057);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.2rem;
    margin-right: 0.75rem;
    transition: var(--transition);
    flex-shrink: 0;
  }

  .option-content {
    flex: 1;
  }

  .option-content h5 {
    color: var(--text-dark);
    font-weight: 600;
    margin-bottom: 0.5rem;
    font-size: 1.1rem;
  }

  .option-content p {
    color: #6c757d;
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.4;
  }

  .option-arrow {
    color: #6c757d;
    font-size: 1.2rem;
    transition: var(--transition);
  }

  .modal-footer-custom {
    text-align: center;
    padding-top: 1rem;
    border-top: 1px solid #e9ecef;
  }

  /* Responsive design for request type modal */
  @media (max-width: 768px) {
    .request-type-modal {
      margin: 10% auto;
      padding: 1.5rem;
    }

    .request-option {
      padding: 1rem;
    }

    .option-icon {
      width: 50px;
      height: 50px;
      font-size: 1.2rem;
    }

    .option-content h5 {
      font-size: 1rem;
    }

    .option-content p {
      font-size: 0.85rem;
    }
  }

  /* Responsive Design */
  @media (max-width: 768px) {
    .dashboard-header h1 {
      font-size: 2rem;
    }

    .menu-grid {
      grid-template-columns: 1fr;
      gap: 1rem;
      padding: 0 0.5rem;
    }

    .menu-card {
      padding: 1.5rem;
    }

    .menu-card .card-title {
      font-size: 1.2rem;
    }

    .admin-dashboard-search {
      align-items: stretch;
      flex-direction: column;
      margin: 0 0.5rem 1.25rem;
      padding: 1rem;
    }

    .admin-dashboard-search-count {
      padding: 0;
      text-align: left;
    }
  }

  /* â”€â”€ Card entrance: faster and subtler â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
     The delay is derived from a per-card --i custom property that the markup
     loop sets, so it scales to any number of cards. The previous version had
     nth-child rules for only 10 cards while the admin dashboard renders 23,
     which made cards 11+ animate first and the rest trickle in after them.

     --card-anim: [duration, easing, delay]  (shorthand for the animation property)
     --i: zero-based index assigned by the render loop below. */
  .menu-card {
    opacity: 0;
    animation: cardIn 0.28s cubic-bezier(.2, .7, .3, 1) both;
    animation-delay: calc(var(--i, 0) * 0.022s);
  }

  @keyframes cardIn {
    from {
      opacity: 0;
      transform: translateY(8px) scale(.985);
    }

    to {
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }

  /* Icon pops in just after its card, slightly behind it so it reads as one motion. */
  .menu-card .card-icon {
    animation: iconIn 0.3s cubic-bezier(.34, 1.4, .5, 1) both;
    animation-delay: calc(var(--i, 0) * 0.022s + 0.05s);
  }

  @keyframes iconIn {
    from {
      opacity: 0;
      transform: scale(.85);
    }

    to {
      opacity: 1;
      transform: scale(1);
    }
  }

  /* Hover lift â€” snappier than before, and it must not fight the entrance
     animation (which has finished by then and holds the final transform). */
  .menu-card:hover {
    transform: translateY(-3px);
  }

  .menu-card .card-button:hover {
    transform: translateY(-1px);
  }

  /* Respect users who ask the OS to reduce motion. */
  @media (prefers-reduced-motion: reduce) {

    .menu-card,
    .menu-card .card-icon {
      animation: none;
      opacity: 1;
      transform: none;
    }

    .menu-card {
      transition: none;
    }

    .modal-overlay,
    .modal-content {
      animation: none;
    }
  }

  /* Dark mode overrides specific to this dashboard */
  [data-bs-theme="dark"] body {
    background: linear-gradient(135deg, #121416 0%, #0d1113 100%);
  }

  [data-bs-theme="dark"] .menu-card {
    background: rgba(44, 48, 52, 0.95);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.4);
  }

  [data-bs-theme="dark"] .menu-card .card-title {
    color: var(--bs-body-color);
  }

  [data-bs-theme="dark"] .menu-card .card-description {
    color: var(--bs-secondary-color);
  }

  [data-bs-theme="dark"] .admin-dashboard-search {
    background: rgba(44, 48, 52, 0.9);
    border-color: #495057;
  }

  [data-bs-theme="dark"] .admin-dashboard-search-field label,
  [data-bs-theme="dark"] .admin-dashboard-search-count {
    color: #dee2e6;
  }

  [data-bs-theme="dark"] .modal-content-custom {
    background-color: #2c3034;
    color: #dee2e6;
    border: 1px solid #495057;
  }

  [data-bs-theme="dark"] .modal-content-custom h4 {
    color: #dee2e6;
  }

  /* Ensure muted text inside modal is readable in dark mode */
  [data-bs-theme="dark"] .modal-content-custom .text-muted {
    color: var(--bs-secondary-color) !important;
  }

  [data-bs-theme="dark"] .modal-content-custom .form-control {
    background-color: #2c3034;
    color: #dee2e6;
    border-color: #495057;
  }

  [data-bs-theme="dark"] .request-option {
    background: #2c3034;
    border-color: #495057;
  }

  [data-bs-theme="dark"] .request-option:hover {
    background: #3d4146;
    border-color: #80bdff;
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.4);
  }

  [data-bs-theme="dark"] .option-arrow {
    color: #adb5bd;
  }

  [data-bs-theme="dark"] .option-content p {
    color: #adb5bd;
  }

  /* Make request option titles readable in dark mode */
  [data-bs-theme="dark"] .option-content h5 {
    color: var(--bs-body-color);
  }

  .modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.4);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 9999;
    animation: fadeIn 0.5s ease-in-out;
  }

  .modal-content {
    background: #ffffff;
    padding: 30px 40px;
    border-radius: 12px;
    text-align: center;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2);
    position: relative;
    max-width: 400px;
    width: 90%;
    animation: slideUp 0.4s ease-out;
  }

  .modal-icon {
    font-size: 40px;
    color: #28a745;
    margin-bottom: 15px;
  }

  .modal-content h2 {
    margin: 0;
    font-size: 24px;
    color: #333;
  }

  .modal-content p {
    margin-top: 10px;
    font-size: 16px;
    color: #555;
  }

  .close-btn {
    position: absolute;
    top: 12px;
    right: 16px;
    font-size: 22px;
    color: #888;
    cursor: pointer;
  }

  @keyframes fadeIn {
    from {
      opacity: 0;
    }

    to {
      opacity: 1;
    }
  }

  @keyframes slideUp {
    from {
      transform: translateY(30px);
      opacity: 0;
    }

    to {
      transform: translateY(0);
      opacity: 1;
    }
  }
</style>

<div class="dashboard-container">
  <div class="dashboard-header">
    <h1>Welcome to DARTS</h1>
    <p>Manage your assets efficiently with our comprehensive tools</p>
  </div>

  <?php if (in_array($user_type, ['admin', 'administrator'], true)): ?>
    <div class="admin-dashboard-search" role="search">
      <div class="admin-dashboard-search-field">
        <label for="adminCardSearch">Search dashboard cards</label>
        <input id="adminCardSearch" type="search" placeholder="Search by card name or description..." autocomplete="off">
      </div>
      <div class="admin-dashboard-search-count" id="adminCardSearchCount" aria-live="polite"></div>
    </div>
    <div id="adminDashboardGroups"></div>
  <?php endif; ?>

  <div class="menu-grid<?= in_array($user_type, ['admin', 'administrator'], true) ? ' admin-dashboard-source' : '' ?>">
    <?php if ($user_type === 'admin' || $user_type === 'purchasing officer' || $user_type === 'supply incharge' || $user_type === 'property custodian'): ?>
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-qrcode"></i>
        </div>
        <h3 class="card-title">QR Scanner</h3>
        <p class="card-description">Scan and track QR-coded assets in real-time.</p>
        <a href="pages/scanner.php" class="card-button">Access</a>
      </div>
    <?php endif; ?>
    <?php if (in_array($user_type, ['admin', 'administrator', 'propertycustodian'], true)): ?>
      <div class="menu-card card-success">
        <div class="card-icon">
          <i class="fas fa-clipboard-check"></i>
        </div>
        <h3 class="card-title">Equipment Usage</h3>
        <p class="card-description">Record post-use equipment condition and print completed usage reports.</p>
        <a href="pages/equipment_usage.php" class="card-button">Access</a>
      </div>
    <?php endif; ?>
    <?php if ($user_type === 'faculty' || $user_type === 'staff'): ?>
      <!-- Supply Requisition Card ONLY for Faculty -->
      <div class="menu-card">
        <div class="card-icon" style="background: linear-gradient(135deg, #28a745, #20c997);">
          <i class="fas fa-clipboard-list"></i>
        </div>
        <h3 class="card-title">Supply Requisition</h3>
        <p class="card-description">Request items and track approvals. Managers can approve, reject, or monitor all requests in real-time.</p>
        <button type="button" onclick="showRequestTypeModal()" class="card-button">Access</button>
      </div>

      <div class="menu-card">
        <div class="card-icon" style="background: linear-gradient(135deg, #0d6efd, #0dcaf0);">
          <i class="fas fa-boxes"></i>
        </div>
        <h3 class="card-title">Property Requisition</h3>
        <p class="card-description">Request property items and track approvals. Choose between consumable and non-consumable items.</p>
        <button type="button" onclick="showPropertyRequestTypeModal()" class="card-button">Access</button>
      </div>

    <?php elseif ($user_type === 'immediatehead' || strpos($user_type, 'immediatehead') === 0): ?>
      <!-- Supply Requisition Card ONLY for Immediate Head -->
      <!-- Assignment Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-user-check"></i>
        </div>
        <h3 class="card-title">Assignment & Issuance</h3>
        <p class="card-description">Handle asset assignments and supply issuance with quantity tracking and user supply status.</p>
        <a href="pages/issuance.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-coins"></i>
        </div>
        <h3 class="card-title">Budget Overview</h3>
        <p class="card-description">View and manage budgets for your course.</p>
        <a href="pages/budget.php" class="card-button">Access</a>
      </div>

    <?php elseif ($user_type === 'accountingofficer'): ?>
      <!-- Asset Registration Card ONLY for Accounting Officer -->
      <!-- Asset Registration Card -->
      <div class="menu-card card-dark">
        <div class="card-icon">
          <i class="fas fa-tags"></i>
        </div>
        <h3 class="card-title">Asset Registration</h3>
        <p class="card-description">Register assets with specifications, values, and documents. Generate tags or barcodes automatically.</p>
        <a href="pages/assets.php" class="card-button">Access</a>
      </div>

      <!-- Procurement Card -->
      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-shopping-cart"></i>
        </div>
        <h3 class="card-title">Procurement</h3>
        <p class="card-description">Log purchased items with supplier details, costs, and receipts. Mark items as received when delivered.</p>
        <a href="pages/procurement.php" class="card-button">Access</a>
      </div>

    <?php elseif ($user_type === 'schoolpresident'): ?>
      <!-- Supply Requisition Card ONLY for School President -->
      <!-- Assignment Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-user-check"></i>
        </div>
        <h3 class="card-title">Assignment & Issuance</h3>
        <p class="card-description">Handle asset assignments and supply issuance with quantity tracking and user supply status.</p>
        <a href="pages/issuance.php" class="card-button">Access</a>
      </div>

    <?php elseif ($user_type === 'vpforfinanceadministration' || $user_type === 'vpforfinance&administration'): ?>
      <!-- Supply Requisition Card ONLY for School President -->
      <!-- Assignment Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-user-check"></i>
        </div>
        <h3 class="card-title">Assignment & Issuance</h3>
        <p class="card-description">Handle asset assignments and supply issuance with quantity tracking and user supply status.</p>
        <a href="pages/issuance.php" class="card-button">Access</a>
      </div>

    <?php elseif ($user_type === 'purchasingofficer' || $user_type === 'purchasingstaff' || $user_type === 'purcashingstaff' || $user_type === 'purchsingstaff'): ?>
      <!-- Stats Summary Row -->
      <div class="po-stats-row" style="grid-column: 1 / -1; display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 0.75rem; margin-bottom: 0.5rem;">

        <div class="po-stat-card" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.18); border-radius: 12px; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 0.75rem; backdrop-filter: blur(8px); transition: all 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.2)'" onmouseout="this.style.background='rgba(255,255,255,0.12)'">
          <div style="width:42px; height:42px; border-radius:50%; background:linear-gradient(135deg,#facc15,#f59e0b); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-file-alt" style="color:#073b1d; font-size:1.1rem;"></i>
          </div>
          <div>
            <div style="font-size:1.6rem; font-weight:800; color:#fff; line-height:1;"><?= number_format($po_stats['total_po'] ?? 0) ?></div>
            <div style="font-size:0.72rem; color:rgba(255,255,255,0.75); text-transform:uppercase; letter-spacing:0.5px; margin-top:2px;">Total POs</div>
          </div>
        </div>

        <div class="po-stat-card" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.18); border-radius: 12px; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 0.75rem; backdrop-filter: blur(8px); transition: all 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.2)'" onmouseout="this.style.background='rgba(255,255,255,0.12)'">
          <div style="width:42px; height:42px; border-radius:50%; background:linear-gradient(135deg,#f97316,#ef4444); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-pencil-alt" style="color:#fff; font-size:1.1rem;"></i>
          </div>
          <div>
            <div style="font-size:1.6rem; font-weight:800; color:#fff; line-height:1;"><?= number_format($po_stats['draft'] ?? 0) ?></div>
            <div style="font-size:0.72rem; color:rgba(255,255,255,0.75); text-transform:uppercase; letter-spacing:0.5px; margin-top:2px;">Draft / Pending</div>
          </div>
        </div>

        <div class="po-stat-card" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.18); border-radius: 12px; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 0.75rem; backdrop-filter: blur(8px); transition: all 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.2)'" onmouseout="this.style.background='rgba(255,255,255,0.12)'">
          <div style="width:42px; height:42px; border-radius:50%; background:linear-gradient(135deg,#22c55e,#16a34a); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-check-circle" style="color:#fff; font-size:1.1rem;"></i>
          </div>
          <div>
            <div style="font-size:1.6rem; font-weight:800; color:#fff; line-height:1;"><?= number_format($po_stats['received'] ?? 0) ?></div>
            <div style="font-size:0.72rem; color:rgba(255,255,255,0.75); text-transform:uppercase; letter-spacing:0.5px; margin-top:2px;">Received</div>
          </div>
        </div>

        <div class="po-stat-card" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.18); border-radius: 12px; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 0.75rem; backdrop-filter: blur(8px); transition: all 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.2)'" onmouseout="this.style.background='rgba(255,255,255,0.12)'">
          <div style="width:42px; height:42px; border-radius:50%; background:linear-gradient(135deg,#06b6d4,#3b82f6); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-calendar-day" style="color:#fff; font-size:1.1rem;"></i>
          </div>
          <div>
            <div style="font-size:1.6rem; font-weight:800; color:#fff; line-height:1;"><?= number_format($po_stats['today'] ?? 0) ?></div>
            <div style="font-size:0.72rem; color:rgba(255,255,255,0.75); text-transform:uppercase; letter-spacing:0.5px; margin-top:2px;">Today's POs</div>
          </div>
        </div>

        <div class="po-stat-card" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.18); border-radius: 12px; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 0.75rem; backdrop-filter: blur(8px); transition: all 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.2)'" onmouseout="this.style.background='rgba(255,255,255,0.12)'">
          <div style="width:42px; height:42px; border-radius:50%; background:linear-gradient(135deg,#a855f7,#7c3aed); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-building" style="color:#fff; font-size:1.1rem;"></i>
          </div>
          <div>
            <div style="font-size:1.6rem; font-weight:800; color:#fff; line-height:1;"><?= number_format($po_stats['offices'] ?? 0) ?></div>
            <div style="font-size:0.72rem; color:rgba(255,255,255,0.75); text-transform:uppercase; letter-spacing:0.5px; margin-top:2px;">Active Offices</div>
          </div>
        </div>

      </div>
      <!-- Cards for Purchasing Staff and Officers -->

      <!-- Assignment Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-user-check"></i>
        </div>
        <h3 class="card-title">Assignment & Issuance</h3>
        <p class="card-description">Handle asset assignments and supply issuance with quantity tracking and user supply status.</p>
        <a href="pages/issuance.php" class="card-button">Access</a>
      </div>

      <!-- Received Items Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-box-open"></i>
        </div>
        <h3 class="card-title">Received Items</h3>
        <p class="card-description">Record and track new supplier transactions. Manage incoming inventory and update stock levels.</p>
        <a href="pages/received_items.php" class="card-button">Access</a>
      </div>

      <!-- Procurement Card -->
      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-shopping-cart"></i>
        </div>
        <h3 class="card-title">Procurement</h3>
        <p class="card-description">Log purchased items with supplier details, costs, and receipts. Mark items as received when delivered.</p>
        <a href="pages/procurement.php" class="card-button">Access</a>
      </div>

      <!-- Canvass Form Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-file-invoice"></i>
        </div>
        <h3 class="card-title">Canvass Form</h3>
        <p class="card-description">Compare supplier prices and create canvass reports for procurement.</p>
        <a href="pages/canvass_form.php" class="card-button">Access</a>
      </div>

      <!-- Canvass Form List Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-list"></i>
        </div>
        <h3 class="card-title">Canvass Form List</h3>
        <p class="card-description">View all canvass request data submitted to multiple suppliers.</p>
        <a href="pages/canvass_form_list.php" class="card-button">Access</a>
      </div>

      <!-- Aircon List Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-snowflake"></i>
        </div>
        <h3 class="card-title">Aircon List</h3>
        <p class="card-description">View all aircon request data submitted to multiple suppliers.</p>
        <a href="pages/aircon_list.php" class="card-button">Access</a>
      </div>

      <!-- Purchase Order (create) Card -->
      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-shopping-bag"></i>
        </div>
        <h3 class="card-title">Purchase Order</h3>
        <p class="card-description">Create and issue new purchase orders for suppliers.</p>
        <a href="pages/purchase_order.php" class="card-button">Access</a>
      </div>

      <!-- Purchase Order List Card -->
      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-clipboard-check"></i>
        </div>
        <h3 class="card-title">Purchase Order List</h3>
        <p class="card-description">View and manage purchase orders, track orders, and monitor order status.</p>
        <a href="pages/purchase_order_list.php" class="card-button">Access</a>
      </div>

      <!-- Supply Inventory Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-archive"></i>
        </div>
        <h3 class="card-title">Supply Inventory Management</h3>
        <p class="card-description">Track real-time stock levels with detailed logs. Get alerts for low inventory and manage supplies.</p>
        <a href="pages/Inventory.php" class="card-button">Access</a>
      </div>

      <!-- Property Inventory Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-warehouse"></i>
        </div>
        <h3 class="card-title">Property Inventory Management</h3>
        <p class="card-description">Track real-time stock levels with detailed logs. Get alerts for low inventory and manage supplies.</p>
        <a href="pages/property_inventory.php" class="card-button">Access</a>
      </div>

    <?php elseif ($user_type === 'propertycustodian'): ?>
      <!-- Supply Requisition Card ONLY for School President -->

      <!-- Assignment Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-user-check"></i>
        </div>
        <h3 class="card-title">Assignment & Issuance</h3>
        <p class="card-description">Handle asset assignments and supply issuance with quantity tracking and user supply status.</p>
        <a href="pages/property_issuance.php" class="card-button">Access</a>
      </div>

      <!-- Received Items Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-box-open"></i>
        </div>
        <h3 class="card-title">Received Items</h3>
        <p class="card-description">Record and track new supplier transactions. Manage incoming inventory and update stock levels.</p>
        <a href="pages/received_items.php" class="card-button">Access</a>
      </div>

      <!-- Purchase Order List Card -->
      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-shopping-cart"></i>
        </div>
        <h3 class="card-title">Purchase Order List</h3>
        <p class="card-description">View and manage purchase orders, track orders, and monitor order status.</p>
        <a href="pages/purchase_order_list.php" class="card-button">Access</a>
      </div>

      <!-- Inventory Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-warehouse"></i>
        </div>
        <h3 class="card-title">Property Inventory Management</h3>
        <p class="card-description">Track real-time stock levels with detailed logs. Get alerts for low inventory and manage supplies.</p>
        <a href="pages/property_inventory.php" class="card-button">Access</a>
      </div>

      <!-- Property Custodian Quick Access Cards -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-door-open"></i>
        </div>
        <h3 class="card-title">Rooms Inventory</h3>
        <p class="card-description">View and manage property inventory by room.</p>
        <a href="pages/rooms_inventory.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-file-alt"></i>
        </div>
        <h3 class="card-title">Property Requests</h3>
        <p class="card-description">Review and manage property requests.</p>
        <a href="pages/property_request.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-file-signature"></i>
        </div>
        <h3 class="card-title">Property Pass</h3>
        <p class="card-description">Create and manage property passes for items leaving campus.</p>
        <a href="pages/property_pass.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-clipboard-list"></i>
        </div>
        <h3 class="card-title">Other Property Logs</h3>
        <p class="card-description">View and maintain logs for other property records.</p>
        <a href="pages/other_property_logs.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-exchange-alt"></i>
        </div>
        <h3 class="card-title">Transfer Request</h3>
        <p class="card-description">Create and review equipment transfer requests.</p>
        <a href="pages/equipment_transfer_request.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-users"></i>
        </div>
        <h3 class="card-title">Borrowers</h3>
        <p class="card-description">Manage borrowers and their property borrowing records.</p>
        <a href="pages/borrowers.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-clipboard-check"></i>
        </div>
        <h3 class="card-title">Equipment Usage</h3>
        <p class="card-description">Record and review equipment usage logs.</p>
        <a href="pages/equipment_usage.php" class="card-button">Access</a>
      </div>

      <!-- Reports Section for Property Custodian -->
      <div class="menu-card card-dark">
        <div class="card-icon">
          <i class="fas fa-chart-bar"></i>
        </div>
        <h3 class="card-title">Property Reports</h3>
        <p class="card-description">Generate comprehensive reports on property requisitions, inventory, and maintenance.</p>
        <a href="pages/property_reports.php" class="card-button">Access</a>
      </div>

      <!-- Employee Inventory Section for Property Custodian -->
      <div class="menu-card card-dark">
        <div class="card-icon">
          <i class="fas fa-user-tag"></i>
        </div>
        <h3 class="card-title">Employee Inventory</h3>
        <p class="card-description">Generate comprehensive reports on property requisitions, inventory, and maintenance.</p>
        <a href="pages/employee_inventory.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-list"></i>
        </div>
        <h3 class="card-title">Canvass Form List</h3>
        <p class="card-description">View all canvass request data submitted to multiple suppliers.</p>
        <a href="pages/canvass_form_list.php" class="card-button">Access</a>
      </div>

      <!-- Aircon List Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-snowflake"></i>
        </div>
        <h3 class="card-title">Aircon List</h3>
        <p class="card-description">Manage air conditioning units, monitor conditions, cleaning history, and maintenance records.</p>
        <a href="pages/aircon_list.php" class="card-button">Access</a>
      </div>



    <?php elseif ($user_type === 'supplyincharge'): ?>
      <!-- Supply Requisition Card ONLY for School President -->

      <!-- Assignment Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-user-check"></i>
        </div>
        <h3 class="card-title">Assignment & Issuance</h3>
        <p class="card-description">Handle asset assignments and supply issuance with quantity tracking and user supply status.</p>
        <a href="pages/issuance.php" class="card-button">Access</a>
      </div>

      <!-- Received Items Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-box-open"></i>
        </div>
        <h3 class="card-title">Received Items</h3>
        <p class="card-description">Record and track new supplier transactions. Manage incoming inventory and update stock levels.</p>
        <a href="pages/received_items.php" class="card-button">Access</a>
      </div>

      <!-- Purchase Order List Card -->
      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-shopping-cart"></i>
        </div>
        <h3 class="card-title">Purchase Order List</h3>
        <p class="card-description">View and manage purchase orders, track orders, and monitor order status.</p>
        <a href="pages/purchase_order_list.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-warehouse"></i>
        </div>
        <h3 class="card-title">Supply Inventory Management</h3>
        <p class="card-description">Track real-time stock levels with detailed logs. Get alerts for low inventory and manage supplies.</p>
        <a href="pages/Inventory.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-primary">
        <div class="card-icon" style="background: linear-gradient(135deg, #1a5f3c, #2d7a4d);">
          <i class="fas fa-building"></i>
        </div>
        <h3 class="card-title">Supply Offices</h3>
        <p class="card-description">Manage and view supply requisitions filtered by office. Access the paper-form layout for each department.</p>
        <a href="pages/supply_offices_request.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-dark">
        <div class="card-icon">
          <i class="fas fa-chart-area"></i>
        </div>
        <h3 class="card-title">Supply Reports</h3>
        <p class="card-description">Generate comprehensive reports on supply requisitions, inventory, and usage.</p>
        <a href="pages/supply_reports.php" class="card-button">Access</a>
      </div>

      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-list"></i>
        </div>
        <h3 class="card-title">Canvass Form List</h3>
        <p class="card-description">View all canvass request data submitted to multiple suppliers.</p>
        <a href="pages/canvass_form_list.php" class="card-button">Access</a>
      </div>

    <?php elseif ($user_type === 'gsogeneralserviceofficer'): ?>

      <!-- Service Form Card for GSO -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-clipboard-check"></i>
        </div>
        <h3 class="card-title">Service Form</h3>
        <p class="card-description">Manage and process general service forms and requests.</p>
        <a href="pages/service_forms.php" class="card-button">Access</a>
      </div>

      <!-- Service Form Reports Card for GSO -->
      <div class="menu-card card-dark">
        <div class="card-icon">
          <i class="fas fa-file-invoice"></i>
        </div>
        <h3 class="card-title">Service Form Reports</h3>
        <p class="card-description">Generate comprehensive reports based on service forms and actions taken.</p>
        <a href="pages/service_form_reports.php" class="card-button">Access</a>
      </div>

    <?php else: ?>

      <!-- All other cards for Admin and other non-specific roles -->
      <!-- Supply Requisition Card -->
      <div class="menu-card card-success">
        <div class="card-icon">
          <i class="fas fa-clipboard-list"></i>
        </div>
        <h3 class="card-title">Supply Requisition</h3>
        <p class="card-description">Request items and track approvals. Managers can approve, reject, or monitor all requests in real-time.</p>
        <button type="button" onclick="showRequestTypeModal()" class="card-button">Access</button>
      </div>

      <!-- Property Requisition Card -->
      <div class="menu-card">
        <div class="card-icon" style="background: linear-gradient(135deg, #0d6efd, #0dcaf0);">
          <i class="fas fa-boxes"></i>
        </div>
        <h3 class="card-title">Property Requisition</h3>
        <p class="card-description">Request property items and track approvals. Choose between consumable and non-consumable items.</p>
        <button type="button" onclick="showPropertyRequestTypeModal()" class="card-button">Access</button>
      </div>

      <?php if (in_array($user_type, ['admin', 'administrator'])): ?>

        <!-- Supply Offices Card for Admin -->
        <div class="menu-card card-primary">
          <div class="card-icon" style="background: linear-gradient(135deg, #1a5f3c, #2d7a4d);">
            <i class="fas fa-building"></i>
          </div>
          <h3 class="card-title">School Year</h3>
          <p class="card-description">Manage and view school year information.</p>
          <a href="pages/school_year.php" class="card-button">Access</a>
        </div>

        <!-- Supply Offices Card for Admin -->
        <div class="menu-card card-primary">
          <div class="card-icon" style="background: linear-gradient(135deg, #1a5f3c, #2d7a4d);">
            <i class="fas fa-building"></i>
          </div>
          <h3 class="card-title">Supply Offices</h3>
          <p class="card-description">Manage and view supply requisitions filtered by office. Access the paper-form layout for each department.</p>
          <a href="pages/supply_offices_request.php" class="card-button">Access</a>
        </div>

        <!-- Service Form Card for Admin -->
        <div class="menu-card card-info">
          <div class="card-icon">
            <i class="fas fa-clipboard-check"></i>
          </div>
          <h3 class="card-title">Service Form</h3>
          <p class="card-description">Manage and process general service forms and requests.</p>
          <a href="pages/service_forms.php" class="card-button">Access</a>
        </div>

        <!-- Service Form Reports Card for Admin -->
        <div class="menu-card card-dark">
          <div class="card-icon">
            <i class="fas fa-file-invoice"></i>
          </div>
          <h3 class="card-title">Service Form Reports</h3>
          <p class="card-description">Generate comprehensive reports based on service forms and actions taken.</p>
          <a href="pages/service_form_reports.php" class="card-button">Access</a>
        </div>
      <?php endif; ?>



      <!-- Assignment Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-user-check"></i>
        </div>
        <h3 class="card-title">Assignment & Issuance</h3>
        <p class="card-description">Handle asset assignments and supply issuance with quantity tracking and user supply status.</p>
        <a href="pages/issuance.php" class="card-button">Access</a>
      </div>

      <!-- Budget Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-coins"></i>
        </div>
        <h3 class="card-title">Budget Overview</h3>
        <p class="card-description">View and manage budgets for your course.</p>
        <a href="pages/budget.php" class="card-button">Access</a>
      </div>

      <!-- Procurement Card -->
      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-shopping-cart"></i>
        </div>
        <h3 class="card-title">Procurement</h3>
        <p class="card-description">Log purchased items with supplier details, costs, and receipts. Mark items as received when delivered.</p>
        <a href="pages/procurement_statistics.php" class="card-button">Access</a>
      </div>

      <!-- Received Items Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-box-open"></i>
        </div>
        <h3 class="card-title">Received Items</h3>
        <p class="card-description">Record and track new supplier transactions. Manage incoming inventory and update stock levels.</p>
        <a href="pages/received_items.php" class="card-button">Access</a>
      </div>

      <!-- Inventory Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-warehouse"></i>
        </div>
        <h3 class="card-title">Supply Inventory Management</h3>
        <p class="card-description">Track real-time stock levels with detailed logs. Get alerts for low inventory and manage consumables supplies.</p>
        <a href="pages/Inventory.php" class="card-button">Access</a>
      </div>

      <!-- Property Inventory Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-warehouse"></i>
        </div>
        <h3 class="card-title">Property Inventory Management</h3>
        <p class="card-description">Track real-time stock levels with detailed logs. Get alerts for low inventory and manage property supplies.</p>
        <a href="pages/property_inventory.php" class="card-button">Access</a>
      </div>

      <!-- Asset Registration Card -->
      <div class="menu-card card-dark">
        <div class="card-icon">
          <i class="fas fa-tags"></i>
        </div>
        <h3 class="card-title">Asset Registration</h3>
        <p class="card-description">Register assets with specifications, values, and documents. Generate tags or barcodes automatically.</p>
        <a href="pages/assets_page.php" class="card-button">Access</a>
      </div>



      <!-- Maintenance Card -->

      <div class="menu-card card-success">
        <div class="card-icon">
          <i class="fas fa-tools"></i>
        </div>
        <h3 class="card-title">Maintenance</h3>
        <p class="card-description">Schedule and record asset maintenance with complete service history and cost tracking.</p>
        <a href="pages/under_construction.php" class="card-button">Access</a>
      </div>

      <!-- Audit Card -->
      <div class="menu-card card-warning">
        <div class="card-icon">
          <i class="fas fa-search"></i>
        </div>
        <h3 class="card-title">Audit</h3>
        <p class="card-description">Conduct inventory audits by comparing system data with physical counts for accuracy.</p>
        <a href="pages/audit.php" class="card-button">Access</a>
      </div>
      <!-- Dis
       posal Card -->
      <div class="menu-card card-info">
        <div class="card-icon">
          <i class="fas fa-trash-alt"></i>
        </div>
        <h3 class="card-title">Disposal</h3>
        <p class="card-description">Manage disposal of obsolete items with approval workflows and reason documentation.</p>
        <a href="pages/under_construction.php" class="card-button">Access</a>
      </div>

      <!-- Reports Card -->
      <?php if ($user_type === 'admin'): ?>
        <div class="menu-card card-dark">
          <div class="card-icon">
            <i class="fas fa-chart-bar"></i>
          </div>
          <h3 class="card-title">Property Reports</h3>
          <p class="card-description">Generate comprehensive reports on property inventory, maintenance, and disposals.</p>
          <a href="pages/property_reports.php" class="card-button">Access</a>
        </div>
        <div class="menu-card card-dark">
          <div class="card-icon">
            <i class="fas fa-chart-area"></i>
          </div>
          <h3 class="card-title">Supply Reports</h3>
          <p class="card-description">Generate comprehensive reports on supply requisitions, inventory, and usage.</p>
          <a href="pages/supply_reports.php" class="card-button">Access</a>
        </div>
      <?php else: ?>
        <div class="menu-card card-dark">
          <div class="card-icon">
            <i class="fas fa-chart-bar"></i>
          </div>
          <h3 class="card-title">Reports</h3>
          <p class="card-description">Generate comprehensive reports on requisitions, inventory, maintenance, and disposals.</p>
          <a href="pages/reports.php" class="card-button">Access</a>
        </div>
      <?php endif; ?>

      <!-- Notifications Card -->
      <div class="menu-card card-primary">
        <div class="card-icon">
          <i class="fas fa-bell"></i>
        </div>
        <h3 class="card-title">Notifications</h3>
        <p class="card-description">View and manage all your notifications for supply requests, approvals, and issuances.</p>
        <a href="pages/notifications.php" class="card-button">View Notifications</a>
      </div>

      <!-- Settings Card -->
      <div class="menu-card card-danger">
        <div class="card-icon">
          <i class="fas fa-cog"></i>
        </div>
        <h3 class="card-title">System Settings</h3>
        <p class="card-description">Manage system settings and user preferences. Administrative access required.</p>
        <button type="button" onclick="showPasswordModal()" class="card-button">Access Settings</button>
      </div>
    <?php endif; ?>

    <!-- My Profile Card â€” visible to ALL users -->
    <?php
    $db_user_id = $_SESSION['user_id'] ?? $_SESSION['user']['id'] ?? null;
    $profile_row = null;
    if ($db_user_id) {
      $p_stmt = $conn->prepare('SELECT first_name, last_name, title, user_type FROM user WHERE id = ? LIMIT 1');
      $p_stmt->bind_param('i', $db_user_id);
      $p_stmt->execute();
      $profile_row = $p_stmt->get_result()->fetch_assoc();
      $p_stmt->close();
    }
    $display_name = $profile_row
      ? trim(($profile_row['title'] ? $profile_row['title'] . ' ' : '') . $profile_row['first_name'] . ' ' . $profile_row['last_name'])
      : ($_SESSION['name'] ?? $_SESSION['user']['name'] ?? 'User');
    $display_role = $profile_row['user_type'] ?? ($raw_user_type ?: 'User');
    $display_dept = ''; // department column removed
    ?>
    <div class="menu-card card-profile">
      <div class="card-icon" style="font-size:1.6rem; color:#073b1d;">
        <i class="fas fa-user-circle"></i>
      </div>
      <h3 class="card-title" style="font-size:1.05rem;"><?= htmlspecialchars($display_name) ?></h3>
      <div style="margin-bottom:.9rem; line-height:1.8;">
        <?php if ($display_role): ?>
          <span class="profile-pill"><i class="fas fa-id-badge"></i><?= htmlspecialchars($display_role) ?></span>
        <?php endif; ?>
        <?php if ($display_dept): ?>
          <span class="profile-pill"><i class="fas fa-building"></i><?= htmlspecialchars($display_dept) ?></span>
        <?php endif; ?>
      </div>
      <p class="card-description">Update your personal information, change your username, and manage your account password.</p>
      <a href="pages/profile.php" class="card-button"><i class="fas fa-user-edit me-1"></i>Edit Profile</a>
    </div>
  </div>
</div>

<?php if (!empty($_SESSION['show_login_modal'])): ?>
  <div id="loginSuccessModal" class="modal-overlay">
    <div class="modal-content">
      <span class="close-btn" onclick="closeModal()">&times;</span>
      <?php
      $titlePrefix = !empty($_SESSION['title']) ? trim(explode(' ', trim((string)$_SESSION['title']))[0]) . ' ' : '';
      $firstName = !empty($_SESSION['name']) ? trim(explode(' ', trim((string)$_SESSION['name']))[0]) : (!empty($_SESSION['username']) ? $_SESSION['username'] : 'User');
      ?>
      <h2>Welcome, <?= htmlspecialchars($titlePrefix . $firstName) ?>!</h2>
      <p class="text-center">You have successfully logged in to DCC-DARTS.</p>
      <button type="button" class="btn btn-success" onclick="closeModal()">Close</button>
    </div>
  </div>
  <?php unset($_SESSION['show_login_modal']); ?>
<?php endif; ?>


<!-- Request Type Selection Modal -->
<div id="requestTypeModal" class="modal-custom">
  <div class="modal-content-custom request-type-modal">
    <div class="text-center mb-4">
      <div class="request-type-icon mx-auto mb-3">
        <i class="fas fa-clipboard-list"></i>
      </div>
      <h4>Select Request Type</h4>
      <p class="text-muted">Choose the type of request you want to submit</p>
    </div>

    <div class="request-type-options">
      <div class="request-option" onclick="selectSupplyRequestType('consumables')">
        <div class="option-icon">
          <i class="fas fa-building"></i>
        </div>
        <div class="option-content">

          <h5>Consumables</h5>
          <p>Request for supplies, materials, and other consumable items</p>
        </div>
        <div class="option-arrow">
          <i class="fas fa-chevron-right"></i>
        </div>
      </div>

      <div class="request-option" onclick="selectSupplyRequestType('nonconsumables')">
        <div class="option-icon">
          <i class="fas fa-box-open"></i>
        </div>
        <div class="option-content">
          <h5>Non Consumables</h5>
          <p>Request for equipment, furniture, and other durable assets</p>
        </div>
        <div class="option-arrow">
          <i class="fas fa-chevron-right"></i>
        </div>
      </div>
    </div>

    <div class="modal-footer-custom">
      <button type="button" class="btn btn-outline-secondary" onclick="hideRequestTypeModal()">
        <i class="fas fa-times me-1"></i>Cancel
      </button>
    </div>
  </div>
</div>


<!-- Property Request Type Selection Modal -->
<div id="propertyRequestTypeModal" class="modal-custom">
  <div class="modal-content-custom request-type-modal">
    <div class="text-center mb-4">
      <div class="request-type-icon mx-auto mb-3">
        <i class="fas fa-clipboard-list"></i>
      </div>
      <h4>Select Request Type</h4>
      <p class="text-muted">Choose the type of request you want to submit</p>
    </div>

    <div class="request-type-options">
      <div class="request-option" onclick="selectRequestType('consumables')">
        <div class="option-icon">
          <i class="fas fa-building"></i>
        </div>
        <div class="option-content">
          <h5>Consumables</h5>
          <p>Request, transfer, and issue for supplies, materials, and other consumable items</p>
        </div>
        <div class="option-arrow">
          <i class="fas fa-chevron-right"></i>
        </div>
      </div>

      <div class="request-option" onclick="selectRequestType('nonconsumables')">
        <div class="option-icon">
          <i class="fas fa-box-open"></i>
        </div>
        <div class="option-content">
          <h5>Non-Consumables</h5>
          <p>Request, transfer, and issue for equipment, furniture, and other durable assets</p>
        </div>
        <div class="option-arrow">
          <i class="fas fa-chevron-right"></i>
        </div>
      </div>
    </div>

    <div class="modal-footer-custom">
      <button type="button" class="btn btn-outline-secondary" onclick="hidePropertyRequestTypeModal()">
        <i class="fas fa-times me-1"></i>Cancel
      </button>
    </div>
  </div>
</div>

<!-- Password Modal -->
<div id="passwordModal" class="modal-custom">
  <div class="modal-content-custom">
    <div class="text-center mb-4">
      <div class="card-icon mx-auto mb-3" style="width: 80px; height: 80px; background: linear-gradient(135deg, #dc3545, #e83e8c);">
        <i class="fas fa-lock" style="font-size: 2rem;"></i>
      </div>
      <h4>Admin Access Required</h4>
      <p class="text-muted"><?= $verify_user_accounts ? 'Please enter the admin password to access User Accounts.' : 'Please enter the admin password to access system settings.' ?></p>
    </div>
    <?php if ($user_accounts_error !== ''): ?>
      <div class="alert alert-danger" role="alert"><?= htmlspecialchars($user_accounts_error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <form id="passwordForm" method="POST" action="actions/verify_admin_password.php">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
      <div class="mb-4">
        <label for="adminPassword" class="form-label fw-bold">Admin Password:</label>
        <input type="password" class="form-control" id="adminPassword" name="admin_password" required placeholder="Enter admin password">
      </div>
      <div class="d-flex justify-content-between">
        <button type="button" class="btn btn-secondary" onclick="hidePasswordModal()">Cancel</button>
        <button type="submit" class="btn btn-primary-custom text-white"><?= $verify_user_accounts ? 'Access User Accounts' : 'Access Settings' ?></button>
      </div>
    </form>
  </div>
</div>

<script>
  function closeModal() {
    const modal = document.getElementById('loginSuccessModal');
    if (modal) modal.style.display = 'none';
  }

  // Only auto-dismiss when the welcome modal is actually on the page. This used to
  // run unconditionally, so an unrelated timer fired on every dashboard load.
  const welcomeModal = document.getElementById('loginSuccessModal');
  if (welcomeModal) {
    setTimeout(closeModal, 5000);
  }

  // Property Request Type Modal Functions
  function showPropertyRequestTypeModal() {
    const modal = document.getElementById('propertyRequestTypeModal');
    if (modal) {
      modal.style.display = 'block';
      document.body.style.overflow = 'hidden';
    }
  }

  function hidePropertyRequestTypeModal() {
    const modal = document.getElementById('propertyRequestTypeModal');
    if (modal) {
      modal.style.display = 'none';
      document.body.style.overflow = 'auto';
    }
  }

  function selectRequestType(type) {
    // Persist selection for UI, but enforce tagging=consumables per requirement
    sessionStorage.setItem('selectedRequestType', type);
    const tagging = 'consumables';
    window.location.href = 'pages/property_request.php?request_type=property&tagging=' + encodeURIComponent(tagging);
  }

  // Close modal when clicking outside the modal content
  window.addEventListener('click', function(event) {
    const modal = document.getElementById('propertyRequestTypeModal');
    if (event.target === modal) {
      hidePropertyRequestTypeModal();
    }
  });

  // Close modal with Escape key
  document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
      hidePropertyRequestTypeModal();
    }
  });
</script>

<script>
  // Request Type Modal Functions
  function showRequestTypeModal() {
    document.getElementById('requestTypeModal').style.display = 'block';
    document.body.style.overflow = 'hidden';
  }

  function hideRequestTypeModal() {
    document.getElementById('requestTypeModal').style.display = 'none';
    document.body.style.overflow = 'auto';
  }

  // Supply: handle request type selection and redirect
  function selectSupplyRequestType(type) {
    // Persist selection
    sessionStorage.setItem('selectedRequestType', type);
    // Redirect to supply request page with selected type
    window.location.href = 'pages/supply_request.php?type=' + encodeURIComponent(type);
  }

  function selectRequestType(type) {
    // Store the selected request type in sessionStorage
    sessionStorage.setItem('selectedRequestType', type);

    // Redirect to supply request page with the selected type
    window.location.href = 'pages/supply_request.php?type=' + type;
  }

  // Password Modal Functions
  function showPasswordModal() {
    document.getElementById('passwordModal').style.display = 'block';
    document.body.style.overflow = 'hidden';
  }

  <?php if ($verify_user_accounts && in_array($user_type, ['admin', 'administrator', 'superadmin'], true)): ?>
    showPasswordModal();
  <?php endif; ?>

  function hidePasswordModal() {
    document.getElementById('passwordModal').style.display = 'none';
    document.getElementById('adminPassword').value = '';
    document.body.style.overflow = 'auto';
  }

  // Close modals when clicking outside.
  // A single delegated listener covers every modal. The page previously assigned
  // window.onclick twice, so the second assignment silently replaced the first and
  // the property-request modal lost its outside-click-to-close behaviour.
  const dismissMap = {
    propertyRequestTypeModal: hidePropertyRequestTypeModal,
    requestTypeModal: hideRequestTypeModal,
    passwordModal: hidePasswordModal
  };

  document.addEventListener('click', function(event) {
    Object.keys(dismissMap).forEach(function(id) {
      if (event.target === document.getElementById(id)) {
        dismissMap[id]();
      }
    });
  });

  // Close modals with Escape key
  document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
      hidePropertyRequestTypeModal();
      hidePasswordModal();
    }
  });

  // Request Type Modal Functions
  function showPropertyRequestTypeModal() {
    document.getElementById('propertyRequestTypeModal').style.display = 'block';
    document.body.style.overflow = 'hidden';
  }

  function hidePropertyRequestTypeModal() {
    document.getElementById('propertyRequestTypeModal').style.display = 'none';
    document.body.style.overflow = 'auto';
  }

  function selectRequestType(type) {
    // Store the selected request type in sessionStorage
    sessionStorage.setItem('selectedRequestType', type);

    // Redirect to supply request page with the selected type
    window.location.href = 'pages/property_request.php?type=' + type;
  }

  // Password Modal Functions
  function showPasswordModal() {
    document.getElementById('passwordModal').style.display = 'block';
    document.body.style.overflow = 'hidden';
  }

  function hidePasswordModal() {
    document.getElementById('passwordModal').style.display = 'none';
    document.getElementById('adminPassword').value = '';
    document.body.style.overflow = 'auto';
  }

  // Close modals when clicking outside is handled by the single delegated
  // listener defined above, which covers all three modals.

  // Close modals with Escape key
  document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
      hideRequestTypeModal();
      hidePasswordModal();
    }
  });

  const adminDashboardGroupRoot = document.getElementById('adminDashboardGroups');
  if (adminDashboardGroupRoot) {
    const sourceGrid = document.querySelector('.admin-dashboard-source');
    const categoryDefinitions = [
      { id: 'property', label: 'Property', icon: 'fas fa-building' },
      { id: 'supply', label: 'Supply', icon: 'fas fa-boxes' },
      { id: 'procurement', label: 'Procurement', icon: 'fas fa-shopping-cart' },
      { id: 'others', label: 'Others', icon: 'fas fa-layer-group' }
    ];
    const categoryByTitle = {
      'QR Scanner': 'property',
      'Property Requisition': 'property',
      'Property Inventory Management': 'property',
      'Asset Registration': 'property',
      'Maintenance': 'property',
      'Audit': 'property',
      'Disposal': 'property',
      'Property Reports': 'property',
      'Employee Inventory': 'property',
      'Aircon List': 'property',
      'Supply Requisition': 'supply',
      'Supply Offices': 'supply',
      'Supply Inventory Management': 'supply',
      'Supply Reports': 'supply',
      'Procurement': 'procurement',
      'Received Items': 'procurement',
      'Canvass Form': 'procurement',
      'Canvass Form List': 'procurement',
      'Purchase Order': 'procurement',
      'Purchase Order List': 'procurement'
    };
    const categoryElements = {};

    categoryDefinitions.forEach(function (category) {
      const section = document.createElement('section');
      section.className = 'admin-dashboard-category';
      section.setAttribute('aria-labelledby', 'adminCategory-' + category.id);

      const heading = document.createElement('h2');
      heading.className = 'admin-dashboard-category-heading';
      heading.id = 'adminCategory-' + category.id;

      const icon = document.createElement('i');
      icon.className = category.icon;
      icon.setAttribute('aria-hidden', 'true');
      heading.appendChild(icon);
      heading.appendChild(document.createTextNode(category.label));

      const count = document.createElement('span');
      count.className = 'admin-dashboard-category-count';
      heading.appendChild(count);

      const grid = document.createElement('div');
      grid.className = 'menu-grid';

      section.appendChild(heading);
      section.appendChild(grid);
      adminDashboardGroupRoot.appendChild(section);
      categoryElements[category.id] = { section: section, grid: grid, count: count };
    });

    const cards = sourceGrid ? Array.from(sourceGrid.children).filter(function (child) {
      return child.classList.contains('menu-card');
    }) : [];

    cards.forEach(function (card) {
      const titleElement = card.querySelector('.card-title');
      const title = titleElement ? titleElement.textContent.trim() : '';
      const categoryId = card.classList.contains('card-profile')
        ? 'others'
        : (categoryByTitle[title] || 'others');
      categoryElements[categoryId].grid.appendChild(card);
    });

    const searchInput = document.getElementById('adminCardSearch');
    const searchCount = document.getElementById('adminCardSearchCount');
    const emptyMessage = document.createElement('p');
    emptyMessage.className = 'admin-dashboard-empty';
    emptyMessage.hidden = true;
    adminDashboardGroupRoot.appendChild(emptyMessage);

    function filterAdminCards() {
      const query = searchInput.value.trim().toLocaleLowerCase();
      let visibleCount = 0;

      cards.forEach(function (card) {
        const title = card.querySelector('.card-title');
        const description = card.querySelector('.card-description');
        const searchableText = ((title ? title.textContent : '') + ' ' + (description ? description.textContent : '')).toLocaleLowerCase();
        const matches = query === '' || searchableText.includes(query);
        card.hidden = !matches;
        if (matches) visibleCount++;
      });

      categoryDefinitions.forEach(function (category) {
        const elements = categoryElements[category.id];
        const categoryCount = Array.from(elements.grid.children).filter(function (card) {
          return !card.hidden;
        }).length;
        elements.section.hidden = categoryCount === 0;
        elements.count.textContent = categoryCount + (categoryCount === 1 ? ' card' : ' cards');
      });

      searchCount.textContent = visibleCount + (visibleCount === 1 ? ' card' : ' cards') + ' found';
      emptyMessage.hidden = visibleCount !== 0;
      emptyMessage.textContent = query === ''
        ? 'No dashboard cards are available.'
        : 'No dashboard cards match "' + searchInput.value.trim() + '".';
    }

    if (sourceGrid) sourceGrid.remove();
    searchInput.addEventListener('input', filterAdminCards);
    filterAdminCards();
  }

  // Number the cards so the CSS stagger (animation-delay: calc(var(--i) * ...))
  // works for however many cards this role renders.
  document.querySelectorAll('.menu-grid > .menu-card').forEach((card, i) => {
    card.style.setProperty('--i', i);
  });

  // Smooth scrolling for in-page anchors.
  // Guard against an empty/invalid href: document.querySelector('#') throws a
  // SyntaxError, and href="#" is used by the navbar brand link.
  document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function(e) {
      const hash = this.getAttribute('href');
      if (!hash || hash === '#') {
        e.preventDefault();
        return;
      }
      const target = document.querySelector(hash);
      if (!target) {
        e.preventDefault();
        return;
      }
      e.preventDefault();
      target.scrollIntoView({
        behavior: 'smooth'
      });
    });
  });

  // Safety net: a stray Enter key press inside the admin password field must never
  // submit the form. Only the explicit "Access Settings" button may do that.
  const adminPasswordForm = document.getElementById('passwordForm');
  if (adminPasswordForm) {
    adminPasswordForm.addEventListener('submit', function(e) {
      if (e.submitter && e.submitter.type === 'submit') {
        return; // intended submission
      }
      e.preventDefault();
    });
  }

  // Add click animation to request options
  document.addEventListener('DOMContentLoaded', function() {
    const requestOptions = document.querySelectorAll('.request-option');

    requestOptions.forEach(option => {
      option.addEventListener('click', function() {
        // Add click animation
        this.style.transform = 'scale(0.95)';
        setTimeout(() => {
          this.style.transform = '';
        }, 150);
      });
    });
  });
</script>

<?php include 'includes/footer.php'; ?>