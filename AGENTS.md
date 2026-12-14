# AGENTS.md

`README.md` is the detailed product runbook (Spanish). This file is the compact, verified context agents need before changing code.

## Stack
- Laravel 13 / PHP 8.3. Dev uses MySQL (`guichi_restaurante`); tests always use in-memory SQLite (`phpunit.xml`) and need no MySQL.
- Vue 3 + Vite 8 + Tailwind 4 (`@tailwindcss/vite`, CSS-first in `resources/css/app.css`), shadcn-vue/Reka UI. Node 22.22+.
- Reverb + Echo for realtime, with scoped updates and no polling fallback.
- Money is integer cents, formatted as PEN. UI copy, routes and role names are Spanish. App timezone is `America/Lima`.

## Commands
- Start server + queue + Vite + Reverb: `composer run dev` (`php artisan dev:list` shows the processes).
- Build assets: `npm run build` (runs `vue-tsc` first). Rebuild after frontend changes, otherwise the UI uses stale assets or shows "Unable to locate file in Vite manifest".
- Typecheck only: `npm run typecheck`. There is no JS lint script.
- Backend tests: `php artisan test --compact`; narrow with `--filter=CashRegisterTest` or a file path.
- Frontend tests: `node --test tests/frontend/motion.test.mjs tests/frontend/service.test.mjs`. `node --test tests/frontend/` does not discover them.
- After PHP edits: `vendor/bin/pint --dirty --format agent`.

## Architecture
- All HTTP routes live in `routes/web.php`, including the `api/v1` group; there is no `routes/api.php`. Auth is session-based; Spatie roles are `mesero|cocinero|gerente|administrador`.
- Domain rules live in `app/Services/` (`DiningRoom`, `CashRegister`, `RestaurantBoard`, `SaleNotes`). Controllers validate and delegate; return `app/Http/Resources` where one exists.
- State-changing `api/v1` routes declare affected sections in `NotifyRestaurant`; it broadcasts `RestaurantUpdated` after successful writes. Do not broadcast manually.
- Frontend is vertical slices in `resources/js/features/*`, each with a `laravelRepository` port (finance is TS; the rest JS). `resources/js/app.ts` injects ports into `resources/js/app/workspace.js`, which owns realtime synchronization and alerts. Keep logic pure and importable (the Node tests import it). Payments, the finance adapter and payment/shift components are strict TS; legacy JS has `checkJs` off.
- Vite output goes to `public/build` (gitignored); use `npm run dev` or `npm run build`.

## Invariants easy to break
- Never store money as float; use integer cents. Recipe quantities are integer units/g/ml.
- A partial table payment must leave `visits.sent_to_register_at` set so the remaining balance stays in Caja; only full settlement releases tables and clears the queue.
- Every cash entry needs the currently open register shift. Closed shifts are immutable and remain in Caja history; a new shift can be opened with a new opening amount.
- Alert routing in `app/workspace.js`: new/edited tickets → Cocina; ready → Salón; bill sent → Caja (gerente/admin); served is silent. `tests/frontend/motion.test.mjs` guards this.
- `RestaurantBoard` caches catalog/recipes for 10 min under `restaurant:catalog:v2`; product writes invalidate it after commit. Stock is read live.

## Conventions
- PHP: always curly braces, constructor property promotion, explicit parameter/return types, PHPDoc array shapes, TitleCase enum keys. Create files with `php artisan make:* --no-interaction`.
- Tests: PHPUnit, feature-first, `php artisan make:test --phpunit SomeFeatureTest` (no `Feature/` prefix). Only `UserFactory` exists: most feature tests call `$this->seed()` and use the demo users (`mesero@guichi.test`, etc., local/testing only) or services directly.
- Reuse existing components (`resources/js/components`, `resources/js/components/ui`), shared utils (`resources/js/shared`) and services before adding new ones.
- `database/database.sqlite` is a stale copy from the move to MySQL; do not read or write it. Never point tests or destructive migrations at an operating database.
- Prefer Laravel Boost MCP tools (`database-schema`, read-only `database-query`, `search-docs`, `browser-logs`, `last-error`) over ad-hoc SQL. Do not create tinker or verification scripts when tests cover the behavior.
