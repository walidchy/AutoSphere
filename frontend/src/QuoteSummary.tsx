import { useCommerceCopy } from './commerceCopy'
import { useLocale } from './locale'
import { useTransportCopy } from './transportCopy'
import type { Quote } from './types'
import { money } from './ui'

export function QuoteSummary({ quote }: { quote: Quote }) {
  const label = useCommerceCopy()
  const transport = useTransportCopy()
  const { locale } = useLocale()
  const price = (value: number) => money(value, quote.currency, locale)
  const hours = quote.hours && quote.hours <= 48 ? quote.hours : null
  const duration = hours ? hours + ' ' + label(hours === 1 ? 'hour' : 'hours') : quote.days + ' ' + label(quote.days === 1 ? 'day' : 'days')
  return <dl className="quote-summary">
    <div><dt>{label('base')} · {duration}</dt><dd>{price(quote.base)}</dd></div>
    {quote.options.map(option => <div key={option.id}><dt>{option.name}</dt><dd>{price(option.amount)}</dd></div>)}
    {quote.transport?.delivery && <div><dt>{transport.delivery} · {quote.transport.delivery.name}</dt><dd>{price(quote.transport.delivery.fee)}</dd></div>}
    {quote.transport?.collection && <div><dt>{transport.collection} · {quote.transport.collection.name}</dt><dd>{price(quote.transport.collection.fee)}</dd></div>}
    {!!quote.discount && <div><dt>{quote.promotion?.name || label('discount')}</dt><dd>−{price(quote.discount)}</dd></div>}
    <div><dt>{label('rentalTotal')}</dt><dd><strong>{price(quote.total)}</strong></dd></div>
    <div><dt>{label('deposit')}</dt><dd>{price(quote.deposit)}</dd></div>
    <div><dt>{label('distance')}</dt><dd>{quote.included_km} km</dd></div>
  </dl>
}
