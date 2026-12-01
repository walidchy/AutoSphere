import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Images } from 'lucide-react'
import { Link } from 'react-router-dom'
import { api, useMeta, useSession } from './api'
import { useLocale } from './locale'
import { useToast } from './Toast'
import type { MediaAsset, Page } from './types'
import { ErrorBox, Field, Loading, Paging, Select } from './ui'

const labels = {
  en: {
    title: 'Media library', intro: 'Manage listing photography and editorial covers.', upload: 'Upload image', file: 'Image file',
    name: 'Image title', alt: 'Alternative text', collection: 'Collection', scope: 'Available to', editorial: 'Editorial collection',
    search: 'Search library', searchBy: 'Title, alternative text, or collection', empty: 'No images match this view.',
    edit: 'Edit details', save: 'Save details', replace: 'Replace image', usage: 'File usage', close: 'Close',
    delete: 'Delete unused image', confirm: 'Delete this image permanently?', saved: 'Media library updated.',
    unused: 'This image has no references.', revisions: 'Editorial revisions', linked: 'This image is in use.',
  },
  fr: {
    title: 'Médiathèque', intro: 'Gérez les photos des annonces et les couvertures éditoriales.', upload: 'Importer une image', file: 'Fichier image',
    name: 'Titre de l’image', alt: 'Texte alternatif', collection: 'Collection', scope: 'Disponible pour', editorial: 'Collection éditoriale',
    search: 'Rechercher', searchBy: 'Titre, texte alternatif ou collection', empty: 'Aucune image correspondante.',
    edit: 'Modifier les détails', save: 'Enregistrer', replace: 'Remplacer l’image', usage: 'Utilisation du fichier', close: 'Fermer',
    delete: 'Supprimer l’image inutilisée', confirm: 'Supprimer définitivement cette image ?', saved: 'Médiathèque mise à jour.',
    unused: 'Cette image est inutilisée.', revisions: 'Révisions éditoriales', linked: 'Cette image est utilisée.',
  },
  ar: {
    title: 'مكتبة الوسائط', intro: 'أدر صور الإعلانات وأغلفة المحتوى.', upload: 'رفع صورة', file: 'ملف الصورة',
    name: 'عنوان الصورة', alt: 'النص البديل', collection: 'المجموعة', scope: 'متاحة لـ', editorial: 'المجموعة التحريرية',
    search: 'البحث في المكتبة', searchBy: 'العنوان أو النص البديل أو المجموعة', empty: 'لا توجد صور مطابقة.',
    edit: 'تحرير التفاصيل', save: 'حفظ التفاصيل', replace: 'استبدال الصورة', usage: 'استخدام الملف', close: 'إغلاق',
    delete: 'حذف الصورة غير المستخدمة', confirm: 'هل تريد حذف هذه الصورة بشكل دائم؟', saved: 'تم تحديث مكتبة الوسائط.',
    unused: 'هذه الصورة غير مستخدمة.', revisions: 'المراجعات التحريرية', linked: 'هذه الصورة قيد الاستخدام.',
  },
}

type Usage = {
  vehicles: { id: number; reference: string }[]
  content: { kind: string; slug: string; locale: string }[]
  revisions: number
  in_use: boolean
}
type Labels = typeof labels.en
const accepted = 'image/jpeg,image/png,image/webp'

function MediaFields({ copy, asset }: { copy: Labels; asset?: MediaAsset }) {
  return <div className="form-grid">
    <Field label={copy.name}><input name="title" maxLength={120} required defaultValue={asset?.title} /></Field>
    <Field label={copy.alt}><input name="alt_text" maxLength={250} required defaultValue={asset?.alt} /></Field>
    <Field label={copy.collection}><input name="collection" maxLength={80} defaultValue={asset?.collection || ''} /></Field>
  </div>
}

function MediaCard({ asset, copy, refresh }: { asset: MediaAsset; copy: Labels; refresh: () => void }) {
  const [mode, setMode] = useState<'edit' | 'replace' | 'usage'>()
  const base = '/staff/media/' + asset.id
  const usage = useQuery({
    queryKey: ['staff', 'media', 'usage', asset.id], enabled: mode === 'usage', queryFn: () => api<Usage>(base + '/usage'),
  })
  const action = useMutation({
    mutationFn: ({ operation, data }: { operation: 'edit' | 'replace' | 'delete'; data?: FormData }) => {
      if (operation === 'delete') return api(base, { method: 'DELETE' })
      if (operation === 'replace') return api(base + '/replace', { method: 'POST', body: data })
      return api(base, { method: 'PATCH', body: Object.fromEntries(data ?? new FormData()) })
    },
    onSuccess: () => { setMode(undefined); refresh() },
  })
  function submit(event: FormEvent<HTMLFormElement>, operation: 'edit' | 'replace') {
    event.preventDefault()
    action.mutate({ operation, data: new FormData(event.currentTarget) })
  }
  const { data: meta } = useMeta()
  const location = asset.branch_id ? meta?.branches.find(branch => branch.id === asset.branch_id)?.name || asset.branch_id : copy.editorial
  return <article className="surface media-card">
    <img src={asset.small} alt={asset.alt} loading="lazy" />
    <div><h2>{asset.title}</h2><p className="muted">{location}{asset.collection && <> · {asset.collection}</>} · <bdi>{asset.width} × {asset.height}</bdi></p></div>
    <div className="row-actions">
      <button type="button" className="text-button" onClick={() => { setMode('edit'); action.reset() }}>{copy.edit}</button>
      <button type="button" className="text-button" onClick={() => { setMode('replace'); action.reset() }}>{copy.replace}</button>
      <button type="button" className="text-button" onClick={() => { setMode('usage'); action.reset() }}>{copy.usage}</button>
    </div>
    {mode === 'edit' && <form className="stack" onSubmit={event => submit(event, 'edit')}>
      <MediaFields copy={copy} asset={asset} />
      <button className="button primary" disabled={action.isPending}>{copy.save}</button>
    </form>}
    {mode === 'replace' && <form className="stack" onSubmit={event => submit(event, 'replace')}>
      <Field label={copy.file}><input name="file" type="file" accept={accepted} required /></Field>
      <button className="button primary" disabled={action.isPending}>{copy.replace}</button>
    </form>}
    {mode === 'usage' && <div className="stack">
      {usage.isPending && <Loading />}
      <ErrorBox error={usage.error} />
      {usage.data?.in_use && <p role="status">{copy.linked}</p>}
      {usage.data?.vehicles.map(vehicle => <Link className="text-button" key={vehicle.id} to={'/staff/fleet?vehicle=' + vehicle.id}>{vehicle.reference}</Link>)}
      {usage.data?.content.map(entry => <p key={entry.kind + entry.locale + entry.slug}>{entry.kind} · {entry.slug} · {entry.locale}</p>)}
      {!!usage.data?.revisions && <p>{copy.revisions} · {usage.data.revisions}</p>}
      {usage.data && !usage.data.in_use && <>
        <p className="muted">{copy.unused}</p>
        <button type="button" className="button outline" disabled={action.isPending} onClick={() => {
          if (window.confirm(copy.confirm)) action.mutate({ operation: 'delete' })
        }}>{copy.delete}</button>
      </>}
    </div>}
    {mode && <button className="text-button media-close" type="button" onClick={() => { setMode(undefined); action.reset() }}>{copy.close}</button>}
    <ErrorBox error={action.error} />
  </article>
}

export default function StaffMedia() {
  const { locale } = useLocale()
  const copy = labels[locale]
  const { data: meta } = useMeta()
  const { data: user } = useSession()
  const client = useQueryClient()
  const toast = useToast()
  const [page, setPage] = useState(1)
  const [term, setTerm] = useState('')
  const [collection, setCollection] = useState('')
  const query = new URLSearchParams({ q: term, collection, page: String(page) })
  const library = useQuery({ queryKey: ['staff', 'media', 'library', query.toString()], queryFn: () => api<Page<MediaAsset>>('/staff/media?' + query) })
  function refresh() {
    for (const key of [['staff', 'media'], ['staff', 'vehicle-gallery'], ['catalog'], ['vehicle'], ['content'], ['customer', 'favorites']]) {
      void client.invalidateQueries({ queryKey: key })
    }
    toast(copy.saved)
  }
  const upload = useMutation({
    mutationFn: (body: FormData) => api<MediaAsset>('/staff/media', { method: 'POST', body }),
    onSuccess: () => { setPage(1); setTerm(''); setCollection(''); refresh() },
  })
  return <>
    <div className="page-heading"><h1>{copy.title}</h1><p>{copy.intro}</p></div>
    <section className="surface">
      <h2><Images size={19} /> {copy.upload}</h2>
      <form className="stack" key={upload.isSuccess ? upload.submittedAt : 'new'} onSubmit={event => {
        event.preventDefault(); upload.mutate(new FormData(event.currentTarget))
      }}>
        <MediaFields copy={copy} />
        <div className="form-grid">
          <Field label={copy.file}><input type="file" name="file" accept={accepted} required /></Field>
          {user?.role === 'owner' && <Field label={copy.scope}><Select name="branch_id">
            <option value="">{copy.editorial}</option>{meta?.branches.map(branch => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
          </Select></Field>}
        </div>
        <ErrorBox error={upload.error} />
        <button className="button primary media-upload-button" disabled={upload.isPending}>{copy.upload}</button>
      </form>
    </section>
    <form className="inline-form media-search" onSubmit={event => {
      event.preventDefault()
      const data = new FormData(event.currentTarget)
      setPage(1); setTerm(String(data.get('q') ?? '').trim()); setCollection(String(data.get('collection') ?? '').trim())
    }}>
      <Field label={copy.searchBy}><input name="q" type="search" maxLength={80} /></Field>
      <Field label={copy.collection}><input name="collection" type="search" maxLength={80} /></Field>
      <button className="button outline">{copy.search}</button>
    </form>
    {library.isPending && <Loading />}
    <ErrorBox error={library.error} />
    {library.data?.data.length === 0 && <p className="empty">{copy.empty}</p>}
    <div className="media-library-grid">{library.data?.data.map(asset => <MediaCard key={asset.id} asset={asset} copy={copy} refresh={refresh} />)}</div>
    {library.data && <Paging current={page} last={library.data.last_page} go={setPage} />}
  </>
}
