import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { api, useSession } from './api'
import type { Vehicle } from './types'

export function readVehicles(key: string): Vehicle[] {
  try {
    return JSON.parse(localStorage.getItem(key) || '[]')
  } catch {
    return []
  }
}

type Shortlist = { saved: Vehicle[]; compared: Vehicle[]; toggleSaved: (vehicle: Vehicle) => Promise<void>; toggleCompared: (vehicle: Vehicle) => void }
const Context = createContext<Shortlist>({ saved: [], compared: [], toggleSaved: async () => undefined, toggleCompared: () => undefined })

export function ShortlistProvider({ children }: { children: ReactNode }) {
  const client = useQueryClient()
  const { data: user } = useSession()
  const identity = user?.id
  const [guest, setGuest] = useState(() => readVehicles('autosphere.saved'))
  const [remote, setRemote] = useState<{ userId: number; items: Vehicle[] }>()
  const [compared, setCompared] = useState(() => readVehicles('autosphere.compared'))
  useEffect(() => {
    if (!identity) return
    let disposed = false
    const pending = readVehicles('autosphere.saved')
    const sync = async () => {
      const imported = await Promise.allSettled(pending.map(vehicle => api('/customer/favorites/' + vehicle.id, { method: 'PUT' })))
      const fresh = await api<Vehicle[]>('/customer/favorites')
      if (disposed) return
      setRemote({ userId: identity, items: fresh })
      if (imported.every(result => result.status === 'fulfilled')) {
        localStorage.removeItem('autosphere.saved')
        setGuest([])
      }
    }
    void sync().catch(() => { if (!disposed) void client.invalidateQueries({ queryKey: ['session'] }) })
    return () => { disposed = true }
  }, [client, identity])
  const saved = identity ? (remote?.userId === identity ? remote.items : []) : guest
  async function toggleSaved(vehicle: Vehicle) {
    const present = saved.some(item => item.id === vehicle.id)
    const updated = (items: Vehicle[]) => present ? items.filter(item => item.id !== vehicle.id) : [vehicle, ...items.filter(item => item.id !== vehicle.id)]
    if (identity) {
      await api('/customer/favorites/' + vehicle.id, { method: present ? 'DELETE' : 'PUT' })
      setRemote(previous => ({ userId: identity, items: updated(previous?.userId === identity ? previous.items : []) }))
      return
    }
    setGuest(previous => {
      const next = updated(previous)
      localStorage.setItem('autosphere.saved', JSON.stringify(next))
      return next
    })
  }
  function toggleCompared(vehicle: Vehicle) {
    setCompared(previous => {
      const next = previous.some(item => item.id === vehicle.id) ? previous.filter(item => item.id !== vehicle.id) : [...previous, vehicle].slice(-3)
      localStorage.setItem('autosphere.compared', JSON.stringify(next))
      return next
    })
  }
  return <Context.Provider value={{ saved, compared, toggleSaved, toggleCompared }}>{children}</Context.Provider>
}

export const useShortlist = () => useContext(Context)
