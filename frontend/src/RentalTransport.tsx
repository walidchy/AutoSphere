import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Truck } from 'lucide-react'
import { api } from './api'
import { useToast } from './Toast'
import { useLocale } from './locale'
import { useTransportCopy } from './transportCopy'
import type { Booking, DeliveryZone, TransportDetails, TransportInput, TransportLeg } from './types'
import { dateLabel, ErrorBox, Field, money, Select } from './ui'

const legs = ['delivery', 'collection'] as const

export function transportFrom(form: FormData): TransportInput {
  const input: TransportInput = {}
  for (const leg of legs) {
    const zone = form.get(leg + '_zone')
    if (zone) {
      input[leg] = { zone_id: Number(zone), address: String(form.get(leg + '_address') ?? '').trim(),
        postcode: String(form.get(leg + '_postcode') ?? '').trim() }
    }
  }
  return input
}

export function TransportFields({ leg, zones, branch, currency, initial }: {
  leg: TransportLeg; zones?: DeliveryZone[]; branch: number; currency?: string; initial?: TransportInput[TransportLeg]
}) {
  const { locale } = useLocale()
  const copy = useTransportCopy()
  const offered = zones?.filter(item => item.branch_id === branch && (leg === 'delivery' ? item.delivery_fee : item.collection_fee) !== null)
  const [zone, setZone] = useState(() => offered?.some(item => item.id === initial?.zone_id) ? String(initial?.zone_id) : '')
  if (!offered?.length) return null

  return <fieldset className="transport-choice stack">
    <legend>{copy[leg]}</legend>
    <Field label={copy.zone}><Select value={zone} name={leg + '_zone'} onChange={event => setZone(event.target.value)}>
      <option value="">{leg === 'delivery' ? copy.branchPickup : copy.branchReturn}</option>
      {offered.map(item => <option key={item.id} value={item.id}>{item.name} · {money((leg === 'delivery' ? item.delivery_fee : item.collection_fee) ?? 0, currency, locale)}</option>)}
    </Select></Field>
    {zone && <div className="form-grid">
      <Field label={copy.address}><input name={leg + '_address'} defaultValue={initial?.address} autoComplete="street-address" minLength={6} maxLength={200} required /></Field>
      <Field label={copy.postcode}><input name={leg + '_postcode'} defaultValue={initial?.postcode} inputMode="numeric" autoComplete="postal-code" pattern="[0-9]{5}" maxLength={5} required dir="ltr" /></Field>
    </div>}
  </fieldset>
}

export function TransportPanel({ booking, transport, timezone, staff }: { booking: Booking; transport: TransportDetails; timezone?: string; staff: boolean }) {
  const copy = useTransportCopy()
  const { locale } = useLocale()
  const client = useQueryClient()
  const toast = useToast()
  const record = useMutation({
    mutationFn: (body: Record<string, unknown>) => api('/staff/bookings/' + booking.id + '/transport', { method: 'POST', body }),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: ['staff'] })
      void client.invalidateQueries({ queryKey: ['catalog'] })
      toast(copy.recorded)
    },
  })
  if (!legs.some(leg => transport[leg])) return null
  return <section className="surface transport-panel">
    <h2><Truck size={19} aria-hidden /> {copy.pickupDetails}</h2>
    {legs.map(leg => {
      const stop = transport[leg]
      if (!stop) return null
      const plan = booking.price_snapshot.transport?.[leg]
      return <div className="transport-stop stack" key={leg}>
        <div><strong>{copy[leg]}{plan && ' · ' + plan.name}</strong>
          <p>{stop.address} · <bdi>{stop.postcode}</bdi></p>
          {stop.recorded_at && <p className="muted">{leg === 'delivery' ? copy.dispatched : copy.collected} · {dateLabel(stop.recorded_at, timezone, locale)}</p>}</div>
        {staff && leg === 'delivery' && booking.status === 'ready_for_pickup' &&
          <button type="button" className="button outline" disabled={record.isPending}
            onClick={() => record.mutate({ action: stop.recorded_at ? 'recover' : 'dispatch' })}>
            {stop.recorded_at ? copy.recover : copy.dispatch}
          </button>}
        {staff && leg === 'collection' && !stop.recorded_at && ['active_rental', 'overdue'].includes(booking.status) &&
          <form className="stack" onSubmit={event => {
            event.preventDefault()
            record.mutate({ ...Object.fromEntries(new FormData(event.currentTarget)), action: 'collect' })
          }}>
            <div className="form-grid">
              <Field label={copy.odometer}><input name="odometer" type="number" min={booking.vehicle.mileage} max={3000000} defaultValue={booking.vehicle.mileage} required /></Field>
              <Field label={copy.energy}><input name="energy" type="number" min={0} max={100} required /></Field>
            </div>
            <Field label={copy.condition}><textarea name="condition" rows={3} maxLength={1000} required /></Field>
            <label className="check-line"><input name="acknowledged" type="checkbox" required />{copy.acknowledged}</label>
            <button className="button primary" disabled={record.isPending}>{copy.collect}</button>
          </form>}
      </div>
    })}
    <ErrorBox error={record.error} />
  </section>
}
