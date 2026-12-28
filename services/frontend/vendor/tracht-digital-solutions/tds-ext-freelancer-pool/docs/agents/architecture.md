# Architecture

## What it does

Freelancers sign up through the public form on tracht-digital.de (`/freelancer-netzwerk/`,
`/en/freelancer-network/`). Each sign-up becomes a `freelancer_pool_entry`. The panel lists the
entries, so a larger order can be staffed with more than one developer later: filter by status,
search, keep an internal note, erase on request.

## Shape

| Path | Role |
|---|---|
| `src/index.ts` | The `defineExtension({...})` manifest: permissions, nav, widget, route, i18n |
| `pages/Index.astro` | The `/freelancer-pool` page shell |
| `islands/PoolList.tsx` | List, filter, search, status, note, delete |
| `islands/poolEntry.ts` | Entry type, labels, date and link formatting |
| `widgets/Widget.astro`, `islands/WidgetBody.tsx` | Dashboard tile: count of new sign-ups |
| `php/src/FreelancerPoolModule.php` | The backend `Module` and its routes |
| `php/src/Domain/PoolEntry.php` | Validation of the public form |
| `php/src/Domain/PoolRepository.php` | Storage |
| `php/db/migrations/*` | Band `20261216*`, class names start with `FreelancerPool` |
| `php/docs/api.php` | One entry per mounted route |

## Routes

| Method and path | Who |
|---|---|
| `POST /freelancer-pool` | public (landing page form) |
| `GET /freelancer-pool/summary`, `GET /freelancer-pool/entries` | `freelancer-pool:read` |
| `PATCH` / `DELETE /freelancer-pool/entries/{id}` | `freelancer-pool:write` |

Statuses: `new`, `contacted`, `archived`.

## Composition

Enabled in `tds-core-frontend-api` (`Modules::enabled()`), the gateway's `_assemble.yml` and
`tds-admin-frontend` (`astro.config.mjs`, `package.json`).
