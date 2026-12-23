const START = 150, SWEEP = 240, RADIUS = 122
const point = (angle: number, radius: number) => {
  const a = angle * Math.PI / 180
  return [150 + Math.cos(a) * radius, 150 + Math.sin(a) * radius].map(value => value.toFixed(2)).join(' ')
}
const arc = 'M' + point(START, RADIUS) + ' A' + RADIUS + ' ' + RADIUS + ' 0 1 1 ' + point(START + SWEEP, RADIUS)
const length = RADIUS * SWEEP * Math.PI / 180

/** A dial from an instrument panel: a share from 0 to 1, with its needle and its figure. */
export function Dial({ value, label, locale }: { value: number; label: string; locale: string }) {
  const share = Math.min(1, Math.max(0, value))
  const text = new Intl.NumberFormat(locale, { style: 'percent', maximumFractionDigits: 0 }).format(share)
  return <div className="dial" role="img" aria-label={text + ' ' + label}>
    <svg viewBox="0 0 300 236" aria-hidden="true">
      <path d={arc} fill="none" stroke="#ffffff14" strokeWidth="15" />
      <path className="sweep" d={arc} fill="none" stroke="var(--brand)" strokeWidth="15" strokeDasharray={length} strokeDashoffset={length * (1 - share)} style={{ filter: 'drop-shadow(0 0 9px var(--brand))' }} />
      {Array.from({ length: 41 }, (_, index) => {
        const angle = START + SWEEP * index / 40, major = index % 8 === 0
        return <path key={index} d={'M' + point(angle, 106) + ' L' + point(angle, major ? 90 : 99)} stroke={major ? '#e8ecf0' : '#7d8794'} strokeWidth={major ? 3 : 1.5} />
      })}
      {[0, 20, 40, 60, 80, 100].map(mark => {
        const [x, y] = point(START + SWEEP * mark / 100, 74).split(' ')
        return <text key={mark} x={x} y={y} textAnchor="middle" dominantBaseline="central" fill="#c7ced6" style={{ font: '600 17px var(--display)' }}>{mark}</text>
      })}
      <g className="needle" style={{ transform: 'rotate(' + (START + SWEEP * share) + 'deg)' }}><path d="M138 146.500 L250 149.200 V150.800 L138 153.500 Z" fill="#ff7a56" /></g>
      <circle cx="150" cy="150" r="13" fill="#2b323b" stroke="#59636f" strokeWidth="2" />
    </svg>
    <p aria-hidden="true"><strong>{text}</strong>{label}</p>
  </div>
}
