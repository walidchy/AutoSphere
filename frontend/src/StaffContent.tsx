import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, useMeta } from './api'
import type { Copy, Entry, Review, Revision } from './editorial'
import { MediaPicker } from './MediaPicker'
import type { MediaPhoto, Page } from './types'
import { dateLabel, ErrorBox, Field, Loading, nice, Paging, Select, Status } from './ui'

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
