import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileDown } from 'lucide-react'
import { api } from './api'
import { ErrorBox, Field, Loading, nice, Select } from './ui'

type Document = { id: number; title: string; kind: string; expires_on: string | null; customer_visible: boolean }

const kinds = {
  vehicles: ['registration', 'insurance', 'inspection', 'ownership', 'maintenance_receipt'],
  bookings: ['contract', 'handover', 'return_report', 'pickup_photo', 'return_photo'],
}

export function DocumentPanel({ subject, id, staff }: { subject: keyof typeof kinds; id: number; staff: boolean }) {
  const [open, setOpen] = useState(false)
  const client = useQueryClient()
  const root = staff ? 'staff' : 'customer'
  const path = '/' + root + '/' + subject + '/' + id + '/documents'
  const key = [root, 'documents', subject, id]
  const data = useQuery({ queryKey: key, queryFn: () => api<Document[]>(path), enabled: open })
  const upload = useMutation({
    mutationFn: (form: FormData) => api<Document>(path, { method: 'POST', body: form }),
    onSuccess: () => { void client.invalidateQueries({ queryKey: key }) },
  })
  return <details className="surface document-panel" onToggle={event => setOpen(event.currentTarget.open)}>
    <summary>{subject === 'vehicles' ? 'Vehicle documents' : 'Reservation documents'}</summary>
    {open && <div className="stack">
      {data.isPending ? <Loading /> : <ErrorBox error={data.error} />}
      {data.isSuccess && !data.data.length && <p className="muted">No documents are available for this record.</p>}
      <div className="account-entries">{data.data?.map(file => <article key={file.id}><div><strong>{file.title}</strong>
        <small>{nice(file.kind)}{file.expires_on && ' · expires ' + file.expires_on}{staff && file.customer_visible && ' · shared with customer'}</small>
      </div><a className="icon-button" aria-label={'Download ' + file.title} href={'/api/v1/' + root + '/documents/' + file.id}><FileDown size={18} /></a></article>)}</div>
      {staff && <form className="stack" key={upload.isSuccess ? upload.submittedAt : 0} onSubmit={event => {
        event.preventDefault()
        const data = new FormData(event.currentTarget)
        if (data.has('customer_visible')) data.set('customer_visible', '1')
        upload.mutate(data)
      }}>
        <div className="form-grid"><Field label="Document title"><input name="title" maxLength={140} required /></Field>
          <Field label="Document type"><Select name="kind">{kinds[subject].map(kind => <option key={kind} value={kind}>{nice(kind)}</option>)}</Select></Field>
          <Field label="Expiration (optional)"><input name="expires_on" type="date" /></Field>
          <Field label="File (PDF, JPEG, or PNG)"><input name="file" type="file" accept="application/pdf,image/jpeg,image/png" required /></Field></div>
        {subject === 'bookings' && <label className="check-line"><input name="customer_visible" type="checkbox" />Share with this reservation’s customer</label>}
        <ErrorBox error={upload.error} />
        {upload.isSuccess && <p role="status" className="notice success">Document saved.</p>}
        <button className="button primary" disabled={upload.isPending}>Upload document</button>
      </form>}
    </div>}
  </details>
}
