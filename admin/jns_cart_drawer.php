<?php
/** Tools > Cart Drawer settings. */
require 'includes/application_top.php';
global $db, $messageStack;

function jns_cartdrawer_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function jns_cartdrawer_current($key, $default = '') { return defined($key) ? constant($key) : $default; }
function jns_cartdrawer_save($key, $value) {
    global $db;
    $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '"
        . zen_db_input($value) . "' WHERE configuration_key = '" . zen_db_input($key) . "'");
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
    $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
    $messageStack->add_session('Cart Drawer settings saved.', 'success');
    zen_redirect(zen_href_link(FILENAME_JNS_CARTDRAWER));
}

$enabled = jns_cartdrawer_current('JNS_CARTDRAWER_ENABLED', '0') === '1';
$threshold = jns_cartdrawer_current('JNS_CARTDRAWER_FREE_SHIP_THRESHOLD', '100');
$phone = jns_cartdrawer_current('JNS_CARTDRAWER_PHONE', '');
$freeShipText = jns_cartdrawer_current('JNS_CARTDRAWER_FREE_SHIP_TEXT', '');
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
<p class="small text-muted">Which products count as eligible: always-free-shipping products, or — when
Advanced Shipper is installed — the products in its free-shipping method. Products that never ship free never count.</p>
</div>
<div class="form-group">
<label for="phone">Store phone (optional — shown in Call for Price messages in the drawer)</label>
<input type="text" class="form-control" id="phone" name="phone"
 value="<?php echo jns_cartdrawer_e($phone); ?>" placeholder="(727) 807-9516" style="max-width:300px">
</div>
<div class="form-group">
<label for="free_ship_text">Free-shipping note (optional — blank uses the default text)</label>
<textarea class="form-control" id="free_ship_text" name="free_ship_text" rows="2" style="max-width:640px"><?php echo jns_cartdrawer_e($freeShipText); ?></textarea>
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
