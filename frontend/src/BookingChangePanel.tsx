import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from './api'
import type { BookingChange, BookingDetail, Quote } from './types'
import { dateLabel, ErrorBox, Field, money, Status } from './ui'
import { QuoteSummary } from './VehicleDetail'

function RequestForm({ detail }: { detail: BookingDetail }) {
  const client = useQueryClient()
  const url = '/customer/bookings/' + detail.booking.id + '/changes'
  const active = ['active_rental', 'overdue'].includes(detail.booking.status)
  const [dates, setDates] = useState(detail.business_dates)
  const [reason, setReason] = useState('')
  const estimate = useMutation({ mutationFn: () => api<Quote>(url + '/quote', { method: 'POST', body: dates }) })
  const request = useMutation({
    mutationFn: () => api(url, { method: 'POST', body: { ...dates, reason, expected_total: estimate.data?.total } }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: ['customer', 'booking'] }) },
  })
  return <>
    <form className="stack" onSubmit={event => { event.preventDefault(); estimate.mutate() }}>
      <div className="form-grid">
        <Field label="New pickup time"><input type="datetime-local" value={dates.starts_at} readOnly={active} required onChange={event => {
          setDates({ ...dates, starts_at: event.target.value }); estimate.reset()
        }} /></Field>
        <Field label="New return time"><input type="datetime-local" value={dates.ends_at} required onChange={event => {
          setDates({ ...dates, ends_at: event.target.value }); estimate.reset()
        }} /></Field>
      </div>
      <ErrorBox error={estimate.error} />
      <button className="button outline" disabled={estimate.isPending}>Get revised quote</button>
    </form>
    {estimate.data && <form className="stack" onSubmit={event => { event.preventDefault(); request.mutate() }}>
      <QuoteSummary quote={estimate.data} />
      <Field label="Reason"><input value={reason} onChange={event => setReason(event.target.value)} maxLength={255} required /></Field>
      <ErrorBox error={request.error} />
      <button className="button primary" disabled={request.isPending}>Submit change request</button>
    </form>}
  </>
}

function Review({ booking, change }: { booking: number; change: BookingChange }) {
  const client = useQueryClient()
  const [reason, setReason] = useState('')
  const review = useMutation({
    mutationFn: (status: string) => api('/staff/bookings/' + booking + '/changes/' + change.id + '/review', {
      method: 'POST', body: { status, review_notes: reason || null },
    }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: ['staff'] }) },
  })
  return <div className="stack">
    <Field label="Review notes"><input value={reason} onChange={event => setReason(event.target.value)} maxLength={255} /></Field>
    <ErrorBox error={review.error} />
    <div className="row-actions">
      <button className="button primary" disabled={review.isPending} onClick={() => review.mutate('approved')}>Approve change</button>
      <button className="button outline" disabled={review.isPending || !reason.trim()} onClick={() => review.mutate('rejected')}>Reject change</button>
    </div>
  </div>
}

export function BookingChangePanel({ detail, staff, canReview, timezone }: { detail: BookingDetail; staff: boolean; canReview: boolean; timezone?: string }) {
  const canRequest = !staff && ['confirmed', 'ready_for_pickup', 'active_rental', 'overdue'].includes(detail.booking.status)
    && !detail.transport.collection?.recorded_at
    && !(detail.booking.status === 'ready_for_pickup' && detail.transport.delivery?.recorded_at)
    && !detail.changes.some(item => item.status === 'pending')
  if (!canRequest && !detail.changes.length) return null
  return <section className="surface"><h2>Reservation changes</h2>
    {detail.changes.map(change => <div className="stack" key={change.id}>
      <div className="row-actions"><Status value={change.status} /><strong>{money(change.price.total, change.price.currency)}</strong></div>
      <p>{dateLabel(change.starts_at, timezone)} – {dateLabel(change.ends_at, timezone)}</p>
      <p className="muted">{change.reason}</p>
      {change.review_notes && <p className="muted">{change.review_notes}</p>}
      {canReview && change.status === 'pending' && <Review booking={detail.booking.id} change={change} />}
    </div>)}
    {canRequest && <details className="faq"><summary>Request different dates</summary><RequestForm key={detail.booking.starts_at + detail.booking.ends_at} detail={detail} /></details>}
  </section>
}
