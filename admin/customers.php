<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
$page_name = 'customers';
$page_title = 'Manage Customers & Distributors - Admin Panel';
include __DIR__ . '/header.php';

$message  = '';
$msg_type = '';

// ─── Handle POST actions ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if ($act === 'add') {
        $username     = trim($_POST['username'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $password     = password_hash(trim($_POST['password'] ?: '123456'), PASSWORD_DEFAULT);
        $role         = in_array($_POST['role'] ?? '', ['distributor', 'buyer_canteen'], true) ? $_POST['role'] : 'buyer_canteen';
        $inst         = trim($_POST['institution_name'] ?? '');
        $phone        = trim($_POST['contact_phone'] ?? '');
        $address      = trim($_POST['shipping_address'] ?? '');
        $status       = $_POST['status'] ?? 'active';
        $credit_limit = isset($_POST['credit_limit']) && $_POST['credit_limit'] !== ''
                        ? max(0.0, floatval($_POST['credit_limit']))
                        : ($role === 'distributor' ? 20000000.00 : 0.00);

        if ($username && $email) {
            $check = $conn->prepare("SELECT id FROM users WHERE email=? OR username=?");
            $check->bind_param('ss', $email, $username);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $message  = "Email or Username already exists.";
                $msg_type = 'warning';
            } else {
                $stmt = $conn->prepare("INSERT INTO users (username, email, password, role, institution_name, credit_limit, current_debt, security_deposit, contact_phone, shipping_address, status) VALUES (?, ?, ?, ?, ?, ?, 0.00, 0.00, ?, ?, ?)");
                $stmt->bind_param('sssssdsss', $username, $email, $password, $role, $inst, $credit_limit, $phone, $address, $status);
                if ($stmt->execute()) {
                    $message  = "Customer added successfully (" . ($role === 'distributor' ? 'Wholesale Distributor' : 'Retail / Canteen Buyer') . ").";
                    $msg_type = 'success';
                } else {
                    $message  = "Error: " . $conn->error;
                    $msg_type = 'danger';
                }
            }
        } else {
            $message  = "Username and Email cannot be empty.";
            $msg_type = 'warning';
        }
    }

    if ($act === 'edit') {
        $id           = intval($_POST['id']);
        $username     = trim($_POST['username'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $role         = in_array($_POST['role'] ?? '', ['distributor', 'buyer_canteen'], true) ? $_POST['role'] : 'buyer_canteen';
        $inst         = trim($_POST['institution_name'] ?? '');
        $phone        = trim($_POST['contact_phone'] ?? '');
        $address      = trim($_POST['shipping_address'] ?? '');
        $status       = $_POST['status'] ?? 'active';
        $credit_limit = max(0.0, floatval($_POST['credit_limit'] ?? 0));

        if ($username && $email && $id > 0) {
            $stmt = $conn->prepare("UPDATE users SET username=?, email=?, role=?, institution_name=?, credit_limit=?, contact_phone=?, shipping_address=?, status=? WHERE id=?");
            $stmt->bind_param('ssssdsssi', $username, $email, $role, $inst, $credit_limit, $phone, $address, $status, $id);
            if ($stmt->execute()) {
                $message  = "Customer profile & credit settings updated successfully.";
                $msg_type = 'success';

                if (!empty($_POST['password'])) {
                    $pwd = password_hash($_POST['password'], PASSWORD_DEFAULT);
                    $stmt_pwd = $conn->prepare("UPDATE users SET password=? WHERE id=?");
                    $stmt_pwd->bind_param('si', $pwd, $id);
                    $stmt_pwd->execute();
                }
            } else {
                $message  = "Error: " . $conn->error;
                $msg_type = 'danger';
            }
        }
    }

    if ($act === 'delete') {
        $id = intval($_POST['id']);

        $cnt_orders     = (int)($conn->query("SELECT COUNT(*) as cnt FROM orders WHERE user_id = $id")->fetch_assoc()['cnt'] ?? 0);
        $cnt_agreements = (int)($conn->query("SELECT COUNT(*) as cnt FROM standing_agreements WHERE user_id = $id")->fetch_assoc()['cnt'] ?? 0);
        $cnt_statements = (int)($conn->query("SELECT COUNT(*) as cnt FROM billing_statements WHERE user_id = $id")->fetch_assoc()['cnt'] ?? 0);

        if ($cnt_orders > 0 || $cnt_agreements > 0 || $cnt_statements > 0) {
            $reasons = [];
            if ($cnt_orders > 0)     $reasons[] = "$cnt_orders order(s)";
            if ($cnt_agreements > 0) $reasons[] = "$cnt_agreements standing contract(s)";
            if ($cnt_statements > 0) $reasons[] = "$cnt_statements billing statement(s)";

            $message  = "Cannot permanently delete this customer due to linked business records: " . implode(', ', $reasons) . ". Please switch the account status to Banned or Inactive instead.";
            $msg_type = 'warning';
        } else {
            $conn->query("DELETE FROM wishlists WHERE user_id = $id");
            $conn->query("DELETE FROM ghn_shops WHERE user_id = $id");

            if ($conn->query("DELETE FROM users WHERE id = $id")) {
                $message  = "Customer account deleted successfully.";
                $msg_type = 'success';
            } else {
                $message  = "Error deleting customer: " . $conn->error;
                $msg_type = 'danger';
            }
        }
    }

    if ($act === 'toggle_status') {
        $id         = intval($_POST['id']);
        $new_status = $_POST['new_status'] ?? '';
        if (in_array($new_status, ['active', 'banned', 'approved', 'inactive', 'rejected'], true)) {
            // Fetch current user role & credit_limit
            $u_cur = $conn->query("SELECT role, credit_limit, institution_name, username FROM users WHERE id = $id LIMIT 1")->fetch_assoc();
            $stmt_st = $conn->prepare("UPDATE users SET status=? WHERE id=?");
            $stmt_st->bind_param("si", $new_status, $id);
            $stmt_st->execute();

            // Auto-activate standard 20,000,000 VND credit line when approving a pending Distributor with 0 limit
            if ($u_cur && $u_cur['role'] === 'distributor' && in_array($new_status, ['active', 'approved'], true) && (float)$u_cur['credit_limit'] <= 0) {
                $default_dist_credit = 20000000.00;
                $conn->query("UPDATE users SET credit_limit = $default_dist_credit WHERE id = $id");
                $message  = "Distributor \"" . ($u_cur['institution_name'] ?: $u_cur['username']) . "\" approved and granted initial " . format_vnd($default_dist_credit) . " B2B trade credit line!";
                $msg_type = 'success';
            } else {
                $message  = "Customer status updated successfully ($new_status).";
                $msg_type = 'info';
            }

            // Send SMTP email notification to customer
            require_once ROOT_PATH . '/app/services/NotificationService.php';
            $notif = new \App\Services\NotificationService($conn);
            $mailRes = $notif->sendAccountStatusEmail($id, $new_status);
            if (($mailRes['status'] ?? '') === 'success') {
                $message .= " (Email notification sent)";
            }
        }
    }
}

// ─── Filter & Fetch customers ──────────────────────────────────────────────
$role_filter = $_GET['role'] ?? '';
$where_cust = "WHERE role != 'admin'";
if (in_array($role_filter, ['distributor', 'buyer_canteen'], true)) {
    $where_cust .= " AND role = '" . $conn->real_escape_string($role_filter) . "'";
}
$customers = [];
$res = $conn->query("SELECT * FROM users $where_cust ORDER BY FIELD(status, 'pending', 'active', 'approved', 'inactive', 'banned', 'rejected'), created_at DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) { $customers[] = $row; }
}
$pending_dist_cnt = (int)($conn->query("SELECT COUNT(*) as c FROM users WHERE role != 'admin' AND status = 'pending'")->fetch_assoc()['c'] ?? 0);
?>

<div class="d-flex justify-content-between align-items-center flex-wrap mb-4" style="gap: 10px;">
    <div>
        <h2 class="mb-1"><i class="fas fa-users mr-2 text-primary"></i> Manage Customers &amp; Distributors</h2>
        <p class="text-muted small mb-0">Tier 1: Wholesale Distributors (bulk Box/Sack, contracts &amp; credit) &bull; Tier 2: Retail / Small Canteen Buyers (flexible Pack/Box, instant pay).</p>
    </div>
    <div class="d-flex align-items-center" style="gap: 8px;">
        <div class="btn-group btn-group-sm mr-2">
            <a href="customers.php" class="btn <?= $role_filter === '' ? 'btn-dark font-weight-bold' : 'btn-outline-secondary' ?>">All</a>
            <a href="customers.php?role=distributor" class="btn <?= $role_filter === 'distributor' ? 'btn-primary font-weight-bold' : 'btn-outline-primary' ?>">Distributors (Tier 1)</a>
            <a href="customers.php?role=buyer_canteen" class="btn <?= $role_filter === 'buyer_canteen' ? 'btn-success font-weight-bold' : 'btn-outline-success' ?>">Retail Buyers (Tier 2)</a>
        </div>
        <button class="btn btn-admin" data-toggle="modal" data-target="#addCustomerModal">
            <i class="fas fa-plus"></i> Add Account
        </button>
    </div>
</div>

<?php if ($pending_dist_cnt > 0): ?>
<div class="alert alert-warning border-warning shadow-sm d-flex justify-content-between align-items-center mb-4">
    <div>
        <i class="fas fa-user-clock mr-2 text-dark"></i>
        <strong><?= $pending_dist_cnt ?> Wholesale Distributor application(s)</strong> are awaiting KYC verification &amp; credit line approval.
    </div>
    <span class="badge badge-warning text-dark px-2 py-1">Listed at top</span>
</div>
<?php endif; ?>

<?php if ($message): ?>
<div class="alert alert-<?= $msg_type ?> alert-dismissible fade show">
    <?= htmlspecialchars($message) ?>
    <button class="close" data-dismiss="alert"><span>&times;</span></button>
</div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="card-header">
        <h5 class="m-0"><i class="fas fa-list mr-2"></i> Customer Accounts (<?= count($customers) ?>)</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="bg-light">
                    <tr>
                        <th>ID</th>
                        <th>Customer / Organization</th>
                        <th>Buyer Tier</th>
                        <th>Trade Credit / Debt</th>
                        <th>Contact Info</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($customers)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">No customer accounts found.</td></tr>
                    <?php else: foreach ($customers as $c): ?>
                    <tr style="<?= $c['status'] === 'pending' ? 'background: #fffbeb;' : '' ?>">
                        <td><?= $c['id'] ?></td>
                        <td>
                            <strong><?= htmlspecialchars($c['username']) ?></strong><br>
                            <small class="text-muted"><i class="fas fa-building mr-1"></i><?= htmlspecialchars($c['institution_name'] ?: 'Individual / Retail') ?></small>
                        </td>
                        <td>
                            <?php if ($c['role'] === 'distributor'): ?>
                                <span class="badge badge-primary px-2 py-1"><i class="fas fa-truck-loading mr-1"></i>Wholesale Distributor</span>
                                <small class="d-block text-muted mt-1">Case-only (Box/Sack) &bull; B2B</small>
                            <?php else: ?>
                                <span class="badge badge-success px-2 py-1"><i class="fas fa-shopping-basket mr-1"></i>Retail / Small Canteen</span>
                                <small class="d-block text-muted mt-1">Pack &amp; Box &bull; Instant Pay</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((float)($c['credit_limit'] ?? 0) > 0 || (float)($c['current_debt'] ?? 0) > 0): ?>
                                <div class="small font-weight-bold text-primary">Limit: <?= format_vnd($c['credit_limit'] ?? 0) ?></div>
                                <small class="<?= (float)($c['current_debt'] ?? 0) > 0 ? 'text-danger font-weight-bold' : 'text-muted' ?>">
                                    Debt: <?= format_vnd($c['current_debt'] ?? 0) ?>
                                </small>
                            <?php else: ?>
                                <span class="text-muted small">No Credit Line (Prepaid/COD)</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <small><i class="fas fa-envelope text-muted mr-1"></i><?= htmlspecialchars($c['email']) ?></small><br>
                            <small><i class="fas fa-phone text-muted mr-1"></i><?= htmlspecialchars($c['contact_phone'] ?: '—') ?></small>
                        </td>
                        <td>
                            <?php if ($c['status'] === 'active' || $c['status'] === 'approved'): ?>
                                <span class="badge badge-success px-2">Active</span>
                            <?php elseif ($c['status'] === 'pending'): ?>
                                <span class="badge badge-warning text-dark px-2 font-weight-bold"><i class="fas fa-clock mr-1"></i>Pending Approval</span>
                            <?php elseif ($c['status'] === 'banned' || $c['status'] === 'rejected'): ?>
                                <span class="badge badge-danger px-2"><?= ucfirst($c['status']) ?></span>
                            <?php else: ?>
                                <span class="badge badge-secondary px-2">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <button class="btn btn-sm btn-info mr-1" title="Edit Profile &amp; Credit Limit"
                                    onclick='openEditModal(<?= htmlspecialchars(json_encode($c), ENT_QUOTES, 'UTF-8') ?>)'>
                                <i class="fas fa-edit"></i>
                            </button>

                            <?php if ($c['status'] === 'pending'): ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                <input type="hidden" name="new_status" value="active">
                                <button type="submit" class="btn btn-sm btn-success mr-1" title="Approve &amp; Activate">
                                    <i class="fas fa-check"></i> Approve
                                </button>
                            </form>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Reject this application?');">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                <input type="hidden" name="new_status" value="rejected">
                                <button type="submit" class="btn btn-sm btn-outline-danger mr-1" title="Reject Application">
                                    <i class="fas fa-times"></i>
                                </button>
                            </form>
                            <?php endif; ?>

                            <?php if ($c['status'] === 'active' || $c['status'] === 'approved'): ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                <input type="hidden" name="new_status" value="banned">
                                <button type="submit" class="btn btn-sm btn-warning mr-1" title="Suspend / Ban account">
                                    <i class="fas fa-ban"></i>
                                </button>
                            </form>
                            <?php endif; ?>

                            <?php if (in_array($c['status'], ['banned', 'rejected', 'inactive'], true)): ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                <input type="hidden" name="new_status" value="active">
                                <button type="submit" class="btn btn-sm btn-success mr-1" title="Reactivate account">
                                    <i class="fas fa-unlock"></i>
                                </button>
                            </form>
                            <?php endif; ?>

                            <form method="POST" class="d-inline"
                                  onsubmit="return confirm('Delete customer &quot;<?= htmlspecialchars(addslashes($c['username'])) ?>&quot;?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Customer Modal -->
<div class="modal fade" id="addCustomerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-user-plus mr-2"></i>Add Customer / Distributor</h5>
                    <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Password</label>
                            <input type="password" name="password" class="form-control" placeholder="Default: 123456">
                            <small class="text-muted">Leave blank to use default password: 123456</small>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Buyer Tier <span class="text-danger">*</span></label>
                            <select name="role" id="add_role" class="form-control" required onchange="document.getElementById('add_credit_limit').value = (this.value === 'distributor' ? 20000000 : 0);">
                                <option value="distributor">Wholesale Distributor (Tier 1 - Bulk Box/Sack)</option>
                                <option value="buyer_canteen">Retail / Small Canteen Buyer (Tier 2 - Pack/Box)</option>
                            </select>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Organization / Company Name</label>
                            <input type="text" name="institution_name" class="form-control" placeholder="e.g. Dong Khoi Partner Co.">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-primary">Trade Credit Limit (VND)</label>
                            <input type="number" step="500000" min="0" name="credit_limit" id="add_credit_limit" class="form-control" value="20000000">
                            <small class="text-muted">Set 0 for prepaid/retail accounts.</small>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Phone Number</label>
                            <input type="text" name="contact_phone" class="form-control">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Status</label>
                            <select name="status" class="form-control">
                                <option value="active">Active</option>
                                <option value="pending">Pending (Awaiting Approval)</option>
                                <option value="inactive">Inactive (Suspended)</option>
                            </select>
                        </div>
                        <div class="col-md-12 form-group">
                            <label class="font-weight-bold">Warehouse / Shipping Address</label>
                            <textarea name="shipping_address" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-admin"><i class="fas fa-save mr-1"></i> Save Account</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Edit Customer Modal -->
<div class="modal fade" id="editCustomerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="POST">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-edit mr-2"></i>Edit Account &amp; Credit Settings</h5>
                    <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" id="edit_username" class="form-control" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" id="edit_email" class="form-control" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">New Password (Optional)</label>
                            <input type="password" name="password" class="form-control" placeholder="Leave blank to keep current">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Buyer Tier <span class="text-danger">*</span></label>
                            <select name="role" id="edit_role" class="form-control" required>
                                <option value="distributor">Wholesale Distributor (Tier 1 - Bulk Box/Sack)</option>
                                <option value="buyer_canteen">Retail / Small Canteen Buyer (Tier 2 - Pack/Box)</option>
                            </select>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Organization / Company Name</label>
                            <input type="text" name="institution_name" id="edit_inst" class="form-control">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold text-primary">Trade Credit Limit (VND)</label>
                            <input type="number" step="500000" min="0" name="credit_limit" id="edit_credit_limit" class="form-control">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Phone Number</label>
                            <input type="text" name="contact_phone" id="edit_phone" class="form-control">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Status</label>
                            <select name="status" id="edit_status" class="form-control">
                                <option value="active">Active</option>
                                <option value="approved">Approved</option>
                                <option value="pending">Pending (Awaiting Approval)</option>
                                <option value="inactive">Inactive (Suspended)</option>
                                <option value="banned">Banned</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-12 form-group">
                            <label class="font-weight-bold">Warehouse / Shipping Address</label>
                            <textarea name="shipping_address" id="edit_address" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info text-white"><i class="fas fa-save mr-1"></i> Update Account</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function openEditModal(customer) {
    document.getElementById('edit_id').value = customer.id;
    document.getElementById('edit_username').value = customer.username;
    document.getElementById('edit_email').value = customer.email;
    document.getElementById('edit_role').value = customer.role;
    document.getElementById('edit_inst').value = customer.institution_name || '';
    document.getElementById('edit_credit_limit').value = parseFloat(customer.credit_limit || 0);
    document.getElementById('edit_phone').value = customer.contact_phone || '';
    document.getElementById('edit_address').value = customer.shipping_address || '';
    document.getElementById('edit_status').value = customer.status;

    $('#editCustomerModal').modal('show');
}
</script>

<?php include __DIR__ . '/footer.php'; ?>
