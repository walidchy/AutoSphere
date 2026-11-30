import { useEffect, useRef, useState, type KeyboardEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Search, X } from 'lucide-react'
import { Dialog } from 'radix-ui'
import { useLocation, useNavigate } from 'react-router-dom'
import { api } from './api'
import { useLocale } from './locale'
import { ErrorBox, Loading } from './ui'

const labels = {
  en: {
    title: 'Search workspace', search: 'Search records', description: 'Find a record or go to a workspace page.',
    recent: 'Recent pages', shortcuts: 'Shortcuts', empty: 'No matching records.', prompt: 'Type at least two characters to search records.',
    vehicles: 'Vehicles', reservations: 'Reservations', invoices: 'Invoices', payments: 'Payments', contracts: 'Contracts',
    customers: 'Customers', sales: 'Sales inquiries', maintenance: 'Maintenance', support: 'Support tickets', employees: 'Employees',
    close: 'Close search', addVehicle: 'Create a vehicle', addReservation: 'Create a reservation',
  },
  fr: {
    title: 'Rechercher dans l’espace', search: 'Rechercher un dossier', description: 'Retrouvez un dossier ou ouvrez une page de gestion.',
    recent: 'Pages récentes', shortcuts: 'Raccourcis', empty: 'Aucun dossier correspondant.', prompt: 'Saisissez au moins deux caractères.',
    vehicles: 'Véhicules', reservations: 'Réservations', invoices: 'Factures', payments: 'Paiements', contracts: 'Contrats',
    customers: 'Clients', sales: 'Demandes d’achat', maintenance: 'Entretien', support: 'Demandes d’assistance', employees: 'Employés',
    close: 'Fermer la recherche', addVehicle: 'Créer un véhicule', addReservation: 'Créer une réservation',
  },
  ar: {
    title: 'البحث في مساحة العمل', search: 'ابحث في السجلات', description: 'اعثر على سجل أو انتقل إلى صفحة في مساحة العمل.',
    recent: 'الصفحات الأخيرة', shortcuts: 'اختصارات', empty: 'لا توجد سجلات مطابقة.', prompt: 'أدخل حرفين على الأقل للبحث.',
    vehicles: 'المركبات', reservations: 'الحجوزات', invoices: 'الفواتير', payments: 'الدفعات', contracts: 'العقود',
    customers: 'العملاء', sales: 'طلبات الشراء', maintenance: 'الصيانة', support: 'طلبات الدعم', employees: 'الموظفون',
    close: 'إغلاق البحث', addVehicle: 'إضافة مركبة', addReservation: 'إنشاء حجز',
  },
}

type Shortcut = { label: string; path: string }
type GroupKind = 'vehicles' | 'reservations' | 'invoices' | 'payments' | 'contracts' | 'customers' | 'sales' | 'maintenance' | 'support' | 'employees' | 'recent' | 'shortcuts'
type Group = { kind: GroupKind; items: Shortcut[] }
const optionId = (kind: GroupKind, index: number) => 'staff-search-' + kind + '-' + index

export function StaffSearch({ pages, fleet, rental }: { pages: Shortcut[]; fleet: boolean; rental: boolean }) {
  const { locale } = useLocale()
  const copy = labels[locale]
  const location = useLocation()
  const navigate = useNavigate()
  const searchInput = useRef<HTMLInputElement>(null)
  const [open, setOpen] = useState(false)
  const [input, setInput] = useState('')
  const [query, setQuery] = useState('')
  const [selected, setSelected] = useState('')
  const [recent, setRecent] = useState<Shortcut[]>([])
  const current = pages.find(page => page.path === location.pathname)
    || pages.find(page => page.path !== '/staff' && location.pathname.startsWith(page.path + '/'))
  const path = current?.path
  const title = current?.label
  const term = input.trim()

  useEffect(() => {
    if (!path || !title) return
    const timer = window.setTimeout(() => setRecent(list => [
      { path, label: title }, ...list.filter(item => item.path !== path),
    ].slice(0, 4)), 0)
    return () => window.clearTimeout(timer)
  }, [path, title])

  useEffect(() => {
    function shortcut(event: globalThis.KeyboardEvent) {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault()
        setOpen(true)
      }
    }
    window.addEventListener('keydown', shortcut)
    return () => window.removeEventListener('keydown', shortcut)
  }, [])

  useEffect(() => {
    const timer = window.setTimeout(() => setQuery(term), 250)
    return () => window.clearTimeout(timer)
  }, [term])

  const results = useQuery({
    queryKey: ['staff', 'search', query], enabled: open && term === query && query.length >= 2,
    queryFn: () => api<Group[]>('/staff/search?' + new URLSearchParams({ q: query })),
    staleTime: 0, gcTime: 0, retry: false,
  })
  const quick = [
    ...(fleet ? [{ label: copy.addVehicle, path: '/staff/fleet?create=1' }] : []),
    ...(rental ? [{ label: copy.addReservation, path: '/staff/bookings/new' }] : []),
    ...pages,
  ]
  const groups: Group[] = input.trim() === '' ? [
    ...(recent.length ? [{ kind: 'recent' as const, items: recent }] : []), { kind: 'shortcuts', items: quick },
  ] : (query === term && term.length >= 2 ? results.data || [] : [])
  const options = groups.flatMap(group => group.items.map((item, index) => ({ ...item, key: optionId(group.kind, index) })))
  const active = options.findIndex(item => item.key === selected)

  function updateOpen(next: boolean) {
    setOpen(next)
    if (!next) { setInput(''); setQuery(''); setSelected('') }
  }
  function choose(destination: string) {
    updateOpen(false)
    navigate(destination)
  }
  function keys(event: KeyboardEvent<HTMLInputElement>) {
    if (!options.length) return
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault()
      const next = event.key === 'ArrowDown' ? (active + 1) % options.length
        : (active <= 0 ? options.length - 1 : active - 1)
      setSelected(options[next].key)
      document.getElementById(options[next].key)?.scrollIntoView({ block: 'nearest' })
    }
    if (event.key === 'Enter' && active >= 0) {
      event.preventDefault()
      choose(options[active].path)
    }
  }
  const loading = term.length >= 2 && (term !== query || results.isFetching)
  return <Dialog.Root open={open} onOpenChange={updateOpen}>
    <Dialog.Trigger asChild><button type="button" className="button outline staff-search-trigger">
      <Search size={16} />{copy.title}<kbd>Ctrl K</kbd>
    </button></Dialog.Trigger>
    <Dialog.Portal>
      <Dialog.Overlay className="dialog-overlay" />
      <Dialog.Content className="staff-search-dialog surface" onOpenAutoFocus={event => {
        event.preventDefault()
        searchInput.current?.focus()
      }}>
        <div className="section-head">
          <Dialog.Title className="staff-search-title">{copy.title}</Dialog.Title>
          <Dialog.Close asChild><button type="button" className="icon-button" aria-label={copy.close}><X size={20} /></button></Dialog.Close>
        </div>
        <Dialog.Description className="sr-only">{copy.description}</Dialog.Description>
        <input ref={searchInput} role="combobox" aria-label={copy.search} aria-autocomplete="list" aria-expanded="true"
          aria-controls="staff-search-results" aria-activedescendant={active >= 0 ? options[active].key : undefined}
          placeholder={copy.search} autoComplete="off" maxLength={80} value={input}
          onKeyDown={keys} onChange={event => { setInput(event.target.value); setSelected('') }} />
        {loading && <Loading />}
        {!loading && term.length >= 2 && <ErrorBox error={results.error} />}
        {term.length === 1 && <p className="muted">{copy.prompt}</p>}
        {!loading && term.length >= 2 && results.isSuccess && !groups.length && <p className="empty">{copy.empty}</p>}
        <div role="listbox" id="staff-search-results" aria-label={copy.search} className="staff-search-results">
          {groups.map(group => <div role="group" aria-label={copy[group.kind]} key={group.kind} className="staff-search-group">
            <strong aria-hidden="true">{copy[group.kind]}</strong>
            {group.items.map((item, index) => {
              const key = optionId(group.kind, index)
              return <button role="option" type="button" id={key} tabIndex={-1} aria-selected={key === selected}
                onMouseEnter={() => setSelected(key)} onClick={() => choose(item.path)} key={key}>{item.label}</button>
            })}
          </div>)}
        </div>
      </Dialog.Content>
    </Dialog.Portal>
  </Dialog.Root>
}
