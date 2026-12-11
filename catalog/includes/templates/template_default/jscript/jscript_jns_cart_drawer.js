/* zenX Ajax Cart Drawer — storefront script (vanilla + Bootstrap 5 offcanvas).
   Loaded automatically from template_default. Requires Bootstrap 5 on the
   storefront (offcanvas) and the drawer markup the plugin observer injects. */
document.addEventListener('DOMContentLoaded', function () {
  /* ---- Ajax cart drawer (zenX Cart Drawer plugin) ----
     Modern replacement for Mobile Ajax Add To Cart Popup v1.1 (2019):
     vanilla fetch + Bootstrap 5 offcanvas, securityToken on every POST,
     DOM text nodes only (no innerHTML with product data, no eval).
     The drawer markup is injected by the plugin observer when the
     drawer is enabled, so the presence of #jnsCartPopup is the gate. */
  var cartPopupEl = document.getElementById('jnsCartPopup');
  if (cartPopupEl) {
    var endpoint = cartPopupEl.getAttribute('data-jns-cart-endpoint');
    var securityToken = cartPopupEl.getAttribute('data-jns-security-token') || '';
    var itemsEl = document.getElementById('jnsCartPopupItems');
    var accessoriesEl = document.getElementById('jnsCartPopupAccessories');
    var messageEl = document.getElementById('jnsCartPopupMessage');
    var subtotalEl = document.getElementById('jnsCartPopupSubtotal');
    /* Discount coupon + order instructions (ported from the old
     * test-site cart drawer). Elements live in the pop-up footer in
     * tpl_main_page.php; state comes from the cart state response. */
    var couponStateEl = document.getElementById('jnsCartCouponState');
    var couponEntryEl = document.getElementById('jnsCartCouponEntry');
    var couponInput = document.getElementById('jnsCartCouponCode');
    var couponApplyBtn = document.getElementById('jnsCartCouponApply');
    var couponSelect = document.getElementById('jnsCartCouponSelect');
    var couponError = document.getElementById('jnsCartCouponError');
    var couponAppliedEl = document.getElementById('jnsCartCouponApplied');
    var couponAppliedCode = document.getElementById('jnsCartCouponAppliedCode');
    var couponRemoveBtn = document.getElementById('jnsCartCouponRemove');
    var discountRow = document.getElementById('jnsCartPopupDiscountRow');
    var discountLabel = document.getElementById('jnsCartPopupDiscountLabel');
    var discountEl = document.getElementById('jnsCartPopupDiscount');
    var totalRow = document.getElementById('jnsCartPopupTotalRow');
    var totalEl = document.getElementById('jnsCartPopupTotal');
    var notesInput = document.getElementById('jnsCartNotesInput');
    var notesStateEl = document.getElementById('jnsCartNotesState');
    var notesSaved = document.getElementById('jnsCartNotesSaved');
    var notesTimer = null;
    var notesSavedTimer = null;
    var offcanvas = (typeof bootstrap !== 'undefined')
      ? bootstrap.Offcanvas.getOrCreateInstance(cartPopupEl) : null;

    /* Header "My Cart" reopens the pop-up instead of navigating away.
     * The link also carries data-bs-toggle="offcanvas" (Bootstrap's own
     * data API prevents the default on <a> toggles), so this handler is
     * belt-and-braces: it covers the case where Bootstrap's data API
     * hasn't bound yet, and refreshes state via show.bs.offcanvas. */
    document.addEventListener('click', function (e) {
      var opener = e.target.closest('[data-jns-cart-open]');
      if (!opener) return;
      e.preventDefault();
      if (offcanvas) offcanvas.show();
    });

    function el(tag, cls, text) {
      var node = document.createElement(tag);
      if (cls) node.className = cls;
      if (text != null) node.textContent = text;
      return node;
    }
    function safeUrl(url) {
      try {
        var u = new URL(url, window.location.origin);
        return u.origin === window.location.origin ? u.href : '#';
      } catch (e) { return '#'; }
    }
    function updateBadge(count) {
      var badge = document.getElementById('jnsCartCount');
      if (!badge) return;
      badge.firstChild.textContent = String(count);
      badge.classList.toggle('d-none', !(count > 0));
    }
    function showMessage(text, isError) {
      messageEl.textContent = text || '';
      messageEl.className = 'alert ' + (isError ? 'alert-warning' : 'alert-success')
        + (text ? '' : ' d-none');
    }
    function renderFreeShipping(fs, hasItems) {
      var banner = document.getElementById('jnsFreeShippingBanner');
      if (!banner || !fs) return;
      var text = document.getElementById('jnsFreeShippingText');
      var bar = document.getElementById('jnsFreeShippingBar');
      var wrap = document.getElementById('jnsFreeShippingBarWrap');
      banner.classList.toggle('jns-free-shipping--qualified', !!fs.qualified);
      if (fs.qualified) {
        text.textContent = "You've qualified for FREE shipping on eligible items!";
      } else if (fs.has_eligible) {
        text.textContent = "You're " + fs.remaining + ' away from FREE shipping on eligible tools & supplies';
      } else if (hasItems) {
        text.textContent = 'FREE shipping on eligible tools & supplies over ' + fs.threshold + ' — nothing in this cart counts toward it yet';
      } else {
        text.textContent = 'FREE shipping on eligible tools & supplies over ' + fs.threshold;
      }
      bar.style.width = (fs.percent || 0) + '%';
      wrap.setAttribute('aria-valuenow', String(fs.percent || 0));
    }
    function renderCoupon(data) {
      if (!couponStateEl) return;
      var coupon = data.coupon || null;
      couponStateEl.textContent = coupon ? coupon.code + ' applied' : '';
      if (couponError) couponError.classList.add('d-none');
      if (couponEntryEl) couponEntryEl.classList.toggle('d-none', !!coupon);
      if (couponAppliedEl) couponAppliedEl.classList.toggle('d-none', !coupon);
      if (couponAppliedCode) couponAppliedCode.textContent = coupon ? 'Coupon applied: ' + coupon.code : '';
      if (discountRow) discountRow.classList.toggle('d-none', !coupon);
      if (totalRow) totalRow.classList.toggle('d-none', !coupon);
      if (coupon) {
        if (discountLabel) discountLabel.textContent = 'Discount (' + coupon.code + ')';
        if (discountEl) discountEl.textContent = '−' + coupon.discount_formatted;
        if (totalEl) totalEl.textContent = coupon.total_formatted;
      }
      /* Active-promotions dropdown: only when a promo is live. */
      if (couponSelect) {
        var list = Array.isArray(data.active_coupons) ? data.active_coupons : [];
        while (couponSelect.options.length > 1) couponSelect.remove(1);
        list.forEach(function (c) {
          var opt = document.createElement('option');
          opt.value = c.code;
          opt.textContent = c.code + (c.name ? ' — ' + c.name : '');
          if (c.description) opt.title = c.description;
          couponSelect.appendChild(opt);
        });
        couponSelect.classList.toggle('d-none', list.length === 0);
        if (list.length === 0) couponSelect.value = '';
      }
    }
    function renderNotes(data) {
      if (!notesInput) return;
      var comments = data.comments || '';
      /* Never clobber text the customer is typing or has typed but
       * not yet saved. */
      if (document.activeElement !== notesInput && notesInput.getAttribute('data-dirty') !== '1') {
        notesInput.value = comments;
      }
      if (notesStateEl) {
        var t = comments.trim();
        notesStateEl.textContent = t ? 'Added: ' + (t.length > 28 ? t.slice(0, 28) + '…' : t) : '';
      }
    }
    function render(data) {
      updateBadge(data.count || 0);
      renderFreeShipping(data.free_shipping, (data.items || []).length > 0);
      subtotalEl.textContent = data.subtotal || '$0.00';
      renderCoupon(data);
      renderNotes(data);
      if (data.cart_url) document.getElementById('jnsCartPopupView').href = safeUrl(data.cart_url);
      if (data.checkout_url) document.getElementById('jnsCartPopupCheckout').href = safeUrl(data.checkout_url);
      itemsEl.textContent = '';
      if (!data.items || !data.items.length) {
        itemsEl.appendChild(el('p', 'text-muted', 'Your cart is empty.'));
      }
      (data.items || []).forEach(function (item) {
        var row = el('div', 'd-flex gap-3 py-3 border-bottom jns-cart-popup-item');
        if (item.image) {
          var img = el('img', 'jns-cart-popup-img');
          img.src = safeUrl(item.image); img.alt = ''; img.loading = 'lazy';
          row.appendChild(img);
        }
        var body = el('div', 'flex-grow-1');
        var link = el('a', 'fw-semibold text-decoration-none', item.name);
        link.href = safeUrl(item.url);
        body.appendChild(link);
        if (item.model) body.appendChild(el('div', 'small text-muted', item.model));
        body.appendChild(el('div', 'small',
          'Qty ' + item.qty_display + ' × ' + item.unit_price));
        /* Per-item shipping labels (ported from the old test-site drawer):
         * availability — In Stock (on the shelf) vs Ships from Vendor
         * (Jimmie drop-ships it, never "Out of Stock") — plus whether
         * this line ships free / counts toward the $100 free-shipping
         * threshold or doesn't. Eligible lines show "Ships FREE" once
         * the cart itself qualifies. */
        var flags = el('div', 'd-flex flex-wrap gap-1 mt-1 jns-cart-item-flags');
        flags.appendChild(el('span', 'badge ' + (item.availability === 'in_stock' ? 'bg-success' : 'bg-secondary'),
          item.availability === 'in_stock' ? 'In Stock' : 'Ships from Vendor'));
        var fsQualified = !!(data.free_shipping && data.free_shipping.qualified);
        var shipLabel;
        var shipCls;
        if (item.always_free || (item.free_eligible && fsQualified)) {
          shipLabel = 'Ships FREE';
          shipCls = 'bg-success';
        } else if (item.free_eligible) {
          shipLabel = 'Counts toward FREE shipping';
          shipCls = 'bg-primary-subtle text-primary-emphasis border';
        } else {
          shipLabel = 'Does not ship FREE';
          shipCls = 'bg-light text-muted border';
        }
        flags.appendChild(el('span', 'badge ' + shipCls, shipLabel));
        body.appendChild(flags);
        var remove = el('button', 'btn btn-link btn-sm p-0 text-danger', 'Remove');
        remove.type = 'button';
        remove.setAttribute('aria-label', 'Remove ' + item.name + ' from cart');
        remove.addEventListener('click', function () {
          var fd = new FormData();
          fd.append('uprid', item.uprid);
          post('remove', fd, remove);
        });
        body.appendChild(remove);
        row.appendChild(body);
        row.appendChild(el('div', 'fw-bold', item.line_total));
        itemsEl.appendChild(row);
      });
      // Responses without an accessories list (older endpoint) keep the
      // current panel instead of blanking it.
      if (!Array.isArray(data.accessories)) return;
      accessoriesEl.textContent = '';
      var hasAccessories = data.accessories.length > 0;
      cartPopupEl.classList.toggle('jns-cart-has-accessories', hasAccessories);
      accessoriesEl.classList.toggle('d-none', !hasAccessories);
      if (hasAccessories) {
        accessoriesEl.appendChild(el('h3', 'h6 fw-bold mb-3', 'You may also need'));
        data.accessories.forEach(function (acc) {
          var row = el('div', 'jns-cart-accessory-card d-flex align-items-center gap-3');
          if (acc.image) {
            var img = el('img', 'jns-cart-popup-img jns-cart-popup-img--sm');
            img.src = safeUrl(acc.image); img.alt = ''; img.loading = 'lazy';
            row.appendChild(img);
          }
          var body = el('div', 'flex-grow-1');
          var link = el('a', 'small fw-semibold text-decoration-none', acc.name);
          link.href = safeUrl(acc.url);
          body.appendChild(link);
          body.appendChild(el('div', 'small text-muted', acc.price));
          row.appendChild(body);
          var add = el('button', 'btn btn-primary btn-sm', 'Add');
          add.type = 'button';
          add.setAttribute('aria-label', 'Add ' + acc.name + ' to cart');
          add.addEventListener('click', function () {
            var fd = new FormData();
            fd.append('products_id', acc.products_id);
            fd.append('cart_quantity', acc.qty || 1);
            post('add', fd, add);
          });
          row.appendChild(add);
          accessoriesEl.appendChild(row);
        });
      }
    }
    function post(method, formData, button, opts) {
      opts = opts || {};
      formData.append('securityToken', securityToken);
      var original = button ? button.textContent : '';
      if (button) { button.disabled = true; button.textContent = 'Working…'; }
      return fetch(endpoint + '&method=' + method, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
      }).then(function (resp) {
        return resp.json();
      }).then(function (data) {
        if (opts.quiet) return data;
        if (data && data.ok) {
          render(data);
          showMessage(data.notice || data.message || 'Added to cart', !!data.notice);
          if (offcanvas) offcanvas.show();
        } else if (data && data.error === 'needs_options' && data.product_url) {
          window.location.href = safeUrl(data.product_url);
        } else {
          if (data && data.items) render(data);
          /* Coupon failures are shown inline under the coupon field,
           * not in the pop-up banner. */
          if (!data || data.error !== 'coupon') {
            showMessage((data && data.message) || 'Could not add that product. Call ' + (document.body.dataset.storePhone || 'the store') + '.', true);
          }
          if (offcanvas) offcanvas.show();
        }
        return data;
      }).catch(function () {
        if (!opts.quiet) {
          showMessage('Connection problem — your cart was not changed. Please try again or call ' + (document.body.dataset.storePhone || 'the store') + '.', true);
          if (offcanvas) offcanvas.show();
        }
      }).finally(function () {
        if (button) { button.disabled = false; button.textContent = original; }
      });
    }
    /* ---- Discount coupon ---- */
    function showCouponError(msg) {
      if (!couponError) return;
      couponError.textContent = msg || '';
      couponError.classList.toggle('d-none', !msg);
    }
    function applyCouponCode(code) {
      if (!code) { showCouponError('Please enter a coupon code.'); return; }
      var fd = new FormData();
      fd.append('code', code);
      post('applyCoupon', fd, couponApplyBtn).then(function (data) {
        if (data && !data.ok && data.error === 'coupon') showCouponError(data.message);
      });
    }
    if (couponApplyBtn) {
      couponApplyBtn.addEventListener('click', function () {
        applyCouponCode(couponInput ? couponInput.value.trim() : '');
      });
    }
    if (couponInput) {
      couponInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); applyCouponCode(couponInput.value.trim()); }
      });
    }
    if (couponSelect) {
      couponSelect.addEventListener('change', function () {
        if (couponSelect.value && couponInput) {
          couponInput.value = couponSelect.value;
          applyCouponCode(couponSelect.value);
        }
      });
    }
    if (couponRemoveBtn) {
      couponRemoveBtn.addEventListener('click', function () {
        post('removeCoupon', new FormData(), couponRemoveBtn);
      });
    }
    /* ---- Order instructions: debounced quiet save, never re-renders
     * the pop-up while the customer is typing. ---- */
    function saveNotes() {
      if (!notesInput) return;
      var fd = new FormData();
      fd.append('comments', notesInput.value);
      post('saveComments', fd, null, { quiet: true }).then(function (data) {
        if (data && data.ok) {
          notesInput.setAttribute('data-dirty', '');
          if (notesSaved) {
            notesSaved.classList.remove('d-none');
            window.clearTimeout(notesSavedTimer);
            notesSavedTimer = window.setTimeout(function () { notesSaved.classList.add('d-none'); }, 2500);
          }
          if (notesStateEl) {
            var t = notesInput.value.trim();
            notesStateEl.textContent = t ? 'Added: ' + (t.length > 28 ? t.slice(0, 28) + '…' : t) : '';
          }
        }
      });
    }
    if (notesInput) {
      notesInput.addEventListener('input', function () {
        notesInput.setAttribute('data-dirty', '1');
        if (notesSaved) notesSaved.classList.add('d-none');
        window.clearTimeout(notesTimer);
        notesTimer = window.setTimeout(saveNotes, 600);
      });
      notesInput.addEventListener('blur', function () {
        window.clearTimeout(notesTimer);
        saveNotes();
      });
    }
    /* Refresh the pop-up (items, coupon, notes) whenever it is opened,
     * so it is never stale after a cart-page change. */
    if (cartPopupEl && typeof bootstrap !== 'undefined') {
      cartPopupEl.addEventListener('show.bs.offcanvas', function () {
        post('state', new FormData(), null, { quiet: true }).then(function (data) {
          if (data && data.ok) render(data);
        });
      });
    }
    /* Listing / homepage / accessory Add to Cart buttons. */
    document.addEventListener('click', function (e) {
      var button = e.target.closest('[data-jns-add-cart]');
      if (!button) return;
      e.preventDefault();
      var fd = new FormData();
      fd.append('products_id', button.getAttribute('data-jns-add-cart'));
      fd.append('cart_quantity', button.getAttribute('data-jns-qty') || '1');
      post('add', fd, button);
    });
    /* Stock templates: wire the header cart link to open the drawer.
     * (Templates that already mark their cart link with
     * data-jns-cart-open are handled by the click handler above.) */
    document.querySelectorAll('a[href*="main_page=shopping_cart"]').forEach(function (link) {
      if (link.hasAttribute('data-jns-cart-open')) return;
      link.addEventListener('click', function (e) {
        e.preventDefault();
        post('state', new FormData(), null, { quiet: true }).then(function (data) {
          if (data && data.ok) render(data);
        });
        if (offcanvas) offcanvas.show();
      });
    });
    /* Product page form (attributes included). File uploads use normal submit. */
    var addForm = document.getElementById('addToCartForm');
    if (addForm) {
      addForm.addEventListener('submit', function (e) {
        if (addForm.querySelector('input[type="file"]')) return;
        e.preventDefault();
        var button = addForm.querySelector('[type="submit"]');
        post('add', new FormData(addForm), button);
      });
    }
  }
});
