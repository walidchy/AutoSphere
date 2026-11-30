# AutoSphere development progress

The AutoSphere repository is isolated from the parent Desktop repository. The configured origin is [walidchy/AutoSphere](https://github.com/walidchy/AutoSphere).

| Area | Verified milestone |
| --- | --- |
| Foundation | Native React/Vite and Laravel setup, PostgreSQL migrations, independent demo/test databases, Sanctum sessions, and request correlation |
| Marketplace | Desktop and mobile homepage, vehicle search and availability, comparison, favorites, listing detail, promotions, and Arabic layout direction |
| Rental | Backend quotes, optional hourly pricing, concurrent overlap protection for vehicle and class reservations, expiring holds, one-way reservations and check-in, date amendments, inspection, and scoped invoices |
| Payments | Rental Checkout, provider-confirmed cancellation, and refunds verified with gateway fixtures and the Stripe SDK signature parser. Offline rental amounts, refundable vehicle deposits, and purchase payments are tracked separately |
| Sales | Inquiry tracking, appointments, sale commitment checks, revisioned quotations, purchase deposits, balance and refund recording, full-payment closeout, and scoped receipts |
| Operations | Fleet management, availability timelines, timed branch transfers, branch contact and instructions, weekly hours and holiday closures, private documents, customer and employee administration, expenses, scoped support replies, finance, homepage publishing, localized guides, FAQ entries, and review moderation |
| Accounts | Scoped inbox, language preferences, password recovery, signed email verification, pickup reminders, and queued email delivery configuration |
| Staff access | Account editing and deactivation, session revocation, owner-only audit search, and a keyboard-accessible search palette with branch and role scopes |
| Verification | 31 PHP tests with 414 assertions, 3 frontend unit tests, and eight browser journeys including one-way reservations, class reservations, staff deactivation, branch transfer, holiday scheduling, and keyboard search |
| Release preparation | Local startup and deployment notes, security scope, API reference, photo credits, and checked-in CI definitions |

See [FINAL_REPORT.md](docs/FINAL_REPORT.md) for scope, captured evidence, and remaining release work.
