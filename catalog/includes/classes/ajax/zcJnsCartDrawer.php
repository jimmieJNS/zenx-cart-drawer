<?php

/**
 * zenX Ajax Cart Drawer — cart-state endpoint (encapsulated).
 *
 * Add from listing/home/product without a page reload and show the cart in a
 * Bootstrap 5 offcanvas drawer, with a free-shipping progress bar, an
 * accessories ("You may also need") panel, discount coupons and order
 * instructions — all without leaving the page.
 *
 * Modern replacement for "Mobile Ajax Add To Cart Popup" v1.1 (2019, Zen Cart
 * 1.5.6, knuckle_101, GPL): same idea, rebuilt for Zen Cart 2.2.2 / PHP 8.3 /
 * Bootstrap 5. Fixes vs the original: session securityToken (CSRF) required
 * on every POST, no eval() of responses, no bundled ancient jQuery, no root
 * endpoint file, no core-file overrides, decimal quantities preserved,
 * Call for Price and attribute-required products are never silently added.
 *
 * Endpoint (core ajax front controller):
 *   ajax.php?act=jnsCartDrawer&method=add|remove|state|applyCoupon|removeCoupon|saveComments|getActiveCoupons
 *   (POST, X-Requested-With)
 * Toggle: Tools > Cart Drawer (JNS_CARTDRAWER_ENABLED). When off, every
 * method refuses.
 *
 * Optional integrations, all detected and never required:
 * - Advanced Shipper: when its method-1 custom-field table exists, the
 *   free-shipping eligibility follows its values; otherwise only
 *   always-free-shipping products count as eligible.
 * - Cross-sell (products_xsell): when the table exists, the accessories
 *   panel is filled from it; otherwise the panel stays empty.
 * - A store "Shipping" products column (and ships_from_vendor): when
 *   present, availability reads "In Stock" / "Ships from Vendor" from it;
 *   otherwise quantity on hand decides.
 * - MAP columns (map_enabled / map_price, e.g. Numinix Product Fields):
 *   when present, MAP prices are honoured in the accessories panel.
 */
class zcJnsCartDrawer extends base
{
    /** Maximum order-instructions length (characters). */
    const COMMENTS_MAX_LENGTH = 2000;

    private function enabled(): bool
    {
        return defined('JNS_CARTDRAWER_ENABLED') && (string)JNS_CARTDRAWER_ENABLED === '1';
    }

    private function guard(): ?array
    {
        if (!$this->enabled()) {
            return ['ok' => false, 'error' => 'disabled', 'message' => 'Pop-up cart is turned off.'];
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return ['ok' => false, 'error' => 'method', 'message' => 'POST required.'];
        }
        $token = (string)($_POST['securityToken'] ?? '');
        $sessionToken = (string)($_SESSION['securityToken'] ?? '');
        if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
            return ['ok' => false, 'error' => 'token', 'message' => 'Your session expired. Please reload the page and try again.'];
        }
        if (!isset($_SESSION['cart']) || !is_object($_SESSION['cart'])) {
            return ['ok' => false, 'error' => 'cart', 'message' => 'Cart is unavailable.'];
        }
        return null;
    }

    /** Optional store phone shown in Call for Price / not-addable messages. */
    private function phone(): string
    {
        return defined('JNS_CARTDRAWER_PHONE') ? trim((string)JNS_CARTDRAWER_PHONE) : '';
    }

    private function productUrl(int $pid): string
    {
        return html_entity_decode(zen_href_link(zen_get_info_page($pid), 'products_id=' . $pid), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Per-product shipping facts for cart lines, shared by the
     * free-shipping bar and the per-item labels in the pop-up. One query
     * for the cart's product ids; eligibility is the same rule as
     * freeShipping() (the configured Advanced Shipper method's values, case-insensitive;
     * status 3 never counts; always-free status 1 always counts).
     * Availability: In Stock = Shipping 'Stock' with quantity on hand
     * (or quantity on hand alone when the store has no Shipping column);
     * everything else ships from the vendor and is never labelled
     * "Out of Stock" in the cart.
     * Returns [products_id => ['free_eligible'=>bool, 'always_free'=>bool,
     * 'availability'=>'in_stock'|'vendor']].
     */
    /** Does the products table have this column? Cached per request. */
    private static function hasProductColumn(string $column): bool
    {
        global $db;
        static $cols = null;
        if ($cols === null) {
            $cols = [];
            $r = $db->Execute("SHOW COLUMNS FROM " . TABLE_PRODUCTS);
            while (!$r->EOF) {
                $cols[strtolower((string)$r->fields['Field'])] = true;
                $r->MoveNext();
            }
        }
        return isset($cols[strtolower($column)]);
    }

    private function itemShipping(array $products): array
    {
        global $db;
        $hasShippingCol = self::hasProductColumn('Shipping');
        $hasVendorCol = self::hasProductColumn('ships_from_vendor');
        $eligibleValues = [];
        $prefix = defined('DB_PREFIX') ? DB_PREFIX : '';
        $advTable = $prefix . 'advshipper_method_custom_product_field_values';
        $advMethod = defined('JNS_CARTDRAWER_ADVSHIPPER_METHOD')
            ? (int)JNS_CARTDRAWER_ADVSHIPPER_METHOD : 0;
        if ($advMethod > 0
            && $db->Execute("SHOW TABLES LIKE '" . $advTable . "'")->RecordCount() > 0) {
            $r = $db->Execute(
                "SELECT field_value FROM " . $advTable . " WHERE method = " . $advMethod
            );
            while (!$r->EOF) {
                // Case-insensitive like Advanced Shipper (D-Cut vs D-CUT).
                $eligibleValues[strtolower(trim((string)$r->fields['field_value']))] = true;
                $r->MoveNext();
            }
        }
        $ids = [];
        foreach ($products as $p) {
            $ids[(int)zen_get_prid($p['id'])] = true;
        }
        $out = [];
        if ($ids) {
            $cols = "products_id, products_quantity, product_is_always_free_shipping"
                . ($hasShippingCol ? ", Shipping" : "")
                . ($hasVendorCol ? ", ships_from_vendor" : "");
            $r = $db->Execute(
                "SELECT " . $cols . " FROM " . TABLE_PRODUCTS .
                " WHERE products_id IN (" . implode(',', array_keys($ids)) . ")"
            );
            while (!$r->EOF) {
                $row = $r->fields;
                $alwaysFree = (int)($row['product_is_always_free_shipping'] ?? 0);
                $shipVal = $hasShippingCol ? strtolower(trim((string)($row['Shipping'] ?? ''))) : '';
                // Status 3 = never free shipping: excluded even when its
                // Shipping value is a free-eligible value.
                $eligible = $alwaysFree !== 3
                    && (($hasShippingCol && isset($eligibleValues[$shipVal]))
                    || $alwaysFree === 1);
                // With a Shipping column, 'stock' + quantity on hand is In
                // Stock; without it, quantity on hand alone decides.
                $inStock = ($hasShippingCol ? $shipVal === 'stock' : true)
                    && (float)($row['products_quantity'] ?? 0) > 0;
                $out[(int)$row['products_id']] = [
                    'free_eligible' => $eligible,
                    'always_free' => $alwaysFree === 1,
                    'availability' => $inStock ? 'in_stock' : 'vendor',
                ];
                $r->MoveNext();
            }
        }
        return $out;
    }

    /**
     * Free-shipping progress toward the configured threshold: a cart
     * line counts toward it when the product is free-shipping eligible
     * (see itemShipping()): the configured Advanced Shipper method's values when that
     * table exists, otherwise always-free-shipping products.
     */
    private function freeShipping(array $products, ?array $ship = null): array
    {
        global $db, $currencies;
        $threshold = defined('JNS_CARTDRAWER_FREE_SHIP_THRESHOLD')
            ? (float)JNS_CARTDRAWER_FREE_SHIP_THRESHOLD : 100.0;
        if ($threshold <= 0) {
            $threshold = 100.0;
        }
        $ship = $ship ?? $this->itemShipping($products);
        $eligible = 0.0;
        $hasIneligible = false;
        foreach ($products as $p) {
            $prid = (int)zen_get_prid($p['id']);
            $isEligible = (bool)($ship[$prid]['free_eligible'] ?? false);
            $line = (float)$p['final_price'] * (float)$p['quantity']
                + (float)($p['onetime_charges'] ?? 0);
            if ($isEligible) {
                $eligible += $line;
            } else {
                $hasIneligible = true;
            }
        }
        $remaining = max(0.0, $threshold - $eligible);
        return [
            'threshold' => $currencies->format($threshold),
            'eligible_total' => $currencies->format($eligible),
            'remaining' => $currencies->format($remaining),
            'percent' => (int)min(100, round($eligible / $threshold * 100)),
            'qualified' => $eligible >= $threshold,
            'has_eligible' => $eligible > 0,
            'has_ineligible' => $hasIneligible,
        ];
    }

    /** Current cart contents, formatted for the pop-up. */
    private function cartState(array $extra = []): array
    {
        global $currencies;
        $cs = $this->couponState();
        $items = [];
        $products = $_SESSION['cart']->get_products();
        if (!is_array($products)) {
            $products = [];
        }
        // Per-item shipping facts (free-shipping eligibility + In Stock /
        // Ships from Vendor), computed once and shared with the bar.
        $ship = $this->itemShipping($products);
        if (is_array($products)) {
            foreach ($products as $p) {
                $prid = (int)zen_get_prid($p['id']);
                $qty = (float)$p['quantity'];
                $unit = (float)$p['final_price'];
                $items[] = [
                    'uprid' => (string)$p['id'],
                    'products_id' => $prid,
                    'name' => (string)$p['name'],
                    'model' => (string)($p['model'] ?? ''),
                    'image' => !empty($p['image']) ? DIR_WS_IMAGES . $p['image'] : '',
                    'url' => $this->productUrl($prid),
                    'qty' => $qty,
                    'qty_display' => rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.'),
                    'unit_price' => $currencies->format($unit),
                    'line_total' => $currencies->format($unit * $qty + (float)($p['onetime_charges'] ?? 0)),
                    'free_eligible' => (bool)($ship[$prid]['free_eligible'] ?? false),
                    'always_free' => (bool)($ship[$prid]['always_free'] ?? false),
                    'availability' => (string)($ship[$prid]['availability'] ?? 'vendor'),
                ];
            }
        }
        return array_merge([
            'ok' => true,
            'count' => (int)$_SESSION['cart']->count_contents(),
            'subtotal' => $currencies->format($_SESSION['cart']->show_total()),
            'items' => $items,
            'free_shipping' => $this->freeShipping($products, $ship),
            'cart_url' => html_entity_decode(zen_href_link(FILENAME_SHOPPING_CART), ENT_QUOTES, 'UTF-8'),
            'checkout_url' => html_entity_decode(zen_href_link(FILENAME_CHECKOUT_SHIPPING, '', 'SSL'), ENT_QUOTES, 'UTF-8'),
            'coupon' => $cs['coupon'],
            'comments' => isset($_SESSION['comments']) ? (string)$_SESSION['comments'] : '',
            'active_coupons' => self::activeCoupons(),
        ], $extra);
    }

    /** Available Accessories / frequently-bought-together for the pop-up. */
    private function accessories(int $pid, int $masterCat): array
    {
        global $db, $currencies;
        $out = [];
        $xsellTable = (defined('DB_PREFIX') ? DB_PREFIX : '') . 'products_xsell';
        if ($db->Execute("SHOW TABLES LIKE '" . $xsellTable . "'")->RecordCount() === 0) {
            return $out;
        }
        $r = $db->Execute(
            "SELECT p.products_id, p.products_image, p.products_price, p.product_is_call,
                    p.product_is_free, " . (self::hasProductColumn('map_enabled') ? "p.map_enabled, " : "0 AS map_enabled, ")
                    . (self::hasProductColumn('map_price') ? "p.map_price, " : "0 AS map_price, ")
                    . "p.master_categories_id, p.products_quantity_order_min,
                    pd.products_name, s.specials_new_products_price
             FROM " . $xsellTable . " x
             JOIN " . TABLE_PRODUCTS . " p ON p.products_id = x.xsell_id AND p.products_status = 1
             JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd
               ON pd.products_id = p.products_id AND pd.language_id = " . (int)$_SESSION['languages_id'] . "
             LEFT JOIN " . TABLE_SPECIALS . " s ON s.products_id = p.products_id AND s.status = 1
             WHERE x.products_id = " . (int)$pid . "
             ORDER BY x.sort_order, x.xsell_id LIMIT 24"
        );
        $inCart = [];
        foreach ((array)$_SESSION['cart']->get_products() as $p) {
            $inCart[(int)zen_get_prid($p['id'])] = true;
        }
        while (!$r->EOF && count($out) < 4) {
            $row = $r->fields;
            $id = (int)$row['products_id'];
            $r->MoveNext();
            // Sister colors live in the same master category; accessories do not.
            // Accessories already in the cart are not offered again.
            if ($id === $pid || isset($inCart[$id]) || (int)$row['master_categories_id'] === $masterCat) {
                continue;
            }
            $price = (float)$row['products_price'];
            $special = $row['specials_new_products_price'];
            if ($special !== null && (float)$special > 0 && (float)$special < $price) {
                $price = (float)$special;
            }
            $isCfp = (int)$row['product_is_call'] === 1
                || ($price <= 0 && (int)$row['product_is_free'] !== 1);
            if ($isCfp || zen_requires_attribute_selection($id)) {
                continue;
            }
            $min = (float)($row['products_quantity_order_min'] ?? 1);
            $out[] = [
                'products_id' => $id,
                'name' => (string)$row['products_name'],
                'image' => !empty($row['products_image']) ? DIR_WS_IMAGES . $row['products_image'] : '',
                'url' => $this->productUrl($id),
                'price' => (int)($row['map_enabled'] ?? 0) === 1
                    ? ((float)($row['map_price'] ?? 0) > 0
                        ? '$' . round((float)$row['map_price'], 2) . ' For an even lower price, add to cart.'
                        : "Priced so low, we're not able to advertise it. Add to cart for price.")
                    : $currencies->format($price),
                'qty' => $min > 1 ? $min : 1,
            ];
        }
        return $out;
    }

    /**
     * Accessories for the current cart: anchored on the last product added
     * (kept in session), so state/remove/reopen responses keep the
     * "You may also need" panel instead of dropping it.
     */
    private function accessoriesForCart(): array
    {
        global $db;
        $anchor = (int)($_SESSION['jns_cart_anchor_pid'] ?? 0);
        $candidates = [];
        if ($anchor > 0) {
            $candidates[] = $anchor;
        }
        foreach ((array)$_SESSION['cart']->get_products() as $p) {
            $candidates[] = (int)zen_get_prid($p['id']);
        }
        foreach (array_unique($candidates) as $pid) {
            $r = $db->Execute(
                "SELECT master_categories_id FROM " . TABLE_PRODUCTS .
                " WHERE products_id = " . (int)$pid . " LIMIT 1"
            );
            if ($r->EOF) {
                continue;
            }
            $acc = $this->accessories($pid, (int)$r->fields['master_categories_id']);
            if ($acc) {
                return $acc;
            }
        }
        return [];
    }

    public function state(): array
    {
        if ($err = $this->guard()) {
            return $err;
        }
        return $this->cartState(['accessories' => $this->accessoriesForCart()]);
    }

    public function add(): array
    {
        global $db;
        if ($err = $this->guard()) {
            return $err;
        }
        $pid = (int)($_POST['products_id'] ?? 0);
        if ($pid <= 0) {
            return ['ok' => false, 'error' => 'product', 'message' => 'No product selected.'];
        }
        $r = $db->Execute(
            "SELECT p.products_id, p.products_status, p.products_price, p.product_is_call,
                    p.product_is_free, p.master_categories_id, pd.products_name
             FROM " . TABLE_PRODUCTS . " p
             JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd
               ON pd.products_id = p.products_id AND pd.language_id = " . (int)$_SESSION['languages_id'] . "
             WHERE p.products_id = " . $pid . " LIMIT 1"
        );
        if ($r->EOF || (int)$r->fields['products_status'] !== 1) {
            return ['ok' => false, 'error' => 'product', 'message' => 'That product is not available.'];
        }
        $row = $r->fields;
        $isCfp = (int)$row['product_is_call'] === 1
            || ((float)$row['products_price'] <= 0 && (int)$row['product_is_free'] !== 1);
        if ($isCfp) {
            return ['ok' => false, 'error' => 'call_for_price',
                'message' => 'Call for Price' . ($this->phone() !== '' ? ' — ' . $this->phone() : ''),
                'product_url' => $this->productUrl($pid)];
        }
        if (zen_get_products_allow_add_to_cart($pid) !== 'Y') {
            return ['ok' => false, 'error' => 'not_addable',
                'message' => 'This product cannot be added to the cart online.' . ($this->phone() !== '' ? ' Call ' . $this->phone() . '.' : ''),
                'product_url' => $this->productUrl($pid)];
        }
        // File-upload attributes need the normal product form, never Ajax.
        if (!empty($_FILES) || (int)($_POST['number_of_uploads'] ?? 0) > 0) {
            return ['ok' => false, 'error' => 'needs_options',
                'message' => 'Please choose your options on the product page.',
                'product_url' => $this->productUrl($pid)];
        }
        $attributes = [];
        if (isset($_POST['id']) && is_array($_POST['id'])) {
            foreach ($_POST['id'] as $option => $value) {
                if (is_array($value)) {
                    $clean = [];
                    foreach ($value as $v) {
                        if (is_scalar($v)) {
                            $clean[] = (string)$v;
                        }
                    }
                    $attributes[$option] = $clean;
                } elseif (is_scalar($value)) {
                    $attributes[$option] = (string)$value;
                }
            }
        }
        if (zen_requires_attribute_selection($pid) && $attributes === []) {
            return ['ok' => false, 'error' => 'needs_options',
                'message' => 'Please choose your options on the product page.',
                'product_url' => $this->productUrl($pid)];
        }
        foreach ($attributes as $option => $value) {
            $values = is_array($value) ? $value : [$value];
            foreach ($values as $v) {
                if (zen_get_attributes_valid($pid, (string)$option, $v) === false) {
                    return ['ok' => false, 'error' => 'needs_options',
                        'message' => 'Please choose your options on the product page.',
                        'product_url' => $this->productUrl($pid)];
                }
                if (strpos((string)$option, TEXT_PREFIX) !== 0) {
                    $check = zen_get_attribute_details($pid, (int)$option, (int)$v);
                    if ($check->EOF) {
                        return ['ok' => false, 'error' => 'needs_options',
                            'message' => 'Please choose your options on the product page.',
                            'product_url' => $this->productUrl($pid)];
                    }
                }
            }
        }
        $qtyRaw = $_POST['cart_quantity'] ?? 1;
        if (!is_numeric($qtyRaw) || (float)$qtyRaw <= 0) {
            return ['ok' => false, 'error' => 'quantity',
                'message' => 'Please enter a quantity greater than zero.'];
        }
        $qty = $_SESSION['cart']->adjust_quantity((float)$qtyRaw, $pid, 'shopping_cart');
        $max = (float)zen_get_products_quantity_order_max($pid);
        $inCartMixed = (float)$_SESSION['cart']->in_cart_mixed($pid);
        $notice = '';
        if ($max > 0 && ($inCartMixed + $qty) > $max) {
            $qty = $max - $inCartMixed;
            $notice = 'Maximum quantity for this product is in your cart.';
            if ($qty <= 0) {
                return $this->cartState(['ok' => false, 'error' => 'maximum', 'message' => $notice,
                    'added' => ['products_id' => $pid, 'name' => (string)$row['products_name']]]);
            }
        }
        if (defined('STOCK_ALLOW_CHECKOUT') && STOCK_ALLOW_CHECKOUT === 'false') {
            $stock = (float)zen_get_products_stock($pid);
            if (($inCartMixed + $qty) > $stock) {
                $qty = $stock - $inCartMixed;
                $notice = 'Quantity adjusted to available stock.';
                if ($qty <= 0) {
                    return ['ok' => false, 'error' => 'stock',
                        'message' => 'That product is out of stock.' . ($this->phone() !== '' ? ' Call ' . $this->phone() . '.' : '')];
                }
            }
        }
        $uprid = zen_get_uprid($pid, $attributes);
        $existing = (float)$_SESSION['cart']->get_quantity($uprid);
        $_SESSION['cart']->add_cart($pid, $existing + $qty, $attributes, false);

        // Anchor the accessories panel on this product — unless it was itself
        // added from the panel, in which case keep the original anchor so
        // the remaining accessories (moldings, barriers) stay on offer.
        $anchor = (int)($_SESSION['jns_cart_anchor_pid'] ?? 0);
        $keepAnchor = false;
        $xsellTable = (defined('DB_PREFIX') ? DB_PREFIX : '') . 'products_xsell';
        if ($anchor > 0 && $anchor !== $pid
            && $db->Execute("SHOW TABLES LIKE '" . $xsellTable . "'")->RecordCount() > 0) {
            $keepAnchor = $db->Execute(
                "SELECT 1 FROM " . $xsellTable . " WHERE products_id = " . $anchor .
                " AND xsell_id = " . $pid . " LIMIT 1"
            )->RecordCount() > 0;
        }
        if (!$keepAnchor) {
            $_SESSION['jns_cart_anchor_pid'] = $pid;
        }

        return $this->cartState([
            'message' => 'Added to cart',
            'notice' => $notice,
            'added' => [
                'products_id' => $pid,
                'name' => (string)$row['products_name'],
                'qty' => $qty,
                'url' => $this->productUrl($pid),
            ],
            'accessories' => $this->accessoriesForCart(),
        ]);
    }

    public function remove(): array
    {
        if ($err = $this->guard()) {
            return $err;
        }
        $uprid = (string)($_POST['uprid'] ?? '');
        // Uprid is an int or int:hash — never pass arbitrary strings to the cart.
        if (!preg_match('/^\d+(:[a-f0-9]+)?$/', $uprid)) {
            return ['ok' => false, 'error' => 'product', 'message' => 'No cart item selected.'];
        }
        $_SESSION['cart']->remove($uprid);
        return $this->cartState([
            'message' => 'Removed from cart',
            'accessories' => $this->accessoriesForCart(),
        ]);
    }

    /* ---------- Discount coupon + order instructions ----------
     * Responses use the ['ok' => ...] shape and every method goes
     * through guard() (POST + securityToken + drawer enabled).
     *
     * COUPONS use Zen Cart's own ot_coupon module, nothing parallel:
     * applying a code calls ot_coupon::performValidations() (the same
     * validation checkout uses) and stores the coupon id in
     * $_SESSION['cc_id'] — the exact session key ot_coupon reads.
     * The discount is computed by ot_coupon::calculate_deductions()
     * against a real order built from the session cart, so the amount
     * the pop-up shows is the amount checkout will apply.
     * INSTRUCTIONS save into $_SESSION['comments'], the exact session
     * key checkout pre-fills and the order class carries into
     * orders_status_history.comments. */

    /**
     * Apply a coupon code from the pop-up. POST: code.
     * Typing REMOVE removes the applied coupon (same command the
     * checkout page uses).
     */
    public function applyCoupon(): array
    {
        if ($err = $this->guard()) {
            return $err;
        }
        $code = isset($_POST['code']) ? trim((string)$_POST['code']) : '';
        if ($code === '') {
            return ['ok' => false, 'error' => 'coupon', 'message' => 'Please enter a coupon code.'];
        }
        if (strtoupper($code) === 'REMOVE') {
            return $this->removeCoupon();
        }
        if (empty($_SESSION['cart']) || !is_object($_SESSION['cart']) || (float)$_SESSION['cart']->total <= 0) {
            return ['ok' => false, 'error' => 'coupon', 'message' => 'Your cart is empty.'];
        }
        $coupon = $this->couponModule();
        if ($coupon === null) {
            return ['ok' => false, 'error' => 'coupon', 'message' => 'Coupons are not available right now.'];
        }
        $coupon_id = $coupon->performValidations($code);
        $errors = $coupon->getValidationErrors();
        if (!empty($errors)) {
            // Validation messages carry HTML (a help-popup link); strip
            // it for the inline pop-up message.
            return ['ok' => false, 'error' => 'coupon', 'message' => strip_tags((string)reset($errors))];
        }
        if (empty($coupon_id)) {
            return ['ok' => false, 'error' => 'coupon', 'message' => sprintf('Coupon code "%s" is not a valid code.', $code)];
        }
        // Valid: store it exactly the way checkout does.
        $_SESSION['cc_id'] = (int)$coupon_id;
        return $this->cartState(['message' => 'Coupon applied']);
    }

    /** Remove the applied coupon from the session. */
    public function removeCoupon(): array
    {
        if ($err = $this->guard()) {
            return $err;
        }
        unset($_SESSION['cc_id']);
        return $this->cartState(['message' => 'Coupon removed']);
    }

    /**
     * Save the order instructions into the session.
     * POST: comments. Returns the full cart state so the pop-up can
     * re-render without a second round trip.
     */
    public function saveComments(): array
    {
        if ($err = $this->guard()) {
            return $err;
        }
        $text = isset($_POST['comments']) ? (string)$_POST['comments'] : '';
        $text = trim(strip_tags($text));
        if (mb_strlen($text) > self::COMMENTS_MAX_LENGTH) {
            $text = mb_substr($text, 0, self::COMMENTS_MAX_LENGTH);
        }
        $_SESSION['comments'] = $text;
        return $this->cartState(['saved' => true]);
    }

    /** List currently-active, unexpired coupons (for the pop-up dropdown). */
    public function getActiveCoupons(): array
    {
        if ($err = $this->guard()) {
            return $err;
        }
        return ['ok' => true, 'coupons' => self::activeCoupons()];
    }

    /**
     * The coupons the pop-up dropdown may list: active, in date,
     * not a gift-voucher type. Each row: code, name, description,
     * type (P = percent, F = fixed amount), amount.
     */
    public static function activeCoupons(): array
    {
        global $db;
        $coupons = [];
        if (!isset($db)) {
            return $coupons;
        }
        $lang = isset($_SESSION['languages_id']) ? (int)$_SESSION['languages_id'] : 1;
        $q = $db->Execute(
            "SELECT c.coupon_code, c.coupon_type, c.coupon_amount, cd.coupon_name, cd.coupon_description " .
            "FROM " . TABLE_COUPONS . " c " .
            "LEFT JOIN " . TABLE_COUPONS_DESCRIPTION . " cd ON cd.coupon_id = c.coupon_id AND cd.language_id = " . $lang . " " .
            "WHERE c.coupon_active = 'Y' AND c.coupon_start_date <= NOW() AND c.coupon_expire_date >= NOW() AND c.coupon_type != 'G' " .
            "ORDER BY c.coupon_code"
        );
        while (!$q->EOF) {
            $coupons[] = [
                'code' => $q->fields['coupon_code'],
                'name' => $q->fields['coupon_name'] !== null ? $q->fields['coupon_name'] : '',
                'description' => $q->fields['coupon_description'] !== null ? strip_tags($q->fields['coupon_description']) : '',
                'type' => $q->fields['coupon_type'],
                'amount' => (float)$q->fields['coupon_amount'],
            ];
            $q->MoveNext();
        }
        return $coupons;
    }

    /**
     * The currently-applied coupon (from $_SESSION['cc_id']) plus the
     * discount ot_coupon computes for it, and the cart subtotal.
     * Returns: ['coupon' => null|{code,name,description,discount,
     * discount_formatted,subtotal,subtotal_formatted,total,
     * total_formatted}, 'subtotal' => float, 'subtotal_formatted' => string]
     * When no coupon is applied, coupon is null and total == subtotal.
     */
    public function couponState(): array
    {
        global $db, $currencies;
        // Plain fallback if $currencies is ever unavailable (the pop-up
        // must never fatal on a formatting object).
        $fmt = function ($n) {
            $c = $GLOBALS['currencies'] ?? null;
            return (isset($c) && is_object($c) && method_exists($c, 'format'))
                ? $c->format($n) : '$' . number_format((float)$n, 2);
        };
        // Sum from the live cart contents (final_price x quantity per
        // line) — NEVER from $_SESSION['cart']->total: that value is
        // only as fresh as the last calculate() call, and in the AJAX
        // context it stayed stale (Dec 6 2026: the drawer showed
        // subtotal $167.15 but the coupon total was frozen at $70.80,
        // the value from an earlier cart). Summing get_products() is
        // always current.
        if (isset($_SESSION['cart']) && is_object($_SESSION['cart']) && method_exists($_SESSION['cart'], 'calculate')) {
            $_SESSION['cart']->calculate();
        }
        $subtotal = 0.0;
        if (isset($_SESSION['cart']) && is_object($_SESSION['cart']) && method_exists($_SESSION['cart'], 'get_products')) {
            $products = $_SESSION['cart']->get_products();
            if (is_array($products)) {
                foreach ($products as $p) {
                    $subtotal += (float)($p['final_price'] ?? 0) * (float)($p['quantity'] ?? 0);
                }
            }
        }
        $state = [
            'coupon' => null,
            'subtotal' => $subtotal,
            'subtotal_formatted' => $fmt($subtotal),
        ];
        if (empty($_SESSION['cc_id'])) {
            return $state;
        }
        $cc_id = (int)$_SESSION['cc_id'];
        $q = $db->Execute(
            "SELECT c.coupon_code, c.coupon_type, c.coupon_amount, cd.coupon_name, cd.coupon_description " .
            "FROM " . TABLE_COUPONS . " c " .
            "LEFT JOIN " . TABLE_COUPONS_DESCRIPTION . " cd ON cd.coupon_id = c.coupon_id AND cd.language_id = " . (isset($_SESSION['languages_id']) ? (int)$_SESSION['languages_id'] : 1) . " " .
            "WHERE c.coupon_id = " . $cc_id . " LIMIT 1"
        );
        if ($q->EOF || empty($q->fields['coupon_code'])) {
            // Stale session id (coupon deleted since) — clear it.
            unset($_SESSION['cc_id']);
            return $state;
        }
        $discount = $this->computeCouponDiscount();
        $discount = max(0.0, min($discount, $subtotal));
        $total = max(0.0, $subtotal - $discount);
        $state['coupon'] = [
            'code' => $q->fields['coupon_code'],
            'name' => $q->fields['coupon_name'] !== null ? $q->fields['coupon_name'] : '',
            'description' => $q->fields['coupon_description'] !== null ? strip_tags($q->fields['coupon_description']) : '',
            'discount' => $discount,
            'discount_formatted' => $fmt($discount),
            'subtotal' => $subtotal,
            'subtotal_formatted' => $fmt($subtotal),
            'total' => $total,
            'total_formatted' => $fmt($total),
        ];
        return $state;
    }

    /**
     * Instantiate ot_coupon with its language constants available.
     * Returns the module, or null when it cannot be loaded.
     */
    private function couponModule(): ?object
    {
        $this->ensureCouponLanguage();
        $file = DIR_WS_MODULES . 'order_total/ot_coupon.php';
        if (!file_exists($file)) {
            return null;
        }
        require_once $file;
        if (!class_exists('ot_coupon')) {
            return null;
        }
        $coupon = new ot_coupon();
        if (empty($coupon->code)) {
            return null;
        }
        return $coupon;
    }

    /**
     * The ot_coupon language constants (MODULE_ORDER_TOTAL_COUPON_*)
     * live in the module's lang file, which checkout loads through
     * the order-total class. The AJAX front controller does not, so
     * load them here when they are missing.
     */
    private function ensureCouponLanguage(): void
    {
        if (defined('MODULE_ORDER_TOTAL_COUPON_TITLE') && defined('MODULE_ORDER_TOTAL_COUPON_SORT_ORDER')) {
            return;
        }
        $lang = isset($_SESSION['language']) ? (string)$_SESSION['language'] : 'english';
        $file = DIR_WS_LANGUAGES . $lang . '/modules/order_total/lang.ot_coupon.php';
        if (!file_exists($file)) {
            return;
        }
        $defs = include $file;
        if (is_array($defs)) {
            foreach ($defs as $key => $value) {
                if (!defined($key)) {
                    define($key, $value);
                }
            }
        }
    }

    /**
     * The discount ot_coupon itself computes for the coupon in
     * $_SESSION['cc_id'], against a real order built from the
     * session cart. No parallel calculation: this is the same
     * calculate_deductions() checkout runs, with the same product
     * restrictions, percent/fixed/free-shipping types and minimums.
     * Shipping and tax are not chosen yet in the pop-up, so the
     * order total here is the cart product total — exactly the basis
     * the pop-up shows. Returns 0 when no coupon is applied.
     */
    private function computeCouponDiscount(): float
    {
        global $order;
        if (empty($_SESSION['cc_id'])) {
            return 0.0;
        }
        try {
            $coupon = $this->couponModule();
            if ($coupon === null) {
                return 0.0;
            }
            if (!class_exists('order')) {
                require_once DIR_WS_CLASSES . 'order.php';
            }
            // Build the order from the session cart (guest-safe: the
            // order class defaults missing customer/shipping data).
            $order = new order();
            $GLOBALS['order'] = $order;
            $deductions = $coupon->calculate_deductions();
            return (float)($deductions['total'] ?? 0);
        } catch (Throwable $e) {
            // Never break the pop-up (or checkout) on a discount
            // calculation failure: the coupon stays applied in the
            // session and checkout computes it there.
            return 0.0;
        }
    }
}
