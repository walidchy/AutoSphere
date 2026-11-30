import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'

type Locale = 'en' | 'fr' | 'ar'
const copy = {
  en: { home: 'Home', offers: 'Offers', about: 'About', contact: 'Contact', guides: 'Guides', rent: 'Rent', buy: 'Buy', fleet: 'Explore fleet', locations: 'Locations', support: 'Support', account: 'Account', search: 'Find a vehicle', pickup: 'Pickup branch', dropoff: 'Return branch', sameBranch: 'Same as pickup', pickupDate: 'Pickup date', returnDate: 'Return date', category: 'Vehicle type', any: 'Any vehicle', allBranches: 'All locations', demo: 'Demo inventory', compare: 'Compare', saved: 'Favorites', featured: 'THE AUTOSPHERE COLLECTION', headline: 'The road is yours.', subtitle: 'Rent for the weekend or find your next car. Explore a carefully selected fleet across Morocco.' },
  fr: { home: 'Accueil', offers: 'Offres', about: 'À propos', contact: 'Contact', guides: 'Guides', rent: 'Louer', buy: 'Acheter', fleet: 'Explorer la flotte', locations: 'Agences', support: 'Assistance', account: 'Compte', search: 'Trouver un véhicule', pickup: 'Agence de départ', dropoff: 'Agence de retour', sameBranch: 'Même agence', pickupDate: 'Date de départ', returnDate: 'Date de retour', category: 'Type de véhicule', any: 'Tous les véhicules', allBranches: 'Toutes les agences', demo: 'Flotte de démonstration', compare: 'Comparer', saved: 'Favoris', featured: 'LA COLLECTION AUTOSPHERE', headline: 'La route est à vous.', subtitle: 'Louez pour le week-end ou trouvez votre prochaine voiture. Découvrez notre flotte au Maroc.' },
  ar: { home: 'الرئيسية', offers: 'العروض', about: 'من نحن', contact: 'اتصل بنا', guides: 'أدلة', rent: 'استئجار', buy: 'شراء', fleet: 'تصفح الأسطول', locations: 'الفروع', support: 'الدعم', account: 'الحساب', search: 'ابحث عن مركبة', pickup: 'فرع الاستلام', dropoff: 'فرع الإرجاع', sameBranch: 'نفس فرع الاستلام', pickupDate: 'تاريخ الاستلام', returnDate: 'تاريخ الإرجاع', category: 'نوع المركبة', any: 'جميع المركبات', allBranches: 'جميع الفروع', demo: 'أسطول تجريبي', compare: 'مقارنة', saved: 'المفضلة', featured: 'مجموعة أوتوسفير', headline: 'الطريق لك.', subtitle: 'استأجر لعطلة نهاية الأسبوع أو اعثر على سيارتك القادمة. اكتشف أسطولنا في المغرب.' },
}
type LocaleValue = { locale: Locale; setLocale: (value: Locale) => void; t: typeof copy.en }
const LocaleContext = createContext<LocaleValue>({ locale: 'en', setLocale: () => undefined, t: copy.en })

export function LocaleProvider({ children }: { children: ReactNode }) {
  const [locale, setLocale] = useState<Locale>(() => {
    const value = localStorage.getItem('autosphere.locale')
    return value === 'ar' || value === 'fr' ? value : 'en'
  })
  useEffect(() => {
    document.documentElement.lang = locale
    document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr'
    localStorage.setItem('autosphere.locale', locale)
  }, [locale])
  return <LocaleContext.Provider value={{ locale, setLocale, t: copy[locale] }}>{children}</LocaleContext.Provider>
}

export const useLocale = () => useContext(LocaleContext)
