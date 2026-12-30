<div align="center">

<img src="public/images/logo.png" alt="Likhang Kamay" width="92" />

<h1>Likhang Kamay</h1>

<p><em>You can't inspect stoneware glaze through a flat JPEG — and a Cavite pottery workshop shouldn't have to run on loose notebooks.</em></p>

<p>
  <a href="https://likhang-kamay.vercel.app"><strong>Visit the Marketplace</strong></a>
  &nbsp;&middot;&nbsp;
  <a href="#lifecycle-of-a-ceramic-piece">Lifecycle</a>
  &nbsp;&middot;&nbsp;
  <a href="#five-role-ecosystem">Ecosystem</a>
  &nbsp;&middot;&nbsp;
  <a href="#serverless--dual-db-engineering">Engineering</a>
  &nbsp;&middot;&nbsp;
  <a href="#local-setup">Local Setup</a>
</p>

<table>
  <tr>
    <td><img src="public/images/demo/products/vase-cover.png" alt="Handcrafted Ceramic Vase" height="165" /></td>
    <td><img src="public/images/demo/products/bowl-cover.png" alt="Artisan Clay Bowl" height="165" /></td>
    <td><img src="public/images/demo/products/mug-cover.png" alt="Handmade Pottery Mug" height="165" /></td>
  </tr>
</table>

</div>

---

**Likhang Kamay** pairs an interactive **WebGL 3D ceramic marketplace** with a **multi-tenant Artisan Studio ERP** built for Cavite claywork workshops, regional wholesale material suppliers, and Greater Luzon buyers.

## Lifecycle of a Ceramic Piece

```text
  1. RAW CLAY & GLAZE      Artisan links product recipes (SyncProductRecipes) and orders
                           bulk clay/glaze from verified Cavite/GMA suppliers (B2B Supply Hub)
                                          │
  2. 3D TURNTABLE UPLOAD   Workshop uploads validated .glb / .gltf bundles directly to S3
                           via PresignedUploadService (bypassing 4.5 MB serverless limits)
                                          │
  3. 360° BUYER INSPECTION Shopper orbits texture & form in Three.js / R3F, negotiates
                           custom commissions in real-time chat, checks out via PayMongo
                                          │
  4. CAVITE-SAFE DISPATCH  OrderLogisticsService quotes Lalamove (with 100m centroid guard)
                           or routes to an in-house workshop driver with live tracking
                                          │
  5. STUDIO LEDGER & HR    Staff clock-in (face check), automated payroll runs, settlements,
                           margin analytics, and verified-purchase reviews close the loop
```

## Five-Role Ecosystem

```mermaid
flowchart TB
  Buyer["Buyer<br/>3D Viewer · Checkout · Chat · Verified Reviews · Disputes"]
  Artisan["Artisan Owner<br/>Catalog · 3D Studio · POS · HR & Payroll · Accounting"]
  Staff["Workshop Staff<br/>Attendance · Orders · Driver Dispatch · Team Channels"]
  Supplier["Wholesale Supplier<br/>B2B Clay & Glaze Catalog · Material Fulfillment"]
  Admin["Super Admin<br/>Artisan KYC · Moderation · Payouts · Resend Email Studio"]

  Core["Laravel 12 + Inertia React 18 Core<br/>Neon PostgreSQL (Prod) · MySQL / SQLite (Local)"]
  Ext["PayMongo · Lalamove · Pusher · Resend · Supabase S3 · Nominatim · Sentry"]

  Buyer & Artisan & Staff & Supplier & Admin --> Core <--> Ext
```

## Core Studio & Marketplace Modules

- **Interactive 3D Inspection (`Three.js`, `@react-three/fiber`, `@react-three/drei`)** — Real-time orbit/zoom on `.glb`/`.gltf` meshes with seller-side bundle validation (`ThreeDManagerController`).
- **Artisan ERP (`app/Actions/Seller/`)** — Shift clock-in attendance gating, quick face check (`@vladmandic/face-api`), document OCR (`tesseract.js`), automated payroll linked to accounting ledgers, recipe-driven procurement, and POS counter orders.
- **Commerce & Subscriptions** — PayMongo Card/GCash/Maya checkout with HMAC webhook verification, tiered artisan plans (`Free`, `Standard`, `Elite`), vouchers, discounts, and automated stock reservation/rollback.
- **Real-Time Collaboration** — Pusher / Laravel Echo (lazy-loaded with automatic Inertia polling fallback) for buyer negotiation chat and role-scoped internal studio channels, plus an admin Resend Email Studio.

## Serverless & Dual-DB Engineering

| Engineering Choice | How It Works |
| :--- | :--- |
| **Serverless Production** | Runs on Vercel PHP (`vercel-php`) + **Neon PostgreSQL** + **Supabase S3** behind an edge `/media` proxy while remaining locally runnable on MySQL / SQLite. |
| **Dual-Database Parity CI** | Every push validates MySQL & PostgreSQL compatibility (`php artisan db:verify-dual`), handling strict PG boolean typing (`PostgresCompatibleBoolean`) and JSON casts. |
| **Regional Domain Rules** | `CaviteAddress` scopes workshops to Cavite, buyers to Greater Luzon, and wholesale suppliers to Cavite + Greater Manila Area. |
| **Security & Tenant Isolation** | 5-role RBAC middleware, `EnforceSingleDeviceSession`, Google/Facebook OAuth, XSS sanitization, and strict anti-IDOR ownership checks. |

## Local Setup

```bash
git clone https://github.com/kurtstanleydev/LikhangKamay.git
cd LikhangKamay
composer setup        # Installs PHP & JS deps, copies .env, generates key, migrates, builds
composer dev          # Starts Laravel server, queue worker, scheduler, logs & Vite
```

```bash
php artisan test              # PHPUnit 11 suite
php artisan db:verify-dual    # MySQL / PostgreSQL parity verification
php artisan platform:audit    # Platform integrity diagnostics
npm run lint                  # ESLint across resources/js
```
