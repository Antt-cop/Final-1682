<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
$page_name = 'messages';
$page_title = 'My Messages - Dong Khoi Store';

session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/public/login.php');
    exit;
}

require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();

// Auto-create table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    subject VARCHAR(255) DEFAULT NULL,
    body TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sender (sender_id),
    INDEX idx_receiver (receiver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$user_id = intval($_SESSION['user_id']);

// Mark messages as read when viewing a conversation
$conv_with = isset($_GET['with']) ? intval($_GET['with']) : 0;
if ($conv_with > 0) {
    $conn->query("UPDATE messages SET is_read = 1 WHERE receiver_id = $user_id AND sender_id = $conv_with");
}

// Fetch all conversations (grouped by the other party)
$conv_sql = "
    SELECT 
        other_user,
        u.username,
        u.institution_name,
        MAX(m.created_at) as last_time,
        SUM(CASE WHEN m.receiver_id = $user_id AND m.is_read = 0 THEN 1 ELSE 0 END) as unread
    FROM (
        SELECT IF(sender_id = $user_id, receiver_id, sender_id) as other_user, id, created_at, receiver_id, is_read
        FROM messages
        WHERE sender_id = $user_id OR receiver_id = $user_id
    ) m
    JOIN users u ON u.id = m.other_user
    GROUP BY other_user
    ORDER BY last_time DESC
";
$conv_res = $conn->query($conv_sql);
$conversations = [];
if ($conv_res) {
    while ($row = $conv_res->fetch_assoc()) $conversations[] = $row;
}

// Fetch messages in current conversation
$thread = [];
if ($conv_with > 0) {
    $t_stmt = $conn->prepare("
        SELECT m.*, u.username as sender_name, u.institution_name as sender_inst
        FROM messages m JOIN users u ON u.id = m.sender_id
        WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
        ORDER BY m.created_at ASC
    ");
    $t_stmt->bind_param('iiii', $user_id, $conv_with, $conv_with, $user_id);
    $t_stmt->execute();
    $t_res = $t_stmt->get_result();
    while ($row = $t_res->fetch_assoc()) $thread[] = $row;

    // Get the other user info
    $ou_stmt = $conn->prepare("SELECT id, username, institution_name FROM users WHERE id = ? LIMIT 1");
    $ou_stmt->bind_param('i', $conv_with);
    $ou_stmt->execute();
    $other_user = $ou_stmt->get_result()->fetch_assoc();
}

// Fetch my dispute tickets
$tab = $_GET['tab'] ?? 'messages';
$my_disputes = [];
$chk_d = $conn->query("SHOW TABLES LIKE 'order_disputes'");
if ($chk_d && $chk_d->num_rows > 0) {
    $d_stmt = $conn->prepare("
        SELECT d.*, o.total_amount, o.order_type, o.batch_id
        FROM order_disputes d
        JOIN orders o ON o.id = d.order_id
        WHERE d.user_id = ?
        ORDER BY d.created_at DESC
    ");
    $d_stmt->bind_param("i", $user_id);
    $d_stmt->execute();
    $d_res = $d_stmt->get_result();
    while ($r = $d_res->fetch_assoc()) $my_disputes[] = $r;
    $d_stmt->close();
}

$issue_labels = [
    'missing_items' => 'Thiếu sản phẩm / Thiếu số lượng thùng/kiện',
    'damaged_goods' => 'Hàng hóa bị móp méo / Hư hại bao bì',
    'wrong_items'   => 'Giao sai sản phẩm / Sai quy cách so với đơn',
    'other'         => 'Vấn đề phát sinh khác'
];

include INCLUDES_PATH . '/header.php';
?>

    <!-- Title Box -->
    <div class="all-title-box">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <h2>Trung Tâm Tin Nhắn & Khiếu Nại B2B</h2>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Trang chủ</a></li>
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/public/my-account.php">Tài khoản</a></li>
                        <li class="breadcrumb-item active">Hỗ trợ & Khiếu nại</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="container my-5">
        <!-- Support Navigation Tabs -->
        <ul class="nav nav-pills mb-4" id="supportTabs">
            <li class="nav-item">
                <a class="nav-link <?= $tab !== 'tickets' ? 'active bg-success font-weight-bold shadow-sm' : 'text-dark bg-white border' ?>" href="messages.php">
                    <i class="fas fa-comments mr-2"></i> Tin nhắn trao đổi
                </a>
            </li>
            <li class="nav-item ml-2">
                <a class="nav-link <?= $tab === 'tickets' ? 'active bg-warning text-dark font-weight-bold shadow-sm' : 'text-dark bg-white border' ?>" href="messages.php?tab=tickets">
                    <i class="fas fa-exclamation-triangle mr-2 text-warning"></i> Phiếu khiếu nại đợt giao (Tickets)
                    <?php if (count($my_disputes) > 0): ?>
                        <span class="badge badge-dark ml-1"><?= count($my_disputes) ?></span>
                    <?php endif; ?>
                </a>
            </li>
        </ul>

        <?php if ($tab === 'tickets'): ?>
            <!-- DISPUTE TICKETS VIEW -->
            <div class="card shadow-sm border-0 rounded-lg">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="m-0 font-weight-bold text-dark">
                        <i class="fas fa-ticket-alt text-warning mr-2"></i> Danh Sách Phiếu Khiếu Nại & Báo Thiếu Hàng (<?= count($my_disputes) ?>)
                    </h5>
                    <a href="tracking.php" class="btn btn-sm btn-outline-success font-weight-bold">
                        <i class="fas fa-truck mr-1"></i> Đến trang Theo dõi đơn hàng
                    </a>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($my_disputes)): ?>
                        <div class="p-5 text-center text-muted">
                            <i class="fas fa-check-circle text-success fa-3x mb-3"></i>
                            <h5>Quý khách chưa gửi phiếu khiếu nại nào</h5>
                            <p class="small text-muted">Nếu đơn hàng nhận được có sai lệch số lượng hoặc hàng móp méo, quý khách có thể gửi báo cáo tại trang <a href="tracking.php">Theo dõi đơn hàng</a>.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 align-middle">
                                <thead class="bg-light">
                                    <tr>
                                        <th>Mã Phiếu</th>
                                        <th>Đơn Hàng</th>
                                        <th>Sự Cố</th>
                                        <th>Bằng Chứng</th>
                                        <th>Trạng Thái</th>
                                        <th>Phương Án Giải Quyết Của Kho</th>
                                        <th>Thời Gian</th>
                                        <th class="text-center">Thao Tác</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($my_disputes as $disp): ?>
                                        <?php 
                                             $st_badge = 'secondary';
                                             $st_text  = 'Chờ tiếp nhận';
                                             if ($disp['status'] === 'pending') { $st_badge = 'warning text-dark'; $st_text = 'Chờ kho đối soát'; }
                                             elseif ($disp['status'] === 'resolved_redeliver') { $st_badge = 'info'; $st_text = 'Đã duyệt giao bù'; }
                                             elseif ($disp['status'] === 'resolved_credit') { $st_badge = 'success'; $st_text = 'Đã khấu trừ công nợ'; }
                                             elseif ($disp['status'] === 'rejected') { $st_badge = 'danger'; $st_text = 'Đã từ chối'; }
                                        ?>
                                        <tr>
                                            <td><strong>#DISP-<?= str_pad($disp['id'], 4, '0', STR_PAD_LEFT) ?></strong></td>
                                            <td>
                                                <a href="tracking.php" class="font-weight-bold text-primary">
                                                    #<?= str_pad($disp['order_id'], 5, '0', STR_PAD_LEFT) ?>
                                                </a>
                                            </td>
                                            <td>
                                                <span class="badge badge-light border text-dark font-weight-bold">
                                                    <?= htmlspecialchars($issue_labels[$disp['issue_type']] ?? $disp['issue_type']) ?>
                                                </span>
                                                <div class="small text-muted mt-1" style="max-width: 240px;">
                                                    <?= htmlspecialchars($disp['details']) ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if (!empty($disp['evidence_image'])): ?>
                                                    <a href="<?= BASE_URL ?>/<?= htmlspecialchars($disp['evidence_image']) ?>" target="_blank" title="Xem ảnh">
                                                        <img src="<?= BASE_URL ?>/<?= htmlspecialchars($disp['evidence_image']) ?>" 
                                                             class="rounded border shadow-sm" 
                                                             style="width: 45px; height: 45px; object-fit: cover;" 
                                                             alt="Chứng từ">
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted small">Không đính kèm</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge badge-<?= $st_badge ?> px-2 py-1">
                                                    <?= $st_text ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($disp['status'] === 'pending'): ?>
                                                    <small class="text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Kho đang đối soát biên bản xe tải...</small>
                                                <?php elseif ($disp['status'] === 'resolved_redeliver'): ?>
                                                    <div class="small text-info font-weight-bold">
                                                        <i class="fas fa-truck mr-1"></i> Lịch giao bù: <?= date('d/m/Y', strtotime($disp['redelivery_date'])) ?>
                                                    </div>
                                                    <small class="text-muted"><?= htmlspecialchars($disp['resolution_note']) ?></small>
                                                <?php elseif ($disp['status'] === 'resolved_credit'): ?>
                                                    <div class="small text-success font-weight-bold">
                                                        <i class="fas fa-check-circle mr-1"></i> Giảm trừ: -<?= format_vnd($disp['deduction_amount']) ?>
                                                    </div>
                                                    <small class="text-muted"><?= htmlspecialchars($disp['resolution_note'] ?: 'Đã cập nhật vào công nợ') ?></small>
                                                <?php elseif ($disp['status'] === 'rejected'): ?>
                                                    <div class="small text-danger font-weight-bold">
                                                        <i class="fas fa-times mr-1"></i> Không được duyệt
                                                    </div>
                                                    <small class="text-muted"><?= htmlspecialchars($disp['resolution_note']) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td><small class="text-muted"><?= date('d/m/Y H:i', strtotime($disp['created_at'])) ?></small></td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-outline-primary font-weight-bold" 
                                                        onclick='openCustomerTicketModal(<?= htmlspecialchars(json_encode($disp), ENT_QUOTES, "UTF-8") ?>)'>
                                                    <i class="fas fa-eye mr-1"></i> Chi tiết
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Customer Ticket Detail Modal -->
            <div class="modal fade" id="customerTicketModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
                    <div class="modal-content" style="border-radius:12px; overflow:hidden;">
                        <div class="modal-header bg-dark text-white">
                            <h5 class="modal-title font-weight-bold">
                                <i class="fas fa-ticket-alt mr-2 text-warning"></i> Chi Tiết Phiếu Khiếu Nại <span id="ctm-ticket-code"></span>
                            </h5>
                            <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                        </div>
                        <div class="modal-body" id="ctm-body">
                            <!-- Populated dynamically via JS -->
                        </div>
                        <div class="modal-footer bg-light d-flex justify-content-between">
                            <a href="messages.php?with=1" class="btn btn-outline-success font-weight-bold">
                                <i class="fas fa-comments mr-1"></i> Nhắn Tin Trao Đổi Với Kho
                            </a>
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- CONVERSATIONS VIEW -->
            <div class="row" style="min-height: 500px;">

            <!-- Conversation List -->
            <div class="col-md-4 border-right pr-0">
                <div class="bg-white border rounded-left" style="overflow:hidden;">
                    <div class="p-3 border-bottom" style="background:#f8f9fa;">
                        <h6 class="mb-0"><i class="fas fa-inbox mr-2 text-success"></i> Conversations</h6>
                    </div>
                    <?php if (empty($conversations)): ?>
                        <div class="p-4 text-center text-muted">
                            <i class="fas fa-comment-slash fa-2x mb-2"></i>
                            <p>No conversations yet.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($conversations as $c): ?>
                        <?php $display = htmlspecialchars($c['institution_name'] ?: $c['username']); ?>
                        <?php $initials = substr(strtoupper($c['username']), 0, 2); ?>
                        <a href="?with=<?= $c['other_user'] ?>"
                           class="d-flex align-items-center p-3 border-bottom text-dark <?= $conv_with == $c['other_user'] ? 'bg-light' : '' ?>"
                           style="text-decoration:none;">
                            <div class="bg-success text-white rounded-circle d-flex align-items-center justify-content-center mr-3 flex-shrink-0"
                                 style="width:42px;height:42px;font-weight:bold;font-size:13px;">
                                <?= $initials ?>
                            </div>
                            <div class="flex-grow-1 overflow-hidden">
                                <div class="d-flex justify-content-between">
                                    <strong style="font-size:14px;"><?= $display ?></strong>
                                    <?php if ($c['unread'] > 0): ?>
                                    <span class="badge badge-danger" style="font-size:11px;"><?= $c['unread'] ?></span>
                                    <?php endif; ?>
                                </div>
                                <small class="text-muted"><?= date('d/m H:i', strtotime($c['last_time'])) ?></small>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Message Thread -->
            <div class="col-md-8 pl-0">
                <div class="bg-white border rounded-right d-flex flex-column" style="height:100%;min-height:500px;">
                    <?php if ($conv_with > 0 && !empty($other_user)): ?>
                        <!-- Thread Header -->
                        <div class="p-3 border-bottom d-flex align-items-center" style="background:#f8f9fa;">
                            <?php $ou_display = htmlspecialchars($other_user['institution_name'] ?: $other_user['username']); ?>
                            <div class="bg-success text-white rounded-circle d-flex align-items-center justify-content-center mr-3"
                                 style="width:38px;height:38px;font-weight:bold;font-size:12px;">
                                <?= substr(strtoupper($other_user['username']), 0, 2) ?>
                            </div>
                            <strong><?= $ou_display ?></strong>
                        </div>

                        <!-- Messages -->
                        <div id="msg-thread" class="flex-grow-1 p-3" style="overflow-y:auto;max-height:380px;background:#fafafa;">
                            <?php foreach ($thread as $msg): ?>
                            <?php $is_mine = ($msg['sender_id'] == $user_id); ?>
                            <div class="d-flex <?= $is_mine ? 'justify-content-end' : 'justify-content-start' ?> mb-3">
                                <div style="max-width:70%;">
                                    <?php if (!empty($msg['subject']) && $msg['subject'] !== ''): ?>
                                    <small class="text-muted d-block <?= $is_mine ? 'text-right' : '' ?>"><?= htmlspecialchars($msg['subject']) ?></small>
                                    <?php endif; ?>
                                    <div class="px-3 py-2 rounded"
                                         style="<?= $is_mine ? 'background:#d4edda;color:#155724;' : 'background:#fff;border:1px solid #dee2e6;' ?>">
                                        <?= nl2br(htmlspecialchars($msg['body'])) ?>
                                    </div>
                                    <small class="text-muted d-block <?= $is_mine ? 'text-right' : '' ?>" style="font-size:11px;">
                                        <?= date('d/m/Y H:i', strtotime($msg['created_at'])) ?>
                                    </small>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Reply Box -->
                        <div class="p-3 border-top">
                            <form id="reply-form">
                                <input type="hidden" name="receiver_id" value="<?= $conv_with ?>">
                                <div class="input-group">
                                    <textarea name="body" class="form-control" rows="2"
                                              placeholder="Type your message..." required
                                              style="resize:none;"></textarea>
                                    <div class="input-group-append">
                                        <button type="submit" class="btn btn-success">
                                            <i class="fas fa-paper-plane"></i>
                                        </button>
                                    </div>
                                </div>
                                <div id="reply-feedback" class="mt-1"></div>
                            </form>
                        </div>

                    <?php else: ?>
                        <div class="flex-grow-1 d-flex align-items-center justify-content-center text-muted flex-column">
                            <i class="fas fa-comments fa-3x mb-3"></i>
                            <p>Select a conversation to view messages</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
        <?php endif; ?>
    </div>

<?php include INCLUDES_PATH . '/footer.php'; ?>

<script>
// Auto-scroll to bottom of thread
var thread = document.getElementById('msg-thread');
if (thread) thread.scrollTop = thread.scrollHeight;

// Reply form AJAX
$('#reply-form').on('submit', function(e) {
    e.preventDefault();
    var btn = $(this).find('button[type=submit]');
    btn.prop('disabled', true);
    $.ajax({
        url: '<?= BASE_URL ?>/app/ajax/send_message.php',
        type: 'POST',
        data: $(this).serialize(),
        dataType: 'json',
        success: function(res) {
            if (res.status === 'success') {
                location.reload();
            } else {
                $('#reply-feedback').html('<small class="text-danger">' + res.message + '</small>');
                btn.prop('disabled', false);
            }
        },
        error: function() {
            $('#reply-feedback').html('<small class="text-danger">Error sending message.</small>');
            btn.prop('disabled', false);
        }
    });
});

function openCustomerTicketModal(disp) {
    $('#ctm-ticket-code').text('#DISP-' + String(disp.id).padStart(4, '0'));
    var issueLabels = <?= json_encode($issue_labels) ?>;
    var issueName = issueLabels[disp.issue_type] || disp.issue_type;
    
    var stBadge = 'secondary';
    var stText = 'Chờ tiếp nhận';
    if (disp.status === 'pending') { stBadge = 'warning text-dark'; stText = 'Đang Chờ Kho Đối Soát'; }
    else if (disp.status === 'resolved_redeliver') { stBadge = 'info'; stText = 'Kho Đã Duyệt Giao Bù Hàng'; }
    else if (disp.status === 'resolved_credit') { stBadge = 'success'; stText = 'Kho Đã Khấu Trừ Công Nợ'; }
    else if (disp.status === 'rejected') { stBadge = 'danger'; stText = 'Kho Đã Từ Chối Yêu Cầu'; }

    var html = '';
    html += '<div class="row mb-3">';
    html += '<div class="col-md-6 mb-2">';
    html += '<div class="p-3 bg-light rounded border h-100">';
    html += '<small class="text-muted d-block font-weight-bold">MÃ ĐƠN HÀNG LIÊN QUAN</small>';
    html += '<h5 class="font-weight-bold text-primary mb-1">#' + String(disp.order_id).padStart(5, '0') + '</h5>';
    html += '<small class="text-muted">Ngày gửi khiếu nại: ' + new Date(disp.created_at).toLocaleString('vi-VN') + '</small>';
    html += '</div></div>';

    html += '<div class="col-md-6 mb-2">';
    html += '<div class="p-3 bg-light rounded border h-100">';
    html += '<small class="text-muted d-block font-weight-bold">TIẾN ĐỘ XỬ LÝ CỦA KHO</small>';
    html += '<span class="badge badge-' + stBadge + ' px-3 py-2 font-weight-bold" style="font-size:13px;">' + stText + '</span>';
    html += '<div class="small text-muted mt-1">' + (disp.resolved_at ? ('Đã xử lý lúc: ' + new Date(disp.resolved_at).toLocaleString('vi-VN')) : 'Đang trong quy trình đối soát xe tải') + '</div>';
    html += '</div></div></div>';

    // Issue Details & Evidence
    html += '<div class="card border-warning mb-3">';
    html += '<div class="card-header bg-warning text-dark font-weight-bold py-2">';
    html += '<i class="fas fa-exclamation-triangle mr-1"></i> Sự Cố Báo Cáo: ' + issueName;
    html += '</div>';
    html += '<div class="card-body">';
    html += '<p class="mb-1 font-weight-bold">Chi tiết sự cố:</p>';
    html += '<div class="p-3 bg-light rounded border mb-3 font-italic" style="white-space:pre-line;">' + (disp.details || 'Không có mô tả') + '</div>';
    if (disp.evidence_image) {
        html += '<label class="font-weight-bold d-block"><i class="fas fa-camera mr-1 text-primary"></i> Ảnh biên bản / Bằng chứng quý khách đã gửi:</label>';
        html += '<a href="<?= BASE_URL ?>/' + disp.evidence_image + '" target="_blank">';
        html += '<img src="<?= BASE_URL ?>/' + disp.evidence_image + '" class="img-thumbnail" style="max-height:160px; cursor:zoom-in;" title="Bấm để phóng to">';
        html += '</a>';
        html += '<small class="text-muted d-block mt-1">Bấm vào ảnh để xem bản gốc độ phân giải cao.</small>';
    } else {
        html += '<div class="text-muted small"><i class="fas fa-info-circle mr-1"></i> Không đính kèm ảnh biên bản.</div>';
    }
    html += '</div></div>';

    // Resolution Section
    html += '<div class="card border-success">';
    html += '<div class="card-header bg-success text-white font-weight-bold py-2">';
    html += '<i class="fas fa-clipboard-check mr-1"></i> Kết Quả Thẩm Định &amp; Phương Án Giải Quyết Từ Kho';
    html += '</div>';
    html += '<div class="card-body">';
    if (disp.status === 'pending') {
        html += '<div class="alert alert-warning mb-0">';
        html += '<h6 class="font-weight-bold mb-1"><i class="fas fa-spinner fa-spin mr-1"></i> Kho Dong Khoi Store đang tiếp nhận đối soát biên bản xe tải</h6>';
        html += '<p class="mb-0 small text-muted">Chúng tôi đang kiểm tra lại camera đóng gói tại kho và biên bản bàn giao có chữ ký tài xế. Kết quả xử lý (giao bù hoặc khấu trừ công nợ) sẽ được cập nhật ngay tại đây và gửi thông báo tới quý khách.</p>';
        html += '</div>';
    } else if (disp.status === 'resolved_redeliver') {
        html += '<div class="alert alert-info mb-0">';
        html += '<h6 class="font-weight-bold text-info mb-1"><i class="fas fa-truck mr-1"></i> Kho đã chốt lịch GIAO BÙ HÀNG</h6>';
        html += '<p class="mb-1"><strong>Ngày dự kiến xe tải giao bù:</strong> <span class="badge badge-info">' + (disp.redelivery_date ? new Date(disp.redelivery_date).toLocaleDateString('vi-VN') : 'Sớm nhất') + '</span></p>';
        html += '<p class="mb-0 small"><strong>Ghi chú từ quản lý kho:</strong> ' + (disp.resolution_note || 'Đã xếp hàng vào chuyến xe tiếp theo.') + '</p>';
        html += '</div>';
    } else if (disp.status === 'resolved_credit') {
        html += '<div class="alert alert-success mb-0">';
        html += '<h6 class="font-weight-bold text-success mb-1"><i class="fas fa-check-circle mr-1"></i> Kho đã duyệt KHẤU TRỪ VÀO CÔNG NỢ KỲ NÀY</h6>';
        html += '<p class="mb-1"><strong>Số tiền khấu trừ:</strong> <span class="badge badge-success font-weight-bold" style="font-size:14px;">-' + parseFloat(disp.deduction_amount || 0).toLocaleString('vi-VN') + ' ₫</span></p>';
        html += '<p class="mb-0 small"><strong>Ghi chú:</strong> ' + (disp.resolution_note || 'Số tiền đã được trừ trực tiếp vào dư nợ kỳ đối soát Net-15/Net-30.') + '</p>';
        html += '</div>';
    } else if (disp.status === 'rejected') {
        html += '<div class="alert alert-danger mb-0">';
        html += '<h6 class="font-weight-bold text-danger mb-1"><i class="fas fa-times-circle mr-1"></i> Yêu cầu không được phê duyệt</h6>';
        html += '<p class="mb-0 small"><strong>Lý do từ kho:</strong> ' + (disp.resolution_note || 'Số lượng đã xuất đủ theo camera niêm phong của kho.') + '</p>';
        html += '</div>';
    }
    html += '</div></div>';

    $('#ctm-body').html(html);
    $('#customerTicketModal').modal('show');
}
</script>
