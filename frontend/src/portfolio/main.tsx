import { StrictMode, useEffect, useState } from 'react'
import { createRoot } from 'react-dom/client'
import { HashRouter, Link, NavLink, Route, Routes, useLocation, useParams } from 'react-router-dom'
import { CarFront, ClipboardList, MapPin, ShieldCheck, Wrench } from 'lucide-react'
import { LocaleProvider } from '../locale'
import { QuoteSummary } from '../QuoteSummary'
import { Field, money, Select } from '../ui'
import type { Quote } from '../types'
import '../index.css'
import './portfolio.css'

const assets = import.meta.env.BASE_URL
const currency = 'MAD'
const vehicles = [
  { slug: 'bmw-4-series', name: 'BMW 4 Series', branch: 'Casablanca', image: 'bmw.webp', seats: 4, daily: 120_000, deposit: 250_000 },
  { slug: 'defender-110', name: 'Land Rover Defender 110', branch: 'Marrakech', image: 'defender.webp', seats: 5, daily: 175_000, deposit: 350_000 },
  { slug: 'porsche-718', name: 'Porsche 718 Spyder', branch: 'Casablanca', image: 'porsche.webp', seats: 2, daily: 220_000, deposit: 500_000 },
]
const bookings = [
  { reference: 'DEMO-104', slug: 'bmw-4-series', status: 'Picked up' },
  { reference: 'DEMO-105', slug: 'defender-110', status: 'Confirmed' },
  { reference: 'DEMO-106', slug: 'porsche-718', status: 'Pending' },
]
const branches = [...new Set(vehicles.map(vehicle => vehicle.branch))]

function localDate(offset = 0) {
  const [year, month, day] = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Africa/Casablanca', year: 'numeric', month: '2-digit', day: '2-digit',
  }).format(new Date()).split('-').map(Number)
  return new Date(Date.UTC(year, month - 1, day + offset)).toISOString().slice(0, 10)
}

function Fleet() {
  const [branch, selectBranch] = useState('')
  const available = vehicles.filter(vehicle => !branch || vehicle.branch === branch)
  return <>
    <section className="demo-hero">
      <div><h1>Explore the rental fleet</h1><p>Choose a branch, browse cars, and work out the cost of a rental.</p></div>
      <img src={assets + 'images/hero.webp'} alt="" width="720" height="320" />
    </section>
    <section className="stack" aria-label="Rental vehicles">
      <div className="demo-fleet-filter">
        <Field label="Pickup branch"><Select value={branch} onChange={event => selectBranch(event.target.value)}>
          <option value="">All branches</option>{branches.map(city => <option key={city}>{city}</option>)}
        </Select></Field>
        <span role="status">{available.length} {available.length === 1 ? 'vehicle' : 'vehicles'}</span>
      </div>
      <div className="vehicle-grid">{available.map(vehicle => <article className="vehicle-card" key={vehicle.slug}>
        <div className="vehicle-image"><Link to={'/vehicle/' + vehicle.slug} aria-label={'View ' + vehicle.name}>
          <img src={assets + 'images/' + vehicle.image} alt={vehicle.name} loading="lazy" />
        </Link></div>
        <div className="vehicle-copy">
          <div className="vehicle-meta"><span><MapPin size={14} aria-hidden="true" />{vehicle.branch}</span><span>{vehicle.seats} seats</span></div>
          <h2 className="demo-car-name"><Link to={'/vehicle/' + vehicle.slug}>{vehicle.name}</Link></h2>
          <div className="vehicle-price"><strong>{money(vehicle.daily, currency)} / day</strong>
            <Link className="button outline" to={'/vehicle/' + vehicle.slug} aria-label={'Get a quote for ' + vehicle.name}>Get a quote</Link>
          </div>
        </div>
      </article>)}</div>
    </section>
  </>
}

function RentalQuote() {
  const { slug } = useParams()
  const vehicle = vehicles.find(item => item.slug === slug)
  const today = localDate()
  const [start, setStart] = useState(() => localDate(1))
  const [end, setEnd] = useState(() => localDate(3))
  const [quote, setQuote] = useState<Quote>()
  const [error, setError] = useState('')
  if (!vehicle) return <Missing />
  return <>
    <Link to="/">Back to the fleet</Link>
    <div className="page-heading"><h1>{vehicle.name}</h1><p>{vehicle.branch} pickup · {vehicle.seats} seats</p></div>
    <div className="demo-quote-layout">
      <img className="demo-quote-photo" src={assets + 'images/' + vehicle.image} alt={vehicle.name} />
      <section className="surface stack" aria-label="Rental estimate">
        <h2>Rental estimate</h2>
        <form className="stack" onSubmit={event => {
          event.preventDefault()
          const days = (Date.parse(end) - Date.parse(start)) / 86_400_000
          if (!Number.isInteger(days) || days < 1 || days > 30) {
            setError('Choose a return date 1 to 30 days after pickup.')
            return
          }
          const base = days * vehicle.daily
          setError('')
          setQuote({ currency, days, base, total: base, deposit: vehicle.deposit, options: [], included_km: days * 200 })
        }} onChange={() => { setQuote(undefined); setError('') }}>
          <Field label="Pickup date"><input type="date" required min={today} value={start} onChange={event => setStart(event.target.value)} /></Field>
          <Field label="Return date"><input type="date" required min={start || today} value={end} onChange={event => setEnd(event.target.value)} /></Field>
          <button type="submit" className="button primary">Calculate quote</button>
        </form>
        {error && <p role="alert" className="form-error">{error}</p>}
        {quote && <section className="stack" aria-label="Sample quote" aria-live="polite"><QuoteSummary quote={quote} /></section>}
        <p className="muted">Sample pricing includes a daily rate and a refundable deposit.</p>
      </section>
    </div>
  </>
}

function StaffPreview() {
  const [branch, selectBranch] = useState('')
  const selectedFleet = vehicles.filter(vehicle => !branch || vehicle.branch === branch)
  const rows = bookings.flatMap(booking => {
    const vehicle = selectedFleet.find(item => item.slug === booking.slug)
    return vehicle ? [{ ...booking, vehicle }] : []
  })
  return <>
    <div className="page-heading"><h1>Staff dashboard</h1><p>Read-only preview of fleet and reservations.</p></div>
    <Field label="Branch"><Select value={branch} onChange={event => selectBranch(event.target.value)}>
      <option value="">All branches</option>{branches.map(city => <option key={city}>{city}</option>)}
    </Select></Field>
    <section className="metric-grid demo-metrics" aria-label="Fleet summary">
      <div className="metric"><span><CarFront size={17} aria-hidden="true" />Fleet vehicles</span><strong>{selectedFleet.length}</strong></div>
      <div className="metric"><span><ShieldCheck size={17} aria-hidden="true" />In use</span><strong>{rows.filter(item => item.status === 'Picked up').length}</strong></div>
      <div className="metric"><span><ClipboardList size={17} aria-hidden="true" />Upcoming</span><strong>{rows.filter(item => item.status === 'Confirmed').length}</strong></div>
      <div className="metric"><span><Wrench size={17} aria-hidden="true" />Pending review</span><strong>{rows.filter(item => item.status === 'Pending').length}</strong></div>
    </section>
    <section className="surface stack" aria-label="Sample reservations">
      <h2>Sample reservations</h2>
      <div className="account-entries">{rows.map(row => <article className="demo-booking" key={row.reference}>
        <div><strong>{row.vehicle.name}</strong><small>{row.reference} · {row.vehicle.branch}</small></div>
        <span>{row.status}</span>
      </article>)}</div>
    </section>
  </>
}

function Missing() {
  return <div className="page-heading"><h1>Page unavailable</h1><Link to="/">Browse demo vehicles</Link></div>
}

function Demo() {
  const { pathname } = useLocation()
  useEffect(() => {
    const main = document.getElementById('demo-main')
    main?.focus({ preventScroll: true })
    window.scrollTo({ top: 0, behavior: 'instant' })
  }, [pathname])
  return <>
    <header className="demo-header"><div className="wrap">
      <Link to="/" className="demo-brand"><img src={assets + 'autosphere.svg'} width="32" height="32" alt="" />AutoSphere</Link>
      <nav aria-label="Demo navigation"><NavLink to="/" end>Browse vehicles</NavLink><NavLink to="/staff">Staff dashboard</NavLink></nav>
    </div></header>
    <main className="wrap demo-main stack" id="demo-main" tabIndex={-1}>
      <p className="demo-note">Portfolio demo with fictional vehicles and bookings.</p>
      <Routes>
        <Route index element={<Fleet />} />
        <Route path="vehicle/:slug" element={<RentalQuote key={pathname} />} />
        <Route path="staff" element={<StaffPreview />} />
        <Route path="*" element={<Missing />} />
      </Routes>
    </main>
    <footer className="wrap demo-footer"><a href="https://github.com/walidchy/AutoSphere">Source code and full-app setup</a></footer>
  </>
}

createRoot(document.getElementById('root')!).render(
  <StrictMode><HashRouter><LocaleProvider><Demo /></LocaleProvider></HashRouter></StrictMode>,
)
