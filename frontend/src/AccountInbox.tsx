import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, MailCheck } from 'lucide-react'
import { Link } from 'react-router-dom'
import { api, useMeta, useSession } from './api'
import { useLocale } from './locale'
import type { Page } from './types'
import { useState } from 'react'
import { dateLabel, ErrorBox, Loading, Paging, Status } from './ui'

type Notice = {
  id: string
  type: string
  data: { section: 'booking' | 'sale' | 'support'; id: number; reference?: string; status?: string; pickup_at?: string }
  read_at: string | null
  created_at: string
}
const copy = {
  en: ['Notifications', 'New activity on your rentals, payments and support requests.', 'Mark all as read', 'Your inbox is empty.', 'Open update', 'Verify your email to continue with bookings and inquiries.', 'Send verification email', 'Verification email requested.'],
  fr: ['Notifications', 'Activité de vos locations, paiements et demandes d’assistance.', 'Tout marquer comme lu', 'Votre boîte de réception est vide.', 'Ouvrir la notification', 'Vérifiez votre adresse e-mail pour réserver ou envoyer une demande.', 'Envoyer l’e-mail de vérification', 'E-mail de vérification demandé.'],
  ar: ['الإشعارات', 'آخر تحديثات الحجوزات والمدفوعات وطلبات الدعم.', 'تحديد الكل كمقروء', 'صندوق الإشعارات فارغ.', 'عرض التحديث', 'أكد بريدك الإلكتروني للمتابعة بالحجز أو إرسال طلب.', 'إرسال رسالة التحقق', 'تم طلب إرسال رسالة التحقق.'],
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

function target(notice: Notice): string {
  if (notice.data.section === 'booking') return '/account/bookings/' + notice.data.id
  if (notice.data.section === 'support') return '/account/support/' + notice.data.id
  return '/account/sales'
}

export function CustomerInbox() {
  const [page, setPage] = useState(1)
  const { locale } = useLocale()
  const [title, subtitle, readAll, empty, open] = copy[locale]
  const queryClient = useQueryClient()
  const data = useQuery({ queryKey: ['customer', 'inbox', page], queryFn: () => api<Page<Notice> & { unread: number }>('/account/notifications?page=' + page) })
  const read = useMutation({
    mutationFn: (id?: string) => api('/account/notifications/' + (id ? id + '/read' : 'read-all'), { method: 'POST' }),
    onSuccess: () => { void queryClient.invalidateQueries({ queryKey: ['customer', 'inbox'] }) },
  })
  const { data: meta } = useMeta()
  return <><div className="page-heading"><h1>{title}</h1><p>{subtitle}</p></div>
    {data.isPending && <Loading />}
    <ErrorBox error={read.error || data.error} />
    {!!data.data?.unread && <button className="button outline" disabled={read.isPending} onClick={() => read.mutate(undefined)}><MailCheck size={17} />{readAll}</button>}
    {data.isSuccess && !data.data.data.length && <div className="empty inbox-empty"><Bell size={23} /><p>{empty}</p></div>}
    <div className="stack inbox-list">{data.data?.data.map(notice => <article key={notice.id} className={'surface inbox-notice' + (notice.read_at ? '' : ' unread')}>
      <div className="result-toolbar"><span>{dateLabel(notice.created_at, meta?.timezone, locale)}</span>{notice.data.status && <Status value={notice.data.status} />}</div>
      <h2>{headings[notice.type]?.[['en', 'fr', 'ar'].indexOf(locale)] || title}</h2>
      {notice.data.reference && <p className="muted">{notice.data.reference}</p>}
      {notice.data.pickup_at && <p>{dateLabel(notice.data.pickup_at, meta?.timezone, locale)}</p>}
      <Link className="text-button" to={target(notice)} onClick={() => { if (!notice.read_at) read.mutate(notice.id) }}>{open}</Link>
    </article>)}</div>
    {data.data && <Paging current={page} last={data.data.last_page} go={setPage} />}
  </>
}

export function VerificationNotice() {
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const { locale } = useLocale()
  const verify = useMutation({ mutationFn: () => api('/auth/verify-email', { method: 'POST' }) })
  if (!meta?.verify_email || !user || user.email_verified_at) return null
  const [, , , , , text, send, sent] = copy[locale]
  return <div className="notice verify-notice">
    <div className="stack"><p>{text}</p><ErrorBox error={verify.error} />
      {verify.isSuccess ? <p role="status">{sent}</p> : <button className="button outline" disabled={verify.isPending} onClick={() => verify.mutate()}>{send}</button>}
    </div>
  </div>
}
