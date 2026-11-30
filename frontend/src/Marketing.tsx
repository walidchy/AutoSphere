import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgePercent } from 'lucide-react'
import { Link } from 'react-router-dom'
import { api, useMeta, useSession } from './api'
import { dateLabel, ErrorBox, Field, Loading, money, nice, Paging, Select, Status } from './ui'
import type { Page } from './types'

type Offer = { id: number; code: string; name: string; type: 'fixed' | 'percent'; value: number; branch_id: number | null;
  category_id: number | null; vehicle_id: number | null; starts_at: string; ends_at: string; minimum_days: number; minimum_base: number;
  max_uses: number | null; max_per_customer: number | null; active: boolean; public: boolean; vehicle_slug?: string }
type Expense = { id: number; branch_id: number; amount: number; category: string; currency: string; spent_on: string; description: string; supplier: string | null; status: string }
const value = (form: FormData, field: string) => String(form.get(field) || '').trim()
const number = (form: FormData, field: string) => value(form, field) ? Number(form.get(field)) : null
const dateInput = (date: string, timezone = 'Africa/Casablanca') => new Intl.DateTimeFormat('sv-SE', {
  timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
}).format(new Date(date)).replace(' ', 'T')

export function Offers() {
  const { data: meta } = useMeta()
  const result = useQuery({ queryKey: ['offers'], queryFn: () => api<Offer[]>('/offers') })
  return <main className="wrap page-standard"><div className="page-heading"><p className="eyebrow"><span /> RENTAL PROMOTIONS</p><h1>Special offers</h1><p>Use a promotion code when checking your rental price.</p></div>
    {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}
    <div className="vehicle-grid">{result.data?.map(offer => {
      const filters = new URLSearchParams()
      if (offer.branch_id) filters.set('branch', String(offer.branch_id))
      if (offer.category_id) filters.set('category', String(offer.category_id))
      const link = offer.vehicle_slug ? '/vehicle/' + offer.vehicle_slug + '?coupon=' + encodeURIComponent(offer.code) : '/rent?' + filters
      return <article className="surface" key={offer.code}><BadgePercent size={24} /><h2>{offer.name}</h2><p>{offer.type === 'percent' ? offer.value + '%' : money(offer.value, meta?.currency)} off base rental</p>
        <p>Code <strong>{offer.code}</strong> · {offer.minimum_days}+ rental days</p><small className="muted">Available through {dateLabel(offer.ends_at, meta?.timezone)}. Eligibility is checked with your quote.</small>
        <Link className="button outline" to={link}>Browse eligible vehicles</Link></article>
    })}</div>
    {result.isSuccess && !result.data.length && <div className="empty"><BadgePercent /><p>There are no active public offers.</p><Link className="button primary" to="/rent">Browse all rentals</Link></div>}
  </main>
}

export function StaffPromotions() {
  const { data: meta } = useMeta()
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  const [offer, setOffer] = useState<Offer>()
  const result = useQuery({ queryKey: ['staff', 'promotions', page], queryFn: () => api<Page<Offer>>('/staff/promotions?page=' + page) })
  const save = useMutation({
    mutationFn: (form: FormData) => {
      const kind = value(form, 'type')
      return api('/staff/promotions' + (offer ? '/' + offer.id : ''), { method: 'POST', body: {
        ...Object.fromEntries(form), value: kind === 'percent' ? number(form, 'value') : Math.round(Number(form.get('value')) * 100),
        branch_id: number(form, 'branch_id'), category_id: number(form, 'category_id'), vehicle_id: number(form, 'vehicle_id'),
        minimum_days: number(form, 'minimum_days'), minimum_base: Math.round(Number(form.get('minimum_base')) * 100),
        max_uses: number(form, 'max_uses'), max_per_customer: number(form, 'max_per_customer'),
        active: form.has('active'), public: form.has('public'),
      } })
    },
    onSuccess: () => { void client.invalidateQueries({ queryKey: ['staff', 'promotions'] }); void client.invalidateQueries({ queryKey: ['offers'] }) },
  })
  return <><div className="page-heading"><h1>Promotions</h1><p>Set rental discounts and redemption limits.</p></div>
    {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}
    <div className="operation-grid"><section className="surface"><h2>Existing promotions</h2><div className="account-entries">
      {result.data?.data.map(item => <article key={item.id}><div><strong>{item.code}</strong><small>{item.name} · {item.active ? 'Active' : 'Inactive'}</small></div><button className="text-button" onClick={() => { setOffer(item); save.reset() }}>Edit</button></article>)}
    </div>{result.data && <Paging current={page} last={result.data.last_page} go={setPage} />}</section>
    <section className="surface"><div className="section-head"><h2>{offer ? 'Edit promotion' : 'Create promotion'}</h2>{offer && <button className="text-button" onClick={() => { setOffer(undefined); save.reset() }}>New promotion</button>}</div>
      <form key={offer?.id || 'new'} className="stack" onSubmit={event => { event.preventDefault(); save.mutate(new FormData(event.currentTarget)) }}>
        <div className="form-grid"><Field label="Code"><input name="code" maxLength={32} required defaultValue={offer?.code} /></Field>
          <Field label="Name"><input name="name" maxLength={100} required defaultValue={offer?.name} /></Field>
          <Field label="Type"><Select name="type" defaultValue={offer?.type || 'percent'}><option value="percent">Percentage</option><option value="fixed">Fixed currency amount</option></Select></Field>
          <Field label="Discount value"><input name="value" type="number" min=".01" step=".01" defaultValue={offer ? offer.value / (offer.type === 'fixed' ? 100 : 1) : ''} required /></Field>
          <Field label="Starts (business time)"><input name="starts_at" type="datetime-local" defaultValue={offer && dateInput(offer.starts_at, meta?.timezone)} required /></Field>
          <Field label="Ends (business time)"><input name="ends_at" type="datetime-local" defaultValue={offer && dateInput(offer.ends_at, meta?.timezone)} required /></Field>
          <Field label="Branch"><Select name="branch_id" defaultValue={offer?.branch_id ?? ''}><option value="">All branches</option>{meta?.branches.map(branch => <option value={branch.id} key={branch.id}>{branch.city}</option>)}</Select></Field>
          <Field label="Category"><Select name="category_id" defaultValue={offer?.category_id ?? ''}><option value="">All categories</option>{meta?.categories.map(category => <option value={category.id} key={category.id}>{category.name}</option>)}</Select></Field>
          <Field label="Vehicle ID (optional)"><input name="vehicle_id" type="number" min="1" defaultValue={offer?.vehicle_id ?? ''} /></Field>
          <Field label="Minimum days"><input name="minimum_days" type="number" min="1" max="366" defaultValue={offer?.minimum_days || 1} required /></Field>
          <Field label="Minimum base rental"><input name="minimum_base" type="number" min="0" step=".01" defaultValue={(offer?.minimum_base || 0) / 100} required /></Field>
          <Field label="Total redemptions"><input name="max_uses" type="number" min="1" defaultValue={offer?.max_uses ?? ''} /></Field>
          <Field label="Redemptions per account"><input name="max_per_customer" type="number" min="1" defaultValue={offer?.max_per_customer ?? ''} /></Field></div>
        <label className="check-line"><input name="active" type="checkbox" defaultChecked={offer?.active ?? true} />Active</label>
        <label className="check-line"><input name="public" type="checkbox" defaultChecked={offer?.public} />Show on the offers page</label>
        <ErrorBox error={save.error} />{save.isSuccess && <p className="notice success" role="status">Promotion saved.</p>}
        <button className="button primary" disabled={save.isPending}>Save promotion</button>
      </form></section></div>
  </>
}

const expenseTypes = ['vehicle', 'maintenance', 'insurance', 'fuel', 'cleaning', 'staff', 'advertising', 'rent', 'software', 'transport', 'equipment', 'other']

export function StaffExpenses() {
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  const [key, setKey] = useState(() => crypto.randomUUID())
  const result = useQuery({ queryKey: ['staff', 'expenses', page], queryFn: () => api<Page<Expense>>('/staff/expenses?page=' + page) })
  const refresh = () => { void client.invalidateQueries({ queryKey: ['staff', 'expenses'] }); void client.invalidateQueries({ queryKey: ['staff', 'finance'] }) }
  const create = useMutation({
    mutationFn: (form: FormData) => api('/staff/expenses', { method: 'POST', body: {
      ...Object.fromEntries(form), request_key: key, branch_id: number(form, 'branch_id'), vehicle_id: number(form, 'vehicle_id'),
      amount: Math.round(Number(form.get('amount')) * 100),
    } }),
    onSuccess: () => { setKey(crypto.randomUUID()); refresh() },
  })
  const review = useMutation({
    mutationFn: ({ id, status }: { id: number; status: string }) => api('/staff/expenses/' + id + '/review', { method: 'POST', body: { status } }),
    onSuccess: refresh,
  })
  const branches = meta?.branches.filter(branch => user?.role === 'owner' || branch.id === user?.branch_id)
  return <><div className="page-heading"><h1>Operating expenses</h1><p>Record costs and review them before they enter financial reports.</p></div>
    <div className="operation-grid"><section className="surface"><h2>Record expense</h2><form className="stack" onChange={() => { if (!create.isPending) setKey(crypto.randomUUID()) }}
      onSubmit={event => { event.preventDefault(); create.mutate(new FormData(event.currentTarget)) }}>
      <Field label="Branch"><Select name="branch_id" required><option value="">Select a branch</option>{branches?.map(branch => <option value={branch.id} key={branch.id}>{branch.city}</option>)}</Select></Field>
      <Field label="Category"><Select name="category">{expenseTypes.map(category => <option value={category} key={category}>{nice(category)}</option>)}</Select></Field>
      <Field label="Expense date"><input name="spent_on" type="date" required /></Field>
      <Field label={'Amount (' + (meta?.currency || 'MAD') + ')'}><input name="amount" type="number" step=".01" min=".01" required /></Field>
      <Field label="Supplier (optional)"><input name="supplier" maxLength={120} /></Field>
      <Field label="Vehicle ID (optional)"><input name="vehicle_id" type="number" min="1" /></Field>
      <Field label="Description"><input name="description" maxLength={255} required /></Field>
      <ErrorBox error={create.error} />{create.isSuccess && <p role="status" className="notice success">Expense recorded for review.</p>}<button className="button primary" disabled={create.isPending}>Submit expense</button>
    </form></section><section className="surface"><h2>Recorded expenses</h2>
      {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}<ErrorBox error={review.error} />
      <div className="account-entries">{result.data?.data.map(expense => <article key={expense.id}><div><strong>{expense.description}</strong><small>{expense.spent_on} · {nice(expense.category)} · {money(expense.amount, expense.currency)}</small></div>
        <div><Status value={expense.status} />{expense.status === 'pending' && (user?.role === 'owner' || user?.role === 'accountant') && <div className="row-actions">
          <button className="text-button" disabled={review.isPending} onClick={() => review.mutate({ id: expense.id, status: 'approved' })}>Approve</button>
          <button className="text-button" disabled={review.isPending} onClick={() => review.mutate({ id: expense.id, status: 'rejected' })}>Reject</button>
        </div>}</div></article>)}</div>
      {result.data && <Paging current={page} last={result.data.last_page} go={setPage} />}
    </section></div>
  </>
}
