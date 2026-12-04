# Davao MedCare Inventory System

Laravel 12 and XAMPP MariaDB application for stock, suppliers, and replenishment. Frontend assets are served directly from the public folder.

## Open the configured workspace

Start MySQL in XAMPP. Open http://127.0.0.1:8000/login. If the local server is closed, open PowerShell in this project folder and run:

~~~powershell
php artisan serve --host=127.0.0.1 --port=8000
~~~

Sample accounts use the password **MedCareDemo2026!**.

| Username | Role |
| --- | --- |
| demo-admin | Administrator |
| demo-staff | Inventory Staff |

## Fresh XAMPP installation

1. Start **MySQL** in the XAMPP Control Panel. In phpMyAdmin create two empty databases with `utf8mb4_unicode_ci` collation. Use **davao_medcare_inventory_app** for the application and **davao_medcare_inventory_test** exclusively for automated tests. The tests rebuild tables in the test schema.
2. Run `php --ini` to find the active PHP 8.2 configuration. Enable GD, ZIP, mbstring, fileinfo, XML (including DOM, SimpleXML and XMLWriter), BCMath and PDO MySQL. Confirm with `php -m`. Restart the development server after changing PHP settings.
3. From the directory containing `artisan`, run the following on the **new installation**. Retain the existing environment file and application key when updating an installed system.

~~~powershell
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
~~~

4. Configure the MySQL host, port, username and password for this machine, and set the application database name to **davao_medcare_inventory_app**. The example configures database-backed sessions, cache and queues, and log mail. SQLite is not used.
5. On a fresh installation only, generate the key and install the schema. The optional demo seeder populates an empty inventory with example users and stock.

~~~powershell
php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan serve --host=127.0.0.1 --port=8000
~~~

Open the sign-in page and use the demo accounts listed above. For an installation without demo data, create the first administrator with `php artisan medcare:admin your-username you@example.com`. See [the full specification](docs/Davao_MedCare_Specs.md). The Final Document PDF belongs in the same `docs/` directory.

## Stock rules

- Expiry-tracked items require a dated lot. FEFO issues the earliest eligible expiry first, then the earliest receipt date. The expiry date itself counts as expired, using Manila time.
- Non-expiring items require undated lots. FIFO issues the oldest receipt first. These items are excluded from expiry alerts and cleanup.
- Stock-out records an internal inventory issue to a person or department. The application covers inventory and procurement. Sales, selling prices, taxes, payments, and invoicing are outside its scope.
- Inventory reports use moving weighted-average acquisition cost in Philippine pesos (PHP). An internal stock issue uses the average cost at posting. Quarantined units stay in physical on-hand stock and valuation until an authorized adjustment records their disposition.
- Purchase orders track ordered and received quantities separately. Posted deliveries affect on-hand quantities. If any outstanding quantity is left undelivered, enter a discrepancy reason in the receipt notes. The receipt and purchase-order activity history retain the note. The application applies no delivery penalties.
- Administrators preview and confirm expiry quarantine. Historical receipts and batch balances remain available for review.
- Use **Export Excel** on the report page to download matching rows as an .xlsx workbook. Both roles can export Stock Summary, Transactions, Expiry Watch and Delivery History. Staff activity downloads contain only their own entries. Successful downloads are audited.
- Report and receipt print buttons use the browser's print dialog.

## Accounts and activity

- Both roles can deactivate their account in Account Settings with their current password. A deactivated account is signed out and its history is retained. An administrator can reactivate it in User Management. The last active administrator must remain active.
- Administrators can see all entries in the Activity Log. Inventory Staff can see their own entries. The separate Transactions page follows its existing access rules.
- Inventory Staff can request access to create draft purchase orders. An approved grant stays active until an administrator revokes it.

Run the PHP suite with **php artisan test**. The suite checks the configured database and actual write connection before refreshing the dedicated MariaDB test schema. Run the JavaScript suite with **node --test "tests/Browser/*.test.cjs"**.
