import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useLocale } from './locale'
import { fleetPhoto, vehicleName } from './photos'
import type { Meta, Vehicle } from './types'
import { money } from './ui'

const copy = {
  en: { day: 'per day', see: 'See this car', show: 'Show' },
  fr: { day: 'par jour', see: 'Voir cette voiture', show: 'Afficher' },
  ar: { day: 'في اليوم', see: 'عرض هذه السيارة', show: 'عرض' },
}

/** The car on the stage of the home page. Another one drives in when it is picked. */
export function Showroom({ vehicles, meta }: { vehicles: Vehicle[]; meta?: Meta }) {
  const { locale } = useLocale()
  const label = copy[locale]
  const [picked, setPicked] = useState(0)
  const cars = vehicles.filter(vehicle => fleetPhoto(vehicle.image))
  const car = cars[Math.min(picked, cars.length - 1)]
  const photo = car && fleetPhoto(car.image)
  if (!car || !photo) return <div className="showroom"><div className="showroom-stage"><span className="lightbar" /></div></div>
  return <div className="showroom">
    <Link className="showroom-stage" key={car.id} to={'/vehicle/' + car.slug} aria-label={label.see + ': ' + vehicleName(car)}>
      <span className="showroom-name" aria-hidden="true">{car.model}</span>
      <span className="lightbar" />
      <img className="reflection" src={photo.large} alt="" />
      <img src={photo.large} alt={vehicleName(car)} fetchPriority="high" />
    </Link>
    <div className="showroom-card">
      <p><strong><bdi>{vehicleName(car)}</bdi></strong>
        <small>{car.daily_rate ? <><b>{money(car.daily_rate, meta?.currency, locale)}</b> {label.day}</> : car.sale_price && <b>{money(car.sale_price, meta?.currency, locale)}</b>}
          {' · '}{meta?.branches.find(branch => branch.id === car.branch_id)?.city}</small></p>
      <div className="showroom-picks">{cars.map((item, index) => <button key={item.id} type="button" aria-pressed={index === picked} aria-label={label.show + ' ' + vehicleName(item)}
        onClick={() => setPicked(index)}><img src={fleetPhoto(item.image)?.small} alt="" loading="lazy" /></button>)}</div>
    </div>
  </div>
}
