import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api, useMeta } from './api'
import type { Page } from './types'
import { dateLabel, ErrorBox, Field, Loading, Paging, Select } from './ui'

type Event = { id: number; actor: string | null; branch: string | null; action: string; subject: string; subject_id: string; created_at: string }

export default function StaffAudit() {
  const { data: meta } = useMeta()
  const [filters, setFilters] = useState<Record<string, string>>({})
  const [page, setPage] = useState(1)
  const query = new URLSearchParams({ ...filters, page: String(page) }).toString()
  const results = useQuery({ queryKey: ['staff', 'audit', query], queryFn: () => api<Page<Event>>('/staff/audit?' + query) })
  return <>
    <div className="page-heading"><h1>Audit log</h1><p>Review actions taken on reservations, staff accounts, vehicle records, and financial entries.</p></div>
    <form className="inline-form" onSubmit={event => {
      event.preventDefault(); setPage(1)
      setFilters(Object.fromEntries([...new FormData(event.currentTarget)].map(([key, value]) => [key, String(value)]).filter(([, value]) => value)))
    }}>
      <Field label="Action prefix"><input name="action" maxLength={50} pattern="[a-z0-9._]+" placeholder="booking.confirmed" /></Field>
      <Field label="Branch"><Select name="branch"><option value="">All branches</option>{meta?.branches.map(branch => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</Select></Field>
      <Field label="From"><input type="date" name="from" /></Field>
      <Field label="Through"><input type="date" name="to" /></Field>
      <button className="button primary">Apply filters</button>
    </form>
    {results.isPending ? <Loading /> : <ErrorBox error={results.error} />}
    {results.data?.data.length ? <div className="table-scroll"><table>
      <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Record</th><th>Branch</th></tr></thead>
      <tbody>{results.data.data.map(event => <tr key={event.id}><td>{dateLabel(event.created_at, meta?.timezone)}</td>
        <td>{event.actor || 'System'}</td><td>{event.action}</td><td>{event.subject} · {event.subject_id}</td><td>{event.branch || '—'}</td></tr>)}</tbody>
    </table></div> : results.isSuccess && <div className="empty">No audit events match these filters.</div>}
    {results.data && <Paging current={page} last={results.data.last_page} go={setPage} />}
  </>
}
