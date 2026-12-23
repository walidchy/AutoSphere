import type { Vehicle } from './types'

const STUDIO = '/images/fleet/'

/** The demonstration fleet has a studio picture and a photo of the same car on the road. */
export function fleetPhoto(image: string | null | undefined) {
  if (!image?.startsWith(STUDIO)) return null
  return { small: image.replace(/\.webp$/, '-sm.webp'), large: image, road: image.replace(STUDIO, '/images/road/') }
}

export const studio = (slug: string) => STUDIO + slug + '-sm.webp'

/** The picture that stands for a type of vehicle. */
export const typePhotos: Record<string, string> = {
  sports: 'porsche-cayman-s', suv: 'jeep-wrangler', luxury: 'mercedes-benz-g-63', electric: 'tesla-model-3', sedan: 'mercedes-benz-c-class',
  hybrid: 'toyota-corolla', compact: 'fiat-500-classic', economy: 'dacia-jogger', vans: 'volkswagen-t2-camper', utility: 'mercedes-benz-sprinter',
  motorcycles: 'triumph-speed-400', scooters: 'vespa-lx-125', bicycles: 'city-bicycle',
}

export const vehicleName = (vehicle: Pick<Vehicle, 'brand' | 'model'>) => vehicle.brand + ' ' + vehicle.model
