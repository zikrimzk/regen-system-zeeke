# Kerjayaku

Kerjayaku is a Malaysia-first career workspace for candidates preparing resumes and cover letters. It runs on PHP 8.3+ and MySQL or MariaDB, with HTML, CSS and browser JavaScript.

## Local development

1. Run `composer install` and copy `.env.example` to a local `.env`. Set `APP_ENV=development`, `APP_URL=http://localhost:8080` and your local database connection.
2. Import `database/schema.sql` into a new local database. Apply only missing files from `database/migrations/` to an existing database.
3. Run `php -S localhost:8080 -t public public/router.php`. Open [the candidate site](http://localhost:8080) or [admin sign-in](http://localhost:8080/admin/login).
4. Run `composer check` for syntax, asset, route, template, writing, Mochi and mail configuration checks. Integration checks use a disposable local database and the supplied test transports.

## Deployment

Run `composer release:split` to build the candidate ZIP for `kerjayaku.my` and the admin ZIP for `portal.kerjayaku.my`. Each archive includes its own `.env.example` and uses the same PHP layout. Point both environments to one database and a protected shared storage directory. Configure the notification worker and HitPay on the candidate installation. [DirectAdmin deployment guide](DEPLOYMENT_DIRECTADMIN.md)

Existing deployments apply missing migrations through `029_kerjayaku_package_names.sql`. Migration 028 adds optional announcement destinations. Migration 029 updates exact legacy package labels in the catalogue.

GitHub Actions builds both archives. The explicit FTPS workflow supports deployments that still use a combined document root.

## Code structure

| Directory | Responsibilities |
| --- | --- |
| `php/src/Actions/` | Request handlers for public, candidate and admin flows |
| `php/src/` | Route policies, domain services, repositories and integrations |
| `php/views/` | Server-rendered candidate and admin views |
| `public/` | Front controller, design tokens, browser behavior and local assets |
| `database/` | Fresh schema and ordered upgrades |
| `scripts/` | Release builder, notification worker and verification |

The candidate workspace provides Resume Studio, Cover Letter Studio, templates, AI writing help, Mochi, K-Store and support. Admin uses the shared Kerjayaku typography and colours, with permission-scoped controls for accounts, packages, payments, announcements and system settings.

The installable candidate app can cache public assets and samples. Private candidate pages, documents and API responses stay out of the service worker cache. Public indexing covers the landing page, template gallery and privacy notice. The portal sends indexing exclusions.

## Maintenance references

- [App routes and permissions](docs/regen-v2/01-route-map.md)
- [Admin controls and audit history](docs/ADMIN_CONTROL_CENTRE.md)
- [Email sender and notification worker](docs/EMAIL_DIRECTADMIN.md)
- [HitPay checkout and order history](docs/HITPAY_CHECKOUT.md)
- [Managed realtime](docs/MANAGED_REALTIME_DIRECTADMIN.md)
- [Mochi packages and AI limits](docs/MOCHI_COACH.md)
- [Template design standard](docs/TEMPLATE_DESIGN_STANDARD.md)
