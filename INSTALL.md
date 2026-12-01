# Install dyws

Clone the complete Git repository and install its locked PHP dependencies:

```sh
git clone git@github.com:Starlit-Digital/dyws.git
cd dyws
composer install --no-dev
```

Git is the primary distribution and development workflow. The repository includes application code, plugins, assets, examples, tests, scripts and documentation. Runtime data and credentials stay private; Composer and npm restore dependencies from tracked manifests and lockfiles. Node.js is not required to run the website.

Alternatively, build **dyws.zip** from the current source and extract it. This optional install bundle includes the framework dependencies, so hosting does not need Composer. Historical GitHub releases predate the Stripe separation and may contain the former sandbox plugin. They are preserved as historical packages. Use current source for the kit without Stripe. Both installation methods use the setup process below.

## Before opening the website

1. Keep the cloned or extracted directory structure: public_html, modules, server, plugins, vendor, examples and var. For Git installations, complete the Composer command above first.
2. Set your domain or subdomain document root to **dyws/public_html**. Keep the other folders outside the web root. Do not put the ZIP itself in a public directory.
3. Enable HTTPS and PHP 8.1 or newer with PDO SQLite, OpenSSL, curl and mbstring.
4. Give the PHP process write access to the private **var** folder. Temporarily give it write access to **public_html** and **public_html/setup** so the installer can remove itself. Use ownership or group permissions appropriate to your host, not world writable permissions.

For shared hosting where the document root cannot be changed, place the private folders in a sibling private installation directory. Copy only public_html's contents into the website directory. Create `public_html/api/bootstrap-path.php` that returns the absolute path of the private `server/bootstrap.php`:

```php
<?php
return '/home/example/private/dyws/server/bootstrap.php';
```

Keep server, modules, plugins, vendor, examples and var together in that private installation directory. The browser installer will use this adapter too.

## Browser setup

Open the website, or visit **/setup/** beneath its URL, such as `https://example.com/shop/setup/`.

1. Check the server requirements. Open **var/setup-key.txt** in your hosting file manager and copy the key into setup. The key is generated on the first setup visit and is never displayed publicly.
2. Enter the business name, full website URL, admin password and password confirmation. Choose an empty catalog or the Starlit Diner example. For a subfolder installation, include that subfolder in the website URL.
3. Select **Install dyws**. Setup creates the database, JSON configuration and catalog, then removes the setup directory. Open Admin and sign in with the password you chose.

There is no default administrator password and no default driver account. Add drivers in Admin. Payments remain in test mode. The empty catalog uses a plain storefront with your business name; choosing Starlit Diner retains the fictional demo website. Customize that host website separately or embed the reusable module in your own site.

If the server cannot remove an unexpected file in setup, installation remains locked and the completion page tells you to remove the remaining folder through the file manager. Reuploading setup does not unlock an installed site. Restore normal read only permissions on application code after installation. Keep var writable by PHP.

## Storage

- SQLite by default, or MariaDB: orders, order events, payment records, sessions, GPS, drivers and administrator password hashes.
- Private JSON: overall site configuration, business settings, role labels, Google Maps settings, plugin settings and product catalog. Any separately installed payment plugin owns its encrypted credentials.
- No default credentials, customer data, databases, private configuration or deployment adapters are included in the ZIP.

Browser setup creates `var/orders.sqlite`. Both backends store password hashes and use transactions for order updates.

## Optional MariaDB setup

Use the command line to initialize a new site with MariaDB 11.8 and PHP's `pdo_mysql` extension. Existing installations continue to use SQLite unless a backend is explicitly configured. This setup starts with an empty site database. To keep records from an existing site, follow the storage migration steps below.

1. Create an empty MariaDB database and a dedicated account. Use a local Unix socket or a loopback TCP connection. The setup account needs table, index, foreign key and trigger creation privileges for this database. After setup, the application account needs SELECT, INSERT, UPDATE and DELETE privileges on it.
2. Create a writable directory outside the web root and save a private `config.json` there. Use file permissions that allow only the site owner and PHP process access. Use a cryptographically random tracking secret and a PHP `password_hash` of your initial administrator password. This example uses a catalog copied to private storage. Omit `catalog` for a site that does not use one.

   ```json
   {
     "database_backend": "mariadb",
     "database": "/home/example/private/dyws/var/storage.anchor",
     "mariadb": {
       "socket": "/run/mysqld/mysqld.sock",
       "name": "dyws_site",
       "user": "dyws_site",
       "password": "REPLACE_WITH_DATABASE_PASSWORD"
     },
     "tenant": "example-shop",
     "tracking_secret": "REPLACE_WITH_A_RANDOM_SECRET_OF_AT_LEAST_32_BYTES",
     "manager_password_hash": "REPLACE_WITH_PHP_PASSWORD_HASH",
     "public_base_url": "https://shop.example.com",
     "catalog": "/home/example/private/dyws/var/catalog.json"
   }
   ```

   The `database` path locates private site files. Its parent directory must exist. Leave the anchor file absent. For TCP, use `"host": "127.0.0.1"` and `"port": 3306` in place of `socket`.

3. Run `php server/setup-mariadb.php /absolute/private/var/config.json`. Use the resulting private configuration as the site's `DYWS_CONFIG`, or save it at the default `var/config.json` path. Once setup succeeds, remove `manager_password_hash` from the config and sign in at `/auth/`. Disable public access to `/setup/` for this site.

Back up the InnoDB database with MariaDB's native backup tooling, including triggers. Back up private configuration and files separately. The SQLite account migration and payment snapshot commands apply to SQLite installations. For MariaDB accommodation reconciliation, use a native database backup schedule and leave `payment_backup_dir` unset.

Maintain MariaDB schema changes in `modules/dyws/php/mariadb.sql` alongside the corresponding SQLite changes. Bundled plugins that persist records use the MariaDB schema prepared at setup. Check separately installed plugins for MariaDB compatibility before activation.

## Migrate between SQLite and MariaDB

The command copies the entire source database, including all tenants and bundled plugin tables. It preserves primary keys, password hashes, sessions, tracking records, payment records and business events. It verifies the copied values and foreign keys before committing. A populated destination, an existing SQLite output path or an unmapped source schema stops the copy.

1. Back up the database and private site files. Bring the source schema up to date with the current DYWS code. For older SQLite installations, complete the account migration below before copying. Stop website traffic, scheduled jobs and payment workers for the cutover so writes cannot arrive after the source snapshot.
2. Make a private copy of the site's configuration for the destination. Keep the tenant, tracking secret, site URL and other site settings. Keep the database and anchor paths under the same private parent to continue using existing catalogs, plugins, settings and report files. If you move to a different directory or host, copy the private files and update their paths. The command copies database records only.
3. For MariaDB as the destination, create an empty InnoDB database and configure it as described above. Skip the fresh site setup command since it would seed a new administrator. For SQLite as the destination, set `database_backend` to `sqlite`, remove the `mariadb` credentials from that config copy and specify a new absolute database path.
4. Run the appropriate command.

   ```sh
   php server/migrate-storage.php /private/sqlite.json /private/mariadb.json
   php server/migrate-storage.php /private/mariadb.json /private/sqlite.json
   ```

5. Review the table and row counts, switch `DYWS_CONFIG` to the destination config and test admin access, existing orders and active plugins before reopening the site. Keep the original database and configuration as a rollback point. If the new site has already taken writes, stop it and migrate its current database to a fresh destination before switching back.

If migration fails, the source data stays intact. MariaDB may retain its empty schema, and a failed SQLite copy leaves no database at the requested destination path. Separately installed plugins need compatible destination schemas for their database tables before their records can be transferred.

Administrators can preview this workflow under **Settings → Storage migration**. Set `storage_wizard_peer` in the active private configuration to the absolute path of the alternate private configuration. Keep both configuration files outside the web root. The wizard reads counts and differences from both databases, shows the transfer impact and runs the final checks again on request. A populated destination blocks transfer because no merge policy is configured. The final step provides the server command for an eligible destination.

Run `npm run test:storage` to start an isolated local MariaDB instance and exercise runtime storage, migration in both directions and rollback. The runner requires PHP with `pdo_sqlite` and `pdo_mysql`, plus the MariaDB server and client commands. It uses temporary databases and fictional records.

## Existing installations

Do not run setup or replace var. Back up code and private data before deploying an upgrade. Deploy the updated PHP modules, then run:

```sh
php server/migrate-accounts.php /absolute/private/var/config.json
```

This takes a consistent SQLite snapshot plus private JSON backups, imports driver accounts and the current admin password, and removes account records from the active JSON configuration. Legacy account overrides take precedence over original configuration values. Driver IDs, names, passwords, active status, assignments and existing sessions are preserved. Imports run once per tenant; stale JSON cannot revive or overwrite a migrated account. Backups remain private under `var/account-backups/`.

The account code also imports automatically on first access for compatibility, but the CLI is the recommended upgrade path because it snapshots the database and archives legacy files. An old release must not be restored on its own after account changes: restore its matching credentials and database backup too.

## Local development

```sh
composer install --no-dev
php -S 127.0.0.1:8097 -t public_html server/router.php
```

Visit `http://127.0.0.1:8097/setup/`. Localhost is the only HTTP exception. Browser setup removes the checkout's setup directory; test installations should use a disposable clone or extracted ZIP. The tracked files can be restored from Git when needed for development, but existing config still blocks reinstalling.

`npm run setup` is a separate CLI demo fixture with generated credentials and a demo driver. It is intended for automated tests and local development, not merchant installation.

## Building the optional ZIP

```sh
composer install --no-dev
npm run build:zip
npm run verify:release
DYWS_INSTALL_ARCHIVE="$PWD/dist/dyws.zip" python3 tests/installer.test.py
```

Stage new release files before building. The packager uses tracked source and Composer dependencies, excludes runtime data and deployment adapters, and adds a SHA256 file manifest. The outputs are **dist/dyws.zip** and **dist/SHA256SUMS**. These generated files are ignored by Git. Publish them as optional GitHub release assets, alongside the tagged source revision. Development and deployment from Git do not require building this ZIP.

## Reference

The flow follows MediaWiki's [browser installer](https://www.mediawiki.org/wiki/Manual:Config_script): check the environment, collect installation details, create persistent configuration, then refuse repeat setup. MediaWiki's [installation instructions](https://www.mediawiki.org/wiki/Manual:Installing_MediaWiki) also keep SQLite data outside the document root. dyws writes its private configuration directly and removes its installer automatically.

## Plugins

Both Git and the optional install ZIP include Google Maps, Order Reporting and DataTables as active bundled plugins. DYWS does not include Stripe or its SDK. Install a compatible payment plugin separately to add provider checkout. Starlit private plugins and managed service agreements are separate from this public framework and diner example. After setup, open Admin → Plugins to manage activation and Settings to configure active plugins. Upload private plugins/ beside server and modules, and public_html/plugins/ with the website. Preserve both parts when using split shared hosting. See [Plugin documentation](docs/plugins.md) to install or develop additional plugins.

After setup, use `/admin/` under your installation URL. The sign in page is `/auth/`; successful authentication opens Orders.

## Release identity and verification

The root [VERSION](VERSION) file identifies the application release and matches both application package manifests. Component plugins and the optional relay have independent versions. Official release assets are `dyws.zip` and `SHA256SUMS`; verify the downloaded archive with `shasum -a 256 -c SHA256SUMS` before uploading.

Maintainers run `npm run verify:release` after building. It checks archive checksums, every manifest entry against the checkout, version consistency, private file exclusions and screenshot links. The ZIP also contains the optional relay source and lockfile under `modules/dyws/realtime`; hosting it requires a separate Node.js 22 or newer service and `npm ci` in that directory. Ordinary PHP installations continue using HTTPS polling.

New installations start on Free. A host can explicitly enable Pro reporting in the private installation configuration. See [Free and Pro entitlements](docs/pricing-tiers.md).

OpenStreetMap Orders is bundled but inactive by default. Activate it in Plugins for a manager order geography overview with separate approximate delivery areas and pickup branch points. No Google Maps API key is needed. Configure verified business coordinates and review the tile provider before use; private Nominatim geocoding is optional and explicit. Higher traffic installations should configure their own or a suitable licensed tile provider. See [OpenStreetMap setup and data handling](docs/openstreetmap.md).
