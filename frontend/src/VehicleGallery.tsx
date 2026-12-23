import { useState } from 'react'
import { CarFront, ChevronLeft, ChevronRight, Maximize, X } from 'lucide-react'
import { Dialog } from 'radix-ui'
import { useLocale } from './locale'
import { fleetPhoto } from './photos'
import type { MediaPhoto } from './types'

const labels = {
  en: { unavailable: 'Photo unavailable', open: 'Open photo fullscreen', close: 'Close gallery', title: 'Vehicle photographs', road: 'on the road', previous: 'Previous photo', next: 'Next photo' },
  fr: { unavailable: 'Photo indisponible', open: 'Ouvrir la photo en plein écran', close: 'Fermer la galerie', title: 'Photos du véhicule', road: 'sur la route', previous: 'Photo précédente', next: 'Photo suivante' },
  ar: { unavailable: 'الصورة غير متاحة', open: 'افتح الصورة بملء الشاشة', close: 'إغلاق المعرض', title: 'صور المركبة', road: 'على الطريق', previous: 'الصورة السابقة', next: 'الصورة التالية' },
}

export function VehicleGallery({ photos, fallback, model }: { photos: MediaPhoto[]; fallback: string | null; model: string }) {
  const { locale } = useLocale()
  const copy = labels[locale]
  const [selected, setSelected] = useState(0)
  const fleet = fleetPhoto(fallback)
  const gallery: (MediaPhoto & { studio?: boolean })[] = photos.length ? photos
    : fleet ? [{ id: 'studio', alt: model, title: model, small: fleet.small, large: fleet.large, studio: true }, { id: 'road', alt: model + ', ' + copy.road, title: model, small: fleet.road, large: fleet.road }]
    : fallback ? [{ id: fallback, alt: model, title: model, small: fallback, large: fallback }] : []
  const index = Math.min(selected, gallery.length - 1)
  const photo = gallery[index]
  if (!photo) return <div className="vehicle-placeholder detail-image"><CarFront size={60} /><span>{copy.unavailable}</span></div>
  function move(by: number) {
    setSelected((index + by + gallery.length) % gallery.length)
  }
  const Previous = locale === 'ar' ? ChevronRight : ChevronLeft
  const Next = locale === 'ar' ? ChevronLeft : ChevronRight
  return <Dialog.Root>
    <div className={'detail-image' + (photo.studio ? ' studio' : '')}>{photo.studio && <span className="lightbar" />}<img key={photo.id} src={photo.large} alt={photo.alt} />
      <Dialog.Trigger asChild><button type="button" className="icon-button" aria-label={copy.open}><Maximize size={20} /></button></Dialog.Trigger>
    </div>
    {gallery.length > 1 && <div className="vehicle-gallery-strip" aria-label={copy.title}>
      {gallery.map((item, position) => <button type="button" key={item.id} aria-current={position === index ? 'true' : undefined} onClick={() => setSelected(position)}>
        <img className={item.studio ? 'studio' : undefined} src={item.small} alt={item.alt} loading="lazy" />
      </button>)}
    </div>}
    <Dialog.Portal><Dialog.Overlay className="dialog-overlay" /><Dialog.Content className="photo-dialog"
      onKeyDown={event => {
        if (gallery.length < 2 || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return
        event.preventDefault()
        const forward = locale === 'ar' ? 'ArrowLeft' : 'ArrowRight'
        move(event.key === forward ? 1 : -1)
      }}>
      <Dialog.Title className="sr-only">{model}</Dialog.Title>
      <Dialog.Description className="sr-only">{copy.title}</Dialog.Description>
      <img src={photo.large} alt={photo.alt} />
      <Dialog.Close asChild><button type="button" className="icon-button" aria-label={copy.close}><X /></button></Dialog.Close>
      {gallery.length > 1 && <div className="photo-navigation">
        <button type="button" className="icon-button" aria-label={copy.previous} onClick={() => move(-1)}><Previous /></button>
        <span dir="ltr">{index + 1} / {gallery.length}</span>
        <button type="button" className="icon-button" aria-label={copy.next} onClick={() => move(1)}><Next /></button>
      </div>}
    </Dialog.Content></Dialog.Portal>
  </Dialog.Root>
}
