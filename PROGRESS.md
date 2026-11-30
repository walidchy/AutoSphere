# AutoSphere development progress

The AutoSphere repository is isolated from the parent Desktop repository. The configured origin is [walidchy/AutoSphere](https://github.com/walidchy/AutoSphere).

| Area | Verified milestone |
| --- | --- |
| Foundation | Native React/Vite and Laravel setup, PostgreSQL migrations, independent demo/test databases, Sanctum sessions, and request correlation |
| Marketplace | Desktop and mobile homepage, vehicle search and availability, comparison, favorites, listing detail, promotions, and Arabic layout direction |
| Rental | Backend quotes, concurrent overlap protection, expiring holds, one-way reservations and check-in, date amendments, inspection, and scoped invoices |
| Payments | Rental Checkout and refunds verified with gateway fixtures and the Stripe SDK signature parser. Offline rental amounts, refundable vehicle deposits, and purchase payments are tracked separately |
| Sales | Inquiry tracking, appointments, sale commitment checks, revisioned quotations, purchase deposits, balance and refund recording, full-payment closeout, and scoped receipts |
| Operations | Fleet management, availability timelines, private documents, branch controls, customer and employee administration, expenses, scoped support replies, finance, homepage publishing, localized guides, FAQ entries, and review moderation |
| Accounts | Scoped inbox, language preferences, password recovery, signed email verification, and queued email delivery configuration |
| Verification | 22 PHP tests with 275 assertions, 3 frontend unit tests, and three browser journeys including a one-way reservation, the inbox, and localized publishing |
| Release preparation | Local startup and deployment notes, security scope, API reference, photo credits, and checked-in CI definitions |

See [FINAL_REPORT.md](docs/FINAL_REPORT.md) for scope, captured evidence, and remaining release work.
