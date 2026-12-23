import { ArrowUpRight, CloudOff, LockKeyhole, TriangleAlert } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import { ApiError } from './api'
import { useLocale } from './locale'
import { studio } from './photos'

type PageProblem = 'missing' | 'forbidden' | 'session' | 'offline' | 'outage' | 'server' | 'network'

const messages = {
  en: {
    missing: ['Page unavailable', 'The page may have moved or its address may have changed.'],
    forbidden: ['Access restricted', 'Your account does not have permission to open this page.'],
    session: ['Sign in again', 'Your session expired. Sign in to continue.'],
    offline: ['You’re offline', 'Reconnect to the internet and try again.'],
    outage: ['Temporarily unavailable', 'AutoSphere is temporarily unavailable. Try again in a moment.'],
    server: ['This page could not load', 'Try again or return to the marketplace.'],
    network: ['Connection interrupted', 'Check your connection and try loading the page again.'],
    retry: 'Try again', home: 'Back to AutoSphere', workspace: 'Back to overview', signIn: 'Sign in', reference: 'Support reference',
  },
  fr: {
    missing: ['Page indisponible', 'La page a peut-être été déplacée ou son adresse a changé.'],
    forbidden: ['Accès restreint', 'Votre compte ne permet pas d’ouvrir cette page.'],
    session: ['Reconnectez-vous', 'Votre session a expiré. Reconnectez-vous pour continuer.'],
    offline: ['Vous êtes hors ligne', 'Rétablissez votre connexion et réessayez.'],
    outage: ['Service temporairement indisponible', 'AutoSphere est temporairement indisponible. Réessayez dans un instant.'],
    server: ['Impossible de charger cette page', 'Réessayez ou revenez au catalogue.'],
    network: ['Connexion interrompue', 'Vérifiez votre connexion puis rechargez la page.'],
    retry: 'Réessayer', home: 'Retour à AutoSphere', workspace: 'Retour à la vue d’ensemble', signIn: 'Se connecter', reference: 'Référence d’assistance',
  },
  ar: {
    missing: ['الصفحة غير متاحة', 'ربما نُقلت الصفحة أو تغيّر عنوانها.'],
    forbidden: ['الوصول مقيد', 'لا يملك حسابك صلاحية فتح هذه الصفحة.'],
    session: ['سجّل الدخول مجددًا', 'انتهت جلستك. سجّل الدخول للمتابعة.'],
    offline: ['أنت غير متصل', 'اتصل بالإنترنت وحاول مجددًا.'],
    outage: ['الخدمة غير متاحة مؤقتًا', 'أوتوسفير غير متاحة مؤقتًا. حاول مجددًا بعد قليل.'],
    server: ['تعذر تحميل هذه الصفحة', 'حاول مجددًا أو ارجع إلى السوق.'],
    network: ['انقطع الاتصال', 'تحقق من الاتصال وأعد تحميل الصفحة.'],
    retry: 'حاول مجددًا', home: 'العودة إلى أوتوسفير', workspace: 'العودة إلى النظرة العامة', signIn: 'تسجيل الدخول', reference: 'مرجع الدعم',
  },
}

const exits = {
  en: [['Rent a car', '/rent'], ['Buy a car', '/buy'], ['Home', '/']], fr: [['Louer une voiture', '/rent'], ['Acheter une voiture', '/buy'], ['Accueil', '/']],
  ar: [['استئجار سيارة', '/rent'], ['شراء سيارة', '/buy'], ['الرئيسية', '/']],
} as const

/** Lost: a motorway sign with three ways back. */
function LostRoad({ title, description }: { title: string; description: string }) {
  const { locale } = useLocale()
  return <main className="lost-road">
    <div className="wrap"><section className="lost-sign" aria-label={title} style={{ marginInline: 'auto' }}>
      <b aria-hidden="true">{locale === 'en' ? 'EXIT 404' : locale === 'fr' ? 'SORTIE 404' : 'مخرج 404'}</b>
      <h1>{title}</h1><p>{description}</p>
      <nav className="lost-exits">{exits[locale].map(([label, to]) => <Link key={to} to={to}>{label}<ArrowUpRight size={28} aria-hidden="true" /></Link>)}</nav>
    </section></div>
    <span className="lost-posts" aria-hidden="true" />
    <div className="lost-ground" aria-hidden="true"><img src={studio('fiat-500-classic')} alt="" /></div>
  </main>
}

function classify(error: unknown): PageProblem {
  if (!(error instanceof ApiError)) return 'server'
  if (error.connection === 'offline') return 'offline'
  if (error.connection) return 'network'
  switch (error.status) {
    case 401: case 419: return 'session'
    case 403: return 'forbidden'
    case 404: return 'missing'
    case 503: return 'outage'
    default: return 'server'
  }
}

export function PageState({ error, problem, retry, workspace = false }: {
  error?: unknown; problem?: PageProblem; retry?: () => void; workspace?: boolean
}) {
  const location = useLocation()
  const copy = messages[useLocale().locale]
  const state = problem ?? classify(error)
  const [title, description] = copy[state]
  const Icon = state === 'offline' || state === 'network' ? CloudOff
    : state === 'session' || state === 'forbidden' ? LockKeyhole
    : TriangleAlert
  const Home = workspace ? 'section' : 'main'
  if (state === 'missing' && !workspace) return <LostRoad title={title} description={description} />
  const reference = error instanceof ApiError && state === 'server' ? error.requestId : undefined
  return <Home className={workspace ? 'workspace-state' : 'wrap page-standard'}>
    <div className="page-state" role={state === 'missing' ? 'region' : 'alert'} aria-label={title}>
      <Icon className="page-state-icon" size={28} aria-hidden />
      <h1>{title}</h1><p>{description}</p>
      <div className="row-actions">
        {state === 'session' && <Link className="button primary"
          to={'/sign-in?' + new URLSearchParams({ next: location.pathname + location.search })}>{copy.signIn}</Link>}
        {retry && state !== 'missing' && state !== 'forbidden' && state !== 'session' &&
          <button type="button" className="button primary" onClick={retry}>{copy.retry}</button>}
        <Link className="button outline" to={workspace && location.pathname.startsWith('/staff') ? '/staff' : '/'}>
          {workspace && location.pathname.startsWith('/staff') ? copy.workspace : copy.home}
        </Link>
      </div>
      {reference && <small className="muted">{copy.reference} · <bdi>{reference}</bdi></small>}
    </div>
  </Home>
}
