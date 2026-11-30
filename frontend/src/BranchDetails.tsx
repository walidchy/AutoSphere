import { useState } from 'react'
import { useLocale } from './locale'
import { branchDays, type Branch } from './types'
import { Field } from './ui'

const labels = {
  en: {
    phone: 'Branch phone', email: 'Branch email', pickup: 'Pickup instructions', return: 'Return instructions',
    weekly: 'Set weekly opening hours', hours: 'Opening hours', closedDates: 'Holiday closures (YYYY-MM-DD, one per line)',
    closed: 'Closed', opens: 'Opening', closes: 'Closing', days: ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
  },
  fr: {
    phone: 'Téléphone de l’agence', email: 'Courriel de l’agence', pickup: 'Instructions de départ', return: 'Instructions de retour',
    weekly: 'Définir les horaires hebdomadaires', hours: 'Horaires d’ouverture', closedDates: 'Jours de fermeture (AAAA-MM-JJ, un par ligne)',
    closed: 'Fermé', opens: 'Ouverture', closes: 'Fermeture', days: ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'],
  },
  ar: {
    phone: 'هاتف الفرع', email: 'البريد الإلكتروني للفرع', pickup: 'تعليمات الاستلام', return: 'تعليمات الإرجاع',
    weekly: 'تحديد ساعات العمل الأسبوعية', hours: 'ساعات العمل', closedDates: 'أيام العطلة (YYYY-MM-DD، يوم في كل سطر)',
    closed: 'مغلق', opens: 'الفتح', closes: 'الإغلاق', days: ['الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد'],
  },
}

export function BranchServiceDetails({ branch }: { branch: Branch }) {
  const { locale } = useLocale()
  const copy = labels[locale]
  return <>
    {(branch.phone || branch.email) && <div className="row-actions">
      {branch.phone && <a className="text-button" href={'tel:' + branch.phone.replace(/[^+0-9]/g, '')} dir="ltr">{branch.phone}</a>}
      {branch.email && <a className="text-button" href={'mailto:' + branch.email} dir="ltr">{branch.email}</a>}
    </div>}
    {branch.pickup_instructions && <div className="branch-instructions"><strong>{copy.pickup}</strong><p>{branch.pickup_instructions}</p></div>}
    {branch.return_instructions && <div className="branch-instructions"><strong>{copy.return}</strong><p>{branch.return_instructions}</p></div>}
    {(branch.opening_hours || !!branch.closed_dates?.length) && <details>
      <summary>{copy.hours}</summary>
      {branch.opening_hours && <dl className="quote-summary branch-hours">
        {branchDays.map((day, index) => {
          const hours = branch.opening_hours?.[day]
          return <div key={day}><dt>{copy.days[index]}</dt><dd dir={hours ? 'ltr' : undefined}>{hours ? hours.opens + ' – ' + hours.closes : copy.closed}</dd></div>
        })}
      </dl>}
      {!!branch.closed_dates?.length && <ul className="busy-list">
        {branch.closed_dates.map(value => <li key={value}>{copy.closed} · <bdi>{value}</bdi></li>)}
      </ul>}
    </details>}
  </>
}

export function BranchServiceFields({ branch }: { branch?: Branch }) {
  const { locale } = useLocale()
  const copy = labels[locale]
  const [weekly, setWeekly] = useState(!!branch?.opening_hours)
  return <>
    <div className="form-grid">
      <Field label={copy.phone}><input type="tel" name="phone" defaultValue={branch?.phone || ''} maxLength={40} /></Field>
      <Field label={copy.email}><input type="email" name="email" defaultValue={branch?.email || ''} maxLength={254} /></Field>
    </div>
    <Field label={copy.pickup}><textarea name="pickup_instructions" maxLength={1200} defaultValue={branch?.pickup_instructions || ''} /></Field>
    <Field label={copy.return}><textarea name="return_instructions" maxLength={1200} defaultValue={branch?.return_instructions || ''} /></Field>
    <label className="check-line"><input type="checkbox" name="weekly" checked={weekly} onChange={event => setWeekly(event.target.checked)} />{copy.weekly}</label>
    {weekly && <fieldset className="branch-schedule stack">
      <legend>{copy.hours}</legend>
      {branchDays.map((day, index) => <div className="form-grid" key={day}>
        <Field label={copy.days[index] + ' · ' + copy.opens}><input name={day + '_opens'} type="time" defaultValue={branch?.opening_hours?.[day]?.opens} /></Field>
        <Field label={copy.days[index] + ' · ' + copy.closes}><input name={day + '_closes'} type="time" defaultValue={branch?.opening_hours?.[day]?.closes} /></Field>
      </div>)}
    </fieldset>}
    <Field label={copy.closedDates}><textarea name="closed_dates" maxLength={4300} defaultValue={branch?.closed_dates?.join('\n') ?? ''} dir="ltr" /></Field>
  </>
}

export function branchServiceValues(form: FormData) {
  const value = (key: string) => String(form.get(key) ?? '').trim()
  const hours = form.has('weekly') ? Object.fromEntries(branchDays.map(day => {
    const opens = value(day + '_opens')
    const closes = value(day + '_closes')
    return [day, opens || closes ? { opens, closes } : null]
  })) : null
  return {
    phone: value('phone') || null, email: value('email') || null,
    pickup_instructions: value('pickup_instructions') || null, return_instructions: value('return_instructions') || null,
    opening_hours: hours, closed_dates: value('closed_dates').split(/\r?\n/).map(line => line.trim()).filter(Boolean),
  }
}
