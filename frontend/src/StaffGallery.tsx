import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, X } from 'lucide-react'
import { api } from './api'
import { useLocale } from './locale'
import { MediaPicker } from './MediaPicker'
import { useToast } from './Toast'
import type { MediaPhoto, Vehicle } from './types'
import { ErrorBox, Loading } from './ui'

const labels = {
  en: { gallery: 'Listing photo gallery', hint: 'The first photo is used on listing cards.', primary: 'Primary photo', up: 'Move earlier', down: 'Move later',
    remove: 'Remove photo', save: 'Save gallery', saved: 'Gallery saved.', empty: 'No library photos are attached.' },
  fr: { gallery: 'Galerie de l’annonce', hint: 'La première photo apparaît sur les cartes des annonces.', primary: 'Photo principale', up: 'Déplacer vers le début',
    down: 'Déplacer vers la fin', remove: 'Retirer la photo', save: 'Enregistrer la galerie', saved: 'Galerie enregistrée.', empty: 'Aucune photo de la médiathèque.' },
  ar: { gallery: 'معرض صور الإعلان', hint: 'تظهر الصورة الأولى على بطاقات الإعلانات.', primary: 'الصورة الرئيسية', up: 'تقديم الصورة',
    down: 'تأخير الصورة', remove: 'إزالة الصورة', save: 'حفظ المعرض', saved: 'تم حفظ المعرض.', empty: 'لا توجد صور مرفقة من المكتبة.' },
}

export function StaffGallery({ vehicle }: { vehicle: Vehicle }) {
  const { locale } = useLocale()
  const copy = labels[locale]
  const client = useQueryClient()
  const toast = useToast()
  const [changes, setChanges] = useState<MediaPhoto[] | null>(null)
  const path = '/staff/vehicles/' + vehicle.id + '/gallery'
  const key = ['staff', 'vehicle-gallery', vehicle.id]
  const gallery = useQuery({ queryKey: key, queryFn: () => api<MediaPhoto[]>(path), staleTime: 15_000 })
  const photos = changes ?? gallery.data ?? []
  const save = useMutation({
    mutationFn: (images: string[]) => api<MediaPhoto[]>(path, { method: 'PUT', body: { images } }),
    onSuccess: result => {
      client.setQueryData(key, result)
      setChanges(null)
      void client.invalidateQueries({ queryKey: ['catalog'] })
      void client.invalidateQueries({ queryKey: ['vehicle', vehicle.slug] })
      void client.invalidateQueries({ queryKey: ['customer', 'favorites'] })
      void client.invalidateQueries({ queryKey: ['staff', 'media'] })
      toast(copy.saved)
    },
  })
  function move(index: number, distance: number) {
    const next = [...photos]
    const destination = index + distance
    const [photo] = next.splice(index, 1)
    next.splice(destination, 0, photo)
    setChanges(next)
  }
  return <section className="surface media-gallery-editor">
    <h2>{copy.gallery}</h2>
    <p className="muted">{copy.hint}</p>
    {gallery.isPending && <Loading />}
    <ErrorBox error={gallery.error || save.error} />
    {gallery.data && <>
      {photos.length === 0 && <p className="empty">{copy.empty}</p>}
      <div className="account-entries">{photos.map((photo, index) => <article className="media-gallery-row" key={photo.id}>
        <img src={photo.small} alt="" loading="lazy" />
        <div><strong>{photo.title}</strong>{index === 0 && <small>{copy.primary}</small>}</div>
        <div className="row-actions">
          <button type="button" className="icon-button" aria-label={copy.up + ' · ' + photo.title} disabled={index === 0 || save.isPending}
            onClick={() => move(index, -1)}><ArrowUp size={17} /></button>
          <button type="button" className="icon-button" aria-label={copy.down + ' · ' + photo.title} disabled={index === photos.length - 1 || save.isPending}
            onClick={() => move(index, 1)}><ArrowDown size={17} /></button>
          <button type="button" className="icon-button" aria-label={copy.remove + ' · ' + photo.title} disabled={save.isPending}
            onClick={() => setChanges(photos.filter(item => item.id !== photo.id))}><X size={17} /></button>
        </div>
      </article>)}</div>
      {!save.isPending && photos.length < 12 && <MediaPicker branch={vehicle.branch_id} chosen={photos.map(item => item.id)} onPick={image => setChanges([...photos, image])} />}
      <button type="button" className="button primary" disabled={!changes || save.isPending} onClick={() => save.mutate(photos.map(photo => photo.id))}>{copy.save}</button>
    </>}
  </section>
}
