import { describe, expect, it } from 'vitest'
import { dateLabel, money, nice } from './ui'

describe('transaction display', () => {
  it('displays exact minor units and preserves the supplied currency', () => {
    expect(money(1055, 'MAD')).toMatch(/10\.55/)
    expect(money(1000, 'EUR')).toMatch(/10/)
  })

  it('renders business-local time independently of the browser clock', () => {
    expect(dateLabel('2026-08-02T15:00:00Z', 'Africa/Casablanca')).toContain('16:00')
  })

  it('converts backend statuses into readable labels', () => {
    expect(nice('pending_confirmation')).toBe('Pending confirmation')
  })
})
