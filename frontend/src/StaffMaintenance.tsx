import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router-dom'
import { api, useMeta, useSession } from './api'
import { useLocale } from './locale'
import { useToast } from './Toast'
import type { Page, Vehicle } from './types'
import { dateLabel, ErrorBox, Field, Loading, money, Paging, Select } from './ui'

const kinds = ['service', 'repair', 'oil', 'tires', 'battery', 'bicycle', 'inspection', 'cleaning', 'accident', 'insurance'] as const
const statuses = ['planned', 'in_progress', 'completed', 'cancelled'] as const
type OrderStatus = typeof statuses[number]
type Action = Exclude<OrderStatus, 'planned'>

const labels = {
  en: {
    title: 'Fleet maintenance', intro: 'Reserve workshop time, track service costs, and approve vehicles for return to the fleet.',
    plan: 'Plan a work order', save: 'Schedule work order', search: 'Find a vehicle by reference or model', vehicle: 'Vehicle', choose: 'Select a vehicle',
    kind: 'Type of work', summary: 'Work order title', provider: 'Service provider', start: 'Planned start', end: 'Planned end',
    register: 'Maintenance history', all: 'Show all work orders', branch: 'Branch', allBranches: 'All branches', status: 'Status', allStatuses: 'All statuses',
    total: 'Total completed maintenance cost', empty: 'No work orders match this view.', success: 'Work order saved.',
    begin: 'Start work', cancel: 'Cancel work order', close: 'Approve release', notes: 'Work and inspection notes', reason: 'Cancellation reason',
    parts: 'Parts cost', labor: 'Labor cost', odometer: 'Odometer (km)', nextDate: 'Next service date', nextMileage: 'Next service mileage (km)',
    approval: 'I inspected the vehicle and approve it for rental or sale.', releasedBy: 'Approved by', started: 'Started', closed: 'Closed',
    downtime: 'Actual downtime (hours)', overrun: 'The planned window ended. The vehicle stays unavailable until release is approved.',
    expired: 'The planned window ended before work started. Cancel this order to plan another window.',
    kinds: ['Scheduled service', 'Repair', 'Oil change', 'Tire service', 'Battery service', 'Bicycle maintenance', 'Technical inspection', 'Cleaning', 'Accident repair', 'Insurance repair'],
    statuses: ['Planned', 'In progress', 'Completed', 'Cancelled'],
  },
  fr: {
    title: 'Entretien de la flotte', intro: 'Réservez les créneaux d’atelier, suivez les coûts et validez le retour des véhicules dans la flotte.',
    plan: 'Planifier un ordre de travail', save: 'Planifier les travaux', search: 'Rechercher par référence ou modèle', vehicle: 'Véhicule', choose: 'Choisir un véhicule',
    kind: 'Type de travaux', summary: 'Titre de l’ordre de travail', provider: 'Prestataire', start: 'Début prévu', end: 'Fin prévue',
    register: 'Historique des travaux', all: 'Afficher tous les ordres de travail', branch: 'Agence', allBranches: 'Toutes les agences', status: 'Statut', allStatuses: 'Tous les statuts',
    total: 'Coût total des travaux terminés', empty: 'Aucun ordre de travail pour cette vue.', success: 'Ordre de travail enregistré.',
    begin: 'Commencer les travaux', cancel: 'Annuler l’ordre', close: 'Valider la remise en service', notes: 'Notes de travaux et d’inspection', reason: 'Motif de l’annulation',
    parts: 'Coût des pièces', labor: 'Coût de la main-d’œuvre', odometer: 'Kilométrage (km)', nextDate: 'Date du prochain entretien', nextMileage: 'Kilométrage du prochain entretien (km)',
    approval: 'J’ai inspecté le véhicule et j’autorise sa location ou sa vente.', releasedBy: 'Validé par', started: 'Début réel', closed: 'Clôture',
    downtime: 'Immobilisation réelle (heures)', overrun: 'Le créneau est terminé. Le véhicule reste indisponible jusqu’à validation.',
    expired: 'Le créneau est terminé et les travaux n’ont pas commencé. Annulez cet ordre pour replanifier.',
    kinds: ['Entretien planifié', 'Réparation', 'Vidange', 'Pneumatiques', 'Batterie', 'Entretien vélo', 'Contrôle technique', 'Nettoyage', 'Réparation après accident', 'Réparation assurance'],
    statuses: ['Planifié', 'En cours', 'Terminé', 'Annulé'],
  },
  ar: {
    title: 'صيانة الأسطول', intro: 'احجز مواعيد الصيانة وتابع التكاليف واعتمد إعادة المركبات إلى الأسطول.',
    plan: 'جدولة أمر عمل', save: 'جدولة العمل', search: 'ابحث بالرقم المرجعي أو الطراز', vehicle: 'المركبة', choose: 'اختر مركبة',
    kind: 'نوع العمل', summary: 'عنوان أمر العمل', provider: 'مقدم الخدمة', start: 'البداية المقررة', end: 'النهاية المقررة',
    register: 'سجل الصيانة', all: 'عرض جميع أوامر العمل', branch: 'الفرع', allBranches: 'جميع الفروع', status: 'الحالة', allStatuses: 'جميع الحالات',
    total: 'إجمالي تكلفة الصيانة المنجزة', empty: 'لا توجد أوامر عمل مطابقة.', success: 'تم حفظ أمر العمل.',
    begin: 'بدء العمل', cancel: 'إلغاء أمر العمل', close: 'اعتماد إعادة المركبة للخدمة', notes: 'ملاحظات العمل والفحص', reason: 'سبب الإلغاء',
    parts: 'تكلفة القطع', labor: 'تكلفة العمل', odometer: 'عداد المسافة (كم)', nextDate: 'تاريخ الصيانة التالية', nextMileage: 'عداد الصيانة التالية (كم)',
    approval: 'فحصت المركبة وأوافق على تأجيرها أو بيعها.', releasedBy: 'اعتمدها', started: 'بداية العمل', closed: 'الإغلاق',
    downtime: 'مدة التوقف الفعلية (ساعات)', overrun: 'انتهت الفترة المقررة. تظل المركبة غير متاحة إلى أن يتم اعتماد إعادتها للخدمة.',
    expired: 'انتهت الفترة قبل بدء العمل. ألغِ الأمر لجدولة فترة أخرى.',
    kinds: ['صيانة مجدولة', 'إصلاح', 'تغيير الزيت', 'صيانة الإطارات', 'صيانة البطارية', 'صيانة الدراجة', 'فحص تقني', 'تنظيف', 'إصلاح بعد حادث', 'إصلاح تأميني'],
    statuses: ['مجدول', 'قيد العمل', 'مكتمل', 'ملغى'],
  },
}

type WorkOrder = {
  id: number; kind: typeof kinds[number]; status: OrderStatus; title: string; provider: string | null
  reference: string; brand: string; model: string; branch_name: string; mileage: number; currency: string
  planned_start: string; planned_end: string; started_at: string | null; closed_at: string | null; released_by_name: string | null
  parts_cost: number | null; labor_cost: number | null; closure_notes: string | null; completed_mileage: number | null
  next_service_on: string | null; next_service_mileage: number | null
}
type Candidate = Pick<Vehicle, 'id' | 'branch_id' | 'reference' | 'brand' | 'model'>
type Register = Page<WorkOrder> & { costs: { currency: string; total: number }[] }

function WorkOrderCard({ order, timezone, refresh }: { order: WorkOrder; timezone?: string; refresh: () => void }) {
  const { locale } = useLocale()
  const copy = labels[locale]
  const change = useMutation({
    mutationFn: ({ status, form }: { status: Action; form?: FormData }) => api('/staff/maintenance/' + order.id + '/transition', { method: 'POST', body: {
      status, ...(form && { closure_notes: form.get('closure_notes') }),
      ...(status === 'completed' && form && {
        inspection_passed: form.has('inspection_passed'), completed_mileage: Number(form.get('completed_mileage')),
        parts_cost: Math.round(Number(form.get('parts_cost')) * 100), labor_cost: Math.round(Number(form.get('labor_cost')) * 100),
        next_service_on: form.get('next_service_on') || null,
        next_service_mileage: form.get('next_service_mileage') ? Number(form.get('next_service_mileage')) : null,
      }),
    } }),
    onSuccess: refresh,
  })
  const local = (value: string) => dateLabel(value, timezone, locale)
  const ended = Date.parse(order.planned_end) <= Date.now()
  return <article className="surface stack maintenance-order">
    <div className="section-head"><div><h3>{order.title}</h3><p className="muted"><bdi>{order.reference}</bdi> · {order.brand} {order.model} · {order.branch_name}</p></div>
      <span className={'status status-' + order.status}>{copy.statuses[statuses.indexOf(order.status)]}</span></div>
    <dl className="quote-summary">
      <div><dt>{copy.kind}</dt><dd>{copy.kinds[kinds.indexOf(order.kind)]}</dd></div>
      {order.provider && <div><dt>{copy.provider}</dt><dd>{order.provider}</dd></div>}
      <div><dt>{copy.start}</dt><dd>{local(order.planned_start)}</dd></div><div><dt>{copy.end}</dt><dd>{local(order.planned_end)}</dd></div>
      {order.started_at && <div><dt>{copy.started}</dt><dd>{local(order.started_at)}</dd></div>}
      {order.closed_at && <div><dt>{copy.closed}</dt><dd>{local(order.closed_at)}</dd></div>}
      {order.started_at && order.closed_at && <div><dt>{copy.downtime}</dt><dd>{((Date.parse(order.closed_at) - Date.parse(order.started_at)) / 3_600_000).toLocaleString(locale, { maximumFractionDigits: 1 })}</dd></div>}
      {order.released_by_name && <div><dt>{copy.releasedBy}</dt><dd>{order.released_by_name}</dd></div>}
      {order.parts_cost !== null && <div><dt>{copy.parts}</dt><dd>{money(order.parts_cost, order.currency, locale)}</dd></div>}
      {order.labor_cost !== null && <div><dt>{copy.labor}</dt><dd>{money(order.labor_cost, order.currency, locale)}</dd></div>}
      {order.completed_mileage !== null && <div><dt>{copy.odometer}</dt><dd>{order.completed_mileage.toLocaleString(locale)}</dd></div>}
      {order.next_service_on && <div><dt>{copy.nextDate}</dt><dd><bdi>{order.next_service_on}</bdi></dd></div>}
      {order.next_service_mileage !== null && <div><dt>{copy.nextMileage}</dt><dd>{order.next_service_mileage.toLocaleString(locale)}</dd></div>}
    </dl>
    {order.closure_notes && <p>{order.closure_notes}</p>}
    {ended && order.status === 'planned' && <p className="notice">{copy.expired}</p>}
    {ended && order.status === 'in_progress' && <p className="notice">{copy.overrun}</p>}
    <ErrorBox error={change.error} />
    {order.status === 'planned' && <>
      {!ended && <button className="button primary" disabled={change.isPending} onClick={() => change.mutate({ status: 'in_progress' })}>{copy.begin}</button>}
      <details className="quotation-details"><summary>{copy.cancel}</summary><form className="stack" onSubmit={event => {
        event.preventDefault(); change.mutate({ status: 'cancelled', form: new FormData(event.currentTarget) })
      }}><Field label={copy.reason}><textarea name="closure_notes" required maxLength={3000} /></Field>
        <button className="button outline" disabled={change.isPending}>{copy.cancel}</button></form></details>
    </>}
    {order.status === 'in_progress' && <details className="quotation-details"><summary>{copy.close}</summary><form className="stack" onSubmit={event => {
      event.preventDefault(); change.mutate({ status: 'completed', form: new FormData(event.currentTarget) })
    }}>
      <div className="form-grid">
        <Field label={copy.parts + ' (' + order.currency + ')'}><input name="parts_cost" type="number" min="0" max="1000000" step=".01" defaultValue="0" required /></Field>
        <Field label={copy.labor + ' (' + order.currency + ')'}><input name="labor_cost" type="number" min="0" max="1000000" step=".01" defaultValue="0" required /></Field>
        <Field label={copy.odometer}><input name="completed_mileage" type="number" min={order.mileage} max="3000000" defaultValue={order.mileage} required /></Field>
        <Field label={copy.nextMileage}><input name="next_service_mileage" type="number" min="1" max="3000000" /></Field>
        <Field label={copy.nextDate}><input name="next_service_on" type="date" /></Field>
      </div>
      <Field label={copy.notes}><textarea name="closure_notes" required rows={3} maxLength={3000} /></Field>
      <label className="check-line"><input name="inspection_passed" type="checkbox" required />{copy.approval}</label>
      <button className="button primary" disabled={change.isPending}>{copy.close}</button>
    </form></details>}
  </article>
}

export default function StaffMaintenance() {
  const { locale } = useLocale()
  const copy = labels[locale]
  const client = useQueryClient()
  const toast = useToast()
  const { data: user } = useSession()
  const { data: meta } = useMeta()
  const [params] = useSearchParams()
  const vehicle = params.get('vehicle') || ''
  const order = params.get('order') || ''
  const [page, setPage] = useState(1)
  const [branch, setBranch] = useState('')
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [selection, setSelection] = useState('')
  const filters = new URLSearchParams({ page: String(order ? 1 : page), ...(vehicle && { vehicle }), ...(order && { order }),
    ...(branch && { branch }), ...(status && { status }) })
  const register = useQuery({ queryKey: ['staff', 'maintenance', filters.toString()], queryFn: () => api<Register>('/staff/maintenance?' + filters) })
  const candidates = useQuery({ queryKey: ['staff', 'maintenance-vehicles', vehicle, search], queryFn: () =>
    api<Candidate[]>('/staff/maintenance/vehicles?' + new URLSearchParams(vehicle ? { vehicle } : { q: search })), enabled: !order })
  const selected = vehicle || selection

  function refresh() {
    void client.invalidateQueries({ queryKey: ['staff'] })
    void client.invalidateQueries({ queryKey: ['catalog'] })
    void client.invalidateQueries({ queryKey: ['vehicle'] })
    toast(copy.success)
  }

  const plan = useMutation({ mutationFn: (form: FormData) => api('/staff/maintenance', { method: 'POST', body: {
    ...Object.fromEntries(form), vehicle_id: Number(form.get('vehicle_id')),
  } }), onSuccess: () => { setPage(1); setStatus(''); refresh() } })

  return <div className="stack">
    <div className="page-heading"><h1>{copy.title}</h1><p>{copy.intro}</p></div>
    {(vehicle || order) && <Link className="text-button" to="/staff/maintenance" onClick={() => setPage(1)}>{copy.all}</Link>}
    {!order && <details className="surface quotation-details"><summary>{copy.plan}</summary>
      <form className="stack" onSubmit={event => {
        event.preventDefault()
        const form = event.currentTarget
        plan.mutate(new FormData(form), { onSuccess: () => form.reset() })
      }}>
        <div className="form-grid">
          {!vehicle && <Field label={copy.search}><input type="search" maxLength={80} value={search} onChange={event => { setSelection(''); setSearch(event.target.value) }} /></Field>}
          <Field label={copy.vehicle}><Select name="vehicle_id" value={selected} onChange={event => setSelection(event.target.value)} required>
            <option value="">{copy.choose}</option>{candidates.data?.map(item => <option key={item.id} value={item.id}>{item.reference} · {item.brand} {item.model}</option>)}
          </Select></Field>
          <Field label={copy.kind}><Select name="kind">{kinds.map((kind, index) => <option key={kind} value={kind}>{copy.kinds[index]}</option>)}</Select></Field>
          <Field label={copy.summary}><input name="title" required maxLength={150} /></Field>
          <Field label={copy.provider}><input name="provider" maxLength={150} /></Field>
          <Field label={copy.start}><input name="starts_at" type="datetime-local" required /></Field>
          <Field label={copy.end}><input name="ends_at" type="datetime-local" required /></Field>
        </div>
        <ErrorBox error={plan.error || candidates.error} />
        <button className="button primary" disabled={plan.isPending || !candidates.data?.some(item => String(item.id) === selected)}>{copy.save}</button>
      </form>
    </details>}
    <section className="stack">
      <h2>{copy.register}</h2>
      {!order && <div className="inline-form">
        {user?.role === 'owner' && !vehicle && <Field label={copy.branch}><Select value={branch} onChange={event => { setPage(1); setBranch(event.target.value) }}>
          <option value="">{copy.allBranches}</option>{meta?.branches.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}
        </Select></Field>}
        <Field label={copy.status}><Select value={status} onChange={event => { setPage(1); setStatus(event.target.value) }}>
          <option value="">{copy.allStatuses}</option>{statuses.map((item, index) => <option value={item} key={item}>{copy.statuses[index]}</option>)}
        </Select></Field>
      </div>}
      {!!register.data?.costs.length && <div className="metric-grid">{register.data.costs.map(cost => <div className="metric" key={cost.currency}>
        <span>{copy.total}</span><strong>{money(cost.total, cost.currency, locale)}</strong>
      </div>)}</div>}
      {register.isPending ? <Loading /> : <ErrorBox error={register.error} />}
      {register.data?.data.length === 0 && <div className="empty">{copy.empty}</div>}
      {register.data?.data.map(item => <WorkOrderCard key={item.id + ':' + item.status} order={item} timezone={meta?.timezone} refresh={refresh} />)}
      {register.data && <Paging current={register.data.current_page} last={register.data.last_page} go={setPage} />}
    </section>
  </div>
}
