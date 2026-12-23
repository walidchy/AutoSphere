import { useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, CalendarDays, Check, Cog, Fuel, Gauge, MapPin, Users, Zap } from 'lucide-react'
import { Link, useLocation, useParams, useSearchParams } from 'react-router-dom'
import { api, useMeta, useSession } from './api'
import { BranchServiceDetails } from './BranchDetails'
import { useCommerceCopy } from './commerceCopy'
import { useLocale } from './locale'
import { PublishedReviews } from './Content'
import { readVehicles } from './shortlist'
import { TransportFields, transportFrom } from './RentalTransport'
import { QuoteSummary } from './QuoteSummary'
import { PageState } from './PageState'
import { VehicleGallery } from './VehicleGallery'
import type { Booking, Lead, MediaPhoto, Meta, Quote, RentalOption, TransportInput, Vehicle } from './types'
import { dateLabel, ErrorBox, Field, Loading, money, Select, Status } from './ui'

type RentalSelection = { vehicle_id: number; class_category_id?: never } | { class_category_id: number; vehicle_id?: never }
export type RentalInput = RentalSelection & TransportInput & { branch_id: number; return_branch_id: number; starts_at: string; ends_at: string; options: number[]; coupon?: string }

type Details = { vehicle: Vehicle; gallery?: MediaPhoto[]; options: RentalOption[]; busy: { starts_at: string; ends_at: string }[] }

function BookingForm({ vehicle, options, meta }: { vehicle: Vehicle; options: RentalOption[]; meta?: Meta }) {
  const label = useCommerceCopy()
  const { locale, t } = useLocale()
  const [params] = useSearchParams()
  const location = useLocation()
  const login = '/sign-in?next=' + encodeURIComponent(location.pathname + location.search)
  const { data: user } = useSession()
  const client = useQueryClient()
  const [step, setStep] = useState(1)
  const [starts, setStarts] = useState(params.get('starts_at') || '')
  const [byClass, setByClass] = useState(false)
  const [ends, setEnds] = useState(params.get('ends_at') || '')
  const [returnBranch, setReturnBranch] = useState(params.get('return_branch') || String(vehicle.branch_id))
  const [selected, setSelected] = useState<number[]>([])
  const [coupon, setCoupon] = useState(params.get('coupon') || '')
  const [phone, setPhone] = useState('')
  const [method, setMethod] = useState('at_agency')
  const [requestKey, setRequestKey] = useState(() => crypto.randomUUID())
  const category = meta?.categories.find(item => item.id === vehicle.category_id)
  const assignment = byClass && category?.class_reservations
    ? { class_category_id: category.id }
    : { vehicle_id: vehicle.id }
  const input: RentalInput = { ...assignment, branch_id: vehicle.branch_id, return_branch_id: Number(returnBranch),
    starts_at: starts, ends_at: ends, options: selected, coupon: coupon.trim() || undefined }
  const estimate = useMutation({
    mutationFn: (request: RentalInput) => api<Quote>('/catalog/quote', { method: 'POST', body: request }),
    onSuccess: () => { setStep(2); setRequestKey(crypto.randomUUID()) },
  })
  const booking = useMutation({
    mutationFn: () => api<Booking>('/customer/bookings', { method: 'POST', body: {
      ...estimate.variables, phone, terms_accepted: true, payment_method: method, request_key: requestKey,
      expected_total: estimate.data?.total, expected_deposit: estimate.data?.deposit,
    } }),
    onSuccess: () => { setStep(3); void client.invalidateQueries({ queryKey: ['customer'] }); void client.invalidateQueries({ queryKey: ['vehicle', vehicle.slug] }) },
  })
  const branch = meta?.branches.find(item => item.id === vehicle.branch_id)
  const quoted = estimate.variables
  const destination = meta?.branches.find(item => item.id === quoted?.return_branch_id)
  return <section className="reservation-panel">
    {!input.class_category_id && <div className="reservation-price"><strong>{money(vehicle.daily_rate || 0, meta?.currency, locale)}</strong><span> / {label('day')}</span></div>}
    {!input.class_category_id && !!vehicle.hourly_rate && <p className="muted">{money(vehicle.hourly_rate, meta?.currency, locale)} / {label('hour')}</p>}
    <h2>{label(step === 1 ? 'rentalPlan' : step === 2 ? 'rentalReview' : 'rentalReceived')}</h2>
    {step < 3 && <>
      <ol className="reservation-progress" aria-label={label('rentalStep')}>
        {({ en: ['Rental details', 'Review quote'], fr: ['Détails de la location', 'Vérifier le devis'], ar: ['تفاصيل التأجير', 'مراجعة العرض'] }[locale])
          .map((name, index) => <li key={name} aria-current={step === index + 1 ? 'step' : undefined}>{name}</li>)}
      </ol>
      <p className="muted">{branch?.name || t.pickup}</p>
    </>}
    {step === 1 && <form className="stack reservation-stage" onSubmit={event => {
      event.preventDefault()
      estimate.mutate({ ...input, ...transportFrom(new FormData(event.currentTarget)) })
    }}>
      {category?.class_reservations && <>
        <label className="check-line"><input type="checkbox" checked={byClass} disabled={estimate.isPending} onChange={event => { setByClass(event.target.checked); estimate.reset() }} />{label('classChoice')} · {category.name}</label>
        {input.class_category_id && <p className="muted">{label('classDetails')}</p>}
      </>}
      <Field label={t.dropoff}><Select value={returnBranch} onChange={event => setReturnBranch(event.target.value)} required>
        {meta?.branches.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
      </Select></Field>
      <Field label={(locale === 'en' ? 'Pickup' : t.pickupDate) + ' · ' + (meta?.timezone || 'Africa/Casablanca')}><input value={starts} onChange={event => setStarts(event.target.value)} type="datetime-local" required /></Field>
      <Field label={label('returnTime')}><input value={ends} onChange={event => setEnds(event.target.value)} type="datetime-local" min={starts || undefined} required /></Field>
      <TransportFields leg="delivery" zones={meta?.delivery_zones} branch={vehicle.branch_id} currency={meta?.currency} initial={quoted?.delivery} />
      <TransportFields key={returnBranch} leg="collection" zones={meta?.delivery_zones} branch={Number(returnBranch)} currency={meta?.currency}
        initial={Number(returnBranch) === quoted?.return_branch_id ? quoted.collection : undefined} />
      <Field label={label('promotion')}><input value={coupon} onChange={event => setCoupon(event.target.value)} maxLength={32} autoComplete="off" /></Field>
      {!!options.length && <fieldset className="option-list"><legend>{label('extras')}</legend>{options.map(option =>
        <label key={option.id}><input type="checkbox" checked={selected.includes(option.id)} onChange={event => setSelected(previous => event.target.checked ? [...previous, option.id] : previous.filter(id => id !== option.id))} />
          {option.name} <small>{money(option.price, meta?.currency)}{option.per_day ? '/day' : ''}</small></label>)}</fieldset>}
      <ErrorBox error={estimate.error} />
      <button className="button primary wide" disabled={estimate.isPending || (!!ends && ends <= starts)}><CalendarDays size={17} />{label(estimate.isPending ? 'checking' : 'priceCheck')}</button>
    </form>}
    {step === 2 && estimate.data && quoted && <form className="stack reservation-stage" onSubmit={event => { event.preventDefault(); booking.mutate() }}>
      {quoted.class_category_id && <p><strong>{label('classType')} · {category?.name}</strong></p>}
      <QuoteSummary quote={estimate.data} />
      <p className="muted">{quoted.starts_at.replace('T', ' ')} to {quoted.ends_at.replace('T', ' ')}. Return to {destination?.name || quoted.return_branch_id}.</p>
      {destination?.return_instructions && !quoted.collection && <p className="branch-instructions"><strong>{t.dropoff}</strong><br />{destination.return_instructions}</p>}
      {user?.role === 'customer' ? <>
        <Field label={label('phone')}><input type="tel" value={phone} onChange={event => setPhone(event.target.value)} minLength={7} maxLength={32} placeholder="+212…" required /></Field>
        <Field label={label('paymentPreference')}><Select value={method} onChange={event => setMethod(event.target.value)}><option value="at_agency">{label('agency')}</option><option value="bank_transfer">{label('bank')}</option></Select></Field>
        <label className="check-line"><input type="checkbox" required />{label('terms')}</label>
        <p className="terms">{meta?.terms}</p>
        {meta?.demo && <p className="notice">Demo booking. Use fictional contact information.</p>}
        <ErrorBox error={booking.error} />
        <button className="button primary wide" disabled={booking.isPending}>{label('submitRental')}</button>
      </> : user ? <p className="notice">Sign in with a customer account to request this rental.</p> : <Link to={login} className="button primary wide">{label('signInRequest')}</Link>}
      <button type="button" className="button outline wide" onClick={() => { booking.reset(); setStep(1) }}>{label('editRental')}</button>
    </form>}
    {step === 3 && booking.data && <div className="stack reservation-stage">
      <div className="notice success"><Check size={20} /> Reference {booking.data.reference}</div>
      {!!booking.data.requested_category_id && <p>{label('classType')} · {booking.data.vehicle.brand} {booking.data.vehicle.model}</p>}
      <p>Your branch will review the request. Track your pickup details and payment status in your account.</p>
      <Status value={booking.data.status} />
      <Link className="button primary wide" to={'/account/bookings/' + booking.data.id}>{label('viewRental')}</Link>
    </div>}
  </section>
}

function PurchaseForm({ vehicle, meta }: { vehicle: Vehicle; meta?: Meta }) {
  const { data: user } = useSession()
  const client = useQueryClient()
  const location = useLocation()
  const inquiry = useMutation({
    mutationFn: (body: { kind: string; message: string }) =>
      api<Lead>('/customer/sales', { method: 'POST', body: { ...body, vehicle_id: vehicle.id } }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: ['customer', 'sales'] }) },
  })
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    inquiry.mutate({ kind: String(data.get('kind')), message: String(data.get('message')) })
  }
  return <section className="reservation-panel">
    <div className="reservation-price"><strong>{money(vehicle.sale_price || 0, meta?.currency)}</strong></div><h2>Request information</h2>
    <p className="muted">Your inquiry goes to the vehicle’s sales branch.</p>
    {inquiry.data ? <div className="stack"><div role="status" className="notice success"><Check size={18} />Reference {inquiry.data.reference}</div><Link className="button primary wide" to="/account/sales">Track purchase inquiry</Link></div> :
      user?.role === 'customer' ? <form className="stack" onSubmit={submit}>
        <Field label="I want to"><Select name="kind"><option value="inquiry">Ask a question</option><option value="quotation">Request a quotation</option><option value="test_drive">Request a test drive</option><option value="viewing">Schedule a viewing</option><option value="offer">Submit an offer</option></Select></Field>
        <Field label="Message (optional)"><textarea name="message" maxLength={2000} rows={4} placeholder="Tell the sales branch what would help." /></Field>
        <ErrorBox error={inquiry.error} /><button className="button primary wide" disabled={inquiry.isPending}>Send purchase inquiry</button>
      </form> : user ? <p className="notice">Use a customer account to send an inquiry.</p> :
        <Link className="button primary wide" to={'/sign-in?next=' + encodeURIComponent(location.pathname + location.search)}>Sign in to inquire</Link>}
  </section>
}

const dayCopy = {
  en: { title: 'The next two weeks', free: 'Free', taken: 'Reserved', note: 'Use the date form to verify a rental.' },
  fr: { title: 'Les deux prochaines semaines', free: 'Libre', taken: 'Réservé', note: 'Vérifiez vos dates dans le formulaire.' },
  ar: { title: 'الأسبوعان القادمان', free: 'متاح', taken: 'محجوز', note: 'تحقق من تواريخك في النموذج.' },
}

/** Two weeks at a glance. A day counts as taken as soon as part of it is. */
function Fortnight({ busy, timezone = 'Africa/Casablanca' }: { busy: Details['busy']; timezone?: string }) {
  const { locale } = useLocale()
  const copy = dayCopy[locale]
  const [days] = useState(() => Array.from({ length: 14 }, (_, index) => new Date(Date.now() + index * 86_400_000)))
  const key = (date: Date) => new Intl.DateTimeFormat('en-CA', { timeZone: timezone }).format(date)
  const taken = (date: Date) => busy.some(item => key(date) >= key(new Date(item.starts_at)) && key(date) <= key(new Date(item.ends_at)))
  return <><h3>{copy.title}</h3>
    <ul className="day-strip">{days.map(date => {
      const reserved = taken(date)
      return <li key={key(date)} className={reserved ? 'busy' : undefined} title={reserved ? copy.taken : copy.free}>
        <small>{new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: timezone }).format(date)}</small>{new Intl.DateTimeFormat(locale, { day: 'numeric', timeZone: timezone }).format(date)}
        <span className="sr-only">{reserved ? copy.taken : copy.free}</span></li>
    })}</ul>
    <p className="day-key"><span>{copy.free}</span><span>{copy.taken}</span></p></>
}

export function VehicleDetail() {
  const { locale, t } = useLocale()
  const { slug } = useParams()
  const [params, setParams] = useSearchParams()
  const { data: meta } = useMeta()
  const detail = useQuery({ queryKey: ['vehicle', slug], queryFn: () => api<Details>('/catalog/vehicles/' + encodeURIComponent(slug || '')) })
  const vehicle = detail.data?.vehicle
  useEffect(() => {
    if (!vehicle) return
    localStorage.setItem('autosphere.recent', JSON.stringify([vehicle, ...readVehicles('autosphere.recent').filter(item => item.id !== vehicle.id)].slice(0, 6)))
  }, [vehicle])
  if (detail.isPending) return <main className="wrap page-standard"><Loading /></main>
  if (detail.isError || !detail.data || !vehicle) return <PageState error={detail.error} retry={() => { void detail.refetch() }} />
  const buy = (!!vehicle.sale_price && params.get('mode') === 'buy') || !vehicle.daily_rate
  const branch = meta?.branches.find(item => item.id === vehicle.branch_id)
  function changeMode(value: string) {
    const next = new URLSearchParams(params)
    next.set('mode', value)
    setParams(next)
  }
  const category = meta?.categories.find(item => item.id === vehicle.category_id)
  const root = buy ? '/buy' : '/rent'
  return <main className="listing-page">
    <div className="listing-stage"><div className="wrap">
      <nav className="crumbs" aria-label="Breadcrumb"><Link to={root}>{buy ? t.buy : t.rent}</Link><span aria-hidden="true">/</span>
        {category && <><Link to={root + '?category=' + category.id}>{category.name}</Link><span aria-hidden="true">/</span></>}<span aria-current="page">{vehicle.brand} {vehicle.model}</span></nav>
      <div className="listing-title"><div><h1>{vehicle.brand} {vehicle.model}</h1>
        <p className="detail-meta"><span><MapPin size={18} />{branch?.name || 'Agency pickup'}</span><span>{vehicle.year}</span><span className="plate"><span>{vehicle.reference}</span></span></p></div></div>
    </div></div>
    <div className="wrap detail-layout">
      <div className="stack">
        <div className="gallery-stage"><VehicleGallery key={vehicle.id} photos={detail.data.gallery || []} fallback={vehicle.image} model={vehicle.brand + ' ' + vehicle.model} />
        {meta?.demo && vehicle.image && !detail.data.gallery?.length && <small>Illustrative model photo · Condition photos are supplied by the branch.</small>}</div>
        <div className="spec-tiles">
          {vehicle.fuel && <div>{vehicle.fuel === 'Electric' ? <Zap /> : <Fuel />}<span>Fuel<strong>{vehicle.fuel}</strong></span></div>}
          {vehicle.transmission && <div><Cog /><span>Transmission<strong>{vehicle.transmission}</strong></span></div>}
          {vehicle.seats && <div><Users /><span>Capacity<strong>{vehicle.seats} seats</strong></span></div>}
          {!!vehicle.mileage && <div><Gauge /><span>Mileage<strong>{vehicle.mileage.toLocaleString(locale)} km</strong></span></div>}
          <div><BadgeCheck /><span>Condition<strong style={{ textTransform: 'capitalize' }}>{vehicle.condition}</strong></span></div>
        </div>
        <section className="surface"><h2>Vehicle details</h2><p>{vehicle.description || 'Contact the branch for additional specifications.'}</p></section>
        {!!vehicle.daily_rate && <section className="surface"><h2>Fleet availability</h2>
          <Fortnight busy={detail.data.busy} timezone={meta?.timezone} />
          <p className="muted">{dayCopy[locale].note}</p>
          {detail.data.busy.length ? <ul className="busy-list">{detail.data.busy.slice(0, 8).map(item => <li key={item.starts_at}>{dateLabel(item.starts_at, meta?.timezone)} – {dateLabel(item.ends_at, meta?.timezone)}</li>)}</ul> : null}
        </section>}
        {branch && <section className="surface"><h2>{t.pickup}</h2><p>{branch.name} · {branch.address}</p><BranchServiceDetails branch={branch} /></section>}
        <PublishedReviews vehicle={vehicle.slug} />
      </div>
      <aside className="detail-sidebar">
        {!!vehicle.daily_rate && !!vehicle.sale_price && <div className="segmented wide"><button aria-pressed={!buy} className={buy ? '' : 'selected'} onClick={() => changeMode('rent')}>Rent this vehicle</button><button aria-pressed={buy} className={buy ? 'selected' : ''} onClick={() => changeMode('buy')}>Buy this vehicle</button></div>}
        {buy ? <PurchaseForm key={vehicle.id} vehicle={vehicle} meta={meta} /> : <BookingForm key={vehicle.id} vehicle={vehicle} options={detail.data.options} meta={meta} />}
      </aside>
    </div>
  </main>
}
