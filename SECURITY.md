# AutoSphere security

Report security findings privately to the repository owner. Include the affected feature, expected access restrictions, and enough detail for the maintainer to identify the issue. Use synthetic accounts and records.

## Present protections

- Sanctum cookie sessions, CSRF validation for configured first-party requests, session regeneration after sign-in, and independent throttle limits.
- Server-side ownership, role, and branch checks on protected endpoints.
- PostgreSQL exclusion constraints and row locks for vehicle occupancy.
- Transactional booking and offline payment idempotency and separate security deposit accounting.
- Guarded demo and test databases, ignored environment files, and private authorization for invoices, quotations, and uploaded operational documents.
- Structured homepage input rendered as text.

## Release work

Complete an independent security review, deploy TLS and environment-specific HTTP security headers, verify account recovery and employee security requirements, and exercise backups and restore procedures. Identity document storage, card processing, webhook verification, and provider reconciliation require separate implementation and verification before use.
