type Entry = { name?: string | number; value?: number | string; color?: string; dataKey?: unknown }

/** The tooltip of every chart: what is under the pointer, in the site's own ink. */
export function ChartTip({ active, payload, label, title = String, format = String }: {
  active?: boolean; payload?: readonly Entry[]; label?: string | number
  title?: (label: string | number) => string; format?: (value: number) => string
}) {
  if (!active || !payload?.length) return null
  return <div className="chart-tip"><p>{title(label ?? '')}</p><ul>{payload.map(entry =>
    <li key={String(entry.dataKey ?? entry.name)} style={{ '--tone': entry.color } as React.CSSProperties}>{entry.name}<b>{format(Number(entry.value))}</b></li>)}</ul></div>
}
