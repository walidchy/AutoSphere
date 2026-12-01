import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ImagePlus } from 'lucide-react'
import { api } from './api'
import { useLocale } from './locale'
import type { MediaAsset, MediaPhoto, Page } from './types'
import { ErrorBox, Field, Loading, Paging } from './ui'

const labels = {
  en: { choose: 'Choose from media library', search: 'Search images', empty: 'No matching images.', close: 'Close image picker' },
  fr: { choose: 'Choisir dans la médiathèque', search: 'Rechercher des images', empty: 'Aucune image correspondante.', close: 'Fermer le sélecteur' },
  ar: { choose: 'اختر من مكتبة الوسائط', search: 'ابحث عن الصور', empty: 'لا توجد صور مطابقة.', close: 'إغلاق محدد الصور' },
}

export function MediaPicker({ branch, chosen, onPick }: { branch?: number; chosen?: string[]; onPick: (image: MediaPhoto) => void }) {
  const { locale } = useLocale()
  const copy = labels[locale]
  const [open, setOpen] = useState(false)
  const [input, setInput] = useState('')
  const [term, setTerm] = useState('')
  const [page, setPage] = useState(1)
  const filters = new URLSearchParams({ scope: branch ? 'vehicle' : 'global', q: term, page: String(page) })
  if (branch) filters.set('branch_id', String(branch))
  const result = useQuery({
    queryKey: ['staff', 'media', 'picker', filters.toString()], queryFn: () => api<Page<MediaAsset>>('/staff/media?' + filters),
    enabled: open,
  })
  return <div className="stack">
    <button type="button" className="button outline" aria-expanded={open} onClick={() => setOpen(!open)}>
      <ImagePlus size={17} />{open ? copy.close : copy.choose}
    </button>
    {open && <div className="stack media-picker">
      <div className="inline-form">
        <Field label={copy.search}><input type="search" maxLength={80} value={input} onChange={event => setInput(event.target.value)} onKeyDown={event => {
          if (event.key === 'Enter') { event.preventDefault(); setPage(1); setTerm(input.trim()) }
        }} /></Field>
        <button type="button" className="button outline" onClick={() => { setPage(1); setTerm(input.trim()) }}>{copy.search}</button>
      </div>
      {result.isPending && <Loading />}
      <ErrorBox error={result.error} />
      {result.data?.data.length === 0 && <p className="empty">{copy.empty}</p>}
      <div className="media-picker-grid">{result.data?.data.map(image => <button type="button" className="media-option" key={image.id}
        disabled={chosen?.includes(image.id)} onClick={() => { onPick(image); setOpen(false) }}>
        <img src={image.small} alt="" loading="lazy" /><span>{image.title}</span>
      </button>)}</div>
      {result.data && <Paging current={page} last={result.data.last_page} go={setPage} />}
    </div>}
  </div>
}
