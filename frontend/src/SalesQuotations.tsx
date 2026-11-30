import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileDown } from 'lucide-react'
import { api, useMeta } from './api'
import { dateLabel, ErrorBox, Field, Loading, money, Status } from './ui'

type Quotation = { id: number; reference: string; status: string; revision: number; valid_until: string;
  snapshot: { currency: string; base: number; discount: number; charges: number; total: number; deposit: number; terms: string } }

export function SalesQuotations({ saleId, staff = false, canIssue = false }: { saleId: number; staff?: boolean; canIssue?: boolean }) {
  const [open, setOpen] = useState(false)
  const { data: meta } = useMeta()
  const client = useQueryClient()
  const root = staff ? 'staff' : 'customer'
  const url = '/' + root + '/sales/' + saleId + '/quotations'
  const key = [root, 'quotations', saleId]
  const result = useQuery({ queryKey: key, queryFn: () => api<Quotation[]>(url), enabled: open })
  const refresh = () => { void client.invalidateQueries({ queryKey: key }) }
  const issue = useMutation({
    mutationFn: (form: FormData) => api<Quotation>(url, { method: 'POST', body: {
      valid_days: Number(form.get('valid_days')), terms: form.get('terms'),
      ...Object.fromEntries(['discount', 'charges', 'deposit'].map(field => [field, Math.round(Number(form.get(field)) * 100)])),
    } }),
    onSuccess: refresh,
  })
  const answer = useMutation({
    mutationFn: ({ id, status }: { id: number; status: string }) => api(url + '/' + id + '/answer', { method: 'POST', body: { status } }),
    onSuccess: refresh,
  })
  return <details className="quotation-details" onToggle={event => setOpen(event.currentTarget.open)}>
    <summary>Quotations</summary>
    {open && <div className="stack">
      {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}
      {result.isSuccess && !result.data.length && <p className="muted">No quotations have been issued.</p>}
      <ErrorBox error={answer.error} />
      {result.data?.map(quote => {
        const { snapshot } = quote
        const price = (value: number) => money(value, snapshot.currency)
        return <section className="surface" key={quote.id}>
          <div className="section-head"><div><strong>{quote.reference}</strong><p className="muted">Revision {quote.revision}</p></div><Status value={quote.status} /></div>
          <p className="muted">Valid through {dateLabel(quote.valid_until, meta?.timezone)}</p>
          <dl className="quote-summary">
            <div><dt>Vehicle base price</dt><dd>{price(snapshot.base)}</dd></div>
            {!!snapshot.discount && <div><dt>Discount</dt><dd>−{price(snapshot.discount)}</dd></div>}
            {!!snapshot.charges && <div><dt>Additional charges</dt><dd>{price(snapshot.charges)}</dd></div>}
            <div><dt>Total</dt><dd><strong>{price(snapshot.total)}</strong></dd></div>
            <div><dt>Proposed reservation deposit</dt><dd>{price(snapshot.deposit)}</dd></div>
          </dl>
          <p>{snapshot.terms}</p>
          <div className="row-actions"><a className="button outline" href={'/api/v1' + url + '/' + quote.id + '/pdf'}><FileDown size={16} />Download quotation</a>
            {!staff && quote.status === 'issued' && <>
              <button className="button primary" disabled={answer.isPending} onClick={() => answer.mutate({ id: quote.id, status: 'accepted' })}>Accept quotation</button>
              <button className="button outline" disabled={answer.isPending} onClick={() => answer.mutate({ id: quote.id, status: 'rejected' })}>Decline</button>
            </>}
          </div>
        </section>
      })}
      {staff && canIssue && !result.data?.some(quote => quote.status === 'accepted') && <form className="stack" onSubmit={event => {
        event.preventDefault(); issue.mutate(new FormData(event.currentTarget))
      }}>
        <h3>Issue quotation</h3>
        <p className="muted">The quotation uses the listed sale price. A new revision supersedes the previous open quotation.</p>
        <div className="form-grid">
          <Field label="Valid for (days)"><input name="valid_days" type="number" min="1" max="90" defaultValue="7" required /></Field>
          {['discount', 'charges', 'deposit'].map(field => <Field key={field} label={field[0].toUpperCase() + field.slice(1) + ' (' + (meta?.currency || 'MAD') + ')'}>
            <input name={field} type="number" min="0" step=".01" defaultValue="0" required />
          </Field>)}
        </div>
        <Field label="Quotation terms"><textarea name="terms" maxLength={3000} rows={3} required /></Field>
        <ErrorBox error={issue.error} />
        <button className="button primary" disabled={issue.isPending}>Issue quotation</button>
      </form>}
    </div>}
  </details>
}
