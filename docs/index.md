# LikhangKamay Documentation Index

Welcome to the LikhangKamay Second Brain vault. This documentation map is designed to provide immediate architectural, structural, and procedural context for developers and agentic AI systems.

## Main Navigation Maps

*   **[[domain-entities|Core Domain Entities & Rules]]**: Detailed schema and business rules governing models like Users, Products, Orders, and Payroll.
*   **[[finance-vat-taxation|Finance, BIR VAT & E-Wallet Payout Architecture]]**: Philippine 12% inclusive VAT math, BIR sales invoices, tax classification profiles, and GCash/Maya disbursement architecture.
*   **[[marketing-discounts|Marketing, Discount & Shop Voucher Engine]]**: Product markdown campaigns, shop promo code vouchers, targeting rules, tier quotas, and countdown badging.
*   **[[routing-topography|Routing & Access Control]]**: Route layouts, middleware topology, and role-based permissions.
*   **[[integrations-webhooks|External Integrations & Webhooks]]** covers PayMongo checkout recovery and Lalamove v3 registration, event ordering, and delivery retries.
*   **[[ui-design-tokens|UI/UX & Design Tokens]]**: Artisan theme standards, color palettes, spacing, and guidelines to avoid automated design elements.
*   **[[erp-procurement|ERP: Procurement & Inventory]]**: Stock restocks, raw supplies, recipes, and maker-checker rules.
*   **[[erp-hr-attendance|ERP: HR & Attendance]]** covers workshop and per-employee schedules, Philippine-time clock-in, idle timeouts, and payroll calculations.
*   **[[crm-messaging|CRM: Messaging & Templates]]**: Customer chat templates, team channels, typing indicators, and threaded replies.
*   **[[email-studio|Mail Studio & Audience Broadcast]]**: Dynamic system email customization, audience targeting, variable hydration tags, and Resend driver integration.
*   **[[subscriptions-sponsorships|Subscriptions & Sponsorships]]**: Elite/Standard tier limits, PayMongo upgrades, and product retention rules.
*   **[[moderation-disputes|Moderation & Disputes]]**: Flags, dispute states, and buyer review disputes.
*   **[[logistics-fulfillment|Logistics & Fulfillment]]**: Delivery metadata, Lalamove tracking, address formats, and delivery event timeline rollups.
*   **[[system-auditing-analytics|System Auditing, Compliance & Analytics]]**: Activity logging, staff access audits, compliance agreements, capital adjustments, review moderation, and daily analytics snapshot rollups.
*   **[[scheduled-jobs|Background Commands & Scheduler]]**: Cron-scheduled operations, payment resolutions, order timeouts, and automated reminders.
*   **[[e2e-production-audit|Production End-to-End Audit & Verification Matrix]]**: Live browser automation results, Vercel serverless checks, and user journey telemetry.

## System Rules & Guidelines

*   **[[GEMINI.md|Core CLI Rules]]**: Strict architectural, coding, security, and migration standards.

## Core Code References

*   **Config Files**: [composer.json](file:///c:/laragon/www/LikhangKamay/composer.json) | [package.json](file:///c:/laragon/www/LikhangKamay/package.json) | [vite.config.js](file:///c:/laragon/www/LikhangKamay/vite.config.js)
*   **Main Entrypoints**: [web.php](file:///c:/laragon/www/LikhangKamay/routes/web.php) | [auth.php](file:///c:/laragon/www/LikhangKamay/routes/auth.php)
*   **Key Services**: [OwnerApprovalService.php](file:///c:/laragon/www/LikhangKamay/app/Services/OwnerApprovalService.php) | [OrderPaymentReconciliationService.php](file:///c:/laragon/www/LikhangKamay/app/Services/OrderPaymentReconciliationService.php) | [PayMongoService.php](file:///c:/laragon/www/LikhangKamay/app/Services/PayMongoService.php) | [LalamoveService.php](file:///c:/laragon/www/LikhangKamay/app/Services/LalamoveService.php)
*   **Application Boot**: [app.php](file:///c:/laragon/www/LikhangKamay/bootstrap/app.php)
