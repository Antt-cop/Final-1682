<?php
$page_name  = 'billing_statements';
$page_title = 'Công Nợ & Sao Kê Quyết Toán B2B - Quản Trị Hệ Thống';
require_once __DIR__ . '/header.php';
require_once ROOT_PATH . '/app/services/CreditManagementService.php';
require_once ROOT_PATH . '/app/services/BillingStatementService.php';

$creditService = new CreditManagementService($conn);
$billingService = new BillingStatementService($conn);

$message = '';
$messageType = 'success';

// Xử lý các thao tác POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'generate_statement') {
        $userId = intval($_POST['user_id'] ?? 0);
        $start = trim($_POST['cycle_start'] ?? '');
        $end = trim($_POST['cycle_end'] ?? '');
        $newSoaId = $billingService->generateCycleStatement($userId, $start, $end);
        if ($newSoaId) {
            $message = "Đã tạo thành công Bảng kê quyết toán #$newSoaId cho khách hàng #$userId.";
        } else {
            $message = "Không tìm thấy đơn hàng công nợ chưa quyết toán cho khách hàng #$userId trong khoảng thời gian từ $start đến $end.";
            $messageType = 'warning';
        }
    } elseif ($action === 'settle_statement') {
        $statementId = intval($_POST['statement_id'] ?? 0);
        $amount = floatval($_POST['amount'] ?? 0);
        $method = trim($_POST['payment_method'] ?? 'bank_transfer');
        if ($billingService->settleStatement($statementId, $method, $amount)) {
            $message = "Bảng kê #$statementId đã được quyết toán thành công. Dư nợ công nợ của khách hàng đã được cập nhật!";
        } else {
            $message = "Quyết toán bảng kê thất bại.";
            $messageType = 'danger';
        }
    } elseif ($action === 'update_credit_limit') {
        $targetUserId = intval($_POST['user_id'] ?? 0);
        $newLimit = floatval($_POST['credit_limit'] ?? 0);
        if ($creditService->updateCreditLimit($targetUserId, $newLimit)) {
            $message = "Hạn mức tín dụng cho khách hàng #$targetUserId đã được cập nhật thành " . format_vnd($newLimit) . " thành công.";
        } else {
            $message = "Cập nhật hạn mức tín dụng thất bại.";
            $messageType = 'danger';
        }
    }
}

// Chỉ số tài chính tổng hợp
$totalCreditLineRes = $conn->query("SELECT SUM(credit_limit) AS total_line, SUM(current_debt) AS total_debt, SUM(security_deposit) AS total_deposit FROM users WHERE role = 'buyer_canteen'");
$metrics = $totalCreditLineRes->fetch_assoc();
$totalCreditLine = (float)($metrics['total_line'] ?? 0);
$totalCurrentDebt = (float)($metrics['total_debt'] ?? 0);
$totalDeposit = (float)($metrics['total_deposit'] ?? 0);
$exposurePercent = $totalCreditLine > 0 ? round(($totalCurrentDebt / $totalCreditLine) * 100, 1) : 0;

// Lấy danh sách tất cả Bảng kê quyết toán
$statementsRes = $conn->query("
    SELECT s.*, u.username, u.institution_name, u.contact_phone, a.agreement_code,
           COUNT(o.id) AS attached_orders_count
    FROM billing_statements s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN standing_agreements a ON s.agreement_id = a.id
    LEFT JOIN orders o ON o.statement_id = s.id
    GROUP BY s.id
    ORDER BY s.id DESC
");

// Lấy danh sách Người mua B2B để quản lý hạn mức tín dụng
$buyersRes = $conn->query("
    SELECT id, username, email, institution_name, credit_limit, current_debt, security_deposit 
    FROM users 
    WHERE role = 'buyer_canteen'
    ORDER BY credit_limit DESC
");
?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="font-weight-bold text-dark"><i class="fas fa-file-invoice-dollar text-primary mr-2"></i> Quản Lý Công Nợ & Bảng Kê Quyết Toán B2B</h2>
            <p class="text-muted mb-0">Quản lý hạn mức tín dụng cơ quan / trường học, chu kỳ đối soát công nợ và quyết toán thanh toán.</p>
        </div>
        <div>
            <button class="btn btn-primary font-weight-bold" data-toggle="modal" data-target="#generateSoaModal">
                <i class="fas fa-plus mr-1"></i> Tạo Bảng Kê Quyết Toán (SOA)
            </button>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
            <i class="fas fa-info-circle mr-1"></i> <?= htmlspecialchars($message) ?>
            <button type="button" class="close" data-dismiss="alert">&times;</button>
        </div>
    <?php endif; ?>

    <!-- 1. Thẻ chỉ số tổng quan -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm p-3 text-center" style="border-radius: 12px; background: #ffffff;">
                <span class="text-muted small font-weight-bold">TỔNG HẠN MỨC TÍN DỤNG B2B</span>
                <h3 class="font-weight-bold text-primary mt-2 mb-0"><?= format_vnd($totalCreditLine) ?></h3>
                <small class="text-muted mt-1">Toàn bộ đối tác căn tin</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm p-3 text-center" style="border-radius: 12px; background: #ffffff;">
                <span class="text-muted small font-weight-bold">TỔNG DƯ NỢ CÔNG NỢ HIỆN TẠI</span>
                <h3 class="font-weight-bold text-danger mt-2 mb-0"><?= format_vnd($totalCurrentDebt) ?></h3>
                <small class="text-danger font-weight-bold mt-1">Tỷ lệ sử dụng hạn mức <?= $exposurePercent ?>%</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm p-3 text-center" style="border-radius: 12px; background: #ffffff;">
                <span class="text-muted small font-weight-bold">TIỀN KÝ QUỸ ĐẢM BẢO</span>
                <h3 class="font-weight-bold text-success mt-2 mb-0"><?= format_vnd($totalDeposit) ?></h3>
                <small class="text-success font-weight-bold mt-1">Ký quỹ an toàn 100%</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm p-3 text-center" style="border-radius: 12px; background: #ffffff;">
                <span class="text-muted small font-weight-bold">HẠN MỨC CÒN LẠI KHẢ DỤNG</span>
                <h3 class="font-weight-bold text-info mt-2 mb-0"><?= format_vnd(max(0, $totalCreditLine - $totalCurrentDebt)) ?></h3>
                <small class="text-info font-weight-bold mt-1">Sẵn sàng cấp hàng bổ sung</small>
            </div>
        </div>
    </div>

    <!-- 2. Bảng kê quyết toán định kỳ -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-list-alt text-primary mr-2"></i> Bảng Kê Quyết Toán Định Kỳ (Đối Soát Công Nợ)</h5>
            <span class="badge badge-primary">Hóa Đơn Tổng Hợp</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="thead-light small text-uppercase font-weight-bold">
                        <tr>
                            <th>Mã bảng kê</th>
                            <th>Đối tác / Cơ quan</th>
                            <th>Kỳ đối soát</th>
                            <th>Đơn hàng</th>
                            <th>Tổng tiền phải trả</th>
                            <th>Đã thanh toán</th>
                            <th>Hạn thanh toán</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($statementsRes && $statementsRes->num_rows > 0): ?>
                            <?php while ($s = $statementsRes->fetch_assoc()): ?>
                            <tr>
                                <td class="font-weight-bold text-dark">
                                    <i class="fas fa-file-invoice text-secondary mr-1"></i> <?= htmlspecialchars($s['statement_code']) ?>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($s['institution_name'] ?: $s['username']) ?></strong>
                                    <?php if ($s['agreement_code']): ?>
                                        <span class="badge badge-light border ml-1">#<?= htmlspecialchars($s['agreement_code']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?= date('d/m/Y', strtotime($s['cycle_start'])) ?> - <?= date('d/m/Y', strtotime($s['cycle_end'])) ?>
                                </td>
                                <td>
                                    <span class="badge badge-pill badge-info"><?= (int)$s['attached_orders_count'] ?> đơn hàng</span>
                                </td>
                                <td class="font-weight-bold text-danger">
                                    <?= format_vnd($s['total_amount']) ?>
                                </td>
                                <td class="font-weight-bold text-success">
                                    <?= format_vnd($s['paid_amount']) ?>
                                </td>
                                <td class="small font-weight-bold">
                                    <?= date('d/m/Y', strtotime($s['due_date'])) ?>
                                </td>
                                <td>
                                    <?php if ($s['status'] === 'settled'): ?>
                                        <span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i> Đã quyết toán</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning text-dark"><i class="fas fa-clock mr-1"></i> Chưa thanh toán</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($s['status'] !== 'settled'): ?>
                                        <button class="btn btn-sm btn-outline-success font-weight-bold" data-toggle="modal" data-target="#settleModal<?= $s['id'] ?>" title="Quyết toán công nợ">
                                            <i class="fas fa-check-double mr-1"></i> Quyết toán
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted small"><i class="fas fa-lock mr-1"></i> Đã chốt sổ</span>
                                    <?php endif; ?>
                                </td>
                            </tr>

                            <!-- Modal Quyết toán -->
                            <div class="modal fade" id="settleModal<?= $s['id'] ?>" tabindex="-1" role="dialog" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered" role="document">
                                    <div class="modal-content" style="border-radius: 12px;">
                                        <div class="modal-header bg-success text-white" style="border-radius: 12px 12px 0 0;">
                                            <h5 class="modal-title font-weight-bold text-white mb-0">Xác Nhận Quyết Toán Cho <?= htmlspecialchars($s['statement_code']) ?></h5>
                                            <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
                                        </div>
                                        <form action="billing-statements.php" method="POST">
                                            <input type="hidden" name="action" value="settle_statement">
                                            <input type="hidden" name="statement_id" value="<?= $s['id'] ?>">
                                            <div class="modal-body p-4">
                                                <div class="form-group mb-3">
                                                    <label class="font-weight-bold">Số tiền quyết toán (VNĐ):</label>
                                                    <input type="number" step="0.01" name="amount" class="form-control" value="<?= (float)$s['total_amount'] - (float)$s['paid_amount'] ?>" required>
                                                </div>
                                                <div class="form-group mb-3">
                                                    <label class="font-weight-bold">Phương thức thanh toán:</label>
                                                    <select name="payment_method" class="form-control">
                                                        <option value="bank_transfer">Chuyển khoản trực tiếp (Có hóa đơn VAT)</option>
                                                        <option value="momo">Ví doanh nghiệp MoMo B2B</option>
                                                        <option value="corporate_check">Ủy nhiệm chi / Séc ngân hàng cơ quan</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px;">
                                                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Hủy bỏ</button>
                                                <button type="submit" class="btn btn-success btn-sm font-weight-bold"><i class="fas fa-check mr-1"></i> Xác Nhận Quyết Toán</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">
                                    <i class="fas fa-file-invoice fa-2x mb-2 d-block text-muted"></i>
                                    Chưa có bảng kê quyết toán nào được tạo. Nhấp vào "Tạo Bảng Kê Quyết Toán (SOA)" để bắt đầu.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 3. Quản lý hạn mức tín dụng của đối tác mua sỉ -->
    <div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fas fa-users-cog text-primary mr-2"></i> Hạn Mức Tín Dụng & Tiền Ký Quỹ Của Đối Tác Mua Sỉ (Căn Tin B2B)</h5>
            <span class="badge badge-light border">Quản Trị Rủi Ro Tín Dụng B2B</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="thead-light small text-uppercase font-weight-bold">
                        <tr>
                            <th>Tài khoản người mua sỉ</th>
                            <th>Cơ quan / Căn tin trường học</th>
                            <th>Hạn mức tín dụng</th>
                            <th>Dư nợ hiện tại</th>
                            <th>Hạn mức còn lại</th>
                            <th>Tiền ký quỹ</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($buyersRes && $buyersRes->num_rows > 0): ?>
                            <?php while ($buyer = $buyersRes->fetch_assoc()): ?>
                            <?php 
                            $bLimit = (float)$buyer['credit_limit'];
                            $bDebt = (float)$buyer['current_debt'];
                            $bAvail = max(0, $bLimit - $bDebt);
                            ?>
                            <tr>
                                <td class="font-weight-bold text-dark"><?= htmlspecialchars($buyer['username']) ?></td>
                                <td><?= htmlspecialchars($buyer['institution_name'] ?: 'Căn tin độc lập') ?></td>
                                <td class="font-weight-bold text-primary"><?= format_vnd($bLimit) ?></td>
                                <td class="font-weight-bold text-danger"><?= format_vnd($bDebt) ?></td>
                                <td class="font-weight-bold text-success"><?= format_vnd($bAvail) ?></td>
                                <td class="font-weight-bold text-dark"><?= format_vnd($buyer['security_deposit']) ?></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary font-weight-bold" data-toggle="modal" data-target="#creditModal<?= $buyer['id'] ?>">
                                        <i class="fas fa-edit mr-1"></i> Điều chỉnh
                                    </button>
                                </td>
                            </tr>

                            <!-- Modal Điều chỉnh hạn mức -->
                            <div class="modal fade" id="creditModal<?= $buyer['id'] ?>" tabindex="-1" role="dialog" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered" role="document">
                                    <div class="modal-content" style="border-radius: 12px;">
                                        <div class="modal-header bg-primary text-white" style="border-radius: 12px 12px 0 0;">
                                            <h5 class="modal-title font-weight-bold text-white mb-0">Điều Chỉnh Hạn Mức Tín Dụng: <?= htmlspecialchars($buyer['institution_name'] ?: $buyer['username']) ?></h5>
                                            <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
                                        </div>
                                        <form action="billing-statements.php" method="POST">
                                            <input type="hidden" name="action" value="update_credit_limit">
                                            <input type="hidden" name="user_id" value="<?= $buyer['id'] ?>">
                                            <div class="modal-body p-4">
                                                <div class="form-group mb-3">
                                                    <label class="font-weight-bold">Hạn mức tín dụng mới (VNĐ):</label>
                                                    <input type="number" step="1000000" name="credit_limit" class="form-control" value="<?= $bLimit ?>" required>
                                                </div>
                                                <small class="text-muted">Việc tăng hạn mức tín dụng cho phép đối tác cơ quan đặt các đơn hàng phát sinh có giá trị cao hơn mà không yêu cầu phải thanh toán trả trước ngay.</small>
                                            </div>
                                            <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px;">
                                                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Hủy bỏ</button>
                                                <button type="submit" class="btn btn-primary btn-sm font-weight-bold"><i class="fas fa-save mr-1"></i> Lưu Hạn Mức</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    Chưa có đối tác căn tin nào trong hệ thống.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tạo Bảng Kê Quyết Toán (SOA) -->
<div class="modal fade" id="generateSoaModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" style="border-radius: 12px;">
            <div class="modal-header bg-primary text-white" style="border-radius: 12px 12px 0 0;">
                <h5 class="modal-title font-weight-bold text-white mb-0">Tạo Bảng Kê Quyết Toán Định Kỳ (SOA)</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <form action="billing-statements.php" method="POST">
                <input type="hidden" name="action" value="generate_statement">
                <div class="modal-body p-4">
                    <div class="form-group mb-3">
                        <label class="font-weight-bold">Chọn đơn vị đối tác:</label>
                        <select name="user_id" class="form-control" required>
                            <?php 
                            $bList = $conn->query("SELECT id, username, institution_name FROM users WHERE role = 'buyer_canteen'");
                            while ($bRow = $bList->fetch_assoc()):
                            ?>
                                <option value="<?= $bRow['id'] ?>">
                                    <?= htmlspecialchars($bRow['institution_name'] ?: $bRow['username']) ?> (#<?= $bRow['id'] ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6 mb-3">
                            <label class="font-weight-bold">Ngày bắt đầu chu kỳ:</label>
                            <input type="date" name="cycle_start" class="form-control" value="<?= date('Y-m-01') ?>" required>
                        </div>
                        <div class="form-group col-md-6 mb-3">
                            <label class="font-weight-bold">Ngày kết thúc chu kỳ:</label>
                            <input type="date" name="cycle_end" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>
                    <small class="text-muted">Hệ thống sẽ quét toàn bộ các đợt giao hàng theo hợp đồng và đơn phát sinh đã hoàn tất trong chu kỳ này chưa được xuất hóa đơn để tổng hợp vào một Bảng kê quyết toán duy nhất.</small>
                </div>
                <div class="modal-footer bg-light" style="border-radius: 0 0 12px 12px;">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Hủy bỏ</button>
                    <button type="submit" class="btn btn-primary btn-sm font-weight-bold"><i class="fas fa-file-invoice mr-1"></i> Tạo Bảng Kê</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
