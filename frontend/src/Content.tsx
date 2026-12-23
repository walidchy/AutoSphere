import { useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Star } from 'lucide-react'
import { Link, useParams } from 'react-router-dom'
import { ApiError, api } from './api'
import type { Copy, PublicEntry, Review } from './editorial'
import { useLocale } from './locale'
import { ErrorBox, Field, Loading, Select } from './ui'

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
