import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, useMeta } from './api'
import { useLocale } from './locale'
import { useToast } from './Toast'
import { useTransportCopy } from './transportCopy'
import type { DeliveryZone, Page } from './types'
import { ErrorBox, Field, Loading, money, Paging, Select } from './ui'

export default function StaffDeliveryZones() {
  const copy = useTransportCopy()
  const { locale } = useLocale()
  const { data: meta } = useMeta()
  const client = useQueryClient()
  const toast = useToast()
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<DeliveryZone | null>()
  const result = useQuery({
    queryKey: ['staff', 'delivery-zones', page],
    queryFn: () => api<Page<DeliveryZone>>('/staff/delivery-zones?page=' + page),
  })
  const save = useMutation({
    mutationFn: (body: Omit<DeliveryZone, 'id'>) =>
      api<DeliveryZone>('/staff/delivery-zones' + (editing ? '/' + editing.id : ''), { method: 'POST', body }),
    onSuccess: () => {
      setEditing(undefined)
      void client.invalidateQueries({ queryKey: ['staff', 'delivery-zones'] })
      void client.invalidateQueries({ queryKey: ['meta'] })
      toast(copy.recorded)
    },
  })
  const price = (value: number | null) => value === null ? copy.unavailable : money(value, meta?.currency, locale)
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const fee = (name: string) => {
      const value = String(form.get(name) ?? '')
      return value === '' ? null : Math.round(Number(value) * 100)
    }
    save.mutate({
      branch_id: Number(form.get('branch_id')), name: String(form.get('name')), postal_prefix: String(form.get('postal_prefix')),
      delivery_fee: fee('delivery_fee'), collection_fee: fee('collection_fee'), travel_minutes: Number(form.get('travel_minutes')),
      active: form.has('active'),
    })
  }
  return <>
    <div className="page-heading section-head"><div><h1>{copy.admin}</h1><p>{copy.intro}</p></div>
      <button type="button" className="button primary" onClick={() => { save.reset(); setEditing(null) }}>{copy.add}</button>
    </div>
    {editing !== undefined && <section className="surface section-actions delivery-zone-editor">
      <h2>{editing ? copy.edit : copy.add}</h2>
      <form className="stack" onSubmit={submit} key={editing?.id ?? 'new'}>
        <div className="form-grid">
          <Field label={copy.branch}><Select name="branch_id" defaultValue={editing?.branch_id ?? ''} required>
            <option value="">—</option>{meta?.branches.map(branch => <option value={branch.id} key={branch.id}>{branch.name}</option>)}
          </Select></Field>
          <Field label={copy.name}><input name="name" defaultValue={editing?.name} maxLength={100} required /></Field>
          <Field label={copy.prefix}><input name="postal_prefix" defaultValue={editing?.postal_prefix} inputMode="numeric" pattern="[0-9]{2,5}" maxLength={5} required dir="ltr" /></Field>
          <Field label={copy.minutes}><input name="travel_minutes" type="number" defaultValue={editing?.travel_minutes ?? 30} min={5} max={240} required /></Field>
          <Field label={copy.deliveryFee}><input name="delivery_fee" type="number" defaultValue={editing?.delivery_fee != null ? editing.delivery_fee / 100 : ''} min="0" max="100000" step=".01" /></Field>
          <Field label={copy.collectionFee}><input name="collection_fee" type="number" defaultValue={editing?.collection_fee != null ? editing.collection_fee / 100 : ''} min="0" max="100000" step=".01" /></Field>
        </div>
        <p className="muted">{copy.feeHint}</p>
        <label className="check-line"><input type="checkbox" name="active" defaultChecked={editing?.active ?? true} />{copy.active}</label>
        <ErrorBox error={save.error} />
        <div className="row-actions">
          <button className="button primary" disabled={save.isPending}>{copy.save}</button>
          <button type="button" className="button outline" onClick={() => setEditing(undefined)}>{copy.cancel}</button>
        </div>
      </form>
    </section>}
    {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}
    {result.data?.data.length ? <section className="surface table-scroll">
      <table><thead><tr><th>{copy.name}</th><th>{copy.prefix}</th><th>{copy.deliveryFee}</th><th>{copy.collectionFee}</th><th>{copy.minutes}</th><th>{copy.active}</th><th></th></tr></thead>
        <tbody>{result.data.data.map(zone => <tr key={zone.id}>
          <td><strong>{zone.name}</strong><small>{meta?.branches.find(branch => branch.id === zone.branch_id)?.name || zone.branch_id}</small></td>
          <td><bdi>{zone.postal_prefix}</bdi></td><td>{price(zone.delivery_fee)}</td><td>{price(zone.collection_fee)}</td><td>{zone.travel_minutes}</td>
          <td>{zone.active ? '✓' : copy.unavailable}</td>
          <td><button type="button" className="text-button" onClick={() => { save.reset(); setEditing(zone) }}>{copy.edit}</button></td>
        </tr>)}</tbody>
      </table>
      <Paging current={page} last={result.data.last_page} go={setPage} />
    </section> : result.isSuccess && <div className="empty">{copy.none}</div>}
  </>
}
