# IPMS invoicing workspace

A standalone Laravel 12 application for service requests, NGN invoices and manual payments. A blank workspace has no company name or logo. Owners and Admins can change both under **Settings → Company profile**. The public form, sidebar, draft previews and newly issued PDFs use those settings. Issued documents retain the company, logo, client and amounts saved at issue time.

## Install

Use PHP 8.2 or 8.3 with PDO, GD, mbstring, DOM, fileinfo and the usual Laravel extensions, Composer 2 and Node 22 or newer. On XAMPP, start Apache and MySQL, then run these commands from a fresh checkout in PowerShell.

```powershell
Copy-Item .env.example .env
composer install
npm ci
npm run build
```

Point the browser at `/install`. The installer checks the server, connects MySQL or SQLite, saves the application URL and website URL, configures Resend, creates the owner account and then locks itself. After a client submits the request form, the page confirms that the request was submitted and returns to the website URL after 10 seconds.

On Apache or cPanel, set the domain document root to the project's `public` directory when you can. If the host can only point at the project folder, keep the root `.htaccess` and `index.php` in place so `/install` is served from `public`. A plain **Forbidden** page means Apache never reached Laravel.

Create a Resend API key and verify the sending domain before choosing Resend. Use a from-address on that domain. Log-only mail is available for a local preview.

The command-line owner helper remains available after install: `php artisan app:create-owner studio owner@example.org`.

## Run locally

For a populated preview, set `LOCAL_DEMO=true` in the local .env file and run `php artisan db:seed`. The root URL opens the seeded owner session on loopback in the local environment. This mode grants access to anyone with access to that local browser or endpoint. Do not use it with real records or expose it through a tunnel or proxy.

Start the app with `php artisan serve --host=127.0.0.1 --port=8018`. After install, the root URL opens the public request form. Staff sign in at `/login`. Cloudflare Turnstile also protects sign-in when site and secret keys are set. With `LOCAL_DEMO=true`, [the dashboard](http://127.0.0.1:8018/dashboard) opens the seeded owner session on loopback. The [sample public request form](http://127.0.0.1:8018/request) is at `/request`. For development with asset hot reload run `npm run dev` in another terminal.

A local preview can keep `MAIL_MAILER=log`. Confirmation and invitation links are then written to `storage/logs/laravel.log`. Treat those logs as sensitive. Use the exact host configured in APP_URL for signed links. Production mail uses Resend.

## Workflow

1. Enter the company profile, bank details, terms, invoice prefix and team recipients in Settings. PNG and JPEG logos are limited to 1 MB and 2400 pixels on each side. A favicon can be a PNG, JPEG, WebP or ICO up to 512 KB. The app stores them as image data with workspace and invoice records.
2. Configure prices and VAT applicability in Services. Deactivation hides an item from future requests. Edit a service to see its price history.
3. Collect requests at `/` or `/request`. The earlier `/w/{slug}/request` address redirects to `/request`. Full name, phone number, email and address are required. Cloudflare Turnstile protects the form and the sign-in page when site and secret keys are set. Requests match existing clients by email without replacing saved details. Each creates a draft. Verification links expire in 48 hours. If automatic sending is enabled, verification issues the invoice. Otherwise review it in Requests. Manual sends to unverified addresses display a warning.
4. Select **New invoice** to create a direct draft. Edit the items and review the server-calculated total. Sending allocates the next annual number, freezes the PDF details and emails the PDF to the client. The sender can also select team addresses and add extra emails. Unpaid sent invoices void automatically 7 days after they are issued. To correct a sent document, void and duplicate it. Mark bank transfers and other full payments on the invoice.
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

- On Forge, Ploi or another VPS, set the document root to the project's **public** directory. Never expose the repository root. On shared hosting that must use the project folder as the document root, upload the root `.htaccess` and `index.php` so requests are forwarded into `public`. Serve HTTPS and restrict trusted hosts. Configure a new APP_KEY, APP_ENV=production, APP_DEBUG=false, LOCAL_DEMO=false, the HTTPS APP_URL and SESSION_SECURE_COOKIE=true. Keep SESSION_DRIVER=database for session invalidation.
- Prefer the browser installer on a new server. It writes the MySQL connection, owner account and Resend settings, then locks `/install`. Use a private database network and grant the application only the access it needs. Keep demo records out of production.
- Configure TURNSTILE_SITE_KEY and TURNSTILE_SECRET for the actual domain. The production request form and sign-in page require both. An Owner can paste the keys under Settings after install. Local previews may use Cloudflare's always-pass test keys. PHP must be able to verify HTTPS certificates for Turnstile and Resend. On Windows, set curl.cainfo and openssl.cafile to a CA bundle if outbound HTTPS fails. Set MAIL_MAILER=resend, RESEND_API_KEY, a verified from-address and sender domain authentication. Confirm actual delivery and PDF rendering with a controlled mailbox before inviting clients. The installer uses QUEUE_CONNECTION=sync so mail sends without a separate worker. Switch to the database queue and a supervised worker when you want retries.
- Deploy with `composer install --no-dev --optimize-autoloader`, `npm ci`, `npm run build`, `php artisan migrate --force`, `php artisan optimize` and `php artisan queue:restart`. Git does not include `vendor` or `public/build`, so those must be installed or uploaded. Make storage and bootstrap/cache writable for the PHP worker. Supervise `php artisan queue:work --tries=3 --timeout=60` and run `php artisan schedule:run` every minute. The scheduler voids unpaid sent invoices 7 days after issue. Monitor failed jobs, logs, disk usage and /up. A blank HTTP 500 usually means PHP never started Laravel: check the host error log, PHP 8.2+, the `vendor` folder, and writable `storage`.
- Schedule encrypted daily database backups and store the environment secrets separately. Test restoration into an isolated database with outbound mail disabled. Check balances, invoice numbers and saved PDF branding. Validate tax defaults and privacy requirements for the intended business before launch.

## Decisions made

The repository did not include the earlier starter archive. This build uses Laravel 12 with Blade, Laravel session authentication, scoped database queries and vanilla JavaScript. Mail is sent with Laravel's Resend transport. The first-run installer writes `.env`, migrates the database and creates the owner. After install, `/install` returns 404. No WordPress code is installed. Local fonts, charcoal surfaces, red actions and clipped corners follow the design reference without its identity. All money calculations use integer kobo, with half-up VAT per line. Defaults are Africa/Lagos, 7.5% configurable VAT, 14 days and manual review. Dashboard totals span the workspace. The revenue chart compares monthly payments with the preceding period. Overdue is derived from unpaid sent invoices. Unpaid sent invoices void automatically 7 days after issue. Draft and void amounts are excluded from billed totals. The public request form requires name, phone and email, and Turnstile checks automated submissions on that form and on sign-in.

This first release covers requests through full manual payment. Online payment gateways, client accounts, multiple currencies, projects and recurring billing are outside this release.
