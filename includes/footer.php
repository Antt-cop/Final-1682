    <!-- Start Instagram Feed  
    <div class="instagram-box">
        <div class="main-instagram owl-carousel owl-theme">
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-01.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-02.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-03.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-04.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-05.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-06.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-07.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-08.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-09.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div class="item">
                <div class="ins-inner-box">
                    <img src="<?= BASE_URL ?>/assets/images/instagram-img-05.jpg" alt="" />
                    <div class="hov-in">
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </div>
     End Instagram Feed  -->


    <!-- Start Footer  -->
    <footer>
    </footer>
    <!-- End Footer  -->

    <!-- Start copyright  -->
    <div class="footer-copyright">
        <p class="footer-company">All Rights Reserved. &copy; <?= date('Y') ?> <a href="<?= BASE_URL ?>/index.php" style="color: #ffd839; font-weight: 700;">Dong Khoi Store</a> &mdash; B2B Wholesale &amp; Canteen Distribution Platform</p>
    </div>

    <!-- Modern Floating Back to Top Button -->
    <a href="#" id="back-to-top" title="Back to top" style="display: none;">
        <i class="fas fa-arrow-up"></i>
    </a>

    <!-- ALL JS FILES -->
    <script src="<?= BASE_URL ?>/assets/js/jquery-3.2.1.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/jquery-ui.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/jquery.nicescroll.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/popper.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/bootstrap.min.js"></script>
    <!-- ALL PLUGINS -->
    <script src="<?= BASE_URL ?>/assets/js/jquery.superslides.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/bootstrap-select.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/inewsticker.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/bootsnav.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/images-loded.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/isotope.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/owl.carousel.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/baguetteBox.min.js"></script>
    <?php
    if (isset($extra_scripts)) {
        foreach ($extra_scripts as $script) {
            echo '    <script src="' . BASE_URL . '/assets/' . htmlspecialchars($script) . '"></script>' . "\n";
        }
    }
    ?>
    <script src="<?= BASE_URL ?>/assets/js/form-validator.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/contact-form-script.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/custom.js"></script>
    <script>
        window.BASE_URL = '<?= BASE_URL ?>';
        window.isLoggedIn = <?= (isset($_SESSION['user_id']) || isset($_SESSION['user_name'])) ? 'true' : 'false' ?>;
        var isLoggedIn = window.isLoggedIn;
    </script>
    <script src="<?= BASE_URL ?>/assets/js/image-search.js?v=<?= time() ?>"></script>

    <!-- Product Details Modal -->
    <div class="modal fade" id="productDetailsModal" tabindex="-1" role="dialog" aria-labelledby="productDetailsModalLabel" aria-hidden="true">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <form id="addToCartForm">
              <div class="modal-header">
                <h5 class="modal-title font-weight-bold" id="productDetailsModalLabel">Chi tiết sản phẩm & Thêm giỏ hàng</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                  <span aria-hidden="true">&times;</span>
                </button>
              </div>
              <div class="modal-body">
                  <input type="hidden" name="action" value="add">
                  <input type="hidden" name="id" id="modalProductId" value="">
                  <input type="hidden" name="unit" id="modalProductUnitKey" value="">
                  <h4 id="modalProductName" class="font-weight-bold text-dark">Product Name</h4>
                  <p class="mb-1"><strong>Giá sỉ:</strong> <span id="modalProductPrice" class="text-danger font-weight-bold">0 ₫</span> <small class="text-muted">/ <span id="modalProductUnit"></span></small></p>
                  <p class="mb-2"><small class="text-muted text-uppercase font-weight-bold">Quy cách:</small> <span id="modalProductSpec" class="font-weight-bold text-dark"></span></p>
                  <p class="mb-3"><strong>Tồn kho khả dụng:</strong> <span id="modalProductStock" class="badge badge-success">0</span></p>
                  
                  <div class="form-group mb-0">
                      <label for="modalProductQty" class="font-weight-bold">Số lượng mua (<span id="modalProductUnitLabel"></span>):</label>
                      <input type="number" class="form-control" name="qty" id="modalProductQty" value="1" min="1" max="9999" style="max-width: 140px;">
                      <small class="text-muted d-block mt-1" id="modalMaxQtyHint">Kho còn tối đa: <strong id="modalMaxQtyVal">0</strong></small>
                      <div id="modalStockAlert" class="text-danger font-weight-bold mt-2 d-none" style="font-size: 13px; line-height: 1.4;">
                          <i class="fas fa-exclamation-triangle mr-1"></i><span id="modalStockAlertText"></span>
                      </div>
                  </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Đóng</button>
                <button type="submit" class="btn btn-success" id="modalBtnAddToCart"><i class="fas fa-cart-plus mr-1"></i> Thêm vào giỏ</button>
              </div>
          </form>
        </div>
      </div>
    </div>

    <!-- Shopee-style Toast Notification -->
    <div class="shopee-toast" id="shopeeToast">
        <i class="fas fa-check-circle"></i>
        <span>Added successfully to cart</span>
    </div>

    <script>
    (function($) {
        if (!$) return;
        var isLoggedIn = (typeof window.isLoggedIn !== 'undefined') ? window.isLoggedIn : <?php echo (isset($_SESSION['user_id']) || isset($_SESSION['user_name'])) ? 'true' : 'false'; ?>;
        
        function showModalWarning(msg) {
            $('#modalStockAlertText').text(msg);
            $('#modalStockAlert').removeClass('d-none');
            $('#modalProductQty').addClass('is-invalid border-danger');
            $('#modalBtnAddToCart').prop('disabled', true).addClass('disabled');
        }

        function hideModalWarning() {
            $('#modalStockAlert').addClass('d-none');
            $('#modalStockAlertText').text('');
            $('#modalProductQty').removeClass('is-invalid border-danger');
            $('#modalBtnAddToCart').prop('disabled', false).removeClass('disabled');
        }

        $(document).ready(function() {
            $(document).on('click', '.add-to-cart-btn', function(e) {
                e.preventDefault();
                
                if (!isLoggedIn) {
                    window.location.href = '<?= BASE_URL ?>/public/login.php';
                    return;
                }

                var productId = $(this).data('id');
                
                $.ajax({
                    url: '<?= BASE_URL ?>/app/ajax/get_product.php',
                    type: 'GET',
                    data: { id: productId },
                    dataType: 'json',
                    success: function(response) {
                        if (response.status === 'success') {
                            var p = response.data;
                            $('#modalProductId').val(p.id);
                            $('#modalProductUnitKey').val(p.default_unit_key || 'box');
                            $('#modalProductName').text(p.name);
                            $('#modalProductPrice').text(p.default_unit_price_formatted || parseFloat(p.base_price).toFixed(2));
                            $('#modalProductUnit').text(p.default_unit_name || p.unit_type || 'đơn vị');
                            $('#modalProductUnitLabel').text(p.default_unit_name || p.unit_type || 'đơn vị');
                            $('#modalProductSpec').text(p.packaging_spec || '');

                            var maxQty = parseInt(p.max_available_unit_qty, 10);
                            if (isNaN(maxQty)) maxQty = 9999;

                            var stockText = p.storage_type === 'non_storable' ? 'Pre-order' : (maxQty + ' ' + (p.default_unit_name || p.unit_type || ''));
                            $('#modalProductStock').text(stockText);
                            $('#modalMaxQtyVal').text(maxQty);
                            hideModalWarning();

                            if (maxQty <= 0 && p.storage_type !== 'non_storable') {
                                $('#modalProductQty').val(0).prop('disabled', true);
                                showModalWarning('Sản phẩm này hiện đã hết hàng trong kho.');
                            } else {
                                $('#modalProductQty').val(1).prop('disabled', false).attr('max', maxQty);
                            }

                            $('#productDetailsModal').modal('show');
                        } else {
                            showModalWarning(response.message || 'Lỗi tải thông tin sản phẩm');
                            $('#productDetailsModal').modal('show');
                        }
                    },
                    error: function() {
                        showModalWarning('Không thể tải thông tin sản phẩm. Vui lòng thử lại sau.');
                        $('#productDetailsModal').modal('show');
                    }
                });
            });

            $('#modalProductQty').on('input change', function() {
                var max = parseInt($(this).attr('max'), 10);
                var val = parseInt($(this).val(), 10);
                var unitLabel = $('#modalProductUnitLabel').text() || 'đơn vị';

                if (!isNaN(max) && val > max) {
                    showModalWarning('Số lượng bạn nhập (' + val + ') vượt quá tồn kho (Tối đa ' + max + ' ' + unitLabel + ')!');
                } else if (val <= 0 || isNaN(val)) {
                    showModalWarning('Vui lòng nhập số lượng hợp lệ lớn hơn 0.');
                } else {
                    hideModalWarning();
                }
            });

            $('#addToCartForm').on('submit', function(e) {
                e.preventDefault();
                var max = parseInt($('#modalProductQty').attr('max'), 10);
                var qty = parseInt($('#modalProductQty').val(), 10);
                var unitLabel = $('#modalProductUnitLabel').text() || 'đơn vị';

                if (!isNaN(max) && qty > max) {
                    showModalWarning('Số lượng yêu cầu (' + qty + ') vượt quá tồn kho (Tối đa ' + max + ' ' + unitLabel + ')!');
                    $('#modalProductQty').focus();
                    return;
                }
                if (qty <= 0 || isNaN(qty)) {
                    showModalWarning('Vui lòng nhập số lượng hợp lệ lớn hơn 0.');
                    $('#modalProductQty').focus();
                    return;
                }

                hideModalWarning();
                var formData = $(this).serialize();
                var $btn = $('#modalBtnAddToCart');
                $btn.prop('disabled', true).addClass('disabled');
                
                $.ajax({
                    url: '<?= BASE_URL ?>/public/cart.php',
                    type: 'POST',
                    data: formData,
                    dataType: 'json',
                    success: function(response) {
                        $btn.prop('disabled', false).removeClass('disabled');
                        if (response.status === 'success') {
                            hideModalWarning();
                            $('#productDetailsModal').modal('hide');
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
                            showModalWarning(response.message || 'Lỗi thêm vào giỏ hàng');
                        }
                    },
                    error: function(xhr) {
                        $btn.prop('disabled', false).removeClass('disabled');
                        var msg = 'Lỗi kết nối máy chủ.';
                        try {
                            var err = JSON.parse(xhr.responseText);
                            if (err && err.message) msg = err.message;
                        } catch(e) {}
                        showModalWarning(msg);
                    }
                });
            });
        });
    })(window.jQuery || window.$);
    </script>
    <!-- AI Image Search Modal -->
    <?php include_once INCLUDES_PATH . '/image_search_modal.php'; ?>
</body>

</html>


