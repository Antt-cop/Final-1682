<?php
/**
 * Packaging, Buyer Tier & Inventory Decomposition Helper for Dong Khoi Store
 * Supports Two-Tier Procurement:
 *  - Tier 1 ('distributor'): Full-case (Box/Sack) management only, MOQ = 5 cases, 5%–20% wholesale discount tiers.
 *  - Tier 2 ('retail' / 'buyer_canteen'): Flexible Pack/Tray/Box ordering from 1 unit, 5%–15% volume discount tiers.
 */

if (!function_exists('get_current_buyer_tier')) {
    function get_current_buyer_tier(): string {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        return (($_SESSION['role'] ?? '') === 'distributor') ? 'distributor' : 'retail';
    }
}

if (!function_exists('get_distributor_moq_cases')) {
    function get_distributor_moq_cases(int $max_available_cases = 9999): int {
        $standard_moq = 5;
        if ($max_available_cases <= 0) {
            return $standard_moq;
        }
        return min($standard_moq, $max_available_cases);
    }
}

if (!function_exists('calculate_tier_discount_percent')) {
    function calculate_tier_discount_percent(int $qty, string $buyer_tier = 'retail'): int {
        if ($buyer_tier === 'distributor') {
            if ($qty >= 100) return 20;
            if ($qty >= 50)  return 15;
            if ($qty >= 20)  return 10;
            if ($qty >= 5)   return 5;
            return 0;
        }
        // Standard Retail / Small Canteen volume discount
        if ($qty >= 100) return 15;
        if ($qty >= 50)  return 10;
        if ($qty >= 20)  return 5;
        return 0;
    }
}

if (!function_exists('get_product_packaging_spec')) {
    /**
     * Human-readable packaging specification
     * e.g. "1 Box = 4 Packs = 24 Cans (1 Pack = 6 Cans)" or "1 Box = 30 Packs"
     */
    function get_product_packaging_spec($p) {
        $box_unit = !empty($p['box_unit']) ? $p['box_unit'] : 'Box';
        $conv_rate = max(1, intval($p['conversion_rate'] ?? 1));
        $base_unit = !empty($p['unit_type']) ? $p['unit_type'] : 'Item';
        $pack_unit = !empty($p['pack_unit']) ? $p['pack_unit'] : null;
        $pack_size = intval($p['pack_size'] ?? 1);

        if ($pack_unit && $pack_size > 1 && $conv_rate > $pack_size) {
            $packs_per_box = floor($conv_rate / $pack_size);
            return "1 $box_unit = $packs_per_box $pack_unit = $conv_rate $base_unit (1 $pack_unit = $pack_size $base_unit)";
        }
        return "1 $box_unit = $conv_rate $base_unit";
    }
}

if (!function_exists('get_product_sale_units')) {
    /**
     * Returns structured sales unit tiers for storefront purchase according to Buyer Tier:
     * - Retail ('retail'): Pack/Tray (MOQ 1) + Box/Sack (MOQ 1)
     * - Distributor ('distributor'): Full-Case Box/Sack ONLY (MOQ 5 cases, or remaining stock if < 5)
     */
    function get_product_sale_units($p, ?string $buyer_tier = null) {
        $tier = $buyer_tier ?? get_current_buyer_tier();
        $units = [];
        $base_unit = !empty($p['unit_type']) ? $p['unit_type'] : 'Item';
        $box_unit = !empty($p['box_unit']) ? $p['box_unit'] : 'Box';
        $conv_rate = max(1, intval($p['conversion_rate'] ?? 1));
        $pack_unit = !empty($p['pack_unit']) ? $p['pack_unit'] : null;
        $pack_size = intval($p['pack_size'] ?? 1);

        $is_storable = (!isset($p['storage_type']) || $p['storage_type'] !== 'non_storable');
        $stock_qty = max(0, intval($p['stock_quantity'] ?? 0));
        $max_boxes = $is_storable ? (int)floor($stock_qty / $conv_rate) : 9999;

        // Pack unit: ONLY exposed to Retail / Small Canteen buyers when product supports sub-pack ordering
        $price_pack_ref = !empty($p['price_pack']) ? floatval($p['price_pack']) : floatval($p['base_price']);
        $has_pack_spec  = ($pack_unit && $pack_size > 1 && ($p['min_order_unit'] ?? 'pack') === 'pack');

        if ($tier !== 'distributor' && $has_pack_spec) {
            $units['pack'] = [
                'type' => 'pack',
                'name' => $pack_unit,
                'label' => "$pack_unit ($pack_size $base_unit)",
                'short_label' => $pack_unit,
                'ratio' => $pack_size,
                'price' => $price_pack_ref,
                'min_qty' => 1,
                'is_default' => true
            ];
        }

        // Box unit (Master Case / Wholesale tier)
        $price_box = !empty($p['price_box']) ? floatval($p['price_box']) : (
            $has_pack_spec ? ($price_pack_ref * ($conv_rate / $pack_size)) : floatval($p['base_price'])
        );
        $packs_per_box = ($pack_unit && $pack_size > 1) ? floor($conv_rate / $pack_size) : 0;
        $box_sublabel = $packs_per_box > 0 
            ? "$packs_per_box $pack_unit / $conv_rate $base_unit"
            : "$conv_rate $base_unit";

        $box_min_qty = ($tier === 'distributor') ? get_distributor_moq_cases($max_boxes) : 1;

        $units['box'] = [
            'type' => 'box',
            'name' => $box_unit,
            'label' => "$box_unit ($box_sublabel)",
            'short_label' => $box_unit,
            'ratio' => $conv_rate,
            'price' => $price_box,
            'min_qty' => $box_min_qty,
            'is_default' => empty($units['pack'])
        ];

        return $units;
    }
}

if (!function_exists('decompose_stock_wms')) {
    /**
     * B2B Warehouse stock decomposition:
     * Decomposes base stock into full Boxes and Packs, dropping loose remainder (whole cases only).
     */
    function decompose_stock_wms($stock_quantity, $conversion_rate, $pack_size = 1, $box_unit = 'Box', $pack_unit = 'Pack') {
        $stock = max(0, intval($stock_quantity));
        $rate = max(1, intval($conversion_rate));
        $psize = max(1, intval($pack_size));

        $boxes = floor($stock / $rate);
        $rem_after_boxes = $stock % $rate;
        $packs = ($psize > 1 && !empty($pack_unit)) ? floor($rem_after_boxes / $psize) : 0;
        $loose_remainder = ($psize > 1 && !empty($pack_unit)) ? ($rem_after_boxes % $psize) : $rem_after_boxes;

        $parts = [];
        if ($boxes > 0) {
            $parts[] = "<strong>" . number_format($boxes) . "</strong> $box_unit";
        }
        if ($packs > 0) {
            $parts[] = "<strong>" . number_format($packs) . "</strong> $pack_unit";
        }
        if (empty($parts)) {
            $text = "0 $box_unit";
        } else {
            $text = implode(' + ', $parts);
        }

        return [
            'boxes' => (int)$boxes,
            'packs' => (int)$packs,
            'loose' => (int)$loose_remainder,
            'display' => $text,
            'total_base' => $stock
        ];
    }
}

if (!function_exists('parse_cart_key')) {
    function parse_cart_key($cart_key) {
        if (strpos((string)$cart_key, ':') !== false) {
            list($pid, $unit) = explode(':', (string)$cart_key, 2);
            return [intval($pid), trim($unit)];
        }
        return [intval($cart_key), 'default'];
    }
}

if (!function_exists('build_cart_key')) {
    function build_cart_key($product_id, $unit_type = 'box') {
        return intval($product_id) . ':' . trim($unit_type);
    }
}

if (!function_exists('resolve_cart_items')) {
    /**
     * Resolves the session cart into full product details with pricing & MOQ by buyer tier
     */
    function resolve_cart_items($cart, $conn, ?string $buyer_tier = null) {
        $tier = $buyer_tier ?? get_current_buyer_tier();
        $result = [
            'buyer_tier' => $tier,
            'items' => [],
            'sub_total' => 0,
            'bulk_discount' => 0,
            'grand_total' => 0,
            'count' => 0,
            'has_stock_error' => false,
            'stock_error_messages' => []
        ];

        if (empty($cart) || !is_array($cart)) {
            return $result;
        }

        // Collect all distinct product IDs
        $pids = [];
        foreach ($cart as $key => $qty) {
            list($pid, $unit) = parse_cart_key($key);
            if ($pid > 0 && intval($qty) > 0) {
                $pids[] = $pid;
            }
        }
        $pids = array_unique($pids);
        if (empty($pids)) {
            return $result;
        }

        // Fetch products in one query
        $id_list = implode(',', $pids);
        $res = $conn->query("SELECT * FROM products WHERE id IN ($id_list)");
        $products_by_id = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $products_by_id[$row['id']] = $row;
            }
        }

        // Pre-calculate total required base units per product_id across all cart keys
        $prod_total_base_needed = [];
        foreach ($cart as $key => $qty) {
            $qty = intval($qty);
            if ($qty <= 0) continue;

            list($pid, $unit_choice) = parse_cart_key($key);
            if (!isset($products_by_id[$pid])) continue;

            $product = $products_by_id[$pid];
            $available_units = get_product_sale_units($product, $tier);
            if ($unit_choice === 'pack' && isset($available_units['pack'])) {
                $u_info = $available_units['pack'];
            } elseif (isset($available_units['box'])) {
                $u_info = $available_units['box'];
            } else {
                $u_info = reset($available_units);
            }

            $u_ratio = intval($u_info['ratio'] ?? 1);
            $prod_total_base_needed[$pid] = ($prod_total_base_needed[$pid] ?? 0) + ($qty * $u_ratio);
        }

        // Process each cart entry
        foreach ($cart as $key => $qty) {
            $qty = intval($qty);
            if ($qty <= 0) continue;

            list($pid, $unit_choice) = parse_cart_key($key);
            if (!isset($products_by_id[$pid])) continue;

            $product = $products_by_id[$pid];
            $available_units = get_product_sale_units($product, $tier);

            if ($unit_choice === 'pack' && isset($available_units['pack'])) {
                $unit_info = $available_units['pack'];
            } elseif (isset($available_units['box'])) {
                $unit_info = $available_units['box'];
            } else {
                $unit_info = reset($available_units);
            }

            $unit_price = floatval($unit_info['price']);
            $unit_ratio = intval($unit_info['ratio']);
            $min_qty    = max(1, intval($unit_info['min_qty'] ?? 1));
            $item_total = $qty * $unit_price;

            // Tier-specific bulk discount schedule
            $discount_percent = calculate_tier_discount_percent($qty, $tier);
            $item_discount = $item_total * ($discount_percent / 100);
            $final_total = $item_total - $item_discount;
            $required_base_stock = $qty * $unit_ratio;

            // Stock & MOQ validation
            $is_storable = (!isset($product['storage_type']) || $product['storage_type'] !== 'non_storable');
            $stock_qty = max(0, intval($product['stock_quantity'] ?? 0));
            $total_needed_for_this_prod = $prod_total_base_needed[$pid] ?? $required_base_stock;
            $max_avail_qty_for_unit = $is_storable ? (int)floor($stock_qty / $unit_ratio) : 99999;
            $is_active = (($product['status'] ?? '') === 'active' && ($product['approval_status'] ?? '') === 'approved');

            $meets_stock = $is_active && (!$is_storable || ($stock_qty > 0 && $stock_qty >= $total_needed_for_this_prod));
            $meets_moq   = ($qty >= $min_qty);

            if (!$meets_stock) {
                $result['has_stock_error'] = true;
                if (!$is_active) {
                    $result['stock_error_messages'][] = "Product '{$product['name']}' is currently unavailable for ordering.";
                } elseif ($stock_qty <= 0 || $max_avail_qty_for_unit <= 0) {
                    $result['stock_error_messages'][] = "Product '{$product['name']}' is currently out of stock.";
                } else {
                    $result['stock_error_messages'][] = "Insufficient stock for '{$product['name']}' (Cart requires a total of " . number_format($total_needed_for_this_prod) . " " . ($product['unit_type'] ?? 'units') . ", only " . number_format($stock_qty) . " available in warehouse).";
                }
            } elseif (!$meets_moq) {
                $result['has_stock_error'] = true;
                $result['stock_error_messages'][] = "Wholesale Distributor MOQ: '{$product['name']}' requires a minimum order of {$min_qty} {$unit_info['name']}(s).";
            }

            $item_data = $product;
            $item_data['cart_key'] = (string)$key;
            $item_data['cart_qty'] = $qty;
            $item_data['min_order_qty'] = $min_qty;
            $item_data['unit_code'] = $unit_info['type'];
            $item_data['unit_name'] = $unit_info['name'];
            $item_data['unit_label'] = $unit_info['label'];
            $item_data['unit_price'] = $unit_price;
            $item_data['unit_ratio'] = $unit_ratio;
            $item_data['item_total'] = $item_total;
            $item_data['discount_percent'] = $discount_percent;
            $item_data['item_discount'] = $item_discount;
            $item_data['final_total'] = $final_total;
            $item_data['required_base_stock'] = $required_base_stock;
            $item_data['max_available_qty'] = $max_avail_qty_for_unit;
            $item_data['is_sufficient_stock'] = ($meets_stock && $meets_moq);
            $item_data['meets_moq'] = $meets_moq;
            $item_data['is_active_product'] = $is_active;

            $result['items'][] = $item_data;
            $result['sub_total'] += $item_total;
            $result['bulk_discount'] += $item_discount;
        }

        $result['grand_total'] = $result['sub_total'] - $result['bulk_discount'];
        $result['count'] = count($result['items']);

        return $result;
    }
}
