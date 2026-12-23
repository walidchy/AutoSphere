import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, CalendarDays, CarFront, FileDown, Headphones, Heart, LayoutDashboard, LogOut, UserRound } from 'lucide-react'
import { Link, NavLink, Navigate, Outlet, useLocation, useParams, useSearchParams } from 'react-router-dom'
import { api, useMeta, useSession } from './api'
import { BookingChangePanel } from './BookingChangePanel'
import { DocumentPanel } from './DocumentPanel'
import { useLocale } from './locale'
import { useCommerceCopy } from './commerceCopy'
import { fleetPhoto } from './photos'
import { PaymentHistory } from './PaymentHistory'
import { ReviewForm } from './Content'
import { SalesQuotations } from './SalesQuotations'
import { SalePayments } from './SalePayments'
import { TransportPanel } from './RentalTransport'
import { PageState } from './PageState'
import { useTransportCopy } from './transportCopy'
import type { Booking, BookingDetail, Lead, Page, TransportDetails, User } from './types'
import { dateLabel, ErrorBox, Field, Loading, money, Paging, Select, Status } from './ui'
import { QuoteSummary } from './QuoteSummary'

export const roles = {
  booking: ['owner', 'branch_manager', 'rental_agent', 'accountant', 'support'],
  rental: ['owner', 'branch_manager', 'rental_agent'],
  payment: ['owner', 'branch_manager', 'rental_agent', 'accountant'],
  finance: ['owner', 'accountant'],
  expenses: ['owner', 'accountant', 'branch_manager'],
  fleet: ['owner', 'branch_manager', 'fleet_manager'],
  media: ['owner', 'branch_manager', 'fleet_manager', 'content_manager'],
  calendar: ['owner', 'branch_manager', 'fleet_manager', 'rental_agent', 'sales_agent'],
  sales: ['owner', 'branch_manager', 'sales_agent', 'accountant'],
  customers: ['owner', 'branch_manager', 'rental_agent', 'support'],
  site: ['owner', 'content_manager'],
  owner: ['owner'],
  support: ['owner', 'branch_manager', 'support'],
}

export function SignOut() {
  const label = useCommerceCopy()
  const mutation = useMutation({
    mutationFn: () => api('/auth/logout', { method: 'POST' }),
    onSuccess: () => window.location.replace('/'),
  })
  return <><button className="button outline" disabled={mutation.isPending} onClick={() => mutation.mutate()}><LogOut size={16} />{label('signOut')}</button><ErrorBox error={mutation.error} /></>
}

const verificationCopy = {
  en: ['Verify your email to continue with bookings and inquiries.', 'Send verification email', 'Verification email requested.'],
  fr: ['Vérifiez votre adresse e-mail pour réserver ou envoyer une demande.', 'Envoyer l’e-mail de vérification', 'E-mail de vérification demandé.'],
  ar: ['أكد بريدك الإلكتروني للمتابعة بالحجز أو إرسال طلب.', 'إرسال رسالة التحقق', 'تم طلب إرسال رسالة التحقق.'],
}

function VerificationNotice() {
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const { locale } = useLocale()
  const verify = useMutation({ mutationFn: () => api('/auth/verify-email', { method: 'POST' }) })
  if (!meta?.verify_email || !user || user.email_verified_at) return null
  const [text, send, sent] = verificationCopy[locale]
  return <div className="notice verify-notice">
    <div className="stack"><p>{text}</p><ErrorBox error={verify.error} />
      {verify.isSuccess ? <p role="status">{sent}</p> : <button className="button outline" disabled={verify.isPending} onClick={() => verify.mutate()}>{send}</button>}
    </div>
  </div>
}

export function AccountShell() {
  const { data: user, isPending, error, refetch } = useSession()
  const { locale, t } = useLocale()
  const location = useLocation()
  if (isPending) return <main className="wrap page-standard"><Loading /></main>
  if (error) return <PageState error={error} retry={() => { void refetch() }} />
  if (!user) return <Navigate to={'/sign-in?next=' + encodeURIComponent(location.pathname)} replace />
  if (user.role !== 'customer') return <Navigate to="/staff" replace />
  const names = { en: ['My account', 'Overview', 'Reservations', 'Purchase inquiries', 'Notifications', 'Profile'], fr: ['Mon compte', 'Aperçu', 'Réservations', 'Demandes d’achat', 'Notifications', 'Profil'], ar: ['حسابي', 'نظرة عامة', 'الحجوزات', 'طلبات الشراء', 'الإشعارات', 'الملف الشخصي'] }[locale]
  return <main className="workspace customer-workspace wrap">
    <aside className="workspace-sidebar"><div className="workspace-title"><strong>{names[0]}</strong><small>{user.name}</small></div>
      <nav aria-label="My account">
        <NavLink to="/account" end><LayoutDashboard size={18} />{names[1]}</NavLink>
        <NavLink to="/account/bookings"><CalendarDays size={18} />{names[2]}</NavLink>
        <NavLink to="/account/sales"><CarFront size={18} />{names[3]}</NavLink>
        <NavLink to="/favorites"><Heart size={18} />{t.saved}</NavLink>
        <NavLink to="/account/support"><Headphones size={18} />{t.support}</NavLink>
        <NavLink to="/account/notifications"><Bell size={18} />{names[4]}</NavLink>
        <NavLink to="/account/profile"><UserRound size={18} />{names[5]}</NavLink>
      </nav><SignOut />
    </aside>
    <div className="workspace-content"><VerificationNotice /><Outlet /></div>
  </main>
}

/** The reserved car, when the fleet has a studio picture of it. */
function BookingPhoto({ booking }: { booking: Booking }) {
  const photo = fleetPhoto(booking.vehicle.image)
  return photo && <img src={photo.small} alt="" loading="lazy" />
}

export function AccountHome() {
  const { data: user } = useSession()
  const { locale } = useLocale()
  const copy = {
    en: { portal: 'Customer portal', greeting: 'Hello', intro: 'Review your AutoSphere reservations and purchase inquiries.', reservations: 'Manage reservations', sales: 'Track purchases', support: 'Get help', recent: 'Recent reservations', empty: 'You haven’t requested a rental yet.', fleet: 'Browse the fleet' },
    fr: { portal: 'Espace client', greeting: 'Bonjour', intro: 'Consultez vos réservations et demandes d’achat AutoSphere.', reservations: 'Gérer mes réservations', sales: 'Suivre mes achats', support: 'Obtenir de l’aide', recent: 'Réservations récentes', empty: 'Vous n’avez encore fait aucune demande de location.', fleet: 'Explorer la flotte' },
    ar: { portal: 'بوابة العملاء', greeting: 'مرحباً', intro: 'تابع حجوزاتك وطلبات الشراء عبر أوتوسفير.', reservations: 'إدارة الحجوزات', sales: 'متابعة المشتريات', support: 'طلب المساعدة', recent: 'الحجوزات الأخيرة', empty: 'لم تطلب استئجار مركبة بعد.', fleet: 'تصفح الأسطول' },
  }[locale]
  const bookings = useQuery({ queryKey: ['customer', 'bookings', 'overview'], queryFn: () => api<Page<Booking>>('/customer/bookings') })
  return <><div className="page-heading account-welcome"><p className="eyebrow">{copy.portal}</p><h1>{copy.greeting}, {user?.name.split(' ')[0]}.</h1><p>{copy.intro}</p><img src="/images/fleet/tesla-model-3.webp" alt="" /></div>
    <div className="account-quick-links">
      <Link to="/account/bookings"><CalendarDays size={20} aria-hidden="true" />{copy.reservations}</Link>
      <Link to="/account/sales"><CarFront size={20} aria-hidden="true" />{copy.sales}</Link>
      <Link to="/account/support"><Headphones size={20} aria-hidden="true" />{copy.support}</Link>
    </div>
    <section className="surface"><h2>{copy.recent}</h2><ErrorBox error={bookings.error} />
      {bookings.isPending ? <Loading /> : bookings.data?.data.length ? <div className="account-entries">
        {bookings.data.data.slice(0, 5).map(booking => <Link className="booking-row" key={booking.id} to={'/account/bookings/' + booking.id}><BookingPhoto booking={booking} /><div><strong>{booking.vehicle.brand} {booking.vehicle.model}</strong><small>{booking.reference}</small></div><Status value={booking.status} /></Link>)}
      </div> : <p>{copy.empty}</p>}
      <Link className="button outline" to="/rent">{copy.fleet}</Link>
    </section>
  </>
}

export function BookingsList({ staff = false }: { staff?: boolean }) {
  const deliveryCopy = useTransportCopy()
  const [params, setParams] = useSearchParams()
  const { data: user } = useSession()
  const { data: meta } = useMeta()
  const page = Number(params.get('page') || 1)
  const status = params.get('status') || ''
  const transport = staff && params.get('transport') === '1'
  const filters = { ...(status ? { status } : {}), ...(transport ? { transport: '1' } : {}) }
  const root = staff ? 'staff' : 'customer'
  const result = useQuery({
    queryKey: [root, 'bookings', page, status, transport],
    queryFn: () => api<Page<Booking>>('/' + root + '/bookings?' + new URLSearchParams({ page: String(page), ...filters })),
  })
  return <><div className="page-heading"><div className="section-head"><div><h1>Reservations</h1><p>{staff ? 'Review booking requests and manage pickup and return.' : 'Track the status of your rentals.'}</p></div>
      {staff && user && roles.rental.includes(user.role) && <Link className="button primary" to="/staff/bookings/new">New reservation</Link>}</div></div>
    <div className="result-toolbar"><span>{result.data?.total ?? 0} reservations</span>
      {staff && <label className="check-line"><input type="checkbox" checked={transport}
        onChange={event => setParams({ ...(status ? { status } : {}), ...(event.target.checked ? { transport: '1' } : {}) })} />{deliveryCopy.only}</label>}
      <Select aria-label="Reservation status" value={status} onChange={event => setParams({
        ...(transport ? { transport: '1' } : {}), ...(event.target.value ? { status: event.target.value } : {}),
      })}>
      <option value="">All statuses</option>{['pending_confirmation', 'confirmed', 'ready_for_pickup', 'active_rental', 'overdue', 'returned', 'under_inspection', 'completed', 'cancelled', 'expired'].map(value => <option key={value} value={value}>{value.replaceAll('_', ' ')}</option>)}
    </Select></div>
    {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}
    {result.data?.data.length ? <>
      <div className="table-scroll"><table><thead><tr><th>Reference</th><th>Vehicle</th><th>Pickup</th><th>Status</th><th>Rental total</th></tr></thead>
        <tbody>{result.data.data.map(booking => <tr key={booking.id}><td><Link to={(staff ? '/staff' : '/account') + '/bookings/' + booking.id}>{booking.reference}</Link></td>
          <td>{booking.vehicle.brand} {booking.vehicle.model}</td><td>{dateLabel(booking.starts_at, meta?.timezone)}</td><td><Status value={booking.status} /></td>
          <td>{money(booking.price_snapshot.total, booking.price_snapshot.currency)}</td></tr>)}</tbody></table></div>
      <Paging current={page} last={result.data.last_page} go={next => setParams({ ...filters, page: String(next) })} />
    </> : result.isSuccess && <div className="empty">No reservations in this view.</div>}
  </>
}

const transitions: Record<string, string[]> = {
  pending_confirmation: ['confirmed', 'rejected', 'cancelled'],
  confirmed: ['ready_for_pickup', 'cancelled', 'no_show'],
  ready_for_pickup: ['active_rental', 'cancelled', 'no_show'],
  active_rental: ['returned', 'overdue'], overdue: ['returned'],
  returned: ['under_inspection'], under_inspection: ['completed'],
}
const actions: Record<string, string> = {
  confirmed: 'Confirm reservation', rejected: 'Reject reservation', cancelled: 'Cancel reservation',
  ready_for_pickup: 'Mark ready for pickup', no_show: 'Mark no-show', active_rental: 'Complete pickup', overdue: 'Mark overdue',
  returned: 'Record return', under_inspection: 'Start inspection', completed: 'Complete rental and issue invoice',
}

function WorkflowForm({ booking, root, staff, user, transport }: { booking: Booking; root: string; staff: boolean; user: User; transport: TransportDetails }) {
  const allowed = (transitions[booking.status] || []).filter(status => staff
    ? roles.rental.includes(user.role) && (user.role === 'owner' || user.branch_id === (['returned', 'under_inspection', 'completed'].includes(status) ? booking.return_branch_id : booking.branch_id))
    : status === 'cancelled' && new Date(booking.starts_at) > new Date())
    .filter(status => {
      if (['cancelled', 'no_show'].includes(status) && transport.delivery?.recorded_at) return false
      if (status === 'active_rental' && booking.price_snapshot.transport?.delivery && !transport.delivery?.recorded_at) return false
      if (status === 'returned' && booking.price_snapshot.transport?.collection && !transport.collection?.recorded_at) return false
      return status !== 'overdue' || !transport.collection?.recorded_at
    })
  const [status, setStatus] = useState(allowed[0] || '')
  const client = useQueryClient()
  const mutation = useMutation({
    mutationFn: (body: Record<string, unknown>) => api('/' + root + '/bookings/' + booking.id + '/transition', { method: 'POST', body }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: [root] }) },
  })
  if (!allowed.length) return null
  const inspection = status === 'active_rental' || status === 'returned'
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    mutation.mutate({ ...Object.fromEntries(new FormData(event.currentTarget)), status })
  }
  return <section className="surface"><h2>{staff ? 'Rental handover and return' : 'Manage reservation'}</h2>
    <form className="stack" onSubmit={submit}>
      {staff && <Field label="Action"><Select value={status} onChange={event => setStatus(event.target.value)}>{allowed.map(value => <option value={value} key={value}>{actions[value]}</option>)}</Select></Field>}
      {['cancelled', 'rejected', 'no_show'].includes(status) && <Field label="Reason"><input name="reason" maxLength={255} required /></Field>}
      {inspection && <>
        <div className="form-grid"><Field label="Odometer (km)"><input name="odometer" type="number" min="0" max="3000000" defaultValue={booking.vehicle.mileage} required /></Field>
          <Field label="Fuel or battery (%)"><input name="energy" type="number" min="0" max="100" required /></Field></div>
        <Field label="Vehicle condition and equipment"><textarea name="condition" maxLength={1000} rows={3} required /></Field>
        {status === 'active_rental' && <><label className="check-line"><input name="identity_verified" type="checkbox" required />Required customer identification reviewed</label>
          <label className="check-line"><input name="contract_accepted" type="checkbox" required />Contract acceptance recorded</label></>}
        <label className="check-line"><input name="acknowledged" type="checkbox" required />Customer acknowledged the condition record</label>
      </>}
      {status === 'completed' && <Field label="Vehicle status after inspection"><Select name="vehicle_status"><option value="available">Available</option><option value="cleaning">Cleaning</option><option value="maintenance">Maintenance</option></Select></Field>}
      <ErrorBox error={mutation.error} /><button className="button primary" disabled={mutation.isPending}>{actions[status]}</button>
    </form></section>
}

function PaymentForm({ detail, role }: { detail: BookingDetail; role: string }) {
  const client = useQueryClient()
  const [type, setType] = useState('rental_payment')
  const [key, setKey] = useState(() => crypto.randomUUID())
  const mutation = useMutation({
    mutationFn: (body: Record<string, unknown>) => api('/staff/bookings/' + detail.booking.id + '/payments', { method: 'POST', body }),
    onSuccess: () => { setKey(crypto.randomUUID()); void client.invalidateQueries({ queryKey: ['staff'] }) },
  })
  const adjust = ['rental_refund', 'deposit_release'].includes(type)
  return <section className="surface"><h2>Record a transaction</h2>
    <form className="stack" onSubmit={event => {
      event.preventDefault()
      const form = new FormData(event.currentTarget)
      mutation.mutate({ request_key: key, type, amount: Math.round(Number(form.get('amount')) * 100), method: form.get('method'), reason: form.get('reason') || null })
    }} onChange={() => { if (!mutation.isPending) setKey(crypto.randomUUID()) }}>
      <Field label="Transaction type"><Select value={type} onChange={event => setType(event.target.value)}>
        <option value="rental_payment">Rental payment</option><option value="deposit_collection">Collect security deposit</option>
        {roles.finance.includes(role) && <><option value="rental_refund">Record rental refund</option><option value="deposit_release">Release security deposit</option></>}
      </Select></Field>
      <div className="form-grid"><Field label={'Amount (' + detail.booking.price_snapshot.currency + ')'}><input type="number" min=".01" max="10000000" step=".01" name="amount" required /></Field>
        <Field label="Method"><Select name="method"><option value="cash">Cash</option><option value="bank_transfer">Bank transfer</option></Select></Field></div>
      {adjust && <Field label="Reason"><input name="reason" maxLength={255} required /></Field>}
      <ErrorBox error={mutation.error} />{mutation.isSuccess && <p role="status" className="notice success">Transaction recorded.</p>}
      <button className="button primary" disabled={mutation.isPending}>Record transaction</button>
    </form></section>
}

export function BookingView({ staff = false }: { staff?: boolean }) {
  const label = useCommerceCopy()
  const { id } = useParams()
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const root = staff ? 'staff' : 'customer'
  const result = useQuery({ queryKey: [root, 'booking', id], queryFn: () => api<BookingDetail>('/' + root + '/bookings/' + id) })
  if (result.isPending) return <Loading />
  if (!result.data || !user) return <PageState workspace error={result.error} retry={() => { void result.refetch() }} />
  const { booking, balance, events, invoice, transport } = result.data
  return <><div className="page-heading"><p className="eyebrow"><span /> {booking.reference}</p><h1>{booking.vehicle.brand} {booking.vehicle.model}</h1>
    {!!booking.requested_category_id && <p>{label('classType')} · {meta?.categories.find(category => category.id === booking.requested_category_id)?.name}</p>}
    <Status value={booking.status} /></div>
    <div className="operation-grid"><div className="stack">
      <section className="surface"><h2>Reservation details</h2><dl className="quote-summary">
        <div><dt>Pickup</dt><dd>{dateLabel(booking.starts_at, meta?.timezone)}</dd></div><div><dt>Return</dt><dd>{dateLabel(booking.ends_at, meta?.timezone)}</dd></div>
        <div><dt>Pickup branch</dt><dd>{meta?.branches.find(branch => branch.id === booking.branch_id)?.name || booking.branch_id}</dd></div>
        <div><dt>Return branch</dt><dd>{meta?.branches.find(branch => branch.id === booking.return_branch_id)?.name || booking.return_branch_id}</dd></div></dl>
        <p className="muted">{booking.terms_snapshot.rental}</p>
        {invoice && <a className="button outline" href={'/api/v1/' + root + '/bookings/' + booking.id + '/invoice'}><FileDown size={17} />Download invoice</a>}
      </section>
      <TransportPanel booking={booking} transport={transport} timezone={meta?.timezone} staff={staff} />
      <WorkflowForm key={[booking.id, booking.status, transport.delivery?.recorded_at, transport.collection?.recorded_at].join('/')}
        booking={booking} root={root} staff={staff} user={user} transport={transport} />
      <BookingChangePanel detail={result.data} staff={staff} canReview={staff && roles.rental.includes(user.role) && (user.role === 'owner' || user.branch_id === booking.branch_id)} timezone={meta?.timezone} />
      {(!staff || roles.rental.includes(user.role)) && <DocumentPanel subject="bookings" id={booking.id} staff={staff} />}
      {!staff && booking.status === 'completed' && <ReviewForm booking={booking.id} />}
      <section className="surface"><h2>Status history</h2>{events.length ? <ul className="busy-list">{events.map((event, index) => <li key={index}><Status value={event.to_status} /> {dateLabel(event.created_at, meta?.timezone)}</li>)}</ul> : <p>No status changes recorded yet.</p>}</section>
    </div><div className="stack">
      <section className="surface"><h2>Rental quote</h2><QuoteSummary quote={booking.price_snapshot} /><dl className="quote-summary">
        <div><dt>Rental payments recorded</dt><dd>{money(balance.paid, booking.price_snapshot.currency)}</dd></div>
        <div><dt>Deposit held</dt><dd>{money(balance.held, booking.price_snapshot.currency)}</dd></div>
      </dl></section>
      {staff && roles.payment.includes(user.role) && (user.role === 'owner' || user.branch_id === booking.branch_id) && <PaymentForm key={booking.id} detail={result.data} role={user.role} />}
      <PaymentHistory booking={booking} staff={staff} user={user} />
    </div></div>
  </>
}

export function CustomerSales() {
  const [page, setPage] = useState(1)
  const { data: meta } = useMeta()
  const leads = useQuery({ queryKey: ['customer', 'sales', page], queryFn: () => api<Page<Lead>>('/customer/sales?page=' + page) })
  return <><div className="page-heading"><h1>Purchase inquiries</h1><p>Track purchase requests and appointments.</p></div>
    {leads.isPending ? <Loading /> : <ErrorBox error={leads.error} />}
    <div className="stack">{leads.data?.data.map(lead => <article className="surface" key={lead.id}><div className="section-head"><div><h2>{lead.brand} {lead.model}</h2><p className="muted">{lead.reference} · {lead.kind.replaceAll('_', ' ')}</p>{lead.appointment_at && <p>{dateLabel(lead.appointment_at, meta?.timezone)}</p>}</div><Status value={lead.status} /></div>
      <SalesQuotations saleId={lead.id} />
      <SalePayments lead={lead} />
    </article>)}</div>
    {leads.data && <Paging current={page} last={leads.data.last_page} go={setPage} />}
    {leads.isSuccess && !leads.data.data.length && <div className="empty">You have no purchase inquiries.</div>}
  </>
}
