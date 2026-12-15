# zenX Ajax Cart Drawer

Ajax add to cart with a slide-out cart drawer for Zen Cart 2.2.2 (Bootstrap 5).

Shoppers add a product from its page without a page reload, and the cart slides
out from the side: cart lines with pictures and quantities, a free-shipping
progress bar, an accessories ("You may also need") panel, discount coupons,
and order instructions — all without leaving the page.

## What it does

- **Ajax add / remove / cart state** through Zen Cart's own `ajax.php` front
  controller (`act=jnsCartDrawer`), with the session security token on every
  POST. Call for Price products and products that need options are never
  silently added — shoppers are sent to the product page instead.
- **Free-shipping progress bar** toward a threshold you set (default $100).
  Which products count: always-free-shipping products, or — when Advanced
  Shipper is installed — the products in its free-shipping method. Products
  flagged never-free-shipping never count.
- **Accessories panel** filled from cross-sell (`products_xsell`) when that
  table exists; empty otherwise.
- **Discount coupons** use Zen Cart's own `ot_coupon` validation and
  discount calculation — the amount the drawer shows is the amount checkout
  applies. Order instructions save into the session comments checkout uses.
- **No template edit needed.** The drawer markup is injected by an observer,
  the script and styles load from `template_default`, and the header cart
  link is wired by the script. Listing-page Add to Cart buttons can opt in
  with `data-jns-add-cart` (see INSTRUCTIONS.md).

## Requirements

- Zen Cart 2.2.0–2.2.2, PHP 8.1+.
- Bootstrap 5 on the storefront (the drawer is a Bootstrap offcanvas).
- Optional: Advanced Shipper, cross-sell (`products_xsell`), a store
  `Shipping` products column — all detected, none required.

## Install

See [INSTRUCTIONS.md](INSTRUCTIONS.md). Install through Modules > Plugin
Manager, then configure it in Tools > Cart Drawer.

## License

GPL-2.0 (same licence as Zen Cart).

---

## Install

1. Back up your store files and database, and test on a copy of your store
   first if you can.
2. Unzip the download and copy the plugin folder so the store contains
   `zc_plugins/JnsCartDrawer/v1.0.0/manifest.php` (that is, upload the `JnsCartDrawer`
   folder into `zc_plugins/`, keeping the `v1.0.0` version folder inside it).
   Do not rename the `JnsCartDrawer` folder and do not copy the files loose into
   the store root. No core files are edited.
3. In Zen Cart admin go to **Modules > Plugin Manager**, find the plugin,
   and click **Install**.
4. Configure it under **Tools > Cart Drawer** (enabled by default;
   free-shipping threshold default 100; store phone blank by default).
   The storefront template must use Bootstrap 5 (offcanvas drawer).

## Upgrade

Back up first. Replace `zc_plugins/JnsCartDrawer/v1.0.0/` with the new
package contents (or add the newer version folder) and run the Plugin
Manager upgrade/install as prompted. Existing `JNS_CARTDRAWER_*` settings
are kept; only missing settings/pages are added.

## Uninstall

In **Modules > Plugin Manager**, uninstall **zenX Ajax Cart Drawer**.
That removes the **Tools > Cart Drawer** admin page, the
`JNS_CARTDRAWER_*` configuration keys, and the plugin's hidden
configuration group. Shoppers then use the normal cart page.

## Data retained / purge (complete removal)

Retained on uninstall: nothing in the database — no plugin tables are
created and no products, orders, or customers are touched. Ordinary
session data the drawer used (cart contents, applied coupon, order
instructions/comments) is core Zen Cart session data and simply expires
with the session. Optional integrations are read-only and detected, never
required: Advanced Shipper's
`advshipper_method_custom_product_field_values` table (only when you set
an Advanced Shipper method ID in Tools > Cart Drawer; blank = not used),
cross-sell `products_xsell`, and optional `Shipping` /
`ships_from_vendor` / `map_enabled` / `map_price` product columns — all
honoured with your `DB_PREFIX` when present, ignored when absent.

To purge completely after uninstalling, delete the
`zc_plugins/JnsCartDrawer/` folder. If any settings remain (for example
after a partial uninstall), run the SQL below, replacing `PREFIX_` with
your Zen Cart `DB_PREFIX` (often blank):

```sql
DELETE FROM PREFIX_configuration WHERE configuration_key LIKE 'JNS_CARTDRAWER_%';
DELETE FROM PREFIX_configuration_group
 WHERE configuration_group_title = 'zenX Cart Drawer';
DELETE FROM PREFIX_admin_pages_to_profiles WHERE page_key = 'toolsJnsCartDrawer';
```

## External services

**None.** The plugin makes no external service calls. Add-to-cart,
coupons, and cart state all run through your own store's `ajax.php`
endpoint and core Zen Cart code.
