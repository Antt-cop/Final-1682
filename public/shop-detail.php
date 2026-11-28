<?php
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../bootstrap.php'; }
$page_name = 'shop-detail';

// -- Load product from DB ---------------------------------------------
require_once ROOT_PATH . '/app/config/db_connect.php';
$conn = getDbConnection();

$product = null;
$product_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($product_id > 0) {
    $stmt = $conn->prepare(
        "SELECT p.*, c.name AS category_name, 
                u.username AS seller_name, u.institution_name AS seller_institution, u.created_at AS seller_joined,
                (SELECT COUNT(*) FROM products WHERE seller_id = p.seller_id AND status='active') AS seller_products_count
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         LEFT JOIN users u ON p.seller_id = u.id
         WHERE p.id = ? AND p.status = 'active' 
         LIMIT 1"
    );
    $stmt->bind_param('i', $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $product = $result->fetch_assoc();
    }
    $stmt->close();
}

$is_in_wishlist = false;
if ($product && isset($_SESSION['user_id'])) {
    $wl_check = $conn->prepare("SELECT id FROM wishlists WHERE user_id = ? AND product_id = ? LIMIT 1");
    if ($wl_check) {
        $wl_check->bind_param('ii', $_SESSION['user_id'], $product['id']);
        $wl_check->execute();
        $wl_check->store_result();
        $is_in_wishlist = ($wl_check->num_rows > 0);
        $wl_check->close();
    }
}

// Fallback page title
$page_title = $product ? htmlspecialchars($product['name']) . ' - Dong Khoi Store' : 'Shop Detail - Dong Khoi Store';

// -- Fetch related products -------------------------------------------
$related = [];
if ($product) {
    $cat_id = intval($product['category_id']);
    $stmt2 = $conn->prepare(
        "SELECT p.id, p.name, p.base_price, p.image_url, p.box_unit, p.unit_type, p.conversion_rate, p.stock_quantity, p.storage_type, c.name AS category_name
         FROM products p
         LEFT JOIN categories c ON p.category_id = c.id
         WHERE p.category_id = ? AND p.id != ? AND p.status = 'active' 
         ORDER BY RAND() LIMIT 12"
    );
    $stmt2->bind_param('ii', $cat_id, $product_id);
    $stmt2->execute();
    $res2 = $stmt2->get_result();
    while ($r = $res2->fetch_assoc()) {
        $related[] = $r;
    }
    $stmt2->close();
}

include INCLUDES_PATH . '/header.php';
?>

    <!-- Start All Title Box -->
    <div class="all-title-box">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <h2><?= $product ? htmlspecialchars($product['name']) : 'Shop Detail' ?></h2>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Home</a></li>
                        <li class="breadcrumb-item active"><?= $product ? htmlspecialchars($product['name']) : 'Product Detail' ?></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <!-- End All Title Box -->

<?php if (!$product): ?>
    <!-- Product Not Found -->
    <div class="shop-detail-box-main">
        <div class="container py-5 text-center">
            <i class="fas fa-box-open fa-4x text-muted mb-4"></i>
            <h3>Product Not Found</h3>
            <p class="text-muted">The product you are looking for does not exist or is no longer available.</p>
            <a href="<?= BASE_URL ?>/index.php" class="btn hvr-hover mt-3 text-white">Back to Home</a>
        </div>
    </div>
<?php else: ?>

    <!-- Start Shop Detail  -->
    <div class="shop-detail-box-main">
        <div class="container">
            <div class="row">
                <!-- Product Image Gallery (Supports multi-image JSON array + main image_url) -->
                <?php
                $gallery_images = [];
                if (!empty($product['image_url'])) {
                    $gallery_images[] = $product['image_url'];
                }
                if (!empty($product['images'])) {
                    $decoded_imgs = json_decode($product['images'], true);
                    if (is_array($decoded_imgs)) {
                        foreach ($decoded_imgs as $img_item) {
                            if (!empty($img_item) && !in_array($img_item, $gallery_images, true)) {
                                $gallery_images[] = $img_item;
                            }
                        }
                    }
                }
                if (empty($gallery_images)) {
                    $gallery_images[] = 'images/big-img-01.jpg';
                }
                ?>
                <div class="col-xl-5 col-lg-5 col-md-6">
                    <div id="carousel-example-1" class="single-product-slider carousel slide border rounded bg-white shadow-sm overflow-hidden" data-ride="carousel">
                        <div class="carousel-inner" role="listbox">
                            <?php foreach ($gallery_images as $g_idx => $g_img): ?>
                            <div class="carousel-item <?= $g_idx === 0 ? 'active' : '' ?>">
                                <img class="d-block w-100"
                                     src="<?= asset_img($g_img, 'images/big-img-01.jpg') ?>"
                                     alt="<?= htmlspecialchars($product['name']) ?> - Image <?= $g_idx + 1 ?>"
                                     style="object-fit: contain; max-height: 440px; background: #fff;"
                                     onerror="this.src='<?= BASE_URL ?>/assets/images/big-img-01.jpg'">
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if (count($gallery_images) > 1): ?>
                        <a class="carousel-control-prev" href="#carousel-example-1" role="button" data-slide="prev" style="width: 40px; background: rgba(15,23,42,0.35);">
                            <i class="fa fa-angle-left fa-2x text-white" aria-hidden="true"></i>
                            <span class="sr-only">Previous</span>
                        </a>
                        <a class="carousel-control-next" href="#carousel-example-1" role="button" data-slide="next" style="width: 40px; background: rgba(15,23,42,0.35);">
                            <i class="fa fa-angle-right fa-2x text-white" aria-hidden="true"></i>
                            <span class="sr-only">Next</span>
                        </a>
                        <?php endif; ?>
                        <ol class="carousel-indicators" style="position: static; margin: 10px 0; justify-content: center; gap: 8px;">
                            <?php foreach ($gallery_images as $g_idx => $g_img): ?>
                            <li data-target="#carousel-example-1" data-slide-to="<?= $g_idx ?>" class="<?= $g_idx === 0 ? 'active' : '' ?>" style="width: 64px; height: 64px; border: 2px solid <?= $g_idx === 0 ? '#0b74e5' : '#e2e8f0' ?>; border-radius: 6px; overflow: hidden; cursor: pointer; text-indent: 0; background: #fff;">
                                <img class="d-block w-100 h-100"
                                     src="<?= asset_img($g_img, 'images/smp-img-01.jpg') ?>"
                                     alt="Thumb <?= $g_idx + 1 ?>"
                                     style="object-fit: cover;"
                                     onerror="this.src='<?= BASE_URL ?>/assets/images/smp-img-01.jpg'" />
                            </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                </div>

                <!-- Product Info -->
                <div class="col-xl-7 col-lg-7 col-md-6">
                    <div class="single-product-details">

                        <!-- Category badge -->
                        <?php if (!empty($product['category_name'])): ?>
                            <span class="badge badge-success mb-2"><?= htmlspecialchars($product['category_name']) ?></span>
                        <?php endif; ?>

                        <h2><?= htmlspecialchars($product['name']) ?></h2>

                        <?php 
                        $buyer_tier = get_current_buyer_tier();
                        $sale_units = get_product_sale_units($product, $buyer_tier);
                        $default_unit_key = isset($sale_units['pack']) && !empty($sale_units['pack']['is_default']) ? 'pack' : 'box';
                        $default_unit = $sale_units[$default_unit_key] ?? reset($sale_units);
                        $packaging_spec = get_product_packaging_spec($product);
                        $stock_wms = decompose_stock_wms(
                            $product['stock_quantity'], 
                            $product['conversion_rate'] ?? 1, 
                            $product['pack_size'] ?? 1, 
                            $product['box_unit'] ?? 'Box', 
                            $product['pack_unit'] ?? 'Pack'
                        );
                        ?>

                        <h5 id="product-display-price" class="text-danger font-weight-bold" style="font-size: 1.6rem;"><?= format_vnd($default_unit['price']) ?> <small class="text-muted" style="font-size: 0.9rem;">/ <span id="product-display-unit-name"><?= htmlspecialchars($default_unit['name']) ?></span></small></h5>

                        <?php if ($buyer_tier === 'distributor'): ?>
                        <div class="alert alert-primary py-2 px-3 mb-3 small border-primary" style="background: #eff6ff;">
                            <i class="fas fa-truck-loading mr-1 text-primary"></i>
                            <strong>Wholesale Distributor Policy:</strong> Managed by full master cases (<strong><?= htmlspecialchars($product['box_unit'] ?? 'Box') ?></strong>) &bull; Minimum <strong><?= intval($default_unit['min_qty'] ?? 5) ?> cases</strong> &bull; Volume discount <strong>5% &ndash; 20%</strong>.
                        </div>
                        <?php endif; ?>

                        <!-- Packaging Spec Box -->
                        <div class="p-2 mb-3 rounded border" style="background:#f9fbf8; border-color:#d4edda !important;">
                            <small class="text-muted d-block text-uppercase" style="font-size:0.75rem; font-weight:700;"><i class="fas fa-boxes text-success mr-1"></i> B2B Packaging Specs:</small>
                            <span class="font-weight-bold text-dark"><?= htmlspecialchars($packaging_spec) ?></span>
                        </div>

                        <!-- Stock -->
                        <p class="available-stock">
                            <?php if (!empty($product['storage_type']) && $product['storage_type'] === 'non_storable'): ?>
                                <span><i class="fas fa-truck"></i> Order-based (Fresh / Made-to-order)</span>
                            <?php elseif (intval($product['stock_quantity']) > 0): ?>
                                <span><i class="fas fa-check-circle text-success"></i> Available Stock: <?= $stock_wms['display'] ?> <small class="text-muted">(Total <?= number_format($product['stock_quantity']) ?> <?= htmlspecialchars($product['unit_type'] ?? 'units') ?>)</small></span>
                            <?php else: ?>
                                <span class="text-danger"><i class="fas fa-times-circle"></i> Out of Stock</span>
                            <?php endif; ?>
                        </p>

                        <!-- Unit Selector -->
                        <div class="form-group mb-3">
                            <label class="control-label font-weight-bold d-block text-secondary mb-2"><i class="fas fa-layer-group mr-1"></i> Select Unit:</label>
                            <div class="btn-group btn-group-toggle d-flex flex-wrap" data-toggle="buttons" id="unit-selector">
                                <?php foreach ($sale_units as $u_key => $u_data): 
                                    $is_active = ($u_key === $default_unit_key);
                                    $u_ratio = max(1, intval($u_data['ratio'] ?? 1));
                                    $u_min = max(1, intval($u_data['min_qty'] ?? 1));
                                    $u_max = ($product['storage_type'] === 'non_storable') ? 9999 : floor(max(0, intval($product['stock_quantity'])) / $u_ratio);
                                ?>
                                <label class="btn btn-outline-primary mr-2 mb-2 rounded <?= $is_active ? 'active' : '' ?>" style="cursor:pointer; font-weight:600; min-width: 150px; text-align: left;">
                                    <input type="radio" name="selected_unit" value="<?= $u_key ?>"
                                           data-price="<?= $u_data['price'] ?>"
                                           data-unitname="<?= htmlspecialchars($u_data['name']) ?>"
                                           data-min="<?= $u_min ?>"
                                           data-max="<?= $u_max ?>"
                                           autocomplete="off" <?= $is_active ? 'checked' : '' ?>>
                                    <div><?= htmlspecialchars($u_data['label']) ?></div>
                                    <span class="d-block text-danger font-weight-bold"><?= format_vnd($u_data['price']) ?></span>
                                    <small class="text-muted d-block" style="font-size: 11px;">(In stock: <?= $u_max ?><?= $u_min > 1 ? " • MOQ: $u_min" : "" ?>)</small>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Description -->
                        <h4>Product Description:</h4>
                        <p><?= !empty($product['description']) ? nl2br(htmlspecialchars($product['description'])) : 'No description provided.' ?></p>

                        <!-- Meta info table (B2B Distributor Specs) -->
                        <table class="table table-sm table-borderless product-meta-table mb-3" style="max-width:460px;">
                            <?php if (!empty($product['lot_number'])): ?>
                            <tr>
                                <th style="width: 40%;"><i class="fas fa-barcode text-primary mr-1"></i> Lot Number:</th>
                                <td><span class="badge badge-info font-weight-bold"><?= htmlspecialchars($product['lot_number']) ?></span></td>
                            </tr>
                            <?php endif; ?>
                            <?php if (!empty($product['origin'])): ?>
                            <tr>
                                <th><i class="fas fa-globe-asia text-success mr-1"></i> Origin:</th>
                                <td><?= htmlspecialchars($product['origin']) ?></td>
                            </tr>
                            <?php endif; ?>
                            <?php if (!empty($product['production_date'])): ?>
                            <tr>
                                <th><i class="fas fa-calendar-plus text-info mr-1"></i> Production Date:</th>
                                <td><?= date('d/m/Y', strtotime($product['production_date'])) ?></td>
                            </tr>
                            <?php endif; ?>
                            <?php if (!empty($product['expiration_date'])): ?>
                            <tr>
                                <th><i class="fas fa-calendar-times text-warning mr-1"></i> Expiration Date:</th>
                                <td>
                                    <strong><?= date('d/m/Y', strtotime($product['expiration_date'])) ?></strong>
                                    <span class="badge badge-success ml-1"><i class="fas fa-check"></i> Standard Shelf-life</span>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <?php if (!empty($product['storage_zone'])): ?>
                            <tr>
                                <th><i class="fas fa-warehouse text-secondary mr-1"></i> Storage Zone:</th>
                                <td>
                                    <?php
                                    $sz_map = [
                                        'KHO_THUONG' => ['badge-secondary', 'Standard Storage (Dry / Ambient)'],
                                        'KHO_MAT'    => ['badge-info', 'Chilled Storage (0-4°C)'],
                                        'KHO_DONG'   => ['badge-primary', 'Frozen Storage (-18°C)'],
                                    ];
                                    $sz = $sz_map[$product['storage_zone']] ?? ['badge-light border', $product['storage_zone']];
                                    ?>
                                    <span class="badge <?= $sz[0] ?>"><?= $sz[1] ?></span>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <?php if (!empty($product['safety_certificate'])): ?>
                            <tr>
                                <th><i class="fas fa-shield-alt text-success mr-1"></i> Food Safety (ATTP):</th>
                                <td>
                                    <span class="badge badge-success"><i class="fas fa-certificate mr-1"></i><?= htmlspecialchars($product['safety_certificate']) ?></span>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <?php if (!empty($product['box_unit'])): ?>
                            <tr>
                                <th><i class="fas fa-box text-dark mr-1"></i> Dispatch Unit:</th>
                                <td><?= htmlspecialchars($product['box_unit']) ?> (<?= intval($product['conversion_rate']) ?> <?= htmlspecialchars($product['unit_type']) ?>)</td>
                            </tr>
                            <?php endif; ?>
                        </table>

                        <!-- Quantity + Cart -->
                        <?php
                        $is_storable = (!isset($product['storage_type']) || $product['storage_type'] !== 'non_storable');
                        $default_min = max(1, intval($default_unit['min_qty'] ?? 1));
                        $default_max = $is_storable ? floor(max(0, intval($product['stock_quantity'])) / max(1, intval($default_unit['ratio']))) : 9999;
                        $is_out_of_stock = ($is_storable && $default_max <= 0);
                        ?>
                        <ul>
                            <li>
                                <div class="form-group quantity-box">
                                    <label class="control-label font-weight-bold">Order Quantity:</label>
                                    <input id="qty-input" class="form-control" value="<?= $is_out_of_stock ? 0 : $default_min ?>" min="<?= $default_min ?>" max="<?= $default_max ?>" type="number" <?= $is_out_of_stock ? 'disabled' : '' ?> style="max-width: 140px;">
                                    <small class="text-muted d-block mt-1" id="max-qty-hint">
                                        <?= $default_min > 1 ? 'Min: <strong id="min-qty-val">' . $default_min . '</strong> &bull; ' : '' ?>Max available in warehouse: <strong id="max-qty-val"><?= $default_max ?></strong> <span id="max-qty-unit"><?= htmlspecialchars($default_unit['name']) ?></span>
                                    </small>
                                    <div id="qty-stock-warning" class="text-danger font-weight-bold mt-2 d-none" style="font-size: 13px; line-height: 1.4;">
                                        <i class="fas fa-exclamation-triangle mr-1"></i><span id="qty-stock-warning-text"></span>
                                    </div>
                                </div>
                            </li>
                        </ul>

                        <div class="price-box-bar">
                            <div class="cart-and-bay-btn">
                                <?php if ($is_out_of_stock): ?>
                                    <button type="button" class="btn btn-secondary disabled" disabled style="cursor:not-allowed;"><i class="fas fa-ban mr-1"></i> Out of Stock</button>
                                <?php else: ?>
                                    <a class="btn hvr-hover add-to-cart-direct-btn"
                                       href="#"
                                       data-id="<?= $product['id'] ?>"><i class="fas fa-cart-plus mr-1"></i> Add to Cart</a>
                                <?php endif; ?>
                                <a class="btn hvr-hover" href="<?= BASE_URL ?>/public/cart.php"><i class="fas fa-shopping-bag mr-1"></i> View Cart</a>
                            </div>
                        </div>

                        <div class="add-to-btn">
                            <div class="add-comp">
                                <a class="btn hvr-hover" href="<?= BASE_URL ?>/public/wishlist.php?action=<?= $is_in_wishlist ? 'remove' : 'add' ?>&id=<?= $product['id'] ?>" style="<?= $is_in_wishlist ? 'background: #dc3545; color: #fff; border-color: #dc3545;' : '' ?>">
                                    <i class="fas fa-heart mr-1"></i> <?= $is_in_wishlist ? 'Favorited (Remove)' : 'Add to Wishlist' ?>
                                </a>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            <!-- Product Reviews -->
            <div class="row my-4">
                <div class="col-lg-12">
                    <div class="card card-outline-secondary w-100 shadow-sm border">
                        <div class="card-header bg-white">
                            <h2 class="mb-0 font-weight-bold" style="font-size: 20px;">Product Reviews</h2>
                        </div>
                        <div class="card-body">
                            <p class="text-muted mb-3">No reviews yet. Be the first to review this product!</p>
                            <a href="#" class="btn hvr-hover text-white">Leave a Review</a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Seller Info Box -->
            <?php if (!empty($product['seller_name'])): ?>
            <div class="row my-4">
                <div class="col-lg-12">
                    <div class="seller-info-box d-flex align-items-center p-4 bg-white border rounded shadow-sm">
                        <div class="seller-left d-flex align-items-center border-right pr-4 mr-4">
                            <div class="seller-avatar bg-success text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 80px; height: 80px; font-weight: bold; font-size: 14px;">
                                <?= substr(strtoupper($product['seller_name']), 0, 4) ?>
                            </div>
                            <div class="seller-details ml-3">
                                <h4 class="mb-1"><strong><?= htmlspecialchars($product['seller_institution'] ?: $product['seller_name']) ?></strong></h4>
                                <p class="text-muted mb-2" style="font-size: 13px;"><i class="fas fa-circle text-success" style="font-size: 10px;"></i> online</p>
                                <div class="seller-actions d-flex">
                                    <button class="btn btn-outline-danger btn-sm mr-2 btn-chat-now"
                                            data-seller-id="<?= $product['seller_id'] ?>"
                                            data-seller-name="<?= htmlspecialchars($product['seller_institution'] ?: $product['seller_name']) ?>">
                                        <i class="fas fa-comment-dots"></i> Chat Now
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="seller-right flex-grow-1">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="d-flex justify-content-between mb-2">
                                        <span class="text-muted">Ratings</span>
                                        <span class="text-danger">110,8k</span>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <span class="text-muted">Products</span>
                                        <span class="text-danger"><?= $product['seller_products_count'] ?? 0 ?></span>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="d-flex justify-content-between mb-2">
                                        <span class="text-muted">Response Rate</span>
                                        <span class="text-danger">100%</span>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <span class="text-muted">Response Time</span>
                                        <span class="text-danger">within minutes</span>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <?php 
                                        $joined = '17 months ago';
                                        if(!empty($product['seller_joined'])){
                                            $datetime1 = new DateTime($product['seller_joined']);
                                            $datetime2 = new DateTime();
                                            $interval = $datetime1->diff($datetime2);
                                            if($interval->y > 0) {
                                                $joined = $interval->y . ' years ago';
                                            } else if ($interval->m > 0) {
                                                $joined = $interval->m . ' months ago';
                                            } else {
                                                $joined = $interval->d . ' days ago';
                                            }
                                        }
                                    ?>
                                    <div class="d-flex justify-content-between mb-2">
                                        <span class="text-muted">Joined</span>
                                        <span class="text-danger"><?= $joined ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <span class="text-muted">Follower</span>
                                        <span class="text-danger">115,6k</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Related Products Section -->
            <?php
            $display_items = !empty($related) ? $related : [];
            $section_title = !empty($product['category_name']) ? 'Related Products in ' . htmlspecialchars($product['category_name']) : 'Related Products';
            $section_sub = 'Wholesale catering & canteen grade products in the same category';

            if (empty($display_items)) {
                $all_stmt = $conn->prepare(
                    "SELECT p.id, p.name, p.base_price, p.image_url, p.box_unit, p.unit_type, p.conversion_rate, p.stock_quantity, p.storage_type, c.name AS category_name
                     FROM products p
                     LEFT JOIN categories c ON p.category_id = c.id
                     WHERE p.status='active' AND p.id != ?
                     ORDER BY RAND() LIMIT 12"
                );
                $all_stmt->bind_param('i', $product_id);
                $all_stmt->execute();
                $all_res = $all_stmt->get_result();
                while ($fp = $all_res->fetch_assoc()) {
                    $display_items[] = $fp;
                }
                $all_stmt->close();
                $section_title = 'Featured Wholesale Products';
                $section_sub = 'Top trending products for school & industrial canteens';
            }

            $card_discounts = [15, 20, 25, 12, 18, 30, 10, 22];
            $card_ratings   = [4.9, 5.0, 4.8, 4.9, 4.7, 5.0];
            $card_solds     = ['1.2k', '850', '2.4k', '640', '1.8k', '3.1k', '490', '920'];
            ?>

            <?php if (!empty($display_items)): ?>
            <div class="row my-4">
                <div class="col-lg-12">
                    <div class="related-products-card bg-white border rounded shadow-sm p-4">
                        <!-- Modern Section Header -->
                        <div class="d-flex flex-wrap align-items-center justify-content-between mb-4 pb-3 border-bottom">
                            <div class="d-flex align-items-center">
                                <div class="related-icon-badge mr-3">
                                    <i class="fas fa-boxes"></i>
                                </div>
                                <div>
                                    <h3 class="mb-1 font-weight-bold text-dark" style="font-size: 20px;">
                                        <?= $section_title ?>
                                    </h3>
                                    <p class="text-muted mb-0 small">
                                        <i class="fas fa-check-circle text-success mr-1"></i> <?= $section_sub ?>
                                    </p>
                                </div>
                            </div>
                            <div class="d-flex align-items-center mt-3 mt-md-0">
                                <?php if (!empty($product['category_id'])): ?>
                                <a href="<?= BASE_URL ?>/public/shop.php?cat=<?= $product['category_id'] ?>" class="btn btn-sm btn-outline-primary font-weight-bold mr-3">
                                    View All <i class="fas fa-chevron-right ml-1"></i>
                                </a>
                                <?php endif; ?>
                                <div class="related-nav-buttons d-inline-flex">
                                    <button type="button" class="btn btn-sm btn-light border related-owl-prev mr-1" title="Previous">
                                        <i class="fas fa-chevron-left"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light border related-owl-next" title="Next">
                                        <i class="fas fa-chevron-right"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Owl Carousel with Unified Shopee B2B Cards -->
                        <div class="featured-products-box owl-carousel owl-theme">
                            <?php foreach ($display_items as $idx => $rp): 
                                $disc = $card_discounts[$idx % count($card_discounts)];
                                $rate = $card_ratings[$idx % count($card_ratings)];
                                $sold = $card_solds[$idx % count($card_solds)];
                                $old_price = $rp['base_price'] * (1 + $disc / 100);
                                $is_mall = ($idx % 3 === 0);
                                $unit_label = !empty($rp['box_unit']) ? $rp['box_unit'] : (!empty($rp['unit_type']) ? $rp['unit_type'] : 'Box');
                            ?>
                            <div class="item p-1">
                                <div class="shopee-product-card h-100">
                                    <?php if ($is_mall): ?>
                                        <span class="shopee-mall-badge">MALL</span>
                                    <?php else: ?>
                                        <span class="shopee-favorite-badge"><i class="fas fa-check"></i> Wholesale</span>
                                    <?php endif; ?>

                                    <div class="shopee-card-img-wrap">
                                        <span class="shopee-discount-badge">-<?= $disc ?>%</span>
                                        <a href="<?= BASE_URL ?>/public/shop-detail.php?id=<?= $rp['id'] ?>">
                                            <img src="<?= asset_img($rp['image_url'] ?? '') ?>"
                                                 alt="<?= htmlspecialchars($rp['name']) ?>"
                                                 loading="lazy"
                                                 onerror="this.src='<?= BASE_URL ?>/assets/images/img-pro-01.jpg'">
                                        </a>
                                        <span class="shopee-shipping-tag"><i class="fas fa-truck-moving"></i> Freeship Xtra</span>
                                    </div>

                                    <div class="shopee-card-body">
                                        <a href="<?= BASE_URL ?>/public/shop-detail.php?id=<?= $rp['id'] ?>" class="shopee-card-title" title="<?= htmlspecialchars($rp['name']) ?>">
                                            <?= htmlspecialchars($rp['name']) ?>
                                        </a>

                                        <div class="shopee-tag-pill-row">
                                            <span class="shopee-tag-pill"><i class="fas fa-box-open mr-1"></i> <?= htmlspecialchars($unit_label) ?></span>
                                            <span class="shopee-tag-pill" style="color: #00bfa5; border-color: #00bfa5;">Canteen Grade</span>
                                        </div>

                                        <div class="shopee-price-row">
                                            <span class="shopee-card-price"><?= format_vnd($rp['base_price']) ?></span>
                                            <span class="shopee-card-old-price"><?= format_vnd($old_price) ?></span>
                                        </div>

                                        <div class="shopee-social-row">
                                            <div class="shopee-rating">
                                                <i class="fas fa-star"></i>
                                                <span class="shopee-rating-score"><?= $rate ?></span>
                                            </div>
                                            <span class="shopee-sold-count"><?= (intval($rp['stock_quantity'] ?? 0) > 0) ? 'Sold ' . $sold : 'Pre-order' ?></span>
                                        </div>

                                        <div class="shopee-card-actions">
                                            <button type="button" class="shopee-btn-add-cart add-to-cart-btn" data-id="<?= $rp['id'] ?>">
                                                <i class="fas fa-cart-plus"></i> Add to Cart
                                            </button>
                                            <a href="<?= BASE_URL ?>/public/shop-detail.php?id=<?= $rp['id'] ?>" class="shopee-btn-view-detail" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
    <!-- End Shop Detail -->

<?php endif; ?>

<?php
include INCLUDES_PATH . '/footer.php';
?>

<script>
$(document).ready(function() {
    function formatCurrency(price) {
        return new Intl.NumberFormat('vi-VN').format(price) + ' ₫';
    }

    function showStockWarning(msg) {
        $('#qty-stock-warning-text').text(msg);
        $('#qty-stock-warning').removeClass('d-none');
        $('#qty-input').addClass('is-invalid border-danger');
        $('.add-to-cart-direct-btn').addClass('disabled').css({'pointer-events': 'none', 'opacity': '0.5'});
    }

    function hideStockWarning() {
        $('#qty-stock-warning').addClass('d-none');
        $('#qty-input').removeClass('is-invalid border-danger');
        var maxQty = parseInt($('#qty-input').attr('max'), 10);
        if (isNaN(maxQty) || maxQty > 0) {
            $('.add-to-cart-direct-btn').removeClass('disabled').css({'pointer-events': 'auto', 'opacity': '1'});
        }
    }

    // Dynamic price & max stock update on unit change
    $('input[name=selected_unit]').on('change', function() {
        var selectedRadio = $(this);
        var price = selectedRadio.data('price');
        var unitName = selectedRadio.data('unitname');
        var minQty = parseInt(selectedRadio.data('min'), 10) || 1;
        var maxQty = parseInt(selectedRadio.data('max'), 10);
        if (isNaN(maxQty)) maxQty = 9999;

        $('#product-display-price').html(formatCurrency(price) + ' <small class="text-muted" style="font-size: 0.9rem;">/ <span id="product-display-unit-name">' + unitName + '</span></small>');
        $('#max-qty-val').text(maxQty);
        $('#max-qty-unit').text(unitName);
        if ($('#min-qty-val').length) $('#min-qty-val').text(minQty);
        $('#qty-input').attr('min', minQty).attr('max', maxQty);

        hideStockWarning();

        if (maxQty <= 0) {
            $('#qty-input').val(0).prop('disabled', true);
            showStockWarning('This packaging unit is currently out of stock.');
        } else {
            $('#qty-input').prop('disabled', false);
            var curVal = parseInt($('#qty-input').val(), 10) || minQty;
            if (curVal > maxQty) {
                showStockWarning('Selected quantity (' + curVal + ') exceeds available stock (Max ' + maxQty + ' ' + unitName + ')!');
            } else if (curVal < minQty) {
                $('#qty-input').val(minQty);
            }
        }
    });

    $('#qty-input').on('input change', function() {
        var max = parseInt($(this).attr('max'), 10);
        var min = parseInt($(this).attr('min'), 10) || 1;
        var val = parseInt($(this).val(), 10);
        var unitName = $('#max-qty-unit').text();

        if (!isNaN(max) && val > max) {
            showStockWarning('Entered quantity (' + val + ') exceeds available stock (Max ' + max + ' ' + unitName + ')!');
        } else if (isNaN(val) || val < min) {
            showStockWarning('Minimum order quantity is ' + min + ' ' + unitName + '.');
        } else {
            hideStockWarning();
        }
    });

    $('#qty-input').on('blur', function() {
        var max = parseInt($(this).attr('max'), 10);
        var min = parseInt($(this).attr('min'), 10) || 1;
        var val = parseInt($(this).val(), 10);
        if (isNaN(val) || val < min) {
            if (max > 0) $(this).val(min);
            hideStockWarning();
        }
    });

    $('.add-to-cart-direct-btn').on('click', function(e) {
        e.preventDefault();
        
        var userLoggedIn = (typeof isLoggedIn !== 'undefined') ? isLoggedIn : (typeof window.isLoggedIn !== 'undefined' ? window.isLoggedIn : false);
        if (!userLoggedIn) {
            window.location.href = '<?= BASE_URL ?>/public/login.php';
            return;
        }

        var productId = $(this).data('id');
        var minVal = parseInt($('#qty-input').attr('min'), 10) || 1;
        var qty = parseInt($('#qty-input').val(), 10) || 0;
        var maxVal = parseInt($('#qty-input').attr('max'), 10);
        var selectedUnit = $('input[name=selected_unit]:checked').val() || 'box';
        var unitName = $('#max-qty-unit').text();
        
        if (qty < minVal) {
            showStockWarning('Minimum order quantity is ' + minVal + ' ' + unitName + '.');
            $('#qty-input').focus();
            return;
        }
        if (!isNaN(maxVal) && qty > maxVal) {
            showStockWarning('Requested quantity (' + qty + ') exceeds available warehouse stock (' + maxVal + ' ' + unitName + ')!');
            $('#qty-input').focus();
            return;
        }

        hideStockWarning();

        var $btn = $(this);
        $btn.addClass('disabled').css('pointer-events', 'none');

        $.ajax({
            url: '<?= BASE_URL ?>/public/cart.php',
            type: 'POST',
            data: { action: 'add', id: productId, qty: qty, unit: selectedUnit },
            dataType: 'json',
            success: function(response) {
                $btn.removeClass('disabled').css('pointer-events', 'auto');
                if (response.status === 'success') {
                    hideStockWarning();
                    var toast = $('#shopeeToast');
                    toast.addClass('show');
                    setTimeout(function() {
                        toast.removeClass('show');
                    }, 2000);
                    
                    if (response.cart_count !== undefined) {
                        $('.badge').text(response.cart_count);
                        $('.cart-list').html(response.cart_html);
                    }
                } else {
                    showStockWarning(response.message || 'Could not add item to cart.');
                }
            },
            error: function(xhr) {
                $btn.removeClass('disabled').css('pointer-events', 'auto');
                var msg = 'Server connection error.';
                try {
                    var err = JSON.parse(xhr.responseText);
                    if (err && err.message) msg = err.message;
                } catch(e) {}
                showStockWarning(msg);
            }
        });
    });

    // Update active thumbnail border on carousel slide
    $('#carousel-example-1').on('slid.bs.carousel', function (e) {
        var idx = $(e.relatedTarget).index();
        $('#carousel-example-1 .carousel-indicators li').css('border-color', '#e2e8f0');
        $('#carousel-example-1 .carousel-indicators li').eq(idx).css('border-color', '#0b74e5');
    });

    // Custom Related Products Owl Carousel Controls
    $('.related-owl-prev').on('click', function(e) {
        e.preventDefault();
        $('.featured-products-box').trigger('prev.owl.carousel');
    });
    $('.related-owl-next').on('click', function(e) {
        e.preventDefault();
        $('.featured-products-box').trigger('next.owl.carousel');
    });
});
</script>

<!-- Chat Modal -->
<div class="modal fade" id="chatModal" tabindex="-1" role="dialog" aria-labelledby="chatModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header" style="background:#0b74e5;color:#fff;">
        <h5 class="modal-title" id="chatModalLabel"><i class="fas fa-comment-dots mr-2"></i> Chat with <span id="chat-seller-name"></span></h5>
        <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <div id="chat-login-warn" class="alert alert-warning d-none">
            You need to <a href="<?= BASE_URL ?>/public/login.php">login</a> to send a message.
        </div>
        <form id="chat-form">
          <input type="hidden" name="receiver_id" id="chat-receiver-id">
          <div class="form-group">
            <label>Subject <small class="text-muted">(optional)</small></label>
            <input type="text" name="subject" class="form-control" placeholder="e.g. Inquiry about bulk pricing">
          </div>
          <div class="form-group">
            <label>Message <span class="text-danger">*</span></label>
            <textarea name="body" class="form-control" rows="4" placeholder="Type your message to the seller..." required></textarea>
          </div>
          <div id="chat-feedback"></div>
          <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-paper-plane mr-1"></i> Send Message</button>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
$(document).ready(function() {
    // Open chat modal
    $(document).on('click', '.btn-chat-now', function() {
        var sellerId = $(this).data('seller-id');
        var sellerName = $(this).data('seller-name');
        $('#chat-receiver-id').val(sellerId);
        $('#chat-seller-name').text(sellerName);
        $('#chat-feedback').html('');
        $('#chat-form')[0].reset();
        $('#chat-receiver-id').val(sellerId);
        <?php if (!isset($_SESSION['user_id'])): ?>
            $('#chat-login-warn').removeClass('d-none');
            $('#chat-form button[type=submit]').prop('disabled', true);
        <?php endif; ?>
        $('#chatModal').modal('show');
    });

    // Send message via AJAX
    $('#chat-form').on('submit', function(e) {
        e.preventDefault();
        var btn = $(this).find('button[type=submit]');
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Sending...');
        $.ajax({
            url: '<?= BASE_URL ?>/app/ajax/send_message.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    $('#chat-feedback').html('<div class="alert alert-success"><i class="fas fa-check-circle"></i> Message sent! <a href="<?= BASE_URL ?>/public/messages.php">View in Inbox</a></div>');
                    $('#chat-form textarea, #chat-form input[name=subject]').val('');
                } else {
                    $('#chat-feedback').html('<div class="alert alert-danger">' + res.message + '</div>');
                }
                btn.prop('disabled', false).html('<i class="fas fa-paper-plane mr-1"></i> Send Message');
            },
            error: function() {
                $('#chat-feedback').html('<div class="alert alert-danger">Something went wrong. Please try again.</div>');
                btn.prop('disabled', false).html('<i class="fas fa-paper-plane mr-1"></i> Send Message');
            }
        });
    });
});
</script>




