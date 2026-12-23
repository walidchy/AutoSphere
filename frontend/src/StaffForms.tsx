import { useRef, useState, type FormEvent, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { CarFront, Plus, Search, X } from 'lucide-react'
import { Dialog } from 'radix-ui'
import { api, useMeta, useSession } from './api'
import { BranchServiceFields, branchServiceValues } from './BranchDetails'
import { useCommerceCopy } from './commerceCopy'
import { DocumentPanel } from './DocumentPanel'
import { StaffGallery } from './StaffGallery'
import { useToast } from './Toast'
import { useLocale } from './locale'
import { TransportFields, transportFrom } from './RentalTransport'
import type { Booking, Branch, Category, Content, Page, Quote, RentalOption, User, Vehicle } from './types'
import { ErrorBox, Field, Loading, money, nice, Paging, Select, Status } from './ui'
import { fleetPhoto } from './photos'
import { QuoteSummary } from './QuoteSummary'
import type { RentalInput } from './VehicleDetail'

const text = (form: FormData, name: string) => String(form.get(name) || '').trim()
const nullable = (form: FormData, name: string) => text(form, name) || null
const integer = (form: FormData, name: string) => text(form, name) ? Number(text(form, name)) : null
const minor = (form: FormData, name: string) => text(form, name) ? Math.round(Number(text(form, name)) * 100) : null

function VehicleSheet({ title, description, close, children }: { title: string; description: string; close: () => void; children: ReactNode }) {
  const trigger = useRef<HTMLElement | null>(null)
  return <Dialog.Root open onOpenChange={open => { if (!open) close() }}><Dialog.Portal>
    <Dialog.Overlay className="dialog-overlay edit-overlay" />
    <Dialog.Content className="vehicle-editor-sheet" onOpenAutoFocus={event => {
      trigger.current = document.activeElement instanceof HTMLElement ? document.activeElement : null
      event.preventDefault()
      if (event.currentTarget instanceof HTMLElement) event.currentTarget.focus()
    }} onCloseAutoFocus={event => {
      if (trigger.current?.isConnected) { event.preventDefault(); trigger.current.focus() }
    }}>
      <header className="vehicle-editor-head"><div><Dialog.Title>{title}</Dialog.Title><Dialog.Description>{description}</Dialog.Description></div>
        <Dialog.Close className="icon-button" aria-label="Close editor"><X size={19} aria-hidden="true" /></Dialog.Close>
      </header>
      <div className="vehicle-editor-body">{children}</div>
    </Dialog.Content>
  </Dialog.Portal></Dialog.Root>
}

function VehicleEditor({ vehicle, done }: { vehicle?: Vehicle; done: () => void }) {
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const client = useQueryClient()
  const toast = useToast()
  const save = useMutation({
    mutationFn: (form: FormData) => api<Vehicle>('/staff/vehicles' + (vehicle ? '/' + vehicle.id : ''), {
      method: vehicle ? 'PUT' : 'POST', body: {
        branch_id: integer(form, 'branch_id'), category_id: integer(form, 'category_id'), reference: text(form, 'reference'), slug: text(form, 'slug'),
        brand: text(form, 'brand'), model: text(form, 'model'), year: integer(form, 'year'), condition: text(form, 'condition'),
        transmission: nullable(form, 'transmission'), fuel: nullable(form, 'fuel'), seats: integer(form, 'seats'), mileage: integer(form, 'mileage'),
        daily_rate: minor(form, 'daily_rate'), hourly_rate: minor(form, 'hourly_rate'), weekly_rate: minor(form, 'weekly_rate'), monthly_rate: minor(form, 'monthly_rate'), sale_price: minor(form, 'sale_price'),
        deposit: minor(form, 'deposit'), buffer_minutes: integer(form, 'buffer_minutes'),
        published: form.has('published'), featured: form.has('featured'), image: nullable(form, 'image'), description: nullable(form, 'description'),
      },
    }),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: ['staff'] })
      void client.invalidateQueries({ queryKey: ['catalog'] })
      void client.invalidateQueries({ queryKey: ['meta'] })
      void client.invalidateQueries({ queryKey: ['vehicle'] })
      toast(vehicle ? 'Vehicle updated.' : 'Vehicle added to the fleet.')
      done()
    },
  })
  const branches = meta?.branches.filter(branch => user?.role === 'owner' || user?.branch_id === branch.id)
  const fields = [
    ['reference', 'Inventory reference', vehicle?.reference], ['slug', 'Listing URL slug', vehicle?.slug],
    ['brand', 'Brand', vehicle?.brand], ['model', 'Model', vehicle?.model],
    ['transmission', 'Transmission', vehicle?.transmission], ['fuel', 'Fuel', vehicle?.fuel],
  ] as const
  return <VehicleSheet title={vehicle ? 'Edit ' + vehicle.reference : 'Add a vehicle'}
    description={vehicle ? vehicle.brand + ' ' + vehicle.model + ' · ' + vehicle.year : 'Create an inventory record and configure its listing.'} close={done}>
    <form className="stack" onSubmit={event => { event.preventDefault(); save.mutate(new FormData(event.currentTarget)) }}>
      <fieldset className="surface editor-section"><legend>Vehicle identity</legend>
      <div className="form-grid">
        <Field label="Branch"><Select aria-label="Branch" name="branch_id" defaultValue={vehicle?.branch_id} required><option value="">Select a branch</option>{branches?.map(branch => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</Select></Field>
        <Field label="Category"><Select aria-label="Category" name="category_id" defaultValue={vehicle?.category_id} required><option value="">Select a category</option>{meta?.categories.map(category => <option key={category.id} value={category.id}>{category.name}</option>)}</Select></Field>
        {fields.slice(0, 4).map(([name, label, value], index) => <Field key={name} label={label}><input name={name} defaultValue={value ?? ''} maxLength={name === 'slug' ? 100 : index < 2 ? 40 : 80} required /></Field>)}
        <Field label="Model year"><input name="year" type="number" min="1900" max="2100" defaultValue={vehicle?.year || new Date().getFullYear()} required /></Field>
        <Field label="Condition"><Select name="condition" defaultValue={vehicle?.condition || 'used'}><option value="used">Used</option><option value="new">New</option></Select></Field>
      </div></fieldset>
      <fieldset className="surface editor-section"><legend>Specifications</legend><div className="form-grid">
        {fields.slice(4).map(([name, label, value]) => <Field key={name} label={label}><input name={name} defaultValue={value ?? ''} maxLength={40} /></Field>)}
        <Field label="Mileage (km)"><input name="mileage" type="number" min="0" max="3000000" defaultValue={vehicle?.mileage ?? 0} required /></Field>
        <Field label="Seats"><input name="seats" type="number" min="1" max="100" defaultValue={vehicle?.seats ?? ''} /></Field>
      </div></fieldset>
      <fieldset className="surface editor-section"><legend>Rates and deposit</legend><div className="form-grid">
        {([['daily_rate', 'Daily rental'], ['hourly_rate', 'Hourly rental (optional)'], ['weekly_rate', 'Weekly rental'], ['monthly_rate', 'Monthly rental'], ['sale_price', 'Sale price'], ['deposit', 'Refundable deposit']] as const).map(([key, label]) =>
          <Field key={key} label={label + ' (' + (meta?.currency || 'MAD') + ')'}><input type="number" name={key} min={key === 'deposit' ? '0' : '.01'} step=".01" required={key === 'deposit'} defaultValue={vehicle?.[key] == null ? key === 'deposit' ? 0 : '' : Number(vehicle[key]) / 100} /></Field>)}
        <Field label="Preparation buffer (minutes)"><input name="buffer_minutes" type="number" min="0" max="1440" defaultValue={vehicle?.buffer_minutes ?? 0} required /></Field>
      </div></fieldset>
      <fieldset className="surface editor-section"><legend>Public listing</legend>
        <Field label="Photo URL"><input name="image" maxLength={300} defaultValue={vehicle?.image ?? ''} /></Field>
        <Field label="Public description"><textarea name="description" rows={3} maxLength={4000} defaultValue={vehicle?.description ?? ''} /></Field>
        <label className="check-line"><input type="checkbox" name="published" defaultChecked={vehicle?.published} />Publish listing</label>
        <label className="check-line"><input type="checkbox" name="featured" defaultChecked={vehicle?.featured} />Feature on homepage</label>
      </fieldset>
      <div className="editor-save"><ErrorBox error={save.error} /><button className="button primary" disabled={save.isPending}>{save.isPending ? 'Saving vehicle…' : 'Save vehicle'}</button>
        <button className="button outline" type="button" onClick={done}>Cancel</button></div>
    </form>
    {vehicle && <div className="surface editor-related">
      <details><summary>Listing photos</summary><StaffGallery vehicle={vehicle} /></details>
      <details><summary>Vehicle documents</summary><DocumentPanel subject="vehicles" id={vehicle.id} staff /></details>
    </div>}
  </VehicleSheet>
}

function VehicleOperations({ vehicle, done }: { vehicle: Vehicle; done: () => void }) {
  const client = useQueryClient()
  const { data: meta } = useMeta()
  const [action, setAction] = useState('maintenance')
  const save = useMutation({
    mutationFn: (form: FormData) => api('/staff/vehicles/' + vehicle.id + (action === 'status' ? '/status' : '/blocks'), {
      method: 'POST', body: action === 'status' ? { status: text(form, 'status') } : { ...Object.fromEntries(form), kind: action },
    }),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: ['staff'] })
      void client.invalidateQueries({ queryKey: ['catalog'] })
      done()
    },
  })
  return <VehicleSheet title={vehicle.brand + ' ' + vehicle.model + ' availability'} description={vehicle.reference} close={done}>
    <form className="surface stack" onSubmit={event => { event.preventDefault(); save.mutate(new FormData(event.currentTarget)) }}>
      <Field label="Action"><Select value={action} onChange={event => setAction(event.target.value)}><option value="maintenance">Schedule maintenance</option><option value="blocked">Block dates</option><option value="status">Change fleet status</option></Select></Field>
      {action === 'status' ? <Field label="Fleet status"><Select name="status"><option value="available">Available</option><option value="cleaning">Cleaning</option><option value="maintenance">Maintenance</option><option value="archived">Archived</option></Select></Field> : <>
        <Field label="Reason"><input name="label" maxLength={150} required /></Field>
        <div className="form-grid"><Field label={'Starts · ' + (meta?.timezone || 'Africa/Casablanca')}><input type="datetime-local" name="starts_at" required /></Field><Field label="Ends"><input type="datetime-local" name="ends_at" required /></Field></div>
      </>}
      <ErrorBox error={save.error} /><button className="button primary" disabled={save.isPending}>Save availability</button>
    </form>
  </VehicleSheet>
}

export function StaffFleet() {
  const { locale } = useLocale()
  const maintenance = { en: 'Maintenance', fr: 'Entretien', ar: 'الصيانة' }[locale]
  const [params, setParams] = useSearchParams()
  const vehicleId = params.get('vehicle')
  const create = params.get('create') === '1'
  const page = vehicleId ? 1 : Number(params.get('page')) || 1
  const search = params.get('q') || ''
  const branch = params.get('branch') || ''
  const [editing, setEdit] = useState<Vehicle | null>(null)
  const [operation, setOperation] = useState<Vehicle | null>(null)
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const fleetParams = vehicleId ? new URLSearchParams({ vehicle: vehicleId }) : new URLSearchParams({ page: String(page) })
  if (!vehicleId && search) fleetParams.set('q', search)
  if (!vehicleId && branch) fleetParams.set('branch', branch)
  const fleet = useQuery({ queryKey: ['staff', 'fleet', fleetParams.toString()], queryFn: () =>
    api<Page<Vehicle>>('/staff/vehicles?' + fleetParams) })
  const edit = editing && (!vehicleId || String(editing.id) === vehicleId) ? editing : null
  const commitment = operation && (!vehicleId || String(operation.id) === vehicleId) ? operation : null
  return <div className="stack">
    <div className="page-heading section-head"><div><h1>Fleet inventory</h1><p>Manage vehicles, listings, and fleet commitments.</p></div>
      <button className="button primary" onClick={() => { setEdit(null); setOperation(null); setParams(previous => { const next = new URLSearchParams(previous); next.set('create', '1'); return next }) }}><Plus size={17} aria-hidden="true" />Add vehicle</button></div>
    {vehicleId && <Link className="text-button" to="/staff/fleet">Show all vehicles</Link>}
    {create && <VehicleEditor key="new" done={() => setParams(previous => { const next = new URLSearchParams(previous); next.delete('create'); return next }, { replace: true })} />}
    {!create && edit && <VehicleEditor key={edit.id} vehicle={edit} done={() => setEdit(null)} />}
    {!create && commitment && <VehicleOperations key={commitment.id} vehicle={commitment} done={() => setOperation(null)} />}
    {!vehicleId && <form className="fleet-list-toolbar" key={search + ':' + branch} onSubmit={event => {
      event.preventDefault()
      const fields = new FormData(event.currentTarget)
      const next = new URLSearchParams()
      if (text(fields, 'q')) next.set('q', text(fields, 'q'))
      if (text(fields, 'branch')) next.set('branch', text(fields, 'branch'))
      setParams(next)
    }}>
      <div className="row-actions"><label className="fleet-filter"><Search size={16} aria-hidden="true" /><input aria-label="Search fleet" name="q" defaultValue={search} maxLength={80} placeholder="Model or reference" /></label>
        {user?.role === 'owner' && <Select aria-label="Filter fleet by branch" name="branch" defaultValue={branch}><option value="">All branches</option>{meta?.branches.map(item => <option key={item.id} value={item.id}>{item.city}</option>)}</Select>}
        <button className="button outline">Search fleet</button>{(search || branch) && <Link className="text-button" to="/staff/fleet">Clear</Link>}
      </div>
      {fleet.data && <small role="status"><strong>{fleet.data.total.toLocaleString(locale)}</strong> vehicles</small>}
    </form>}
    {fleet.isPending ? <Loading /> : <ErrorBox error={fleet.error} />}
    {fleet.data && (fleet.data.data.length ? <div className="table-scroll" tabIndex={0} role="region" aria-label="Fleet inventory"><table className="fleet-table"><thead><tr><th scope="col">Vehicle</th><th scope="col">Branch</th><th scope="col">Status</th><th scope="col">Rental</th><th scope="col">Actions</th></tr></thead>
      <tbody>{fleet.data.data.map(vehicle => <tr key={vehicle.id}><td><div className="fleet-vehicle">
        {vehicle.image ? <img className="fleet-photo" src={fleetPhoto(vehicle.image)?.small ?? vehicle.image} alt="" width={104} height={60} loading="lazy" /> : <span className="fleet-photo fleet-photo-placeholder"><CarFront size={21} aria-hidden="true" /></span>}
        <div><strong>{vehicle.brand} {vehicle.model}</strong><small className="table-sub"><bdi>{vehicle.reference}</bdi> · {vehicle.year} · {vehicle.published ? 'Published' : 'Private'}</small></div>
        </div></td>
        <td data-label="Branch">{meta?.branches.find(branch => branch.id === vehicle.branch_id)?.city || vehicle.branch_id}</td><td data-label="Status"><Status value={vehicle.status} /></td>
        <td data-label="Rental">{vehicle.daily_rate ? money(vehicle.daily_rate, meta?.currency) + ' / day' : '—'}</td><td><div className="row-actions fleet-row-actions">
          <button className="text-button" onClick={() => { setEdit(vehicle); setOperation(null) }}>Edit</button>
          <button className="text-button" onClick={() => { setOperation(vehicle); setEdit(null) }}>Availability</button>
          <Link className="text-button" to={'/staff/maintenance?vehicle=' + vehicle.id}>{maintenance}</Link></div></td></tr>)}</tbody></table></div> : <div className="empty">No vehicles in this view.</div>)}
    {fleet.data && <Paging current={page} last={fleet.data.last_page} go={nextPage => setParams(previous => { const next = new URLSearchParams(previous); next.set('page', String(nextPage)); return next })} />}
  </div>
}

export function NewStaffBooking() {
  const { data: user } = useSession()
  const { data: meta } = useMeta()
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const [customer, setCustomer] = useState(params.get('customer') || '')
  const [email, setEmail] = useState('')
  const [branch, setBranch] = useState(String(user?.branch_id || meta?.branches[0]?.id || ''))
  const [returnBranch, setReturnBranch] = useState('')
  const [search, setSearch] = useState('')
  const [vehicle, setVehicle] = useState('')
  const [draft, setDraft] = useState<{ input: RentalInput; customer_id: number; phone: string; key: string }>()
  const customers = useQuery({ queryKey: ['staff', 'customers', email], queryFn: () => api<Page<User>>('/staff/customers?q=' + encodeURIComponent(email)), enabled: !!email })
  const vehicles = useQuery({ queryKey: ['catalog', 'staff-booking', branch, search], queryFn: () => api<Page<Vehicle>>('/catalog?' + new URLSearchParams({ mode: 'rent', branch, ...(search ? { q: search } : {}), per_page: '40' })), enabled: !!branch })
  const estimate = useMutation({ mutationFn: (input: RentalInput) => api<Quote>('/catalog/quote', { method: 'POST', body: input }) })
  const save = useMutation({
    mutationFn: () => api<Booking>('/staff/bookings', { method: 'POST', body: {
      ...draft?.input, customer_id: draft?.customer_id, customer_email: email || undefined, phone: draft?.phone, payment_method: 'at_agency',
      request_key: draft?.key, expected_total: estimate.data?.total, expected_deposit: estimate.data?.deposit, terms_accepted: true,
    } }),
    onSuccess: booking => navigate('/staff/bookings/' + booking.id),
  })
  const branches = meta?.branches.filter(item => user?.role === 'owner' || user?.branch_id === item.id)
  return <><div className="page-heading"><h1>New reservation</h1><p>Quote and record a reservation for a customer.</p></div>
    {!customer && <section className="surface"><h2>Find a customer</h2><form className="inline-form" onSubmit={event => { event.preventDefault(); setEmail(text(new FormData(event.currentTarget), 'email')) }}>
      <Field label="Customer email"><input name="email" type="email" required /></Field><button className="button outline">Find account</button></form>
      <ErrorBox error={customers.error} />{customers.data?.data.map(person => <button className="button outline" key={person.id} onClick={() => setCustomer(String(person.id))}>{person.name} · {person.email}</button>)}
      {customers.isSuccess && !customers.data.data.length && <p>No matching account found.</p>}</section>}
    {customer && <section className="surface"><h2>Rental details</h2>
      <form className="stack" onChange={() => { estimate.reset(); setDraft(undefined) }} onSubmit={event => {
        event.preventDefault()
        const form = new FormData(event.currentTarget)
        const input = { vehicle_id: Number(vehicle), branch_id: Number(branch), return_branch_id: Number(returnBranch || branch),
          starts_at: text(form, 'starts_at'), ends_at: text(form, 'ends_at'), options: [], ...transportFrom(form) }
        setDraft({ input, customer_id: Number(customer), phone: text(form, 'phone'), key: crypto.randomUUID() })
        estimate.mutate(input)
      }}>
        <div className="form-grid">
          <Field label="Pickup branch"><Select value={branch} onChange={event => { setBranch(event.target.value); setVehicle('') }} required><option value="">Select a branch</option>{branches?.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}</Select></Field>
          <Field label="Return branch"><Select value={returnBranch} onChange={event => setReturnBranch(event.target.value)}><option value="">Same as pickup</option>{meta?.branches.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}</Select></Field>
          <Field label="Filter vehicles"><input value={search} onChange={event => { setSearch(event.target.value); setVehicle('') }} maxLength={80} placeholder="Make or model" /></Field>
          <Field label="Vehicle"><Select value={vehicle} onChange={event => setVehicle(event.target.value)} required><option value="">Select a vehicle</option>{vehicles.data?.data.map(item => <option value={item.id} key={item.id}>{item.reference} · {item.brand} {item.model}</option>)}</Select></Field>
          <Field label="Customer phone"><input name="phone" type="tel" minLength={7} maxLength={32} required /></Field>
          <Field label="Pickup (business time)"><input type="datetime-local" name="starts_at" required /></Field>
          <Field label="Return (business time)"><input type="datetime-local" name="ends_at" required /></Field>
        </div>
        <div className="form-grid">
          <TransportFields key={'delivery-' + branch} leg="delivery" zones={meta?.delivery_zones} branch={Number(branch)} currency={meta?.currency} />
          <TransportFields key={'collection-' + (returnBranch || branch)} leg="collection" zones={meta?.delivery_zones} branch={Number(returnBranch || branch)} currency={meta?.currency} />
        </div>
        <ErrorBox error={vehicles.error || estimate.error} /><button className="button primary" disabled={estimate.isPending}>Check availability and price</button>
      </form>
      {estimate.data && draft && <form className="stack section-actions" onSubmit={event => { event.preventDefault(); save.mutate() }}>
        <QuoteSummary quote={estimate.data} />
        <label className="check-line"><input type="checkbox" required />The customer accepted the rental terms.</label><p className="muted">{meta?.terms}</p>
        <ErrorBox error={save.error} /><button className="button primary" disabled={save.isPending}>Submit reservation request</button>
      </form>}
      <Link className="text-button" to="/staff/customers">Customer directory</Link>
    </section>}
  </>
}

const cmsFields: [keyof Content, string, number][] = [['title', 'Hero title', 80], ['subtitle', 'Hero subtitle', 240], ['collection_heading', 'Collection heading', 100], ['story_heading', 'Locations heading', 100], ['story_body', 'Locations description', 700]]

export function StaffSite() {
  const client = useQueryClient()
  const site = useQuery({ queryKey: ['staff', 'site'], queryFn: () => api<{ published: Partial<Content>; draft: Partial<Content> | null }>('/staff/site') })
  const save = useMutation({
    mutationFn: (body: { action: string; content: Record<string, FormDataEntryValue> }) => api('/staff/site', { method: 'PUT', body }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: ['staff', 'site'] }); void client.invalidateQueries({ queryKey: ['meta'] }) },
  })
  const content = site.data?.draft || site.data?.published
  return <><div className="page-heading"><h1>Website content</h1><p>Edit the homepage and publish changes when ready.</p></div>
    {site.isPending ? <Loading /> : <ErrorBox error={site.error} />}
    {content && <section className="surface"><h2>Homepage</h2><p className="muted">{site.data?.draft ? 'An unpublished draft is available.' : 'Showing published text.'}</p>
      <form className="stack" onSubmit={event => {
        event.preventDefault()
        const action = (event.nativeEvent as SubmitEvent).submitter?.getAttribute('value') || 'draft'
        save.mutate({ action, content: Object.fromEntries(new FormData(event.currentTarget)) })
      }}>
        {cmsFields.map(([key, label, max]) => <Field key={key} label={label}>{max > 150 ? <textarea name={key} rows={3} defaultValue={content[key] || ''} maxLength={max} required /> : <input name={key} defaultValue={content[key] || ''} maxLength={max} required />}</Field>)}
        <ErrorBox error={save.error} />{save.isSuccess && <p className="notice success" role="status">{save.variables.action === 'publish' ? 'Homepage published.' : 'Draft saved.'}</p>}
        <div className="row-actions"><button className="button outline" value="draft" disabled={save.isPending}>Save draft</button><button className="button primary" value="publish" disabled={save.isPending}>Publish homepage</button></div>
      </form>
    </section>}
  </>
}

type Config = { branches: Branch[]; categories: Category[]; options: RentalOption[]; employees: User[]; roles: string[] }
const settingsSections = ['branches', 'categories', 'options', 'employees'] as const
type Section = typeof settingsSections[number]

export function StaffSettings() {
  const label = useCommerceCopy()
  const [params, setParams] = useSearchParams()
  const section = settingsSections.find(item => item === params.get('section')) || 'branches'
  const editing = Number(params.get('entry')) || null
  const client = useQueryClient()
  const result = useQuery({ queryKey: ['staff', 'configuration'], queryFn: () => api<Config>('/staff/configuration') })
  const save = useMutation({
    mutationFn: (body: Record<string, unknown>) => api('/staff/' + section + (editing ? '/' + editing : ''), {
      method: section === 'employees' && editing ? 'PUT' : 'POST', body,
    }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: ['staff', 'configuration'] }); void client.invalidateQueries({ queryKey: ['meta'] }) },
  })
  function selectEntry(target: Section, entry?: number) {
    setParams({ section: target, ...(entry ? { entry: String(entry) } : {}) })
    save.reset()
  }
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const strings = Object.fromEntries(form)
    if (section === 'branches') save.mutate({ name: text(form, 'name'), city: text(form, 'city'), address: text(form, 'address'),
      latitude: nullable(form, 'latitude'), longitude: nullable(form, 'longitude'), active: form.has('active'), ...branchServiceValues(form) })
    if (section === 'categories') save.mutate({ name: text(form, 'name'), class_reservations: form.has('class_reservations') })
    if (section === 'options') save.mutate({ ...strings, category_id: integer(form, 'category_id'), price: minor(form, 'price'), per_day: form.has('per_day'), active: form.has('active') })
    if (section === 'employees') save.mutate({ ...strings, branch_id: integer(form, 'branch_id'), ...(editing ? { active: form.has('active') } : {}) })
  }
  const config = result.data
  const branch = config?.branches.find(item => item.id === editing)
  const category = config?.categories.find(item => item.id === editing)
  const option = config?.options.find(item => item.id === editing)
  const employee = config?.employees.find(item => item.id === editing)
  return <><div className="page-heading"><h1>Business settings</h1><p>Configure branches, listing categories, rental extras, and staff access.</p></div>
    <div className="segmented">{settingsSections.map(item => <button className={section === item ? 'selected' : ''} aria-pressed={section === item} key={item} onClick={() => selectEntry(item)}>{nice(item)}</button>)}</div>
    {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}
    {config && <div className="operation-grid section-actions">
      <section className="surface"><h2>{nice(section)}</h2><div className="account-entries">
        {config[section].map(item => <article key={item.id}><div><strong>{item.name}</strong>{'role' in item && <small>{item.email} · {nice(item.role)}{item.active ? '' : ' · Inactive'}</small>}</div>
          {(!('role' in item) || item.role !== 'owner') && <button className="text-button" onClick={() => selectEntry(section, item.id)}>Edit</button>}</article>)}
      </div></section>
      <section className="surface"><div className="section-head"><h2>{editing ? 'Edit entry' : 'Add entry'}</h2>{editing && <button className="text-button" onClick={() => selectEntry(section)}>Add new</button>}</div>
        <form className="stack" key={section + editing + (save.isSuccess ? String(save.submittedAt) : '')} onSubmit={submit}>
          <Field label="Name"><input name="name" maxLength={100} defaultValue={branch?.name || category?.name || option?.name || employee?.name || ''} required /></Field>
          {section === 'branches' && <>
            <Field label="City"><input name="city" defaultValue={branch?.city} required /></Field><Field label="Address"><input name="address" defaultValue={branch?.address} required /></Field>
            <div className="form-grid"><Field label="Latitude"><input type="number" step="any" name="latitude" defaultValue={branch?.latitude ?? ''} /></Field><Field label="Longitude"><input type="number" step="any" name="longitude" defaultValue={branch?.longitude ?? ''} /></Field></div>
            <BranchServiceFields branch={branch} />
            <label className="check-line"><input type="checkbox" name="active" defaultChecked={branch?.active ?? true} />Active agency</label>
          </>}
          {section === 'categories' && <label className="check-line"><input type="checkbox" name="class_reservations" defaultChecked={category?.class_reservations} />{label('classEnabled')}</label>}
          {section === 'options' && <>
            <Field label="Price"><input type="number" name="price" min="0" step=".01" defaultValue={option ? option.price / 100 : ''} required /></Field>
            <Field label="Category"><Select name="category_id" defaultValue={option?.category_id ?? ''}><option value="">Every category</option>{config.categories.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}</Select></Field>
            <label className="check-line"><input type="checkbox" name="per_day" defaultChecked={option?.per_day} />Bill per day</label><label className="check-line"><input type="checkbox" name="active" defaultChecked={option?.active ?? true} />Active option</label>
          </>}
          {section === 'employees' && <>
            <Field label="Email"><input type="email" name="email" defaultValue={employee?.email} readOnly={!!employee} required /></Field>
            <Field label={employee ? 'New password (optional)' : 'Initial password'}><input type="password" name="password" autoComplete="new-password" minLength={12} maxLength={128} required={!employee} /></Field>
            <Field label="Role"><Select name="role" defaultValue={employee?.role}>{config.roles.filter(role => role !== 'owner').map(role => <option value={role} key={role}>{nice(role)}</option>)}</Select></Field>
            <Field label="Branch"><Select name="branch_id" defaultValue={employee?.branch_id ?? ''}><option value="">Select a branch</option>{config.branches.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}</Select></Field>
            {employee && <label className="check-line"><input type="checkbox" name="active" defaultChecked={employee.active} />Account active</label>}
          </>}
          <ErrorBox error={save.error} />{save.isSuccess && <p className="notice success" role="status">Saved.</p>}<button className="button primary" disabled={save.isPending}>Save entry</button>
        </form>
      </section>
    </div>}
  </>
}
