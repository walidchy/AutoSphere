import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { ArrowRight, CalendarDays, Car, CarFront, ClipboardCheck, Cog, Fuel, GitCompareArrows, Grid2X2, Headphones, Heart, KeyRound, List, MapPin, Search, ShieldCheck, SlidersHorizontal, Users, X, Zap } from 'lucide-react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { api, useMeta } from './api'
import { PublishedReviews, useFaqs } from './Content'
import { useLocale } from './locale'
import { useCommerceCopy } from './commerceCopy'
import { useToast } from './Toast'
import { Showroom } from './Showroom'
import { fleetPhoto, studio, typePhotos } from './photos'
import { readVehicles, useShortlist } from './shortlist'
import type { Meta, Page, Vehicle } from './types'
import { ErrorBox, Field, money, Paging, Select } from './ui'
import { PageState } from './PageState'

type Mode = 'rent' | 'buy'

function readCatalogFilters(form: HTMLFormElement) {
  const filters = new URLSearchParams()
  for (const [key, value] of new FormData(form)) {
    const text = String(value).trim()
    if (text) filters.set(key, key === 'max_price' ? String(Math.round(Number(text) * 100)) : text)
  }
  return filters
}

function invalidRentalDate(filters: URLSearchParams) {
  const start = filters.get('starts_at')
  const end = filters.get('ends_at')
  if (!start && !end) return null
  if (!start) return 'starts_at'
  return !end || end <= start ? 'ends_at' : null
}

function VehicleImage({ vehicle }: { vehicle: Vehicle }) {
  const label = useCommerceCopy()
  const photo = fleetPhoto(vehicle.image)
  if (!vehicle.image) return <div className="vehicle-placeholder"><CarFront size={42} strokeWidth={1.2} /><span>{label('photo')}</span></div>
  return <img loading="lazy" className={photo ? 'studio' : undefined} src={photo?.small ?? vehicle.image}
    srcSet={photo ? photo.small + ' 600w, ' + photo.large + ' 1200w' : undefined} sizes="(max-width: 700px) 92vw, (max-width: 1080px) 46vw, 420px"
    alt={vehicle.image_alt || (vehicle.brand + ' ' + vehicle.model)} />
}

function FleetSkeleton({ count = 3 }: { count?: number }) {
  const label = useCommerceCopy()
  return <div className="vehicle-grid fleet-skeleton" role="status" aria-label={label('loading')}>
    {Array.from({ length: count }, (_, index) => <div className="vehicle-card skeleton-card" aria-hidden="true" key={index}>
      <div className="skeleton-image" /><div className="skeleton-lines"><span /><span /><span /></div>
    </div>)}
  </div>
}

export function VehicleCard({ vehicle, mode = 'rent', search = '', meta }: { vehicle: Vehicle; mode?: Mode; search?: string; meta?: Meta }) {
  const { saved, compared, toggleSaved, toggleCompared } = useShortlist()
  const { t } = useLocale()
  const label = useCommerceCopy()
  const toast = useToast()
  const [error, setError] = useState<unknown>()
  const [saving, setSaving] = useState(false)
  const isSaved = saved.some(item => item.id === vehicle.id)
  const isCompared = compared.some(item => item.id === vehicle.id)
  const category = meta?.categories.find(item => item.id === vehicle.category_id)?.name
  const branch = meta?.branches.find(item => item.id === vehicle.branch_id)?.city
  const rate = mode === 'buy' || !vehicle.daily_rate ? vehicle.sale_price : vehicle.daily_rate
  const daily = mode === 'rent' && !!vehicle.daily_rate
  return <article className="vehicle-card">
    <div className="vehicle-image">
      <Link to={'/vehicle/' + vehicle.slug + search} aria-label={'View ' + vehicle.brand + ' ' + vehicle.model}><span className="lightbar" /><VehicleImage vehicle={vehicle} /></Link>
      {category && <span className="image-category">{category}</span>}
      <button title={t.saved} aria-label={isSaved ? 'Remove from favorites' : 'Save to favorites'} aria-pressed={isSaved} className="icon-button save-button" disabled={saving}
        onClick={async () => { setSaving(true); setError(undefined); try { await toggleSaved(vehicle); toast(label(isSaved ? 'removed' : 'saved')) } catch (failure) { setError(failure) } finally { setSaving(false) } }}>
        <Heart size={18} fill={isSaved ? 'currentColor' : 'none'} />
      </button>
    </div>
    <div className="vehicle-copy">
      <div className="vehicle-meta"><span><MapPin size={14} /> {branch || 'Agency pickup'}</span><span>{vehicle.year}</span></div>
      <h3><Link to={'/vehicle/' + vehicle.slug + search}>{vehicle.brand} {vehicle.model}</Link></h3>
      <div className="spec-row">{vehicle.transmission && <span><Cog size={16} />{vehicle.transmission}</span>}
        {vehicle.fuel && <span>{vehicle.fuel === 'Electric' ? <Zap size={16} /> : <Fuel size={16} />}{vehicle.fuel}</span>}{vehicle.seats && <span><Users size={16} />{vehicle.seats} seats</span>}</div>
      <div className="vehicle-price"><div>{rate ? <><strong>{money(rate, meta?.currency)}</strong>{daily && <small> / day</small>}</> : <small>Enquire for pricing</small>}</div>
        <div className="card-actions"><button className="icon-button" aria-label={isCompared ? 'Remove from comparison' : 'Add to comparison'} aria-pressed={isCompared} title={t.compare}
          onClick={() => { toggleCompared(vehicle); toast(label(isCompared ? 'compareRemove' : 'compared')) }}><GitCompareArrows size={18} /></button>
          <Link className="card-go" to={'/vehicle/' + vehicle.slug + search} tabIndex={-1} aria-hidden="true"><ArrowRight size={19} /></Link></div></div>
      <ErrorBox error={error} />
    </div>
  </article>
}

function SearchPanel({ meta }: { meta?: Meta }) {
  const { t } = useLocale()
  const label = useCommerceCopy()
  const [mode, setMode] = useState<Mode>('rent')
  const [branch, setBranch] = useState('')
  const [dateError, setDateError] = useState<ReturnType<typeof invalidRentalDate>>(null)
  const navigate = useNavigate()
  function search(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const query = readCatalogFilters(event.currentTarget)
    const invalid = invalidRentalDate(query)
    if (invalid) {
      setDateError(invalid)
      event.currentTarget.querySelector<HTMLInputElement>(`[name="${invalid}"]`)?.focus()
      return
    }
    navigate('/' + mode + (query.size ? '?' + query : ''))
  }
  return <div className="search-panel">
    <div className="search-tabs" aria-label="Vehicle search type">
      <button type="button" className={mode === 'rent' ? 'active' : ''} aria-pressed={mode === 'rent'} onClick={() => { setMode('rent'); setDateError(null) }}><CarFront size={20} />{t.rent}</button>
      <button type="button" className={mode === 'buy' ? 'active' : ''} aria-pressed={mode === 'buy'} onClick={() => { setMode('buy'); setDateError(null) }}><Car size={20} />{t.buy}</button>
    </div>
    <form className="quick-search" onSubmit={search} key={mode} onChange={() => setDateError(null)}>
      <Field label={<><MapPin size={14} /> {mode === 'rent' ? t.pickup : t.locations}</>}>
        <Select name="branch" value={branch} onChange={event => setBranch(event.target.value)}>
          <option value="">{t.allBranches}</option>
          {meta?.branches.map(location => <option key={location.id} value={location.id}>{location.city}</option>)}
        </Select>
      </Field>
      {mode === 'rent' ? <>
        <Field label={<><MapPin size={14} /> {t.dropoff}</>}><Select name="return_branch"><option value="">{t.sameBranch}</option>{meta?.branches.map(location => <option key={location.id} value={location.id}>{location.city}</option>)}</Select></Field>
        <Field label={<><CalendarDays size={14} /> {t.pickupDate}</>}><input type="datetime-local" name="starts_at" aria-invalid={dateError === 'starts_at'} aria-describedby={dateError === 'starts_at' ? 'home-date-error' : undefined} /></Field>
        <Field label={<><CalendarDays size={14} /> {t.returnDate}</>}><input type="datetime-local" name="ends_at" aria-invalid={dateError === 'ends_at'} aria-describedby={dateError === 'ends_at' ? 'home-date-error' : undefined} /></Field>
      </> : <>
        <Field label="Brand"><Select name="brand"><option value="">All brands</option>{meta?.brands.map(brand => <option key={brand}>{brand}</option>)}</Select></Field>
        <Field label={'Max. price (' + (meta?.currency || 'MAD') + ')'}><input name="max_price" type="number" min="1" max="10000000" placeholder="Any price" /></Field>
        <Field label="Condition"><Select name="condition"><option value="">Any condition</option><option value="new">New</option><option value="used">Used</option></Select></Field>
      </>}
      <Field label={t.category}><Select name="category"><option value="">{t.any}</option>{meta?.categories.map(category => <option key={category.id} value={category.id}>{category.name}</option>)}</Select></Field>
      <button className="button primary"><Search size={18} />{t.search}</button>
      {dateError && <p className="form-error catalog-date-error" id="home-date-error" role="alert">{label('rentalDatesError')}</p>}
    </form>
  </div>
}

function AgencyMap({ meta }: { meta?: Meta }) {
  const [branchId, setBranchId] = useState<number>()
  const branches = meta?.branches.filter(branch => branch.latitude !== null && branch.longitude !== null) || []
  const selected = branches.find(branch => branch.id === branchId)
  const latitude = Number(selected?.latitude)
  const longitude = Number(selected?.longitude)
  const marker = selected && new URLSearchParams({
    bbox: [longitude - .018, latitude - .013, longitude + .018, latitude + .013].join(','),
    layer: 'mapnik', marker: latitude + ',' + longitude,
  })
  if (!branches.length) return null
  return <div className="agency-map">
    <div className="row-actions">{branches.map(branch => <button key={branch.id} type="button" className="button outline"
      aria-pressed={branch.id === branchId} onClick={() => setBranchId(branch.id)}><MapPin size={16} />Map of {branch.city}</button>)}</div>
    {selected && <section className="surface"><h3>{selected.name}</h3><p>{selected.address}</p>
      <iframe src={'https://www.openstreetmap.org/export/embed.html?' + marker} title={'Map of ' + selected.name} loading="lazy" referrerPolicy="no-referrer" />
      <Link className="text-button" to={'/rent?branch=' + selected.id}>Browse this branch</Link>
    </section>}
  </div>
}

const homeJourney = {
  en: {
    location: 'Vehicle rental and sales across Morocco', photography: 'Illustrative photography', discover: 'View cars for sale',
    title: 'How to reserve your vehicle', guide: 'Read the rental guides',
    steps: [['Choose your dates', 'Check vehicles for your pickup and return locations.'],
      ['Review your quote', 'See rental charges, selected extras, and the refundable deposit before you request.'],
      ['Follow your reservation', 'Your branch reviews the request. Your account shows its status and pickup details.']],
  },
  fr: {
    location: 'Location et vente de véhicules au Maroc', photography: 'Photo illustrative', discover: 'Voir les véhicules à vendre',
    title: 'Comment réserver votre véhicule', guide: 'Lire les guides de location',
    steps: [['Choisissez vos dates', 'Consultez les véhicules selon vos agences de départ et de retour.'],
      ['Vérifiez votre devis', 'Consultez le prix, les options et le dépôt remboursable avant votre demande.'],
      ['Suivez votre réservation', 'Votre agence examine la demande. Retrouvez son statut et les détails dans votre compte.']],
  },
  ar: {
    location: 'تأجير وبيع المركبات في المغرب', photography: 'صورة توضيحية', discover: 'عرض المركبات للبيع',
    title: 'كيفية حجز مركبتك', guide: 'اقرأ أدلة التأجير',
    steps: [['اختر مواعيدك', 'تحقق من المركبات حسب فرعي الاستلام والإرجاع.'],
      ['راجع عرض السعر', 'اطّلع على تكلفة التأجير والإضافات والوديعة القابلة للاسترداد قبل الطلب.'],
      ['تابع حجزك', 'يراجع فرعك الطلب. يمكنك متابعة حالة الحجز وتفاصيل الاستلام من حسابك.']],
  },
} as const
const journeyIcons = [CalendarDays, ClipboardCheck, KeyRound]

export function Home() {
  const { locale, t } = useLocale()
  const label = useCommerceCopy()
  const { data: meta } = useMeta()
  const faqs = useFaqs()
  const [mode, setMode] = useState<Mode>('rent')
  const [recent] = useState(() => readVehicles('autosphere.recent').slice(0, 3))
  const featured = useQuery({
    queryKey: ['catalog', 'featured', mode],
    queryFn: () => api<Page<Vehicle>>('/catalog?mode=' + mode + '&featured=1&per_page=6'),
  })
  const stage = useQuery({ queryKey: ['catalog', 'featured', 'rent'], queryFn: () => api<Page<Vehicle>>('/catalog?mode=rent&featured=1&per_page=6') })
  const content = meta?.homepage
  const title = (locale === 'en' && content?.title) || t.headline
  const journey = homeJourney[locale]
  // The road runs from the northern branch to the southern one.
  const northToSouth = [...(meta?.branches ?? [])].sort((a, b) => Number(b.latitude ?? 0) - Number(a.latitude ?? 0))
  const newsletter = useMutation({ mutationFn: (email: string) => api('/newsletter', { method: 'POST', body: { email } }) })
  const questions = faqs.data?.length ? faqs.data.map(item => [item.content.title, item.content.body]) :
    [['When is my rental confirmed?', 'After you submit a request, your branch reviews it. Follow the status and pickup information in your account.'],
      ['How do security deposits work?', 'Your quote shows the refundable security deposit separately from rental charges. The branch records its collection and release.'],
      ['Can I try a vehicle before buying?', 'Choose a vehicle for sale and submit a test drive request. Your branch can schedule an appointment and update your account.']]
  return <div className="marketplace-home">
    <section className="hero">
      <div className="wrap hero-inner">
        <div className="hero-content">
          <p className="eyebrow"><span />{journey.location}</p>
          <h1>{title === 'The road is yours.' ? <>The road<br />is <em>yours.</em></> : title}</h1>
          <p className="hero-subtitle">{(locale === 'en' && content?.subtitle) || t.subtitle}</p>
          <div className="hero-actions"><Link to="/rent" className="button primary"><CarFront size={19} />{t.fleet}</Link>
            <Link to="/buy" className="button hero-secondary">{journey.discover}</Link></div>
        </div>
        <Showroom vehicles={stage.data?.data ?? []} meta={meta} />
      </div>
    </section>
    <div className="wrap"><SearchPanel meta={meta} /></div>
    <div className="trust">
      <div className="wrap trust-grid">
        <div><MapPin /><span><strong>Local pickup</strong><small>Find a branch near you</small></span></div>
        <div><ShieldCheck /><span><strong>Upfront pricing</strong><small>See costs and deposits before booking</small></span></div>
        <div><CalendarDays /><span><strong>Flexible rentals</strong><small>Daily, weekly, and monthly</small></span></div>
        <div><Headphones /><span><strong>Booking support</strong><small>Get help from your account</small></span></div>
      </div>
    </div>
    <section className="wrap home-section home-collection">
      <div className="section-head">
        <div><p className="eyebrow"><span />{t.featured}</p><h2>{content?.collection_heading || 'Find your next drive.'}</h2></div>
        <div className="segmented"><button className={mode === 'rent' ? 'selected' : ''} aria-pressed={mode === 'rent'} onClick={() => setMode('rent')}>{t.rent}</button><button className={mode === 'buy' ? 'selected' : ''} aria-pressed={mode === 'buy'} onClick={() => setMode('buy')}>{t.buy}</button></div>
      </div>
      {featured.isError ? <ErrorBox error={featured.error} /> : featured.isPending ? <FleetSkeleton count={6} /> :
        featured.data.data.length ? <div className="vehicle-grid">{featured.data.data.map(vehicle => <VehicleCard key={vehicle.id} vehicle={vehicle} mode={mode} meta={meta} />)}</div> :
          <div className="empty">The featured collection is being updated.</div>}
      <div className="section-actions"><Link className="button outline" to={'/' + mode}>View {mode === 'rent' ? 'all rentals' : 'vehicles for sale'}</Link>{meta?.demo && <small>{t.demo} · {journey.photography}.</small>}</div>
    </section>
    <section className="home-journey">
      <div className="wrap home-section">
        <div className="section-head"><h2>{journey.title}</h2><Link className="button outline" to="/guides">{journey.guide}</Link></div>
        <ol>{journey.steps.map(([heading, description], index) => {
          const Icon = journeyIcons[index]
          return <li key={heading}><span className="journey-stone" aria-hidden="true"><Icon size={24} />{index + 1}</span><div><h3>{heading}</h3><p>{description}</p></div></li>
        })}</ol>
      </div>
    </section>
    {meta && <section className="category-band">
      <div className="wrap home-section"><div className="section-head"><div><h2>Every kind of journey.</h2></div><Link className="button outline" to="/rent">View all categories</Link></div>
        <div className="category-grid">{meta.categories.filter(category => typePhotos[category.slug] && category.slug !== 'utility').map(category =>
          <Link key={category.id} to={'/rent?category=' + category.id}><strong>{category.name}</strong><img src={studio(typePhotos[category.slug])} alt="" loading="lazy" /></Link>)}</div>
        {!!meta.brands.length && <div className="section-actions brand-links"><strong>Browse by brand</strong>{meta.brands.map(brand => <Link key={brand} to={'/rent?brand=' + encodeURIComponent(brand)}>{brand}</Link>)}</div>}
      </div>
    </section>}
    <section className="wrap home-section" id="locations">
      <div className="location-feature">
        <img src="/images/morocco-road.webp" loading="lazy" alt="A road through the hills of Morocco" />
        <div><p className="eyebrow"><span />{t.locations}</p><h2>{content?.story_heading || 'Pick up closer to your plans.'}</h2>
          <p>{content?.story_body || 'Start from a city that works for you. Browse each branch to see its fleet and pickup details.'}</p>
          <div className="location-links">{northToSouth.map(branch => <Link key={branch.id} to={'/rent?branch=' + branch.id}><strong>{branch.city}</strong><small>{branch.name} · {branch.address}</small></Link>)}</div>
        </div>
      </div>
      <AgencyMap meta={meta} />
    </section>
    {!!recent.length && <section className="wrap recent-section"><h2>{label('recent')}</h2><div className="vehicle-grid">
      {recent.map(vehicle => <VehicleCard vehicle={vehicle} key={vehicle.id} meta={meta} />)}
    </div></section>}
    <PublishedReviews />
    <section className="wrap home-section lower-home" id="support">
      <div><p className="eyebrow"><span />{t.support}</p><h2>Before you drive.</h2><div className="faq">
        {questions.map(([question, answer]) =>
          <details key={question}><summary>{question}</summary><p>{answer}</p></details>)}
      </div></div>
      <div className="newsletter"><h3>New to the fleet.</h3><p>Sign up for new arrivals and AutoSphere news.</p>
        <form onSubmit={event => { event.preventDefault(); newsletter.mutate(String(new FormData(event.currentTarget).get('email'))) }}>
          <Field label="Email address"><input name="email" type="email" placeholder="you@example.com" required /></Field>
          <button className="button primary" disabled={newsletter.isPending}>Subscribe</button>
        </form>
        {newsletter.isSuccess && <p role="status">You’re subscribed.</p>}<ErrorBox error={newsletter.error} />
      </div>
    </section>
  </div>
}

const catalogLinkFilters = ['sort', 'min_price', 'seats', 'year', 'max_mileage']
const accepted = ['q', 'branch', 'return_branch', 'brand', 'category', 'fuel', 'transmission', 'condition', 'page', 'starts_at', 'ends_at', 'max_price', ...catalogLinkFilters]

function CatalogSelect({ name, initial, empty, options }: {
  name: string
  initial: string | null
  empty: string
  options?: { value: string; label: string }[]
}) {
  const [value, setValue] = useState(initial || '')
  const label = useCommerceCopy()
  return <Select name={name} value={value} onChange={event => setValue(event.target.value)}>
    <option value="">{empty}</option>
    {value && !options?.some(option => option.value === value) && <option value={value}>{options ? value : label('loading')}</option>}
    {options?.map(option => <option key={option.value} value={option.value}>{option.label}</option>)}
  </Select>
}

export function Catalog({ mode }: { mode: Mode }) {
  const label = useCommerceCopy()
  const { t } = useLocale()
  const [params, setParams] = useSearchParams()
  const [layout, setLayout] = useState<'grid' | 'list'>('grid')
  const [filtersOpen, setFiltersOpen] = useState(false)
  const [dateError, setDateError] = useState<ReturnType<typeof invalidRentalDate>>(null)
  const [resetKey, setResetKey] = useState(0)
  const filterTrigger = useRef<HTMLButtonElement>(null)
  const firstFilter = useRef<HTMLInputElement>(null)
  const resultsHeading = useRef<HTMLHeadingElement>(null)
  const { data: meta } = useMeta()
  useEffect(() => {
    if (filtersOpen) firstFilter.current?.focus()
  }, [filtersOpen])

  function closeFilters() {
    setFiltersOpen(false)
    if (filterTrigger.current?.getClientRects().length) filterTrigger.current.focus()
  }

  const filtered = new URLSearchParams({ mode })
  for (const key of accepted) {
    const value = params.get(key)
    if (value) filtered.set(key, value)
  }
  const results = useQuery({ queryKey: ['catalog', filtered.toString()], queryFn: () => api<Page<Vehicle>>('/catalog?' + filtered) })
  const formKey = new URLSearchParams([...filtered].filter(([key]) => key !== 'sort' && key !== 'page')).toString()
  const update = (key: string, value: string) => {
    const next = new URLSearchParams(params)
    if (value) next.set(key, value); else next.delete(key)
    if (key !== 'page') next.delete('page')
    setParams(next)
    if (key === 'page') resultsHeading.current?.focus()
  }
  function apply(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const next = readCatalogFilters(event.currentTarget)
    const invalid = invalidRentalDate(next)
    if (invalid) {
      setDateError(invalid)
      event.currentTarget.querySelector<HTMLInputElement>(`[name="${invalid}"]`)?.focus()
      return
    }
    for (const key of catalogLinkFilters) {
      const value = params.get(key)
      if (value) next.set(key, value)
    }
    setParams(next)
    closeFilters()
  }
  function resetFilters() {
    setDateError(null)
    setResetKey(key => key + 1)
    setParams({})
  }
  const branches = meta?.branches.map(branch => ({ value: String(branch.id), label: branch.city }))
  const categories = meta?.categories.map(category => ({ value: String(category.id), label: category.name }))
  const brands = meta?.brands.map(brand => ({ value: brand, label: brand }))
  const category = meta?.categories.find(item => String(item.id) === params.get('category'))
  const itinerary = new URLSearchParams([...params].filter(([key]) => ['starts_at', 'ends_at', 'return_branch'].includes(key)))
  const cycle = !!category && /bicycl|bike|scooter/.test(category.slug)
  const show = category && typePhotos[category.slug] ? typePhotos[category.slug] : mode === 'rent' ? 'land-rover-defender-110' : 'mercedes-benz-g-63'
  const typeLink = (id?: number) => {
    const next = new URLSearchParams(params)
    if (id) next.set('category', String(id)); else next.delete('category')
    next.delete('page')
    return '/' + mode + (next.size ? '?' + next : '')
  }
  return <main className="catalog">
    <div className="catalog-head"><div className="wrap page-heading catalog-heading"><span className="lightbar" /><img key={show} src={'/images/fleet/' + show + '.webp'} alt="" /><div><h1>{label(mode === 'rent' ? 'rentalHeading' : 'saleHeading')}</h1>
      <p>{label(mode === 'rent' ? 'rentalIntro' : 'saleIntro')}</p></div>
      <nav className="catalog-modes" aria-label={t.rent + ' / ' + t.buy}><Link aria-current={mode === 'rent' ? 'page' : undefined} to="/rent">{t.rent}</Link>
        <Link aria-current={mode === 'buy' ? 'page' : undefined} to="/buy">{t.buy}</Link></nav>
    </div></div>
    <div className="wrap">
    {meta && <nav className="type-rail" aria-label={t.category}><Link to={typeLink()} aria-current={category ? undefined : 'true'}>{t.any}</Link>
      {meta.categories.filter(item => typePhotos[item.slug]).map(item => <Link key={item.id} to={typeLink(item.id)} aria-current={item.id === category?.id ? 'true' : undefined}>
        <img src={studio(typePhotos[item.slug])} alt="" loading="lazy" />{item.name}</Link>)}</nav>}
    <div className="catalog-layout">
      <aside id="catalog-filters" className={'filter-panel ' + (filtersOpen ? 'filters-open' : '')} onKeyDown={event => {
        if (event.key === 'Escape' && filtersOpen) closeFilters()
      }}>
        <div className="filter-heading"><h2>{label('filters')}</h2><div><button className="text-button" onClick={resetFilters}>{label('clear')}</button><button className="icon-button close-filters" aria-label={label('closeFilters')} onClick={closeFilters}><X size={17} /></button></div></div>
        <form key={formKey + ':' + resetKey} className="stack" onSubmit={apply} onChange={() => setDateError(null)}>
          <Field label={t.search}><input ref={firstFilter} name="q" defaultValue={params.get('q') || ''} maxLength={80} placeholder={label('findModel')} /></Field>
          <Field label={mode === 'rent' ? t.pickup : t.locations}><CatalogSelect name="branch" initial={params.get('branch')} empty={t.allBranches} options={branches} /></Field>
          <Field label={t.category}><CatalogSelect name="category" initial={params.get('category')} empty={t.any} options={categories} /></Field>
          <Field label="Brand"><CatalogSelect name="brand" initial={params.get('brand')} empty="All brands" options={brands} /></Field>
          {mode === 'rent' ? <>
            <Field label={t.dropoff}><CatalogSelect name="return_branch" initial={params.get('return_branch')} empty={t.sameBranch} options={branches} /></Field>
            <Field label={t.pickupDate}><input type="datetime-local" name="starts_at" defaultValue={params.get('starts_at') || ''} aria-invalid={dateError === 'starts_at'} aria-describedby={dateError === 'starts_at' ? 'catalog-date-error' : undefined} /></Field>
            <Field label={t.returnDate}><input type="datetime-local" name="ends_at" defaultValue={params.get('ends_at') || ''} aria-invalid={dateError === 'ends_at'} aria-describedby={dateError === 'ends_at' ? 'catalog-date-error' : undefined} /></Field>
            {dateError && <p className="form-error" id="catalog-date-error" role="alert">{label('rentalDatesError')}</p>}
          </> : <Field label="Condition"><Select name="condition" defaultValue={params.get('condition') || ''}><option value="">Any condition</option><option value="new">New</option><option value="used">Used</option></Select></Field>}
          <Field label={mode === 'rent' ? 'Max. daily rate (' + (meta?.currency || 'MAD') + ')' : 'Max. price (' + (meta?.currency || 'MAD') + ')'}><input type="number" min="1" max="10000000" name="max_price" defaultValue={params.get('max_price') ? Number(params.get('max_price')) / 100 : ''} /></Field>
          {!cycle && <><Field label="Fuel"><Select name="fuel" defaultValue={params.get('fuel') || ''}><option value="">All fuel types</option>{['Petrol', 'Diesel', 'Hybrid', 'Electric'].map(fuel => <option key={fuel}>{fuel}</option>)}</Select></Field>
            <Field label="Transmission"><Select name="transmission" defaultValue={params.get('transmission') || ''}><option value="">All transmissions</option><option>Automatic</option><option>Manual</option></Select></Field></>}
          <button className="button primary"><Search size={17} />{label('apply')}</button>
        </form>
      </aside>
      <section className="catalog-results" aria-labelledby="catalog-results">
        <h2 className="sr-only" id="catalog-results" tabIndex={-1} ref={resultsHeading}>{label('vehicleResults')}</h2>
        <div className="result-toolbar">
          <button ref={filterTrigger} className="button outline mobile-filters" aria-controls="catalog-filters" aria-expanded={filtersOpen} onClick={() => filtersOpen ? closeFilters() : setFiltersOpen(true)}><SlidersHorizontal size={16} />{label('filters')}</button>
          <span aria-live="polite">{results.data ? results.data.total + ' vehicles' : label('vehicleResults')}</span>
          <div className="toolbar-controls">
            <Select aria-label={label('sort')} value={params.get('sort') || 'recommended'} onChange={event => update('sort', event.target.value)}>
              <option value="recommended">{label('recommended')}</option><option value="price_asc">{label('lowest')}</option><option value="price_desc">{label('highest')}</option><option value="newest">{label('newest')}</option>
            </Select>
            <button className="icon-button" aria-label="Grid view" aria-pressed={layout === 'grid'} onClick={() => setLayout('grid')}><Grid2X2 size={17} /></button>
            <button className="icon-button" aria-label="List view" aria-pressed={layout === 'list'} onClick={() => setLayout('list')}><List size={18} /></button>
          </div>
        </div>
        {results.isError && <PageState workspace error={results.error} retry={() => { void results.refetch() }} />}
        {results.isPending ? <FleetSkeleton count={6} /> : results.data?.data.length ? <>
          <div className={'vehicle-grid catalog-grid ' + (layout === 'list' ? 'list-layout' : '')}>
            {results.data.data.map(vehicle => <VehicleCard key={vehicle.id} vehicle={vehicle} mode={mode} meta={meta} search={mode === 'buy' ? '?mode=buy' : itinerary.size ? '?' + itinerary : ''} />)}
          </div>
          <Paging current={results.data.current_page} last={results.data.last_page} go={page => update('page', String(page))} />
        </> : !results.isError && <div className="empty"><CarFront size={35} /><h3>{label('noVehicles')}</h3><p>{label('tryFilters')}</p><button className="button outline" onClick={resetFilters}>{label('clear')}</button></div>}
      </section>
    </div></div>
  </main>
}

export function Saved() {
  const { saved } = useShortlist()
  const { data: meta } = useMeta()
  return <main className="wrap page-standard"><div className="page-heading"><h1>Favorites</h1><p>Vehicles you’ve saved for another look.</p></div>
    {saved.length ? <div className="vehicle-grid">{saved.map(vehicle => <VehicleCard key={vehicle.id} vehicle={vehicle} meta={meta} />)}</div> :
      <div className="empty"><Heart size={28} /><p>Your favorites list is empty.</p><Link className="button primary" to="/rent">Browse vehicles</Link></div>}
  </main>
}

export function Compare() {
  const { compared, toggleCompared } = useShortlist()
  const { data: meta } = useMeta()
  const specs: [string, (v: Vehicle) => string | number | null][] = [
    ['Rental per day', v => v.daily_rate ? money(v.daily_rate, meta?.currency) : null],
    ['Sale price', v => v.sale_price ? money(v.sale_price, meta?.currency) : null],
    ['Refundable deposit', v => v.daily_rate ? money(v.deposit, meta?.currency) : null],
    ['Year', v => v.year], ['Condition', v => v.condition], ['Fuel', v => v.fuel],
    ['Transmission', v => v.transmission], ['Seats', v => v.seats], ['Mileage', v => v.mileage.toLocaleString() + ' km'],
  ]
  return <main className="wrap page-standard"><div className="page-heading"><h1>Compare vehicles</h1><p>Compare up to three vehicles side by side.</p></div>
    {!compared.length ? <div className="empty"><GitCompareArrows size={30} /><p>Add vehicles using the compare button on a listing.</p><Link className="button primary" to="/rent">Browse vehicles</Link></div> :
      <div className="table-scroll"><table className="compare-table"><thead><tr><th scope="col">Vehicle</th>{compared.map(vehicle => <th key={vehicle.id} scope="col"><VehicleImage vehicle={vehicle} />
        <Link to={'/vehicle/' + vehicle.slug}>{vehicle.brand} {vehicle.model}</Link>
        <button className="icon-button" aria-label={'Remove ' + vehicle.brand + ' ' + vehicle.model} onClick={() => toggleCompared(vehicle)}><X size={16} /></button></th>)}</tr></thead>
        <tbody>{specs.map(([label, value]) => <tr key={label} className={new Set(compared.map(value)).size > 1 ? 'different' : ''}><th scope="row">{label}</th>{compared.map(vehicle => <td key={vehicle.id}>{value(vehicle) ?? '—'}</td>)}</tr>)}</tbody>
      </table></div>}
  </main>
}
