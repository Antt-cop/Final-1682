<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/login.php');
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();
$admin_id = intval($_SESSION['user_id']);

$message = '';
$msg_type = 'success';

// Handle Profile or Password Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $inst     = trim($_POST['institution_name'] ?? '');
        $phone    = trim($_POST['contact_phone'] ?? '');
        $address  = trim($_POST['shipping_address'] ?? '');

        if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message  = 'Please enter a valid username and email address.';
            $msg_type = 'danger';
        } else {
            // Check uniqueness excluding current admin
            $chk = $conn->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ? LIMIT 1");
            $chk->bind_param("ssi", $username, $email, $admin_id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $message  = 'Username or email is already used by another account.';
                $msg_type = 'warning';
            } else {
                $upd = $conn->prepare("UPDATE users SET username = ?, email = ?, institution_name = ?, contact_phone = ?, shipping_address = ? WHERE id = ?");
                $upd->bind_param("sssssi", $username, $email, $inst, $phone, $address, $admin_id);
                if ($upd->execute()) {
                    $_SESSION['user_name'] = $username;
                    $message  = 'Administrator profile updated successfully.';
                    $msg_type = 'success';
                } else {
                    $message  = 'Failed to update profile: ' . $conn->error;
                    $msg_type = 'danger';
                }
                $upd->close();
            }
            $chk->close();
        }
    } elseif ($action === 'change_password') {
        $current_pw = $_POST['current_password'] ?? '';
        $new_pw     = $_POST['new_password'] ?? '';
        $confirm_pw = $_POST['confirm_password'] ?? '';

        if ($current_pw === '' || $new_pw === '' || $confirm_pw === '') {
            $message  = 'Please fill in all password fields.';
            $msg_type = 'warning';
        } elseif (strlen($new_pw) < 6) {
            $message  = 'New password must be at least 6 characters long.';
            $msg_type = 'warning';
        } elseif ($new_pw !== $confirm_pw) {
            $message  = 'New password confirmation does not match.';
            $msg_type = 'danger';
        } else {
            $pw_stmt = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
            $pw_stmt->bind_param("i", $admin_id);
            $pw_stmt->execute();
            $pw_row = $pw_stmt->get_result()->fetch_assoc();
            $pw_stmt->close();

            if (!$pw_row || !password_verify($current_pw, $pw_row['password'])) {
                $message  = 'Current password is incorrect.';
                $msg_type = 'danger';
            } else {
                $new_hash = password_hash($new_pw, PASSWORD_DEFAULT);
                $upd_pw = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $upd_pw->bind_param("si", $new_hash, $admin_id);
                if ($upd_pw->execute()) {
                    $message  = 'Administrator password changed successfully!';
                    $msg_type = 'success';
                } else {
                    $message  = 'Error updating password: ' . $conn->error;
                    $msg_type = 'danger';
                }
                $upd_pw->close();
            }
        }
    }
}

// Fetch latest Admin details
$adm_stmt = $conn->prepare("SELECT id, username, email, role, institution_name, contact_phone, shipping_address, created_at FROM users WHERE id = ? LIMIT 1");
$adm_stmt->bind_param("i", $admin_id);
$adm_stmt->execute();
$admin_user = $adm_stmt->get_result()->fetch_assoc() ?: [];
$adm_stmt->close();

$page_name = 'account';
$page_title = 'Admin Account Settings - Admin Panel';
include __DIR__ . '/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="mb-1 font-weight-bold text-dark"><i class="fas fa-user-shield text-primary mr-2"></i> Administrator Account &amp; Security</h2>
        <p class="text-muted small mb-0">Manage your administrator credentials, contact details, and security settings.</p>
    </div>
</div>

<?php if ($message !== ''): ?>
    <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show shadow-sm" role="alert">
        <i class="fas fa-info-circle mr-1"></i> <?= htmlspecialchars($message) ?>
        <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
    </div>
<?php endif; ?>

<div class="row">
    <!-- Left Column: Admin Summary Card -->
    <div class="col-lg-4 mb-4">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px; overflow: hidden;">
            <div class="p-4 text-center text-white" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);">
                <div class="rounded-circle bg-primary d-inline-flex align-items-center justify-content-center mb-3 shadow" style="width: 76px; height: 76px; font-size: 28px; font-weight: 700;">
                    <?= strtoupper(substr($admin_user['username'] ?? 'A', 0, 2)) ?>
                </div>
                <h4 class="mb-1 font-weight-bold text-white"><?= htmlspecialchars($admin_user['username'] ?? 'Administrator') ?></h4>
                <span class="badge badge-warning text-dark px-3 py-1 font-weight-bold"><i class="fas fa-crown mr-1"></i> System Administrator</span>
            </div>
            <div class="card-body">
                <ul class="list-unstyled mb-0 small" style="line-height: 2.2;">
                    <li class="border-bottom pb-2 mb-2 d-flex justify-content-between">
                        <span class="text-muted"><i class="fas fa-envelope mr-2"></i>Email:</span>
                        <strong class="text-dark"><?= htmlspecialchars($admin_user['email'] ?? 'N/A') ?></strong>
                    </li>
                    <li class="border-bottom pb-2 mb-2 d-flex justify-content-between">
                        <span class="text-muted"><i class="fas fa-building mr-2"></i>Department:</span>
                        <strong class="text-dark"><?= htmlspecialchars($admin_user['institution_name'] ?: 'Dong Khoi Store HQ') ?></strong>
                    </li>
                    <li class="border-bottom pb-2 mb-2 d-flex justify-content-between">
                        <span class="text-muted"><i class="fas fa-phone mr-2"></i>Phone:</span>
                        <strong class="text-dark"><?= htmlspecialchars($admin_user['contact_phone'] ?: '09 730 25 730') ?></strong>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="text-muted"><i class="fas fa-calendar-check mr-2"></i>Joined:</span>
                        <strong class="text-dark"><?= !empty($admin_user['created_at']) ? date('d/m/Y', strtotime($admin_user['created_at'])) : 'N/A' ?></strong>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Middle Column: Profile Update -->
    <div class="col-lg-4 mb-4">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-id-card text-primary mr-2"></i> Profile Information</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="account.php">
                    <input type="hidden" name="action" value="update_profile">
                    <div class="form-group">
                        <label class="font-weight-bold small">Username <span class="text-danger">*</span></label>
                        <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($admin_user['username'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small">Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($admin_user['email'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small">Organization / Operations Unit</label>
                        <input type="text" name="institution_name" class="form-control" value="<?= htmlspecialchars($admin_user['institution_name'] ?? '') ?>" placeholder="Dong Khoi Distribution HQ">
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small">Hotline / Contact Phone</label>
                        <input type="text" name="contact_phone" class="form-control" value="<?= htmlspecialchars($admin_user['contact_phone'] ?? '') ?>" placeholder="09 730 25 730">
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small">Warehouse / Office Address</label>
                        <textarea name="shipping_address" class="form-control" rows="2" placeholder="Ninh Kieu District, Can Tho City"><?= htmlspecialchars($admin_user['shipping_address'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block font-weight-bold">
                        <i class="fas fa-save mr-1"></i> Save Profile Changes
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: Password Change -->
    <div class="col-lg-4 mb-4">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-lock text-warning mr-2"></i> Change Password</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="account.php">
                    <input type="hidden" name="action" value="change_password">
                    <div class="form-group">
                        <label class="font-weight-bold small">Current Password <span class="text-danger">*</span></label>
                        <input type="password" name="current_password" class="form-control" placeholder="Enter current password" required>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small">New Password <span class="text-danger">*</span></label>
                        <input type="password" name="new_password" class="form-control" placeholder="Minimum 6 characters" minlength="6" required>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold small">Confirm New Password <span class="text-danger">*</span></label>
                        <input type="password" name="confirm_password" class="form-control" placeholder="Re-enter new password" minlength="6" required>
                    </div>
                    <div class="alert alert-light border small text-muted mb-3">
                        <i class="fas fa-shield-alt text-primary mr-1"></i> Passwords are encrypted using bcrypt hashing. Updating your password keeps your current session active.
                    </div>
                    <button type="submit" class="btn btn-dark btn-block font-weight-bold">
                        <i class="fas fa-key mr-1"></i> Update Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
