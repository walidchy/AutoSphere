import type { MaintenanceKind } from './maintenanceCopy'

export type User = { id: number; name: string; email: string; role: string; branch_id: number | null; active: boolean; phone?: string | null; locale: 'en' | 'fr' | 'ar'; email_updates: boolean; email_verified_at: string | null }
export const branchDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as const
export type BranchDay = typeof branchDays[number]
export type Branch = {
  id: number; name: string; city: string; address: string; latitude: string | null; longitude: string | null; active: boolean
  phone: string | null; email: string | null; pickup_instructions: string | null; return_instructions: string | null
  opening_hours: Record<BranchDay, { opens: string; closes: string } | null> | null; closed_dates: string[] | null
}
export type Category = { id: number; name: string; slug: string; class_reservations: boolean }
export type Content = { title: string; subtitle: string; collection_heading: string; story_heading: string; story_body: string }
export type MediaPhoto = { id: string; title: string; alt: string; small: string; large: string }
export type MediaAsset = MediaPhoto & { branch_id: number | null; collection: string | null; width: number; height: number; created_at: string }
export type TransportLeg = 'delivery' | 'collection'
export type DeliveryZone = { id: number; branch_id: number; name: string; postal_prefix: string; delivery_fee: number | null; collection_fee: number | null; travel_minutes: number; active?: boolean }
export type TransportInput = Partial<Record<TransportLeg, { zone_id: number; address: string; postcode: string }>>
export type TransportDetails = Partial<Record<TransportLeg, { address: string; postcode: string; recorded_at: string | null }>>
export type Meta = { branches: Branch[]; categories: Category[]; brands: string[]; demo: boolean; currency: string; timezone: string; business_date: string; terms: string; homepage: Partial<Content>; verify_email: boolean; email_delivery: boolean; delivery_zones?: DeliveryZone[] }
export type Vehicle = {
  id: number; branch_id: number; category_id: number; reference: string; slug: string; brand: string; model: string; year: number;
  condition: 'new' | 'used'; transmission: string | null; fuel: string | null; seats: number | null; mileage: number;
  daily_rate: number | null; hourly_rate: number | null; weekly_rate: number | null; monthly_rate: number | null; sale_price: number | null;
  deposit: number; buffer_minutes: number; status: string; published: boolean; featured: boolean; image: string | null; image_alt?: string | null; description: string | null;
}
export type RentalOption = { id: number; category_id: number | null; name: string; price: number; per_day: boolean; active: boolean }
export type Quote = { currency: string; days: number; hours?: number; base: number; options: { id: number; name: string; amount: number }[]; total: number; deposit: number; included_km: number; discount?: number; promotion?: { id: number; name: string; code: string }; transport?: Partial<Record<TransportLeg, { name: string; fee: number; minutes: number }>> }
export type Booking = { id: number; reference: string; vehicle: Vehicle; user_id: number; branch_id: number; return_branch_id: number; requested_category_id: number | null; phone: string; starts_at: string; ends_at: string; status: string; price_snapshot: Quote; payment_method: string; terms_snapshot: { rental: string } }
export type Lead = { id: number; reference: string; brand: string; model: string; kind: string; status: string; branch_id: number; appointment_at: string | null; message: string | null }
export type Ticket = { id: number; subject: string; message: string; status: string; branch_id: number | null }
export type Page<T> = { data: T[]; current_page: number; last_page: number; total: number }
export type CalendarEntry = { id: number; vehicle_id: number; work_order_id: number | null; kind: string; starts_at: string; ends_at: string; label: string | null; brand: string; model: string; reference: string; branch_id: number }
export type BookingChange = { id: number; starts_at: string; ends_at: string; reason: string; status: string; review_notes: string | null; price: Quote }
export type BookingDetail = { booking: Booking; events: { from_status: string; to_status: string; created_at: string }[]; balance: { paid: number; held: number }; invoice: string | null; changes: BookingChange[]; business_dates: { starts_at: string; ends_at: string }; transport: TransportDetails }
type NotificationDetails =
  | { section: 'booking' | 'sale' | 'support'; id: number; reference?: string; status?: string; pickup_at?: string }
  | { section: 'maintenance'; id: number; reference: string; kind: MaintenanceKind; stage: 'upcoming' | 'due'; next_service_on: string | null; next_service_mileage: number | null }

export type InboxNotice = { id: string; type: string; data: NotificationDetails; read_at: string | null; created_at: string }
