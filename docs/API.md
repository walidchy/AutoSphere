# REST API

Application routes are under `/api/v1`. Run `php artisan route:list --path=api/v1` for the current method and path inventory. Readiness is available at `GET /api/v1/ready`.

## Sessions

An SPA hosted on the configured first-party origin requests `GET /sanctum/csrf-cookie`. Send the decoded `XSRF-TOKEN` cookie in `X-XSRF-TOKEN` for writes and include the session cookie. Send `Accept: application/json` and the first-party Origin or Referer header.

- `POST /auth/register` accepts name, email, and password. Registration creates a customer account.
- `POST /auth/login` accepts email and password.
- `GET /auth/me` returns the current account.
- `POST /auth/logout` invalidates the session.

## Catalog and rental

- `GET /catalog/meta` returns branches, categories, brands, currency, business timezone, rental terms, and homepage copy.
- `GET /catalog` accepts URL filters including `mode`, `q`, `branch`, `category`, `brand`, `fuel`, `transmission`, `condition`, `sort`, and `page`.
- `GET /catalog/vehicles/{slug}` returns public vehicle details, applicable options, and upcoming blocked intervals.
- `GET /offers` returns active public promotions.
- `POST /catalog/quote` validates the vehicle, pickup and return branches, date range, options, and promotion. Price, options, and refundable deposit return as integer minor units.
- Quotes and booking writes accept optional `delivery` and `collection` objects with `zone_id`, `address`, and a five-digit `postcode`. The active zone must belong to the corresponding branch and match the postal prefix. Responses list fees and travel time, with street addresses available only in scoped booking details.
- Quotes and booking requests accept either `vehicle_id` or `class_category_id`. Class requests require owner opt-in for the category and assign a specific vehicle at the requested pickup branch. The service chooses the lowest daily-rate available candidate, with vehicle ID as the tie breaker. Booking locks and availability checks cover the assigned vehicle. If the total or deposit differs from the accepted quote, submission returns HTTP 409.
- `POST /customer/bookings` requires the quote inputs, a contact phone, `payment_method`, `terms_accepted`, `expected_total`, `expected_deposit`, and a UUID `request_key`. Repeat the same UUID and input after a network failure to retrieve the prior booking.
- Dates use `YYYY-MM-DDTHH:mm` in the business timezone. Each physical vehicle has a half-open occupancy interval `[start, end)` with the preparation buffer appended.
- A one-way reservation requires active pickup and return branches. A vehicle moves to the return branch at recorded check-in. Commitments at the previous location block conflicting one-way requests, and a booked relocation blocks later commitments at the original branch.
- Date-filtered catalog results, quotes, bookings, and approved date changes use the pickup and return branch’s weekly hours and dated closures in the configured business timezone. A weekly interval includes opening time and ends just before closing time.
- A successful request starts as `pending_confirmation`. It creates a short hold. Authorized staff confirm the hold before it expires.
- The customer can request a revised quote and date change at `/customer/bookings/{id}/changes`. Staff review the request under the corresponding booking at `/staff/bookings/{id}/changes/{change}/review`.
- The customer can list, view, cancel eligible bookings, and access their invoice at `/customer/bookings/{id}/invoice`. Staff use corresponding scoped `/staff/bookings` routes.
- Staff transition and transaction actions use `POST /staff/bookings/{id}/transition` and `POST /staff/bookings/{id}/payments`. Transaction writes require a UUID idempotency key.
- `GET /customer/bookings/{id}/payments` reads scoped payment and refund history. `POST /customer/bookings/{id}/checkout` starts or resumes hosted Checkout for the outstanding rental balance when configured. `/webhooks/stripe` validates the provider’s signing header against the raw request. See [Payments](PAYMENTS.md).
- `POST /customer/bookings/{id}/checkout/cancel` requests expiry and releases the outstanding checkout only after provider confirmation.
- Account holders can read or mark their own notifications under `/account/notifications`. A staff `maintenance_reminder` has `section: maintenance`, vehicle `id` and `reference`, service `kind`, an `upcoming` or `due` stage, and the recorded service targets. The inbox checks the current service schedule, vehicle branch, and staff role for every list and read operation. Account security uses scoped profile updates, signed verification links, and single-use password recovery.

## Sales and operations

- `/customer/sales` lets customers create and track inquiries for eligible listings.
- `POST /staff/sales/{id}/transition` validates lead stages and purchase conflicts. Use `status: appointment_scheduled` with a business-local `appointment_at` to schedule or reschedule a one-hour test drive or viewing. The appointment must fit the active agency’s opening hours. A rejected reschedule preserves the existing allocation.
- Customer and staff quotation endpoints are under `/customer/sales/{id}/quotations` and `/staff/sales/{id}/quotations`. Issued revisions are stored as snapshots.
- Booking and fleet record documents use authenticated multipart uploads and authorized downloads. Customer booking document lists include only documents explicitly shared with the customer.
- The support desk supports customer and branch-scoped ticket conversations and closure.
- Scoped sales payment history is available under each sale. Staff record deposits, balances, and approved refunds, and customers can download their transaction receipts. Final sale requires a settled balance.
- Staff can manage inventory, date blocks, branches, categories, rental extras, and employees through the scoped staff routes.
- `GET /staff/dashboard` accepts `branch`, `category`, and a paired `from` and `to` in `YYYY-MM-DD`. Branch and category scope the fleet and reservation figures. Pickup figures use the origin branch and returns use the destination. The date range includes both business-local calendar dates and applies to scheduled pickups, scheduled returns, and branch activity. Fleet metrics are live, and branch activity covers every category.
- `GET /staff/maintenance` lists branch-scoped work orders and total completed costs by currency. Filter by `vehicle`, `order`, `status`, or an authorized `branch`. `GET /staff/maintenance/vehicles?q=` searches candidates by fleet reference or model.
- `POST /staff/maintenance` accepts `vehicle_id`, `kind`, `title`, optional `provider`, and business-local `starts_at` and `ends_at` in `YYYY-MM-DDTHH:mm`. Planning reserves the vehicle on the shared calendar. An order can start before its window if the intervening time is clear.
- `POST /staff/maintenance/{order}/transition` accepts `status` of `in_progress`, `cancelled`, or `completed`. Cancellation requires `closure_notes`. Completion requires `closure_notes`, `inspection_passed`, `completed_mileage`, `parts_cost`, and `labor_cost` in minor units. It also accepts a future `next_service_on` and a `next_service_mileage` above the odometer reading. Starting work keeps the vehicle unavailable until approved release, even if the planned window ends. Marking an order cancelled or completed removes its calendar allocation and retains its history.
- `GET /staff/search?q=` accepts a 2–80 character search and returns up to six matches per record group. It applies the caller’s module permissions and branch visibility. Results are workspace paths and short labels, with no invoice bodies, support messages, or document contents.
- Owners manage fixed fees and travel times through `GET /staff/delivery-zones` and `POST /staff/delivery-zones/{id?}`. A null fee disables that leg. Zero enables it free of charge.
- `GET /staff/bookings?transport=1` filters reservations to deliveries and collections. `POST /staff/bookings/{booking}/transport` accepts `dispatch` or `recover` at the pickup branch and `collect` at the return branch. Collection also records the odometer, energy level, condition and customer acknowledgment.
- `GET /staff/media` searches authorized image assets by title, alternative text or collection. `POST /staff/media` accepts multipart `file`, `title`, `alt_text`, optional `collection`, and an optional `branch_id` for owners. JPEG, PNG and WebP uploads are limited to 8 MiB and 16 megapixels.
- `PATCH /staff/media/{id}` edits image metadata. `POST /staff/media/{id}/replace` uploads new image bytes while preserving references. Check `GET /staff/media/{id}/usage` before deletion. Vehicle galleries, editorial drafts, published entries and retained revisions block deletion.
- `PUT /staff/vehicles/{vehicle}/gallery` accepts up to 12 unique media IDs in the `images` array. The first image is the listing card photo. Editorial writes accept a global `cover_media_id`. Public image URLs expose only generated variants attached to a published vehicle or editorial entry.
- Owner branch writes accept `phone`, `email`, `pickup_instructions`, `return_instructions`, `closed_dates` (a list of ISO dates) and `opening_hours`. Use `null` for unrestricted weekly hours. A configured week requires all seven lowercase weekday keys, each with an `opens` and `closes` time in `HH:mm` or `null` for a closed day. Updates that conflict with an existing rental slot or sales appointment return HTTP 409.
- `GET /staff/transfers` lists planned, in-transit, arrived, and cancelled moves for the caller's branches. `GET /staff/transfers/vehicles?q=` searches available vehicles at the caller's origin. The owner can access all branches.
- `POST /staff/transfers` takes `vehicle_id`, `destination_id`, business-local `starts_at` and `ends_at`, and `cost` in integer minor units. The authenticated employee is recorded as responsible. An open transfer blocks incompatible vehicle commitments from departure until arrival or cancellation.
- `POST /staff/transfers/{id}/transition` accepts `status` of `in_transit` or `cancelled` at the origin, and `arrived` with `condition` at the destination. Arrival records the branch reassignment and puts the vehicle into cleaning for staff preparation.
- `PUT /staff/employees/{id}` changes staff access and revokes sessions when access changes. `GET /staff/audit` is owner-only and supports action prefix, branch, date, and pagination filters.
- `/staff/site` reads or updates structured homepage copy as a draft or publication.
- `/staff/finance` reads scoped recorded transactions and totals. Add `format=csv` for a transaction export.
- `/staff/expenses` creates and reviews operating costs. Approved expenses enter finance summaries.
- `/staff/promotions` configures price discounts and redemption limits.

JSON errors include an HTTP status and message. Validation errors also include field-level errors. The API sends `X-Request-Id` for correlation. Private resource failures return the appropriate 401, 403, or 404. A 409 can indicate an unavailable date range, changed quote, or idempotency mismatch.
