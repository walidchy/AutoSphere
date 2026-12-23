import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ArrowDownLeft, ArrowUpRight, BadgePercent, BellRing, CalendarCheck, CalendarDays, CarFront, CircleCheckBig, ClipboardList, Handshake, History, Wallet, Wrench } from 'lucide-react'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { Link } from 'react-router-dom'
import { roles } from './Account'
import { api, useMeta, useSession } from './api'
import { useCommerceCopy } from './commerceCopy'
import { ChartTip } from './ChartTip'
import { Dial } from './Dial'
import { useLocale } from './locale'
import { PageState } from './PageState'
import { fleetPhoto } from './photos'
import { dateLabel, Field, nice, Select } from './ui'

const dashboardCopy = {
  en: { title: 'Operations dashboard', introduction: 'What is on the road, what is free and what happens next.', branch: 'Branch', allBranches: 'All branches',
    category: 'Category', allCategories: 'All categories', from: 'From', to: 'Through', apply: 'Apply filters', reset: 'Reset', now: 'Fleet and rentals now', inUse: 'of the fleet is on the road',
    upcoming: 'Next 7 days', selected: 'Selected dates', pickups: 'Scheduled pickups', returns: 'Scheduled returns', pickup: 'Pickup', return: 'Return', activity: 'Recent branch activity',
    empty: 'No activity recorded for this view.', calendar: 'Open availability calendar', bookings: 'Open reservations', next: 'Next handovers', nothing: 'Nothing to hand over yet.',
    byBranch: 'Fleet by branch', byType: 'Fleet by type', rentedOf: 'on the road', other: 'Other', long: 'This period is too long to show day by day.',
    fleet: 'Fleet in service', available: 'Available now', rented: 'Currently rented', maintenance: 'In maintenance', pending: 'Pending reservations',
    overdue: 'Overdue rentals', for_sale: 'Listed for sale', sold: 'Sold vehicles' },
  fr: { title: 'Tableau des opérations', introduction: 'Ce qui roule, ce qui est libre et ce qui arrive ensuite.', branch: 'Agence', allBranches: 'Toutes les agences',
    category: 'Catégorie', allCategories: 'Toutes les catégories', from: 'Du', to: 'Au', apply: 'Appliquer les filtres', reset: 'Réinitialiser', now: 'Flotte et locations en cours', inUse: 'de la flotte est sur la route',
    upcoming: '7 prochains jours', selected: 'Dates sélectionnées', pickups: 'Départs prévus', returns: 'Retours prévus', pickup: 'Départ', return: 'Retour', activity: 'Activité récente des agences',
    empty: 'Aucune activité enregistrée pour cette vue.', calendar: 'Ouvrir le calendrier', bookings: 'Ouvrir les réservations', next: 'Prochaines remises', nothing: 'Aucune remise prévue.',
    byBranch: 'Flotte par agence', byType: 'Flotte par type', rentedOf: 'sur la route', other: 'Autre', long: 'Cette période est trop longue pour un affichage par jour.',
    fleet: 'Flotte en service', available: 'Disponibles maintenant', rented: 'En location', maintenance: 'En entretien', pending: 'Réservations en attente',
    overdue: 'Locations en retard', for_sale: 'En vente', sold: 'Véhicules vendus' },
  ar: { title: 'لوحة العمليات', introduction: 'ما هو على الطريق، وما هو متاح، وما القادم.', branch: 'الفرع', allBranches: 'جميع الفروع',
    category: 'الفئة', allCategories: 'جميع الفئات', from: 'من', to: 'إلى', apply: 'تطبيق عوامل التصفية', reset: 'إعادة ضبط', now: 'الأسطول والحجوزات الآن', inUse: 'من الأسطول على الطريق',
    upcoming: 'الأيام السبعة القادمة', selected: 'التواريخ المختارة', pickups: 'عمليات التسليم المجدولة', returns: 'عمليات الإرجاع المجدولة', pickup: 'تسليم', return: 'إرجاع', activity: 'آخر نشاط للفروع',
    empty: 'لا يوجد نشاط مسجل في هذه الفترة.', calendar: 'فتح تقويم التوفر', bookings: 'فتح الحجوزات', next: 'المواعيد القادمة', nothing: 'لا توجد مواعيد بعد.',
    byBranch: 'الأسطول حسب الفرع', byType: 'الأسطول حسب النوع', rentedOf: 'على الطريق', other: 'أخرى', long: 'هذه الفترة أطول من أن تُعرض يومًا بيوم.',
    fleet: 'الأسطول في الخدمة', available: 'متوفرة الآن', rented: 'مؤجرة حاليًا', maintenance: 'قيد الصيانة', pending: 'الحجوزات المعلقة',
    overdue: 'الحجوزات المتأخرة', for_sale: 'معروضة للبيع', sold: 'المركبات المباعة' },
}

type Metric = 'fleet' | 'available' | 'rented' | 'maintenance' | 'pending' | 'overdue' | 'for_sale' | 'sold' | 'pickups' | 'returns'
type Share = { id: number; fleet: number; available: number; rented: number; maintenance: number }
type Dashboard = {
  metrics: Record<Metric, number>
  activity: { action: string; subject: string; subject_id: string; created_at: string }[]
  schedule: { date: string; pickups: number; returns: number }[]
  branches: Share[]
  categories: Share[]
  handovers: { kind: 'pickup' | 'return'; booking: number; reference: string; at: string; branch_id: number; vehicle: string; image: string | null }[]
}

const left = ['fleet', 'available', 'rented', 'maintenance'] as const
const right = ['pending', 'overdue', 'for_sale', 'sold'] as const
const icons = { fleet: CarFront, available: CircleCheckBig, rented: CalendarCheck, maintenance: Wrench, pending: ClipboardList, overdue: BellRing, for_sale: BadgePercent, sold: Handshake }
// Lamps that ask for something to be done light up when they are not zero.
const calls = new Set<Metric>(['pending', 'overdue', 'maintenance'])
const series = [['pickups', 'var(--series-1)'], ['returns', 'var(--series-2)']] as const
const states = [['rented', 'var(--series-1)'], ['available', '#2f9a66'], ['maintenance', '#cf8e14'], ['other', 'var(--series-3)']] as const
const noFilters = { branch: '', category: '', from: '', to: '' }

const subjects = { booking: ClipboardList, vehicle: CarFront, sale: Handshake, payment: Wallet } as Record<string, typeof CarFront>
function ActivityIcon({ subject }: { subject: string }) {
  const Icon = subjects[subject] ?? History
  return <Icon size={20} aria-hidden="true" />
}

function FleetBar({ share, words }: { share: Share; words: Record<'rented' | 'available' | 'maintenance' | 'other', string> }) {
  const other = Math.max(0, share.fleet - share.rented - share.available - share.maintenance)
  const parts = { rented: share.rented, available: share.available, maintenance: share.maintenance, other }
  return <span className="fleet-bar" role="img" aria-label={states.filter(([key]) => parts[key]).map(([key]) => words[key] + ': ' + parts[key]).join(', ')}>
    {states.map(([key, tone]) => !!parts[key] && <i key={key} title={words[key] + ': ' + parts[key]} style={{ '--part': parts[key] / share.fleet * 100 + '%', '--tone': tone } as React.CSSProperties} />)}
  </span>
}

export default function StaffDashboard() {
  const label = useCommerceCopy()
  const { locale } = useLocale()
  const copy = dashboardCopy[locale]
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const [draft, setDraft] = useState(noFilters)
  const [filters, setFilters] = useState(noFilters)
  const params = new URLSearchParams(Object.entries(filters).filter(([, value]) => value))
  const dashboard = useQuery({ queryKey: ['staff', 'dashboard', filters], queryFn: () => api<Dashboard>('/staff/dashboard?' + params) })
  const data = dashboard.data
  const metrics = data?.metrics
  const day = (value: string, options: Intl.DateTimeFormatOptions) => new Date(value + 'T12:00:00Z').toLocaleDateString(locale, { timeZone: 'UTC', ...options })
  const lamp = (key: typeof left[number] | typeof right[number]) => {
    const Icon = icons[key]
    const value = metrics?.[key] ?? 0
    const part = key === 'available' || key === 'rented' || key === 'maintenance'
    return <div className={'lamp' + (calls.has(key) && value ? ' lit' : '')} key={key}><Icon size={21} aria-hidden="true" /><span>{copy[key]}</span><strong>{value.toLocaleString(locale)}</strong>
      {part && <i aria-hidden="true" style={{ '--part': value / Math.max(1, metrics?.fleet ?? 1) * 100 + '%' } as React.CSSProperties} />}</div>
  }
  return <>
    <div className="page-heading staff-hero"><div><h1>{copy.title}</h1><p>{copy.introduction}</p></div>
      {meta?.business_date && <p className="eyebrow"><CalendarDays size={18} aria-hidden="true" />{day(meta.business_date, { dateStyle: 'full' })}</p>}</div>
    <form className="inline-form staff-dashboard-filters" onSubmit={event => { event.preventDefault(); setFilters(draft) }}>
      {user?.role === 'owner' && <Field label={copy.branch}><Select value={draft.branch} onChange={event => setDraft({ ...draft, branch: event.target.value })}>
        <option value="">{copy.allBranches}</option>{meta?.branches.map(item => <option value={item.id} key={item.id}>{item.city}</option>)}
      </Select></Field>}
      <Field label={copy.category}><Select value={draft.category} onChange={event => setDraft({ ...draft, category: event.target.value })}>
        <option value="">{copy.allCategories}</option>{meta?.categories.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}
      </Select></Field>
      <Field label={copy.from}><input type="date" value={draft.from} max={draft.to || undefined} required={!!draft.to}
        onChange={event => setDraft({ ...draft, from: event.target.value })} /></Field>
      <Field label={copy.to}><input type="date" value={draft.to} min={draft.from || undefined} required={!!draft.from}
        onChange={event => setDraft({ ...draft, to: event.target.value })} /></Field>
      <button type="submit" className="button primary">{copy.apply}</button>
      <button type="button" className="button outline" onClick={() => { setDraft(noFilters); setFilters(noFilters) }}>{copy.reset}</button>
    </form>
    {dashboard.isPending && <div className="metric-grid" role="status" aria-label={label('loading')}>
      {[...left, ...right].map(key => <div className="metric metric-skeleton" aria-hidden="true" key={key}><span /><span /></div>)}
    </div>}
    {dashboard.isError && <PageState workspace error={dashboard.error} retry={() => { void dashboard.refetch() }} />}
    {data && metrics && <div className="stack">
      <section className="cluster" aria-label={copy.now}><h2>{copy.now}</h2>
        <div className="lamps">{left.map(lamp)}</div>
        <Dial value={metrics.fleet ? metrics.rented / metrics.fleet : 0} label={copy.inUse} locale={locale} />
        <div className="lamps">{right.map(lamp)}</div>
      </section>
      <div className="staff-dashboard-main"><div className="stack">
        <section className="surface"><h2>{filters.from ? copy.selected : copy.upcoming}</h2>
          <ul className="chart-legend">{series.map(([key, tone]) => <li key={key} style={{ '--tone': tone } as React.CSSProperties}>{copy[key]}<strong>{metrics[key].toLocaleString(locale)}</strong></li>)}</ul>
          {data.schedule.length ? <><div className="chart" aria-hidden="true"><ResponsiveContainer width="100%" height="100%">
            <BarChart data={data.schedule} margin={{ top: 8, right: 4, left: -22, bottom: 0 }} barGap={2} barCategoryGap="28%">
              <CartesianGrid vertical={false} stroke="var(--line)" /><XAxis dataKey="date" tickLine={false} axisLine={{ stroke: 'var(--line)' }} tick={{ fontSize: 14 }} minTickGap={14}
                tickFormatter={(value: string) => day(value, data.schedule.length > 10 ? { day: 'numeric', month: 'short' } : { weekday: 'short', day: 'numeric' })} />
              <YAxis allowDecimals={false} tickLine={false} axisLine={false} tick={{ fontSize: 14 }} />
              <Tooltip cursor={{ fill: 'var(--shade)', opacity: .6 }} content={<ChartTip title={value => day(String(value), { weekday: 'long', day: 'numeric', month: 'long' })} />} />
              {series.map(([key, tone]) => <Bar key={key} dataKey={key} name={copy[key]} fill={tone} radius={[4, 4, 0, 0]} maxBarSize={26} isAnimationActive={false} />)}
            </BarChart></ResponsiveContainer></div>
            <div className="sr-only"><table><thead><tr><th>{copy.from}</th><th>{copy.pickups}</th><th>{copy.returns}</th></tr></thead>
              <tbody>{data.schedule.map(item => <tr key={item.date}><td>{day(item.date, { dateStyle: 'long' })}</td><td>{item.pickups}</td><td>{item.returns}</td></tr>)}</tbody></table></div></>
            : <p className="muted">{copy.long}</p>}
          <div className="row-actions">
            {user && roles.calendar.includes(user.role) && <Link className="button outline" to="/staff/calendar">{copy.calendar}</Link>}
            {user && roles.booking.includes(user.role) && <Link className="button outline" to="/staff/bookings">{copy.bookings}</Link>}
          </div>
        </section>
        <section className="surface"><h2>{copy.byBranch}</h2>
          <ul className="chart-legend">{states.map(([key, tone]) => <li key={key} style={{ '--tone': tone } as React.CSSProperties}>{copy[key]}</li>)}</ul>
          <ul className="fleet-bars">{data.branches.map(item => <li key={item.id}><p>{meta?.branches.find(branch => branch.id === item.id)?.name ?? item.id}
            <span>{item.rented.toLocaleString(locale)} / {item.fleet.toLocaleString(locale)} {copy.rentedOf}</span></p><FleetBar share={item} words={copy} /></li>)}</ul>
        </section>
        <section className="surface"><h2>{copy.activity}</h2>{data.activity.length ? <div className="account-entries activity">
        {data.activity.map((entry, index) => <article key={index}><ActivityIcon subject={entry.subject} /><div><strong>{nice(entry.action.replace('.', ' '))}</strong><small>{nice(entry.subject)} · {entry.subject_id}</small></div><small>{dateLabel(entry.created_at, meta?.timezone)}</small></article>)}
      </div> : <p>{copy.empty}</p>}</section>
      </div><div className="stack">
        {user && roles.booking.includes(user.role) && <section className="surface"><h2>{copy.next}</h2>
          {data.handovers.length ? <ul className="handovers">{data.handovers.map(item => <li key={item.kind + item.booking}><Link to={'/staff/bookings/' + item.booking}>
            {item.image ? <img src={fleetPhoto(item.image)?.small ?? item.image} alt="" loading="lazy" /> : <span className="no-photo" />}
            <span><strong>{item.vehicle}</strong><small>{meta?.branches.find(branch => branch.id === item.branch_id)?.city} · {item.reference}</small></span>
            <span className={'handover-kind ' + item.kind}><em>{item.kind === 'pickup' ? <ArrowUpRight size={17} aria-hidden="true" /> : <ArrowDownLeft size={17} aria-hidden="true" />}{copy[item.kind]}</em>
              <small>{new Intl.DateTimeFormat(locale, { weekday: 'short', hour: '2-digit', minute: '2-digit', timeZone: meta?.timezone }).format(new Date(item.at))}</small></span>
          </Link></li>)}</ul> : <p className="muted">{copy.nothing}</p>}
        </section>}
        <section className="surface"><h2>{copy.byType}</h2>
          <ul className="type-bars">{[...data.categories].sort((a, b) => b.fleet - a.fleet || b.rented - a.rented).map(item => <li key={item.id}>
            <span>{meta?.categories.find(category => category.id === item.id)?.name ?? item.id}</span><FleetBar share={item} words={copy} /><small>{item.rented} / {item.fleet}</small></li>)}</ul>
        </section>
      </div></div>
    </div>}
  </>
}
