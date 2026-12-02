import { useState, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Activity, ArrowRightLeft, BadgePercent, CalendarDays, CarFront, ChartColumn, ClipboardList, FileText, Headphones, Images, LayoutDashboard, PanelsTopLeft, Receipt, Settings2, ShieldCheck, Star, Truck, Users } from 'lucide-react'
import { Link, NavLink, Navigate, Outlet, useLocation, useSearchParams } from 'react-router-dom'
import { roles, SignOut } from './Account'
import { api, useMeta, useSession } from './api'
import { useLocale } from './locale'
import { SalesQuotations } from './SalesQuotations'
import { SalePayments } from './SalePayments'
import { StaffSearch } from './StaffSearch'
import { PageState } from './PageState'
import { useCommerceCopy } from './commerceCopy'
import type { CalendarEntry, Lead, Page, User } from './types'
import { dateLabel, ErrorBox, Field, Loading, nice, Paging, Select, Status } from './ui'

const navigation = [
  ['Overview', '/staff', LayoutDashboard, null], ['Fleet inventory', '/staff/fleet', CarFront, roles.fleet],
  ['Reservations', '/staff/bookings', ClipboardList, roles.booking], ['Availability calendar', '/staff/calendar', CalendarDays, roles.calendar],
  ['Branch transfers', '/staff/transfers', ArrowRightLeft, roles.fleet],
  ['Delivery zones', '/staff/delivery-zones', Truck, roles.owner],
  ['Sales pipeline', '/staff/sales', Activity, roles.sales], ['Customer directory', '/staff/customers', Users, roles.customers],
  ['Support desk', '/staff/support', Headphones, roles.support],
  ['Finance', '/staff/finance', ChartColumn, roles.finance], ['Website content', '/staff/site', PanelsTopLeft, roles.site],
  ['Pages and guides', '/staff/content', FileText, roles.site], ['Review moderation', '/staff/reviews', Star, [...roles.site, 'branch_manager']],
  ['Media library', '/staff/media', Images, roles.media],
  ['Expenses', '/staff/expenses', Receipt, roles.expenses], ['Promotions', '/staff/promotions', BadgePercent, roles.owner],
  ['Business settings', '/staff/settings', Settings2, roles.owner],
  ['Audit log', '/staff/audit', ShieldCheck, roles.owner],
] as const

export function StaffShell() {
  const { data: user, isPending, error, refetch } = useSession()
  const location = useLocation()
  const { locale } = useLocale()
  if (isPending) return <main className="wrap page-standard"><Loading /></main>
  if (error) return <PageState error={error} retry={() => { void refetch() }} />
  if (!user) return <Navigate to={'/sign-in?next=' + encodeURIComponent(location.pathname + location.search)} replace />
  if (user.role === 'customer') return <Navigate to="/account" replace />
  const links = navigation.filter(([, , , access]) => !access || access.includes(user.role)).map(([label, path, icon]) => ({
    label: ({
      '/staff/transfers': { en: label, fr: 'Transferts entre agences', ar: 'نقل المركبات بين الفروع' },
      '/staff/delivery-zones': { en: label, fr: 'Zones de livraison', ar: 'مناطق التوصيل' },
      '/staff/media': { en: label, fr: 'Médiathèque', ar: 'مكتبة الوسائط' },
    } as Record<string, Record<typeof locale, string>>)[path]?.[locale] ?? label,
    path,
    icon,
  }))
  return <main className="workspace staff-workspace wrap">
    <aside className="workspace-sidebar"><div className="workspace-title"><strong>Operations</strong><small>{nice(user.role)}</small></div>
      <nav aria-label="Business navigation">{links.map(({ label, path, icon: Icon }) =>
        <NavLink end={path === '/staff'} to={path} key={path}><Icon size={18} />{label}</NavLink>)}</nav><SignOut />
    </aside>
    <div className="workspace-content">
      <div className="staff-search-toolbar"><StaffSearch key={user.id} pages={links} fleet={roles.fleet.includes(user.role)} rental={roles.rental.includes(user.role)} /></div>
      <Outlet />
    </div>
  </main>
}

export function RoleGate({ access, children }: { access: string[]; children: ReactNode }) {
  const { data: user } = useSession()
  return user && access.includes(user.role) ? children : <PageState problem="forbidden" workspace />
}

type Dashboard = { metrics: Record<string, number>; activity: { action: string; subject: string; subject_id: string; created_at: string }[] }
const metricNames: Record<string, string> = { fleet: 'Fleet in service', available: 'Available now', rented: 'Currently rented', maintenance: 'In maintenance',
  pending: 'Pending reservations', pickups: 'Pickups · next 7 days', returns: 'Returns · next 7 days', overdue: 'Overdue rentals', for_sale: 'Listed for sale', sold: 'Sold vehicles' }

export function StaffDashboard() {
  const label = useCommerceCopy()
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const [branch, setBranch] = useState('')
  const dashboard = useQuery({ queryKey: ['staff', 'dashboard', branch], queryFn: () => api<Dashboard>('/staff/dashboard' + (branch ? '?branch=' + branch : '')) })
  return <>
    <div className="page-heading"><p className="eyebrow"><span /> BUSINESS OVERVIEW</p><h1>Operations dashboard</h1><p>Monitor fleet availability and your rental schedule.</p></div>
    {user?.role === 'owner' && <div className="section-actions"><Field label="Branch"><Select value={branch} onChange={event => setBranch(event.target.value)}><option value="">All branches</option>{meta?.branches.map(item => <option value={item.id} key={item.id}>{item.city}</option>)}</Select></Field></div>}
    {dashboard.isPending && <div className="metric-grid" role="status" aria-label={label('loading')}>
      {Object.keys(metricNames).map(key => <div className="metric metric-skeleton" aria-hidden="true" key={key}><span /><span /></div>)}
    </div>}
    {dashboard.isError && <PageState workspace error={dashboard.error} retry={() => { void dashboard.refetch() }} />}
    {dashboard.data && <div className="stack">
      <div className="metric-grid">{Object.entries(dashboard.data.metrics).map(([key, value]) => <div className="metric" key={key}><span>{metricNames[key] || nice(key)}</span><strong>{value.toLocaleString()}</strong></div>)}</div>
      <section className="surface"><h2>Recent activity</h2>{dashboard.data.activity.length ? <div className="account-entries">
        {dashboard.data.activity.map((entry, index) => <article key={index}><div><strong>{nice(entry.action.replace('.', ' '))}</strong><small>{nice(entry.subject)} · {entry.subject_id}</small></div><small>{dateLabel(entry.created_at, meta?.timezone)}</small></article>)}
      </div> : <p>Activity will appear as your team uses the workspace.</p>}</section>
    </div>}
  </>
}

export function StaffCalendar() {
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const [params] = useSearchParams()
  const allocation = params.get('allocation')
  const [current, setPage] = useState(1)
  const page = allocation ? 1 : current
  const [days, setDays] = useState('')
  const [day, setDay] = useState('')
  const [branch, setBranch] = useState('')
  const [category, setCategory] = useState('')
  const client = useQueryClient()
  const filters = new URLSearchParams(allocation ? { allocation } : { page: String(page), ...(days ? { days } : {}), ...(day && days ? { day } : {}),
    ...(branch ? { branch } : {}), ...(category ? { category } : {}) })
  const data = useQuery({
    queryKey: ['staff', 'calendar', filters.toString()],
    queryFn: () => api<Page<CalendarEntry> & { range: CalendarRange | null }>('/staff/calendar?' + filters),
  })
  const removal = useMutation({ mutationFn: (id: number) => api('/staff/blocks/' + id, { method: 'DELETE' }), onSuccess: () => { void client.invalidateQueries({ queryKey: ['staff', 'calendar'] }) } })
  return <><div className="page-heading"><h1>Availability calendar</h1><p>Upcoming reservations, holds, and fleet blocks.</p></div>
    {allocation ? <Link className="text-button" to="/staff/calendar">Show all commitments</Link> : <div className="inline-form">
      <Field label="Calendar view"><Select value={days} onChange={event => { setPage(1); setDays(event.target.value) }}>
        <option value="">Upcoming list</option><option value="1">Day timeline</option><option value="7">Week timeline</option><option value="30">30-day timeline</option>
      </Select></Field>
      {days && <Field label="Start date"><input type="date" value={day || meta?.business_date || ''} onChange={event => { setPage(1); setDay(event.target.value) }} /></Field>}
      {user?.role === 'owner' && <Field label="Branch"><Select value={branch} onChange={event => { setPage(1); setBranch(event.target.value) }}><option value="">All branches</option>
        {meta?.branches.map(item => <option value={item.id} key={item.id}>{item.city}</option>)}</Select></Field>}
      <Field label="Category"><Select value={category} onChange={event => { setPage(1); setCategory(event.target.value) }}><option value="">All categories</option>
        {meta?.categories.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}</Select></Field>
    </div>}
    {data.isPending ? <Loading /> : <ErrorBox error={data.error} />}<ErrorBox error={removal.error} />
    {data.data?.range && !!data.data.data.length && <FleetTimeline commitments={data.data.data} range={data.data.range} timezone={meta?.timezone} />}
    {data.data?.data.length ? <div className="table-scroll"><table><thead><tr><th>Vehicle</th><th>Commitment</th><th>Starts</th><th>Ends</th><th>Branch</th><th>Action</th></tr></thead>
      <tbody>{data.data.data.map(item => <tr key={item.id}><td><strong>{item.brand} {item.model}</strong><small className="table-sub">{item.reference}</small></td>
        <td><Status value={item.kind} />{item.label && <small className="table-sub">{item.label}</small>}</td>
        <td>{dateLabel(item.starts_at, meta?.timezone)}</td><td>{dateLabel(item.ends_at, meta?.timezone)}</td>
        <td>{meta?.branches.find(branch => branch.id === item.branch_id)?.city || item.branch_id}</td><td>
        {user && roles.fleet.includes(user.role) && ['maintenance', 'blocked'].includes(item.kind) && <button className="text-button" disabled={removal.isPending} onClick={() => { if (confirm('Remove this fleet block?')) removal.mutate(item.id) }}>Remove block</button>}</td></tr>)}</tbody></table></div>
      : data.isSuccess && <div className="empty">No upcoming commitments.</div>}
    {data.data && <Paging current={page} last={data.data.last_page} go={setPage} />}
  </>
}

type CalendarRange = { start: string; end: string; slots: { time: string; label: string }[] }

function FleetTimeline({ commitments, range, timezone }: { commitments: CalendarEntry[]; range: CalendarRange; timezone?: string }) {
  const start = Date.parse(range.start)
  const span = Date.parse(range.end) - start
  const position = (value: string) => Math.min(100, Math.max(0, (Date.parse(value) - start) * 100 / span))
  const rows = new Map<string, CalendarEntry[]>()
  for (const item of commitments) {
    const group = rows.get(item.reference) || []
    group.push(item)
    rows.set(item.reference, group)
  }
  return <div className="timeline-scroll" aria-label="Vehicle availability timeline">
    <div className="fleet-timeline" style={{ minWidth: Math.max(620, range.slots.length * 48 + 170) }}>
      <div className="timeline-row"><strong>Vehicle</strong><div className="timeline-track timeline-header">
        {range.slots.map(slot => <span key={slot.time} style={{ left: position(slot.time) + '%' }}>{slot.label}</span>)}
      </div></div>
      {[...rows].map(([reference, entries]) => {
        const [vehicle] = entries
        return <div className="timeline-row" key={reference}><div><strong>{vehicle.brand} {vehicle.model}</strong><small>{reference}</small></div>
          <div className="timeline-track">
            {range.slots.map(slot => <span key={slot.time} className="timeline-line" style={{ left: position(slot.time) + '%' }} />)}
            {entries.map(entry => <span key={entry.id} className={'timeline-block status-' + entry.kind} title={(entry.label || nice(entry.kind)) + ' · '
              + dateLabel(entry.starts_at, timezone) + ' – ' + dateLabel(entry.ends_at, timezone)}
              style={{ left: position(entry.starts_at) + '%', width: position(entry.ends_at) - position(entry.starts_at) + '%' }}
            >{entry.label || nice(entry.kind)}</span>)}
          </div>
        </div>
      })}
    </div>
  </div>
}

const salesSteps: Record<string, string[]> = { new: ['contacted', 'appointment_scheduled', 'lost'], contacted: ['appointment_scheduled', 'negotiation', 'lost'],
  appointment_scheduled: ['contacted', 'negotiation', 'lost'], negotiation: ['reserved', 'lost'], reserved: ['sold', 'lost'], sold: ['delivered'] }

function SalesLead({ lead, role }: { lead: Lead; role?: string }) {
  const permitted = role === 'accountant' || lead.status === 'reserved' && role === 'sales_agent' ? [] : salesSteps[lead.status] || []
  const [status, setStatus] = useState(permitted[0] || '')
  const client = useQueryClient()
  const save = useMutation({
    mutationFn: (body: Record<string, unknown>) => api('/staff/sales/' + lead.id + '/transition', { method: 'POST', body }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: ['staff'] }); void client.invalidateQueries({ queryKey: ['catalog'] }) },
  })
  return <article className="surface lead-card"><div className="section-head"><div><small>{lead.reference}</small><h3>{lead.brand} {lead.model}</h3></div><Status value={lead.status} /></div>
    <p>{nice(lead.kind)}{lead.message ? ' · ' + lead.message : ''}</p>
    {!!permitted.length && <form className="stack" onSubmit={event => {
      event.preventDefault()
      const form = new FormData(event.currentTarget)
      save.mutate({ status, appointment_at: form.get('appointment_at'), agreed_price: form.get('agreed_price') ? Math.round(Number(form.get('agreed_price')) * 100) : null,
        required_deposit: form.get('required_deposit') ? Math.round(Number(form.get('required_deposit')) * 100) : null, paperwork_verified: form.has('paperwork_verified') })
    }}>
      <Field label="Next stage"><Select value={status} onChange={event => setStatus(event.target.value)}>{permitted.map(stage => <option value={stage} key={stage}>{nice(stage)}</option>)}</Select></Field>
      {status === 'appointment_scheduled' && <Field label="Appointment (business time)"><input type="datetime-local" name="appointment_at" required /></Field>}
      {status === 'reserved' && <><Field label="Agreed sale price"><input type="number" name="agreed_price" min="0.01" step="0.01" required /></Field>
        <Field label="Reservation deposit (optional)"><input name="required_deposit" type="number" min="0" step="0.01" /></Field></>}
      {status === 'sold' && <label className="check-line"><input name="paperwork_verified" type="checkbox" required />I verified the offline sale paperwork.</label>}
      <ErrorBox error={save.error} /><button className="button outline" disabled={save.isPending}>Update inquiry</button>
    </form>}
    {role !== 'accountant' && <SalesQuotations saleId={lead.id} staff canIssue={['new', 'contacted', 'appointment_scheduled', 'negotiation'].includes(lead.status)} />}
    <SalePayments lead={lead} staff />
  </article>
}

export function StaffSales() {
  const { data: user } = useSession()
  const [params] = useSearchParams()
  const inquiry = params.get('inquiry')
  const [current, setPage] = useState(1)
  const page = inquiry ? 1 : current
  const result = useQuery({ queryKey: ['staff', 'sales', page, inquiry], queryFn: () =>
    api<Page<Lead>>('/staff/sales?' + new URLSearchParams(inquiry ? { inquiry } : { page: String(page) })) })
  return <><div className="page-heading"><h1>Sales pipeline</h1><p>Manage purchase inquiries, appointments, and vehicle commitments.</p></div>
    {inquiry && <Link className="text-button" to="/staff/sales">Show all inquiries</Link>}
    {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}
    <div className="operation-grid">{result.data?.data.map(lead => <SalesLead key={lead.id + lead.status} lead={lead} role={user?.role} />)}</div>
    {result.data && <Paging current={page} last={result.data.last_page} go={setPage} />}
    {result.isSuccess && !result.data.data.length && <div className="empty">There are no inquiries assigned to this branch.</div>}
  </>
}

export function StaffCustomers() {
  const { data: user } = useSession()
  const [params, setParams] = useSearchParams()
  const customer = params.get('customer')
  const [q, setQ] = useState('')
  const [current, setPage] = useState(1)
  const page = customer ? 1 : current
  const people = useQuery({ queryKey: ['staff', 'customers', q, page, customer], queryFn: () =>
    api<Page<User>>('/staff/customers?' + new URLSearchParams(customer ? { customer } : { ...(q ? { q } : {}), page: String(page) })) })
  return <><div className="page-heading"><h1>Customer directory</h1><p>Find customers associated with your branch.</p></div>
    {customer && <Link className="text-button" to="/staff/customers">Show all customers</Link>}
    <form className="inline-form" onSubmit={event => { event.preventDefault(); setParams({}); setPage(1); setQ(String(new FormData(event.currentTarget).get('q')).trim()) }}>
      <Field label="Name or full email"><input name="q" maxLength={100} /></Field><button className="button primary">Search customers</button></form>
    {people.isPending ? <Loading /> : <ErrorBox error={people.error} />}
    <div className="account-entries">{people.data?.data.map(person => <article key={person.id}><div><strong>{person.name}</strong><small>{person.email}</small></div>
      {user && roles.rental.includes(user.role) && <Link to={'/staff/bookings/new?customer=' + person.id}>New booking</Link>}</article>)}</div>
    {people.data && <Paging current={page} last={people.data.last_page} go={setPage} />}
    {people.isSuccess && !people.data.data.length && <div className="empty">No matching customers.</div>}
  </>
}
