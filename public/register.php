<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
// register.php - Two-Tier User Registration (Retail Buyer vs Wholesale Distributor)
require_once ROOT_PATH . '/app/config/db_connect.php';
session_start();

// If already logged in, redirect to account
if (isset($_SESSION['user_id'])) {
    header('Location: my-account.php');
    exit;
}

$errors = [];
$account_type = $_POST['account_type'] ?? 'buyer_canteen';
if (!in_array($account_type, ['buyer_canteen', 'distributor'], true)) {
    $account_type = 'buyer_canteen';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name             = trim($_POST['name'] ?? '');
    $institution_name = trim($_POST['institution_name'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $password         = $_POST['password'] ?? '';
    $confirm          = $_POST['confirm'] ?? '';
    $phone            = trim($_POST['phone'] ?? '');
    $address          = trim($_POST['address'] ?? '');

    // Validation
    if ($name === '') {
        $errors[] = 'Please enter your full name or username.';
    }
    if ($account_type === 'distributor' && $institution_name === '') {
        $errors[] = 'Organization / Company Name is required for Wholesale Distributor accounts.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($phone === '') {
        $errors[] = 'Please enter your contact phone number.';
    }
    if ($address === '') {
        $errors[] = 'Please enter your delivery / warehouse address.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (empty($errors)) {
        $conn = getDbConnection();
        // Check duplicate email or username
        $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1');
        $stmt->bind_param('ss', $email, $name);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            $errors[] = 'An account with this email or username already exists.';
        }
        $stmt->close();
    }

    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        // Retail Buyer (User 2): active immediately, credit_limit = 0
        // Distributor (User 1): pending admin approval & credit evaluation, credit_limit = 0 until approved
        $init_status = ($account_type === 'distributor') ? 'pending' : 'active';
        $init_credit = 0.00;

        $stmt = $conn->prepare(
            'INSERT INTO users (username, email, password, role, institution_name, credit_limit, current_debt, security_deposit, contact_phone, shipping_address, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 0.00, 0.00, ?, ?, ?, NOW())'
        );
        $stmt->bind_param('sssssdsss', $name, $email, $hash, $account_type, $institution_name, $init_credit, $phone, $address, $init_status);

        if ($stmt->execute()) {
            $new_user_id = $stmt->insert_id;
            $stmt->close();

            if ($account_type === 'distributor') {
                // Notify Admin via internal messages if table exists
                $chk_msg = $conn->query("SHOW TABLES LIKE 'messages'");
                if ($chk_msg && $chk_msg->num_rows > 0) {
                    $subj = "[New Distributor Application] $institution_name ($name)";
                    $body = "A new Wholesale Distributor partner has applied for B2B access:\n"
                          . "- Applicant: $name\n"
                          . "- Organization: $institution_name\n"
                          . "- Email: $email | Phone: $phone\n"
                          . "- Warehouse Address: $address\n\n"
                          . "Please review and approve this account in Admin -> Customers to activate wholesale pricing and institutional credit.";
                    $m_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, body, created_at) VALUES (?, 1, ?, ?, NOW())");
                    if ($m_stmt) {
                        $m_stmt->bind_param("iss", $new_user_id, $subj, $body);
                        $m_stmt->execute();
                        $m_stmt->close();
                    }
                }
                $conn->close();
                $_SESSION['flash_register_pending'] = "Your Wholesale Distributor application for \"$institution_name\" has been submitted! Our Administration team will verify your business details and activate your wholesale credit account shortly.";
                header('Location: login.php');
                exit;
            }

            // Retail / Small Canteen Buyer: Auto-login immediately
            $conn->close();
            $_SESSION['user_id']   = $new_user_id;
            $_SESSION['user_name'] = $name;
            $_SESSION['role']      = $account_type;
            $_SESSION['status']    = $init_status;
            header('Location: my-account.php');
            exit;
        } else {
            $errors[] = 'System error while creating account. Please try again.';
            $stmt->close();
            $conn->close();
        }
    }
}

$page_name = 'register';
$page_title = 'Register - Dong Khoi Store';
include INCLUDES_PATH . '/header.php';
?>

    <!-- Start All Title Box -->
    <div class="all-title-box">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <h2>Create Account</h2>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Home</a></li>
                        <li class="breadcrumb-item active">Register</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <!-- End All Title Box -->

    <!-- Start Register Form -->
    <div class="cart-box-main">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-7 col-md-9">
                    <div class="auth-card">
                        <div class="auth-card-header">
                            <div class="auth-icon">
                                <i class="fa fa-user-plus"></i>
                            </div>
                            <h3>Join Dong Khoi Store</h3>
                            <p>Select your buyer profile to get tailored packaging &amp; fulfillment options</p>
                        </div>

                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    <?php foreach ($errors as $err): ?>
                                        <li><?= htmlspecialchars($err) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="<?= BASE_URL ?>/public/register.php" class="auth-form">
                            <!-- Account Tier Selector -->
                            <div class="form-group mb-4">
                                <label class="font-weight-bold d-block mb-2"><i class="fas fa-layer-group text-primary mr-1"></i> Select Account Tier <span class="text-danger">*</span></label>
                                <div class="row">
                                    <div class="col-md-6 mb-2 mb-md-0">
                                        <label class="d-block p-3 rounded border h-100 mb-0 tier-card" id="card-tier-retail" style="cursor:pointer; transition: all .2s;">
                                            <div class="custom-control custom-radio">
                                                <input type="radio" id="tier_retail" name="account_type" value="buyer_canteen" class="custom-control-input" <?= $account_type === 'buyer_canteen' ? 'checked' : '' ?> onchange="toggleAccountTier()">
                                                <span class="custom-control-label font-weight-bold text-dark">Retail / Small Canteen</span>
                                            </div>
                                            <small class="text-muted d-block mt-2" style="line-height: 1.45;">
                                                <i class="fas fa-bolt text-success mr-1"></i> <strong>Instant activation.</strong> Order flexible small quantities (Packs, Trays, or Boxes) with GHN Express &amp; instant checkout.
                                            </small>
                                        </label>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="d-block p-3 rounded border h-100 mb-0 tier-card" id="card-tier-dist" style="cursor:pointer; transition: all .2s;">
                                            <div class="custom-control custom-radio">
                                                <input type="radio" id="tier_dist" name="account_type" value="distributor" class="custom-control-input" <?= $account_type === 'distributor' ? 'checked' : '' ?> onchange="toggleAccountTier()">
                                                <span class="custom-control-label font-weight-bold text-primary">Wholesale Distributor</span>
                                            </div>
                                            <small class="text-muted d-block mt-2" style="line-height: 1.45;">
                                                <i class="fas fa-truck-loading text-primary mr-1"></i> <strong>Bulk case distribution.</strong> Full-case (Box/Sack) management, deeper volume discounts, fleet batch releases &amp; 30-day monthly trade credit (due 18:00 on the 5th).
                                            </small>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="reg-name"><i class="fa fa-user"></i> Full Name / Username <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="reg-name" name="name" placeholder="Enter your full name or account username" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
                            </div>

                            <div class="form-group" id="institution-group">
                                <label for="reg-inst"><i class="fa fa-building"></i> Organization / Company Name <span class="text-danger" id="inst-req-star" style="display:none;">*</span></label>
                                <input type="text" class="form-control" id="reg-inst" name="institution_name" placeholder="e.g. Minh Phat Wholesale Distribution Co., Ltd." value="<?= htmlspecialchars($_POST['institution_name'] ?? '') ?>">
                                <small class="text-muted" id="inst-help-text">Optional for individual retail buyers; required for Wholesale Distributors.</small>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label for="reg-email"><i class="fa fa-envelope"></i> Email <span class="text-danger">*</span></label>
                                    <input type="email" class="form-control" id="reg-email" name="email" placeholder="Enter your email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                                </div>
                                <div class="form-group col-md-6">
                                    <label for="reg-phone"><i class="fa fa-phone"></i> Phone Number <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="reg-phone" name="phone" placeholder="Enter your phone number" required value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="reg-address"><i class="fa fa-map-marker-alt"></i> Delivery / Warehouse Address (Can Tho City) <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="reg-address" name="address" placeholder="Street address, Ward, District, Can Tho City" required value="<?= htmlspecialchars($_POST['address'] ?? '') ?>">
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label for="reg-password"><i class="fa fa-lock"></i> Password <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" id="reg-password" name="password" placeholder="Minimum 6 characters" required>
                                </div>
                                <div class="form-group col-md-6">
                                    <label for="reg-confirm"><i class="fa fa-check-circle"></i> Confirm Password <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" id="reg-confirm" name="confirm" placeholder="Re-enter password" required>
                                </div>
                            </div>

                            <div id="dist-approval-notice" class="alert alert-info small py-2 px-3 mb-3" style="display:none;">
                                <i class="fas fa-info-circle mr-1"></i> <strong>Distributor Onboarding Policy:</strong> Wholesale Distributor accounts undergo quick business verification by Dong Khoi Store Administration before wholesale bulk pricing, standing contracts, and credit limits are unlocked.
                            </div>

                            <button type="submit" class="btn btn-primary btn-block btn-auth" id="btn-submit-register">
                                <i class="fa fa-user-plus"></i> Create Account
                            </button>
                        </form>

                        <div class="auth-footer">
                            <p>Already have an account? <a href="<?= BASE_URL ?>/public/login.php">Log in now</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- End Register Form -->

<script>
function toggleAccountTier() {
    var isDist = document.getElementById('tier_dist').checked;
    var cardRetail = document.getElementById('card-tier-retail');
    var cardDist   = document.getElementById('card-tier-dist');
    var instInput  = document.getElementById('reg-inst');
    var instStar   = document.getElementById('inst-req-star');
    var notice     = document.getElementById('dist-approval-notice');
    var submitBtn  = document.getElementById('btn-submit-register');

    if (isDist) {
        cardDist.style.borderColor = '#0b74e5';
        cardDist.style.background  = '#eff6ff';
        cardRetail.style.borderColor = '#dee2e6';
        cardRetail.style.background  = '#ffffff';
        instInput.required = true;
        instStar.style.display = 'inline';
        notice.style.display = 'block';
        submitBtn.innerHTML = '<i class="fas fa-briefcase mr-1"></i> Submit Distributor Application';
    } else {
        cardRetail.style.borderColor = '#0b74e5';
        cardRetail.style.background  = '#f8fafc';
        cardDist.style.borderColor = '#dee2e6';
        cardDist.style.background  = '#ffffff';
        instInput.required = false;
        instStar.style.display = 'none';
        notice.style.display = 'none';
        submitBtn.innerHTML = '<i class="fa fa-user-plus mr-1"></i> Create Retail Buyer Account';
    }
}
document.addEventListener('DOMContentLoaded', toggleAccountTier);
</script>

<?php include INCLUDES_PATH . '/footer.php'; ?>
