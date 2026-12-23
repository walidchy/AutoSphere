import type { ReactNode } from 'react'
import { useSession } from './api'
import { PageState } from './PageState'

export function RoleGate({ access, children }: { access: string[]; children: ReactNode }) {
  const { data: user } = useSession()
  return user && access.includes(user.role) ? children : <PageState problem="forbidden" workspace />
}
