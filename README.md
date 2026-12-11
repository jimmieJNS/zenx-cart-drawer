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

See [INSTRUCTIONS.md](INSTRUCTIONS.md). Install through Tools > Plugin
Manager, then configure it in Tools > Cart Drawer.

## License

Licensed under the GNU General Public License v2.0 (same licence as Zen Cart) — see [LICENSE](LICENSE).
