# Store

## What is sold

Physical goods, digital goods and courses (owner, 2026-12-27). The shop holds physical goods and downloads. Courses
and programs are not listed in the shop: they have their own pages, sign-up and approval ([LMS.md](LMS.md)) and use the
same payment behind them. Orders (item 92) are built so a payment for a course is recorded with the others.

## Existing packages (checked 2026-12-27)

Versions and requirements were read from Packagist and GitHub. Lunar and Vanilo were resolved against this project's
`composer.json` with a dry run (PHP 8.4 assumed); Aimeos did not resolve. **None was installed or tried**, so what follows
says what each one is made of, not how well it works.

| Package | Latest stable | Needs | Admin | Tested on | What it would add |
|---|---|---|---|---|---|
| [Lunar core](https://github.com/lunarphp/lunar) | 1.5.1 (2.0 in beta, PHP 8.4) | PHP 8.3, Laravel 12 or 13 | Filament, in a separate package we would leave out | SQLite (its tests) | 15 packages, its own products, carts, orders, discounts and customers |
| [Vanilo](https://github.com/vanilophp/framework) | 6.1.0 | **PHP 8.4**, Laravel 12.69+ or 13 | Optional, separate | SQLite, MySQL, PostgreSQL | 21 packages; smaller set of parts, its own customers and users modules |
| [Aimeos](https://github.com/aimeos/aimeos-laravel) | 2026.10.2 | Laravel 10 to 13 | Its own (Vue) | not checked | A whole shop system. **Does not install here**: it needs a PDF library version that Composer blocks for security advisories |
| [Bagisto](https://github.com/bagisto/bagisto) | 2.5.3 | PHP 8.4, Laravel 13 | Its own (Vue) | not checked | A complete application, not a package to add to one |
| [Shopper](https://github.com/shopperlabs/shopper) | 2.12.4 | PHP 8.3 | Filament | not checked | Filament is required, which the owner ruled out |

All are MIT licensed.

## What our store has to do that they do not know about

- Prices and product words in the site's languages, through the Translations screen and machine translation we have.
- "For everyone" or "for registered users only", using member levels.
- A shared catalogue copied to connected sites, each with its own price and discount codes.
- Pictures and files from our media library, including private files for things that are bought.
- Admin screens in React, inside the one menu. No package gives us these.
- Later: courses, programs paid in instalments and a video subscription, sold through the same checkout.
- Runs on ordinary shared hosting, updates itself from one zip, PHP 8.3 and newer.

## Recommendation: build our own

The packages' largest piece of work already done is data and money rules: variants, carts, taxes, discounts. Their admin screens
are unusable to us (Filament) or bring a second front end. We would still write every screen, then bridge their products,
customers, media and translations to ours, and follow their upgrades inside our one-zip update.

Our own store is a smaller set of tables that fits what is built: PayPal, media, translations, member levels, connected sites
and notices. Money is kept as whole cents. The cost is that taxes, discounts and shipping rules are ours to write and test.

If a package is preferred: **Lunar core** is the one to take. It runs on our PHP floor, is active, and is separate from its admin.

**Decided (owner, 2026-12-27): build our own.**

## Built so far

- Products (item 90): title, address, category, summary, description, price and earlier price, stock code and stock, choices
  such as sizes with their own price and stock, main and further pictures, a shipped item or a downloadable file, published
  or not, and wording in other languages. Prices are whole cents in one currency for the site (Settings, Store).
- The shop is at `/shop`, a product at `/shop/{address}`; both layouts are templates. Add `/shop` to a menu to link it.
- Each product says who can buy it (item 91): everyone, anyone signed in, or a member level and higher. Others do not
  see it in the shop or in search, and its address asks a visitor to sign in.
- Cart (`/cart`, a page), checkout and the order page (items 92 to 95). A guest may buy. The buyer gets a private link to
  the order by email, with download links once paid. Payment is PayPal, with the keys under Settings, Payments.
- Shipping: flat prices by way of sending and country, with a charge per further item and free above an amount.
- Staff see Store, Orders: mark as sent with a tracking number (which can be corrected, and the buyer is told),
  cancel (stock not yet sent goes back; the buyer and staff are told; refunds are made in PayPal), search by order
  number, and ask PayPal where the money is.
- A payment whose answer was lost is looked into before the buyer can pay again. Lost, held and refunded payments
  are also checked every few minutes as people visit, so no scheduled task is needed on the host.
- A file that is for sale, or has been bought, cannot be deleted.
- USPS cannot be set up in a way that leaves a buyer with no way to send: it needs US dollars, and with no way of
  sending of your own, every physical product on sale needs a weight.
- Sales tax (item 96): rates written under Settings, Store by country, state and start of postal code; the closest fits.
  Products can be marked not taxable, and shipping may be taxed. Filing and deciding where to collect are the owner's.
- USPS (item 97): domestic prices from the developer portal's Domestic Prices API, for the services chosen, by the weight
  of the items plus packing in one box. Keys are the owner's. **Not yet tried against USPS**: the request follows their
  published example, and the values for Ground Advantage, Priority and Media Mail are to be confirmed with real keys
  (Settings, Store, "Ask USPS for a test price").
- Pirate Ship (item 98): Store, Orders downloads paid unsent orders as a spreadsheet; tracking numbers are pasted back
  as "order, tracking" or as a spreadsheet with those headings. Not yet tried in Pirate Ship itself.
- Shared catalogue (item 99): Store, Products sends one product or all published ones to connected sites that allow
  this one to send. A copy arrives unpublished, with pictures, choices and the downloadable file. Sending again updates
  it; its stock, publishing and any price changed there stay. Each site takes its own orders and ships them. Taking a
  product off sale here, or deleting it, takes the copies off sale. Sending is by hand.
- Own prices and discount codes (item 100): a price changed on a copy stays, with one press to take the main site's
  again. Store, Discount codes: percent or amount off, some or all products, smallest order, number of uses, last day.
  A code is given in the cart, comes off goods (not sending or tax), and is counted when the order is paid. Not yet tried between two live sites.
- Pirate Ship connected (item 101): the site answers `/wp-json/wc/v1` to `v3` (orders, one order, status, notes) and
  `/wc-auth/v1/authorize`, as WooCommerce's published REST API does. Only the owner can allow it, only addresses at
  pirateship.com are given keys, and keys can be made by hand and removed in Settings, Store. Recent requests are listed
  there, because Pirate Ship does not publish what it asks for. **Not yet connected to a real Pirate Ship account.**
  A firewall or bot blocker must let "Pirate Ship WooCommerce Integration" through.
- My account (`/account`, item 102) lists a signed-in buyer's downloads and orders, including those placed as a guest with
  the same email, and is one press from the header. Refunds from here: administrators, from the order screen.
