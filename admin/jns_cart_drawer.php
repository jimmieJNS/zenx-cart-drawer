<?php
/** Tools > Cart Drawer settings. */
require 'includes/application_top.php';
global $db, $messageStack;

function jns_cartdrawer_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function jns_cartdrawer_current($key, $default = '') { return defined($key) ? constant($key) : $default; }
function jns_cartdrawer_save($key, $value) {
    global $db;
    $check = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
        . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
    if ($check->EOF) {
        $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
            . " (configuration_title, configuration_key, configuration_value, configuration_description,"
            . " configuration_group_id, sort_order, date_added) VALUES ('" . zen_db_input($key) . "', '"
            . zen_db_input($key) . "', '" . zen_db_input($value)
            . "', 'Managed on Tools > Cart Drawer.', 0, 10, NOW())");
    } else {
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '"
            . zen_db_input($value) . "' WHERE configuration_key = '" . zen_db_input($key) . "'");
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['securityToken'])
        || !hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)$_POST['securityToken'])) {
        $messageStack->add_session('Security token mismatch. Please try again.', 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_CARTDRAWER));
    }
    jns_cartdrawer_save('JNS_CARTDRAWER_ENABLED', !empty($_POST['enabled']) ? '1' : '0');
    $threshold = (float)($_POST['threshold'] ?? 100);
    jns_cartdrawer_save('JNS_CARTDRAWER_FREE_SHIP_THRESHOLD', $threshold > 0 ? (string)$threshold : '100');
    jns_cartdrawer_save('JNS_CARTDRAWER_PHONE', trim((string)($_POST['phone'] ?? '')));
    jns_cartdrawer_save('JNS_CARTDRAWER_FREE_SHIP_TEXT', trim((string)($_POST['free_ship_text'] ?? '')));
    $advMethod = (int)($_POST['advshipper_method'] ?? 0);
    jns_cartdrawer_save('JNS_CARTDRAWER_ADVSHIPPER_METHOD', $advMethod > 0 ? (string)$advMethod : '');
    $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
    $messageStack->add_session('Cart Drawer settings saved.', 'success');
    zen_redirect(zen_href_link(FILENAME_JNS_CARTDRAWER));
}

$enabled = jns_cartdrawer_current('JNS_CARTDRAWER_ENABLED', '0') === '1';
$threshold = jns_cartdrawer_current('JNS_CARTDRAWER_FREE_SHIP_THRESHOLD', '100');
$phone = jns_cartdrawer_current('JNS_CARTDRAWER_PHONE', '');
$freeShipText = jns_cartdrawer_current('JNS_CARTDRAWER_FREE_SHIP_TEXT', '');
$advMethod = jns_cartdrawer_current('JNS_CARTDRAWER_ADVSHIPPER_METHOD', '');
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>Cart Drawer</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
<h1>Cart Drawer</h1>
<p>Ajax add to cart with a slide-out cart drawer: shoppers add from a product
page without a page reload, and the drawer shows the cart, a free-shipping
progress bar, accessories, discount coupons and order instructions. The drawer
needs Bootstrap 5 on the storefront (for the offcanvas panel). No template
edit is needed — the drawer markup is injected automatically when enabled.</p>
<?php if (!$enabled) { ?>
<div class="alert alert-info">The cart drawer is currently turned off, so shoppers use the normal cart page.</div>
<?php } else { ?>
<div class="alert alert-success">The cart drawer is on.</div>
<?php } ?>
<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_CARTDRAWER); ?>">
<input type="hidden" name="securityToken" value="<?php echo jns_cartdrawer_e($_SESSION['securityToken'] ?? ''); ?>">
<div class="form-group">
<label><input type="checkbox" name="enabled" value="1"<?php echo $enabled ? ' checked' : ''; ?>>
 Enable the cart drawer on the storefront</label>
</div>
<div class="form-group">
<label for="threshold">Free-shipping threshold (order total that earns free shipping)</label>
<input type="number" class="form-control" id="threshold" name="threshold" min="1" step="0.01"
 value="<?php echo jns_cartdrawer_e($threshold); ?>" style="max-width:200px">
<p class="small text-muted">Which products count as eligible: always-free-shipping products, or — when you enter an Advanced Shipper method ID below — the products matching that method. Products that never ship free never count.</p>
</div>
<div class="form-group">
<label for="phone">Store phone (optional — shown in Call for Price messages in the drawer)</label>
<input type="text" class="form-control" id="phone" name="phone"
 value="<?php echo jns_cartdrawer_e($phone); ?>" placeholder="Your store phone (optional)" style="max-width:300px">
</div>
<div class="form-group">
<label for="free_ship_text">Free-shipping note (optional — blank uses the default text)</label>
<textarea class="form-control" id="free_ship_text" name="free_ship_text" rows="2" style="max-width:640px"><?php echo jns_cartdrawer_e($freeShipText); ?></textarea>
</div>
<div class="form-group">
<label for="advshipper_method">Advanced Shipper method ID for free-shipping eligibility (optional — blank = none)</label>
<input type="number" class="form-control" id="advshipper_method" name="advshipper_method" min="0" step="1"
 value="<?php echo jns_cartdrawer_e($advMethod); ?>" style="max-width:200px">
<p class="small text-muted">Only if you use Advanced Shipper: enter the numeric ID of its free-shipping
method, and products whose Shipping value matches that method's values count toward the bar.
Leave blank on stores without Advanced Shipper.</p>
</div>
<button type="submit" class="btn btn-primary">Save Cart Drawer Settings</button>
</form>
<p style="margin-top:16px">Listing-page Add to Cart buttons can open the drawer too: give a button
<code>data-jns-add-cart="PRODUCTS_ID"</code> and <code>data-jns-qty="1"</code> (see INSTRUCTIONS.md).
Product-page forms and the header cart link work with no template change.</p>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
