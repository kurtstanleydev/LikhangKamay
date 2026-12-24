# LikhangKamay Project Rules

## 1. Architecture, Security & Shared Primitives
- **Laravel Boundaries:** Controllers stay slim (<50 lines/method); put business logic, queries, and mutations in `App\Services` or `App\Actions`. Validate writes via `App\Http\Requests`. Never build manual activity-log arrays in controllers—use observers or jobs.
- **Reuse Shared Primitives (No Copy-Paste):**
  - Runtime schema checks: `App\Support\SchemaCapabilities` (savepoint-safe; never scatter raw `Schema::hasColumn/hasTable`).
  - Non-blocking mail: `App\Support\SafeMailer::sendSilently()`.
  - Uploads, refunds & rollbacks: `PresignedUploadService`, `OrderRefundGatewayService`, `OrderStockRestorationService`.
  - Frontend shared hooks/UI: `useLegalAcceptanceFlow`, `useChatPolling`, `usePhoneAction`, `GoogleAuthButton`, `@/lib/motion`, `@/Components/Chat/EmojiPicker`.
- **Minimal Code & Zero Bloat:** Write the smallest amount of clean, readable code needed to solve the task. Reuse existing primitives, prefer concise idiomatic PHP/JSX over verbose boilerplate, never add speculative abstractions or dead files, and keep tests focused on high-signal invariants rather than duplicating overlapping regressions.
- **Anti-IDOR & Tenant Scoping:** Never use raw `Model::findOrFail($id)` in authenticated routes without scoping to the active user/seller (`$request->user()->...`) or enforcing a Laravel Policy (`$this->authorize(...)`).
- **Transactions, Locks & External APIs:** Wrap multi-table mutations in `DB::transaction()`. Release `Cache::lock()` in `finally` with `rescue(fn () => $lock->release(), report: false)` so post-commit PgBouncer/network blips never mask committed writes with a 500. Run external APIs (Nominatim, Lalamove, PayMongo) strictly outside transactions/row locks with 3–5s timeouts and safe fallbacks.
- **Regional Address Rules (`App\Support\CaviteAddress`):** Artisan workshops are strictly Cavite-only; buyer delivery supports Greater Luzon; wholesale suppliers support Cavite + Greater Manila Area (NCR, Laguna, Rizal, Bulacan, Batangas).
- **Inertia / React Standards:** Use `@/` (`resources/js`), `<Link>`, and `router.visit()` (never `window.location.href` for internal routes). Use `preserveScroll: true` on modal/sheet submissions and disable submit buttons while `form.processing`. Hoist `useCallback` above `useEffect` (prevents minified TDZ `ReferenceError`). Preserve array fields in `form.transform()` (`curr.proof_photos || []`). Add `onError` SVG placeholder fallbacks on images, avatars, and 3D canvases.
- **Bundle & Polling Hygiene:** Never re-add `framer-motion` or `emoji-picker-react`; keep `laravel-echo`/`pusher-js` lazy via `window.ensureEcho()`. Never statically import heavy packages (`@vladmandic/face-api`, `leaflet`, `recharts`, `@supabase/supabase-js`) into `app.jsx` or checkout chunks—use `React.lazy()` or dynamic `import()`. Guard all polling loops with `document.hidden`, offline checks, and overlap prevention.
- **Verification:** Run `rtk err php artisan test` (PHPUnit 11), `rtk err npm run test:refs`, `npx eslint <touched files>`, `node tests/Unit/*.mjs`, `rtk err npm run build`, and `rtk err php artisan platform:audit`.

## 2. Production-First Database & Serverless Constraints
- **Production is Ground Truth:** Vercel Serverless (`vercel-php@0.7.3`, `maxDuration: 30s`, 4.5MB payload limit, ephemeral FS) + Neon PostgreSQL + Supabase/S3 storage (`/media` edge proxy). Never declare work ready on local Laragon/SQLite tests alone.
- **Additive Migrations Only:** `migrate:fresh`, `migrate:reset`, and `db:wipe` are permanently banned. Never squash/delete historical migrations. Use standard ANSI types, guard with `Schema::hasColumn()`/`hasTable()`, and provide atomic `down()`.
- **PostgreSQL Strict Typing:**
  - Booleans: Never pass `1`/`0` for PostgreSQL booleans (`SQLSTATE[42804]`). Use `true`/`false` or `App\Casts\PostgresCompatibleBoolean::dbVal(...)`.
  - JSON (`data->key`): PostgreSQL casts to text (`->>`), failing integer comparisons. Branch by driver (`$driver === 'pgsql'` compares strings; MySQL checks both).
  - Analytical rollups: Include all non-aggregated columns in `GROUP BY`.
- **Defensive Production Fallbacks:** Use `->withTrashed()` on user/seller lookups in checkout, cart, browse, and order history; use `?->` and `rescue()` defaults for uninitialized settings or vacated workshops. Never call `env()` outside `config/`—always use `config(...)`.
- **Performance & Queues:** Eager-load (`with()`, `loadMissing()`), ban queries in loops, index filtered/FK/hot `status` columns, and offload bulk mail / external API dispatches to `QUEUE_CONNECTION=database`. Bound cron commands with `chunkById()` and an 8s execution guard; keep sub-daily triggers off `vercel.json`.
- **Courier Centroid Guard (`OrderLogisticsService`):** When geocoding falls back to municipality centroids, enforce min 100m separation (`CourierAddressResolver::isSameCourierLocation()`) before quoting Lalamove (0m stops return HTTP 422); prompt for an exact pin or in-house driver instead.
- **Client-Side 4.5MB Payload Shield:**
  - Multi-file forms must sum raw `File` sizes and block >4MB aggregate before Inertia `post()`.
  - Compress images on canvas (<400KB target); preview with `URL.createObjectURL()` + `URL.revokeObjectURL()` (never store giant base64 `readAsDataURL` strings in state).
  - Guard non-image attachments at 4MB client-side; upload heavy 3D/media assets directly via `PresignedUploadService` PUT.

## 3. UI/UX & Plain-Language Standard
- **Tokens & Mobile:** Earthy Tailwind tokens (`clay`, `stone`), no arbitrary CSS values, `lucide-react` SVGs only, min 44×44px touch targets, and `safe-area-inset-bottom` in modals/sheets. Allow min 2 lines on catalog card titles (no mid-word truncation), ban symbol stutters (duplicate `%`/`₱`), and reserve `ArrowUpRight` strictly for external links.
- **Minimal Copy:** Omit generic page subtitles and redundant input helper captions; reserve secondary text strictly for technical constraints (e.g., *"Max 4MB per file"*, regional bounds) and active validation errors. Never surface raw JS error names (`NotAllowedError`)—give actionable browser address-bar guidance.
- **Plain-Language UI Terms (Never Use Jargon):**
  - *Store Location / Store Distance* (not *Geofence*)
  - *Quick Face Photo / Face Check* (not *Biometric 3D Liveness Calibration*)
  - *Email Security Code* (not *OTP Code Fallback*)
  - *Product Recipe / Materials Needed* (not *Bill of Materials / BOM*)
  - *Ready-to-Sell / Crafted with Materials* (not *Resell / Manufactured*)
  - *Sales Summary* (not *Rollup Analytics*)
  - *Order Dispute Resolution* (not *Arbitration Ruling Panel*)
  - *Clocked Out (Off Duty)* / *Shift in Progress* (not *Offline • Verification Pending*)

## 4. Tech Stack & Integrations
- **Core:** Laravel 12, Inertia.js React 18 (JSX), Tailwind CSS 3, Vite 7.
- **Databases:** Local MySQL (Laragon :3306) / SQLite `:memory:` (PHPUnit); Production Neon PostgreSQL.
- **Real-Time:** Pusher (`laravel-echo`, `pusher-js`, `pusher/pusher-php-server`) with automatic Inertia polling fallback; WebSockets are UI accelerators only—critical mutations resolve via HTTP first.
- **Integrations:** PayMongo, Lalamove, Nominatim, Resend, Socialite (Google & Facebook OAuth), Sentry, Supabase Storage (S3 + `/media` proxy).
- **Session Rules:** Remote visual capture and Graphify rules are governed by `.agents/rules/remote-mode.md` and `.agents/rules/graphify.md`.
