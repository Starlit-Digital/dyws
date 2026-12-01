# dyws

**Do You Want Something?** A reusable business service platform for ordering and appointments on a business’s own website.

**Release: [1.0.0](VERSION)** · [Historical release downloads](https://github.com/Starlit-Digital/dyws/releases) · [Release notes](CHANGELOG.md) · [Installation guide](INSTALL.md) · [Hosted diner example](https://dyws.ca/)

## DYWS Free and Pro

**DYWS Free** is the base framework in this repository. Starlit’s original framework code is free and open source under the [MIT License](LICENSE). Bundled third party components keep their own terms and notices. The MIT license does not grant rights to Starlit trademarks or separately distributed proprietary plugins.

Free includes the catalog, cart, pickup, delivery, booking, manager dashboard and driver tools. **DYWS Pro** is the separate commercial plugin package for cart recommendations, loyalty rewards, reorder reminders, sales analytics and order maps. It costs $1,000 CAD once, plus applicable GST/HST and other taxes. The purchase is a complete source code ZIP file of all Pro features, with a lifetime license for future updates. All future Pro releases are included for the life of the product. See the [DYWS Pro purchase page and license](https://sltd.ca/dyws/purchase/). Hosting, setup and third party accounts are separate.


Customers can order products or services for pickup or delivery, or book an appointment directly on a business website. Businesses choose the Catalog, Pickup, Delivery and Appointment Booking plugins they need. Starlit Diner is the fictional restaurant example; the catalog supports general products and services sold in whole units.

DYWS belongs in Starlight Digital's **Business Related**. [Starlit SiteCraft](https://sltd.ca/pricing/) uses its ordering, fulfillment and appointment capabilities when a client website needs them, alongside the shared template library, Starlit assets and accessibility preferences. A static template or contact form alone is not a DYWS integration. See [the product direction](docs/product-notes.md).

This is a development preview. Orders and delivery workflows work against persistent storage, but the included payment ledger is a demonstration. DYWS supports payment plugins; Stripe is available through a separately installed plugin and is not included in the public framework or install kit. Native mobile apps and production dispatch operations are not shipped. The repository contains the complete public framework source; deployment credentials and business records stay outside Git.

![Starlit Diner example storefront](docs/screenshots/customer-storefront.jpg)

## Business service plugins

Catalog, Pickup and Delivery are independent bundled plugins. Appointment Booking is a separate bundled plugin that begins inactive. Businesses can enable the capabilities they need and keep their customer experience on their own website. Booking includes service durations, shared staff or room resources, availability, appointment management and token based customer cancellation. See [business plugin contracts and booking setup](docs/business-capability-plugins.md).

The [demo gallery](https://dyws.ca/demos/) includes twenty fictional businesses. Five newer examples demonstrate pickup ordering and five demonstrate appointments. Demo payments, deliveries and appointments are fictional. Booking notifications and calendar synchronization are not included.

## Current checkout

Checkout uses one Address field with address autocomplete, an optional Unit field and phone formatting while typing. Selected addresses include city, province and postal code. The review uses two line addresses and an inline countdown between Back and Place order. Click the countdown to pause or resume from the remaining seconds. The control shows a play symbol while paused. Customer details stay in page memory across Back navigation and dialog close and reopen, until the order completes or the page reloads. All stages share divider free spacing and the available viewport height. Leaving the page pauses it until deliberately resumed. Canadian locality names are cached from the Statistics Canada National Address Register.

![Current order review](docs/screenshots/review-layout-20261024/paused-review.png)

## Compact ordering controls

Cart, checkout and review omit the repeated order heading. Native labels remain
visible in the field borders, including filled fields and address suggestions.
The controls use Checkout, Review and Place order. Pickup uses concise labels,
with scheduling errors shown when needed. The 30 minute minimum and automatic
review countdown are unchanged. The default text size is 17px, including the
diner display control and shared DYWS surfaces. Saved larger sizes remain valid.

## Optional tips

Checkout offers an Add tip button near the total. Selecting it replaces the button
with a whole dollar input and mobile numeric keypad. The trashcan removes the tip
and restores the button. The review, receipt and order
details show the tip separately. Drivers see daily, weekly, monthly, yearly and
all time earnings in My profile, including refunds and recent deliveries.
Managers see per order tips, driver totals and separate report and export metrics.
All payment connectors can prepare the saved tip inclusive total; the six
connector foundations still require their complete checkout integration. The
separate Stripe plugin includes the tip in Checkout and refund reconciliation.
See [tip API and earnings definitions](docs/api.md#optional-tips-october-27-2026).

## Customer accounts and driver preferences

Stores can enable email magic link sign in. A customer's first verified sign in
creates an account automatically, with no password. Signed in orders appear in
order history, and existing guest orders can be added using their private tracking
link. Receipt history remains available after tracking expires.

Delivery orders receive permanent DYWS address IDs, including the apartment or
unit. Verified account orders link the customer and destination within the store.
The private address history API exposes those associations across sign ins and
devices. Device saved addresses remain separate, editable bookmarks. Changing or
forgetting one does not rewrite previous orders or remove a driver block.

After a completed delivery, customers can report the driver, block them from
future deliveries at that store and remove the block later. Blocks cover all
addresses on the customer account. Staff see the reason a driver cannot be
selected. The server enforces blocks during assignment, delivery run creation and
departure, including assignments made before a block was added. Reports are
visible to the store, with no report text exposed to drivers.

[API contracts](docs/api.md#customer-accounts-and-driver-reports-october-27-2026)
and [email setup](docs/deployment.md#customer-accounts-and-email) describe the
integration. A configured sender and working host mail transport are required.
Customer accounts stay disabled in the shared public demos. Guest checkout and
remembered device details remain available independently.

## Remembered guest details

Customers can choose **Remember my details on this device** without creating an account. Checkout offers Home, Work and custom address labels, an optional default address, individual removal and **Forget my details**. A new successful order renews a 180 day expiry for both the access cookie and private saved details. Browsing and retries of an existing order do not extend it. Customer contact details never go into browser storage.

[Terms and Conditions](public_html/terms/page.php) explains the feature and provides another removal control. Checkout and the storefront footer link to it. [The API contract](docs/api.md#remembered-guest-details) and [deployment notes](docs/deployment.md#remembered-guest-details) cover integration and cleanup.

## Install or run

The Git repository is the complete project: application source, bundled plugins, assets, examples, tests, build scripts and documentation. Clone it to develop or deploy dyws. Composer installs the locked PHP dependencies; the website does not need a ZIP or a frontend build.

For a merchant installation, clone the repository and run `composer install --no-dev`, then serve **only `public_html/`** over HTTPS. Keep all other directories outside the web root. Open `/setup/`, supply the private setup key, choose your administrator password and catalog, and finish installation. Setup removes itself and locks out repeat installation.

A kit ZIP built from the current source is a convenience for uploading to hosting without Composer. It contains the public framework and its dependencies, excluding Stripe. Earlier GitHub release downloads predate this separation and may include the historical sandbox plugin. Use the current source or build a current kit; preserved historical downloads are not the current distribution.

Requirements: PHP 8.1 or newer, PDO SQLite for default setup, OpenSSL, curl, mbstring, and a writable private storage directory. See [INSTALL.md](INSTALL.md) for shared hosting, permissions, upgrades, and recovery precautions.

For a local developer demo:

```sh
git clone git@github.com:Starlit-Digital/dyws.git
cd dyws
composer install --no-dev
npm run setup
npm run serve
```

Open `http://127.0.0.1:8097/`. The CLI creates a disposable demo driver and generated credentials in ignored `var/LOCAL-ACCESS.txt`. Browser installation creates no default password or driver account. Node.js and Python 3 run tests and packaging tools; Node.js is unnecessary for ordinary PHP hosting. The optional WebSocket relay requires Node.js 22 or newer on a separate compatible server.

## Payment connectors

The public framework and fictional Starlit Diner are independent of Starlit managed website services. Developers can extend the framework with their own plugins. Starlit may install its private additions for managed customers under separate agreements; those additions, support and service terms are not included with this example kit.

Separate optional [payment connector plugins](docs/payment-connectors.md) provide encrypted credentials, settings APIs, sandbox connection checks and event hooks for Square, PayPal, Helcim, Clover, Moneris and Authorize.net. These are integration foundations and do not enable customer checkout. Stripe requires a separately installed plugin. The Plugins page groups plugins by type in a vertical tab bar.

## Order forms

The optional [Order Format plugin](docs/order-format.md) adds a visual editor for Cart, Customer details and Final review. Arrange fields on a two column canvas, save named templates and assign a template to each stage. The existing order formats remain available whenever a stage has no template or the plugin is disabled.

## Public demo

Try [the storefront](https://dyws.ca/), [Admin](https://dyws.ca/admin/) with **admin / admin**, or [Driver](https://dyws.ca/driver/) with **driver / driver**.

The storefront's **Open Admin demo** and **Open Driver demo** buttons sign in automatically. The same entry links work from other sites: [Admin demo](https://dyws.ca/?demo=admin) and [Driver demo](https://dyws.ca/?demo=driver). Expanded Admin orders link to that specific delivery in the Driver demo and to its customer tracking page. The Driver toolbar and customer tracking shortcuts return to the same Admin order detail. The credential callouts appear at the top and bottom of the storefront; tracking and operator pages keep their normal focused layout.

This hosted install uses the mandatory [Installation Lockdown plugin](docs/demo-lockdown.md). Visitors can place and process shared fictional orders. Catalog, business settings, accounts, passwords and plugin configuration are locked on the server. Checkout uses fixed fictional contacts; device GPS and paid integrations are disabled. The map is a local reference image with a simulated driver position. Orders expire after 24 hours. Ordinary installations retain their own private credentials and configurable plugins.

The hosted public demo includes delivery runs, the connected tracking timeline and colour coded status badges. Delivery runs use simulated GPS and a local reference map; no device location or external routing is requested.

## Complete feature breakdown

### Customer ordering

| Area | Included behavior |
| --- | --- |
| Catalog | Categories, items, descriptions, images with alternative text, prices, SKU, unit labels, availability, option labels and priced variants. Private JSON is the source of truth. |
| Host integration | Reusable PHP rendering functions, JavaScript modules, `<dyws-ordering>`, scoped `dyws` CSS classes and theme variables. Hosts can render selected categories and hydrate existing panels. |
| Diner example | Five categories with seven items each, category photographs, a diner hero, responsive layout, and fictional business details. |
| Display preferences | The diner provides an adjustable light to dark palette and an 18 to 24 pixel font size control, with generous touch targets. |
| Cart | Visible item quantities, increment and decrement controls, removal icons, options, subtotal, tax, delivery fee and final total. |
| Checkout | Configurable per item cap, default 10 across options, with a call the store prompt for larger orders. Pickup or delivery, customer name, phone, structured street address, optional unit, city, province or state, postal code, country and order notes. |
| Server validation | Product and option validation, quantity limits, integer cent calculations, authoritative pricing and idempotent order submission. Client totals are not trusted. |
| Confirmation | A final review with item prices, delivery fee, tax and total, plus Back and Place order, counting down from 10 before sending. Click to send sooner, pause for more time, or go back without creating an order. Closing or hiding the page cancels or pauses the countdown. A unique order reference and a private order status page after checkout. The tracking token handoff leaves only the order reference in the page URL. |
| Progress | A connected, accessible timeline for Received, Confirmed, Preparing, Ready, On the way and Delivered, plus pickup and cancellation states. Run customers see how many stops remain ahead. Driver completion updates the customer view. A pending confirmation notice, order receipt, fulfillment details and business contact link keep the page useful while waiting. Polite announcements report meaningful changes, with reduced motion support. |
| Arrival estimates | Google route estimates when a current driver location and usable route are available. Otherwise the page explains when an estimate can be shown. |
| Update recovery | Automatic polling or optional WebSocket updates, refresh on return to tracking, recovery from stalled reads and clear delayed update messages. |

Drivers edit their optional vehicle model and colour under My profile. Colour selection offers 32 named swatches, each 16px square. Customers see their assigned driver and vehicle on their private tracking page.

### Business administration

| Page | Included behavior |
| --- | --- |
| Entry and sign in | `/admin/` is the natural entry. Protected PHP pages redirect to `/auth/` before emitting admin markup. Successful sign in opens Orders. |
| Orders | Active orders first, compact DataTables search, sorting, pagination and filters for date, status, fulfillment and payment. Date presets include Today, Yesterday, This week and This month, using the business timezone. Completed and cancelled orders remain accessible. Colour coded badges distinguish status, fulfillment and payment. |
| Delivery runs | Group up to twenty ready deliveries for one driver, arrange stops before departure, start all stops together and complete them in order. One browser GPS stream serves every remaining active delivery. |
| Order details | Customer contact and delivery address, ordered items, notes, allowed status transitions, driver assignment, payment status and delivery location details. |
| Reports | Date range, currency and fulfillment filters; previous period comparisons; order and payment charts; active, completed and cancelled totals; popular items; preparation and delivery durations; daily and hourly tables. |
| Exports | Selected report sections as PDF, CSV or text, downloadable SVG charts, and email to the saved business address when host mail is configured. Report definitions distinguish ordered value, test collections, refunds, tax and delivery fees. |
| Catalog editor | Add, rename, reorder and remove categories, items and options; edit descriptions, image paths, prices and availability; save validated JSON with revision conflict checks. |
| Drivers | Add, edit and deactivate driver accounts, update credentials, inspect assigned active orders and view individual location panels. An open account editor remains protected during refreshes. |
| Password | Change the administrator password using the current password. Password changes revoke admin sessions. Background refresh never repopulates password fields. |
| Settings | Business details, separate location and ordering hours, per location schedule overrides, flat and percentage delivery pricing, Item Order Cap, tax, timezone, and arbitrary singular and plural role labels. Currency is displayed from the catalog. |
| Plugins | Discover bundled plugins, activate or deactivate them, view status and open their settings. Stored plugin configuration survives deactivation. |
| Automatic refresh | Admin views refresh when returning to a visible tab or window and when connectivity returns. Clean forms update independently; unsaved values, focused fields and open editors defer replacement. |
| Edit protection | Saved revisions remain attached to drafts. A read that overlaps typing, saving or explicit reload cannot overwrite newer edits. Deferred changes produce a notice. |

### Business locations

Add and edit location rows in Business details. Each row has a name, address, optional phone and availability control. Checkout selects a location and the saved order retains that branch even if business details change later. Pickup addresses in checkout and final review open Google Maps in a new tab. Catalogs without location rows continue to use their single pickup address. See [the API contract](docs/api.md#business-locations-october-24-2026).

### Operating hours and owner controls

[Business operating settings](docs/business-operations.md) separate published location hours from server enforced ordering hours, including overnight schedules. Each location can inherit or override business schedules and delivery fees. Delivery pricing supports a flat fee, a percentage of the item subtotal, or both. The Orders page lets an owner pause and resume new orders. Existing orders remain manageable.

Reports adds customer, basket, cancellation, location and fulfillment KPIs, visual demand patterns, and selected PDF, CSV and text exports. Email me uses the saved business email and requires configured host email delivery.

### Driver and delivery flow

Drivers can choose their map and profile icon under **Driver console → My profile**. Car is the default, with SUV, Pickup, Van, Motorcycle and Bicycle available. The same saved icon appears across the driver console, admin maps and private customer tracking.

Drivers sign in at `/driver/` and see only assigned deliveries available to their account. The console shows the delivery address, phone, notes and pickup or completion actions. Status transitions are checked by the server.

Browser GPS starts automatically for an assigned delivery that is on the way, subject to browser permission. Location is scoped to the assigned active order. The admin and that order’s customer can see its position, timestamp and stale position warnings. Completion and sign out stop location sharing. A private simulated origin is available for testing without sharing a person’s location.

The console refreshes on tab return, window focus and reconnection. Reliable GPS while a phone is locked or an app is in the background requires the planned native apps; the browser console does not provide that guarantee.

### Bundled plugins and extension points

| Plugin | Features |
| --- | --- |
| Installation Lockdown | Optional mandatory policy for an isolated public demo, protected settings, fictional checkout data, simulated GPS and temporary records. |
| Google Maps | Driver and destination markers, driving routes, estimated travel time, location and route caching, fallback links, and private plugin settings for the browser key and map ID. |
| Order Reporting | Reporting dataset, business metrics, period comparisons, charts, CSV and SVG exports, dashboard controls and report integration hooks. |
| DataTables | Locally bundled table search, sort, pagination and in memory table state. No runtime CDN dependency or customer records in browser table storage. |
| Order Format | Optional visual layouts for Cart, Customer details and Final review, with built in defaults when disabled or unassigned. |
| Nominatim Address Lookup | Optional suggestions from an owned address service, including Alberta civic address matching. Manual entry remains available. The public demo uses fictional local suggestions. |
| Square, PayPal, Helcim, Clover, Moneris and Authorize.net | Six independent sandbox connector foundations with encrypted settings, connection checks and verified event hooks. They do not enable customer checkout. |

The [plugin system](docs/plugins.md) provides lifecycle, discovery, settings, authenticated routes, validators, filters, actions, UI slots and providers. The [43 hook contracts](docs/plugin-hooks.md) cover catalog validation and display, checkout fields and validation, order creation and transitions, assignment, tracking, lookup, API responses, driver tools, reporting datasets, controls, cards, exports, tables and payment connectors. The [gift note example](examples/plugins/gift-note) demonstrates a custom plugin.

Native PHP `#[Provides(...)]` attributes describe plugin features. Page `#[Requires(...)]` attributes declare what each page consumes. The resolver loads matching browser assets while keeping required backend validation and authorization active. A new page does not need every plugin’s browser code.

### Storage, security and performance

| Area | Implementation |
| --- | --- |
| Persistence | SQLite stores orders, line items, events, payment records, accounts, sessions and active location records by default. MariaDB is optional. See [installation and migration](INSTALL.md). Private JSON stores the catalog, site configuration and plugin settings. |
| Access | Tenant scoped APIs, manager and driver roles, assignment checks, private customer tracking tokens, password hashes, session revocation, login rate limits and CSRF protected browser sign in. |
| Payments | Manual test capture and full refund records, plus interfaces for separately installed payment plugins. Browser redirects never confirm provider payments. |
| Time | UTC timestamps internally; an administrator selected timezone for local display and reporting boundaries. |
| Initial rendering | PHP supplies authorized initial data and readable page previews. JavaScript handles updates, actions, maps and interactive controls. Skeletons cover controls while they initialize. |
| Assets | Page specific editor imports, plugin feature resolution, generated module preloads and revalidated static assets. Authenticated HTML and API responses use no store caching. |
| Communication | HTTPS polling works on ordinary PHP hosting. An optional scoped WebSocket relay provides invalidations and RPC, with HTTP fallback and no automatic replay of uncertain writes. |
| Diagnostics | Opt in `?diagnostics=1` measurements for startup, API reads, rendering and maps, without recording tokens, request bodies or customer contact details. |
| Installation | Git plus Composer, with an optional install ZIP containing dependencies and a file hash manifest. Ownership key setup, administrator creation, installer removal and reinstall protection. |
| Maintenance | Documented backups, account migration, cleanup tooling and separate private runtime storage. These tools are not automatically scheduled by installation. |

## Screenshot examples

These browser screenshots were captured from isolated local fixtures on October 23, 2026. The Orders, delivery run, driver, reporting, plugin, checkout and tracking images show the current development build. Names, phone numbers and addresses are fictional. No live customer records, real credentials, Maps keys or tracking tokens appear. The Google Maps API is unconfigured in this screenshot fixture, so its screens do not demonstrate a live route estimate.

### Business owner

**Orders:** active work appears first, with searchable rows and distinct status, fulfillment and payment badges.

![Admin Orders with coloured status, fulfillment and payment badges](docs/screenshots/admin-orders.jpg)

**Delivery runs:** one driver follows an ordered list of stops, with each customer seeing only their own delivery progress.

![Admin delivery run with two fictional stops](docs/screenshots/admin-delivery-runs.jpg)

**Order details:** grouped customer information, item prices and clearly labelled actions.

![Expanded order with customer details and status badges](docs/screenshots/admin-order-detail.jpg)

<details>
<summary>Reports, Catalog and Plugins examples</summary>

**Reports:** business metrics, charts and drill down tables.

![Admin reporting dashboard with fictional sales](docs/screenshots/admin-reports.jpg)

**Catalog:** category and item editing backed by private JSON.

![Admin catalog editor](docs/screenshots/admin-catalog.jpg)

**Plugins:** bundled feature activation and settings links. This historical screenshot may show Stripe; Stripe is no longer included in the kit.

![Admin plugin management](docs/screenshots/admin-plugins.jpg)

</details>

### Driver

**Sign in:** a driver ID and password, separate from administrator access.

![Driver login example with an empty password](docs/screenshots/driver-login.jpg)

**Delivery run:** ordered stops, payment and delivery badges, and a clear action to complete the next stop.

![Driver console with a two stop delivery run](docs/screenshots/driver-console.jpg)

### Customer ordering process

1. Browse category panels and add items. Product quantities remain visible.

![Customer menu category](docs/screenshots/customer-menu.jpg)

2. Review quantities and totals in the cart.

![Customer cart with quantity and removal controls](docs/screenshots/customer-cart.jpg)

3. Choose Pickup or Delivery with the pill selector, then provide contact and address details. The delivery fee is shown with the choice.

![Customer checkout with fictional contact information](docs/screenshots/review-layout-20261024/customer-checkout.png)

4. Follow the connected progress timeline. Later stops show how many deliveries are ahead.

![Customer order received with an arrival card and connected timeline](docs/screenshots/customer-tracking.jpg)

![Customer delivery run tracking with one stop ahead](docs/screenshots/customer-delivery-run.jpg)

5. When the assigned driver completes delivery, the same page confirms completion and removes active location tracking.

![Customer delivery completion](docs/screenshots/customer-complete.jpg)

## Integration and project layout

| Path | Purpose |
| --- | --- |
| `public_html/` | The only public document root, containing PHP pages, assets and thin site adapters. |
| `public_html/dyws/` | Reusable JavaScript modules, web component and scoped CSS. |
| `modules/dyws/php/` | Server side rendering, storage, authorization and plugin code outside the web root. |
| `modules/dyws/realtime/` | Optional separately hosted Node.js WebSocket service. |
| `plugins/` | Bundled server side plugin implementations and manifests outside the web root. |
| `public_html/plugins/` | Matching browser assets for bundled plugins. |
| `examples/` | Diner and general store catalogs, PHP host integration and plugin examples. |
| `tests/` | Automated application, API, plugin and installation checks. |
| `scripts/` | Asset preparation and optional release packaging tools. |
| `services/nominatim/` | Separately hosted address service configuration, civic import, matching tests and operations guide. |
| `dist/` | Ignored generated install ZIP and checksum, created only when requested. |
| `var/` | Ignored runtime data and credentials. Never publish this directory. |
| `docs/` | Architecture, APIs, deployment, screenshots, plugin contracts and plans. |

Use [the PHP module calls](docs/dyws-module.md) to render categories and item panels in your own host page. Supply the host endpoint and authenticated tenant configuration to the browser package. Use the current `dyws` identifiers and directory routes; obsolete HTML routes and earlier component names are not supported.

## Appointment booking and demo kiosk

The optional Booking plugin offers service selection, a calendar that disables unavailable dates, and time pills. Managers can set business hours, available days and start increments. Booking receipts offer Google Calendar and iCalendar export, and customers can cancel with their receipt. Installations with a configured sender can offer optional [confirmation email](docs/booking-confirmation-email.md). Public demos preview email details.

The optional [demo kiosk](docs/demo-kiosk.md) uses the same catalog and cart in regular HTML and in WebXR where supported. Open the [demo gallery](https://dyws.ca/demos/) to try pickup, delivery or appointment booking.

## Verification and releases

```sh
composer install --no-dev
npm ci --prefix modules/dyws/realtime
npm test
npm run test:realtime
python3 -m unittest discover -s services/nominatim/autocomplete -p 'test_*.py'
```

Optionally build and verify an install download:

```sh
npm run build:zip
npm run verify:release
DYWS_INSTALL_ARCHIVE="$PWD/dist/dyws.zip" python3 tests/installer.test.py
```

`VERSION`, the root package and the browser package share the application version. Bundled plugins and the optional relay retain their own component versions. The builder checks version alignment, includes the locked PHP dependencies, excludes runtime files and writes `MANIFEST.json` inside the ZIP. Stage new source files before building. Generated `dist/dyws.zip` and `dist/SHA256SUMS` are ignored by Git. Upload them as GitHub release assets when publishing an install download; do not commit them. Credentials, runtime databases and installed dependencies also remain outside Git.

Release work uses separate commits with detailed messages and annotated tags. For 0.10.0, the documentation and version preparation commits have `v0.10.0-docs` and `v0.10.0-version` tags. The final packaged commit is tagged `v0.10.0`. The GitHub release contains `dyws.zip` and `SHA256SUMS`. See [release notes](CHANGELOG.md) for included changes and verification.

## Current limits and next steps

This preview does not include native iOS or Android apps, guaranteed background GPS, a hosted WebSocket service, automatic dispatch optimization, driver payouts, marketplace settlements, production payment processing, SMS or order email notifications, stock management, or a managed backup service. Google Maps needs a configured key and billing account. Stripe is not included. A separately installed Stripe plugin requires its own dependencies, sandbox credentials and signed webhook delivery.

The server enforces tenant boundaries, but the shipped installation is configured for one business; there is no platform owner interface for provisioning multiple businesses. Review operations, retention, privacy, monitoring, recovery, payment compliance and mobile delivery reliability before a production pilot. The hosted diner currently demonstrates HTTPS polling and a simulated origin, not real delivery operations.

## Documentation

- [Installation and upgrades](INSTALL.md)
- [Backend architecture](docs/architecture.md) and [HTTP API](docs/api.md)
- [Reusable module integration](docs/dyws-module.md) and [CSS system](docs/dyws-styles.md)
- [Catalog and payment setup](docs/catalog-and-payments.md)
- [Payment connector scope and configuration](docs/payment-connectors.md)
- [Address lookup](docs/nominatim.md) and [address service operations](services/nominatim/README.md)
- [Plugin development](docs/plugins.md) and [hook reference](docs/plugin-hooks.md)
- [Report definitions](docs/order-reporting.md)
- [GPS, Maps and realtime](docs/gps-maps-realtime.md)
- [Deployment and validation](docs/deployment.md)
- [Startup diagnostics](docs/load-diagnostics.md) and [performance measurements](docs/performance-2026-10-23.md)
- [Driver mobile app plan](docs/mobile-driver-plan.md)
- [Screenshot provenance](docs/screenshots/README.md)
- [Product direction and Starlit SiteCraft](docs/product-notes.md)

The public repository is [Starlit-Digital/dyws](https://github.com/Starlit-Digital/dyws).

## Order printer pilot

The optional Order Printer plugin pairs an ESP32 controller over its own setup WiFi, then retrieves accepted venue orders directly from DYWS. BLE diagnostics remain available. See [the printer plan, costs and API contract](docs/order-printer.md) and [firmware build and wiring](firmware/order-printer/README.md). The plugin is inactive by default and physical hardware validation is pending.
Pickup checkout supports an optional address to store map and scheduled pickup
with a date, hour and quarter hour selection. Scheduled times require at least
30 minutes of preparation and must fall within the selected store's hours.
Orders expose versioned fulfillment metadata, and staff views and printer tickets
clearly distinguish scheduled pickup, ordinary pickup and delivery. See the
[API contract](docs/api.md) and [map setup](docs/gps-maps-realtime.md).

Customer cancellation can be enabled per location with a whole minute window.
The tracking page confirms cancellation and the full refund, including tip.
See [API behavior](docs/api.md#customer-cancellation),
[provider fees](docs/payment-connectors.md#refund-fees-checked-october-27-2026)
and [deployment requirements](docs/deployment.md#customer-cancellation-october-27-2026).

## Phone numbers

North American phone fields show an example such as `(780) 555-0142` and format digits as they are entered. New order and appointment records and saved business and location details use that display format. Existing records are presented in the same format without rewriting stored history. A leading North American country code is retained; numbers outside that format are preserved. The server continues to use the original request payload for idempotency checks.

The [checkout benefit and business event contracts](docs/checkout-benefits.md) support separately installed incentive plugins with authoritative pricing and atomic reservations. Private loyalty rules are excluded from the framework.
