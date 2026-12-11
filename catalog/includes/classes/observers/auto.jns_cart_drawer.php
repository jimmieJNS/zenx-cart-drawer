<?php
/** zenX Ajax Cart Drawer observer: injects the drawer markup at the end of
 *  the page body (NOTIFY_FOOTER_END) when the drawer is enabled.
 *  No template edit needed: the offcanvas lives here, the header cart link
 *  is wired by the drawer script, and listing Add to Cart buttons can opt
 *  in with data-jns-add-cart (see INSTRUCTIONS.md). Never on the POS
 *  register page. */
class zcObserverJnsCartDrawer extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_FOOTER_END']);
    }

    private function setting($key, $default = '')
    {
        return defined($key) ? constant($key) : $default;
    }

    private function e($s)
    {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }

    public function updateNotifyFooterEnd(&$class, $eventID, $paramsArray)
    {
        if ($this->setting('JNS_CARTDRAWER_ENABLED', '0') !== '1') {
            return;
        }
        $page = $_GET['main_page'] ?? 'index';
        if ($page === 'zxpos') {
            return;
        }
        $threshold = (float)$this->setting('JNS_CARTDRAWER_FREE_SHIP_THRESHOLD', '100');
        if ($threshold <= 0) {
            $threshold = 100.0;
        }
        $thresholdFmt = rtrim(rtrim(number_format($threshold, 2, '.', ''), '0'), '.');
        $note = trim((string)$this->setting('JNS_CARTDRAWER_FREE_SHIP_TEXT', ''));
        if ($note === '') {
            $note = 'Free shipping is for eligible items over $' . $thresholdFmt
                . '. Large or heavy items may not count toward the total — their shipping is calculated at checkout.';
        }
        $token = (string)($_SESSION['securityToken'] ?? '');
        $endpoint = HTTP_SERVER . DIR_WS_CATALOG . 'ajax.php?act=jnsCartDrawer';
        $checkoutUrl = zen_href_link(FILENAME_CHECKOUT_SHIPPING, '', 'SSL');
        $cartUrl = zen_href_link(FILENAME_SHOPPING_CART);
        echo '<!-- zenX Ajax Cart Drawer (Tools > Cart Drawer) -->' . "\n";
        echo '<div class="offcanvas offcanvas-end jns-cart-popup" tabindex="-1" id="jnsCartPopup"'
            . ' aria-labelledby="jnsCartPopupLabel" aria-live="polite"'
            . ' data-jns-cart-endpoint="' . $this->e($endpoint) . '"'
            . ' data-jns-security-token="' . $this->e($token) . '">' . "\n";
        echo '  <div class="offcanvas-header border-bottom">' . "\n";
        echo '    <h2 class="offcanvas-title h5" id="jnsCartPopupLabel">Your Cart</h2>' . "\n";
        echo '    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close cart"></button>' . "\n";
        echo '  </div>' . "\n";
        echo '  <div class="offcanvas-body jns-cart-layout">' . "\n";
        echo '    <aside id="jnsCartPopupAccessories" class="jns-cart-accessories d-none" aria-label="You may also need"></aside>' . "\n";
        echo '    <div class="jns-cart-main d-flex flex-column">' . "\n";
        echo '    <div id="jnsFreeShippingBanner" class="jns-free-shipping" role="status">' . "\n";
        echo '      <div id="jnsFreeShippingText" class="jns-free-shipping-text">FREE shipping on eligible orders over $' . $this->e($thresholdFmt) . '</div>' . "\n";
        echo '      <div class="progress jns-free-shipping-progress" role="progressbar" aria-label="Progress toward free shipping" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="jnsFreeShippingBarWrap">' . "\n";
        echo '        <div id="jnsFreeShippingBar" class="progress-bar" style="width:0%"></div>' . "\n";
        echo '      </div>' . "\n";
        echo '      <p class="small text-muted mb-0 mt-2">' . $this->e($note) . '</p>' . "\n";
        echo '    </div>' . "\n";
        echo '    <div id="jnsCartPopupMessage" class="alert alert-success d-none" role="status"></div>' . "\n";
        echo '    <div id="jnsCartPopupItems" class="flex-grow-1"></div>' . "\n";
        echo '    <div class="border-top pt-3 mt-3">' . "\n";
        echo '      <div class="mb-2">' . "\n";
        echo '        <button type="button" class="btn btn-outline-secondary btn-sm w-100 d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#jnsCartCouponBody" aria-expanded="false" aria-controls="jnsCartCouponBody">' . "\n";
        echo '          <span>Discount coupon</span>' . "\n";
        echo '          <span><span id="jnsCartCouponState" class="fw-semibold"></span> <span aria-hidden="true">&#9662;</span></span>' . "\n";
        echo '        </button>' . "\n";
        echo '        <div class="collapse mt-2" id="jnsCartCouponBody">' . "\n";
        echo '          <label class="form-label small mb-1" for="jnsCartCouponCode">Discount coupon</label>' . "\n";
        echo '          <div id="jnsCartCouponEntry">' . "\n";
        echo '            <div class="input-group input-group-sm mb-2">' . "\n";
        echo '              <input type="text" id="jnsCartCouponCode" class="form-control" placeholder="Enter coupon code" autocomplete="off" autocapitalize="characters">' . "\n";
        echo '              <button type="button" class="btn btn-primary" id="jnsCartCouponApply">Apply</button>' . "\n";
        echo '            </div>' . "\n";
        echo '            <select id="jnsCartCouponSelect" class="form-select form-select-sm d-none" aria-label="Choose a current promotion">' . "\n";
        echo '              <option value="">Or choose a current promotion&hellip;</option>' . "\n";
        echo '            </select>' . "\n";
        echo '          </div>' . "\n";
        echo '          <p id="jnsCartCouponError" class="small text-danger mb-1 d-none" role="alert"></p>' . "\n";
        echo '          <div id="jnsCartCouponApplied" class="d-none small">' . "\n";
        echo '            <span id="jnsCartCouponAppliedCode"></span>' . "\n";
        echo '            <button type="button" class="btn btn-link btn-sm p-0 ms-2" id="jnsCartCouponRemove">Remove</button>' . "\n";
        echo '          </div>' . "\n";
        echo '        </div>' . "\n";
        echo '      </div>' . "\n";
        echo '      <div class="mb-3">' . "\n";
        echo '        <button type="button" class="btn btn-outline-secondary btn-sm w-100 d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#jnsCartNotesBody" aria-expanded="false" aria-controls="jnsCartNotesBody">' . "\n";
        echo '          <span>Order instructions</span>' . "\n";
        echo '          <span><span id="jnsCartNotesState" class="fw-semibold small"></span> <span aria-hidden="true">&#9662;</span></span>' . "\n";
        echo '        </button>' . "\n";
        echo '        <div class="collapse mt-2" id="jnsCartNotesBody">' . "\n";
        echo '          <label class="form-label small mb-1" for="jnsCartNotesInput">Order instructions <span class="text-muted">(optional)</span></label>' . "\n";
        echo '          <textarea id="jnsCartNotesInput" class="form-control form-control-sm" rows="2" placeholder="Anything we should know? Delivery notes, gate codes, a good time to call&hellip;"></textarea>' . "\n";
        echo '          <p id="jnsCartNotesSaved" class="small text-success mb-0 d-none" aria-live="polite">Saved — it will show on your order.</p>' . "\n";
        echo '        </div>' . "\n";
        echo '      </div>' . "\n";
        echo '      <div id="jnsCartPopupDiscountRow" class="d-none d-flex justify-content-between mb-1">' . "\n";
        echo '        <span id="jnsCartPopupDiscountLabel">Discount</span><span id="jnsCartPopupDiscount"></span>' . "\n";
        echo '      </div>' . "\n";
        echo '      <div id="jnsCartPopupTotalRow" class="d-none d-flex justify-content-between fs-5 fw-bold mb-3">' . "\n";
        echo '        <span>Total</span><span id="jnsCartPopupTotal"></span>' . "\n";
        echo '      </div>' . "\n";
        echo '      <div class="d-flex justify-content-between fs-5 fw-bold mb-3">' . "\n";
        echo '        <span>Subtotal</span><span id="jnsCartPopupSubtotal">$0.00</span>' . "\n";
        echo '      </div>' . "\n";
        echo '      <div class="d-grid gap-2">' . "\n";
        echo '        <a id="jnsCartPopupCheckout" class="btn btn-primary btn-lg" href="' . $this->e($checkoutUrl) . '">Checkout</a>' . "\n";
        echo '        <a id="jnsCartPopupView" class="btn btn-outline-secondary" href="' . $this->e($cartUrl) . '">View Cart</a>' . "\n";
        echo '        <button type="button" class="btn btn-link" data-bs-dismiss="offcanvas">Continue Shopping</button>' . "\n";
        echo '      </div>' . "\n";
        echo '    </div>' . "\n";
        echo '    </div>' . "\n";
        echo '  </div>' . "\n";
        echo '</div>' . "\n";
        echo '<!-- /zenX Ajax Cart Drawer -->' . "\n";
    }
}
