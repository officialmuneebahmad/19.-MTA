# Day 01 — Critical Security Remediation

## Summary

Removed supplier credential literals and credential-producing fallback paths from the working tree, moved runtime configuration to environment variables or a protected PHP config file outside the document root, restored TLS verification, rejected arbitrary supplier hosts, disabled redirect following, sanitized diagnostics, and retired the legacy public diagnostic script. No credentials are included here.

## Issues and implementation

- Supplier token literals had existed in local config, sample config, sync fallback logic, database seed/migration code, post-deploy setup, and the root `api-check.php` diagnostic utility. All known working-tree copies were removed. The root diagnostic endpoint now returns HTTP 410 and does not bootstrap the application.
- `app/config.php` reads `MTA_*` environment variables and optionally merges a PHP array from `MTA_PRIVATE_CONFIG_FILE`; the default is a `mta-private/config.php` sibling of the document root. It refuses a protected file resolved inside the public document root. The application no longer falls back to `config.sample.php`. The sample contains replacement placeholders only and is documentation, not runtime configuration.
- Supplier credentials are read only from protected configuration (`supplier.token` / `MTA_SUPPLIER_TOKEN`); the settings table is no longer a supplier credential source. Missing token fails closed. No database data was altered.
- Supplier URLs must use HTTPS on `api.computerzone.pk` and port 443/default. cURL enables `CURLOPT_SSL_VERIFYPEER` and `CURLOPT_SSL_VERIFYHOST => 2`, uses the host CA store, and does not follow redirects. No insecure fallback exists. A redirect response is treated as a failed request.
- Connection-test output contains only success and product count. Browser messages are generic. Server logs include redacted status / cURL numeric error codes, never response bodies, headers, tokens or cURL error strings.
- `api-check.php` previously exposed supplier diagnostics/settings and destructive POST actions without suitable protection. It is inert (410) now.

## Files investigated

`app/config.php`, `app/config.sample.php`, `app/bootstrap.php`, `app/Services/SupplierSyncService.php`, `app/Admin/SyncController.php`, `app/Core/Database.php`, `app/cli/post_deploy.php`, `app/database/seed_settings.sql`, `api-check.php`, `.htaccess`, `.gitignore`, `tests/SyncTest.php`, `tools/mock_supplier/`, and repository text files for the known legacy token literals.

## Files modified

`.gitignore`, `api-check.php`, `app/Admin/SyncController.php`, `app/Core/Database.php`, `app/Services/SupplierSyncService.php`, `app/bootstrap.php`, `app/cli/post_deploy.php`, `app/config.php` (ignored local runtime config), `app/config.sample.php`, `app/database/seed_settings.sql`, plus `tests/CriticalSecurityRemediationTest.php` and this report.

## Tests and verification

Run `php tests/CriticalSecurityRemediationTest.php` and PHP lint on modified PHP files. The test uses reflection and static source assertions, does not instantiate the DB or issue any network request. The existing `tests/SyncTest.php` was run with `MTA_DB_DRIVER=sqlite`, `MTA_SQLITE_PATH` set to a disposable temporary database, and no production config injected. It imports only the checked-in mock feed into that isolated DB. No real supplier synchronization was run. The initial regression run caught an overly generic sync error for the safe truncation guard; the code was adjusted to retain a fixed, non-sensitive safety-abort message and the suite was rerun.

Repository text scan found no remaining occurrences of the known legacy token literals. This is not proof that no other unknown credentials exist, and Git history still contains previously committed values. Database settings may also contain old values; this change intentionally did not read or modify production/local DB records, and application code no longer consumes that setting for authentication.

## Hosting configuration requirements

Preferred: configure environment variables in the cPanel/PHP-FPM/Apache account configuration if supported: `MTA_DB_DRIVER=mysql`, `MTA_DB_HOST`, `MTA_DB_PORT`, `MTA_DB_NAME`, `MTA_DB_USER`, `MTA_DB_PASSWORD`, `MTA_APP_URL`, `MTA_APP_KEY`, `MTA_SUPPLIER_API_URL=https://api.computerzone.pk/products`, `MTA_SUPPLIER_AUTH_FORMAT=raw` (or `bearer` per supplier contract), and `MTA_SUPPLIER_TOKEN`. Do not set secrets in `.htaccess`, source code, public files, or shell history.

If cPanel cannot supply environment variables, create `/home/<account>/mta-private/config.php` outside `public_html` and return the existing nested configuration structure (`app`, `db`, `supplier`, `pricing`, `delivery`). Set restrictive owner-only permissions (for example `0600`) and directory permissions `0700`, with ownership matching the PHP account. Set `MTA_PRIVATE_CONFIG_FILE` to its absolute path if it is not at the default. The PHP runtime account must be able to read the file; confirm this with hosting support. `.cpanel.yml` currently deploys `app/` outside `public_html`; preserve that separation. Never put the replacement token in a control-panel field that is rendered to the storefront.

The host must have an up-to-date trusted CA bundle and outbound HTTPS access to `api.computerzone.pk:443`. If cURL reports certificate/CA errors, ask hosting support to repair the CA store; do not disable verification. Non-200 and redirect responses fail by design.

## Manual actions required

1. Rotate/revoke the Computer Zone API token with the supplier; any previously committed value must be considered exposed. Enter the replacement only in protected hosting configuration.
2. Generate a new high-entropy application key and configure `MTA_APP_KEY` / `app.key`. Source search found no application-key use in signing/encryption; admin TOTP uses its own per-user secret. This suggests rotating the app key alone does not invalidate PHP sessions or signed application data in this codebase, but review any deployment-only integrations before rotation. Session cookie name/domain changes are not part of this remediation.
3. Rotate database credentials if they were committed elsewhere or are shared with the exposed deployment; set the new DB user/password only in protected config and update cPanel DB grants as needed.
4. Review and manually remove stale `supplier_token` values from database settings after taking an approved backup. No database cleanup was performed here.
5. Review supplier access logs after token rotation and confirm the supplier accepts the currently configured raw/Bearer authorization format.

## Git history and deployment

Do not rewrite history automatically. Once current source is reviewed and backed up, coordinate with every contributor and CI/deployment maintainer, pause pushes, and use an approved repository-secret cleanup plan (for example `git filter-repo`) only after all credentials are rotated. Force-pushing rewritten history disrupts clones, open branches, tags, forks, and automation; contributors must reclone or carefully reset, and old clones can reintroduce leaked objects.

No commit or deployment was made. For deployment, first provision rotated secrets and verify CA support in staging, deploy this source through the normal reviewed process, run the offline checks and a controlled admin connection test (read-only feed request), then observe logs. Do not use `purge-and-sync` or `api-check.php`. Rollback should restore the prior application release only after confirming it does not restore exposed credentials or disabled TLS; keep rotated secrets in place and do not roll back to a credential-bearing config.

## Remaining risks

- Previously exposed credentials remain in Git history until repository owners perform coordinated history cleanup; rotation is required regardless.
- Existing database rows may retain old supplier token values but are no longer read by sync code; no DB records were changed.
- Runtime production config is ignored by Git and must be provisioned manually before deployment. Current deployed configuration may differ from this checkout.
- Only Computer Zone's fixed HTTPS host is accepted. If the supplier changes host, update the allowlist only after verifying the official endpoint.
- Existing remote image processing still depends on the host CA store; it carries no supplier Authorization header. Its URL/dimension limits are outside this critical supplier credential remediation.
- No production operation or live supplier call was performed.
