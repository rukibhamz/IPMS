# IPMS invoicing workspace

A standalone Laravel 12 application for service requests, NGN invoices and manual payments. A blank workspace has no company name or logo. Owners and Admins can change both under **Settings → Company profile**. The public form, sidebar, draft previews and newly issued PDFs use those settings. Issued documents retain the company, logo, client and amounts saved at issue time.

## Run locally

Use PHP 8.2 or 8.3 with PDO SQLite, GD, mbstring, DOM, fileinfo and the usual Laravel extensions, Composer 2 and Node 22 or newer. Run these commands from a fresh checkout in PowerShell.

```powershell
Copy-Item .env.example .env
New-Item -ItemType File database/database.sqlite
composer install
php artisan key:generate
php artisan migrate
npm ci
npm run build
```

Choose a separate database for sample data and real records.

- For the populated preview, set `LOCAL_DEMO=true` in the local .env file and run `php artisan db:seed`. The root URL opens the seeded owner session on loopback in the local environment. This mode grants access to anyone with access to that local browser or endpoint. Do not use it with real records or expose it through a tunnel or proxy.
- For an empty workspace, leave `LOCAL_DEMO=false`, skip the demo seeder and run `php artisan app:create-owner studio owner@example.org`. Enter a company name or leave it blank, then enter a name and password. Use your own slug and email.

Start the app with `php artisan serve --host=127.0.0.1 --port=8018`. Open [the dashboard](http://127.0.0.1:8018/). The [sample public request form](http://127.0.0.1:8018/w/demo/request) uses the demo slug. For development with asset hot reload run `npm run dev` in another terminal.

The local configuration uses synchronous jobs and the log mailer. No email leaves the machine. Open `storage/logs/laravel.log` to find confirmation and invitation links. Treat those logs as sensitive. Use the exact host configured in APP_URL for signed links.

## Workflow

1. Enter the company profile, bank details, terms, invoice prefix and team recipients in Settings. PNG and JPEG logos are limited to 1 MB and 2400 pixels on each side. The app stores them as image data with workspace and invoice records.
2. Configure prices and VAT applicability in Services. Deactivation hides an item from future requests. Edit a service to see its price history.
3. Collect requests at `/w/{slug}/request`. Requests match existing clients by email without replacing saved details. Each creates a draft. Verification links expire in 48 hours. If automatic sending is enabled, verification issues the invoice. Otherwise review it in Requests. Manual sends to unverified addresses display a warning.
4. Select **New invoice** to create a direct draft. Edit the items and review the server-calculated total. Sending allocates the next annual number, freezes the PDF details and queues separate emails for the client and team. To correct a sent document, void and duplicate it. Mark bank transfers and other full payments on the invoice.
5. Invite users from Users. Invitations are single-use and expire in seven days. Only Owners can grant or change ownership and rotate integration tokens. Each account has one workspace membership.

## WordPress

The live website is separate. Use an iframe pointing to the request URL and put the exact HTTPS parent origin in `EMBED_ALLOWED_ORIGINS` (comma-separated for multiple sites). Prefer a same-site subdomain for sessions. For cross-site embedding, test cookie support in the target browser and configure secure SameSite=None partitioned session cookies over HTTPS if needed. A direct link works where third-party cookies are blocked.

Alternatively, make requests from a trusted server. Keep the token out of browser code. Generate it under Settings, copy it once and store it in the server's secrets. Rotation invalidates the old value.

- `GET /api/w/{slug}/services` returns active items and integer kobo prices. Responses are cacheable for five minutes.
- `POST /api/w/{slug}/requests` accepts JSON with an `Authorization: Bearer <token>` header. It returns a reference and HTTP 201 on success. Missing or incorrect credentials return 401, invalid data returns 422 and throttling returns 429.

```json
{
  "full_name": "Ada Example",
  "company_name": "Example Ltd",
  "email": "ada@example.org",
  "phone": "+234 800 000 0000",
  "address": "Abuja",
  "details": "Please confirm availability.",
  "services": [{"id": 1, "quantity": 2}]
}
```

## Verification

```powershell
php artisan test --compact
php vendor/bin/pint --test
npx playwright install chromium
npm run test:ui
```

PHPUnit uses in-memory SQLite plus an isolated temporary database for simultaneous sends. Playwright starts its own local server on port 8119 and creates a new disposable database under database/ui-*.sqlite. To use an existing browser, set PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH. The browser test changes only its sample workspace.

## Deployment checklist

- On Forge, Ploi or another VPS, set the document root to the project's **public** directory. Never expose the repository root. Serve HTTPS and restrict trusted hosts. Configure a new APP_KEY, APP_ENV=production, APP_DEBUG=false, LOCAL_DEMO=false, the HTTPS APP_URL and SESSION_SECURE_COOKIE=true. Keep SESSION_DRIVER=database for session invalidation.
- Set DB_CONNECTION=mysql and supply DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD for an empty MySQL 8 database. Use a private database network and grant the application only the access it needs. Use the owner command on the new database. Keep demo records out of production.
- Configure TURNSTILE_SITE_KEY and TURNSTILE_SECRET for the actual domain. The production guest form requires both. Configure a verified mail sender, MAIL_MAILER=smtp, credentials, sender domain authentication and QUEUE_CONNECTION=database. Confirm actual delivery and PDF rendering with a controlled mailbox before inviting clients.
- Deploy with `composer install --no-dev --optimize-autoloader`, `npm ci`, `npm run build`, `php artisan migrate --force`, `php artisan optimize` and `php artisan queue:restart`. Make storage and bootstrap/cache writable for the PHP worker. Supervise `php artisan queue:work --tries=3 --timeout=60` and run `php artisan schedule:run` every minute. Monitor failed jobs, logs, disk usage and /up.
- Schedule encrypted daily database backups and store the environment secrets separately. Test restoration into an isolated database with outbound mail disabled. Check balances, invoice numbers and saved PDF branding. Validate tax defaults and privacy requirements for the intended business before launch.

## Decisions made

The repository did not include the earlier starter archive. This build uses Laravel 12 with Blade, Laravel session authentication, scoped database queries and vanilla JavaScript. No WordPress code is installed. Local fonts, charcoal surfaces, red actions and clipped corners follow the design reference without its identity. All money calculations use integer kobo, with half-up VAT per line. Defaults are Africa/Lagos, 7.5% configurable VAT, 14 days and manual review. Dashboard totals span the workspace. The revenue chart compares monthly payments with the preceding period. Overdue is derived from unpaid sent invoices. Draft and void amounts are excluded from billed totals.

This first release covers requests through full manual payment. Online payment gateways, client accounts, multiple currencies, projects and recurring billing are outside this release.
