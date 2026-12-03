import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Bell, MailCheck } from 'lucide-react'
import { Link } from 'react-router-dom'
import { api, useInbox, useMeta, useSession } from './api'
import { useLocale } from './locale'
import { maintenanceKindNames, maintenanceKinds } from './maintenanceCopy'
import type { InboxNotice } from './types'
import { useState } from 'react'
import { dateLabel, ErrorBox, Loading, Paging, Status } from './ui'

const copy = {
  en: ['Notifications', 'New activity on your rentals, payments and support requests.', 'Mark all as read', 'Your inbox is empty.', 'Open update'],
  fr: ['Notifications', 'Activité de vos locations, paiements et demandes d’assistance.', 'Tout marquer comme lu', 'Votre boîte de réception est vide.', 'Ouvrir la notification'],
  ar: ['الإشعارات', 'آخر تحديثات الحجوزات والمدفوعات وطلبات الدعم.', 'تحديد الكل كمقروء', 'صندوق الإشعارات فارغ.', 'عرض التحديث'],
}
const fleetCopy = {
  en: { subtitle: 'Service reminders for vehicles you manage.', upcoming: 'Maintenance coming up', due: 'Maintenance due', date: 'Next service date', mileage: 'Service mileage', open: 'Open fleet maintenance' },
  fr: { subtitle: 'Rappels d’entretien des véhicules que vous gérez.', upcoming: 'Entretien à venir', due: 'Entretien à effectuer', date: 'Date du prochain entretien', mileage: 'Kilométrage d’entretien', open: 'Ouvrir l’entretien de la flotte' },
  ar: { subtitle: 'تذكيرات الصيانة للمركبات التي تديرها.', upcoming: 'صيانة قريبة', due: 'صيانة مستحقة', date: 'تاريخ الصيانة التالية', mileage: 'عداد الصيانة', open: 'فتح صيانة الأسطول' },
}
const headings: Record<string, [string, string, string]> = {
  vehicle_dispatched: ['Vehicle dispatched', 'Véhicule expédié', 'غادرت المركبة للتوصيل'],
  vehicle_collected: ['Vehicle collected', 'Véhicule collecté', 'تم استلام المركبة'],
  booking_requested: ['Reservation received', 'Réservation reçue', 'تم استلام طلب الحجز'],
  pickup_reminder: ['Pickup reminder', 'Rappel de prise en charge', 'تذكير بموعد الاستلام'],
  booking_status: ['Reservation status updated', 'Statut de réservation mis à jour', 'تم تحديث حالة الحجز'],
  booking_change: ['Reservation change reviewed', 'Modification de réservation examinée', 'تمت مراجعة تعديل الحجز'],
  payment_received: ['Payment recorded', 'Paiement enregistré', 'تم تسجيل الدفعة'],
  refund_issued: ['Refund recorded', 'Remboursement enregistré', 'تم تسجيل المبلغ المسترد'],
  quotation_ready: ['New vehicle quotation', 'Nouveau devis disponible', 'عرض سعر جديد للمركبة'],
  sale_status: ['Sales inquiry updated', 'Demande d’achat mise à jour', 'تم تحديث طلب الشراء'],
  sale_payment_received: ['Purchase payment recorded', 'Paiement d’achat enregistré', 'تم تسجيل دفعة الشراء'],
  support_reply: ['Support replied', 'Nouvelle réponse de l’assistance', 'وصل رد من الدعم'],
}

function target(notice: InboxNotice): string {
  if (notice.data.section === 'maintenance') return '/staff/maintenance?vehicle=' + notice.data.id
  if (notice.data.section === 'booking') return '/account/bookings/' + notice.data.id
  if (notice.data.section === 'support') return '/account/support/' + notice.data.id
  return '/account/sales'
}

export default function Inbox({ staff = false }: { staff?: boolean }) {
  const [page, setPage] = useState(1)
  const { locale } = useLocale()
  const [title, subtitle, readAll, empty, open] = copy[locale]
  const fleet = fleetCopy[locale]
  const serviceDate = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: 'UTC' })
  const queryClient = useQueryClient()
  const { data: user } = useSession()
  const data = useInbox(page, user)
  const read = useMutation({
    mutationFn: (id?: string) => api('/account/notifications/' + (id ? id + '/read' : 'read-all'), { method: 'POST' }),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: ['inbox', user?.id] }) },
  })
  const { data: meta } = useMeta()
  return <><div className="page-heading"><h1>{title}</h1><p>{staff ? fleet.subtitle : subtitle}</p></div>
    {data.isPending && <Loading />}
    <ErrorBox error={read.error || data.error} />
    {!!data.data?.unread && <button className="button outline" disabled={read.isPending} onClick={() => read.mutate(undefined)}><MailCheck size={17} />{readAll}</button>}
    {data.isSuccess && !data.data.data.length && <div className="empty inbox-empty"><Bell size={23} /><p>{empty}</p></div>}
    <div className="stack inbox-list">{data.data?.data.map(notice => {
      const details = notice.data
      const maintenance = details.section === 'maintenance' ? details : null
      return <article key={notice.id} className={'surface inbox-notice' + (notice.read_at ? '' : ' unread')}>
        <div className="result-toolbar"><span>{dateLabel(notice.created_at, meta?.timezone, locale)}</span>{'status' in details && details.status && <Status value={details.status} />}</div>
        <h2>{maintenance ? fleet[maintenance.stage] : headings[notice.type]?.[['en', 'fr', 'ar'].indexOf(locale)] || title}</h2>
        {details.reference && <p className="muted"><bdi>{details.reference}</bdi>{maintenance && ' · ' + maintenanceKindNames[locale][maintenanceKinds.indexOf(maintenance.kind)]}</p>}
        {'pickup_at' in details && details.pickup_at && <p>{dateLabel(details.pickup_at, meta?.timezone, locale)}</p>}
        {maintenance?.next_service_on && <p>{fleet.date} · <time dateTime={maintenance.next_service_on}>{serviceDate.format(new Date(maintenance.next_service_on))}</time></p>}
        {maintenance?.next_service_mileage != null && <p>{fleet.mileage} · {new Intl.NumberFormat(locale, { style: 'unit', unit: 'kilometer' }).format(maintenance.next_service_mileage)}</p>}
        <Link className="text-button" to={target(notice)} onClick={() => { if (!notice.read_at) read.mutate(notice.id) }}>{maintenance ? fleet.open : open}</Link>
      </article>
    })}</div>
    {data.data && <Paging current={page} last={data.data.last_page} go={setPage} />}
  </>
}
