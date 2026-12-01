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

## Set up an extracted project

1. Start XAMPP MySQL. In phpMyAdmin, create an empty database named **davao_medcare_inventory_app** or choose another unused database name.
2. Open PowerShell in the extracted project folder. Run **composer install** first if the vendor folder is missing.
3. Copy the environment file. If you chose a different database name or use a password on MySQL, edit the database values in **.env** before migrating.

~~~powershell
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan serve --host=127.0.0.1 --port=8000
~~~

Open http://127.0.0.1:8000/login. PHP needs BCMath and PDO MySQL. The local server serves the included CSS and JavaScript directly.

For a clean installation, skip the demo seeder and run **php artisan medcare:admin your-username you@example.com**. The command asks for the name and password. Local email delivery uses Laravel's log mailer. For deployment, configure SMTP, HTTPS, secure cookies, a private database account, backups, and **APP_DEBUG=false**.

## Stock rules

- Expiry-tracked items require a dated lot. FEFO issues the earliest eligible expiry first, then the earliest receipt date. The expiry date itself counts as expired, using Manila time.
- Non-expiring items require undated lots. FIFO issues the oldest receipt first. These items are excluded from expiry alerts and cleanup.
- Inventory reports use provisional moving weighted-average acquisition cost in PHP. Stock-out uses the average cost at posting. Quarantined units stay in physical on-hand and valuation until an authorized adjustment records their disposition.
- Purchase-order confirmation changes on-order quantities. Posted deliveries affect on-hand quantities. Partial receipt history shows quantities outstanding and allows a discrepancy note.
- Administrators preview and confirm expiry quarantine. Historical receipts and batch balances remain available for review.
- Permission approval records a decision for manual follow-up. The draft specification leaves request types and automatic actions open.
- Report and receipt print buttons use the browser's print dialog.

Run the feature checks with **php artisan test**. Tests use an in-memory SQLite database.
