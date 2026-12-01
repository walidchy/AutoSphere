# AutoSphere security

Report security findings privately to the repository owner. Include the affected feature, expected access restrictions, and enough detail for the maintainer to identify the issue. Use synthetic accounts and records.

## Present protections

- Sanctum cookie sessions, CSRF validation for configured first-party requests, session regeneration after sign-in, and independent throttle limits.
- Server-side ownership, role, and branch checks on protected endpoints.
- PostgreSQL exclusion constraints and row locks for vehicle occupancy.
- Transactional booking and offline payment idempotency and separate security deposit accounting.
- Guarded demo and test databases, ignored environment files, and private authorization for invoices, quotations, and uploaded operational documents.
- Marketing images require an authorized upload. The service checks image format and dimensions, then generates separate WebP files. Staff previews require authorization, and public image URLs require a published reference.
- Stripe webhook signatures and payment idempotency are verified in local tests. The local demo leaves real card processing disabled.
- Structured homepage input rendered as text.

## Release work

Production release still requires an independent security review, TLS and environment-specific headers, live account recovery delivery, identity document policies, malware scanning, backups, and provider reconciliation tests. Hosted payment and email configuration are deferred.
