import { StrictMode, useEffect, useState, type FormEvent } from 'react'
import { createRoot } from 'react-dom/client'
import { HashRouter, Link, NavLink, Route, Routes, useLocation, useParams, useSearchParams } from 'react-router-dom'
import { ArrowLeft, ArrowRight, CalendarDays, CarFront, Check, ClipboardList, Clock3, MapPin, Users } from 'lucide-react'
import { LocaleProvider } from '../locale'
import { QuoteSummary } from '../QuoteSummary'
import { Field, money, Select } from '../ui'
import type { Quote } from '../types'
import '../index.css'
import './portfolio.css'

const assets = import.meta.env.BASE_URL
const currency = 'MAD'
const vehicles = [
  { slug: 'bmw-4-series', name: 'BMW 4 Series', category: 'Grand tourer', branch: 'Casablanca', image: 'bmw.webp', seats: 4, daily: 120_000, deposit: 250_000 },
  { slug: 'defender-110', name: 'Land Rover Defender 110', category: 'Adventure SUV', branch: 'Marrakech', image: 'defender.webp', seats: 5, daily: 175_000, deposit: 350_000 },
  { slug: 'porsche-718', name: 'Porsche 718 Spyder', category: 'Roadster', branch: 'Casablanca', image: 'porsche.webp', seats: 2, daily: 220_000, deposit: 500_000 },
]
type Vehicle = typeof vehicles[number]
type Dates = { start: string; end: string }
type Booking = Dates & { reference: string; slug: string; status: 'Picked up' | 'Confirmed' | 'Pending' }
const branches = [...new Set(vehicles.map(vehicle => vehicle.branch))]
const storageKey = 'autosphere.portfolio.reservations.v1'

function localDate(offset = 0) {
  const [year, month, day] = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Africa/Casablanca', year: 'numeric', month: '2-digit', day: '2-digit',
  }).format(new Date()).split('-').map(Number)
  return new Date(Date.UTC(year, month - 1, day + offset)).toISOString().slice(0, 10)
}

function dateLabel(value: string) {
  return new Date(value + 'T12:00:00Z').toLocaleDateString('en-GB', { dateStyle: 'medium', timeZone: 'UTC' })
}

function rentalDays({ start, end }: Dates) {
  if (![start, end].every(value => /^\d{4}-\d{2}-\d{2}$/.test(value)
    && new Date(value + 'T00:00:00Z').toJSON()?.slice(0, 10) === value)) return 0
  const days = (Date.parse(end) - Date.parse(start)) / 86_400_000
  return start >= localDate() && days >= 1 && days <= 30 ? days : 0
}

function readDates(params: URLSearchParams): Dates {
  const dates = { start: params.get('start') ?? '', end: params.get('end') ?? '' }
  return rentalDays(dates) ? dates : { start: localDate(1), end: localDate(3) }
}

function sampleBookings(): Booking[] {
  return [
    { reference: 'DEMO-104', slug: 'bmw-4-series', status: 'Picked up', start: localDate(-1), end: localDate(1) },
    { reference: 'DEMO-105', slug: 'defender-110', status: 'Confirmed', start: localDate(4), end: localDate(6) },
    { reference: 'DEMO-106', slug: 'porsche-718', status: 'Pending', start: localDate(7), end: localDate(9) },
  ]
}

function loadBookings(): Booking[] {
  try {
    const value: unknown = JSON.parse(sessionStorage.getItem(storageKey) ?? 'null')
    if (Array.isArray(value) && value.every((item: Partial<Booking> | null) => item
      && vehicles.some(vehicle => vehicle.slug === item.slug)
      && typeof item.reference === 'string' && typeof item.start === 'string' && typeof item.end === 'string'
      && ['Picked up', 'Confirmed', 'Pending'].includes(item.status ?? ''))) return value as Booking[]
  } catch { /* The fictional fleet is available if storage is unavailable. */ }
  return sampleBookings()
}

function BranchField({ label, value, change }: { label: string; value: string; change: (value: string) => void }) {
  return <Field label={label}><Select value={value} onChange={event => change(event.target.value)}>
    <option value="">All branches</option>{branches.map(city => <option key={city}>{city}</option>)}
  </Select></Field>
}

function DateFields({ dates, change }: { dates: Dates; change: (dates: Dates) => void }) {
  const today = localDate()
  return <>
    <Field label="Pickup date"><input type="date" required min={today} value={dates.start} onChange={event => change({ ...dates, start: event.target.value })} /></Field>
    <Field label="Return date"><input type="date" required min={dates.start || today} value={dates.end} onChange={event => change({ ...dates, end: event.target.value })} /></Field>
  </>
}

function Fleet() {
  const [params, setParams] = useSearchParams()
  const branch = params.get('branch') ?? ''
  const currentBranch = branches.includes(branch) ? branch : ''
  const [draftBranch, setDraftBranch] = useState(currentBranch)
  const dates = readDates(params)
  const [draftDates, setDraftDates] = useState(dates)
  const [error, setError] = useState('')
  const available = vehicles.filter(vehicle => !currentBranch || vehicle.branch === currentBranch)
  const itinerary = new URLSearchParams(dates).toString()

  function updateFleet(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!rentalDays(draftDates)) { setError('Choose a return date 1 to 30 days after pickup.'); return }
    setError('')
    const next = new URLSearchParams(draftDates)
    if (draftBranch) next.set('branch', draftBranch)
    setParams(next)
    requestAnimationFrame(() => document.getElementById('portfolio-fleet')?.focus())
  }

  return <>
    <section className="portfolio-hero">
      <img className="portfolio-hero-image" src={assets + 'images/hero.webp'} alt="" fetchPriority="high" />
      <div className="portfolio-hero-copy">
        <p className="portfolio-kicker"><MapPin size={15} aria-hidden="true" /> Casablanca &amp; Marrakech</p>
        <h1>Find your next drive.</h1>
        <p>Pick your dates, browse the fleet and see the full cost before reserving.</p>
      </div>
    </section>
    <form className="portfolio-search" onSubmit={updateFleet} onChange={() => setError('')}>
      <BranchField label="Pickup branch" value={draftBranch} change={setDraftBranch} />
      <DateFields dates={draftDates} change={setDraftDates} />
      <button type="submit" className="portfolio-primary">Find vehicles <ArrowRight size={17} aria-hidden="true" /></button>
      {error && <p className="form-error" role="alert">{error}</p>}
    </form>
    <section id="portfolio-fleet" className="portfolio-fleet" aria-labelledby="portfolio-fleet-title" tabIndex={-1}>
      <div className="portfolio-heading-row">
        <div><h2 id="portfolio-fleet-title">Rental fleet</h2><p>{dateLabel(dates.start)} – {dateLabel(dates.end)} · {currentBranch || 'All branches'}</p></div>
        <span role="status">{available.length} {available.length === 1 ? 'vehicle' : 'vehicles'}</span>
      </div>
      <div className="vehicle-grid">{available.map(vehicle => <article className="vehicle-card portfolio-car" key={vehicle.slug}>
        <div className="vehicle-image">
          <Link to={'/vehicle/' + vehicle.slug + '?' + itinerary} aria-label={'View ' + vehicle.name}>
            <img src={assets + 'images/' + vehicle.image} alt={vehicle.name} loading="lazy" />
          </Link>
          <span className="portfolio-car-category">{vehicle.category}</span>
        </div>
        <div className="vehicle-copy">
          <h3>{vehicle.name}</h3>
          <div className="vehicle-meta"><span><MapPin size={14} aria-hidden="true" />{vehicle.branch}</span><span><Users size={14} aria-hidden="true" />{vehicle.seats} seats</span></div>
          <div className="portfolio-car-action"><div><strong>{money(vehicle.daily, currency)}</strong><small> / day</small></div>
            <Link className="portfolio-quiet" to={'/vehicle/' + vehicle.slug + '?' + itinerary} aria-label={'Get a quote for ' + vehicle.name}>
              Get a quote <ArrowRight size={16} aria-hidden="true" />
            </Link>
          </div>
        </div>
      </article>)}</div>
    </section>
  </>
}

function RentalQuote({ reserve }: { reserve: (vehicle: Vehicle, dates: Dates) => Booking }) {
  const { slug } = useParams()
  const [params] = useSearchParams()
  const vehicle = vehicles.find(item => item.slug === slug)
  const [dates, setDates] = useState(() => readDates(params))
  const [quote, setQuote] = useState<Quote>()
  const [booking, setBooking] = useState<Booking>()
  const [error, setError] = useState('')
  if (!vehicle) return <Missing />

  function updateDates(next: Dates) {
    setDates(next)
    setQuote(undefined)
    setBooking(undefined)
    setError('')
  }

  return <>
    <Link className="portfolio-back" to="/"><ArrowLeft size={16} aria-hidden="true" /> Back to the fleet</Link>
    <div className="portfolio-quote-layout">
      <section className="portfolio-vehicle-detail" aria-labelledby="portfolio-vehicle-title">
        <img src={assets + 'images/' + vehicle.image} alt={vehicle.name} />
        <div><p className="portfolio-kicker">{vehicle.category}</p><h1 id="portfolio-vehicle-title">{vehicle.name}</h1><p>{vehicle.branch} pickup · {vehicle.seats} seats</p></div>
      </section>
      <section className="portfolio-panel stack" aria-labelledby="portfolio-quote-title">
        <div><h2 id="portfolio-quote-title">Rental estimate</h2><p className="muted">{money(vehicle.daily, currency)} per day</p></div>
        <form className="portfolio-quote-form" onSubmit={event => {
          event.preventDefault()
          const days = rentalDays(dates)
          if (!days) { setError('Choose a return date 1 to 30 days after pickup.'); return }
          const base = days * vehicle.daily
          setQuote({ currency, days, base, total: base, deposit: vehicle.deposit, options: [], included_km: days * 200 })
        }}>
          <DateFields dates={dates} change={updateDates} />
          <button className="portfolio-quiet" type="submit" disabled={!!booking}>Calculate quote <ArrowRight size={17} aria-hidden="true" /></button>
        </form>
        {error && <p role="alert" className="form-error">{error}</p>}
        {quote && <section className="portfolio-quote-result stack" aria-label="Sample quote">
          <div aria-live="polite"><QuoteSummary quote={quote} /></div>
          {booking ? <div className="portfolio-confirmation" role="status">
            <strong><Check size={18} aria-hidden="true" /> Demo reservation {booking.reference} created</strong>
            <Link className="portfolio-quiet" to="/staff">See it in the staff dashboard <ArrowRight size={16} aria-hidden="true" /></Link>
          </div> : <button type="button" className="portfolio-primary" onClick={() => setBooking(reserve(vehicle, dates))}>
            Create demo reservation <ArrowRight size={17} aria-hidden="true" />
          </button>}
        </section>}
      </section>
    </div>
  </>
}

function StaffPreview({ bookings }: { bookings: Booking[] }) {
  const [branch, selectBranch] = useState('')
  const fleet = vehicles.filter(vehicle => !branch || vehicle.branch === branch)
  const rows = [...bookings].reverse().flatMap(booking => {
    const vehicle = fleet.find(item => item.slug === booking.slug)
    return vehicle ? [{ ...booking, vehicle }] : []
  })
  const metrics = [
    { label: 'Fleet vehicles', value: fleet.length, Icon: CarFront },
    { label: 'Picked up', value: rows.filter(item => item.status === 'Picked up').length, Icon: CarFront },
    { label: 'Confirmed', value: rows.filter(item => item.status === 'Confirmed').length, Icon: CalendarDays },
    { label: 'Pending review', value: rows.filter(item => item.status === 'Pending').length, Icon: Clock3 },
  ]
  return <>
    <section className="portfolio-staff-hero">
      <div><p className="portfolio-kicker"><ClipboardList size={16} aria-hidden="true" /> Operations</p><h1>Staff dashboard</h1><p>Review the sample fleet and reservations by branch.</p></div>
      <BranchField label="Branch" value={branch} change={selectBranch} />
    </section>
    <section className="portfolio-metrics" aria-label="Fleet summary">
      {metrics.map(({ label, value, Icon }) => <div className="portfolio-panel portfolio-metric" key={label}>
        <span><Icon size={17} aria-hidden="true" />{label}</span><strong>{value}</strong>
      </div>)}
    </section>
    <section className="portfolio-panel portfolio-activity" aria-labelledby="portfolio-bookings-title">
      <div className="portfolio-heading-row"><h2 id="portfolio-bookings-title">Reservations</h2><p role="status">{rows.length} in this view</p></div>
      <ul className="portfolio-bookings">{rows.map(row => <li key={row.reference}>
        <div><strong>{row.vehicle.name}</strong><small>{row.reference} · {row.vehicle.branch}</small></div>
        <span className="portfolio-booking-date"><CalendarDays size={16} aria-hidden="true" />{dateLabel(row.start)} – {dateLabel(row.end)}</span>
        <span className={'portfolio-status portfolio-status-' + row.status.toLowerCase().replaceAll(' ', '-')}>{row.status}</span>
      </li>)}</ul>
    </section>
  </>
}

function Missing() {
  return <div className="portfolio-panel"><h1>Page unavailable</h1><Link to="/">Browse demo vehicles</Link></div>
}

function Demo() {
  const { pathname, search } = useLocation()
  const [bookings, setBookings] = useState(loadBookings)
  useEffect(() => {
    document.getElementById('demo-main')?.focus({ preventScroll: true })
    window.scrollTo({ top: 0, behavior: 'instant' })
  }, [pathname])
  useEffect(() => {
    try { sessionStorage.setItem(storageKey, JSON.stringify(bookings)) } catch { /* The current page can keep the demo state. */ }
  }, [bookings])

  function reserve(vehicle: Vehicle, dates: Dates): Booking {
    const booking: Booking = { ...dates, slug: vehicle.slug, reference: 'DEMO-' + (104 + bookings.length), status: 'Pending' }
    setBookings(current => [...current, booking])
    return booking
  }

  return <div className="portfolio-app">
    <header className="portfolio-header"><div className="wrap">
      <Link to="/" className="portfolio-brand">
        <img src={assets + 'autosphere.svg'} width="36" height="36" alt="" />AutoSphere
        <span className="portfolio-demo-tag">Demo</span>
      </Link>
      <nav aria-label="Demo navigation">
        <NavLink to="/" end><CarFront size={17} aria-hidden="true" /> Browse vehicles</NavLink>
        <NavLink to="/staff"><ClipboardList size={17} aria-hidden="true" /> Staff dashboard</NavLink>
      </nav>
    </div></header>
    <main className="wrap portfolio-main" id="demo-main" tabIndex={-1}>
      <Routes>
        <Route index element={<Fleet key={search} />} />
        <Route path="vehicle/:slug" element={<RentalQuote key={pathname + search} reserve={reserve} />} />
        <Route path="staff" element={<StaffPreview bookings={bookings} />} />
        <Route path="*" element={<Missing />} />
      </Routes>
    </main>
    <footer className="portfolio-footer"><div className="wrap">
      <p>Portfolio demo with fictional data. Reservations stay in this browser tab.</p>
      <a href="https://github.com/walidchy/AutoSphere">Source code and full-app setup <ArrowRight size={15} aria-hidden="true" /></a>
    </div></footer>
  </div>
}

createRoot(document.getElementById('root')!).render(
  <StrictMode><HashRouter><LocaleProvider><Demo /></LocaleProvider></HashRouter></StrictMode>,
)
