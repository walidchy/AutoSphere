import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { BadgePercent, FileDown, Handshake, KeyRound, PiggyBank, Receipt, ShieldCheck, Undo2 } from 'lucide-react'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { api, useMeta, useSession } from './api'
import { ChartTip } from './ChartTip'
import { useLocale } from './locale'
import type { Page } from './types'
import { dateLabel, ErrorBox, Field, Loading, money, nice, Paging, Select } from './ui'

type FinanceReport = { monthly: { month: string; revenue: number }[]; sales_monthly: { month: string; receipts: number }[]; sales_net: number; reserved_sale_receipts: number; rental_net: number; rental_refunds: number; held_deposits: number; approved_expenses: number; operating_margin: number;
  transactions: Page<{ id: number; reference: string; amount: number; type: string; method: string; created_at: string }> }

export default function StaffFinance() {
  const { locale } = useLocale()
  const { data: user } = useSession()
  const { data: meta } = useMeta()
  const [filter, setFilter] = useState<Record<string, string>>({})
  const [page, setPage] = useState(1)
  const result = useQuery({ queryKey: ['staff', 'finance', filter, page], queryFn: () => api<FinanceReport>('/staff/finance?' + new URLSearchParams({ ...filter, page: String(page) })) })
  const data = result.data
  const currency = meta?.currency || 'MAD'
  const months = new Map<string, { month: string; rentals: number; sales: number }>()
  for (const item of data?.monthly ?? []) months.set(item.month, { month: item.month, rentals: Number(item.revenue) / 100, sales: 0 })
  for (const item of data?.sales_monthly ?? []) months.set(item.month, { month: item.month, rentals: months.get(item.month)?.rentals ?? 0, sales: Number(item.receipts) / 100 })
  const series = [...months.values()].sort((left, right) => left.month.localeCompare(right.month))
  return <><div className="page-heading"><h1>Financial overview</h1><p>Recorded rental payments, refunds, and refundable deposit balances.</p></div>
    <form className="inline-form" onSubmit={event => {
      event.preventDefault(); setPage(1)
      setFilter(Object.fromEntries([...new FormData(event.currentTarget)].filter(([, value]) => value).map(([key, value]) => [key, String(value)])))
    }}>
      <Field label="From"><input type="date" name="from" /></Field><Field label="Through"><input type="date" name="to" /></Field>
      {user?.role === 'owner' && <Field label="Branch"><Select name="branch"><option value="">All branches</option>{meta?.branches.map(branch => <option value={branch.id} key={branch.id}>{branch.city}</option>)}</Select></Field>}
      <button className="button primary">Apply filters</button></form>
    {result.isPending ? <Loading /> : <ErrorBox error={result.error} />}
    {data && <div className="stack">
      <div className="metric-grid"><div className="metric lead"><span><PiggyBank size={20} aria-hidden="true" />Net receipts after expenses</span><strong>{money(data.operating_margin, currency)}</strong></div>
        <div className="metric"><span><KeyRound size={19} aria-hidden="true" />Net rental receipts</span><strong>{money(data.rental_net, currency)}</strong></div>
        <div className="metric"><span><Handshake size={19} aria-hidden="true" />Closed sale receipts</span><strong>{money(data.sales_net, currency)}</strong></div>
        <div className="metric"><span><BadgePercent size={19} aria-hidden="true" />Reserved sale receipts · all dates</span><strong>{money(data.reserved_sale_receipts, currency)}</strong></div>
        <div className="metric"><span><Undo2 size={19} aria-hidden="true" />Refunds recorded</span><strong>{money(data.rental_refunds, currency)}</strong></div>
        <div className="metric"><span><ShieldCheck size={19} aria-hidden="true" />Deposits held · all dates</span><strong>{money(data.held_deposits, currency)}</strong></div>
        <div className="metric"><span><Receipt size={19} aria-hidden="true" />Approved expenses</span><strong>{money(data.approved_expenses, currency)}</strong></div></div>
      <section className="surface"><h2>Rental receipts by month</h2>
        {series.length ? <><ul className="chart-legend"><li style={{ '--tone': 'var(--series-1)' } as React.CSSProperties}>Net rental receipts</li><li style={{ '--tone': 'var(--series-2)' } as React.CSSProperties}>Closed sale receipts</li></ul>
          <div className="chart tall"><ResponsiveContainer width="100%" height="100%"><BarChart data={series} margin={{ top: 10, right: 4, left: 4 }} barGap={2} barCategoryGap="30%">
          <CartesianGrid vertical={false} stroke="var(--line)" /><XAxis dataKey="month" tickLine={false} axisLine={{ stroke: 'var(--line)' }} tick={{ fontSize: 14 }}
            tickFormatter={(value: string) => new Date(value + '-15').toLocaleDateString(locale, { month: 'short', year: '2-digit' })} />
          <YAxis tickLine={false} axisLine={false} tick={{ fontSize: 14 }} width={62} tickFormatter={(value: number) => new Intl.NumberFormat(locale, { notation: 'compact' }).format(value)} />
          <Tooltip cursor={{ fill: 'var(--shade)', opacity: .6 }} content={<ChartTip title={value => new Date(value + '-15').toLocaleDateString(locale, { month: 'long', year: 'numeric' })} format={value => money(Math.round(value * 100), currency)} />} />
          <Bar dataKey="rentals" name="Net rental receipts" fill="var(--series-1)" radius={[4, 4, 0, 0]} maxBarSize={44} isAnimationActive={false} />
          <Bar dataKey="sales" name="Closed sale receipts" fill="var(--series-2)" radius={[4, 4, 0, 0]} maxBarSize={44} isAnimationActive={false} />
        </BarChart></ResponsiveContainer></div></> : <p className="muted">There were no receipts for this period.</p>}
      </section>
      <div className="row-actions"><a className="button outline" href={'/api/v1/staff/finance?' + new URLSearchParams({ ...filter, format: 'csv' })}><FileDown size={17} />Export transactions CSV</a></div>
      <div className="table-scroll"><table><thead><tr><th>Reservation</th><th>Type</th><th>Method</th><th>Amount</th><th>Recorded</th></tr></thead>
        <tbody>{data.transactions.data.map(transaction => <tr key={transaction.id}><td>{transaction.reference}</td><td>{nice(transaction.type)}</td><td>{nice(transaction.method)}</td>
          <td>{money(transaction.amount, currency)}</td><td>{dateLabel(transaction.created_at, meta?.timezone)}</td></tr>)}</tbody></table></div>
      <Paging current={page} last={data.transactions.last_page} go={setPage} />
    </div>}
  </>
}
