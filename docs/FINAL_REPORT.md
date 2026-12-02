# AutoSphere implementation report

## Executive summary

AutoSphere currently runs as a native local demo with a PostgreSQL-backed marketplace, customer account, and staff workspace. A customer can receive a priced reservation, submit it and follow its status. Authorized staff can confirm it, record offline payments and security deposits, complete pickup and return, and issue a downloadable invoice. Fleet commitments are coordinated through PostgreSQL locks and interval constraints. The project also supports purchase inquiries, conflict-aware appointments, versioned quotations, promotions, expenses, customer support, and homepage publication.

The application has local demonstration coverage for one-way rentals, fixed-zone delivery and collection, the card ledger and verified payment webhooks, purchase settlement, account recovery, notifications, and scoped receipts. Full commercial workflow coverage remains incomplete. Comprehensive translations, logistics automation, and production document policies remain open.

| Area | Current assessment |
| --- | --- |
| Local demonstration | Verified on native PostgreSQL and desktop/mobile Chromium |
| Portfolio demonstration | The public portfolio features AutoSphere with a six-image gallery and GitHub link. The application demo runs locally. |
| Private real-business use | Requires operating policy, account security, secure file handling, and approved financial processes |
| Public commercial deployment | Requires payment, security, privacy, performance, and deployment verification |

## Architecture

```mermaid
flowchart LR
    Visitor[Customer and staff browser] --> SPA[React and Vite SPA]
    SPA -->|First-party sessions and REST| API[Laravel and Sanctum]
    API --> Domain[Pricing, availability, workflow and finance]
    Domain --> PG[(PostgreSQL)]
    Scheduler[Laravel scheduler] --> Domain
    API --> PDFs[Authorized invoice and quotation PDFs]
    API --> Media[Scoped image processing and private storage]
```

```mermaid
erDiagram
    BRANCHES ||--o{ VEHICLES : operates
    CATEGORIES ||--o{ VEHICLES : categorizes
    VEHICLES ||--o{ ALLOCATIONS : occupies
    VEHICLES ||--o{ BOOKINGS : assigned
    USERS ||--o{ BOOKINGS : requests
    BOOKINGS ||--o| ALLOCATIONS : reserves
    BOOKINGS ||--o{ BOOKING_EVENTS : tracks
    BOOKINGS ||--o{ BOOKING_CHANGES : revises
    BOOKINGS ||--o{ PAYMENTS : records
    BOOKINGS ||--o| INVOICES : issues
    VEHICLES ||--o{ SALES : offered
    SALES ||--o{ QUOTATIONS : receives
    PROMOTIONS ||--o{ PROMOTION_REDEMPTIONS : tracks
    BRANCHES ||--o{ EXPENSES : incurs
    SUPPORT_TICKETS ||--o{ SUPPORT_REPLIES : contains
```

Pricing uses integer minor units and chooses the least-cost combination of applicable daily, weekly, and monthly units. The server applies category options and a single eligible promotion, then records the quote and terms with the reservation. Rental payment entries and refundable security deposit entries use distinct transaction types. Reporting calculates net rental receipts as recorded rental payments less rental refunds. The expense margin subtracts approved operating expenses from net rental receipts. Security deposit liability is collected deposits less releases. Reports filter to the configured currency.

The current role model includes owner, branch manager, rental agent, sales agent, accountant, fleet manager, support, content manager, and customer. The owner can reach all branch records. Staff access a module based on role and its data based on branch. Customers can reach only their own rentals, invoices, support conversations, and sales quotations.

The inspected application has 44 PostgreSQL tables, 21 migrations, 128 versioned API route definitions, 61 backend application PHP files, and 43 frontend application source files.

## Workflow design

- **Rental**. Catalog availability and quotes use the same committed vehicle calendar. Owners can enable class reservations and configure postal delivery zones. Optional delivery and return collection add fixed fees and reserve vehicle travel time. Branch staff record dispatch, customer handover, collection, and return at the agency. Invoicing uses the customer collection time and odometer so driver travel stays out of rental charges. PostgreSQL rejects overlapping allocations, and pending requests hold slots for 30 minutes. Date changes retain transport fees and rerun availability and scheduling checks.
- **Sales**. Customers submit inquiries for listed vehicles. Sales staff can schedule or reschedule one-hour appointments within branch hours and issue revisioned PDFs. The calendar protects the existing slot if a reschedule fails. A customer can accept or decline an open quote. Reserving a vehicle for sale requires future commitments to be resolved. An authorized user records sale completion after recording payments and checking offline paperwork, then records delivery.
- **Fleet and finance**. Staff manage published inventory and physical vehicle commitments, including scheduled branch transfers with cost, responsibility, arrival condition, and actual departure and arrival times. Authorized roles record offline transactions, approve expenses, and export rental transaction records. Reporting reads the stored transaction data.
- **Maintenance**. Branch-scoped work orders reserve the vehicle through the shared calendar. Authorized staff record service providers, actual downtime, parts and labor costs, completed mileage, and the next service date or mileage. An in-progress order keeps the vehicle unavailable past its planned end. Returning the vehicle to service requires explicit inspection approval and notes. The history shows completed costs by currency.
- **Operations dashboard**. Fleet and rental counts update from live records and can be scoped to a branch and vehicle category. A separate chart displays scheduled pickups and returns over the next seven days or a custom range. Custom dates and the branch selection also scope recent branch activity. The dashboard controls, headings, and metric labels are available in English, French, and Arabic.
- **Media**. Authorized staff organize photographs, add alternative text, and replace an image while keeping references intact. The application stores re-encoded WebP variants and controls publication independently for listings and editorial covers. A vehicle’s first gallery image is its listing thumbnail.

## Implementation and verification

Delivery and collection, localized recovery, dashboard filters, and sales appointments are in [86b4fe2](https://github.com/walidchy/AutoSphere/commit/86b4fe22fe5b26691f904b36e26f030644c7d0f2), [c1e2308](https://github.com/walidchy/AutoSphere/commit/c1e230869f850921a4eec7e29269fac9e145db6e), [2dde445](https://github.com/walidchy/AutoSphere/commit/2dde445d0cb3389833c481157dbf981f9d1e07df), and [3bbce87](https://github.com/walidchy/AutoSphere/commit/3bbce876a32c1b3d68b85b5c28523e60b173885d). Run `git rev-parse HEAD` for the revision containing this report and the maintenance work orders. The deployed portfolio gallery is tracked in [1b697ff](https://github.com/walidchy/Walid-Chyboub/commit/1b697ff).

- **Backend**. Native PHP 8.2 and PostgreSQL 18. PHPUnit passed 40 tests and 633 assertions. Coverage includes booking concurrency, branch isolation, private files, CORS, delivery and collection, dashboard filters, sale settlement, and maintenance scheduling conflicts, release approval, and cancellation.
- **Frontend**. ESLint, TypeScript, and the production Vite build passed. Vitest passed 3 display tests.
- **Browser**. The earlier 14 Chromium scenarios passed across a preview run and targeted reruns. The maintenance scenario separately passed scheduling from fleet inventory, opening the linked calendar entry, blocking release until inspection approval, recording costs and history, and displaying the completed work order in Arabic at mobile width. The portfolio gallery uses six application screenshots. [Application screenshots](screenshots/) · [Live portfolio entry](https://walid-chyboub.vercel.app/#autosphere)
- **Dependency audits**. Composer and npm reported zero advisories in the locked dependency sets during verification.
- **Release checks**. Laravel generated configuration and route caches. The local preflight passed PostgreSQL, migration, session, queue, cache, and private storage probes. A separate database queue worker processed a synthetic job and wrote a verified cache result. Live mail, payment, and managed infrastructure checks require the target environment.
- **Performance**. Vite produced a 499.09 kB main JavaScript chunk (151.75 kB gzip). Fleet maintenance loads separately at 14.89 kB (4.81 kB gzip). Production load, network, and Core Web Vitals measurements remain open.
- **Accessibility**. Mobile and desktop navigation, dialog accessibility primitives, visible focus, RTL direction, and reduced motion are present. Screen-reader, contrast, and cross-browser audits remain open.
- **Recovery**. Primary pages show localized missing, restricted, expired-session, offline, and outage states. Recoverable failures offer a retry. A failed CSRF validation refreshes the session token once. The operations dashboard uses a metric skeleton during its first load. Unexpected API errors retain a support reference and keep internal details in server logs.

## Requirement inventory

Each numbered requirement in the brief counts once. The strict completion percentage counts only sections marked **Completed and verified**, divided by all 72 sections. This is a section count. It assigns the same weight to each section and gives no completion credit for partial functionality. The current inventory contains 5 completed and verified and 67 partially implemented sections. The strict count is 5/72, approximately 7%. External provider configuration, real SMTP, public application deployment, and hosted CI troubleshooting are deferred.

| Brief section | Status | Implementation and open work |
| --- | --- | --- |
| 1. Project mission | Partially implemented | Connected marketplace, rental, and staff operations run locally. Some commercial modules remain open. |
| 2. Technology stack | Partially implemented | React, TypeScript, Vite, Tailwind, Radix, Query, React Hook Form, Zod, Lucide, Recharts, Laravel/Sanctum, PostgreSQL, PHPUnit, Vitest, and Playwright are wired. TanStack Table, LottieFiles, and a dedicated calendar dependency remain open. |
| 3. Business model | Partially implemented | Rental, sales, offline recording, one-way return, and fixed-zone delivery and collection work. Hourly rates are available for eligible listings. Full translation and logistics automation remain open. |
| 4. Vehicle categories | Partially implemented | Owner-configurable categories include cars, utility vehicles, motorcycles, scooters, and bicycles. Rich category-specific schemas remain open. |
| 5. Roles and permissions | Partially implemented | Fixed roles and branch scoping are enforced. Owners can edit, deactivate, and reactivate employees, with session revocation on access changes. Custom permissions and multiple branch assignments per employee remain open. |
| 6. Public design | Partially implemented | Original brand, responsive layout, theme switch, and licensed illustrative photos are present. Design and accessibility verification remain limited. |
| 7. Homepage | Partially implemented | Search, featured fleet, categories, brands, agencies, map, FAQ, and newsletter are present. Localized guides, editable FAQs, and moderated reviews are available. Additional editorial sections and complete homepage CMS controls remain open. |
| 8. Listings | Partially implemented | Rent and sale search support pagination, URL filters, grid/list views, and shortlist actions. Some specialised filters and collection routes remain open. |
| 9. Vehicle details | Partially implemented | Specification panels, fullscreen image, branch details, occupied dates, and live quote work. Multi-photo galleries, video, vehicle reviews, and additional policy fields remain open. |
| 10. Comparison | Partially implemented | Side-by-side view supports three vehicles and highlights differences. Advanced features and protection-plan comparisons remain open. |
| 11. Favorites and recent views | Partially implemented | Favorites synchronize after login, and recent views are stored locally. Price and availability alerts remain open. |
| 12. Rental booking | Partially implemented | Quote, contact, terms, payment preference, hold, reference, and account tracking are connected. Confirmed rental balances support card checkout. Hosted provider tests and automated confirmation documents remain open. |
| 13. Availability | Partially implemented | Physical vehicle locks, interval exclusion, expiring holds, maintenance blocks, one-way relocation, planned transfers, class capacity, and sale checks are tested. Separate pickup preparation rules and class vehicle reassignment remain open. |
| 14. Rental states | Partially implemented | Explicit staff transitions, status history, and scheduled overdue detection are present. Verification, payment-pending, and advanced workflow states remain open. |
| 15. Pricing | Partially implemented | Exact minor units, hourly and multi-day rates, options, promotions, and fixed-zone delivery and collection fees produce immutable quote snapshots. Seasonal rates and distance-based delivery pricing remain open. |
| 16. Pickup | Partially implemented | Staff verify identity and contract acceptance, check payments, and record mileage, energy, and condition. Private handover photos and documents can be attached. Automated handover PDF generation remains open. |
| 17. Return | Partially implemented | Return, mileage and late charges, inspection status, and invoice are verified. Private return photos can be attached. Damage disputes and automatic equipment reconciliation remain open. |
| 18. Extensions and modifications | Partially implemented | Date change and active-rental extension requests support re-quote and staff conflict review. Vehicle and branch changes remain open. |
| 19. Cancellations and refunds | Partially implemented | Cancellation records reasons and releases occupancy. Authorized personnel can record bounded offline refunds. Configurable cancellation fees and review requests remain open. |
| 20. Vehicle sales | Partially implemented | Leads, branch-aware scheduling and rescheduling, quotations, negotiation, vehicle reservation, purchase deposits, payment balance, refunds, receipts, and payment-gated sale and delivery are present. Hosted purchase payment and ownership transfer documents remain open. |
| 21. Test drives | Partially implemented | Staff schedule one-hour test drives with occupancy conflict checks and customer-visible appointments. Test-drive eligibility, agent assignment, and attendance details remain open. |
| 22. Quotations | Completed and verified | Revisioned quotations, expiry, customer accept/decline, PDF access, and accepted-price checks are covered by API tests. |
| 23. Customer portal | Partially implemented | Reservations, payment and refund histories, invoices, purchase receipts, quotations, favorites, support, profiles, and an inbox are present. Private identity review and expanded notification settings remain open. |
| 24. Admin dashboard | Partially implemented | Branch- and category-scoped live fleet counts, a date-filtered pickup and return chart, recent activity, and finance reports are present. Advanced utilization, conversion, and detailed operational analytics remain open. |
| 25. Admin navigation | Partially implemented | Permission-sensitive navigation covers connected modules. The full requested module taxonomy remains open. |
| 26. Fleet CRUD | Partially implemented | Staff create, edit, publish, archive, and block vehicles with branch restrictions. Detailed operational and compliance fields remain open. |
| 27. Availability calendar | Partially implemented | Staff can inspect upcoming appointments, rentals, holds, and maintenance blocks. Day, week, and 30-day vehicle timelines support branch and category filters. Drag-and-drop scheduling and capacity visualization remain open. |
| 28. Maintenance | Partially implemented | Work orders track providers, costs, downtime, mileage, and inspection approval. Planning reserves the vehicle and starting work keeps it unavailable until approved release. Automated service reminders, work-order attachments, and expense-ledger integration remain open. |
| 29. Compliance documents | Partially implemented | Staff can upload private fleet documents and record expiry dates. Automated compliance reminders and retention controls remain open. |
| 30. Multi-branch | Partially implemented | Branch contacts, instructions, weekly hours, holidays, timed transfers, postal delivery zones, and branch scopes are present. Split shifts and general branch pricing overrides remain open. |
| 31. CRM | Partially implemented | Customer directory, support conversations, and sales pipeline are present. CRM notes, accounts, communication history, and Kanban remain open. |
| 32. Payments | Partially implemented | Offline and rental card payments and refunds use idempotency, verified Stripe events, and balance limits. Hosted sandbox execution and deployment reconciliation remain open pending merchant credentials. |
| 33. Deposits | Partially implemented | Refundable deposit collection and release are tracked separately with scoped permissions. Provider authorization holds, deductions, and disputes remain open. |
| 34. Financial PDFs | Partially implemented | Rental invoices and sales quotations are downloadable PDFs with snapshots. Other financial and compliance document types remain open. |
| 35. Expenses | Partially implemented | Branch-scoped expense records, approval, and financial aggregation work. Receipt attachments and supplier management remain open. |
| 36. Business intelligence | Partially implemented | Rental and closed sale receipts, reserved sale receipts, deposits, approved costs, charts, filtered summaries, and rental transaction CSV work. Advanced business analytics remain open. |
| 37. Promotions | Partially implemented | Owner-configurable fixed/percent coupons support branch, category, vehicle, dates, minimums, and redemption caps. Additional first-booking and referral rules remain open. |
| 38. CMS | Partially implemented | Homepage draft and publication work. Pages, guides, and FAQs support English, French, and Arabic entries, scheduled publishing, preview, and revision history. Other homepage blocks and admin settings remain open. |
| 39. Media library | Partially implemented | The scoped library supports image uploads, collections, search, alt text, two WebP variants, replacement, galleries, cover images, usage, and guarded deletion. Approved documents remain in the separate private operational records workflow. General document media management and archived image pixels for editorial revisions remain open. |
| 40. Blog | Partially implemented | Localized automotive guides support cover images, tags, title search, preview, versions, and scheduled publishing. Author assignment and categories remain open. |
| 41. Reviews | Partially implemented | Completed rental reviews require approval, with demo reviews labelled. Reviews for completed sales remain open. |
| 42. Support | Partially implemented | Customer tickets, assigned branch scopes, replies, and closure are tested. Attachments and support notifications remain open. |
| 43. Notifications | Partially implemented | Customer inbox, scoped read state, payment and operational notices, email preferences, localized queued email templates, and configurable delivery are present. Real provider delivery and advanced notification automation remain open. |
| 44. Automations | Partially implemented | Hold expiry, overdue notices, and idempotent 24-hour pickup reminders are scheduled. Document-expiry, compliance, and delivery automation remain open. |
| 45. CRUD quality | Partially implemented | Fleet, branches, categories, options, promotions, and other connected management screens work. Bulk actions and complete resource history remain open. |
| 46. Command center | Partially implemented | Ctrl+K and Command+K open grouped search with keyboard navigation, recent pages, and creation shortcuts. Vehicle, rental, rental invoice, rental payment, rental contract, customer, inquiry, maintenance, employee, and ticket results honor branch and role access. Purchase payments and documents are outside the current index. |
| 47. Motion | Partially implemented | Loading, error, empty states, and reduced-motion CSS are present. Branded Lottie animations remain open. |
| 48. Error states | Partially implemented | Custom 404 and API error states are present. Dedicated offline, maintenance, and full error recovery screens remain open. |
| 49. Responsive design | Partially implemented | Desktop and mobile Chromium tests, keyboard focus, modal focus handling, and reduced motion are present. Independent accessibility testing remains open. |
| 50. Authentication | Partially implemented | Sanctum sessions, registration, login/logout, profile preferences, local owner provisioning, signed email verification, and single-use password recovery are tested. MFA and real email delivery verification remain open. |
| 51. Application security | Partially implemented | Server authorization, CSRF, rate limits, exact balances, idempotency, audits, and dependency scans are present. Independent security verification remains open. |
| 52. Privacy and documents | Partially implemented | Invoice, quotation, and uploaded operational document access is isolated. Identity file compliance, retention, access requests, and customer data workflows remain open. |
| 53. Audit logs | Partially implemented | Rental, sales, CMS, fleet, staff access, payment, and configuration actions are logged. Owners can filter the audit viewer by action, branch, and date. Export and external retention remain open. |
| 54. Database | Partially implemented | PostgreSQL domain migrations, foreign keys, indexes, and exclusion constraints are active. Storage and broader commercial tables remain open. |
| 55. Backend architecture | Partially implemented | Laravel modular monolith with controllers, models, form validation, services, scheduler, and commands. Additional domain modules and production jobs remain open. |
| 56. REST API | Partially implemented | Versioned REST routes, scoped resources, error codes, throttles, correlation IDs, and Stripe webhooks are documented. A complete OpenAPI schema remains open. |
| 57. Frontend architecture | Partially implemented | React routes, data fetching, reusable components, forms, and chunk loading are present. Advanced tables and file workflows remain open. |
| 58. Error handling | Partially implemented | API redaction and correlation IDs, bounded connection attempts, one-time CSRF refresh, dashboard skeleton, and localized recovery states are present. Hosted error telemetry remains open. |
| 59. Performance | Partially implemented | Local production build and bundle sizes are measured. Production load, caching, and mobile network metrics remain open. |
| 60. SEO | Partially implemented | Basic page metadata, routing, and original favicon are present. Per-listing metadata, sitemap, structured data, and server rendering remain open. |
| 61. Settings | Partially implemented | Owner manages agencies, options, categories, promotions, and homepage. Currency and timezone are deployment settings. Additional runtime policies remain open. |
| 62. Exports | Partially implemented | Rental transaction CSV and printable PDFs are present. Other exports, dashboards, and PDF summaries remain open. |
| 63. Demo data | Partially implemented | 54 synthetic vehicles, historical rental receipts, three branches, staff accounts, leads, invoices, and support records are seeded. Full fixture breadth remains open. |
| 64. Testing | Partially implemented | PHPUnit, Vitest, and Playwright cover connected critical workflows. Coverage for the entire commercial brief remains open. |
| 65. Release verification | Partially implemented | Composer and npm audits and scoped business tests ran locally. Formal security review, HTTPS hardening, and restore drills remain open. |
| 66. Deployment preparation | Completed and verified | Local setup and deployment paths, health checks, queue/scheduler commands, backups, and rollback are documented. |
| 67. Recovery and monitoring | Partially implemented | Readiness, request IDs, and scheduled commands are present. Production monitoring and tested disaster recovery remain open. |
| 68. Repository structure | Completed and verified | Repository layout, ignore rules, lockfiles, CI definitions, and consolidated project documentation are present. |
| 69. Roadmap | Partially implemented | Functional slices cover multiple phases. The remaining phase requirements are tracked in this report. |
| 70. Autonomous development | Completed and verified | Development used a dedicated local database and verified milestones are tracked in the workspace. |
| 71. Screenshots | Partially implemented | Captured actual desktop, mobile, marketplace, customer, rental, and staff screens. Some requested views depend on features still open. |
| 72. Final report | Completed and verified | This report records architecture, verification, decisions, screenshots, incomplete requirements, and release blockers. |

## Operating decisions and release blockers

- The system commits a specific vehicle during the request, including for enabled classes. One-way rentals and staff transfers move inventory at recorded arrival. A planned transfer blocks incompatible bookings from departure until closure. Future reservations at the new location open after arrival.
- MAD and Africa/Casablanca are the deployment defaults. Quote dates are interpreted on the server in the business timezone. Language selection translates core navigation, search, reservation forms, authentication controls, and customer notifications. Arabic changes the document direction. Administrative workflows and some public copy still need full translation coverage.
- Delivery and collection use fixed branch-managed postal zones. Staff manually record driver milestones. Automatic routing and live driver tracking remain open. PostgreSQL sessions use UTC for booking and travel allocations. Existing stored instants were preserved during the upgrade.
- Rental balance payments have Stripe Checkout and refund support. Purchase settlement and vehicle security deposits use staff-recorded transactions. Provider sandbox execution, merchant credentials, and live reconciliation remain required for commercial launch.
- Manual identity review policies, upload scanning and retention, production email delivery, and compliance reminders remain release blockers. Account recovery and verification passed locally with fixture mail delivery.
- The invoice and quotation layouts are development templates. Business reviewers must validate the actual contracts, fees, cancellation policies, tax treatment, and privacy terms for the relevant jurisdiction.
- Production security verification, provider checks, load testing, and managed-environment restore drills remain open. The local PostgreSQL restore recovered 54 vehicles, three branches, and 33 bookings. It retained the payment and transfer tables, class and branch hours columns, and the overlap exclusion constraint.

## Local setup, files, and screenshots

See [README](../README.md) for native installation, demo sign-in, and daily commands. See [API](API.md), [deployment preparation](DEPLOYMENT.md), and [security](../SECURITY.md) for operating details. The React code and UI tests live under `frontend/`. Laravel, PostgreSQL migrations, demo fixtures, and PHP tests live under `backend/`. GitHub Actions definitions live under `.github/workflows/`.

Repository cleanup removed nine tracked scaffold files, including two stock READMEs, an unused Laravel-side Vite setup, and the empty backend favicon. The main README includes project screenshots and one set of setup instructions. The curated screenshots, lockfiles, tests, and operating documentation remain available.

Representative screenshots include the [homepage](screenshots/homepage.png), [mobile homepage](screenshots/mobile-homepage.png), [vehicle comparison](screenshots/vehicle-comparison.png), [booking review](screenshots/booking-review.png), [staff operations](screenshots/operations-dashboard.png), [rental handover](screenshots/rental-handover.png), [calendar](screenshots/availability-calendar.png), [finance](screenshots/financial-dashboard.png), and [homepage editor](screenshots/homepage-cms.png).

## Required external configuration

| Environment area | Required inputs |
| --- | --- |
| Laravel and SPA | Public HTTPS URLs, application key, cookie domain when needed, and exact first-party hosts and origins |
| Database and queue | Isolated PostgreSQL instance, role and credentials, TLS CA when required, worker process, cache configuration, and scheduled backups |
| Private attachments | Writable private shared volume, upload scanning, tested restore, and documented retention rules |
| Email verification and password recovery | Verified sender identity, supported mail transport credentials, queue worker, and a controlled test inbox |
| Rental card payments and refunds | Merchant sandbox key and matching webhook secret for hosted testing. An eligible live account and separate live secrets for production |

Stripe Checkout availability is tied to the merchant account. Morocco is absent from Stripe's supported payments merchant list reviewed for this work. MAD is listed as a presentment currency. A business operating solely in Morocco needs an eligible provider and adapter for its actual merchant account. See [payment setup](PAYMENTS.md).

## Local test credentials

| Role | Email | Password |
| --- | --- | --- |
| Customer | customer@autosphere.test | Local AUTOSPHERE_DEMO_PASSWORD |
| Owner | owner@autosphere.test | Local AUTOSPHERE_DEMO_PASSWORD |
| Rental staff | rental.agent@autosphere.test | Local AUTOSPHERE_DEMO_PASSWORD |

Set the demo password in the ignored backend environment before initial seeding. Existing local fixtures use the password already configured in that environment. See [native setup and startup](../README.md) and [deployment instructions](DEPLOYMENT.md).
