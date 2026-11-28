<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Handle Cart Actions
if (isset($_REQUEST['action'])) {
    $action = $_REQUEST['action'];
    $id = isset($_REQUEST['id']) ? intval($_REQUEST['id']) : 0;
    $unit = isset($_REQUEST['unit']) ? trim($_REQUEST['unit']) : '';
    $is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
    
    if ($action === 'add') {
        // 1. Validate ID
        if ($id <= 0) {
            $err_msg = 'Invalid product selected.';
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'error', 'message' => $err_msg]);
                exit;
            }
            $_SESSION['error'] = $err_msg;
            header("Location: " . BASE_URL . "/index.php");
            exit;
        }

        // 2. Query product from DB
        $stmt_p = $conn->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
        $stmt_p->bind_param("i", $id);
        $stmt_p->execute();
        $p_res = $stmt_p->get_result();
        $p_row = $p_res->fetch_assoc();
        $stmt_p->close();

        if (!$p_row) {
            $err_msg = 'Product does not exist in the catalog.';
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'error', 'message' => $err_msg]);
                exit;
            }
            $_SESSION['error'] = $err_msg;
            header("Location: " . BASE_URL . "/index.php");
            exit;
        }

        if (($p_row['status'] ?? '') !== 'active' || ($p_row['approval_status'] ?? '') !== 'approved') {
            $err_msg = 'This product is currently unavailable for ordering.';
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'error', 'message' => $err_msg]);
                exit;
            }
            $_SESSION['error'] = $err_msg;
            header("Location: " . BASE_URL . "/public/shop-detail.php?id=" . $id);
            exit;
        }

        // 3. Validate Quantity
        $raw_qty = $_REQUEST['qty'] ?? 1;
        if (!is_numeric($raw_qty) || intval($raw_qty) <= 0 || intval($raw_qty) != floatval($raw_qty)) {
            $err_msg = 'Invalid quantity (must be a positive whole number greater than 0).';
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'error', 'message' => $err_msg]);
                exit;
            }
            $_SESSION['error'] = $err_msg;
            header("Location: " . BASE_URL . "/public/shop-detail.php?id=" . $id);
            exit;
        }
        $qty = intval($raw_qty);

        // 4. Validate Packaging Unit & Tier MOQ
        $buyer_tier = get_current_buyer_tier();
        $sale_units = get_product_sale_units($p_row, $buyer_tier);
        if (empty($unit) || !isset($sale_units[$unit])) {
            $default_key = isset($sale_units['pack']) && !empty($sale_units['pack']['is_default']) ? 'pack' : 'box';
            $unit = isset($sale_units[$default_key]) ? $default_key : key($sale_units);
        }
        $unit_info = $sale_units[$unit];
        $unit_ratio = intval($unit_info['ratio'] ?? 1);
        $min_unit_qty = max(1, intval($unit_info['min_qty'] ?? 1));
        $cart_key = build_cart_key($id, $unit);

        $existing_in_this_key = intval($_SESSION['cart'][$cart_key] ?? 0);
        if (($existing_in_this_key + $qty) < $min_unit_qty) {
            $err_msg = "Wholesale Distributor MOQ: Minimum order for '{$p_row['name']}' is {$min_unit_qty} {$unit_info['name']}(s).";
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'error', 'message' => $err_msg]);
                exit;
            }
            $_SESSION['error'] = $err_msg;
            header("Location: " . BASE_URL . "/public/shop-detail.php?id=" . $id);
            exit;
        }

        // 5. Stock Validation (Strict Warehouse Stock Limit)
        $is_storable = (!isset($p_row['storage_type']) || $p_row['storage_type'] !== 'non_storable');
        $stock_quantity = max(0, intval($p_row['stock_quantity'] ?? 0));

        if ($is_storable) {
            if ($stock_quantity <= 0) {
                $err_msg = "Product '{$p_row['name']}' is currently out of stock.";
                if ($is_ajax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['status' => 'error', 'message' => $err_msg]);
                    exit;
                }
                $_SESSION['error'] = $err_msg;
                header("Location: " . BASE_URL . "/public/shop-detail.php?id=" . $id);
                exit;
            }

            // Calculate aggregate base units already in cart for this product
            $existing_base_in_cart = 0;
            $existing_qty_this_unit = 0;
            if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
                foreach ($_SESSION['cart'] as $c_k => $c_q) {
                    list($c_pid, $c_unit) = parse_cart_key($c_k);
                    if ($c_pid === $id) {
                        $c_uinfo = $sale_units[$c_unit] ?? reset($sale_units);
                        $c_ratio = intval($c_uinfo['ratio'] ?? 1);
                        $existing_base_in_cart += (intval($c_q) * $c_ratio);
                        if ($c_unit === $unit) {
                            $existing_qty_this_unit += intval($c_q);
                        }
                    }
                }
            }

            $new_base_needed = $qty * $unit_ratio;
            $total_base_needed = $existing_base_in_cart + $new_base_needed;

            if ($total_base_needed > $stock_quantity) {
                $max_unit_in_stock = floor($stock_quantity / $unit_ratio);
                $rem_base_stock = max(0, $stock_quantity - $existing_base_in_cart);
                $max_can_add = floor($rem_base_stock / $unit_ratio);

                if ($existing_base_in_cart > 0) {
                    if ($max_can_add > 0) {
                        $err_msg = "Cannot add: Cart already has {$existing_qty_this_unit} {$unit_info['name']}. Only {$max_unit_in_stock} {$unit_info['name']} available in warehouse (you can add up to {$max_can_add} more {$unit_info['name']}).";
                    } else {
                        $err_msg = "Cannot add: Your cart already holds the maximum available warehouse stock ({$max_unit_in_stock} {$unit_info['name']}).";
                    }
                } else {
                    $err_msg = "Requested quantity ({$qty} {$unit_info['name']}) exceeds available warehouse stock ({$max_unit_in_stock} {$unit_info['name']}).";
                }

                if ($is_ajax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['status' => 'error', 'message' => $err_msg]);
                    exit;
                }
                $_SESSION['error'] = $err_msg;
                header("Location: " . BASE_URL . "/public/shop-detail.php?id=" . $id);
                exit;
            }
        }

        // Passed all validation -> Save to cart session
        if (isset($_SESSION['cart'][$cart_key])) {
            $_SESSION['cart'][$cart_key] += $qty;
        } else {
            $_SESSION['cart'][$cart_key] = $qty;
        }

        if ($is_ajax) {
            $resolved = resolve_cart_items($_SESSION['cart'], $conn);
            $header_cart_items = $resolved['items'];
            $header_sub_total = $resolved['grand_total'];
            $header_cart_count = $resolved['count'];

            $html = '';
            if (empty($header_cart_items)) {
                $html .= '<li><p class="text-center pt-3">Your cart is empty.</p></li>';
            } else {
                foreach($header_cart_items as $item) {
                    $name = htmlspecialchars($item['name']);
                    $q = $item['cart_qty'];
                    $imgUrl = asset_img($item['image_url'] ?? '');
                    $html .= '<li>';
                    $html .= '<a href="' . BASE_URL . '/public/shop-detail.php?id=' . $item['id'] . '" class="photo"><img src="' . $imgUrl . '" class="cart-thumb" alt="' . $name . '" onerror="this.src=\'' . BASE_URL . '/assets/images/img-pro-01.jpg\'" /></a>';
                    $html .= '<h6><a href="' . BASE_URL . '/public/shop-detail.php?id=' . $item['id'] . '">' . $name . '</a></h6>';
                    $html .= '<p>' . $q . 'x <span class="badge badge-info">' . htmlspecialchars($item['unit_label']) . '</span> - <span class="price">' . format_vnd($item['unit_price']) . '</span></p>';
                    $html .= '</li>';
                }
            }
            $html .= '<li class="total">';
            $html .= '<a href="' . BASE_URL . '/public/cart.php" class="btn btn-default hvr-hover btn-cart">VIEW CART</a>';
            $html .= '<span class="float-right"><strong>Total</strong>: ' . format_vnd($header_sub_total) . '</span>';
            $html .= '</li>';

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 'success', 
                'message' => 'Added to cart successfully',
                'cart_count' => $header_cart_count,
                'cart_html' => $html
            ]);
            exit;
        }

        header("Location: cart.php");
        exit;
    } elseif ($action === 'remove') {
        $remove_key = $_REQUEST['key'] ?? '';
        if (!empty($remove_key) && isset($_SESSION['cart'][$remove_key])) {
            unset($_SESSION['cart'][$remove_key]);
        } elseif ($id > 0) {
            unset($_SESSION['cart'][$id]);
            unset($_SESSION['cart'][$id . ':pack']);
            unset($_SESSION['cart'][$id . ':box']);
        }
        header("Location: cart.php");
        exit;
    } elseif ($action === 'update') {
        if (!isset($_POST['qty']) || !is_array($_POST['qty'])) {
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => 'error', 'message' => 'Invalid cart update payload.']);
                exit;
            }
            $_SESSION['error'] = 'Invalid cart update data.';
            header("Location: cart.php");
            exit;
        }

        $warning_messages = [];
        $sanitized_qtys = [];
        $check_pids = [];

        foreach ($_POST['qty'] as $key => $raw_q) {
            list($pid, $unit_choice) = parse_cart_key($key);
            if ($pid <= 0) continue;

            if (!is_numeric($raw_q) || intval($raw_q) < 0) {
                $warning_messages[] = "Invalid quantity entered for product #$pid.";
                continue;
            }
            $clean_q = intval($raw_q);
            $sanitized_qtys[$key] = $clean_q;
            $check_pids[] = $pid;
        }

        $check_pids = array_unique($check_pids);
        $prod_info_map = [];
        if (!empty($check_pids)) {
            $id_str = implode(',', $check_pids);
            $p_res = $conn->query("SELECT * FROM products WHERE id IN ($id_str)");
            if ($p_res) {
                while ($prow = $p_res->fetch_assoc()) {
                    $prod_info_map[$prow['id']] = $prow;
                }
            }
        }

        // Apply quantities and cap to warehouse stock
        foreach ($sanitized_qtys as $key => $q) {
            if ($q <= 0) {
                unset($_SESSION['cart'][$key]);
                continue;
            }

            list($pid, $unit_choice) = parse_cart_key($key);
            if (!isset($prod_info_map[$pid])) {
                unset($_SESSION['cart'][$key]);
                continue;
            }

            $prow = $prod_info_map[$pid];
            $is_storable = (!isset($prow['storage_type']) || $prow['storage_type'] !== 'non_storable');
            $stock_qty = max(0, intval($prow['stock_quantity'] ?? 0));
            $sale_units = get_product_sale_units($prow);
            $u_info = $sale_units[$unit_choice] ?? reset($sale_units);
            $u_ratio = intval($u_info['ratio'] ?? 1);
            $min_avail_qty = max(1, intval($u_info['min_qty'] ?? 1));

            if ($q < $min_avail_qty) {
                $q = $min_avail_qty;
                $warning_messages[] = "Wholesale MOQ applied: '{$prow['name']}' set to minimum {$min_avail_qty} {$u_info['name']}(s).";
            }

            if ($is_storable) {
                $max_avail = floor($stock_qty / $u_ratio);
                if ($q > $max_avail) {
                    $q = $max_avail;
                    if ($max_avail > 0) {
                        $warning_messages[] = "Quantity for '{$prow['name']}' was automatically adjusted to maximum available stock ({$max_avail} {$u_info['name']}).";
                    } else {
                        $warning_messages[] = "Product '{$prow['name']}' is out of stock and was removed from your cart.";
                    }
                }
            }

            if ($q > 0) {
                $_SESSION['cart'][$key] = $q;
            } else {
                unset($_SESSION['cart'][$key]);
            }
        }

        if ($is_ajax) {
            $resolved_cart = resolve_cart_items($_SESSION['cart'] ?? [], $conn);
            $items_out = [];
            foreach ($resolved_cart['items'] as $it) {
                $items_out[md5($it['cart_key'])] = [
                    'key' => $it['cart_key'],
                    'qty' => $it['cart_qty'],
                    'unit_price' => $it['unit_price'],
                    'unit_price_formatted' => format_vnd($it['unit_price']),
                    'discount_percent' => $it['discount_percent'],
                    'item_discount' => $it['item_discount'],
                    'item_discount_formatted' => format_vnd($it['item_discount']),
                    'final_total' => $it['final_total'],
                    'final_total_formatted' => format_vnd($it['final_total']),
                    'is_sufficient_stock' => $it['is_sufficient_stock'],
                    'stock_available' => number_format($it['max_available_qty']),
                    'max_available_qty' => $it['max_available_qty'],
                    'unit_name' => $it['unit_name']
                ];
            }

            // Build side cart html
            $header_cart_items = $resolved_cart['items'];
            $header_sub_total = $resolved_cart['grand_total'];
            $header_cart_count = $resolved_cart['count'];

            $html = '';
            if (empty($header_cart_items)) {
                $html .= '<li><p class="text-center pt-3">Your cart is empty.</p></li>';
            } else {
                foreach($header_cart_items as $item) {
                    $name = htmlspecialchars($item['name']);
                    $q = $item['cart_qty'];
                    $imgUrl = asset_img($item['image_url'] ?? '');
                    $html .= '<li>';
                    $html .= '<a href="' . BASE_URL . '/public/shop-detail.php?id=' . $item['id'] . '" class="photo"><img src="' . $imgUrl . '" class="cart-thumb" alt="' . $name . '" onerror="this.src=\'' . BASE_URL . '/assets/images/img-pro-01.jpg\'" /></a>';
                    $html .= '<h6><a href="' . BASE_URL . '/public/shop-detail.php?id=' . $item['id'] . '">' . $name . '</a></h6>';
                    $html .= '<p>' . $q . 'x <span class="badge badge-info">' . htmlspecialchars($item['unit_label']) . '</span> - <span class="price">' . format_vnd($item['unit_price']) . '</span></p>';
                    $html .= '</li>';
                }
            }
            $html .= '<li class="total">';
            $html .= '<a href="' . BASE_URL . '/public/cart.php" class="btn btn-default hvr-hover btn-cart">VIEW CART</a>';
            $html .= '<span class="float-right"><strong>Total</strong>: ' . format_vnd($header_sub_total) . '</span>';
            $html .= '</li>';

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 'success',
                'message' => !empty($warning_messages) ? implode(' ', $warning_messages) : 'Cart updated automatically',
                'warnings' => $warning_messages,
                'has_stock_error' => $resolved_cart['has_stock_error'],
                'stock_error_messages' => $resolved_cart['stock_error_messages'],
                'cart_count' => $header_cart_count,
                'cart_html' => $html,
                'sub_total' => format_vnd($resolved_cart['sub_total']),
                'bulk_discount' => format_vnd($resolved_cart['bulk_discount']),
                'grand_total' => format_vnd($resolved_cart['grand_total']),
                'raw_bulk_discount' => $resolved_cart['bulk_discount'],
                'items' => $items_out
            ]);
            exit;
        }

        header("Location: cart.php");
        exit;
    }
}

// Fetch Cart Products using packaging helper
$resolved_cart = resolve_cart_items($_SESSION['cart'] ?? [], $conn);
$cart_items    = $resolved_cart['items'];
$sub_total     = $resolved_cart['sub_total'];
$bulk_discount = $resolved_cart['bulk_discount'];
$grand_total   = $resolved_cart['grand_total'];


$page_name = 'cart';
$page_title = 'Wholesale Cart - Dong Khoi Store';
include INCLUDES_PATH . '/header.php';
?>

    <!-- Start All Title Box -->
    <div class="all-title-box">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <h2>Wholesale Cart</h2>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Catalog</a></li>
                        <li class="breadcrumb-item active">Cart</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <!-- End All Title Box -->

    <!-- Start Cart  -->
    <div class="cart-box-main">
        <div class="container">
            <?php if (!empty($_SESSION['error'])): ?>
                <div class="alert alert-danger shadow-sm mb-4">
                    <i class="fas fa-exclamation-circle mr-1"></i> <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>

            <div id="cartGlobalStockAlert" class="alert alert-danger shadow-sm border-danger mb-4 <?= empty($resolved_cart['has_stock_error']) ? 'd-none' : '' ?>">
                <h5 class="font-weight-bold mb-2"><i class="fas fa-exclamation-triangle mr-2"></i>Cannot proceed to checkout due to insufficient stock!</h5>
                <ul class="mb-0 pl-3" id="cartGlobalStockAlertList">
                    <?php if (!empty($resolved_cart['stock_error_messages'])): ?>
                        <?php foreach ($resolved_cart['stock_error_messages'] as $errMsg): ?>
                            <li><?= htmlspecialchars($errMsg) ?></li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
                <small class="d-block mt-2 font-weight-bold">Please adjust the quantities of the items above within available warehouse limits to continue.</small>
            </div>

            <form action="<?= BASE_URL ?>/public/cart.php" method="POST" id="cartForm">
                <input type="hidden" name="action" value="update">
                <div class="row">
                    <div class="col-lg-12">
                        <div class="table-main table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Product & Unit</th>
                                        <th>Unit Price</th>
                                        <th style="min-width: 140px; text-align: center;">Quantity</th>
                                        <th>Discount</th>
                                        <th>Total</th>
                                        <th>Remove</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($cart_items)): ?>
                                        <tr><td colspan="6" class="text-center">Your wholesale cart is empty. <a href="<?= BASE_URL ?>/index.php">Browse Catalog</a></td></tr>
                                    <?php else: ?>
                                        <?php foreach($cart_items as $item): ?>
                                        <?php $row_key = md5($item['cart_key']); ?>
                                        <tr id="cart-row-<?= $row_key ?>">
                                            <td class="name-pr">
                                                <a href="<?= BASE_URL ?>/public/shop-detail.php?id=<?= $item['id'] ?>"><strong><?= htmlspecialchars($item['name']) ?></strong></a>
                                                <div class="mt-1">
                                                    <span class="badge badge-primary"><?= htmlspecialchars($item['unit_label']) ?></span>
                                                    <small class="text-muted d-block mt-1"><i class="fas fa-box-open mr-1"></i><?= get_product_packaging_spec($item) ?></small>
                                                    <div id="stock-status-<?= $row_key ?>">
                                                        <?php if ($item['is_sufficient_stock']): ?>
                                                            <small class="text-success"><i class="fas fa-check-circle mr-1"></i>In Stock (<?= number_format($item['max_available_qty']) ?> <?= htmlspecialchars($item['unit_name']) ?> available)</small>
                                                        <?php else: ?>
                                                            <small class="text-danger font-weight-bold"><i class="fas fa-exclamation-triangle mr-1"></i>Insufficient stock (Only <?= number_format($item['max_available_qty']) ?> <?= htmlspecialchars($item['unit_name']) ?> available)</small>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="price-pr">
                                                <p><?= format_vnd($item['unit_price']) ?></p>
                                                <small class="text-muted">/ <?= htmlspecialchars($item['unit_name']) ?></small>
                                            </td>
                                            <td class="quantity-box text-center">
                                                <div class="input-group input-group-sm justify-content-center" style="max-width: 140px; margin: 0 auto;">
                                                    <div class="input-group-prepend">
                                                        <button type="button" class="btn btn-outline-secondary btn-qty-minus" data-key="<?= $row_key ?>" style="border-radius: 4px 0 0 4px; padding: 4px 10px;">
                                                            <i class="fas fa-minus"></i>
                                                        </button>
                                                    </div>
                                                    <input type="number" 
                                                           size="4" 
                                                           name="qty[<?= htmlspecialchars($item['cart_key']) ?>]" 
                                                           value="<?= $item['cart_qty'] ?>" 
                                                           min="<?= intval($item['min_order_qty'] ?? 1) ?>" 
                                                           max="<?= $item['max_available_qty'] ?>"
                                                           step="1" 
                                                           class="form-control text-center cart-qty-input <?= !$item['is_sufficient_stock'] ? 'is-invalid border-danger' : '' ?>" 
                                                           data-key="<?= $row_key ?>"
                                                           data-min="<?= intval($item['min_order_qty'] ?? 1) ?>"
                                                           data-max="<?= $item['max_available_qty'] ?>"
                                                           style="font-weight: 600; max-width: 65px; height: auto;">
                                                    <div class="input-group-append">
                                                        <button type="button" class="btn btn-outline-secondary btn-qty-plus" data-key="<?= $row_key ?>" style="border-radius: 0 4px 4px 0; padding: 4px 10px;">
                                                            <i class="fas fa-plus"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                                <!-- Inline warning directly under the quantity input box -->
                                                <div id="row-qty-warning-<?= $row_key ?>" class="text-danger small font-weight-bold mt-1 <?= !$item['is_sufficient_stock'] ? '' : 'd-none' ?>" style="font-size: 11px; line-height: 1.2;">
                                                    <i class="fas fa-exclamation-triangle mr-1"></i><span class="warning-text">Max: <?= number_format($item['max_available_qty']) ?></span>
                                                </div>
                                            </td>
                                            <td class="price-pr">
                                                <div id="discount-cell-<?= $row_key ?>">
                                                    <?php if($item['discount_percent'] > 0): ?>
                                                        <p class="text-success font-weight-bold">-<?= $item['discount_percent'] ?>% (-<?= format_vnd($item['item_discount']) ?>)</p>
                                                    <?php else: ?>
                                                        <p class="text-muted">0%</p>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="total-pr">
                                                <p class="font-weight-bold" id="item-total-<?= $row_key ?>"><?= format_vnd($item['final_total']) ?></p>
                                            </td>
                                            <td class="remove-pr">
                                                <a href="cart.php?action=remove&key=<?= urlencode($item['cart_key']) ?>" class="text-danger" title="Remove item">
                                                    <i class="fas fa-times fa-lg"></i>
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                
            </form>

            <?php if(!empty($cart_items)): ?>
            <div class="row my-4">
                <div class="col-lg-8 col-sm-12">
                    <?php if (($resolved_cart['buyer_tier'] ?? 'retail') === 'distributor'): ?>
                    <div class="alert alert-primary border-primary">
                        <strong><i class="fas fa-truck-loading mr-1"></i> Wholesale Distributor Pricing Schedule (Full-Case Management):</strong><br>
                        - Order <strong>5 &ndash; 19 cases</strong> (MOQ): Save <strong>5%</strong><br>
                        - Order <strong>20 &ndash; 49 cases</strong>: Save <strong>10%</strong><br>
                        - Order <strong>50 &ndash; 99 cases</strong>: Save <strong>15%</strong><br>
                        - Order <strong>100+ cases</strong>: Save <strong>20%</strong>
                    </div>
                    <?php else: ?>
                    <div class="alert alert-info">
                        <strong><i class="fas fa-shopping-basket mr-1"></i> Retail &amp; Small Canteen Volume Discounts:</strong><br>
                        - Order 1 &ndash; 19 units (Packs / Trays / Boxes): Standard Price<br>
                        - Order 20+ units: Save 5% &bull; 50+ units: Save 10% &bull; 100+ units: Save 15%
                    </div>
                    <?php endif; ?>
                </div>
                <div class="col-lg-4 col-sm-12">
                    <div class="order-box">
                        <h3>Order Summary</h3>
                        <div class="d-flex">
                            <h4>Sub Total</h4>
                            <div class="ml-auto font-weight-bold" id="cartSubTotal"><?= format_vnd($sub_total) ?></div>
                        </div>
                        <div class="d-flex text-success">
                            <h4>Bulk Discounts</h4>
                            <div class="ml-auto font-weight-bold" id="cartBulkDiscount">-<?= format_vnd($bulk_discount) ?></div>
                        </div>
                        <hr>
                        <div class="d-flex gr-total">
                            <h5>Grand Total</h5>
                            <div class="ml-auto h5" id="cartGrandTotal"><?= format_vnd($grand_total) ?></div>
                        </div>
                        <hr> 
                    </div>
                </div>
                <div class="col-12 d-flex shopping-box" id="checkoutBtnContainer">
                    <?php if (!empty($resolved_cart['has_stock_error'])): ?>
                        <button type="button" id="btnProceedCheckout" class="ml-auto btn btn-secondary disabled" style="cursor: not-allowed; opacity: 0.65; font-weight: 700; padding: 11px 25px;" disabled title="Please adjust item quantities before checkout">
                            <i class="fas fa-ban mr-1"></i> Cannot Checkout (Exceeds Stock)
                        </button>
                    <?php else: ?>
                        <a href="<?= BASE_URL ?>/public/checkout.php" id="btnProceedCheckout" class="ml-auto btn hvr-hover">Proceed to Checkout</a> 
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
    <!-- End Cart -->

<?php
include INCLUDES_PATH . '/footer.php';
?>

    <script>
    (function() {
        function initCartScript() {
            if (typeof jQuery === 'undefined') {
                setTimeout(initCartScript, 50);
                return;
            }

            jQuery(function($) {
                var updateTimer = null;
                var $form = $('#cartForm');
                var $indicator = $('#autoUpdateIndicator');
                var $btnUpdate = $('#btnUpdateCart');

                function showRowWarning(rowKey, msg) {
                    var $warn = $('#row-qty-warning-' + rowKey);
                    if ($warn.length) {
                        $warn.find('.warning-text').text(msg);
                        $warn.removeClass('d-none');
                    }
                    var $input = $('input[data-key="' + rowKey + '"]');
                    if ($input.length) {
                        $input.addClass('is-invalid border-danger');
                    }
                }

                function hideRowWarning(rowKey) {
                    var $warn = $('#row-qty-warning-' + rowKey);
                    if ($warn.length) {
                        $warn.addClass('d-none');
                    }
                    var $input = $('input[data-key="' + rowKey + '"]');
                    if ($input.length) {
                        $input.removeClass('is-invalid border-danger');
                    }
                }

                function triggerAutoUpdate() {
                    if (!$form.length) return;

                    $indicator.html('<span class="text-primary"><i class="fas fa-spinner fa-spin mr-1"></i> Saving changes automatically...</span>');
                    $btnUpdate.prop('disabled', true).css('opacity', '0.7');

                    $.ajax({
                        url: $form.attr('action'),
                        type: 'POST',
                        data: $form.serialize(),
                        dataType: 'json',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        success: function(res) {
                            $btnUpdate.prop('disabled', false).css('opacity', '1');
                            if (res && res.status === 'success') {
                                // Update Order Summary
                                if (res.sub_total) $('#cartSubTotal').text(res.sub_total);
                                if (res.bulk_discount) $('#cartBulkDiscount').text('-' + res.bulk_discount);
                                if (res.grand_total) $('#cartGrandTotal').text(res.grand_total);

                                // Update Global Stock Alert & Checkout Button
                                if (res.has_stock_error) {
                                    var errList = '';
                                    if (res.stock_error_messages && res.stock_error_messages.length) {
                                        $.each(res.stock_error_messages, function(i, msg) {
                                            errList += '<li>' + $('<div>').text(msg).html() + '</li>';
                                        });
                                    }
                                    $('#cartGlobalStockAlertList').html(errList);
                                    $('#cartGlobalStockAlert').removeClass('d-none');
                                    $('#checkoutBtnContainer').html('<button type="button" id="btnProceedCheckout" class="ml-auto btn btn-secondary disabled" style="cursor: not-allowed; opacity: 0.65; font-weight: 700; padding: 11px 25px;" disabled title="Please adjust item quantities before checkout"><i class="fas fa-ban mr-1"></i> Cannot Checkout (Exceeds Stock)</button>');
                                } else {
                                    $('#cartGlobalStockAlert').addClass('d-none');
                                    $('#cartGlobalStockAlertList').empty();
                                    $('#checkoutBtnContainer').html('<a href="<?= BASE_URL ?>/public/checkout.php" id="btnProceedCheckout" class="ml-auto btn hvr-hover">Proceed to Checkout</a>');
                                }

                                // Update each line item
                                if (res.items) {
                                    $.each(res.items, function(rowKey, it) {
                                        // Update input max and validation border
                                        var $input = $('input[data-key="' + rowKey + '"]');
                                        if ($input.length) {
                                            $input.val(it.qty);
                                            $input.attr('max', it.max_available_qty);
                                            $input.data('max', it.max_available_qty);
                                            if (!it.is_sufficient_stock) {
                                                showRowWarning(rowKey, 'Exceeds stock (' + it.stock_available + ' left)');
                                            } else {
                                                hideRowWarning(rowKey);
                                            }
                                        }

                                        // Update row final total
                                        $('#item-total-' + rowKey).text(it.final_total_formatted);

                                        // Update discount
                                        var discountHtml = '';
                                        if (it.discount_percent > 0) {
                                            discountHtml = '<p class="text-success font-weight-bold">-' + it.discount_percent + '% (-' + it.item_discount_formatted + ')</p>';
                                        } else {
                                            discountHtml = '<p class="text-muted">0%</p>';
                                        }
                                        $('#discount-cell-' + rowKey).html(discountHtml);

                                        // Update stock message
                                        var stockHtml = '';
                                        if (it.is_sufficient_stock) {
                                            stockHtml = '<small class="text-success"><i class="fas fa-check-circle mr-1"></i>In Stock (' + it.stock_available + ' ' + it.unit_name + ' available)</small>';
                                        } else {
                                            stockHtml = '<small class="text-danger font-weight-bold"><i class="fas fa-exclamation-triangle mr-1"></i>Insufficient stock (Only ' + it.stock_available + ' ' + it.unit_name + ' available)</small>';
                                        }
                                        $('#stock-status-' + rowKey).html(stockHtml);
                                    });
                                }

                                // Update mini-cart badge and dropdown in header
                                if (res.cart_count !== undefined) {
                                    $('.badge').text(res.cart_count);
                                }
                                if (res.cart_html) {
                                    $('.cart-list').html(res.cart_html);
                                }

                                if (res.warnings && res.warnings.length) {
                                    $indicator.html('<span class="text-warning font-weight-bold"><i class="fas fa-exclamation-triangle mr-1"></i> ' + $('<div>').text(res.warnings[0]).html() + '</span>');
                                } else {
                                    $indicator.html('<span class="text-success font-weight-bold"><i class="fas fa-check-circle mr-1"></i> Cart updated automatically!</span>');
                                    setTimeout(function() {
                                        $indicator.html('<i class="fas fa-magic text-primary mr-1"></i> Auto-updates on quantity changes');
                                    }, 2500);
                                }
                            } else {
                                $indicator.html('<span class="text-danger"><i class="fas fa-exclamation-circle mr-1"></i> ' + (res.message || 'Update error') + '</span>');
                            }
                        },
                        error: function() {
                            $btnUpdate.prop('disabled', false).css('opacity', '1');
                            $indicator.html('<span class="text-danger"><i class="fas fa-exclamation-triangle mr-1"></i> Unable to connect to server</span>');
                        }
                    });
                }

                // Plus button
                $(document).on('click', '.btn-qty-plus', function(e) {
                    e.preventDefault();
                    var $input = $(this).closest('.input-group').find('.cart-qty-input');
                    if (!$input.length) return;
                    var curVal = parseInt($input.val(), 10) || 1;
                    var maxVal = parseInt($input.attr('max'), 10);
                    var rowKey = $(this).data('key');
                    if (!isNaN(maxVal) && curVal >= maxVal) {
                        showRowWarning(rowKey, 'Max warehouse stock reached (' + maxVal + ')');
                        return;
                    }
                    hideRowWarning(rowKey);
                    $input.val(curVal + 1);
                    clearTimeout(updateTimer);
                    triggerAutoUpdate();
                });

                // Minus button
                $(document).on('click', '.btn-qty-minus', function(e) {
                    e.preventDefault();
                    var $input = $(this).closest('.input-group').find('.cart-qty-input');
                    if (!$input.length) return;
                    var curVal = parseInt($input.val(), 10) || 1;
                    var minVal = parseInt($input.attr('min'), 10) || 1;
                    var rowKey = $(this).data('key');
                    if (curVal > minVal) {
                        hideRowWarning(rowKey);
                        $input.val(curVal - 1);
                        clearTimeout(updateTimer);
                        triggerAutoUpdate();
                    } else if (minVal > 1) {
                        showRowWarning(rowKey, 'Distributor MOQ: ' + minVal);
                    }
                });

                // Direct input typing (debounce 400ms)
                $(document).on('input', '.cart-qty-input', function() {
                    var val = parseInt($(this).val(), 10);
                    var minVal = parseInt($(this).attr('min'), 10) || 1;
                    var maxVal = parseInt($(this).attr('max'), 10);
                    var rowKey = $(this).data('key');
                    if (!isNaN(maxVal) && val > maxVal) {
                        showRowWarning(rowKey, 'Quantity exceeds stock (Max: ' + maxVal + ')');
                        $('#checkoutBtnContainer').html('<button type="button" id="btnProceedCheckout" class="ml-auto btn btn-secondary disabled" style="cursor: not-allowed; opacity: 0.65; font-weight: 700; padding: 11px 25px;" disabled title="Please adjust item quantities before checkout"><i class="fas fa-ban mr-1"></i> Cannot Checkout (Exceeds Stock)</button>');
                    } else if (isNaN(val) || val < minVal) {
                        showRowWarning(rowKey, 'Minimum quantity is ' + minVal);
                    } else {
                        hideRowWarning(rowKey);
                    }
                    if (isNaN(val) || val < minVal) {
                        return; // Wait while user is typing
                    }
                    clearTimeout(updateTimer);
                    updateTimer = setTimeout(triggerAutoUpdate, 400);
                });

                // On change / blur (ensure valid range and trigger immediately)
                $(document).on('change', '.cart-qty-input', function() {
                    var val = parseInt($(this).val(), 10);
                    var minVal = parseInt($(this).attr('min'), 10) || 1;
                    var maxVal = parseInt($(this).attr('max'), 10);
                    var rowKey = $(this).data('key');
                    if (isNaN(val) || val < minVal) {
                        $(this).val(minVal);
                        hideRowWarning(rowKey);
                    } else if (!isNaN(maxVal) && val > maxVal) {
                        $(this).val(maxVal);
                        showRowWarning(rowKey, 'Max stock: ' + maxVal);
                    } else {
                        hideRowWarning(rowKey);
                    }
                    clearTimeout(updateTimer);
                    triggerAutoUpdate();
                });

                // Intercept form submit
                $form.on('submit', function(e) {
                    e.preventDefault();
                    clearTimeout(updateTimer);
                    triggerAutoUpdate();
                });
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initCartScript);
        } else {
            initCartScript();
        }
    })();
    </script>



