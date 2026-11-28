-- Pre-cleanup Backup generated on 2026-10-18 14:34:48
SET FOREIGN_KEY_CHECKS = 0;

-- Table: `users`
DROP TABLE IF EXISTS `users_pre_cleanup`;
CREATE TABLE `users_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `role` enum('admin','distributor','buyer_canteen') DEFAULT 'buyer_canteen',
  `institution_name` varchar(150) DEFAULT NULL,
  `credit_limit` decimal(12,2) NOT NULL DEFAULT '20000000.00',
  `current_debt` decimal(12,2) NOT NULL DEFAULT '0.00',
  `security_deposit` decimal(12,2) NOT NULL DEFAULT '0.00',
  `certificate_path` text,
  `contact_phone` varchar(20) DEFAULT NULL,
  `shipping_address` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `status` enum('active','inactive','banned','pending','approved','rejected') DEFAULT 'active',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `rejection_reason` text,
  `registration_attempts` int DEFAULT '1',
  `login_token` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `users_pre_cleanup` VALUES
('1', 'admin', '$2y$10$sgE39gbPJM3Ztcrpj7GCoeRp9Z1.YSHDOQ.MKbP61Cyb2Dok1V/xi', 'admin@dkstore.com', 'admin', NULL, '20000000.00', '0.00', '0.00', NULL, NULL, NULL, '2026-06-12 14:42:57', 'active', '2026-10-18 12:07:26', NULL, '1', 'admin_quick_login_token_123'),
('5', 'tuanan', '$2y$10$sgE39gbPJM3Ztcrpj7GCoeRp9Z1.YSHDOQ.MKbP61Cyb2Dok1V/xi', 'trantuananstr@gmail.com', 'buyer_canteen', 'Greenwich Vietnam Canteen - District 7 Campus', '35000000.00', '0.00', '10000000.00', NULL, '0917379031', '20 Cong Hoa Street, Ward 12, Tan Binh District, HCMC', '2026-10-08 12:59:30', 'active', '2026-10-18 12:07:26', NULL, '1', 'client_quick_login_token_123'),
('6', 'Test User', '$2y$10$sgE39gbPJM3Ztcrpj7GCoeRp9Z1.YSHDOQ.MKbP61Cyb2Dok1V/xi', 'testuser@example.com', 'buyer_canteen', 'FPT University Central Dining Hall', '25000000.00', '0.00', '5000000.00', NULL, '0901234567', 'High-Tech Park, Thu Duc City, HCMC', '2026-10-12 17:06:14', 'active', '2026-10-18 12:07:26', NULL, '1', NULL),
('8', 'User88', '$2y$10$sgE39gbPJM3Ztcrpj7GCoeRp9Z1.YSHDOQ.MKbP61Cyb2Dok1V/xi', 'user88@example.com', 'buyer_canteen', NULL, '20000000.00', '0.00', '0.00', NULL, '0901234567', '123 Le Loi', '2026-10-12 23:01:42', 'active', '2026-10-18 12:07:26', NULL, '1', NULL),
('9', 'Admin User', '$2y$10$sgE39gbPJM3Ztcrpj7GCoeRp9Z1.YSHDOQ.MKbP61Cyb2Dok1V/xi', 'admin@dongkhoistore.com', 'buyer_canteen', NULL, '20000000.00', '0.00', '0.00', NULL, '0900000000', 'Ho Chi Minh', '2026-10-14 16:33:03', 'active', '2026-10-18 12:07:26', NULL, '1', NULL),
('10', 'aaaa', '$2y$10$OD/ZheF8yZL.FFA5MOL4AeOtsfJbuZXCbh6B0qBjDiSlrSap.SjwC', 'test@test.test', 'buyer_canteen', NULL, '20000000.00', '0.00', '0.00', NULL, '0123456789', 'a', '2026-10-18 14:55:32', 'active', '2026-10-18 14:55:32', NULL, '1', NULL);

-- Table: `products`
DROP TABLE IF EXISTS `products_pre_cleanup`;
CREATE TABLE `products_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `category_id` int DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `description` text,
  `image_url` varchar(255) DEFAULT NULL,
  `base_price` decimal(10,2) NOT NULL,
  `price_pack` decimal(10,2) DEFAULT NULL,
  `price_box` decimal(10,2) DEFAULT NULL,
  `min_order_unit` enum('pack','box') NOT NULL DEFAULT 'pack',
  `stock_quantity` int DEFAULT '0',
  `unit_type` varchar(50) DEFAULT 'box',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `min_stock_level` int DEFAULT '10',
  `status` enum('active','inactive') DEFAULT 'active',
  `seller_id` int DEFAULT NULL,
  `production_date` date DEFAULT NULL,
  `expiration_date` date DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `safety_certificate` text,
  `approval_status` enum('pending','approved','rejected') DEFAULT 'approved',
  `admin_message` text,
  `storage_type` enum('storable','non_storable') DEFAULT 'storable',
  `sku` varchar(50) DEFAULT NULL,
  `barcode` varchar(50) DEFAULT NULL,
  `box_unit` varchar(50) DEFAULT NULL,
  `pack_unit` varchar(50) DEFAULT 'Lốc',
  `pack_size` int NOT NULL DEFAULT '1',
  `conversion_rate` int DEFAULT '1',
  `purchase_price` decimal(10,2) DEFAULT '0.00',
  `gross_weight_kg` decimal(10,2) DEFAULT '0.00',
  `cbm_per_box` decimal(10,3) DEFAULT '0.000',
  `lot_number` varchar(50) DEFAULT NULL,
  `storage_zone` varchar(50) DEFAULT NULL,
  `images` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=102 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `products_pre_cleanup` VALUES
('1', '1', 'Zero Degree Green Tea 500ml', 'High quality Zero Degree Green Tea 500ml, bottled with natural green tea leaves, officially distributed wholesale.', 'images/bev-001-main.jpg', '55000.00', '55000.00', '210000.00', 'pack', '1042', 'Bottle', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-001', '8931650611161', 'Box', 'Pack', '6', '24', '15800.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-001-main.jpg\"]'),
('2', '1', 'Coca-Cola Original Soft Drink 320ml', 'High quality Coca-Cola Original Soft Drink 320ml can, refreshing carbonated beverage, officially distributed wholesale.', 'images/bev-002-main.jpg', '60000.00', '60000.00', '228000.00', 'pack', '3588', 'Can', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-002', '8934173617536', 'Box', 'Pack', '6', '24', '18700.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-002-main.jpg\"]'),
('3', '1', 'Pepsi Cola Soft Drink 320ml', 'High quality Pepsi Cola Soft Drink 320ml can, refreshing carbonated beverage, officially distributed wholesale.', 'images/bev-003-main.jpg', '58000.00', '58000.00', '220000.00', 'pack', '750', 'Can', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-003', '8935215603155', 'Box', 'Pack', '6', '24', '7000.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-003-main.jpg\"]'),
('4', '1', 'Macchiato Milk Tea 250ml', 'High quality Macchiato Milk Tea 250ml bottle, rich creamy milk tea flavor, officially distributed wholesale.', 'images/bev-004-main.jpg', '65000.00', '65000.00', '250000.00', 'pack', '528', 'Bottle', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-004', '8939551546290', 'Box', 'Pack', '6', '24', '16300.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-004-main.jpg\"]'),
('5', '1', 'Vfresh Mixed Fruit Juice 1L', 'High quality Vfresh Mixed Fruit Juice 1L carton, 100% natural fruit extract, officially distributed wholesale.', 'images/bev-005-main.jpg', '155000.00', '155000.00', '450000.00', 'pack', '4800', 'Box', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-005', '8934882271218', 'Box', 'Pack', '4', '12', '18400.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-005-main.jpg\"]'),
('16', '2', 'Ha Long Canned Tuna in Oil 175g', 'High quality Ha Long Canned Tuna in Oil 175g, rich in omega-3 and protein, officially distributed wholesale.', 'images/can-016-main.jpg', '85000.00', '85000.00', '650000.00', 'pack', '2160', 'Can', '2026-08-02 17:31:30', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-001', '8937331623852', 'Box', 'Pack', '6', '48', '9400.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-001-main.png\"]'),
('17', '2', 'Vissan Stewed Pork Can 150g', 'High quality Vissan Stewed Pork Can 150g, traditional seasoned pork ready to serve, officially distributed wholesale.', 'images/can-017-main.jpg', '90000.00', '90000.00', '700000.00', 'pack', '4272', 'Can', '2026-08-02 17:31:30', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-002', '8935434944277', 'Box', 'Pack', '6', '48', '11600.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-017-main.jpg\"]'),
('18', '2', 'Ha Long Pork Liver Pate Can 90g', 'High quality Ha Long Pork Liver Pate Can 90g, creamy smooth texture ideal for breakfast bread, officially distributed wholesale.', 'images/can-018-main.jpg', '78000.00', '78000.00', '600000.00', 'pack', '4656', 'Can', '2026-08-02 17:31:30', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-003', '8938775663782', 'Box', 'Pack', '6', '48', '10200.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-018-main.jpg\"]'),
('19', '2', 'Sweet Kernel Corn Can 425g', 'High quality Sweet Kernel Corn Can 425g, crisp tender golden sweet corn, officially distributed wholesale.', 'images/can-019-main.jpg', '125000.00', '125000.00', '480000.00', 'pack', '3432', 'Can', '2026-08-02 17:31:30', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-004', '8933032863635', 'Box', 'Pack', '6', '24', '14600.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-019-main.jpg\"]'),
('20', '2', 'Soybeans in Tomato Sauce Can 425g', 'High quality Soybeans in Tomato Sauce Can 425g, rich protein source in savory tomato glaze, officially distributed wholesale.', 'images/can-020-main.jpg', '65000.00', '65000.00', '250000.00', 'pack', '1584', 'Can', '2026-08-02 17:31:30', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-005', '8931484637115', 'Box', 'Pack', '6', '24', '7300.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-020-main.jpg\"]'),
('31', '3', 'Duc Viet Smoked Sausages 200g', 'High quality Duc Viet Smoked Sausages 200g, German recipe wood-smoked pork sausage, officially distributed wholesale.', 'images/fre-031-main.jpg', '160000.00', '160000.00', '620000.00', 'pack', '1700', 'Pack', '2026-08-02 17:31:30', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-001', '8939239066260', 'Box', 'Tray', '5', '20', '39600.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-031-main.jpg\"]'),
('32', '3', 'Vissan Premium Frankfurters 250g', 'High quality Vissan Premium Frankfurters 250g, tender seasoned pork franks, officially distributed wholesale.', 'images/fre-032-main.jpg', '135000.00', '135000.00', '520000.00', 'pack', '3280', 'Pack', '2026-08-02 17:31:30', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-002', '8938254586425', 'Box', 'Tray', '5', '20', '14000.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-032-main.jpg\"]'),
('33', '3', 'Vissan Steamed Pork Roll (Cha Lua) 500g', 'High quality Vissan Steamed Pork Roll (Cha Lua) 500g, classic Vietnamese steamed pork sausage, officially distributed wholesale.', 'images/fre-033-main.jpg', '220000.00', '220000.00', '850000.00', 'pack', '1060', 'Pack', '2026-08-02 17:31:30', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-003', '8937568069573', 'Box', 'Tray', '5', '20', '13800.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-033-main.jpg\"]'),
('34', '3', 'Banana Leaf Steamed Beef Ham (Cha Bo) 500g', 'High quality Banana Leaf Steamed Beef Ham (Cha Bo) 500g, fragrant peppered beef ham, officially distributed wholesale.', 'images/fre-034-main.jpg', '250000.00', '250000.00', '960000.00', 'pack', '3520', 'Pack', '2026-08-02 17:31:30', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-004', '8939005685204', 'Box', 'Tray', '5', '20', '22400.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-034-main.jpg\"]'),
('35', '3', 'CP Smoked Bacon Slices 200g', 'High quality CP Smoked Bacon Slices 200g, premium pork belly cured and lightly smoked, officially distributed wholesale.', 'images/fre-035-main.jpg', '180000.00', '180000.00', '700000.00', 'pack', '4700', 'Pack', '2026-08-02 17:31:30', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-005', '8939831947060', 'Box', 'Tray', '5', '20', '11400.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-035-main.jpg\"]'),
('46', '4', 'Hao Hao Hot & Sour Shrimp Noodles 75g', 'High quality Hao Hao Hot & Sour Shrimp Noodles 75g, Vietnam\'s leading instant noodles with iconic sour and spicy broth, officially distributed wholesale.', 'images/dry-046-main.jpg', '135000.00', NULL, '135000.00', 'box', '2490', 'Pack', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-001', '8933427710140', 'Box', 'Pack', '1', '30', '17900.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-046-main.jpg\"]'),
('47', '4', 'Omachi Stewed Beef Noodles 80g', 'High quality Omachi Stewed Beef Noodles 80g, potato starch noodles with rich wine-stewed beef flavor, officially distributed wholesale.', 'images/dry-047-main.jpg', '240000.00', NULL, '240000.00', 'box', '3420', 'Pack', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-002', '8931052607985', 'Box', 'Pack', '1', '30', '11300.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-047-main.jpg\"]'),
('48', '4', 'ST25 Premium Fragrant Rice 5Kg', 'High quality ST25 Premium Fragrant Rice 5Kg, award-winning long grain rice with pandan aroma and soft texture, officially distributed wholesale.', 'images/dry-048-main.jpg', '38000.00', '190000.00', '950000.00', 'pack', '19375', 'Bag', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-003', '8934170665108', 'Sack', 'Bag', '5', '25', '19000.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-048-main.jpg\"]'),
('49', '4', 'Vifon Dried Rice Pho Noodles 500g', 'High quality Vifon Dried Rice Pho Noodles 500g, 100% natural rice noodles for traditional beef pho, officially distributed wholesale.', 'images/dry-049-main.jpg', '290000.00', NULL, '290000.00', 'box', '4530', 'Pack', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-004', '8937231118631', 'Box', 'Pack', '1', '30', '5400.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-049-main.jpg\"]'),
('50', '4', 'Safoco Dried Rice Vermicelli 400g', 'High quality Safoco Dried Rice Vermicelli 400g, easy to cook fine rice vermicelli for Asian cuisine, officially distributed wholesale.', 'images/dry-050-main.jpg', '280000.00', NULL, '280000.00', 'box', '1050', 'Pack', '2026-08-02 17:31:30', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-005', '8935109885273', 'Box', 'Pack', '1', '30', '5300.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-050-main.jpg\"]'),
('61', '4', 'Handy Hao Hao Cup Noodles Hot & Sour Shrimp 67g', 'Handy Hao Hao convenient cup noodles with crunchy noodles and rich sour & spicy shrimp broth. Standard wholesale case of 24 cups for institutional canteens.', 'images/dry-001-main.jpg', '216000.00', NULL, '216000.00', 'box', '1200', 'Cup', '2026-10-12 18:00:11', '10', 'active', '1', NULL, NULL, 'Vietnam', NULL, 'approved', NULL, 'storable', 'NOO-CUP-001', '8934563829104', 'Box', 'Pack', '1', '24', '0.00', '0.00', '0.000', NULL, NULL, '[\"images/dry-001-main.jpg\"]'),
('62', '1', 'Aquafina Purified Bottled Water 500ml', 'High quality Aquafina Purified Bottled Water 500ml, Hydro7 purified water, officially distributed wholesale.', 'images/bev-006-main.jpg', '25467.00', NULL, NULL, 'pack', '3737', 'Bottle', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-006', '8935117282303', 'Box', 'Pack', '1', '24', '19400.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-006-main.jpg\"]'),
('63', '1', 'Dasani Pure Mineral Water 500ml', 'High quality Dasani Pure Mineral Water 500ml, clean eco-friendly bottle, officially distributed wholesale.', 'images/bev-007-main.jpg', '9078.00', NULL, NULL, 'pack', '1086', 'Bottle', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-007', '8933291844756', 'Box', 'Pack', '1', '24', '6300.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-007-main.jpg\"]'),
('64', '1', 'MacCoffee Cafe Pho Iced Milk Coffee 24g', 'High quality MacCoffee Cafe Pho Iced Milk Coffee 24g stick, rich Vietnamese iced coffee flavor, officially distributed wholesale.', 'images/bev-008-main.jpg', '20568.00', NULL, NULL, 'pack', '639', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-008', '8936147273809', 'Box', 'Pack', '1', '24', '16800.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-008-main.jpg\"]'),
('65', '1', 'Vinamilk 100% UHT Fresh Milk 180ml', 'High quality Vinamilk 100% UHT Fresh Milk 180ml carton, nutritious pure cow milk, officially distributed wholesale.', 'images/bev-009-main.jpg', '16613.00', NULL, NULL, 'pack', '2235', 'Box', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-009', '8935055593280', 'Box', 'Pack', '1', '24', '12200.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-009-main.jpg\"]'),
('66', '1', 'Yomost Drinking Yogurt Strawberry 170ml', 'High quality Yomost Drinking Yogurt Strawberry 170ml carton, refreshing fermented yogurt, officially distributed wholesale.', 'images/bev-010-main.jpg', '24212.00', NULL, NULL, 'pack', '3245', 'Box', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-010', '8933132422596', 'Box', 'Pack', '1', '24', '19600.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-010-main.jpg\"]'),
('67', '1', 'Red Bull Energy Drink Can 250ml', 'High quality Red Bull Energy Drink Can 250ml, invigorating taurine & vitamin formula, officially distributed wholesale.', 'images/bev-011-main.jpg', '15954.00', NULL, NULL, 'pack', '2830', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-011', '8936979319281', 'Box', 'Pack', '1', '24', '12000.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-011-main.jpg\"]'),
('68', '1', 'Sting Strawberry Energy Drink 330ml', 'High quality Sting Strawberry Energy Drink 330ml bottle, energizing red berry flavor, officially distributed wholesale.', 'images/bev-012-main.jpg', '9391.00', NULL, NULL, 'pack', '2870', 'Bottle', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-012', '8938043226390', 'Box', 'Pack', '1', '24', '7500.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-012-main.jpg\"]'),
('69', '1', 'Tea Plus Oolong Tea 320ml', 'High quality Tea Plus Oolong Tea 320ml bottle, formulated with OTPP natural tea polyphenols, officially distributed wholesale.', 'images/bev-013-main.jpg', '8093.00', NULL, NULL, 'pack', '2244', 'Bottle', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-013', '8937648709291', 'Box', 'Pack', '1', '24', '6600.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-013-main.jpg\"]'),
('70', '1', 'Minute Maid Splash Orange Juice 320ml', 'High quality Minute Maid Splash Orange Juice 320ml bottle, real fruit pulp sensation, officially distributed wholesale.', 'images/bev-014-main.jpg', '14598.00', NULL, NULL, 'pack', '1243', 'Bottle', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-014', '8939579158749', 'Box', 'Pack', '1', '24', '11200.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-014-main.jpg\"]'),
('71', '1', 'LaVie Natural Mineral Water 500ml', 'High quality LaVie Natural Mineral Water 500ml bottle, rich in essential minerals, officially distributed wholesale.', 'images/bev-015-main.jpg', '9496.00', NULL, NULL, 'pack', '2193', 'Bottle', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'BEV-GRT-015', '8933713497042', 'Box', 'Pack', '1', '24', '7400.00', '0.50', '0.025', 'LOT202608A', 'KHO_THUONG', '[\"images/bev-015-main.jpg\"]'),
('72', '2', 'Mackerel in Tomato Sauce Can 155g', 'High quality Mackerel in Tomato Sauce Can 155g, whole mackerel cuts in rich tomato sauce, officially distributed wholesale.', 'images/can-021-main.jpg', '22025.00', NULL, NULL, 'pack', '1340', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-006', '8933930469207', 'Box', 'Pack', '1', '48', '16200.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-021-main.jpg\"]'),
('73', '2', 'Concentrated Tomato Paste Can 400g', 'High quality Concentrated Tomato Paste Can 400g, ripe red tomato concentrate for cooking and soups, officially distributed wholesale.', 'images/can-022-main.jpg', '13910.00', NULL, NULL, 'pack', '2437', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-007', '8932792910235', 'Box', 'Pack', '1', '48', '9400.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-022-main.jpg\"]'),
('74', '2', 'Sliced Pineapple in Syrup Can 565g', 'High quality Sliced Pineapple in Syrup Can 565g, juicy sweet pineapple rings, officially distributed wholesale.', 'images/can-023-main.jpg', '21497.00', NULL, NULL, 'pack', '3922', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-008', '8935083506113', 'Box', 'Pack', '1', '48', '15000.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-023-main.jpg\"]'),
('75', '2', 'Vissan Stewed Beef Can 150g', 'High quality Vissan Stewed Beef Can 150g, tender beef chunks in rich gravy sauce, officially distributed wholesale.', 'images/can-024-main.jpg', '14286.00', NULL, NULL, 'pack', '1840', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-009', '8934149752257', 'Box', 'Pack', '1', '48', '10000.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-024-main.jpg\"]'),
('76', '2', 'Enoki Mushrooms in Soy Sauce 200g', 'High quality Enoki Mushrooms in Soy Sauce 200g, crunchy enoki steeped in aromatic soy sauce, officially distributed wholesale.', 'images/can-025-main.jpg', '11976.00', NULL, NULL, 'pack', '1711', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-010', '8939084579603', 'Box', 'Pack', '1', '48', '8900.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-025-main.jpg\"]'),
('77', '2', 'Cocktail Vienna Sausages Can 250g', 'High quality Cocktail Vienna Sausages Can 250g, tender mini sausages in light brine, officially distributed wholesale.', 'images/can-026-main.jpg', '23995.00', NULL, NULL, 'pack', '4249', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-011', '8933255983394', 'Box', 'Pack', '1', '48', '18100.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-026-main.jpg\"]'),
('78', '2', 'Sardines in Tomato Sauce Can 155g', 'High quality Sardines in Tomato Sauce Can 155g, wild-caught sardines in tangy tomato sauce, officially distributed wholesale.', 'images/can-027-main.jpg', '12170.00', NULL, NULL, 'pack', '4739', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-012', '8939527618757', 'Box', 'Pack', '1', '48', '8600.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-027-main.jpg\"]'),
('79', '2', 'Fruit Cocktail in Light Syrup Can 825g', 'High quality Fruit Cocktail in Light Syrup Can 825g, diced peaches, pears, grapes and cherries, officially distributed wholesale.', 'images/can-028-main.jpg', '11428.00', NULL, NULL, 'pack', '550', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-013', '8938332576347', 'Box', 'Pack', '1', '48', '9300.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-028-main.jpg\"]'),
('80', '2', 'Green Asparagus Spears Can 400g', 'High quality Green Asparagus Spears Can 400g, tender young asparagus shoots, officially distributed wholesale.', 'images/can-029-main.jpg', '16637.00', NULL, NULL, 'pack', '1346', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-014', '8931004697780', 'Box', 'Pack', '1', '48', '13700.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-029-main.jpg\"]'),
('81', '2', 'Green Garden Peas Can 400g', 'High quality Green Garden Peas Can 400g, sweet wholesome garden green peas, officially distributed wholesale.', 'images/can-030-main.jpg', '24254.00', NULL, NULL, 'pack', '2789', 'Can', '2026-10-14 15:36:45', '10', 'active', '1', '2027-08-01', '2028-08-01', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'CAN-FOO-015', '8931900551845', 'Box', 'Pack', '1', '48', '18000.00', '0.20', '0.015', 'LOT202608B', 'KHO_THUONG', '[\"images/can-030-main.jpg\"]'),
('82', '3', 'The Laughing Cow Cheese Wedges 120g', 'High quality The Laughing Cow Cheese Wedges 120g (8 portions), smooth creamy processed cheese, officially distributed wholesale.', 'images/fre-036-main.jpg', '13780.00', NULL, NULL, 'pack', '1528', 'Box', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-006', '8932168958546', 'Box', 'Pack', '1', '20', '10800.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-036-main.jpg\"]'),
('83', '3', 'Vinamilk Sweetened Yogurt Cup 100g', 'High quality Vinamilk Sweetened Yogurt Cup 100g, probiotic rich fermented dairy cup, officially distributed wholesale.', 'images/fre-037-main.jpg', '24415.00', NULL, NULL, 'pack', '2448', 'Cup', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-007', '8937261781766', 'Box', 'Pack', '1', '20', '18600.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-037-main.jpg\"]'),
('84', '3', 'Golden Creamy Peanut Butter 200g', 'High quality Golden Creamy Peanut Butter 200g jar, roasted peanut spread for breakfast sandwiches, officially distributed wholesale.', 'images/fre-038-main.jpg', '48827.00', NULL, NULL, 'pack', '2045', 'Jar', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-008', '8938629988224', 'Box', 'Pack', '1', '20', '33400.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-038-main.jpg\"]'),
('85', '3', 'Vanilla Dairy Ice Cream Tub 1L', 'High quality Vanilla Dairy Ice Cream Tub 1L, creamy sweet vanilla dessert ice cream, officially distributed wholesale.', 'images/fre-039-main.jpg', '52197.00', NULL, NULL, 'pack', '2424', 'Tub', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-009', '8931144248642', 'Box', 'Pack', '1', '20', '36600.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-039-main.jpg\"]'),
('86', '3', 'Frozen Seafood Pizza Supreme 300g', 'High quality Frozen Seafood Pizza Supreme 300g, thin crust topped with shrimp, squid and mozzarella, officially distributed wholesale.', 'images/fre-040-main.jpg', '27422.00', NULL, NULL, 'pack', '3435', 'Box', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-010', '8931983696210', 'Box', 'Pack', '1', '20', '19000.00', '0.50', '0.030', 'LOT202608C', 'KHO_DONG', '[\"images/fre-040-main.jpg\"]'),
('87', '3', 'Frozen Pork & Chive Dumplings 500g', 'High quality Frozen Pork & Chive Dumplings 500g, thin skin stuffed with savory minced pork, officially distributed wholesale.', 'images/fre-041-main.jpg', '58129.00', NULL, NULL, 'pack', '1393', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-011', '8934920615820', 'Box', 'Pack', '1', '20', '40000.00', '0.50', '0.030', 'LOT202608C', 'KHO_DONG', '[\"images/fre-041-main.jpg\"]'),
('88', '3', 'Frozen Crispy Net Spring Rolls 400g', 'High quality Frozen Crispy Net Spring Rolls 400g, delicate rice net wrapper filled with meat and veggies, officially distributed wholesale.', 'images/fre-042-main.jpg', '40953.00', NULL, NULL, 'pack', '3576', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-012', '8937362826343', 'Box', 'Pack', '1', '20', '27800.00', '0.50', '0.030', 'LOT202608C', 'KHO_DONG', '[\"images/fre-042-main.jpg\"]'),
('89', '3', 'CP Clean Whole Chicken Fresh Pack 1Kg', 'High quality CP Clean Whole Chicken Fresh Pack 1Kg, vacuum packed farm-fresh chicken, officially distributed wholesale.', 'images/fre-043-main.jpg', '32604.00', NULL, NULL, 'pack', '4012', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-013', '8938941935284', 'Box', 'Pack', '1', '20', '22400.00', '0.50', '0.030', 'LOT202608C', 'KHO_MAT', '[\"images/fre-043-main.jpg\"]'),
('90', '3', 'Frozen Premium Fish Balls 500g', 'High quality Frozen Premium Fish Balls 500g, bouncy flavorful fish paste balls for noodle soups and hotpot, officially distributed wholesale.', 'images/fre-044-main.jpg', '47367.00', NULL, NULL, 'pack', '3553', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-014', '8938057860936', 'Box', 'Pack', '1', '20', '39400.00', '0.50', '0.030', 'LOT202608C', 'KHO_DONG', '[\"images/fre-044-main.jpg\"]'),
('91', '3', 'Frozen Beef Meatballs 500g', 'High quality Frozen Beef Meatballs 500g, authentic chewy beef meatballs for pho noodle soup, officially distributed wholesale.', 'images/fre-045-main.jpg', '42347.00', NULL, NULL, 'pack', '2870', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2025-10-31', '2026-10-31', 'Vietnam', 'ATTP-123456', 'approved', '', 'non_storable', 'FRE-PAC-015', '8939695616821', 'Box', 'Pack', '1', '20', '32000.00', '0.50', '0.030', 'LOT202608C', 'KHO_DONG', '[\"images/fre-045-main.jpg\"]'),
('92', '4', 'Cosy Marie Milk Biscuits 210g', 'High quality Cosy Marie Milk Biscuits 210g, crunchy wholesome biscuits enriched with milk and DHA, officially distributed wholesale.', 'images/dry-051-main.jpg', '16301.00', NULL, NULL, 'pack', '2259', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-006', '8934057293166', 'Box', 'Pack', '1', '30', '11100.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-051-main.jpg\"]'),
('93', '4', 'Orion Chocopie Marshmallow Box (12 pcs) 396g', 'High quality Orion Chocopie Marshmallow Box 396g, soft chocolate-coated sponge cakes with marshmallow center, officially distributed wholesale.', 'images/dry-052-main.jpg', '21444.00', NULL, NULL, 'pack', '564', 'Box', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-007', '8935728249815', 'Box', 'Pack', '1', '30', '15800.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-052-main.jpg\"]'),
('94', '4', 'Chupa Chups Sour Bites Gummy 90g', 'High quality Chupa Chups Sour Bites Gummy 90g, colorful chewy sour rainbow candy belts, officially distributed wholesale.', 'images/dry-053-main.jpg', '24417.00', NULL, NULL, 'pack', '3286', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-008', '8933956930604', 'Box', 'Pack', '1', '30', '17700.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-053-main.jpg\"]'),
('95', '4', 'Roasted Salted Cashew Nuts 200g', 'High quality Roasted Salted Cashew Nuts 200g, crunchy wholesome Vietnamese cashews lightly seasoned with sea salt, officially distributed wholesale.', 'images/dry-054-main.jpg', '12522.00', NULL, NULL, 'pack', '2798', 'Jar', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-009', '8937983270721', 'Box', 'Pack', '1', '30', '8700.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-054-main.jpg\"]'),
('96', '4', 'G7 3-in-1 Instant Coffee Box (50 sticks)', 'High quality G7 3-in-1 Instant Coffee Box (50 sticks), Trung Nguyen renowned dry-extracted aromatic instant coffee, officially distributed wholesale.', 'images/dry-055-main.jpg', '11111.00', NULL, NULL, 'pack', '2617', 'Box', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-010', '8936421331928', 'Box', 'Pack', '1', '30', '7800.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-055-main.jpg\"]'),
('97', '4', 'Lipton Yellow Label Black Tea (50 bags)', 'High quality Lipton Yellow Label Black Tea (50 bags), premium sun-ripened black tea leaves for iced or hot tea, officially distributed wholesale.', 'images/dry-056-main.jpg', '22280.00', NULL, NULL, 'pack', '2289', 'Box', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-011', '8932977871143', 'Box', 'Pack', '1', '30', '14900.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-056-main.jpg\"]'),
('98', '4', 'Tan Tan Crispy Coated Peanuts 200g', 'High quality Tan Tan Crispy Coated Peanuts 200g, crunchy flour-crusted savory roasted peanuts, officially distributed wholesale.', 'images/dry-057-main.jpg', '22842.00', NULL, NULL, 'pack', '3758', 'Jar', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-012', '8932421157958', 'Box', 'Pack', '1', '30', '17900.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-057-main.jpg\"]'),
('99', '4', 'Ajinomoto Monosodium Glutamate 400g', 'High quality Ajinomoto Monosodium Glutamate 400g, umami flavor enhancer made from fermented cane molasses, officially distributed wholesale.', 'images/dry-058-main.jpg', '19050.00', NULL, NULL, 'pack', '746', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-013', '8935576181116', 'Box', 'Pack', '1', '30', '12800.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-058-main.jpg\"]'),
('100', '4', 'Bien Hoa Pure White Refined Sugar 1Kg', 'High quality Bien Hoa Pure White Refined Sugar 1Kg, standard crystal cane sugar for cooking and beverage preparation, officially distributed wholesale.', 'images/dry-059-main.jpg', '19131.00', NULL, NULL, 'pack', '1871', 'Pack', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-014', '8931862549260', 'Box', 'Pack', '1', '30', '14600.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-059-main.jpg\"]'),
('101', '4', 'Nam Ngu Premium Anchovy Fish Sauce 500ml', 'High quality Nam Ngu Premium Anchovy Fish Sauce 500ml, essential savory Vietnamese condiment fermented from fresh anchovies, officially distributed wholesale.', 'images/dry-060-main.jpg', '28780.00', NULL, NULL, 'pack', '1609', 'Bottle', '2026-10-14 15:36:45', '10', 'active', '1', '2026-08-02', '2027-08-02', 'Vietnam', 'ATTP-123456', 'approved', '', 'storable', 'DRY-GOO-015', '8937000038515', 'Box', 'Pack', '1', '30', '19800.00', '0.30', '0.040', 'LOT202608D', 'KHO_THUONG', '[\"images/dry-060-main.jpg\"]');

-- Table: `orders`
DROP TABLE IF EXISTS `orders_pre_cleanup`;
CREATE TABLE `orders_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `total_amount` decimal(12,2) NOT NULL,
  `status` enum('pending','processing','shipped','delivered','cancelled','returned') DEFAULT 'pending',
  `order_type` enum('standard','standing_release','urgent_ad_hoc') NOT NULL DEFAULT 'standard',
  `tracking_code` varchar(100) DEFAULT NULL,
  `payment_method` enum('cod','bank_transfer','e_wallet','momo','vnpay','b2b_credit') NOT NULL DEFAULT 'cod',
  `payment_status` enum('unpaid','paid','refunded') DEFAULT 'unpaid',
  `payment_mode` enum('immediate','deferred_to_cycle','partial_deposit') NOT NULL DEFAULT 'immediate',
  `deposit_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `batch_id` int DEFAULT NULL,
  `statement_id` int DEFAULT NULL,
  `is_urgent` tinyint(1) NOT NULL DEFAULT '0',
  `shipping_address` text,
  `to_district_id` int DEFAULT NULL,
  `to_ward_code` varchar(20) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `ghn_cod_amount` decimal(12,2) DEFAULT NULL,
  `ghn_fee` decimal(12,2) DEFAULT NULL,
  `ghn_weight` int DEFAULT NULL,
  `ghn_height` int DEFAULT NULL,
  `ghn_length` int DEFAULT NULL,
  `ghn_width` int DEFAULT NULL,
  `ghn_warehouse` varchar(255) DEFAULT NULL,
  `ghn_reason` text,
  `ghn_is_partial_return` tinyint(1) DEFAULT '0',
  `cancel_reason` enum('no_need','change_product','other') DEFAULT NULL,
  `cancel_note` text,
  `delivering_notified_at` datetime DEFAULT NULL COMMENT 'Timestamp when the delivering email was sent to buyer',
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `fk_orders_batch` (`batch_id`),
  KEY `fk_orders_statement` (`statement_id`),
  CONSTRAINT `fk_orders_batch` FOREIGN KEY (`batch_id`) REFERENCES `delivery_batches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_orders_statement` FOREIGN KEY (`statement_id`) REFERENCES `billing_statements` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `orders_pre_cleanup` VALUES
('13', '5', '1125000.00', 'delivered', 'standing_release', NULL, 'b2b_credit', 'paid', 'deferred_to_cycle', '0.00', '2', NULL, '0', 'Greenwich Campus Loading Bay, Phu Thanh Ward, Tan Phu District, Ho Chi Minh City', '1456', '21503', '2026-10-18 09:06:18', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, '2026-10-18 09:39:14'),
('14', '10', '9328250.00', 'processing', 'standard', NULL, 'momo', 'paid', 'immediate', '0.00', NULL, NULL, '0', 'số 3 đường hoàng sa, Xã Đào Dương, Huyện Ân Thi, Hưng Yên', '1825', '220307', '2026-10-18 14:59:09', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL);

-- Table: `order_items`
DROP TABLE IF EXISTS `order_items_pre_cleanup`;
CREATE TABLE `order_items_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int DEFAULT NULL,
  `product_id` int DEFAULT NULL,
  `quantity` int NOT NULL,
  `unit_name` varchar(50) DEFAULT 'Thùng',
  `unit_ratio` int NOT NULL DEFAULT '1',
  `price_per_unit` decimal(10,2) NOT NULL,
  `total_price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `order_items_pre_cleanup` VALUES
('13', '13', '3', '5', 'box', '30', '225000.00', '1125000.00'),
('14', '14', '1', '173', 'Pack (6 Bottle)', '6', '55000.00', '8087750.00');

-- Table: `order_logs`
DROP TABLE IF EXISTS `order_logs_pre_cleanup`;
CREATE TABLE `order_logs_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int NOT NULL,
  `user_id` int NOT NULL,
  `old_status` varchar(50) DEFAULT NULL,
  `new_status` varchar(50) DEFAULT NULL,
  `old_payment_status` varchar(50) DEFAULT NULL,
  `new_payment_status` varchar(50) DEFAULT NULL,
  `note` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `order_logs_pre_cleanup` VALUES
('1', '13', '5', 'processing', 'shipped', 'paid', 'paid', 'Order consolidated into Fleet Batch #REL-2026-W42-M. Dispatched via Truck TRUCK-VN-51A-9821.', '2026-10-18 09:06:18'),
('2', '13', '1', 'shipped', 'delivered', 'paid', 'paid', 'Status changed from shipped to delivered', '2026-10-18 09:13:33'),
('3', '13', '1', 'delivered', 'cancelled', 'paid', 'paid', 'Status changed from delivered to cancelled', '2026-10-18 09:20:43'),
('4', '13', '1', 'cancelled', 'delivered', 'paid', 'paid', 'Status changed from cancelled to delivered', '2026-10-18 09:21:09'),
('5', '13', '1', 'shipped', 'delivered', 'paid', 'paid', 'Buyer confirmed receipt of order via tracking page.', '2026-10-18 09:27:12'),
('6', '13', '5', 'delivered', 'delivered', 'paid', 'paid', '[EMAIL THÔNG BÁO GIAO HÀNG]: Đã gửi email xuất kho tới trantuananstr@gmail.com', '2026-10-18 09:39:14'),
('7', '13', '1', 'delivered', 'delivered', 'paid', 'paid', '[PHẢN HỒI GIAO HÀNG / DISCREPANCY]: Sự cố giao nhận khác | abc', '2026-10-18 09:52:49'),
('8', '13', '1', 'delivered', 'delivered', 'paid', 'paid', '[PHẢN HỒI GIAO HÀNG / DISCREPANCY]: Sự cố giao nhận khác | ádwsaf', '2026-10-18 09:53:02'),
('9', '13', '1', 'delivered', 'delivered', 'paid', 'paid', '[XỬ LÝ KHIẾU NẠI #DISP-1]: Đã duyệt KHẤU TRỪ CÔNG NỢ 225.000 ₫ cho khách hàng. Ghi chú: Xac nhan thieu 2 thung nuoc ep, da doi chieu bien ban tai xe. Duyet tru cong no 225.000d.', '2026-10-18 10:57:32'),
('10', '13', '1', 'delivered', 'delivered', 'paid', 'paid', '[XỬ LÝ KHIẾU NẠI #DISP-1]: Đã duyệt phương án GIAO BÙ HÀNG vào ngày 19/10/2026. Ghi chú: ', '2026-10-18 12:12:01'),
('11', '14', '10', 'pending', 'pending', 'unpaid', 'unpaid', 'Created MoMo Payment Request', '2026-10-18 14:59:09'),
('12', '14', '10', 'pending', 'processing', 'unpaid', 'paid', 'MoMo IPN Webhook confirmed payment. Trans ID: 1792310358941 (qr). Amount: 9.328.250 ₫', '2026-10-18 14:59:18');

-- Table: `order_disputes`
DROP TABLE IF EXISTS `order_disputes_pre_cleanup`;
CREATE TABLE `order_disputes_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int NOT NULL,
  `user_id` int NOT NULL,
  `issue_type` enum('missing_items','damaged_goods','wrong_items','other') NOT NULL DEFAULT 'missing_items',
  `details` text NOT NULL,
  `evidence_image` varchar(255) DEFAULT NULL COMMENT 'Path to photo evidence or signed delivery slip',
  `status` enum('pending','investigating','resolved_redeliver','resolved_credit','rejected') NOT NULL DEFAULT 'pending',
  `resolution_action` enum('none','redeliver','credit_deduction','rejected') NOT NULL DEFAULT 'none',
  `deduction_amount` decimal(12,2) DEFAULT '0.00' COMMENT 'Credit deduction amount if approved',
  `redelivery_date` date DEFAULT NULL COMMENT 'Scheduled redelivery date if approved',
  `resolution_note` text COMMENT 'Admin resolution explanation to customer',
  `resolved_by` int DEFAULT NULL COMMENT 'Admin user ID who resolved',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order` (`order_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_status` (`status`),
  CONSTRAINT `fk_dispute_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `order_disputes_pre_cleanup` VALUES
('1', '13', '5', 'missing_items', 'Đợt giao xe tải sáng nay kiểm tra thiếu 02 thùng Nước Ép Trái Cây Đóng Hộp so với phiếu xuất kho. Tài xế Nguyễn Văn Long đã đối chiếu và ký nhận xác nhận vào biên bản bàn giao kèm theo.', 'assets/uploads/disputes/bien_ban_giao_nhan_don13.jpg', 'resolved_redeliver', 'redeliver', '0.00', '2026-10-19', '', '1', '2026-10-18 10:18:06', '2026-10-18 12:12:01');

-- Table: `billing_statements`
DROP TABLE IF EXISTS `billing_statements_pre_cleanup`;
CREATE TABLE `billing_statements_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `statement_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int NOT NULL,
  `agreement_id` int DEFAULT NULL,
  `cycle_start` date NOT NULL,
  `cycle_end` date NOT NULL,
  `total_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `paid_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `due_date` date NOT NULL,
  `status` enum('issued','partially_paid','settled','overdue') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'issued',
  `payment_method` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `settled_at` datetime DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `statement_code` (`statement_code`),
  KEY `fk_statements_user` (`user_id`),
  KEY `fk_statements_agreement` (`agreement_id`),
  CONSTRAINT `fk_statements_agreement` FOREIGN KEY (`agreement_id`) REFERENCES `standing_agreements` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_statements_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `billing_statements_pre_cleanup` VALUES
('1', 'SOA-2026-10-H1', '5', '1', '2026-10-01', '2026-10-15', '8500000.00', '25500000.00', '2026-10-25', 'settled', 'bank_transfer', '2026-10-16 03:27:33', 'B2B Consolidated Statement of Account for Oct Cycle 1 (Deliveries Oct 01 - Oct 15).', '2026-10-16 09:57:27', '2026-10-16 10:27:33'),
('2', 'SOA-202610-1FBA', '5', NULL, '2026-10-15', '2026-10-17', '7700000.00', '7700000.00', '2026-10-26', 'settled', 'momo', '2026-10-16 03:09:49', 'Consolidated periodic statement of account.', '2026-10-16 10:09:49', '2026-10-16 10:09:49');

-- Table: `delivery_batches`
DROP TABLE IF EXISTS `delivery_batches_pre_cleanup`;
CREATE TABLE `delivery_batches_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `batch_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `agreement_id` int NOT NULL,
  `scheduled_date` date NOT NULL,
  `cut_off_time` datetime NOT NULL,
  `status` enum('scheduled','packing','dispatched','delivered','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scheduled',
  `tracking_ref` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `dispatched_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `batch_code` (`batch_code`),
  KEY `fk_batches_agreement` (`agreement_id`),
  CONSTRAINT `fk_batches_agreement` FOREIGN KEY (`agreement_id`) REFERENCES `standing_agreements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `delivery_batches_pre_cleanup` VALUES
('1', 'REL-2026-W41-M', '1', '2026-10-12', '2026-10-11 18:00:00', 'delivered', 'GHN-REL-882101', 'Regular term release', '2026-10-12 06:00:00', '2026-10-12 07:15:00', '2026-10-16 09:57:27', '2026-10-16 09:57:27'),
('2', 'REL-2026-W42-M', '1', '2026-10-19', '2026-10-18 18:00:00', 'scheduled', 'TRUCK-VN-51A-9821', 'Fleet Truck 51A-9821 dispatched for Greenwich Campus delivery release.', '2026-10-18 09:06:18', '2026-10-18 09:27:12', '2026-10-16 09:57:27', '2026-10-18 16:43:00'),
('3', 'REL-2026-W42-T', '1', '2026-10-22', '2026-10-21 18:00:00', 'scheduled', 'PENDING-DISPATCH', 'Scheduled term batch #43', NULL, NULL, '2026-10-16 09:57:27', '2026-10-16 10:28:14');

-- Table: `standing_agreements`
DROP TABLE IF EXISTS `standing_agreements_pre_cleanup`;
CREATE TABLE `standing_agreements_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `agreement_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `frequency` enum('weekly','biweekly','monthly') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'weekly',
  `delivery_days` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'mon,thu',
  `billing_cycle` enum('net_15','net_30') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'net_15',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `recurring_budget` decimal(12,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `status` enum('active','paused','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `agreement_code` (`agreement_code`),
  KEY `fk_agreements_user` (`user_id`),
  CONSTRAINT `fk_agreements_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `standing_agreements_pre_cleanup` VALUES
('1', 'AGR-2026-GW01', '5', 'Greenwich Academic Term 1 Bulk Canteen Provisioning Agreement', 'weekly', 'mon,thu', 'net_15', '2026-10-01', '2026-12-31', '15000000.00', 'Deliver early morning before 07:30 AM to Central Kitchen loading bay.', 'active', '2026-10-16 09:57:27', '2026-10-16 09:57:27');

-- Table: `messages`
DROP TABLE IF EXISTS `messages_pre_cleanup`;
CREATE TABLE `messages_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `sender_id` int NOT NULL,
  `receiver_id` int NOT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `body` text NOT NULL,
  `is_read` tinyint(1) DEFAULT '0',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sender` (`sender_id`),
  KEY `idx_receiver` (`receiver_id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `messages_pre_cleanup` VALUES
('1', '1', '1', '[Khiếu nại giao nhận] Đơn #00013 - Sự cố giao nhận khác', 'Khách hàng báo cáo sự cố khi nhận hàng tại căng tin:\n\n- Mã đơn hàng: #13\n- Loại sự cố: Sự cố giao nhận khác\n- Thời gian báo cáo: 2026-10-18 02:52:49\n- Chi tiết phản hồi:\nabc\n\nVui lòng kiểm tra lại biên bản xuất kho và liên hệ đối soát với căng tin.', '1', '2026-10-18 09:52:49'),
('2', '1', '1', '[Khiếu nại giao nhận] Đơn #00013 - Sự cố giao nhận khác', 'Khách hàng báo cáo sự cố khi nhận hàng tại căng tin:\n\n- Mã đơn hàng: #13\n- Loại sự cố: Sự cố giao nhận khác\n- Thời gian báo cáo: 2026-10-18 02:53:02\n- Chi tiết phản hồi:\nádwsaf\n\nVui lòng kiểm tra lại biên bản xuất kho và liên hệ đối soát với căng tin.', '1', '2026-10-18 09:53:02'),
('3', '1', '5', '✅ [Giải quyết khiếu nại #DISP-1] Đơn #13: Duyệt giảm trừ công nợ', 'Kính gửi quý khách,\n\nKhiếu nại cho Đơn #13 đã được duyệt phương án KHẤU TRỪ TRỰC TIẾP VÀO CÔNG NỢ:\n\n- Số tiền được giảm trừ: 225.000 ₫\n- Kỳ áp dụng: Bảng kê đối soát công nợ hiện hành\n- Ghi chú từ kế toán kho: Xac nhan thieu 2 thung nuoc ep, da doi chieu bien ban tai xe. Duyet tru cong no 225.000d.\n\nSố dư nợ tín dụng của quý khách đã được cập nhật tương ứng.', '1', '2026-10-18 10:57:32'),
('4', '1', '5', '✅ [Giải quyết khiếu nại #DISP-1] Đơn #13: Duyệt giao bù hàng', 'Kính gửi quý khách,\n\nKhiếu nại của quý khách về việc giao thiếu/hỏng hàng cho Đơn #13 đã được Quản trị viên duyệt phương án GIAO BÙ:\n\n- Ngày giao bù dự kiến: 19/10/2026\n- Lời nhắn từ quản lý kho: Kho đã lập phiếu xuất xe giao bù cho quý khách.\n\nQuý khách có thể kiểm tra tình trạng đơn tại trang Theo dõi đơn hàng.', '1', '2026-10-18 12:12:01'),
('5', '10', '1', '', 'a', '0', '2026-10-18 15:02:34');

-- Table: `wishlists`
DROP TABLE IF EXISTS `wishlists_pre_cleanup`;
CREATE TABLE `wishlists_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `product_id` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_product_unique` (`user_id`,`product_id`),
  KEY `user_id` (`user_id`),
  KEY `product_id` (`product_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `wishlists_pre_cleanup` VALUES
('2', '5', '1', '2026-10-12 18:33:48');

-- Table: `orders_backup`
DROP TABLE IF EXISTS `orders_backup_pre_cleanup`;
CREATE TABLE `orders_backup_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `total_amount` decimal(12,2) NOT NULL,
  `status` enum('pending','processing','shipped','delivered','cancelled','returned') DEFAULT 'pending',
  `order_type` enum('standard','standing_release','urgent_ad_hoc') NOT NULL DEFAULT 'standard',
  `tracking_code` varchar(100) DEFAULT NULL,
  `payment_method` enum('cod','bank_transfer','e_wallet','momo','vnpay','b2b_credit') NOT NULL DEFAULT 'cod',
  `payment_status` enum('unpaid','paid','refunded') DEFAULT 'unpaid',
  `payment_mode` enum('immediate','deferred_to_cycle','partial_deposit') NOT NULL DEFAULT 'immediate',
  `deposit_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `batch_id` int DEFAULT NULL,
  `statement_id` int DEFAULT NULL,
  `is_urgent` tinyint(1) NOT NULL DEFAULT '0',
  `shipping_address` text,
  `to_district_id` int DEFAULT NULL,
  `to_ward_code` varchar(20) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `ghn_cod_amount` decimal(12,2) DEFAULT NULL,
  `ghn_fee` decimal(12,2) DEFAULT NULL,
  `ghn_weight` int DEFAULT NULL,
  `ghn_height` int DEFAULT NULL,
  `ghn_length` int DEFAULT NULL,
  `ghn_width` int DEFAULT NULL,
  `ghn_warehouse` varchar(255) DEFAULT NULL,
  `ghn_reason` text,
  `ghn_is_partial_return` tinyint(1) DEFAULT '0',
  `cancel_reason` enum('no_need','change_product','other') DEFAULT NULL,
  `cancel_note` text,
  `delivering_notified_at` datetime DEFAULT NULL COMMENT 'Timestamp when the delivering email was sent to buyer',
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `fk_orders_batch` (`batch_id`),
  KEY `fk_orders_statement` (`statement_id`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `orders_backup_pre_cleanup` VALUES
('1', '5', '69355.00', 'processing', 'standard', 'L88XXX', 'cod', 'unpaid', 'immediate', '0.00', NULL, NULL, '0', '3 Hoang Sa Street, Ward 3, District 6, Ho Chi Minh City', '1448', '20603', '2026-10-08 13:02:56', NULL, '31900.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('2', '5', '69596.00', 'shipped', 'standard', 'L8YGEG', 'momo', 'paid', 'immediate', '0.00', NULL, NULL, '0', '123 Dong Khoi Street, Ben Nghe Ward, Ben Nghe Ward, District 1, Ho Chi Minh City', '1442', '20101', '2026-10-10 11:42:51', NULL, '31900.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('3', '1', '76198.00', 'pending', 'standard', NULL, 'momo', 'unpaid', 'immediate', '0.00', NULL, NULL, '0', '3 Hoang Sa Street, Phuoc Vinh An Commune, Cu Chi District, Ho Chi Minh City', '1460', '22112', '2026-10-10 11:54:44', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('4', '5', '104798.00', 'pending', 'standard', NULL, 'momo', 'unpaid', 'immediate', '0.00', NULL, NULL, '0', 'adasd, Xa Hung An, Huyen Kim Dong, Hung Yen', '1717', '220206', '2026-10-10 12:00:29', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('5', '1', '117629.00', 'shipped', 'standard', 'L8YGE7', 'momo', 'paid', 'immediate', '0.00', NULL, NULL, '0', 'ohio,american, Xa Phuc An, Huyen Yen Binh, Yen Bai', '2266', '130414', '2026-10-10 23:51:51', NULL, '93500.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('8', '6', '56029.00', 'shipped', 'standard', 'L8YWPX', 'momo', 'paid', 'immediate', '0.00', NULL, NULL, '0', '100 Nguyen Hue, Ben Nghe Ward, District 1, Ho Chi Minh City', '1442', '20101', '2026-10-12 17:23:37', NULL, '31900.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('9', '1', '273900.00', 'shipped', 'standard', 'L8YWKK', 'cod', 'unpaid', 'immediate', '0.00', NULL, NULL, '0', '3 Hoang Sa Street, Xa Dong Thanh, Huyen Hoc Mon, Ho Chi Minh City', '1459', '22203', '2026-10-13 11:06:45', NULL, '53900.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('10', '1', '91900.00', 'shipped', 'standard', 'L8RDUL', 'momo', 'paid', 'immediate', '0.00', NULL, NULL, '0', '3 Hoang Sa Street, Ward 3, Quan Tan Binh, Ho Chi Minh City', '1455', '21403', '2026-10-13 11:15:30', NULL, '31900.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('11', '5', '241900.00', 'shipped', 'standard', 'L8RDGE', 'vnpay', 'paid', 'immediate', '0.00', NULL, NULL, '0', 'số 3 đường hoàng sa, Phường Phú Thạnh, Quận Tân Phú, Hồ Chí Minh', '1456', '21503', '2026-10-16 00:00:07', NULL, '31900.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('12', '5', '876000.00', 'shipped', 'urgent_ad_hoc', 'L8RDUV', 'b2b_credit', 'paid', 'deferred_to_cycle', '0.00', NULL, '2', '1', 'Greenwich Campus Kitchen, Phu Thanh Ward, Tan Phu District, Ho Chi Minh City', '1456', '21503', '2026-10-16 10:09:49', NULL, '31900.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('13', '5', '1100000.00', 'pending', 'standing_release', NULL, 'b2b_credit', 'paid', 'deferred_to_cycle', '0.00', '2', '2', '0', 'Greenwich Campus Loading Bay, Phu Thanh Ward, Tan Phu District, Ho Chi Minh City', '1456', '21503', '2026-10-16 10:09:49', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('14', '1', '270000.00', 'shipped', 'standard', 'L8RD14', 'cod', 'unpaid', 'immediate', '0.00', NULL, NULL, '0', '123 Dong Khoi Street, Ben Nghe Ward, District 1, Ho Chi Minh City', '1442', '20101', '2026-10-16 10:53:32', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('15', '1', '270000.00', 'shipped', 'standard', 'L8RDU8', 'cod', 'unpaid', 'immediate', '0.00', NULL, NULL, '0', '123 Dong Khoi Street, Ben Nghe Ward, District 1, Ho Chi Minh City', '1442', '20101', '2026-10-16 11:00:03', NULL, '31900.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('16', '1', '270000.00', 'shipped', 'standard', 'L8RDVF', 'cod', 'unpaid', 'immediate', '0.00', NULL, NULL, '0', '123 Dong Khoi Street, Ben Nghe Ward, District 1, Ho Chi Minh City', '1442', '20101', '2026-10-16 11:00:33', NULL, '31900.00', NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL),
('17', '1', '91900.00', 'processing', 'standard', NULL, 'vnpay', 'paid', 'immediate', '0.00', NULL, NULL, '0', 'số 3 đường hoàng sa, Phường 5, Quận Tân Bình, Hồ Chí Minh', '1455', '21405', '2026-10-18 08:12:50', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '0', NULL, NULL, NULL);

-- Table: `order_items_backup`
DROP TABLE IF EXISTS `order_items_backup_pre_cleanup`;
CREATE TABLE `order_items_backup_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int DEFAULT NULL,
  `product_id` int DEFAULT NULL,
  `quantity` int NOT NULL,
  `unit_name` varchar(50) DEFAULT 'Thùng',
  `unit_ratio` int NOT NULL DEFAULT '1',
  `price_per_unit` decimal(10,2) NOT NULL,
  `total_price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `product_id` (`product_id`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `order_items_backup_pre_cleanup` VALUES
('1', '1', '50', '5', 'Box', '1', '7491.00', '37455.00'),
('2', '2', '1', '2', 'Box', '1', '22298.00', '44596.00'),
('3', '3', '1', '1', 'Box', '1', '22298.00', '22298.00'),
('4', '4', '1', '1', 'Box', '1', '22298.00', '22298.00'),
('5', '5', '2', '1', 'Box', '1', '24129.00', '24129.00'),
('8', '8', '2', '1', 'Box', '1', '24129.00', '24129.00'),
('9', '9', '1', '4', 'Pack (6 Bottles)', '6', '55000.00', '220000.00'),
('10', '10', '2', '1', 'Pack (6 Cans)', '6', '60000.00', '60000.00'),
('11', '11', '1', '1', 'Box (4 Pack / 24 Bottle)', '24', '210000.00', '210000.00'),
('12', '12', '1', '2', 'box', '24', '210000.00', '420000.00'),
('13', '12', '2', '2', 'box', '24', '228000.00', '456000.00'),
('14', '13', '3', '5', 'box', '30', '220000.00', '1100000.00'),
('15', '14', '1', '1', 'box', '24', '210000.00', '210000.00'),
('16', '14', '2', '1', 'pack', '6', '60000.00', '60000.00'),
('17', '15', '1', '1', 'box', '24', '210000.00', '210000.00'),
('18', '15', '2', '1', 'pack', '6', '60000.00', '60000.00'),
('19', '16', '1', '1', 'box', '24', '210000.00', '210000.00'),
('20', '16', '2', '1', 'pack', '6', '60000.00', '60000.00'),
('21', '17', '2', '1', 'Pack (6 Can)', '6', '60000.00', '60000.00');

-- Table: `order_logs_backup`
DROP TABLE IF EXISTS `order_logs_backup_pre_cleanup`;
CREATE TABLE `order_logs_backup_pre_cleanup` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int NOT NULL,
  `user_id` int NOT NULL,
  `old_status` varchar(50) DEFAULT NULL,
  `new_status` varchar(50) DEFAULT NULL,
  `old_payment_status` varchar(50) DEFAULT NULL,
  `new_payment_status` varchar(50) DEFAULT NULL,
  `note` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=34 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
INSERT INTO `order_logs_backup_pre_cleanup` VALUES
('1', '1', '1', 'pending', 'processing', 'unpaid', 'unpaid', 'Status changed from pending to processing', '2026-10-08 13:03:25'),
('2', '1', '1', 'processing', 'shipped', 'unpaid', 'unpaid', 'Admin pushed to GHN. Tracking: L88XXX. Fee: 31900', '2026-10-08 13:03:30'),
('3', '1', '1', 'shipped', 'pending', 'unpaid', 'unpaid', 'Status changed from shipped to pending', '2026-10-08 13:04:15'),
('4', '1', '1', 'pending', 'processing', 'unpaid', 'unpaid', 'Status changed from pending to processing', '2026-10-08 13:04:24'),
('5', '2', '5', 'pending', 'pending', 'unpaid', 'unpaid', 'Created MoMo Payment Request', '2026-10-10 11:42:52'),
('6', '2', '5', 'pending', 'processing', 'unpaid', 'paid', 'MoMo Payment Success. Trans ID: 999888777 (qr). Amount: 69.596 ₫', '2026-10-10 11:43:59'),
('7', '3', '1', 'pending', 'pending', 'unpaid', 'unpaid', 'Created MoMo Payment Request', '2026-10-10 11:54:44'),
('8', '4', '5', 'pending', 'pending', 'unpaid', 'unpaid', 'Created MoMo Payment Request', '2026-10-10 12:00:32'),
('9', '4', '5', 'pending', 'pending', 'unpaid', 'unpaid', 'MoMo Payment Failed/Cancelled. Code: 1006 - Transaction declined by user.', '2026-10-10 12:01:02'),
('10', '5', '1', 'pending', 'pending', 'unpaid', 'unpaid', 'Created MoMo Payment Request', '2026-10-10 23:51:51'),
('11', '5', '1', 'pending', 'processing', 'unpaid', 'paid', 'MoMo IPN Webhook confirmed payment. Trans ID: 1791651138263 (qr). Amount: 117.629 ₫', '2026-10-10 23:52:18'),
('12', '5', '1', 'processing', 'shipped', 'paid', 'paid', 'Admin pushed to GHN. Tracking: L8YGE7. Fee: 93500', '2026-10-10 23:53:28'),
('13', '2', '1', 'processing', 'shipped', 'paid', 'paid', 'Admin pushed to GHN. Tracking: L8YGEG. Fee: 31900', '2026-10-10 23:53:37'),
('14', '8', '6', 'pending', 'pending', 'unpaid', 'unpaid', 'Created MoMo Payment Request', '2026-10-12 17:23:37'),
('15', '8', '6', 'pending', 'processing', 'unpaid', 'paid', 'MoMo IPN Webhook confirmed payment. Trans ID: 1791800641433 (qr). Amount: 56.029 ₫', '2026-10-12 17:24:01'),
('16', '8', '1', 'processing', 'shipped', 'paid', 'paid', 'Admin pushed to GHN. Tracking: L8YWPX. Fee: 31900', '2026-10-13 10:50:53'),
('17', '9', '1', 'pending', 'pending', 'unpaid', 'unpaid', 'Order created via COD', '2026-10-13 11:06:45'),
('18', '9', '1', 'pending', 'processing', 'unpaid', 'unpaid', 'Status changed from pending to processing', '2026-10-13 11:10:26'),
('19', '9', '1', 'processing', 'pending', 'unpaid', 'unpaid', 'Status changed from processing to pending', '2026-10-13 11:10:48'),
('20', '9', '1', 'pending', 'processing', 'unpaid', 'unpaid', 'Status changed from pending to processing', '2026-10-13 11:11:42'),
('21', '9', '1', 'processing', 'shipped', 'unpaid', 'unpaid', 'Admin pushed to GHN. Tracking: L8YWKK. Fee: 53900', '2026-10-13 11:11:49'),
('22', '10', '1', 'pending', 'pending', 'unpaid', 'unpaid', 'Created MoMo Payment Request', '2026-10-13 11:15:30'),
('23', '10', '1', 'pending', 'processing', 'unpaid', 'paid', 'MoMo IPN Webhook confirmed payment. Trans ID: 1791864977951 (qr). Amount: 91.900 ₫', '2026-10-13 11:16:17'),
('24', '11', '5', 'pending', 'pending', 'unpaid', 'unpaid', 'Created VNPAY Payment Request', '2026-10-16 00:00:07'),
('25', '11', '5', 'pending', 'processing', 'unpaid', 'paid', 'VNPAY Payment successful (TranNo: 15706000, Bank: NCB)', '2026-10-16 00:01:31'),
('26', '11', '1', 'processing', 'shipped', 'paid', 'paid', 'Admin pushed to GHN. Tracking: L8RDGE. Fee: 31900', '2026-10-16 10:47:48'),
('27', '10', '1', 'processing', 'shipped', 'paid', 'paid', 'Admin pushed to GHN. Tracking: L8RDUL. Fee: 31900', '2026-10-16 10:48:24'),
('28', '12', '1', 'processing', 'shipped', 'paid', 'paid', 'Admin pushed to GHN. Tracking: L8RDUV. Fee: 31900', '2026-10-16 10:50:56'),
('29', '14', '1', 'processing', 'shipped', 'unpaid', 'unpaid', 'Status changed from processing to shipped | Tracking: L8RD14', '2026-10-16 10:58:41'),
('30', '15', '1', 'processing', 'shipped', 'unpaid', 'unpaid', 'Admin pushed to GHN. Tracking: L8RDU8. Fee: 31900', '2026-10-16 11:00:26'),
('31', '16', '1', 'processing', 'shipped', 'unpaid', 'unpaid', 'Admin pushed to GHN. Tracking: L8RDVF. Fee: 31900', '2026-10-16 11:47:20'),
('32', '17', '1', 'pending', 'pending', 'unpaid', 'unpaid', 'Created VNPAY Payment Request', '2026-10-18 08:12:50'),
('33', '17', '1', 'pending', 'processing', 'unpaid', 'paid', 'VNPAY Payment successful (TranNo: 15707553, Bank: NCB)', '2026-10-18 08:16:43');

SET FOREIGN_KEY_CHECKS = 1;
