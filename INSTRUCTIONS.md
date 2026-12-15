# zenX Ajax Cart Drawer — Instructions

## What it does

The Ajax Cart Drawer lets shoppers add a product to the cart without a page
reload. After adding, the cart slides out from the side of the page as a
drawer (a Bootstrap 5 offcanvas panel) showing:

- Cart lines with pictures, quantities, prices and a remove button
- A free-shipping progress bar toward a threshold you set (default $100)
- An accessories panel ("You may also need") when cross-sell data exists
- A discount coupon box (uses Zen Cart's own coupon module, so the discount
  shown is the discount checkout applies)
- An order-instructions box (saved into the order comments checkout uses)

It never silently adds a product that needs attention: Call for Price
products, products that need options chosen, and products with file-upload
attributes are sent to the product page instead.

## Requirements

- Zen Cart **2.2.0, 2.2.1 or 2.2.2**
- PHP 8.1 or newer
- **Bootstrap 5 on the storefront** — the drawer is a Bootstrap offcanvas
  panel. It works with the zenX template and with any other Bootstrap 5
  template. It does not work on the old responsive_classic template (no
  Bootstrap 5 offcanvas there).
- Optional, all detected automatically and never required:
  - Advanced Shipper — when installed, free-shipping eligibility follows
    its free-shipping method; otherwise only always-free-shipping products
    count as eligible.
  - Cross-sell (`products_xsell` table) — fills the accessories panel.
  - A store `Shipping` products column — when present, availability reads
    "In Stock" / "Ships from Vendor" from it; otherwise quantity on hand
    decides.
  - MAP columns (`map_enabled` / `map_price`) — honoured in the accessories
    panel when present.

## Install

1. Copy the `JnsCartDrawer` folder into your store's `zc_plugins/` folder,
   so you have `zc_plugins/JnsCartDrawer/v1.0.0/manifest.php`.
2. In admin, go to **Modules > Plugin Manager**.
3. Find **zenX Ajax Cart Drawer** in the list and click **Install**, then
   confirm the install.
4. Go to **Tools > Cart Drawer** and check the settings (below). The drawer
   is enabled by default.
5. Open the storefront, add a product from a product page, and the drawer
   should slide out. Click the header cart link and it should open too.

No template edit is needed: the drawer markup is injected automatically,
the script and styles load from `template_default`, and the header cart link
is wired by the script.

## Settings (Tools > Cart Drawer)

| Setting | What it does |
|---|---|
| Enable the cart drawer | On/off for the whole drawer. When off, shoppers use the normal cart page and the drawer never renders. |
| Free-shipping threshold | Order total that earns free shipping (default 100). The progress bar counts eligible products only — see above. |
| Store phone (optional) | Shown in Call for Price messages inside the drawer. Leave blank to show no phone number. |
| Free-shipping note (optional) | The small text under the progress bar. Leave blank for the default text. |
| Advanced Shipper method ID (optional) | Only if you use Advanced Shipper: numeric ID of its free-shipping method; matching products count toward the bar. Blank = not used. |

## How it works on each page

- **Product pages:** the normal Add to Cart form is submitted by Ajax
  (attributes included). File-upload attributes fall back to a normal
  submit. After adding, the drawer opens.
- **Header cart link:** clicking it opens the drawer (and refreshes it) on
  any template; on the zenX template it uses the template's own cart button.
- **Listing / homepage buttons:** give a button `data-jns-add-cart="123"`
  (the product id) and optionally `data-jns-qty="2"` and clicking it adds
  that product by Ajax and opens the drawer. Without those attributes the
  button behaves as normal (full page load), which is safe — nothing breaks.
- **Cart page / checkout:** unchanged. The drawer is a view onto the same
  cart; everything it shows is computed from the live cart.

## Uninstall

1. In admin, go to **Modules > Plugin Manager**.
2. Find **zenX Ajax Cart Drawer** and click **Uninstall**, then confirm.
3. The plugin's settings are removed. No products, orders or customers are
   touched. Delete the `zc_plugins/JnsCartDrawer/` folder if you want it
   gone entirely.

## Troubleshooting

- **The drawer never opens:** check Tools > Cart Drawer that it is enabled,
  and that your template uses Bootstrap 5 (the drawer is an offcanvas
  panel). View the page source and search for `jnsCartPopup` — if it is
  not there, the observer is not running; check the plugin is installed in
  Plugin Manager.
- **Adding shows an error about the session:** your session expired — reload
  the page and try again. The drawer sends the session security token on
  every request, by design.
- **"That product is not available" / "Please choose your options":** the
  product is disabled, Call for Price, or needs options — the drawer sends
  shoppers to the product page for those, by design.
- **Free-shipping bar never moves:** only eligible products count. Check
  the threshold in Tools > Cart Drawer, and whether the product is
  always-free-shipping (or matching the Advanced Shipper method ID you set, if you
  use Advanced Shipper).
- **Accessories panel is empty:** it is filled from cross-sell
  (`products_xsell`). No cross-sell rows for that product means no panel.

## Version history

- v1.0.0 — initial release, December 11, 2026. Extracted from the zenX
  template's cart drawer and made standalone: own settings, optional
  Advanced Shipper / cross-sell / Shipping-column / MAP integrations,
  stock-template header wiring, no template edit needed.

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
