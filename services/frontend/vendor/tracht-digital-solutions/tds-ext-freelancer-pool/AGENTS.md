# AGENTS.md — tds-ext-freelancer-pool-pkg

Frontend extension for the **freelancer pool**: freelancers sign up through the public form on
tracht-digital.de, the panel lists them so a larger order can be staffed with more than one
developer. It contributes a PHP `Module` to `tds-core-frontend-api` and the `/freelancer-pool`
page and a widget to the admin product.

Read `tds-frontend-contract-pkg/AGENTS.md` and `tds-core-frontend-api/AGENTS.md` first.

## Commands

```bash
npm install --no-package-lock   # never npm ci
npm run type-check
npm run lint:primitives
npm run test:run                # vitest
npm run build                   # tsup
composer install && composer test   # phpunit
```

## Hard rules

- `POST /freelancer-pool` is a public write: keep validation, honeypot and rate limit.
- Store the IP only as a salted hash; never return it from the API.
- Consent is a literal `true`; bump `PoolEntry::CONSENT_VERSION` with the consent text.
- `DELETE` erases the row; never turn it into a soft delete.
- A failed load is an in-flow alert, never an empty list. Call the API with `apiFetch`.
- Every route change updates `php/docs/api.php`. Migrations stay in the `20261216*` band.
- Stay in the `0.1.x` line (`tds-admin-frontend` pins `^0.1.0`). Versions move via the release workflow only.
- Follows the TDS quality standard (`../tds-ops/standards/quality.md`): no AI slop, clean code.

## Topic files

| File | Read before |
|---|---|
| [docs/agents/architecture.md](docs/agents/architecture.md) | Changing routes, the model or the composition |
| [docs/agents/backend.md](docs/agents/backend.md) | Touching PHP, the public sign-up, migrations or `php/docs/api.php` |
| [docs/agents/frontend-conventions.md](docs/agents/frontend-conventions.md) | Touching any island, page or widget markup |
| [docs/agents/testing.md](docs/agents/testing.md) | Writing or changing tests |
| [docs/agents/release.md](docs/agents/release.md) | Releasing or changing CI |

Workspace rules: `../CLAUDE.md`. Cross-repo state: `../MIGRATION-STATUS.md`.
