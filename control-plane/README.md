# sshship control plane

Laravel 12 application: authentication, dashboard, REST API, billing (Stripe/Cashier), encrypted secrets, Redis queues, and HTTP calls to the Go executor.

Part of [sshship](../README.md). Licensed under [AGPL-3.0-or-later](../LICENSE).

## Responsibilities

- User accounts, teams/workspaces, OAuth (Google/GitHub), 2FA
- Server and project CRUD (SSH keys, Git/upload/Docker deploy configs)
- Deployment orchestration via `ExecuteDeploymentJob` → executor HTTP API
- Plan-gated features: metrics, web SSH, file browser, cron, DB backups, audit log, API tokens, webhooks
- Stripe billing and admin platform health checks

## Local development

```bash
cd control-plane
cp .env.example .env
composer install
npm install
npm run build
php artisan key:generate
php artisan migrate
php artisan serve
```

In another terminal:

```bash
cd control-plane
php artisan queue:work redis
```

Configure executor connectivity in `.env`:

```env
EXECUTOR_URL=http://127.0.0.1:9090
EXECUTOR_SHARED_SECRET=your-shared-secret
QUEUE_CONNECTION=redis
```

Start the [executor](../executor/) with the same shared secret.

Create a staff/admin user:

```bash
php artisan sshship:admin you@example.com --password='your-password' --name='Your Name'
```

## Key paths

| Path | Purpose |
| --- | --- |
| `app/Services/` | Business logic (servers, projects, deploys, billing) |
| `app/Jobs/ExecuteDeploymentJob.php` | Queue worker → executor deploy |
| `app/DataTransferObjects/DeployPayload.php` | Validated executor payload |
| `config/executor.php` | Executor URL, secret, timeouts |
| `config/stackpilot.php` | Product settings, secrets encryption, support email |

## API

REST API base: `/api/v1` (Sanctum bearer tokens). See the [root README](../README.md#api-surface-control-plane) for the endpoint table and executor contract.

## Registration abuse response

Password registration applies the same URL/domain name validation on the website and API. Names may use Unicode letters and ordinary punctuation. The website also includes a hidden honeypot; it is a low-cost signal, not CAPTCHA or proof of human identity.

Cloudflare Turnstile support is integrated for both the website and API and is **enabled by default**. Registration fails closed until configured. Create a Turnstile widget in Cloudflare for the public registration hostname, then set `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, and (if different from the hostname in `APP_URL`) `TURNSTILE_EXPECTED_HOSTNAME`. Keep the secret only in server environment/secrets storage. For local development without a widget, explicitly set `TURNSTILE_ENABLED=false`; do not do this in production. Rebuild Laravel's config cache after setting values. The web form renders the challenge; API clients must include the `cf-turnstile-response` token. Server-side verification is required, fails closed on missing/invalid configuration, failed requests, unsuccessful challenges, and hostname mismatches. Verify this in staging before opening registration.

Registration requests use independent limits through Laravel's configured cache store:

- 5 attempts per source IP per minute;
- 3 attempts per normalized email per minute;
- 20 attempts per application per minute and 100 per application per hour, shared across both registration endpoints;
- verification-email resend: 3 per account per hour, 10 per source IP per hour, and 30 per application per hour.

The shared global registration limits are an abuse ceiling, not a defense against all distributed bots. Every application node must use the same shared cache backend for the limits to be effective across nodes. The default production configuration uses the database cache; a shared Redis store is also suitable.

API password registration now creates an unverified account, sends the normal verification notification, and returns HTTP 202 without a token. Verification emails no longer include the user-controlled display name. API password login does not issue a token until verification; all Sanctum-protected API routes also require verified email. Verified OAuth and enterprise SSO remain available. Verification notifications are synchronous in this application; the `VerifyEmailNotification` is not queued.

No database migration is required. Turnstile adds the environment variables above. Deployment and rollback:

1. Back up the production database and confirm all app nodes share the configured cache store.
2. Create a Cloudflare Turnstile widget for the actual registration hostname. Configure the site and secret keys, and the expected hostname in production secrets; do not put the secret in source control. Keep the ingress registration block in place while deploying and rebuilding config.
3. Reload PHP application workers and refresh the route cache using the deployment's normal procedure (do not flush the shared application cache). Run targeted tests in staging and verify both the browser widget and API token validation against Cloudflare.
4. Verify `POST /register` and `POST /api/v1/register` both return HTTP 429 on the sixth request from one IP in one minute; varying IPs must still hit the shared 20/minute application limit. Verify requests without a valid Turnstile token and names containing `goo.su` or `https://...` fail validation and create no user.
5. If signup was temporarily blocked at the reverse proxy/load balancer, remove that temporary block for both `POST /register` and `POST /api/v1/register` only after staging checks, cache sharing, and mail behavior are confirmed. Do not reopen outbound SMTP ports until queued mail and the provider incident have been reviewed.
6. Rollback by redeploying the prior application release if necessary. This change has no schema migration; keep the shared rate-limit cache and do not clear it as part of rollback. A rollback restores the old registration behavior, so use an ingress block on both registration POST routes until a corrected release is available.

Targeted verification:

```bash
cd control-plane
php artisan test tests/Feature/Auth/RegistrationAbuseTest.php
php artisan test tests/Feature/Api/AuthMeTest.php tests/Feature/Auth/OAuthTest.php tests/Feature/Auth/TeamSsoTest.php
```

The incident accounts can be assessed without changes using a bounded report:

```bash
php artisan users:registration-abuse-report \
  --from='2026-10-23 00:00:00' \
  --to='2026-10-27 00:00:00'
```

This command is a dry-run report only. It lists unverified users created in the selected range whose names contain a URL/domain pattern, and shows server, project, token, and audit-row counts for operator review. It never deletes users. A report match is not authorization to delete:

1. Preserve a database backup and inspect each candidate's full account and related-record history, including teams, memberships, deployments, billing, and audit retention requirements.
2. Exclude any verified account or account with legitimate activity; obtain explicit operator approval for each exact user ID and have a second operator review the list.
3. For approved IDs only, perform the deletion in a database transaction using the existing retention process, rechecking `email_verified_at`, the report signals, and related records immediately before deletion. Do not use a blanket `whereNull(email_verified_at)` deletion.
4. Record the approved IDs and outcome without copying verification links, passwords, API tokens, or SMTP credentials into the report or logs.

For mail-provider recovery, first inspect queued and failed messages and the incident timeline; do not flush queues or blindly retry them. Review SMTP/provider access logs and rotate SMTP credentials as a precaution (the incident does not by itself establish credential compromise). Once the application and queue are clear of abusive messages, request Contabo's support team to review the abuse remediation and restore outbound mail ports. Keep verification mail on the current approved provider until Contabo confirms restoration; validate delivery to controlled addresses before resuming normal sending.

## Tests

```bash
php artisan test
./vendor/bin/pint   # optional formatting
```

## License

[AGPL-3.0-or-later](../LICENSE) — see the [root README](../README.md#license) for trademark and network-use notes.
