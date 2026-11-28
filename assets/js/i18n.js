/**
 * assets/js/i18n.js
 * Comprehensive, offline-first Bilingual (EN <-> VI) UI Translator for Dong Khoi Store
 * Covers 100% of Storefront, B2B Contracts, Checkout, Account, AI Search & Admin Panel.
 * Features: WeakMap exact English restoration, smart punctuation/count-badge matching,
 * and MutationObserver for dynamically rendered modals & AJAX tables.
 */
(function () {
    'use strict';

    function injectStyles() {
        if (document.getElementById('dk-lang-styles')) return;
        var style = document.createElement('style');
        style.id = 'dk-lang-styles';
        style.textContent = [
            '.dk-lang-switch{display:inline-flex;align-items:center;border-radius:999px;padding:2px;gap:2px;vertical-align:middle;line-height:1;}',
            '.dk-lang-storefront{background:rgba(255,255,255,0.16);border:1px solid rgba(255,255,255,0.32);margin-left:8px;}',
            '.dk-lang-admin{background:#e2e8f0;border:1px solid #cbd5e1;margin-right:12px;}',
            '.dk-lang-btn{border:none;background:transparent;font-size:11px;font-weight:700;padding:4px 9px;border-radius:999px;cursor:pointer;transition:all .15s ease;letter-spacing:.4px;outline:none!important;}',
            '.dk-lang-storefront .dk-lang-btn{color:rgba(255,255,255,0.85);}',
            '.dk-lang-storefront .dk-lang-btn:hover{color:#fff;}',
            '.dk-lang-storefront .dk-lang-btn.active{background:#ffffff;color:#0b74e5;box-shadow:0 1px 3px rgba(0,0,0,0.18);}',
            '.dk-lang-admin .dk-lang-btn{color:#475569;}',
            '.dk-lang-admin .dk-lang-btn:hover{color:#0f172a;}',
            '.dk-lang-admin .dk-lang-btn.active{background:#0b74e5;color:#ffffff;box-shadow:0 1px 3px rgba(11,116,229,0.3);}'
        ].join('');
        (document.head || document.documentElement).appendChild(style);
    }

    var RAW_DICT = {
        // ── Top Bar, Navigation & Footer ──
        'B2B Wholesale & Canteen Hub': 'Trung tâm Phân phối Sỉ B2B & Căn-tin',
        'B2B CANTEEN & WHOLESALE': 'PHÂN PHỐI SỈ B2B & CĂN-TIN',
        'B2B CANTEEN & WHOLESALE HUB': 'TRUNG TÂM PHÂN PHỐI SỈ B2B & CĂN-TIN',
        'B2B Wholesale & Canteen Distribution Platform': 'Nền tảng Phân phối Sỉ B2B & Căn-tin',
        '100% Genuine Quality': '100% Hàng Chính Hãng',
        'Help & Support': 'Trợ giúp & Hỗ trợ',
        'Wishlist': 'Yêu thích',
        'Register': 'Đăng ký',
        'Login': 'Đăng nhập',
        'Logout': 'Đăng xuất',
        'Home': 'Trang chủ',
        'About Us': 'Về chúng tôi',
        'Contact Us': 'Liên hệ',
        'Admin': 'Quản trị',
        'My Cart': 'Giỏ hàng',
        'VIEW CART': 'XEM GIỎ HÀNG',
        'View Cart': 'Xem giỏ hàng',
        'Your cart is empty.': 'Giỏ hàng của bạn đang trống.',
        'Total': 'Tổng cộng',
        'Search': 'Tìm kiếm',
        'Search by image (AI Vision)': 'Tìm kiếm bằng hình ảnh (AI Vision)',
        'DISTRIBUTOR': 'ĐẠI LÝ SỈ',
        'RETAIL': 'MUA LẺ / CĂN-TIN',
        'Distributor': 'Đại lý sỉ',
        'Retail / Canteen': 'Mua lẻ / Căn-tin',
        'Retail / Small Canteen': 'Mua lẻ / Căn-tin nhỏ',
        'Catalog': 'Danh mục sản phẩm',
        'Beverages': 'Đồ uống & Nước giải khát',
        'Canned Goods': 'Thực phẩm đóng hộp',
        'Fresh & Frozen': 'Tươi sống & Đông lạnh',
        'Dry Pantry Goods': 'Thực phẩm khô & Gia vị',
        'Full Wholesale Shop': 'Toàn bộ gian hàng sỉ',
        'Buyer Portal': 'Cổng Khách hàng',
        'Account & Orders': 'Tài khoản & Đơn hàng',
        'Account & Trade Credit': 'Tài khoản & Công nợ B2B',
        'Order & Batch Tracking': 'Theo dõi Đơn & Chuyến giao',
        'Wholesale Cart': 'Giỏ hàng sỉ',
        'Messages & Dispute Tickets': 'Tin nhắn & Khiếu nại',
        'About Dong Khoi Store': 'Về Dong Khoi Store',
        'Warehouse & Support': 'Kho hàng & Hỗ trợ',
        'Dong Khoi Central Warehouse, Ninh Kieu District, Can Tho City': 'Kho tổng Đồng Khởi, Quận Ninh Kiều, TP. Cần Thơ',
        'Dispatch Hours: Mon – Sat (06:00 – 18:00)': 'Giờ xuất kho: Thứ 2 – Thứ 7 (06:00 – 18:00)',
        'All Rights Reserved.': 'Bản quyền thuộc về',
        'ATTP Certified': 'Chứng nhận ATTP',
        '30-Day Monthly Credit': 'Công nợ 30 ngày hằng tháng',
        'Quick Links': 'Liên kết nhanh',
        'Back to top': 'Lên đầu trang',
        'B2B Support Chat': 'Chat hỗ trợ B2B',

        // ── Homepage Banners, Highlights & Product Grid ──
        'Trending': 'Xu hướng',
        'B2B WHOLESALE EXPO': 'HỘI CHỢ PHÂN PHỐI SỈ B2B',
        'BULK ORDERING FOR CANTEENS - FACTORY PRICES': 'NHẬP HÀNG SỐ LƯỢNG LỚN CHO CĂN-TIN - GIÁ TẬN XƯỞNG',
        'Discounts up to 35% for schools, canteens, and institutional catering': 'Chiết khấu đến 35% cho trường học, căn-tin và bếp ăn công nghiệp',
        'FREESHIP XTRA': 'MIỄN PHÍ VẬN CHUYỂN XTRA',
        '2-HOUR EXPRESS METRO DELIVERY': 'GIAO HỎA TỐC 2 GIỜ NỘI THÀNH',
        'Free shipping on bulk orders from 500,000 VND with on-site return warranty': 'Miễn phí giao hàng cho đơn sỉ từ 500.000 ₫ kèm đổi trả tận nơi',
        '100% GENUINE': '100% CHÍNH HÃNG',
        'VERIFIED ORIGIN - OFFICIAL VAT INVOICES': 'NGUỒN GỐC RÕ RÀNG - XUẤT HÓA ĐƠN VAT ĐẦY ĐỦ',
        'Fresh production dates, certified food safety and hygiene standards': 'Date sản xuất mới nhất, đạt chuẩn vệ sinh an toàn thực phẩm',
        'Previous': 'Trước',
        'Next': 'Sau',
        'CASE DISCOUNT': 'ƯU ĐÃI NGUYÊN THÙNG',
        'BUY BY THE CASE': 'MUA THEO THÙNG',
        'EXTRA 15% OFF': 'GIẢM THÊM 15%',
        'Applicable to soft drinks & instant noodles': 'Áp dụng cho nước giải khát & mì ăn liền',
        'VOUCHER 200K': 'VOUCHER 200K',
        'FIRST CANTEEN ORDER': 'ĐƠN CĂN-TIN ĐẦU TIÊN',
        'GET 200,000 VND OFF': 'GIẢM NGAY 200.000 ₫',
        'Flexible monthly statement credit reconciliation': 'Đối soát công nợ theo chu kỳ tháng linh hoạt',
        'Flash Sale': 'Giá Sốc Hôm Nay',
        'Vouchers': 'Mã Giảm Giá',
        'Dry Foods': 'Thực Phẩm Khô',
        'Fresh & Chilled': 'Tươi & Kho Mát',
        'VAT Invoices': 'Hóa Đơn VAT',
        '2H Delivery': 'Giao Nhanh 2H',
        'VIP Partners': 'Đối Tác VIP',
        'View All': 'Xem tất cả',
        'SOLD': 'ĐÃ BÁN',
        'FEATURED CATEGORIES': 'DANH MỤC NỔI BẬT',
        'wholesale products available': 'sản phẩm sỉ sẵn kho',
        'DONG KHOI MALL - OFFICIAL WHOLESALE DISTRIBUTION': 'DONG KHOI MALL - PHÂN PHỐI SỈ CHÍNH HÃNG',
        '7-Day Free Returns': 'Đổi trả miễn phí 7 ngày',
        '100% Authentic Brands': '100% Thương hiệu chính hãng',
        'Fast Canteen Delivery': 'Giao nhanh tận căn-tin',
        'Full VAT Tax Invoices': 'Xuất đầy đủ hóa đơn VAT',
        'Clear Search': 'Xóa tìm kiếm',
        'No matching wholesale products found!': 'Không tìm thấy sản phẩm sỉ phù hợp!',
        'Try searching with another keyword or explore our full catalog.': 'Hãy thử từ khóa khác hoặc xem toàn bộ danh mục sản phẩm.',
        'View All Products': 'Xem tất cả sản phẩm',
        'Preferred': 'Yêu thích',
        'Wholesale Case': 'Giá sỉ nguyên thùng',
        'Canteen Grade': 'Chuẩn căn-tin',
        'Dong Khoi Hub - Can Tho': 'Kho tổng Đồng Khởi - Cần Thơ',
        'Load More Products': 'Xem thêm sản phẩm',
        'Direct Factory Prices': 'Giá gốc tận nhà máy',
        'Directly sourced from top brands, providing the best wholesale margins.': 'Nhập trực tiếp từ hãng lớn, tối ưu biên lợi nhuận cho đại lý.',
        'Express 2-Hour Delivery': 'Giao nhanh hỏa tốc 2 giờ',
        'Dedicated delivery fleet serving schools, canteens, and enterprises.': 'Đội xe tải chuyên dụng phục vụ trường học, căn-tin và doanh nghiệp.',
        '100% Certified Food Safety': '100% Chuẩn An toàn Thực phẩm',
        'Fresh shelf life, transparent origins, and complete VAT documentation.': 'Hạn sử dụng mới, nguồn gốc minh bạch và đầy đủ chứng từ VAT.',
        '24/7 Dedicated Support': 'Hỗ trợ chuyên biệt 24/7',
        'Instant quotation, contract support, and flexible credit lines.': 'Báo giá nhanh, hỗ trợ hợp đồng khung và hạn mức công nợ linh hoạt.',
        'Free shipping on bulk orders - Search wholesale beverages, canned foods, instant noodles, sausages...': 'Miễn phí giao đơn sỉ - Tìm nước giải khát, đồ hộp, mì gói, xúc xích...',
        'Wholesale Catalog': 'Danh mục Hàng Sỉ',
        'Bulk Ordering': 'Đặt hàng số lượng lớn',
        'Wholesale prices': 'Giá sỉ chiết khấu',
        'Minimum order per box': 'Đặt tối thiểu theo thùng',
        'Fast B2B delivery': 'Giao hàng B2B nhanh chóng',
        'Invoice included': 'Bao gồm hóa đơn VAT',
        'Clear filters': 'Xóa bộ lọc',
        'Product Not Found': 'Không tìm thấy sản phẩm',

        // ── Quick View Modal & AI Image Search ──
        'Product Options & Add to Cart': 'Tùy chọn Quy cách & Thêm vào giỏ',
        'Product Name': 'Tên sản phẩm',
        'Wholesale Price': 'Giá sỉ',
        'Packaging': 'Quy cách',
        'Max available in warehouse': 'Tồn kho tối đa khả dụng',
        'Added successfully to cart': 'Đã thêm vào giỏ hàng thành công',
        'Search by Image': 'Tìm kiếm bằng Hình ảnh',
        'Powered by Google Gemini Vision to automatically identify products in Dong Khoi Store': 'Sử dụng Google Gemini Vision tự động nhận diện sản phẩm tại Dong Khoi Store',
        'AI Vision Smart Simulation Mode is Active!': 'Chế độ Mô phỏng Thông minh AI Vision đang bật!',
        'You can upload any product image, take a photo with your webcam, or select sample products below.': 'Bạn có thể tải ảnh sản phẩm, chụp bằng camera hoặc chọn ảnh mẫu bên dưới.',
        'Drag and drop an image here': 'Kéo thả hình ảnh vào đây',
        'Supports JPG, PNG, WEBP (up to 6MB). Or paste directly with': 'Hỗ trợ JPG, PNG, WEBP (tối đa 6MB). Hoặc dán trực tiếp bằng',
        'Browse from Device': 'Chọn ảnh từ thiết bị',
        'Take Photo': 'Chụp ảnh',
        'Snap Now': 'Chụp ngay',
        'Quick test with sample product images': 'Thử nhanh với ảnh sản phẩm mẫu',
        'Gemini AI is analyzing the image...': 'Gemini AI đang phân tích hình ảnh...',
        'Detecting packaging, brand, and extracting product keywords...': 'Đang nhận diện bao bì, thương hiệu và trích xuất từ khóa...',
        'Brand': 'Thương hiệu',
        'Scan Another Image': 'Quét hình ảnh khác',
        'No direct match found in catalog': 'Không tìm thấy sản phẩm khớp trực tiếp',
        'You can click below to search for similar keywords across the full store.': 'Bấm bên dưới để tìm kiếm theo từ khóa tương tự trên toàn cửa hàng.',
        'Unable to Analyze Image': 'Không thể phân tích hình ảnh',
        'An error occurred during recognition.': 'Đã xảy ra lỗi trong quá trình nhận diện.',
        'Try Again': 'Thử lại',
        'Capture photo with device camera': 'Chụp ảnh bằng camera thiết bị',

        // ── Shop, Product Detail & Packaging ──
        'Shop': 'Cửa hàng',
        'Shop Now': 'Mua ngay',
        'Shop Detail': 'Chi tiết sản phẩm',
        'Daily Discover': 'Gợi ý hôm nay',
        'All Categories': 'Tất cả danh mục',
        'All Products': 'Tất cả sản phẩm',
        'Featured Products': 'Sản phẩm nổi bật',
        'Best Sellers': 'Bán chạy nhất',
        'New Arrivals': 'Hàng mới về',
        'Categories': 'Danh mục',
        'Category': 'Danh mục',
        'Filter': 'Lọc',
        'Sort by': 'Sắp xếp theo',
        'Default': 'Mặc định',
        'Price: Low to High': 'Giá: Thấp đến Cao',
        'Price: High to Low': 'Giá: Cao đến Thấp',
        'Add to Cart': 'Thêm vào giỏ',
        'ADD TO CART': 'THÊM VÀO GIỎ',
        'Buy Now': 'Mua ngay',
        'Quick View': 'Xem nhanh',
        'View Details': 'Xem chi tiết',
        'In Stock': 'Còn hàng',
        'Out of Stock': 'Hết hàng',
        'Low Stock': 'Sắp hết hàng',
        'Available Stock': 'Tồn kho khả dụng',
        'Available': 'Khả dụng',
        'Stock': 'Tồn kho',
        'Showing': 'Đang hiển thị',
        'Quantity': 'Số lượng',
        'Price': 'Đơn giá',
        'Unit Price': 'Đơn giá',
        'Subtotal': 'Tạm tính',
        'Sub Total': 'Tạm tính',
        'Description': 'Mô tả sản phẩm',
        'Specifications': 'Quy cách đóng gói',
        'Packaging Spec': 'Quy cách đóng gói',
        'Packaging Unit': 'Đơn vị đóng gói',
        'Dispatch Unit': 'Đơn vị xuất kho',
        'Select Packaging Unit': 'Chọn quy cách đóng gói',
        'Full Case / Box': 'Nguyên thùng / Bao',
        'Pack / Tray': 'Lốc / Khay',
        'Single Unit': 'Đơn vị lẻ',
        'Box': 'Thùng',
        'Case': 'Thùng',
        'Sack': 'Bao',
        'Pack': 'Lốc',
        'Tray': 'Khay',
        'Unit': 'Đơn vị',
        'Units': 'Đơn vị',
        'Wholesale Volume Discounts': 'Chiết khấu mua sỉ theo số lượng',
        'Wholesale Distributor Mode': 'Chế độ Đại lý Phân phối Sỉ',
        'Minimum Order Quantity': 'Số lượng đặt tối thiểu (MOQ)',
        'Related Products': 'Sản phẩm liên quan',
        'Product': 'Sản phẩm',
        'Products': 'Sản phẩm',
        'Search products...': 'Tìm kiếm sản phẩm...',
        'No products found.': 'Không tìm thấy sản phẩm nào.',
        'Item added to cart!': 'Đã thêm sản phẩm vào giỏ hàng!',
        'Close': 'Đóng',

        // ── Cart & Checkout ──
        'Cart': 'Giỏ hàng',
        'Shopping Cart': 'Giỏ hàng',
        'Checkout': 'Thanh toán',
        'Order Summary': 'Tóm tắt đơn hàng',
        'Continue Shopping': 'Tiếp tục mua sắm',
        'Proceed to Checkout': 'Tiến hành thanh toán',
        'Update Cart': 'Cập nhật giỏ hàng',
        'Clear Cart': 'Xóa giỏ hàng',
        'Remove': 'Xóa',
        'Action': 'Thao tác',
        'Actions': 'Thao tác',
        'Shipping Fee': 'Phí vận chuyển',
        'Free Shipping': 'Miễn phí vận chuyển',
        '0 ₫ Free Shipping': '0 ₫ Miễn phí vận chuyển',
        'Discount': 'Chiết khấu',
        'Volume Discount': 'Chiết khấu sỉ',
        'Grand Total': 'Tổng thanh toán',
        'Total Amount': 'Tổng tiền',
        'Billing & Shipping Information': 'Thông tin giao nhận & thanh toán',
        'Shipping Address': 'Địa chỉ giao hàng',
        'Delivery Address': 'Địa chỉ giao hàng',
        'Delivery / Warehouse Address': 'Địa chỉ giao hàng / Kho nhận',
        'Full Name': 'Họ và tên',
        'Phone': 'Điện thoại',
        'Phone Number': 'Số điện thoại',
        'Email': 'Email',
        'Email Address': 'Địa chỉ Email',
        'Order Notes': 'Ghi chú đơn hàng',
        'Payment': 'Thanh toán',
        'Payment Method': 'Phương thức thanh toán',
        'Payment Methods': 'Phương thức thanh toán',
        'Payment Options': 'Tùy chọn thanh toán',
        'Payment Status': 'Trạng thái thanh toán',
        'Cash on Delivery (COD)': 'Thanh toán khi nhận hàng (COD)',
        'MoMo E-Wallet': 'Ví điện tử MoMo',
        'MoMo E-Wallet (Sandbox QR / ATM)': 'Ví điện tử MoMo (QR / ATM)',
        'VNPAY Gateway': 'Cổng thanh toán VNPAY',
        'VNPAY Gateway (Official Sandbox)': 'Cổng thanh toán VNPAY',
        'B2B Trade Credit': 'Công nợ B2B (30 ngày)',
        'Trade Credit': 'Công nợ B2B',
        'Trade Credit (30-Day Monthly SOA)': 'Công nợ B2B (Chốt 30 ngày)',
        'Split Credit': 'Cọc 30% + Công nợ',
        'Split Credit Deposit (30% Upfront)': 'Cọc 30% + Công nợ 70%',
        'Direct Bank Transfer (VietQR B2B)': 'Chuyển khoản Ngân hàng (VietQR B2B)',
        'Place Order': 'Đặt hàng ngay',
        'Confirm Order': 'Xác nhận đặt hàng',
        'Delivery Method': 'Phương thức giao hàng',
        'GHN Express Shipping': 'Giao Hàng Nhanh (GHN Express)',
        'Scheduled B2B Fleet Delivery': 'Giao xe tải định kỳ theo Hợp đồng',
        'Trade Credit Hold': 'Tạm khóa hạn mức công nợ',
        'Credit Hold Active': 'Đang khóa hạn mức công nợ',
        'MoMo Payment Result': 'Kết quả thanh toán MoMo',

        // ── Auth (Login & Register) ──
        'Welcome Back!': 'Chào mừng trở lại!',
        'Sign in to access retail & B2B distribution services': 'Đăng nhập để sử dụng dịch vụ bán lẻ & phân phối sỉ B2B',
        'Email or Username': 'Email hoặc Tên đăng nhập',
        'Enter your email or username': 'Nhập email hoặc tên đăng nhập',
        'Enter your password': 'Nhập mật khẩu',
        'Sign In': 'Đăng nhập',
        'Sign Up': 'Đăng ký tài khoản',
        'Register now': 'Đăng ký ngay',
        'Log in now': 'Đăng nhập ngay',
        'Join Dong Khoi Store': 'Tham gia Dong Khoi Store',
        'Select your buyer profile to get tailored packaging & fulfillment options': 'Chọn phân hạng tài khoản để nhận quy cách đóng gói & chính sách giao nhận phù hợp',
        'Select Account Tier': 'Chọn hạng tài khoản',
        'Instant activation.': 'Kích hoạt ngay lập tức.',
        'Order flexible small quantities (Packs, Trays, or Boxes) with GHN Express & instant checkout.': 'Đặt linh hoạt số lượng nhỏ (Lốc, Khay hoặc Thùng) giao GHN Express & thanh toán ngay.',
        'Bulk case distribution.': 'Phân phối sỉ nguyên thùng.',
        'Optional for individual retail buyers; required for Wholesale Distributors.': 'Tùy chọn cho khách lẻ; bắt buộc với Đại lý Phân phối Sỉ.',
        'Distributor Onboarding Policy': 'Chính sách duyệt Đại lý Phân phối',
        'Create Account': 'Tạo tài khoản',
        'Create New Account': 'Tạo tài khoản mới',
        'Password': 'Mật khẩu',
        'Current Password': 'Mật khẩu hiện tại',
        'New Password': 'Mật khẩu mới',
        'Confirm Password': 'Xác nhận mật khẩu',
        'Update Password': 'Cập nhật mật khẩu',
        'Minimum 6 characters': 'Tối thiểu 6 ký tự',
        'Re-enter password': 'Nhập lại mật khẩu',
        'Remember me': 'Ghi nhớ đăng nhập',
        'Forgot Password?': 'Quên mật khẩu?',
        'Already have an account?': 'Đã có tài khoản?',
        "Don't have an account?": 'Chưa có tài khoản?',
        'Account Type': 'Loại tài khoản',
        'Select Account Type': 'Chọn loại tài khoản',
        'Retail / Small Canteen Buyer': 'Khách mua lẻ / Căn-tin nhỏ',
        'Wholesale Distributor': 'Đại lý Phân phối Sỉ (B2B)',
        'Wholesale Distributor (Full-Case B2B)': 'Đại lý Phân phối Sỉ (Nguyên thùng B2B)',
        'Administrator': 'Quản trị viên',
        'Organization / Company Name': 'Tên đơn vị / Công ty / Căn-tin',
        'Full Name / Username': 'Họ tên / Tên đăng nhập',
        'Enter your full name or account username': 'Nhập họ tên hoặc tên đăng nhập',
        'Enter your email': 'Nhập địa chỉ email',
        'Enter your phone number': 'Nhập số điện thoại',
        'Street address, Ward, District, Province/City': 'Số nhà, Đường, Phường/Xã, Quận/Huyện, Tỉnh/TP',
        'Contact Phone': 'Số điện thoại liên hệ',
        'Contact Phone Number': 'Số điện thoại liên hệ',
        'Shipping Address Details': 'Chi tiết địa chỉ giao hàng',
        'This address will be used as the default shipping address for GHN orders.': 'Địa chỉ này sẽ được dùng làm địa chỉ giao hàng mặc định cho đơn GHN.',
        'Save Address': 'Lưu địa chỉ',

        // ── My Account, B2B Master Contract & E-Contract ──
        'Account': 'Tài khoản',
        'My Account': 'Tài khoản của tôi',
        'Account Overview': 'Tổng quan tài khoản',
        'Profile Information': 'Thông tin hồ sơ',
        'Edit Profile': 'Cập nhật hồ sơ',
        'Change Password': 'Đổi mật khẩu',
        'Security': 'Bảo mật',
        'Protected': 'Được bảo vệ',
        'Edit login, name, and mobile number': 'Chỉnh sửa tên đăng nhập, họ tên và số điện thoại',
        'Security Settings': 'Cài đặt bảo mật',
        'Addresses': 'Sổ địa chỉ',
        'GHN Shipping': 'Giao hàng GHN',
        'Address Book': 'Sổ địa chỉ giao nhận',
        'Delivery Address Book (GHN)': 'Sổ địa chỉ giao hàng (GHN)',
        'Manage payment methods': 'Quản lý phương thức thanh toán',
        'View your favorite products': 'Xem các sản phẩm đã lưu',
        'View Wishlist': 'Xem danh sách yêu thích',
        'Notifications': 'Thông báo',
        'Manage notifications and offers': 'Quản lý thông báo và ưu đãi',
        'Inbox & Alerts': 'Hộp thư & Thông báo',
        'Track delivery inspection claims, redelivery schedules, or credit deductions': 'Theo dõi khiếu nại giao hàng, lịch giao bù hoặc cấn trừ công nợ',
        'Manage Tickets': 'Quản lý khiếu nại',
        'Track, return, or buy things again': 'Theo dõi, đổi trả hoặc mua lại đơn hàng',
        'Track Orders': 'Theo dõi đơn hàng',
        'Order Tracking': 'Theo dõi đơn hàng',
        'Order History': 'Lịch sử đơn hàng',
        'My Orders': 'Đơn hàng của tôi',
        'Recent Orders': 'Đơn hàng gần đây',
        'Track Order': 'Theo dõi đơn',
        'Cancel Order': 'Hủy đơn hàng',
        'Report Dispute': 'Khiếu nại giao hàng',
        'Delivery Dispute Tickets': 'Phiếu Khiếu nại Giao hàng',
        'Messages & Support': 'Tin nhắn & Hỗ trợ',
        'Send Message': 'Gửi tin nhắn',
        'Subject': 'Tiêu đề',

        // ── B2B Contract Card & Modals ──
        'B2B Master Distribution Contract & 30-Day Trade Credit': 'Hợp đồng Phân phối Sỉ B2B & Công nợ 30 ngày',
        'Fixed SOA Settlement Cutoff': 'Hạn chót chốt công nợ cố định',
        '18:00 on the 5th of Every Month': '18:00 ngày 05 hằng tháng',
        '18:00 on the 5th of every month': '18:00 ngày 05 hằng tháng',
        '18:00 on the 5th of the following month': '18:00 ngày 05 tháng kế tiếp',
        '18:00, 5th-of-month': '18:00 ngày 05 hằng tháng',
        'Offer Ready — Signature Required': 'Đã có Offer — Chờ ký điện tử',
        'Proposal Under Admin Review': 'Đề xuất đang chờ Admin duyệt',
        'Contract Releases Paused': 'Lịch giao Hợp đồng đang tạm dừng',
        'Propose Master Supply Contract': 'Đề xuất Hợp đồng Cung ứng',
        'No Active Standing Supply Agreement': 'Chưa có Hợp đồng Cung ứng nào hiệu lực',
        'Request B2B Standing Contract': 'Đăng ký Hợp đồng khung B2B',
        'CONTRACT OFFER ISSUED': 'ĐÃ GỬI OFFER HỢP ĐỒNG',
        'Approved Credit Line': 'Hạn mức công nợ duyệt',
        'Security Deposit': 'Tiền ký quỹ / Đặt cọc',
        'Review & Digitally Sign E-Contract': 'Xem & Ký Hợp đồng điện tử',
        'PROPOSAL REFERENCE': 'MÃ ĐỀ XUẤT HỢP ĐỒNG',
        'Requested Schedule': 'Lịch giao đề xuất',
        'Under Administration credit evaluation.': 'Đang chờ Admin thẩm định hạn mức.',
        'Preview Submitted Proposal': 'Xem trước bản đề xuất',
        'MASTER CONTRACT NO.': 'SỐ HỢP ĐỒNG KHUNG',
        'Cadence': 'Chu kỳ giao',
        'Billing': 'Công nợ',
        '30-Day Monthly (Due 18:00, 5th)': '30 ngày hằng tháng (Hạn 18:00 ngày 05)',
        'Next Fleet Batch': 'Chuyến xe kế tiếp',
        'Settle Now': 'Thanh toán ngay',
        '30-DAY TRADE CREDIT LINE & EXPOSURE': 'HẠN MỨC & DƯ NỢ CÔNG NỢ 30 NGÀY',
        'Credit Line': 'Hạn mức tín dụng',
        'Unsettled Debt': 'Dư nợ chưa thanh toán',
        'Next SOA Cutoff': 'Kỳ chốt công nợ tới',
        'Propose B2B Standing Supply Contract': 'Đề xuất Hợp đồng Cung ứng B2B',
        'Standardized Credit Policy': 'Chính sách công nợ chuẩn',
        'Fixed 30-Day Monthly Billing Cycle': 'Chu kỳ công nợ cố định 30 ngày hằng tháng',
        'Contract Term Duration': 'Thời hạn Hợp đồng',
        '3 Months': '3 Tháng',
        '6 Months (Recommended)': '6 Tháng (Khuyên dùng)',
        '12 Months (Annual Partner)': '12 Tháng (Đối tác năm)',
        'Delivery Frequency': 'Tần suất giao hàng',
        'Bi-weekly (Every 2 Weeks)': '2 tuần / lần',
        'Est. Monthly Purchase (VND)': 'Doanh số dự kiến / tháng (VNĐ)',
        'Requested Credit Line (VND)': 'Hạn mức công nợ đề xuất (VNĐ)',
        'Preferred Fixed Fleet Delivery Days': 'Ngày giao xe cố định mong muốn',
        'Standing Recurring SKU Basket (Optional — Enables 1-Click Reorder)': 'Giỏ hàng định kỳ (Tùy chọn — Hỗ trợ đặt lại 1-Click)',
        '+ Add SKU Line': '+ Thêm sản phẩm',
        '-- Select Wholesale Product (Optional) --': '-- Chọn sản phẩm sỉ (Tùy chọn) --',
        'Minimum 5 full cases (Box/Sack) per SKU. Volume discounts (5%–20%) apply automatically.': 'Tối thiểu 5 thùng/bao mỗi mã. Tự động áp dụng chiết khấu sỉ 5%–20%.',
        'Warehouse Unloading / Cold-Chain Instructions': 'Hướng dẫn bốc dỡ kho / Bảo quản lạnh',
        'Scheduled Delivery Releases (Batches)': 'Lịch giao xe định kỳ (Các chuyến giao)',
        'Cut-off Deadline': 'Hạn chốt gom đơn',
        'Orders Merged': 'Số đơn đã gom',
        'In Transit': 'Đang vận chuyển',
        'No scheduled batches found for this agreement.': 'Chưa có chuyến giao xe nào cho hợp đồng này.',
        'Consolidated Statements of Account (SOA)': 'Bảng đối soát công nợ định kỳ (SOA)',
        'Statement Code': 'Mã bảng đối soát',
        '30-Day Cycle': 'Chu kỳ 30 ngày',
        'Balance Due': 'Số tiền cần trả',
        'Settled': 'Đã tất toán',
        'Due 5th 18:00': 'Hạn 18:00 ngày 05',
        'Reconciled': 'Đã đối soát',
        'B2B Master Contract': 'Hợp đồng Phân phối B2B',
        'B2B Master Distribution Agreement': 'Hợp đồng Phân phối Sỉ B2B',
        'Propose B2B Master Contract': 'Đề xuất Hợp đồng Phân phối B2B',
        'Submit Contract Proposal': 'Gửi đề xuất Hợp đồng',
        'Review & Sign E-Contract': 'Xem & Ký Hợp đồng điện tử',
        'Sign & Activate Master Contract': 'Ký & Kích hoạt Hợp đồng',
        '1-Click Contract Basket': 'Nạp giỏ hàng Hợp đồng (1-Click)',
        'E-Contract': 'Hợp đồng điện tử',
        'Print / Save PDF': 'In / Lưu PDF',
        'Pause Schedule': 'Tạm dừng lịch giao',
        'Resume Schedule': 'Tiếp tục lịch giao',
        'Standing Recurring SKU Basket': 'Danh sách hàng định kỳ (SKU Basket)',
        'Statements of Account (SOA)': 'Bảng đối soát công nợ (SOA)',
        'View Statements': 'Xem bảng đối soát',
        'Trade Credit Limit': 'Hạn mức công nợ',
        'Available Credit': 'Hạn mức khả dụng',
        'Current Debt': 'Dư nợ hiện tại',
        'Used Debt': 'Đã sử dụng',
        'Billing Cycle': 'Chu kỳ công nợ',
        'Settlement Cutoff': 'Hạn chót thanh toán',
        'Overdue (Credit Hold)': 'Quá hạn (Khóa công nợ)',
        'Under Administration Review': 'Đang chờ Admin thẩm định',
        'Awaiting Partner Digital Signature': 'Chờ đối tác ký điện tử',
        'Digitally Signed & Active': 'Đã ký điện tử & Đang hiệu lực',
        'Temporarily Paused': 'Đang tạm dừng',
        'Partner Digital Signature': 'Chữ ký điện tử của Đối tác',
        'Authorized Signatory Full Name': 'Họ tên người đại diện ký',
        'Back to My Account': 'Quay lại Tài khoản',
        'Back to Standing Contracts': 'Quay lại Hợp đồng khung',

        // ── Admin Sidebar, Dashboard & Common ──
        'Admin Panel': 'Trang Quản Trị',
        'Dashboard': 'Bảng điều khiển',
        'Dashboard Overview': 'Tổng quan hệ thống',
        'View Reports': 'Xem báo cáo',
        'Pending Delivery Dispute Ticket(s) Require Review!': 'Có phiếu khiếu nại giao hàng đang chờ xử lý!',
        'Buyers have submitted shortage/damage claims with delivery slip photos. Please review and approve redelivery or credit deduction.': 'Khách hàng đã gửi ảnh biên bản thiếu/hư hỏng hàng. Vui lòng kiểm tra và duyệt giao bù hoặc trừ công nợ.',
        'Low Stock Alerts': 'Cảnh báo sắp hết hàng',
        'Manage': 'Quản lý',
        'Min': 'Tối thiểu',
        'All products are well stocked.': 'Tất cả sản phẩm đều đủ tồn kho.',
        'Inventory': 'Kho hàng & Tồn kho',
        'Inventory Management': 'Quản lý Kho hàng & Tồn kho',
        'Total Storable Products': 'Tổng sản phẩm lưu kho',
        'Out of Stock (0 qty)': 'Hết hàng (SL = 0)',
        'In Stock (Normal)': 'Còn hàng (Bình thường)',
        'Stock List': 'Danh sách tồn kho',
        'All Stock Levels': 'Tất cả mức tồn kho',
        'Product & B2B Specs': 'Sản phẩm & Quy cách B2B',
        'WMS Stock (Discarding Loose Items)': 'Tồn kho WMS (Theo thùng/lốc chẵn)',
        'Adjust Stock (by Box)': 'Điều chỉnh tồn (theo Thùng)',
        'Min Stock Alert': 'Ngưỡng cảnh báo tồn',
        'No matching products found.': 'Không tìm thấy sản phẩm phù hợp.',
        'Showing storable products. Pre-order products do not track stock.': 'Đang hiển thị sản phẩm lưu kho. Hàng đặt trước không theo dõi tồn kho.',
        'Box quantity': 'Số lượng thùng',
        'Minimum stock alert level': 'Mức tồn kho tối thiểu cảnh báo',
        'Manage Products': 'Quản lý Sản phẩm',
        'Add Product': 'Thêm sản phẩm',
        'Product List': 'Danh sách sản phẩm',
        'Image': 'Hình ảnh',
        'Lot / Expiry': 'Số lô / HSD',
        'Zone': 'Khu kho',
        'Pre-order': 'Đặt trước',
        'Select category...': 'Chọn danh mục...',
        'Storage Type': 'Loại lưu trữ',
        'Storable (Dry goods, cans, etc.)': 'Hàng lưu kho (Hàng khô, đồ hộp...)',
        'Pre-order / Non-storable (Fresh meat, etc.)': 'Đặt trước / Không lưu kho (Tươi sống...)',
        'Sale Price (VND)': 'Giá bán (VNĐ)',
        'Stock Quantity': 'Số lượng tồn kho',
        'Origin': 'Xuất xứ',
        'Production Date': 'Ngày sản xuất',
        'Expiry Date': 'Hạn sử dụng',
        'Lot Number (Batch No.)': 'Số lô sản xuất',
        'Storage Zone': 'Khu vực lưu kho',
        'Standard Storage (Dry / Ambient)': 'Kho thường (Nhiệt độ phòng)',
        'Chilled Storage (0-4°C)': 'Kho mát (0–4°C)',
        'Frozen Storage (-18°C)': 'Kho đông (-18°C)',
        'Barcode (EAN-13)': 'Mã vạch (EAN-13)',
        'Dispatch Unit (Case / Box)': 'Đơn vị xuất kho (Thùng / Bao)',
        'Conversion Rate (Units per Box/Case)': 'Quy đổi (Số đơn vị lẻ / Thùng)',
        'Active (Visible)': 'Đang bán (Hiển thị)',
        'Inactive (Hidden)': 'Ngừng bán (Ẩn)',
        'Product Image': 'Ảnh sản phẩm',
        'Current image (leave blank to keep)': 'Ảnh hiện tại (để trống nếu giữ nguyên)',
        'Food Safety Certificate': 'Chứng nhận VSATTP',
        'View current file': 'Xem tệp hiện tại',
        'Save Product': 'Lưu sản phẩm',
        'Confirm Delete': 'Xác nhận xóa',
        'Delete Product?': 'Xóa sản phẩm này?',
        'This action cannot be undone.': 'Hành động này không thể hoàn tác.',
        'Manage Categories': 'Quản lý Danh mục',
        'Add Category': 'Thêm danh mục',
        'Category Name': 'Tên danh mục',
        'No categories yet.': 'Chưa có danh mục nào.',
        'Add New Category': 'Thêm danh mục mới',
        'Create Category': 'Tạo danh mục',
        'Edit Category': 'Sửa danh mục',
        'Update': 'Cập nhật',
        'Activate': 'Kích hoạt',

        // ── Admin Orders & Disputes ──
        'Orders': 'Đơn hàng',
        'Order': 'Đơn hàng',
        'Order ID': 'Mã đơn',
        'Manage Orders': 'Quản lý Đơn hàng',
        'All Orders': 'Tất cả đơn hàng',
        'Pending Dispute Tickets': 'Khiếu nại chờ xử lý',
        'All Statuses': 'Tất cả trạng thái',
        'Shipped': 'Đã xuất kho / Đang giao',
        'No orders found.': 'Không có đơn hàng nào.',
        'No recent orders found.': 'Chưa có đơn hàng gần đây.',
        'Urgent Restock': 'Nhập bổ sung gấp',
        'Batch Release': 'Giao theo chuyến xe',
        'Mail Sent': 'Đã gửi Email',
        'Dispute Pending': 'Đang khiếu nại',
        'Redelivery Approved': 'Đã duyệt giao bù',
        'Credit Deducted': 'Đã trừ công nợ',
        'Claim Rejected': 'Từ chối khiếu nại',
        'Refunded': 'Đã hoàn tiền',
        'Deposit': 'Đặt cọc',
        'Fleet Batch': 'Chuyến xe B2B',
        'Push GHN': 'Đẩy đơn GHN',
        'Resolve Ticket': 'Xử lý khiếu nại',
        'Resolve Dispute Now': 'Xử lý khiếu nại ngay',
        'Order Details': 'Chi tiết đơn hàng',
        'Details': 'Chi tiết',
        'Invoice': 'Hóa đơn',
        'Enter GHN Tracking Code': 'Nhập mã vận đơn GHN',
        'Tracking Code': 'Mã vận đơn',
        'Confirm & Update': 'Xác nhận & Cập nhật',
        'Search order/customer...': 'Tìm mã đơn / khách hàng...',
        'Track on GHN': 'Tra cứu trên GHN',
        'Disputes & Tickets': 'Khiếu nại & Sự cố',
        'Delivery Disputes & Claims Management': 'Quản lý Khiếu nại & Sự cố Giao hàng',
        'Review shortage/damage reports, inspect co-signed delivery manifests, and approve redelivery or credit deductions.': 'Kiểm tra báo cáo thiếu/hư hỏng, biên bản đồng kiểm và duyệt giao bù hoặc trừ công nợ.',
        'Redelivered': 'Đã giao bù',
        'All': 'Tất cả',
        'Ticket ID': 'Mã phiếu',
        'Customer / Canteen': 'Khách hàng / Căn-tin',
        'Issue Type': 'Loại sự cố',
        'Evidence': 'Bằng chứng',
        'Submitted': 'Ngày gửi',

        // ── Admin Standing Agreements, Billing, Customers, Reports, Settings ──
        'Standing Contracts': 'Hợp đồng khung B2B',
        'Credit & Billing': 'Công nợ & Đối soát',
        'Customers': 'Khách hàng & Đại lý',
        'Buyer Tier': 'Phân hạng khách',
        'Username': 'Tên đăng nhập',
        'Reports': 'Báo cáo & Thống kê',
        'GHN Settings': 'Cấu hình GHN',
        'SMTP Settings': 'Cấu hình Email SMTP',
        'Admin Account': 'Tài khoản Admin',
        'Back to Store': 'Về trang cửa hàng',
        'Toggle Sidebar': 'Thu gọn menu',
        'Standing Supply Agreements & Delivery Releases': 'Hợp đồng Cung ứng Định kỳ & Điều phối Giao xe',
        'Long-term distributor & canteen master contracts, periodic fleet scheduling, and WMS zone picking manifests.': 'Quản lý hợp đồng đại lý & căn-tin dài hạn, lịch xe giao định kỳ và phiếu soạn kho theo khu vực (WMS).',
        '+ New Standing Contract': '+ Tạo Hợp đồng khung mới',
        'New Standing Contract': 'Tạo Hợp đồng khung mới',
        'Institutional & Distributor Master Contracts': 'Danh sách Hợp đồng khung Đại lý & Đối tác',
        'Standing Supply': 'Cung ứng định kỳ',
        'Code': 'Mã HĐ',
        'Distributor / Partner': 'Đại lý / Đối tác',
        'Frequency & Days': 'Tần suất & Ngày giao',
        'Credit Line & Billing': 'Hạn mức & Công nợ',
        'Term Period': 'Thời hạn HĐ',
        'Status': 'Trạng thái',
        'Proposal Review': 'Chờ duyệt đề xuất',
        'Review & Offer': 'Duyệt & Gửi Offer',
        'Awaiting E-Sign': 'Chờ khách ký',
        'Signed & Active': 'Đã ký & Hiệu lực',
        'Paused': 'Tạm dừng',
        'Completed': 'Đã kết thúc',
        'Cancelled': 'Đã hủy',
        'Rejected': 'Đã từ chối',
        'Scheduled Delivery Releases (Fleet Batches)': 'Lịch Điều phối Giao xe Định kỳ (Fleet Batches)',
        'Consolidation Engine Active': 'Tự động gom đơn đang bật',
        'Release Code': 'Mã chuyến giao',
        'Agreement / Partner': 'Hợp đồng / Đối tác',
        'Scheduled Date': 'Ngày giao dự kiến',
        'Consolidation Cut-off': 'Chốt gom đơn',
        'Merged Orders': 'Đơn đã gom',
        'Batch Value': 'Giá trị chuyến',
        'WMS Manifest & Dispatch': 'Phiếu soạn kho & Điều phối',
        'No scheduled delivery releases yet.': 'Chưa có chuyến giao xe định kỳ nào.',
        'Picking Slip': 'Phiếu soạn kho',
        'Dispatch': 'Điều phối',
        'Open': 'Đang mở',
        'Locked': 'Đã khóa',
        'Scheduled': 'Đã lên lịch',
        'Packing': 'Đang đóng gói',
        'Dispatched': 'Đang giao xe',
        'Delivered': 'Đã giao hàng',
        'Weekly': 'Hằng tuần',
        'Bi-weekly': '2 tuần/lần',
        'Monthly': 'Hằng tháng',
        '+4 Weeks': '+4 Tuần',
        'Contract Title': 'Tiêu đề Hợp đồng',
        'Lifecycle Status': 'Trạng thái Hợp đồng',
        'Pending Admin Review': 'Chờ Admin thẩm định',
        'Issue Offer — Awaiting Partner E-Signature': 'Gửi Offer — Chờ đối tác ký điện tử',
        'Active (Signed & Scheduling Releases)': 'Đang hiệu lực (Đã ký & Lên lịch giao)',
        'Rejected / Declined': 'Từ chối đề xuất',
        'Approved Credit Line (VND)': 'Hạn mức công nợ duyệt (VNĐ)',
        'Escrow Deposit Required (VND)': 'Tiền ký quỹ / Đặt cọc (VNĐ)',
        'Billing Policy': 'Chính sách công nợ',
        '30-Day (5th 18:00 Cutoff)': '30 ngày (Chốt 18:00 ngày 05)',
        'Frequency': 'Tần suất giao',
        'Delivery Days (CSV)': 'Ngày giao trong tuần',
        'Est. Monthly Volume (VND)': 'Sản lượng dự kiến / tháng (VNĐ)',
        'Start Date': 'Ngày bắt đầu',
        'End Date': 'Ngày kết thúc',
        'Notes': 'Ghi chú',
        'Cancel': 'Hủy',
        'Save Changes': 'Lưu thay đổi',
        'Save Dispatch Status': 'Lưu trạng thái điều phối',
        'Create & Generate 4-Week Schedule': 'Tạo & Sinh lịch giao 4 tuần',
        'Batch Status': 'Trạng thái chuyến giao',
        'Fleet Truck Plate / Tracking Ref': 'Biển số xe / Mã vận đơn nội bộ',
        'Consolidated Orders': 'Số đơn đã gom',
        'B2B Trade Credit & Monthly Statements of Account': 'Công nợ B2B & Bảng đối soát công nợ tháng',
        'Generate Statement (SOA)': 'Xuất bảng đối soát (SOA)',
        'TOTAL B2B CREDIT LINE': 'TỔNG HẠN MỨC CÔNG NỢ B2B',
        'OUTSTANDING TRADE DEBT': 'TỔNG DƯ NỢ CHƯA THANH TOÁN',
        'ESCROW SECURITY DEPOSITS': 'TỔNG TIỀN KÝ QUỸ ĐẢM BẢO',
        'Manage Customers & Distributors': 'Quản lý Khách hàng & Đại lý Phân phối',
        'Add Account': 'Thêm tài khoản',
        'Distributors (Tier 1)': 'Đại lý sỉ (Hạng 1)',
        'Retail Buyers (Tier 2)': 'Khách lẻ / Căn-tin (Hạng 2)',
        'Total Revenue': 'Tổng doanh thu',
        'Total Orders': 'Tổng đơn hàng',
        'Total Customers': 'Tổng khách hàng',
        'Total Products': 'Tổng sản phẩm',
        'Pending': 'Chờ xử lý',
        'Confirmed': 'Đã xác nhận',
        'Processing': 'Đang chuẩn bị',
        'Delivering': 'Đang giao hàng',
        'Returned': 'Đã hoàn trả',
        'Paid': 'Đã thanh toán',
        'Unpaid': 'Chưa thanh toán',
        'Partial': 'Thanh toán một phần',
        'Overdue': 'Quá hạn',
        'Active': 'Hoạt động',
        'Inactive': 'Ngừng hoạt động',
        'Approved': 'Đã duyệt',
        'Suspended': 'Tạm khóa',
        'Approve': 'Phê duyệt',
        'Reject': 'Từ chối',
        'Edit': 'Sửa',
        'Delete': 'Xóa',
        'View': 'Xem',
        'Save': 'Lưu',
        'Submit': 'Gửi',
        'Export': 'Xuất dữ liệu',
        'Print': 'In',
        'Search...': 'Tìm kiếm...',
        'Date': 'Ngày',
        'Customer': 'Khách hàng',
        'Partner': 'Đối tác',
        'Amount': 'Số tiền',
        'Balance': 'Số dư',
        'Due Date': 'Hạn thanh toán',
        'Statements': 'Bảng đối soát',
        'Generate Statement': 'Xuất bảng đối soát',
        'Record Payment': 'Ghi nhận thanh toán',
        'Mark as Paid': 'Đánh dấu đã thanh toán',
        'Manage Customers': 'Quản lý khách hàng',
        'Pending Approval': 'Chờ phê duyệt',
        'None': 'Không có',
        'Releases': 'Chuyến giao',
        'View Statements of Account': 'Xem bảng đối soát công nợ',
        'Dispute Tickets': 'Phiếu khiếu nại',
        'Review & Resolve Tickets': 'Xem & Xử lý khiếu nại',
        'Matching Products in Catalog': 'Sản phẩm khớp trong danh mục',

        // ── All Dropdown Options (Dispatch, Agreements, Billing, Customers, Checkout, Disputes) ──
        'Scheduled (Pending Preparation)': 'Đã lên lịch (Chờ chuẩn bị hàng)',
        'Packing (Warehouse Picking in Progress)': 'Đang đóng gói (Kho đang soạn hàng)',
        'Dispatched (Fleet Out for Delivery & Notify Buyer)': 'Đang giao xe (Xe xuất bến & Gửi mail báo khách)',
        'Delivered (Sync All Merged Orders to Delivered)': 'Đã giao hàng (Đồng bộ toàn bộ đơn gom thành Đã giao)',
        'Send E-Contract Offer for Partner Signature (Recommended)': 'Gửi Offer Hợp đồng chờ đối tác ký (Khuyên dùng)',
        'Activate Immediately & Schedule 4 Weeks': 'Kích hoạt ngay & Tự sinh lịch giao 4 tuần',
        'Corporate Bank Wire Transfer (VAT Invoice)': 'Chuyển khoản Ngân hàng Doanh nghiệp (Hóa đơn VAT)',
        'Institutional Payment Order / Check': 'Ủy nhiệm chi / Séc doanh nghiệp',
        'MoMo B2B Corporate Wallet': 'Ví doanh nghiệp MoMo B2B',
        'Wholesale Distributor (Tier 1 - Bulk Box/Sack)': 'Đại lý Phân phối Sỉ (Hạng 1 - Nguyên Thùng/Bao)',
        'Retail / Small Canteen Buyer (Tier 2 - Pack/Box)': 'Khách mua lẻ / Căn-tin nhỏ (Hạng 2 - Lốc/Thùng)',
        'Pending (Awaiting Approval)': 'Chờ duyệt (Đang đợi Admin phê duyệt)',
        'Inactive (Suspended)': 'Ngừng hoạt động (Tạm ngưng)',
        'Banned': 'Đã khóa vĩnh viễn',
        'Missing Items / Case Shortage': 'Thiếu hàng / Thiếu số lượng thùng',
        'Damaged or Dented Packaging in Transit': 'Hàng hư hỏng / Móp méo trong quá trình vận chuyển',
        'Wrong Items / Incorrect Packaging Spec': 'Giao sai sản phẩm / Sai quy cách đóng gói',
        'Other Delivery Issue': 'Sự cố giao hàng khác',
        'Select Province/City...': 'Chọn Tỉnh / Thành phố...',
        'Select District...': 'Chọn Quận / Huyện...',
        'Select Ward...': 'Chọn Phường / Xã...',
        'Loading...': 'Đang tải...',
        'Delivery Channel': 'Kênh giao hàng',
        'Scheduled Fleet Batch': 'Chuyến xe định kỳ B2B',
        'Dong Khoi Own Fleet': 'Xe tải nội bộ Đồng Khởi',
        'Check Order Items': 'Kiểm tra danh sách hàng',
        'All Channels': 'Tất cả kênh giao',
        'B2B Fleet / Own Truck': 'Xe tải nội bộ B2B',
        'GHN Express (Light Parcel)': 'GHN Express (Kiện nhẹ)',
        'Own Truck': 'Điều xe nội bộ',
        'Enter Dispatch / Tracking Reference': 'Nhập mã vận đơn / Biển số xe giao',
        'Tracking Code / Truck Plate': 'Mã vận đơn GHN / Biển số xe tải',
        'Order Placed': 'Đã đặt hàng',
        'Delivery Completed': 'Giao hàng hoàn tất',
        'Confirm Full Receipt (Manifest)': 'Xác nhận nhận đủ hàng (Biên bản)',
        "I've Received My Order": 'Tôi đã nhận được hàng',
        'Report Shortage / Issue': 'Báo thiếu / Hư hỏng hàng',
        'Waiting for dispatch ref': 'Đang chờ mã điều phối',
        'Tracking Order': 'Tra cứu vận đơn',
        'Wholesale Orders & Delivery Releases': 'Đơn hàng Sỉ & Chuyến giao Định kỳ',
        'Delivery Tracking Dashboard': 'Theo dõi Đơn hàng & Vận chuyển',
        'Current Status': 'Trạng thái hiện tại'
    };

    var EXACT_MAP = Object.create(null);
    var LOWER_MAP = Object.create(null);
    Object.keys(RAW_DICT).forEach(function (k) {
        var norm = k.replace(/\s+/g, ' ').trim();
        EXACT_MAP[norm] = RAW_DICT[k];
        LOWER_MAP[norm.toLowerCase()] = RAW_DICT[k];
    });

    function lookupExact(str) {
        if (EXACT_MAP[str]) return EXACT_MAP[str];
        var low = str.toLowerCase();
        if (LOWER_MAP[low]) return LOWER_MAP[low];
        return null;
    }

    var PATTERNS = [
        [/^Edit Standing Contract\s*(#[A-Z0-9-]+)?$/i, function (_, code) { return 'Chỉnh sửa Hợp đồng khung' + (code ? ' ' + code : ''); }],
        [/^Dispatch Release\s*(#[A-Z0-9-]+)$/i, 'Điều phối Chuyến giao $1'],
        [/^Master Contract\s*(#[A-Z0-9-]+)$/i, 'Hợp đồng khung $1'],
        [/^Order\s*#(\d+)$/i, 'Đơn hàng #$1'],
        [/^30-Day\s*[•·]\s*5th\s*18:00$/i, '30 ngày • Chốt 18:00 ngày 05'],
        [/^1-Click Contract Basket\s*\((\d+)\s*SKUs?\)$/i, 'Nạp giỏ Hợp đồng ($1 SKU)'],
        [/^(\d+(?:\.\d+)?)%\s*Utilized$/i, 'Đã dùng $1%'],
        [/^(\d+)%\s*Match$/i, 'Khớp $1%'],
        [/^(\d+)\s+orders?$/i, '$1 đơn hàng'],
        [/^(\d+)\s+order\(s\)$/i, '$1 đơn hàng'],
        [/^(\d+)\s+items?$/i, '$1 sản phẩm'],
        [/^(\d+)\s+cases?$/i, '$1 thùng'],
        [/^(\d+)\s+boxes?$/i, '$1 thùng'],
        [/^(\d+)\s+packs?$/i, '$1 lốc'],
        [/^(\d+)\s+tickets?$/i, '$1 phiếu'],
        [/^(\d+)\s+new$/i, '$1 mới'],
        [/^Min(?:imum)?\s+(\d+)\s+cases?$/i, 'Tối thiểu $1 thùng'],
        [/^Welcome back,\s*(.+)$/i, 'Chào mừng trở lại, $1'],
        [/^Welcome,\s*(.+?)!?$/i, 'Xin chào, $1!'],
        [/^Back to\s+(.+)$/i, function (_, target) { return 'Quay lại ' + (lookupExact(target.trim()) || target); }],
        [/^(.+?)\s*\((\d+)\)$/, function (_, label, num) {
            var tr = lookupExact(label.trim());
            return tr ? (tr + ' (' + num + ')') : (_);
        }],
        [/^Stock:\s*(.+)$/i, 'Tồn kho: $1'],
        [/^Order Quantity\s*\(([^)]+)\)$/i, 'Số lượng đặt ($1)'],
        [/^Search results for:\s*"(.+)"$/i, 'Kết quả tìm kiếm cho: "$1"']
    ];

    var INLINE_PHRASES = [
        [/30-Day Monthly Statement of Account/gi, 'Bảng đối soát công nợ 30 ngày hằng tháng'],
        [/Statement of Account \(SOA\)/gi, 'Bảng đối soát công nợ (SOA)'],
        [/18:00 on the 5th of every month/gi, '18:00 ngày 05 hằng tháng'],
        [/18:00 on the 5th of the following month/gi, '18:00 ngày 05 tháng kế tiếp'],
        [/18:00 on the 5th/gi, '18:00 ngày 05 hằng tháng'],
        [/Trade Credit Hold/gi, 'Tạm khóa hạn mức công nợ'],
        [/Wholesale Distributor/gi, 'Đại lý Phân phối Sỉ'],
        [/Retail \/ Small Canteen Buyer/gi, 'Khách mua lẻ / Căn-tin nhỏ'],
        [/Fixed 30-Day Monthly Billing Cycle/gi, 'Chu kỳ công nợ cố định 30 ngày hằng tháng']
    ];

    function translateString(text) {
        if (!text || typeof text !== 'string') return text;
        var leading = text.match(/^\s*/)[0];
        var trailing = text.match(/\s*$/)[0];
        var core = text.trim();
        if (!core) return text;

        var norm = core.replace(/\s+/g, ' ');

        // 1. Direct lookup
        var hit = lookupExact(norm);
        if (hit) return leading + hit + trailing;

        // 2. Strip decorative prefix (•, ⚠, -) and suffix (:, *, →) then lookup
        var preMatch = norm.match(/^([•·⚠]+\s*)/);
        var sufMatch = norm.match(/(\s*[:*→]+)$/);
        if (preMatch || sufMatch) {
            var pre = preMatch ? preMatch[1] : '';
            var suf = sufMatch ? sufMatch[1] : '';
            var inner = norm.slice(pre.length, norm.length - suf.length).trim();
            var innerHit = lookupExact(inner);
            if (innerHit) {
                return leading + pre + innerHit + suf + trailing;
            }
        }

        // 3. Pattern rules
        for (var i = 0; i < PATTERNS.length; i++) {
            if (PATTERNS[i][0].test(norm)) {
                var res = norm.replace(PATTERNS[i][0], PATTERNS[i][1]);
                if (res !== norm) return leading + res + trailing;
            }
        }

        // 4. Inline phrase replacements for longer sentences
        var replaced = norm;
        var changed = false;
        for (var j = 0; j < INLINE_PHRASES.length; j++) {
            if (INLINE_PHRASES[j][0].test(replaced)) {
                replaced = replaced.replace(INLINE_PHRASES[j][0], INLINE_PHRASES[j][1]);
                changed = true;
            }
        }
        return changed ? (leading + replaced + trailing) : text;
    }

    var origTextMap = new WeakMap();
    var origAttrMap = new WeakMap();
    var origDocTitle = null;
    var SKIP_TAGS = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, CODE: 1, PRE: 1, TEXTAREA: 1 };
    var TRANSLATE_ATTRS = ['placeholder', 'title', 'aria-label'];

    function isSkippedNode(node) {
        var el = node.nodeType === 1 ? node : node.parentElement;
        while (el) {
            if (SKIP_TAGS[el.tagName]) return true;
            if (el.classList && el.classList.contains('notranslate')) return true;
            el = el.parentElement;
        }
        return false;
    }

    var currentLang = 'en';
    var isTranslating = false;

    function processNode(root, lang) {
        if (!root) return;

        // Translate page title
        if (origDocTitle === null) origDocTitle = document.title;
        if (lang === 'vi') {
            var parts = origDocTitle.split(' - ');
            document.title = parts.map(function (p) { return translateString(p); }).join(' - ');
        } else if (origDocTitle !== null) {
            document.title = origDocTitle;
        }

        // 1. Text nodes
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null, false);
        var node;
        while ((node = walker.nextNode())) {
            if (!node.nodeValue || !node.nodeValue.trim()) continue;
            if (isSkippedNode(node)) continue;

            if (lang === 'vi') {
                if (!origTextMap.has(node)) {
                    origTextMap.set(node, node.nodeValue);
                }
                var orig = origTextMap.get(node);
                var translated = translateString(orig);
                if (translated !== node.nodeValue) {
                    node.nodeValue = translated;
                }
            } else {
                if (origTextMap.has(node)) {
                    var origEn = origTextMap.get(node);
                    if (node.nodeValue !== origEn) {
                        node.nodeValue = origEn;
                    }
                }
            }
        }

        // 2. Attributes
        var elements = (root.nodeType === 1) ? [root] : [];
        if (root.querySelectorAll) {
            var all = root.querySelectorAll('input, textarea, button, a, select, [title], [placeholder], [aria-label]');
            for (var i = 0; i < all.length; i++) elements.push(all[i]);
        }

        for (var e = 0; e < elements.length; e++) {
            var el = elements[e];
            if (isSkippedNode(el)) continue;

            var saved = origAttrMap.get(el);
            if (lang === 'vi') {
                if (!saved) {
                    saved = {};
                    origAttrMap.set(el, saved);
                }
                for (var a = 0; a < TRANSLATE_ATTRS.length; a++) {
                    var attr = TRANSLATE_ATTRS[a];
                    if (el.hasAttribute(attr)) {
                        if (!(attr in saved)) saved[attr] = el.getAttribute(attr);
                        var tr = translateString(saved[attr]);
                        if (tr !== el.getAttribute(attr)) el.setAttribute(attr, tr);
                    }
                }
                if (el.tagName === 'INPUT' && (el.type === 'submit' || el.type === 'button') && el.value) {
                    if (!('value' in saved)) saved.value = el.value;
                    var trVal = translateString(saved.value);
                    if (trVal !== el.value) el.value = trVal;
                }
            } else if (saved) {
                Object.keys(saved).forEach(function (attr) {
                    if (attr === 'value') {
                        el.value = saved.value;
                    } else {
                        el.setAttribute(attr, saved[attr]);
                    }
                });
            }
        }
    }

    function updateButtons(lang) {
        var btns = document.querySelectorAll('[data-lang-btn]');
        for (var i = 0; i < btns.length; i++) {
            var b = btns[i];
            if (b.getAttribute('data-lang-btn') === lang) {
                b.classList.add('active');
            } else {
                b.classList.remove('active');
            }
        }
        document.documentElement.setAttribute('lang', lang);
    }

    function applyLanguage(lang, persist) {
        lang = (lang === 'vi') ? 'vi' : 'en';
        currentLang = lang;
        window.DK_LANG = lang;

        isTranslating = true;
        try {
            processNode(document.body, lang);
            updateButtons(lang);
        } finally {
            isTranslating = false;
        }

        if (persist) {
            try {
                document.cookie = 'dk_lang=' + lang + '; path=/; max-age=' + (86400 * 30) + '; SameSite=Lax';
                var base = (typeof window.BASE_URL === 'string') ? window.BASE_URL : '';
                fetch(base + '/app/ajax/set_lang.php?lang=' + encodeURIComponent(lang), {
                    method: 'GET',
                    credentials: 'same-origin'
                }).catch(function () {});
            } catch (err) {}
        }
    }

    var observerTimer = null;
    function startObserver() {
        if (!window.MutationObserver || !document.body) return;
        var observer = new MutationObserver(function () {
            if (isTranslating || currentLang !== 'vi') return;
            clearTimeout(observerTimer);
            observerTimer = setTimeout(function () {
                if (currentLang === 'vi' && !isTranslating) {
                    isTranslating = true;
                    try {
                        processNode(document.body, 'vi');
                        updateButtons('vi');
                    } finally {
                        isTranslating = false;
                    }
                }
            }, 60);
        });
        observer.observe(document.body, { childList: true, subtree: true });
    }

    function readCookieLang() {
        var m = document.cookie.match(/(?:^|;\s*)dk_lang=(en|vi)(?:;|$)/);
        return m ? m[1] : null;
    }

    function init() {
        injectStyles();
        var initial = window.DK_LANG || readCookieLang() || 'en';
        currentLang = (initial === 'vi') ? 'vi' : 'en';
        updateButtons(currentLang);
        if (currentLang === 'vi') {
            applyLanguage('vi', false);
        }
        startObserver();
    }

    window.DKI18n = {
        setLang: function (lang) { applyLanguage(lang, true); },
        getLang: function () { return currentLang; },
        translate: translateString
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
