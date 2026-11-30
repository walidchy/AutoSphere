import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CreditCard } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { api, useMeta } from './api'
import type { Booking, User } from './types'
import { dateLabel, ErrorBox, Field, Loading, money, nice, Status } from './ui'

type History = {
  mode: 'sandbox' | 'live' | null
  currency: string
  payable: boolean
  balance: number
  transactions: { id: number; type: string; amount: number; method: string; created_at: string }[]
  checkouts: { id: string; status: string; amount: number; mode: string; expires_at: string }[]
  refunds: { id: string; card_checkout_id: string; status: string; amount: number }[]
}

function RefundForm({ booking, checkout, currency, maximum }: { booking: number; checkout: string; currency: string; maximum: number }) {
  const [key, setKey] = useState(() => crypto.randomUUID())
  const client = useQueryClient()
  const mutation = useMutation({
    mutationFn: (data: FormData) => api('/staff/bookings/' + booking + '/payments/' + checkout + '/refund', {
      method: 'POST', body: { request_key: key, amount: Math.round(Number(data.get('amount')) * 100), reason: data.get('reason') },
    }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: ['staff', 'payment-history', booking] })
      void client.invalidateQueries({ queryKey: ['staff', 'booking'] })
      setKey(crypto.randomUUID())
    },
  })
  return <details><summary>Refund card payment</summary>
    <form className="stack" onChange={() => { if (!mutation.isPending && !mutation.isError) setKey(crypto.randomUUID()) }} onSubmit={event => {
      event.preventDefault()
      if (confirm('Refund this amount to the original payment method?')) mutation.mutate(new FormData(event.currentTarget))
    }}>
      <Field label={'Amount (' + currency + ')'}><input type="number" min=".01" max={maximum / 100} step=".01" required name="amount" /></Field>
      <Field label="Refund reason"><input name="reason" required maxLength={255} /></Field>
      <ErrorBox error={mutation.error} />
      <button className="button outline" disabled={mutation.isPending}>Request card refund</button>
      {mutation.isError && <button type="button" className="text-button" onClick={() => { mutation.reset(); setKey(crypto.randomUUID()) }}>Start a new refund request</button>}
    </form>
  </details>
}

export function PaymentHistory({ booking, staff, user }: { booking: Booking; staff: boolean; user: User }) {
  const { data: meta } = useMeta()
  const [params] = useSearchParams()
  const path = '/' + (staff ? 'staff' : 'customer') + '/bookings/' + booking.id
  const key = [staff ? 'staff' : 'customer', 'payment-history', booking.id]
  const client = useQueryClient()
  const history = useQuery({
    queryKey: key, queryFn: () => api<History>(path + '/payments'),
    refetchInterval: query => query.state.data?.checkouts.some(item => ['starting', 'open'].includes(item.status))
      || query.state.data?.refunds.some(item => ['starting', 'pending'].includes(item.status)) ? 5000 : false,
  })
  const payment = useMutation({
    mutationFn: () => api<{ url: string }>(path + '/checkout', { method: 'POST' }),
    onSuccess: result => { window.location.assign(result.url) },
    onError: () => { void client.invalidateQueries({ queryKey: key }) },
  })
  const cancel = useMutation({
    mutationFn: () => api(path + '/checkout/cancel', { method: 'POST' }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: key }); void client.invalidateQueries({ queryKey: ['customer', 'booking'] }) },
  })
  const value = history.data
  const cardOpen = value?.checkouts.find(item => ['starting', 'open'].includes(item.status))
  const refundAllowed = staff && (user.role === 'owner' || (user.role === 'accountant' && user.branch_id === booking.branch_id))
  return <section className="surface">
    <h2>Payment history</h2>
    {history.isPending && <Loading label="Loading payments…" />}
    <ErrorBox error={history.error || payment.error || cancel.error} />
    {value && <div className="stack">
      {value.mode === 'sandbox' && <p className="notice">Stripe sandbox · use test card details only.</p>}
      {params.get('card') === 'processing' && !staff && cardOpen && <p role="status" className="notice">Waiting for payment confirmation.</p>}
      <p>Rental balance <strong>{money(value.balance, value.currency)}</strong></p>
      {!staff && value.mode && value.payable && value.balance > 0 && <button className="button primary" disabled={payment.isPending || cancel.isPending} onClick={() => payment.mutate()}>
        <CreditCard size={18} />{cardOpen ? 'Continue card checkout' : 'Pay by card'}
      </button>}
      {!staff && value.mode && cardOpen?.status === 'open' && <button className="button outline" disabled={cancel.isPending || payment.isPending} onClick={() => cancel.mutate()}>
        Cancel card checkout
      </button>}
      {value.transactions.length === 0 && <p className="muted">No payments or refunds recorded yet.</p>}
      <div className="account-entries">{value.transactions.map(item => <article key={item.id}>
        <div><strong>{nice(item.type)}</strong><small>{nice(item.method)} · {dateLabel(item.created_at, meta?.timezone)}</small></div>
        <strong>{money(item.amount, value.currency)}</strong>
      </article>)}</div>
      {cardOpen && <p className="muted">Card checkout <Status value={cardOpen.status} /></p>}
      {value.checkouts.filter(item => item.status === 'paid').map(item => {
        const refunds = value.refunds.filter(refund => refund.card_checkout_id === item.id)
        const maximum = item.amount - refunds.filter(refund => refund.status !== 'failed').reduce((sum, refund) => sum + refund.amount, 0)
        return <div className="stack" key={item.id}>
          {refunds.map(refund => <div className="row-actions" key={refund.id}>
            <small>Card refund · {money(refund.amount, value.currency)}</small><Status value={refund.status} />
          </div>)}
          {refundAllowed && maximum > 0 && item.mode === value.mode && <RefundForm booking={booking.id} checkout={item.id} currency={value.currency} maximum={maximum} />}
        </div>
      })}
    </div>}
  </section>
}
