import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from 'react-router-dom'
import { api, useMeta, useSession } from './api'
import { useLocale } from './locale'
import type { Page, Ticket, User } from './types'
import { dateLabel, ErrorBox, Field, Loading, Paging, Select, Status } from './ui'

export function SupportList({ staff = false }: { staff?: boolean }) {
  const client = useQueryClient()
  const { data: meta } = useMeta()
  const [page, setPage] = useState(1)
  const root = staff ? 'staff' : 'customer'
  const prefix = staff ? '/staff/support' : '/account/support'
  const tickets = useQuery({ queryKey: [root, 'support', page], queryFn: () => api<Page<Ticket>>('/' + root + '/support?page=' + page) })
  const add = useMutation({
    mutationFn: (form: FormData) => api<{ id: number }>('/customer/support', {
      method: 'POST', body: { ...Object.fromEntries(form), branch_id: form.get('branch_id') || null },
    }),
    onSuccess: () => { setPage(1); void client.invalidateQueries({ queryKey: ['customer', 'support'] }) },
  })
  return <><div className="page-heading"><h1>Support</h1><p>{staff ? 'Review and respond to requests assigned to your branch.' : 'Ask a question about your reservation or purchase inquiry.'}</p></div>
    <div className={staff ? 'stack' : 'operation-grid'}>
      {!staff && <section className="surface"><h2>Open a support ticket</h2><form className="stack" key={add.isSuccess ? add.submittedAt : 0}
        onSubmit={event => { event.preventDefault(); add.mutate(new FormData(event.currentTarget)) }}>
        <Field label="Branch (optional)"><Select name="branch_id"><option value="">General support</option>{meta?.branches.map(branch => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</Select></Field>
        <Field label="Subject"><input name="subject" maxLength={120} required /></Field><Field label="Message"><textarea name="message" maxLength={4000} rows={4} required /></Field>
        <ErrorBox error={add.error} />{add.data && <Link className="notice success" to={prefix + '/' + add.data.id}>Ticket submitted. View conversation.</Link>}
        <button className="button primary" disabled={add.isPending}>Send ticket</button>
      </form></section>}
      <section className="surface"><h2>{staff ? 'Incoming tickets' : 'My tickets'}</h2>{tickets.isPending ? <Loading /> : <ErrorBox error={tickets.error} />}
        <div className="account-entries">{tickets.data?.data.map(ticket => <Link key={ticket.id} to={prefix + '/' + ticket.id}>
          <div><strong>{ticket.subject}</strong><small>{meta?.branches.find(branch => branch.id === ticket.branch_id)?.city || 'General support'}</small></div><Status value={ticket.status} />
        </Link>)}</div>
        {tickets.data && <Paging current={page} last={tickets.data.last_page} go={setPage} />}
        {tickets.isSuccess && !tickets.data.data.length && <p>No support tickets yet.</p>}
      </section>
    </div>
  </>
}

export function SupportView({ staff = false }: { staff?: boolean }) {
  const { id } = useParams()
  const { data: meta } = useMeta()
  const root = staff ? 'staff' : 'customer'
  const url = '/' + root + '/support/' + id
  const client = useQueryClient()
  const query = useQuery({ queryKey: [root, 'support', id], queryFn: () => api<{ ticket: Ticket; replies: { id: number; message: string; from_staff: boolean; created_at: string }[] }>(url) })
  const refresh = () => { void client.invalidateQueries({ queryKey: [root, 'support'] }) }
  const reply = useMutation({ mutationFn: (message: string) => api(url + '/replies', { method: 'POST', body: { message } }), onSuccess: refresh })
  const close = useMutation({ mutationFn: () => api(url + '/close', { method: 'POST' }), onSuccess: refresh })
  if (query.isPending) return <Loading />
  if (!query.data) return <ErrorBox error={query.error} />
  const { ticket, replies } = query.data
  return <><div className="page-heading"><p className="eyebrow"><span /> SUPPORT REQUEST</p><h1>{ticket.subject}</h1><Status value={ticket.status} /></div>
    <div className="stack"><section className="surface"><h2>Conversation</h2>
      <div className="support-message"><strong>Customer</strong><p>{ticket.message}</p></div>
      {replies.map(entry => <div className="support-message" key={entry.id}><strong>{entry.from_staff ? 'AutoSphere support' : 'Customer'}</strong>
        <p>{entry.message}</p><small className="muted">{dateLabel(entry.created_at, meta?.timezone)}</small></div>)}
      {ticket.status !== 'closed' && <div className="stack">
        <form className="stack" key={reply.isSuccess ? reply.submittedAt : 0} onSubmit={event => {
          event.preventDefault(); reply.mutate(String(new FormData(event.currentTarget).get('message')))
        }}><Field label="Reply"><textarea name="message" rows={3} maxLength={4000} required /></Field>
          <ErrorBox error={reply.error} />
          <button className="button primary" disabled={reply.isPending}>Send reply</button>
        </form>
        <ErrorBox error={close.error} /><button className="button outline" disabled={close.isPending} onClick={() => { if (confirm('Close this support ticket?')) close.mutate() }}>Close ticket</button>
      </div>}
    </section></div>
  </>
}

export function Profile() {
  const { data: user } = useSession()
  const { data: meta } = useMeta()
  const { locale, setLocale } = useLocale()
  const client = useQueryClient()
  const profile = useMutation({
    mutationFn: (body: FormData) => api<User>('/auth/profile', { method: 'PATCH', body: {
      ...Object.fromEntries(body), ...(meta?.email_delivery ? { email_updates: body.has('email_updates') } : {}),
    } }),
    onSuccess: updated => { client.setQueryData(['session'], updated); setLocale(updated.locale) },
  })
  const password = useMutation({
    mutationFn: (body: FormData) => api('/auth/password', { method: 'POST', body: Object.fromEntries(body) }),
    onSuccess: () => window.location.replace('/sign-in'),
  })
  return <><div className="page-heading"><h1>Profile and security</h1><p>Manage your contact details and password.</p></div>
    <div className="operation-grid"><section className="surface"><h2>Contact details</h2><form className="stack"
      onSubmit={event => { event.preventDefault(); profile.mutate(new FormData(event.currentTarget)) }}>
      <Field label="Full name"><input name="name" autoComplete="name" maxLength={100} defaultValue={user?.name} required /></Field>
      <Field label="Email"><input value={user?.email || ''} readOnly /></Field>
      <Field label="Phone (optional)"><input type="tel" name="phone" autoComplete="tel" minLength={7} maxLength={32} defaultValue={user?.phone || ''} /></Field>
      <Field label="Preferred language"><Select name="locale" defaultValue={user?.locale || locale}><option value="en">English</option><option value="fr">Français</option><option value="ar">العربية</option></Select></Field>
      {meta?.email_delivery && <label className="check-line"><input name="email_updates" type="checkbox" defaultChecked={user?.email_updates} />Email me reservation, payment, and support updates</label>}
      <ErrorBox error={profile.error} />{profile.isSuccess && <p role="status" className="notice success">Profile saved.</p>}
      <button className="button primary" disabled={profile.isPending}>Save profile</button>
    </form></section>
    <section className="surface"><h2>Change password</h2><p className="muted">You will sign in again after saving your new password.</p><form className="stack"
      onSubmit={event => { event.preventDefault(); password.mutate(new FormData(event.currentTarget)) }}>
      <Field label="Current password"><input type="password" autoComplete="current-password" name="current_password" required /></Field>
      <Field label="New password"><input type="password" autoComplete="new-password" name="password" minLength={12} maxLength={128} required /></Field>
      <Field label="Confirm new password"><input type="password" autoComplete="new-password" name="password_confirmation" minLength={12} maxLength={128} required /></Field>
      <ErrorBox error={password.error} /><button className="button primary" disabled={password.isPending}>Change password</button>
    </form></section></div>
  </>
}
