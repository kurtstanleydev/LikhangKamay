<div align="center">

<img src="public/images/logo.png" alt="Likhang Kamay" width="96" />

<h1>Likhang Kamay</h1>

<p><strong>Clayworks Studio ERP &amp; Interactive 3D E-Commerce Marketplace for Cavite Artisans</strong></p>

<p>
  <a href="https://likhang-kamay.vercel.app"><strong>Live Marketplace</strong></a>
  &nbsp;&middot;&nbsp;
  <a href="#platform-ecosystem">Platform Ecosystem</a>
  &nbsp;&middot;&nbsp;
  <a href="#engineering-highlights">Engineering</a>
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

Handmade pottery loses its soul in flat product thumbnails, and local claywork studios lose hours every week juggling spreadsheets for raw clay stock, staff shifts, couriers, and buyer negotiations. **Likhang Kamay** unites a **WebGL 3D ceramic marketplace** with a **multi-tenant artisan ERP** engineered specifically for Cavite pottery workshops, wholesale material suppliers, and Greater Luzon buyers.

## Platform Ecosystem

```mermaid
flowchart TB
  Buyer["Buyer<br/>3D Inspection · Cart · Checkout · Chat · Disputes"]
  Artisan["Artisan Owner<br/>Catalog · 3D Studio · POS · HR & Payroll · Accounting"]
  Staff["Workshop Staff<br/>Attendance · Orders · In-House Delivery · Team Chat"]
  Supplier["Wholesale Supplier<br/>B2B Clay & Glaze Catalog · Material Orders"]
  Admin["Super Admin<br/>Artisan KYC · Moderation · Payouts · Email Studio · Policies"]

  Core["Laravel 12 + Inertia React 18 Core<br/>Dual-DB: Neon PostgreSQL (Prod) / MySQL (Local)"]
  Ext["Integrations<br/>PayMongo · Lalamove · Pusher · Resend · Supabase S3 · Nominatim"]

  Buyer --> Core
  Artisan --> Core
  Staff --> Core
  Supplier --> Core
  Admin --> Core
  Core <--> Ext
```

## Key Capabilities

### 3D Ceramic Inspection & Storefront
- **Interactive WebGL 3D Viewer** — Buyers orbit, zoom, and inspect glazes, clay grain, and form on `.glb`/`.gltf` meshes powered by `Three.js`, `@react-three/fiber`, and `@react-three/drei`.
- **Seller 3D Asset Studio (`ThreeDManagerController`)** — Validated 3D model bundle uploads pushed directly to object storage via `PresignedUploadService` to stay clear of serverless payload ceilings.
- **Custom Commissions & Verified Reviews** — Direct buyer-to-artisan negotiation chat, paginated verified-purchase reviews with photo proof, and dispute arbitration workflows.

### Artisan Studio ERP
- **HR, Attendance & Payroll** — Shift scheduling, clock-in/out attendance gating (`EnsureStaffAttendanceActive`), face-check verification (`@vladmandic/face-api`), document OCR (`tesseract.js`), and automated payroll runs linked to accounting ledgers.
- **Recipe-Driven Inventory & B2B Supply Hub** — Map finished pottery products to raw materials (`SyncProductRecipes`), request restocks from regional clay/glaze suppliers (`B2BSupplyHubController`), and track stock reservations across POS and online orders.
- **Financial Ledgers & Subscriptions** — Margin and expense analytics (`Recharts`), settlement reports, voucher/discount engines, and multi-tier PayMongo artisan subscriptions (`Free`, `Standard`, `Elite`) with lifecycle cron automation.

### Regional Commerce, Payments & Logistics
- **PayMongo Payments & Webhooks** — Card, GCash, and Maya checkout with webhook signature verification (`PaymongoWebhookController`), refund gateway orchestration, and automatic stock rollback.
- **Lalamove & In-House Dispatch** — Coordinate-based shipping quotes with Cavite/Greater Luzon address rules (`CaviteAddress`), a 100m centroid separation guard (`OrderLogisticsService`) to prevent invalid courier quotes, and an in-house driver delivery workflow.
- **Real-Time Communication & Email Studio** — Role-scoped internal team channels + buyer chat via Pusher (`laravel-echo`, lazy-loaded with automatic polling fallback), plus an admin Resend template studio.

## Engineering Highlights

- **Serverless Production Architecture:** Runs on Vercel Serverless PHP (`vercel-php`) backed by **Neon PostgreSQL** and **Supabase S3** (behind an edge `/media` proxy), while remaining 100% runnable locally on Laragon MySQL and SQLite `:memory:` for PHPUnit.
- **Dual-Database Parity CI:** Every push validates MySQL + PostgreSQL compatibility (`php artisan db:verify-dual` and `.github/workflows/dual-database-compatibility.yml`), handling PostgreSQL strict boolean typing (`PostgresCompatibleBoolean`) and JSON casting cleanly.
- **Slim Controllers & Atomic Writes:** Business logic lives in dedicated `app/Actions/` and `app/Services/` classes; multi-table mutations wrap in `DB::transaction()` with lock-safe cleanup and external HTTP calls strictly outside transaction locks.
- **Security Hardening:** Role middleware across five boundaries (`super_admin`, `artisan`, `staff`, `supplier`, `buyer`), `EnforceSingleDeviceSession`, Google/Facebook Socialite OAuth, XSS sanitization, and anti-IDOR tenant scoping.

## Technology Stack

| Layer | Stack |
| :--- | :--- |
| **Backend** | PHP `8.2+`, Laravel `12`, Inertia.js `2`, Ziggy, Socialite, DomPDF, Sentry |
| **Frontend** | React `18`, Vite `7`, Tailwind CSS `3` (`clay`, `stone`), Headless UI, Lucide |
| **3D & Specialized UI** | `three`, `@react-three/fiber`, `@react-three/drei`, `recharts`, `leaflet`, `@vladmandic/face-api`, `tesseract.js` |
| **Data & Realtime** | Neon PostgreSQL / MySQL, Supabase S3 (`flysystem-aws-s3-v3`), Pusher / Laravel Echo, Resend |

## Local Setup

### Prerequisites
- PHP `8.2+` & Composer
- Node.js `18+` & npm
- MySQL or PostgreSQL (or SQLite for rapid local testing)

### Install & Run

```bash
git clone https://github.com/kurtstanleydev/LikhangKamay.git
cd LikhangKamay
composer setup
```

`composer setup` installs PHP dependencies, copies `.env.example` to `.env`, generates the app key, runs migrations, installs npm packages, and builds assets.

Start the local stack (Laravel server, queue worker, scheduler, and Vite):

```bash
composer dev
# or run server + queue + Vite via npm:
npm run dev:all
```

### Verification & Testing

```bash
php artisan test              # PHPUnit 11 feature & unit test suite
php artisan db:verify-dual    # MySQL / PostgreSQL parity audit
php artisan platform:audit    # Platform integrity & configuration diagnostics
npm run lint                  # ESLint across resources/js
npm run test:refs             # Frontend reference verification
```
