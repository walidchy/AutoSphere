import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileDown } from 'lucide-react'
import { api, useMeta, useSession } from './api'
import type { Lead } from './types'
import { dateLabel, ErrorBox, Field, Loading, money, nice, Select } from './ui'

type Statement = {
  currency: string; agreed_price: number | null; required_deposit: number
  balance: { receipts: number; due: number; deposit_due: number }
  transactions: { id: number; reference: string; type: string; method: string; amount: number; currency: string; created_at: string }[]
}

export function SalePayments({ lead, staff = false }: { lead: Lead; staff?: boolean }) {
  const { data: user } = useSession()
  const { data: meta } = useMeta()
  const client = useQueryClient()
  const [open, setOpen] = useState(false)
  const [type, setType] = useState('deposit')
  const [requestKey, setRequestKey] = useState(() => crypto.randomUUID())
  const root = staff ? 'staff' : 'customer'
  const key = [root, 'sale-payments', lead.id]
  const url = '/' + root + '/sales/' + lead.id + '/payments'
  const result = useQuery({ queryKey: key, queryFn: () => api<Statement>(url), enabled: open })
  const save = useMutation({
    mutationFn: (form: FormData) => api(url, { method: 'POST', body: {
      request_key: requestKey, type: lead.status === 'reserved' ? type : 'refund', amount: Math.round(Number(form.get('amount')) * 100),
      method: form.get('method'), reason: form.get('reason') || null,
    } }),
    onSuccess: () => {
      setRequestKey(crypto.randomUUID())
      void client.invalidateQueries({ queryKey: key })
      void client.invalidateQueries({ queryKey: ['staff', 'finance'] })
    },
  })
  const data = result.data
  const allowed = staff && (user?.role === 'owner' || (user?.branch_id === lead.branch_id && ['accountant', 'branch_manager'].includes(user?.role ?? '')))
  const refundAllowed = allowed && ['accountant', 'owner'].includes(user?.role ?? '')
  const canWrite = allowed && lead.status === 'reserved' || refundAllowed && ['sold', 'delivered'].includes(lead.status)
  const operation = lead.status === 'reserved' ? type : 'refund'
  if (!['reserved', 'sold', 'delivered', 'lost'].includes(lead.status)) return null

  return <details className="quotation-details" onToggle={event => setOpen(event.currentTarget.open)}>
    <summary>Purchase payments</summary>
    {open && <div className="stack">
      {result.isPending && <Loading />}
      <ErrorBox error={result.error || save.error} />
      {data && <>
        {data.agreed_price !== null && <dl className="quote-summary">
          <div><dt>Agreed price</dt><dd>{money(data.agreed_price, data.currency)}</dd></div>
          <div><dt>Payments received</dt><dd>{money(data.balance.receipts, data.currency)}</dd></div>
          <div><dt>Remaining balance</dt><dd>{money(data.balance.due, data.currency)}</dd></div>
          {data.balance.deposit_due > 0 && <div><dt>Remaining reservation deposit</dt><dd>{money(data.balance.deposit_due, data.currency)}</dd></div>}
        </dl>}
        <div className="account-entries">{data.transactions.map(payment => <article key={payment.id}>
          <div><strong>{money(payment.amount, payment.currency)} · {nice(payment.type)}</strong>
            <small>{payment.reference} · {dateLabel(payment.created_at, meta?.timezone)}</small></div>
          <a className="icon-button" aria-label={'Download receipt ' + payment.reference} href={'/api/v1' + url + '/' + payment.id + '/receipt'}><FileDown size={17} /></a>
        </article>)}</div>
        {!data.transactions.length && <p className="muted">No purchase transactions recorded.</p>}
        {canWrite && <form className="stack" onSubmit={event => {
          event.preventDefault()
          save.mutate(new FormData(event.currentTarget))
        }} onChange={() => { if (!save.isPending) setRequestKey(crypto.randomUUID()) }}>
          <Field label="Transaction type"><Select value={operation} onChange={event => setType(event.target.value)} disabled={lead.status !== 'reserved'}>
            <option value="deposit">Reservation deposit</option><option value="balance">Sale payment</option>
            {refundAllowed && <option value="refund">Refund recorded payment</option>}
          </Select></Field>
          <Field label={'Amount (' + data.currency + ')'}><input name="amount" type="number" min=".01" step=".01" required /></Field>
          <Field label="Method"><Select name="method"><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option></Select></Field>
          {operation === 'refund' && <Field label="Reason"><input name="reason" required maxLength={255} /></Field>}
          <button className="button primary" disabled={save.isPending}>Record purchase transaction</button>
          {save.isSuccess && <p role="status" className="notice success">Purchase transaction recorded.</p>}
        </form>}
      </>}
    </div>}
  </details>
}
