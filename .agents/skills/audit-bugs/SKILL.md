---
name: audit-bugs
description: System-wide read-only audit for functional logic bugs, concurrency races, memory leaks, silent error swallowing, and local-vs-prod runtime traps.
---

# System-Wide Functional & Runtime Bug Audit (`/audit-bugs`)

## 1. Guardrails
- **Strictly Read-Only:** Never call `write_file` or `edit_file`.
- **Proof-of-Work Rule:** Never mark a vector `PASS` without running a concrete inspection command or targeted `read_file` in the current session, quoting 1–2 lines with a clickable `[File#L10-L15](file:///...)` link. Unchecked vectors must be marked `UNAUDITED`.
- **Production Primacy:** Evaluate against `GEMINI.md` production ground truth (Vercel Serverless `maxDuration: 30s` / 4.5MB payload + Neon PostgreSQL + Supabase S3 `/media` + Pusher + Inertia polling).

## 2. Inspection Vectors

### V1. Silent Failures, Swallowed Errors & UX Freezes
- Empty frontend `catch` blocks or hooks that discard `error.response?.data?.message` / `errors`, leaving buttons stuck loading.
- Raw `abort(500)` or unhandled exceptions bypassing structured validation responses.
- External APIs (PayMongo, Lalamove, Nominatim, Resend) missing 3–5s timeouts, safe fallbacks, `Order::getResolvedRecipientName/ContactPhone`, or centroid collision guard (`CourierAddressResolver::isSameCourierLocation()`, min 100m).
- `resources/js/hooks/useRealtime.js`: verify `getPollKeys()` path conditions and prop names strictly match Inertia controller props (mismatched keys silently discard updates).
- Ziggy `route('...')` strings missing from `php artisan route:list` (e.g. nonexistent `seller.orders.index` instead of `orders.index`), and raw `mailto:` traps where Gmail Web compose links are expected.

### V2. Data Lifecycle, Soft-Deletes & Orphaned Entities
- Missing `->withTrashed()` on user/seller/product/driver lookups in Consumer, Seller, Admin, and Logistics flows.
- Unguarded chained null traversal (`$a->b->c` without `?->`).
- Public storefront/review queries missing hidden-review exclusions (`is_hidden = false` / `moderation_status = 'approved'`).
- Legacy PostgreSQL enum check constraints (`SQLSTATE[23514]`) left behind after `$table->string(...)->change()`.

### V3. Concurrency, Financial Precision & Domain Logic
- Shared resource mutations (stock, BOM supplies, vouchers, pickup slots, driver assignment) missing `DB::transaction()` or `lockForUpdate()`.
- Financial unit precision (peso vs centavo), division-by-zero guards (`$days > 0`), BIR 12% inclusive VAT math (`OrderFinanceService`), and GCash/Maya `09XXXXXXXXX` enforcement.
- Out-of-bounds / Null Island `(0,0)` / border coordinate edge cases in `AddressGeocodingService` and `CaviteAddress`.
- Synthetic test-data isolation (`where('is_test', false)`) across analytics, GMV, payouts, and snapshots.
- PayMongo payment confirmation arriving on an already-`Cancelled` order (`VerifyPaymongoPayments` / webhooks): must record `paid` + flag for manual refund reconciliation rather than silently dropping.
- Cashless workshop pick-up (`Pick Up` + GCash/Maya): generates 4-digit `pickup_pin` and enforces `maxLeadTime`.

### V4. Frontend Lifecycle, Real-Time & Memory Leaks
- Echo/Pusher or dynamic Supabase channels missing cleanup (`echo.leave` / `removeChannel`), uncleaned `setInterval`/`setTimeout`/window listeners, and stale closures in intervals/listeners.
- Unstopped `navigator.mediaDevices.getUserMedia` tracks (`track.stop()`) or `navigator.geolocation.watchPosition` (`clearWatch`).
- Polling loops missing `document.hidden`, offline, or overlap guards (or bypassing shared `useChatPolling`).

### V5. Inertia SPA Contracts & Queues
- Unguarded `usePage().props` destructuring, Inertia `useForm` key drift, `form.transform()` dropping array fields, unhoisted `useCallback` below `useEffect` (TDZ), modals missing `preserveScroll: true` or `clearErrors()`/`reset()` on close, and premature empty-array evaluation on lazy props (`hasMore = false` dead-ends).
- Queued jobs missing `$tries` / `$timeout`, recursive model observers, synchronous bulk mail/API loops in HTTP handlers, or unbounded `->get()` loops in cron commands (must use `chunkById()` + 8s guard).

## 3. Inspection Commands
```powershell
git grep -n -E "catch\s*\([a-zA-Z0-9_]+\)\s*\{\s*\}" -- resources/js/
git grep -n -E "\$[a-zA-Z0-9_]+->[a-zA-Z0-9_]+->[a-zA-Z0-9_]+" -- app/
git grep -n -E "\/\s*\$[a-zA-Z0-9_]+" -- app/Services/HR/ app/Services/Accounting/
git grep -n -E "form\.(post|put|patch|delete)\([^)]*\)" -- resources/js/Components/*Modal*.jsx resources/js/Components/*Drawer*.jsx
git grep -n -E "where\('status',\s*Order::STATUS_COMPLETED\)" -- app/Services/Analytics/ app/Services/Admin/
git grep -n "STATUS_CANCELLED" -- app/Console/Commands/
git grep -n -E "(retrieveCheckoutSession|createDeliveryOrder)" -- app/Console/Commands/
git grep -n -E "router\.reload\(\{\s*only:" -- resources/js/
npm run test:refs
npm run build
php artisan platform:audit
php artisan test --filter=AnalyticsTestOrderIsolationTest
php artisan test
```

## 4. Output Format
Return a domain-grouped **System-Wide Bug Audit Report** covering V1–V5 + pipeline receipts. Tag each vector **CRITICAL**, **WARNING**, **PASS** (with exact command receipt + quoted file link), or **UNAUDITED**. No decorative emojis.
