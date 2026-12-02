import { ChevronLeft, ChevronRight, CircleAlert, LoaderCircle } from 'lucide-react'
import type { ReactNode, SelectHTMLAttributes } from 'react'
import { message } from './api'
import { useCommerceCopy } from './commerceCopy'
import { useLocale } from './locale'

export const money = (value: number, currency = 'MAD', locale = 'en') =>
  new Intl.NumberFormat(locale + '-MA', { style: 'currency', currency, maximumFractionDigits: value % 100 === 0 ? 0 : 2 }).format(value / 100)

export const nice = (status: string) => status.replaceAll('_', ' ').replace(/^./, c => c.toUpperCase())
export const dateLabel = (value: string, timezone = 'Africa/Casablanca', locale = 'en-GB') =>
  new Intl.DateTimeFormat(locale === 'en' ? 'en-GB' : locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: timezone }).format(new Date(value))

export function ErrorBox({ error }: { error: unknown }) {
  const { locale } = useLocale()
  if (!error) return null
  return <div className="error-box" role="alert"><CircleAlert size={18} aria-hidden />{message(error, locale)}</div>
}

export function Loading({ label }: { label?: string }) {
  const copy = useCommerceCopy()
  return <div className="loading" role="status"><LoaderCircle size={21} />{label || copy('loading')}</div>
}

export function Field({ label, children }: { label: ReactNode; children: ReactNode }) {
  return <label className="field"><span>{label}</span>{children}</label>
}

export function Select(props: SelectHTMLAttributes<HTMLSelectElement>) {
  return <select {...props}>{props.children}</select>
}

export function Status({ value }: { value: string }) {
  return <span className={'status status-' + value}>{nice(value)}</span>
}

export function Paging({ current, last, go }: { current: number; last: number; go: (page: number) => void }) {
  if (last <= 1) return null
  return <nav className="pagination" aria-label="Pagination">
    <button type="button" className="icon-button" aria-label="Previous page" disabled={current <= 1} onClick={() => go(current - 1)}><ChevronLeft size={18} /></button>
    <span>Page {current} of {last}</span>
    <button type="button" className="icon-button" aria-label="Next page" disabled={current >= last} onClick={() => go(current + 1)}><ChevronRight size={18} /></button>
  </nav>
}
