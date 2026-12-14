<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
// login.php - User login page with strict B2B account status enforcement
require_once ROOT_PATH . '/app/config/db_connect.php';
session_start();

$blocked_statuses = ['rejected', 'banned', 'inactive', 'pending'];

// Handle blocked/rejected status from header redirect
if (isset($_GET['rejected']) || isset($_GET['blocked']) || (isset($_SESSION['status']) && in_array($_SESSION['status'], $blocked_statuses, true))) {
    $prev_status = $_SESSION['status'] ?? 'rejected';
    $_SESSION = [];
    if (session_id()) { session_destroy(); }
    session_start();
    if ($prev_status === 'pending') {
        $flash_warning = 'Your Wholesale Distributor account is currently awaiting Administrator approval. Please wait for verification or contact Hotline 09 730 25 730.';
    } else {
        $flash_warning = 'Your account has been suspended, rejected, or disabled by Dong Khoi Store Administration. Please contact Hotline 09 730 25 730 for assistance.';
    }
}

$flash_success = $_SESSION['flash_register_pending'] ?? '';
unset($_SESSION['flash_register_pending']);

// If already logged in, redirect to account or target redirect
$redirect = $_REQUEST['redirect'] ?? '';
if (isset($_SESSION['user_id'])) {
    if (!empty($redirect) && (strpos($redirect, BASE_URL) === 0 || strpos($redirect, '/') === 0)) {
        header('Location: ' . $redirect);
    } else {
        header('Location: my-account.php');
    }
    exit;
}

if (!isset($flash_warning)) {
    $flash_warning = $_SESSION['flash_warning'] ?? '';
    unset($_SESSION['flash_warning']);
}

$errors = [];
// Handle Auto-Login via Token
if (isset($_GET['token']) && !empty($_GET['token'])) {
    $token = $_GET['token'];
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT id, username, role, status FROM users WHERE login_token = ?");
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows === 1) {
        $stmt->bind_result($id, $name, $role, $status);
        $stmt->fetch();

        if ($role !== 'admin' && in_array($status, $blocked_statuses, true)) {
            if ($status === 'pending') {
                $errors[] = 'Your Wholesale Distributor application is still pending Administrator approval.';
            } else {
                $errors[] = 'Your account is currently suspended or rejected. Please contact Hotline 09 730 25 730.';
            }
        } else {
            $_SESSION['user_id']   = $id;
            $_SESSION['user_name'] = $name;
            $_SESSION['role']      = $role;
            $_SESSION['status']    = $status;

            if ($role === 'admin') {
                header('Location: ../admin/dashboard.php');
            } else {
                header('Location: ../index.php');
            }
            exit;
        }
    } else {
        $errors[] = 'Invalid or expired login link.';
    }
    $stmt->close();
    $conn->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_input = trim($_POST['email'] ?? '');
    $password    = $_POST['password'] ?? '';

    if (empty($login_input)) {
        $errors[] = 'Please enter your email or username.';
    }
    if (empty($password)) {
        $errors[] = 'Please enter your password.';
    }

    if (empty($errors)) {
        $conn = getDbConnection();
        $stmt = $conn->prepare("SELECT id, username, password, role, status FROM users WHERE email = ? OR username = ? LIMIT 1");
        $stmt->bind_param('ss', $login_input, $login_input);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows === 1) {
            $stmt->bind_result($id, $name, $hash, $role, $status);
            $stmt->fetch();
            if (password_verify($password, $hash)) {
                if ($role !== 'admin' && $status === 'pending') {
                    $flash_warning = 'Your Wholesale Distributor application is pending review by Dong Khoi Store Administration. You will be able to sign in once approved.';
                } elseif ($role !== 'admin' && in_array($status, ['rejected', 'banned', 'inactive'], true)) {
                    $errors[] = 'Your account is currently ' . htmlspecialchars($status) . '. Please contact Hotline 09 730 25 730 for support.';
                } else {
                    $target = $_REQUEST['redirect'] ?? '';
                    if ($role === 'admin') {
                        // Seed an independent Admin session file + cookie so Admin & Buyer tabs never collide!
                        $existingAdminSid = $_COOKIE['DONGKHOI_ADMIN_SID'] ?? '';
                        $buyerSid = session_id();
                        session_write_close();
                        session_name('DONGKHOI_ADMIN_SID');
                        if (!empty($existingAdminSid) && $existingAdminSid !== $buyerSid && preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $existingAdminSid)) {
                            session_id($existingAdminSid);
                        } else {
                            session_id(session_create_id());
                        }
                        session_start();
                        $_SESSION['user_id']   = $id;
                        $_SESSION['user_name'] = $name;
                        $_SESSION['role']      = $role;
                        $_SESSION['status']    = $status;

                        if (!empty($target) && (strpos($target, BASE_URL) === 0 || (strpos($target, '/') === 0 && strpos($target, '//') !== 0))) {
                            header('Location: ' . $target);
                            exit;
                        }
                        header('Location: ../admin/dashboard.php');
                        exit;
                    }

                    $_SESSION['user_id']   = $id;
                    $_SESSION['user_name'] = $name;
                    $_SESSION['role']      = $role;
                    $_SESSION['status']    = $status;

                    if (!empty($target) && (strpos($target, BASE_URL) === 0 || (strpos($target, '/') === 0 && strpos($target, '//') !== 0))) {
                        header('Location: ' . $target);
                        exit;
                    }

                    header('Location: ../index.php');
                    exit;
                }
            } else {
                $errors[] = 'Incorrect password.';
            }
        } else {
            $errors[] = 'No account found with that email or username.';
        }
        $stmt->close();
        $conn->close();
    }
}

$page_name = 'login';
$page_title = 'Login - Dong Khoi Store';
include INCLUDES_PATH . '/header.php';
?>

    <!-- Start All Title Box -->
    <div class="all-title-box">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <h2>Login</h2>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Home</a></li>
                        <li class="breadcrumb-item active">Login</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <!-- End All Title Box -->

    <!-- Start Login Form -->
    <div class="cart-box-main">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-5 col-md-7">
                    <div class="auth-card">
                        <div class="auth-card-header">
                            <div class="auth-icon">
                                <i class="fa fa-sign-in-alt"></i>
                            </div>
                            <h3>Welcome Back!</h3>
                            <p>Sign in to access retail &amp; B2B distribution services</p>
                        </div>

                        <?php if (!empty($flash_success)): ?>
                            <div class="alert alert-success">
                                <i class="fa fa-check-circle mr-1"></i> <?= htmlspecialchars($flash_success) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($flash_warning)): ?>
                            <div class="alert alert-warning">
                                <i class="fa fa-info-circle mr-1"></i> <?= htmlspecialchars($flash_warning) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    <?php foreach ($errors as $e): ?>
                                        <li><?= htmlspecialchars($e) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="<?= BASE_URL ?>/public/login.php" class="auth-form">
                            <?php if (!empty($redirect)): ?>
                                <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
                            <?php endif; ?>
                            <div class="form-group">
                                <label for="login-email"><i class="fa fa-user"></i> Email or Username</label>
                                <input type="text" class="form-control" id="login-email" name="email" placeholder="Enter your email or username" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" autocomplete="username">
                            </div>
                            <div class="form-group">
                                <label for="login-password"><i class="fa fa-lock"></i> Password</label>
                                <input type="password" class="form-control" id="login-password" name="password" placeholder="Enter your password" required>
                            </div>
                            <button type="submit" class="btn btn-primary btn-block btn-auth">
                                <i class="fa fa-sign-in-alt"></i> Login
                            </button>
                        </form>

                        <div class="auth-footer">
                            <p>Don't have an account? <a href="<?= BASE_URL ?>/public/register.php">Register now</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- End Login Form -->

<?php include INCLUDES_PATH . '/footer.php'; ?>
