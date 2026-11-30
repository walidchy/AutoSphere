import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, useMeta, useSession } from './api'
import { useLocale } from './locale'
import { useToast } from './Toast'
import type { Page, Vehicle } from './types'
import { dateLabel, ErrorBox, Field, Loading, money, Paging, Select } from './ui'

const labels = {
  en: {
    title: 'Branch transfers', intro: 'Schedule vehicle moves, record departure, and confirm delivery at the receiving branch.',
    schedule: 'Schedule a transfer', search: 'Find a vehicle by reference or model', vehicle: 'Vehicle', selectVehicle: 'Select a vehicle',
    selectBranch: 'Select a branch', destination: 'Destination', departure: 'Planned departure', arrival: 'Planned arrival',
    cost: 'Transfer cost', plan: 'Schedule transfer', history: 'Transfer register', empty: 'There are no transfers to show.',
    planned: 'Planned', in_transit: 'In transit', arrived: 'Arrived', cancelled: 'Cancelled',
    departedAt: 'Actual departure', arrivedAt: 'Actual arrival', condition: 'Condition on arrival', responsible: 'Responsible employee',
    depart: 'Record departure', arrive: 'Confirm arrival', cancel: 'Cancel transfer', confirm: 'Cancel this planned transfer?',
    saved: 'Transfer updated.', none: 'No eligible vehicles match your search.',
  },
  fr: {
    title: 'Transferts entre agences', intro: 'Planifiez les transferts et enregistrez le départ et la réception des véhicules.',
    schedule: 'Planifier un transfert', search: 'Rechercher par référence ou modèle', vehicle: 'Véhicule', selectVehicle: 'Choisir un véhicule',
    selectBranch: 'Choisir une agence', destination: 'Agence de destination', departure: 'Départ prévu', arrival: 'Arrivée prévue',
    cost: 'Coût du transfert', plan: 'Planifier le transfert', history: 'Registre des transferts', empty: 'Aucun transfert à afficher.',
    planned: 'Planifié', in_transit: 'En cours', arrived: 'Arrivé', cancelled: 'Annulé',
    departedAt: 'Départ effectif', arrivedAt: 'Arrivée effective', condition: 'État à la réception', responsible: 'Employé responsable',
    depart: 'Enregistrer le départ', arrive: 'Confirmer la réception', cancel: 'Annuler le transfert', confirm: 'Annuler ce transfert planifié ?',
    saved: 'Transfert mis à jour.', none: 'Aucun véhicule admissible ne correspond à la recherche.',
  },
  ar: {
    title: 'نقل المركبات بين الفروع', intro: 'جدول نقل المركبات وسجّل مغادرتها وأكّد استلامها في الفرع الوجهة.',
    schedule: 'جدولة نقل مركبة', search: 'ابحث بالرقم المرجعي أو الطراز', vehicle: 'المركبة', selectVehicle: 'اختر مركبة',
    selectBranch: 'اختر فرعًا', destination: 'الفرع الوجهة', departure: 'المغادرة المقررة', arrival: 'الوصول المقرر',
    cost: 'تكلفة النقل', plan: 'جدولة النقل', history: 'سجل النقل', empty: 'لا توجد عمليات نقل لعرضها.',
    planned: 'مجدول', in_transit: 'قيد النقل', arrived: 'تم الاستلام', cancelled: 'ملغى',
    departedAt: 'المغادرة الفعلية', arrivedAt: 'الوصول الفعلي', condition: 'حالة المركبة عند الاستلام', responsible: 'الموظف المسؤول',
    depart: 'تسجيل المغادرة', arrive: 'تأكيد الاستلام', cancel: 'إلغاء النقل', confirm: 'هل تريد إلغاء هذا النقل المجدول؟',
    saved: 'تم تحديث عملية النقل.', none: 'لا توجد مركبات متاحة تطابق بحثك.',
  },
}

type TransferStatus = 'planned' | 'in_transit' | 'arrived' | 'cancelled'
type Transfer = {
  id: number; reference: string; brand: string; model: string; origin_id: number; destination_id: number
  origin_name: string; destination_name: string; responsible_name: string; status: TransferStatus
  planned_departure: string; planned_arrival: string; departed_at: string | null; arrived_at: string | null
  cost: number; currency: string; condition: string | null
}
type Candidate = Pick<Vehicle, 'id' | 'branch_id' | 'reference' | 'brand' | 'model'>
type Action = { id: number; status: Exclude<TransferStatus, 'planned'>; condition?: string }

export default function StaffTransfers() {
  const { locale } = useLocale()
  const copy = labels[locale]
  const toast = useToast()
  const client = useQueryClient()
  const { data: user } = useSession()
  const { data: meta, error: metaError } = useMeta()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [selection, setSelection] = useState('')
  const register = useQuery({
    queryKey: ['staff', 'transfers', page], queryFn: () => api<Page<Transfer>>('/staff/transfers?page=' + page),
  })
  const vehicles = useQuery({
    queryKey: ['staff', 'transfer-vehicles', search],
    queryFn: () => api<Candidate[]>('/staff/transfers/vehicles?' + new URLSearchParams({ q: search })),
  })
  const selected = vehicles.data?.find(item => item.id === Number(selection))
  function refresh() {
    void client.invalidateQueries({ queryKey: ['staff'] })
    void client.invalidateQueries({ queryKey: ['catalog'] })
    void client.invalidateQueries({ queryKey: ['vehicle'] })
    toast(copy.saved)
  }
  const plan = useMutation({
    mutationFn: (form: FormData) => api('/staff/transfers', { method: 'POST', body: {
      vehicle_id: Number(form.get('vehicle_id')), destination_id: Number(form.get('destination_id')),
      starts_at: form.get('starts_at'), ends_at: form.get('ends_at'), cost: Math.round(Number(form.get('cost')) * 100),
    } }),
    onSuccess: () => { setSelection(''); setPage(1); refresh() },
  })
  const change = useMutation({
    mutationFn: ({ id, ...body }: Action) => api('/staff/transfers/' + id + '/transition', { method: 'POST', body }),
    onSuccess: refresh,
  })
  const localDate = (value: string) => dateLabel(value, meta?.timezone, locale)
  const canAct = (branch: number) => user?.role === 'owner' || user?.branch_id === branch

  return <>
    <div className="page-heading"><h1>{copy.title}</h1><p>{copy.intro}</p></div>
    <section className="surface">
      <h2>{copy.schedule}</h2>
      <div className="stack">
        <Field label={copy.search}><input type="search" maxLength={80} value={search} onChange={event => {
          setSearch(event.target.value); setSelection('')
        }} /></Field>
        <ErrorBox error={vehicles.error || metaError} />
        {vehicles.isPending ? <Loading /> : vehicles.data?.length === 0 ? <p className="empty">{copy.none}</p> : null}
      </div>
      <form className="stack transfer-schedule" key={plan.isSuccess ? plan.submittedAt : 'new'} onSubmit={event => {
        event.preventDefault()
        plan.mutate(new FormData(event.currentTarget))
      }}>
        <div className="form-grid">
          <Field label={copy.vehicle}><Select name="vehicle_id" value={selection} onChange={event => setSelection(event.target.value)} required>
            <option value="">{copy.selectVehicle}</option>
            {vehicles.data?.map(item => <option key={item.id} value={item.id}>{item.reference} · {item.brand} {item.model}</option>)}
          </Select></Field>
          <Field label={copy.destination}><Select name="destination_id" key={selected?.branch_id} required disabled={!selected || !meta}>
            <option value="">{copy.selectBranch}</option>
            {meta?.branches.filter(branch => branch.id !== selected?.branch_id).map(branch => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
          </Select></Field>
          <Field label={copy.departure}><input name="starts_at" type="datetime-local" required /></Field>
          <Field label={copy.arrival}><input name="ends_at" type="datetime-local" required /></Field>
          <Field label={copy.cost + (meta ? ' (' + meta.currency + ')' : '')}><input name="cost" type="number" min="0" max="1000000" step=".01" defaultValue="0" required /></Field>
        </div>
        <ErrorBox error={plan.error} />
        <button className="button primary" disabled={plan.isPending || !selected || !meta}>{copy.plan}</button>
      </form>
    </section>
    <section className="surface transfer-history">
      <h2>{copy.history}</h2>
      {register.isPending && <Loading />}
      <ErrorBox error={register.error} />
      {register.data?.data.length === 0 && <p className="empty">{copy.empty}</p>}
      <div className="account-entries transfer-register">{register.data?.data.map(item => <article key={item.id}>
        <div>
          <strong>{item.reference} · {item.brand} {item.model}</strong>
          <small>{item.origin_name} → {item.destination_name}</small>
          <small>{copy.departure} · {localDate(item.planned_departure)} / {copy.arrival} · {localDate(item.planned_arrival)}</small>
          <small>{copy.responsible} · {item.responsible_name} / {copy.cost} · {money(item.cost, item.currency, locale)}</small>
          {item.departed_at && <small>{copy.departedAt} · {localDate(item.departed_at)}</small>}
          {item.arrived_at && <small>{copy.arrivedAt} · {localDate(item.arrived_at)}</small>}
          {item.condition && <p>{copy.condition} · {item.condition}</p>}
          {change.variables?.id === item.id && <ErrorBox error={change.error} />}
        </div>
        <div className="stack">
          <span className={'status status-' + item.status}>{copy[item.status]}</span>
          {item.status === 'planned' && canAct(item.origin_id) && <>
            <button className="button secondary" disabled={change.isPending} onClick={() => change.mutate({ id: item.id, status: 'in_transit' })}>{copy.depart}</button>
            <button className="text-button" disabled={change.isPending} onClick={() => {
              if (window.confirm(copy.confirm)) change.mutate({ id: item.id, status: 'cancelled' })
            }}>{copy.cancel}</button>
          </>}
          {item.status === 'in_transit' && canAct(item.destination_id) && <form className="stack" onSubmit={(event: FormEvent<HTMLFormElement>) => {
            event.preventDefault()
            change.mutate({ id: item.id, status: 'arrived', condition: String(new FormData(event.currentTarget).get('condition')) })
          }}>
            <Field label={copy.condition}><textarea name="condition" maxLength={1500} required /></Field>
            <button className="button primary" disabled={change.isPending}>{copy.arrive}</button>
          </form>}
        </div>
      </article>)}</div>
      {register.data && <Paging current={page} last={register.data.last_page} go={setPage} />}
    </section>
  </>
}
