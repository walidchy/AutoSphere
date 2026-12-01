import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Star } from 'lucide-react'
import { Link, useParams } from 'react-router-dom'
import { ApiError, api, useMeta } from './api'
import { useLocale } from './locale'
import { MediaPicker } from './MediaPicker'
import type { MediaPhoto, Page } from './types'
import { dateLabel, ErrorBox, Field, Loading, nice, Paging, Select, Status } from './ui'

type Copy = { title: string; summary?: string; body: string; cover?: string; cover_alt?: string; tags?: string }
type PublicEntry = { slug: string; kind: string; locale: string; content: Copy }
type Entry = { id: number; slug: string; kind: string; locale: string; draft: Copy; published_at: string | null; media?: MediaPhoto | null }
type Revision = { id: number; action: string; created_at: string; content: Copy; media?: MediaPhoto | null }
type Review = { id: number; brand: string; model: string; rating: number; body: string; demo: boolean; status?: string }

const path = (kind: string, locale: string, extra?: Record<string, string>) => '/content?' + new URLSearchParams({ kind, locale, ...extra })

export function useFaqs() {
  const { locale } = useLocale()
  return useQuery({ queryKey: ['content', 'faq', locale], queryFn: () => api<PublicEntry[]>(path('faq', locale)), staleTime: 60_000 })
}

export function Guides() {
  const { locale } = useLocale()
  const [term, setTerm] = useState('')
  const guides = useQuery({ queryKey: ['content', 'guide', locale, term], queryFn: () => api<PublicEntry[]>(path('guide', locale, term ? { q: term } : {})) })
  return <main className="wrap page-standard"><div className="page-heading"><p className="eyebrow"><span /> AUTOSPHERE GUIDES</p><h1>On the road</h1><p>Practical information for planning a rental or viewing.</p></div>
    <form className="inline-form" onSubmit={event => {
      event.preventDefault(); setTerm(String(new FormData(event.currentTarget).get('q') || '').trim())
    }}><Field label="Search guides"><input name="q" maxLength={80} /></Field><button className="button primary">Search guides</button></form>
    {guides.isPending ? <Loading /> : <ErrorBox error={guides.error} />}
    <div className="vehicle-grid">{guides.data?.map(entry => <article className="surface" key={entry.slug}>
      {entry.content.cover && <img className="editorial-cover" src={entry.content.cover} alt={entry.content.cover_alt || ''} loading="lazy" />}
      <h2><Link to={'/guides/' + entry.slug}>{entry.content.title}</Link></h2><p>{entry.content.summary}</p>
      <Link className="text-button" to={'/guides/' + entry.slug}>Read guide</Link>
    </article>)}</div>
    {guides.isSuccess && !guides.data.length && <div className="empty">No guides match this view.</div>}
  </main>
}

export function EditorialPage({ kind }: { kind: 'page' | 'guide' }) {
  const { slug } = useParams()
  const { locale } = useLocale()
  const entry = useQuery({ queryKey: ['content', kind, locale, slug], queryFn: () => api<PublicEntry>(path(kind, locale, { slug: slug || '' })) })
  const fallback = kind === 'page' && entry.error instanceof ApiError && entry.error.status === 404
    ? ({ about: { title: 'About AutoSphere', body: 'AutoSphere connects vehicle rental and sales with branch-managed service in Morocco.' },
      contact: { title: 'Contact AutoSphere', body: 'Sign in to send a support request about a rental or sale. Use the location directory to find the right pickup branch.' } } as Record<string, Copy>)[slug || '']
    : undefined
  const content = entry.data?.content || fallback
  return <main className="wrap page-standard">
    {entry.isPending ? <Loading /> : !content ? <ErrorBox error={entry.error} /> :
      <article className="editorial">
        <div className="page-heading"><h1>{content.title}</h1>{content.summary && <p>{content.summary}</p>}</div>
        {content.cover && <img className="editorial-cover" src={content.cover} alt={content.cover_alt || ''} />}
        <p className="editorial-body">{content.body}</p>{content.tags && <small className="muted">{content.tags}</small>}
        {slug === 'contact' && <Link className="button primary" to="/account/support">Contact support</Link>}
      </article>}
    {kind === 'guide' && <div className="section-actions"><Link className="button outline" to="/guides">All guides</Link></div>}
  </main>
}

export function StaffContent() {
  const client = useQueryClient()
  const { data: meta } = useMeta()
  const [page, setPage] = useState(1)
  const [entry, setEntry] = useState<Entry>()
  const [history, setHistory] = useState(false)
  const [preview, setPreview] = useState<Copy>()
  const [cover, setCover] = useState<MediaPhoto | null>()
  const entries = useQuery({ queryKey: ['staff', 'content', page], queryFn: () => api<Page<Entry>>('/staff/content?page=' + page) })
  const revisions = useQuery({ queryKey: ['staff', 'content', 'revisions', entry?.id], enabled: history && !!entry,
    queryFn: () => api<Revision[]>('/staff/content/' + entry?.id + '/revisions') })
  const save = useMutation({
    mutationFn: (body: Record<string, unknown>) => api<Entry>('/staff/content' + (entry ? '/' + entry.id : ''), { method: 'POST', body }),
    onSuccess: saved => {
      setEntry(saved); setCover(undefined)
      void client.invalidateQueries({ queryKey: ['staff', 'content'] })
      void client.invalidateQueries({ queryKey: ['staff', 'media'] })
      void client.invalidateQueries({ queryKey: ['content'] })
    },
  })
  const defaults = entry?.draft
  const photo = cover === undefined ? entry?.media : cover
  const previewCopy = (content: Copy, media?: MediaPhoto | null) => media ? { ...content, cover: media.large, cover_alt: media.alt } : content
  return <><div className="page-heading"><h1>Pages, guides, and FAQs</h1><p>Save a localized draft, preview it, and decide when it goes live.</p></div>
    <div className="operation-grid"><section className="surface"><div className="section-head"><h2>Website content</h2><button className="text-button" onClick={() => { setEntry(undefined); setCover(undefined); setPreview(undefined); setHistory(false); save.reset() }}>Create entry</button></div>
      {entries.isPending ? <Loading /> : <ErrorBox error={entries.error} />}
      <div className="account-entries">{entries.data?.data.map(item => <article key={item.id}><div><strong>{item.draft.title}</strong><small>{nice(item.kind)} · {item.locale.toUpperCase()} · {item.published_at ? 'Published or scheduled' : 'Draft'}</small></div>
        <button className="text-button" onClick={() => { setEntry(item); setCover(undefined); setPreview(undefined); setHistory(false); save.reset() }}>Edit</button></article>)}</div>
      {entries.data && <Paging current={page} last={entries.data.last_page} go={setPage} />}
      {entry && <button className="button outline" aria-pressed={history} onClick={() => setHistory(!history)}>Revision history</button>}
      {history && <div className="account-entries">{revisions.data?.map(revision => <article key={revision.id}><div><strong>{revision.content.title}</strong>
        <small>{nice(revision.action)} · {dateLabel(revision.created_at, meta?.timezone)}</small></div>
        <button className="text-button" onClick={() => setPreview(previewCopy(revision.content, revision.media))}>Preview</button></article>)}</div>}
    </section>
    <section className="surface"><h2>{entry ? 'Edit entry' : 'Create entry'}</h2><form className="stack" key={entry?.id || 'new'} onSubmit={event => {
      event.preventDefault()
      const action = (event.nativeEvent as SubmitEvent).submitter?.getAttribute('value') || 'draft'
      const form = new FormData(event.currentTarget)
      const content = { title: String(form.get('title')), body: String(form.get('body')), summary: String(form.get('summary')),
        cover: String(form.get('cover')), tags: String(form.get('tags')) }
      if (action === 'preview') { setPreview(previewCopy(content, photo)); return }
      save.mutate({ kind: entry?.kind || form.get('kind'), locale: entry?.locale || form.get('locale'), slug: entry?.slug || form.get('slug'),
        publish_at: form.get('publish_at') || null, action, content, cover_media_id: photo?.id ?? null })
    }}>
      <div className="form-grid">
        <Field label="Content type"><Select name="kind" disabled={!!entry} defaultValue={entry?.kind || 'guide'}><option value="page">Page</option><option value="guide">Guide</option><option value="faq">FAQ</option></Select></Field>
        <Field label="Language"><Select name="locale" disabled={!!entry} defaultValue={entry?.locale || 'en'}><option value="en">English</option><option value="fr">French</option><option value="ar">Arabic</option></Select></Field>
        <Field label="URL slug"><input name="slug" defaultValue={entry?.slug} disabled={!!entry} maxLength={100} required /></Field>
        <Field label="Schedule publication (optional)"><input name="publish_at" type="datetime-local" /></Field>
      </div>
      <Field label="Title"><input name="title" maxLength={120} defaultValue={defaults?.title} required /></Field>
      <Field label="Summary"><input name="summary" maxLength={240} defaultValue={defaults?.summary} /></Field>
      <Field label="Body"><textarea name="body" maxLength={18000} rows={7} defaultValue={defaults?.body} required /></Field>
      <Field label="Cover image URL"><input name="cover" maxLength={300} defaultValue={defaults?.cover} /></Field>
      <MediaPicker chosen={photo ? [photo.id] : undefined} onPick={setCover} />
      {photo && <div className="media-selected"><img src={photo.small} alt={photo.alt} /><div><strong>{photo.title}</strong>
        <button type="button" className="text-button" onClick={() => setCover(null)}>Remove library cover</button></div></div>}
      <Field label="Tags"><input name="tags" maxLength={200} defaultValue={defaults?.tags} /></Field>
      <ErrorBox error={save.error} />
      {save.isSuccess && <p role="status" className="notice success">Content updated.</p>}
      <div className="row-actions"><button className="button outline" value="preview">Preview</button><button className="button outline" value="draft" disabled={save.isPending}>Save draft</button>
        <button className="button primary" value="publish" disabled={save.isPending}>Publish</button>
        {entry?.published_at && <button className="button outline" value="unpublish" disabled={save.isPending}>Unpublish</button>}</div>
    </form></section></div>
    {preview && <section className="surface section-actions"><h2>{preview.title}</h2>{preview.cover && <img className="editorial-cover" src={preview.cover} alt={preview.cover_alt || ''} />}
      <p>{preview.summary}</p><p className="editorial-body">{preview.body}</p></section>}
  </>
}

export function PublishedReviews({ vehicle }: { vehicle?: string }) {
  const reviews = useQuery({ queryKey: ['reviews', vehicle], queryFn: () => api<Review[]>('/reviews' + (vehicle ? '?vehicle=' + encodeURIComponent(vehicle) : '')) })
  if (!reviews.data?.length) return null
  return <section className={vehicle ? 'surface' : 'wrap home-section'}><h2>Customer reviews</h2><div className={vehicle ? 'stack' : 'vehicle-grid section-actions'}>
    {reviews.data.map(review => <article key={review.id} className="surface review">
      <div className="rating" aria-label={review.rating + ' of 5 stars'}>{Array.from({ length: 5 }, (_, index) => <Star key={index} size={17} fill={index < review.rating ? 'currentColor' : 'none'} />)}</div>
      <p>{review.body}</p><small className="muted">{review.demo ? 'Synthetic demo review' : 'Verified rental'} · {review.brand} {review.model}</small>
    </article>)}
  </div></section>
}

export function ReviewForm({ booking }: { booking: number }) {
  const save = useMutation({
    mutationFn: (form: FormData) => api('/customer/bookings/' + booking + '/review', {
      method: 'POST', body: { rating: Number(form.get('rating')), body: form.get('body') },
    }),
  })
  return <section className="surface"><h2>Review your rental</h2>{save.isSuccess ? <p role="status">Your review is awaiting moderation.</p> : <form className="stack" onSubmit={event => {
    event.preventDefault(); save.mutate(new FormData(event.currentTarget))
  }}><Field label="Rating"><Select name="rating">{[5, 4, 3, 2, 1].map(rating => <option key={rating} value={rating}>{rating} of 5</option>)}</Select></Field>
    <Field label="Review"><textarea name="body" rows={3} minLength={8} maxLength={1500} required /></Field>
    <ErrorBox error={save.error} /><button className="button primary" disabled={save.isPending}>Send review</button></form>}</section>
}

export function StaffReviews() {
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  const result = useQuery({ queryKey: ['staff', 'reviews', page], queryFn: () => api<Page<Review>>('/staff/reviews?page=' + page) })
  const review = useMutation({
    mutationFn: ({ id, status }: { id: number; status: string }) => api('/staff/reviews/' + id, { method: 'POST', body: { status } }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: ['staff', 'reviews'] }); void client.invalidateQueries({ queryKey: ['reviews'] }) },
  })
  return <><div className="page-heading"><h1>Review moderation</h1><p>Approve or remove reviews submitted after completed rentals.</p></div>
    {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}<ErrorBox error={review.error} />
    <div className="operation-grid">{result.data?.data.map(item => <section className="surface" key={item.id}>
      <div className="section-head"><h2>{item.brand} {item.model}</h2><Status value={item.status || 'pending'} /></div>
      <p>{item.rating}/5 · {item.body}</p>{item.demo && <p className="muted">Synthetic demonstration review</p>}
      <div className="row-actions"><button className="button primary" disabled={review.isPending || item.status === 'approved'} onClick={() => review.mutate({ id: item.id, status: 'approved' })}>Approve</button>
        <button className="button outline" disabled={review.isPending || item.status === 'rejected'} onClick={() => review.mutate({ id: item.id, status: 'rejected' })}>Reject</button></div>
    </section>)}</div>
    {result.isSuccess && !result.data.data.length && <div className="empty">No reviews have been submitted.</div>}
    {result.data && <Paging current={page} last={result.data.last_page} go={setPage} />}
  </>
}
