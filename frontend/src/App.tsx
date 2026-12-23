import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { GitCompareArrows, Globe, Heart, Menu, Moon, Sun, UserRound, X } from 'lucide-react'
import { Link, NavLink, Route, Routes, useLocation } from 'react-router-dom'
import { AccountHome, AccountShell, BookingsList, BookingView, CustomerSales } from './Account'
import { Catalog, Compare, Home, Saved } from './Marketplace'
import { RoleGate } from './RoleGate'
import { roles } from './roles'
import { useLocale } from './locale'
import { useShortlist } from './shortlist'
import { useMeta, useSession } from './api'
import { Loading } from './ui'
import { PageState } from './PageState'
import { RouteErrorBoundary } from './RouteErrorBoundary'
import { useCommerceCopy } from './commerceCopy'
import { Profile, SupportList, SupportView } from './Support'
import { EditorialPage, Guides } from './Content'
import { Logo } from './Logo'

const StaffShell = lazy(() => import('./Staff').then(module => ({ default: module.StaffShell })))
const StaffCalendar = lazy(() => import('./Staff').then(module => ({ default: module.StaffCalendar })))
const StaffSales = lazy(() => import('./Staff').then(module => ({ default: module.StaffSales })))
const StaffCustomers = lazy(() => import('./Staff').then(module => ({ default: module.StaffCustomers })))
const StaffContent = lazy(() => import('./StaffContent').then(module => ({ default: module.StaffContent })))
const StaffReviews = lazy(() => import('./StaffContent').then(module => ({ default: module.StaffReviews })))
const StaffDashboard = lazy(() => import('./StaffDashboard'))
const StaffFinance = lazy(() => import('./StaffFinance'))
const Inbox = lazy(() => import('./AccountInbox'))
const VehicleDetail = lazy(() => import('./VehicleDetail').then(module => ({ default: module.VehicleDetail })))
const StaffAudit = lazy(() => import('./StaffAudit'))
const StaffTransfers = lazy(() => import('./StaffTransfers'))
const StaffMaintenance = lazy(() => import('./StaffMaintenance'))
const StaffDeliveryZones = lazy(() => import('./StaffDeliveryZones'))
const StaffMedia = lazy(() => import('./StaffMedia'))
const Auth = lazy(() => import('./Auth').then(module => ({ default: module.Auth })))
const PasswordRecovery = lazy(() => import('./PasswordRecovery'))
const Offers = lazy(() => import('./Marketing').then(module => ({ default: module.Offers })))
const StaffPromotions = lazy(() => import('./Marketing').then(module => ({ default: module.StaffPromotions })))
const StaffExpenses = lazy(() => import('./Marketing').then(module => ({ default: module.StaffExpenses })))
const StaffFleet = lazy(() => import('./StaffForms').then(module => ({ default: module.StaffFleet })))
const StaffSettings = lazy(() => import('./StaffForms').then(module => ({ default: module.StaffSettings })))
const StaffSite = lazy(() => import('./StaffForms').then(module => ({ default: module.StaffSite })))
const NewStaffBooking = lazy(() => import('./StaffForms').then(module => ({ default: module.NewStaffBooking })))

function Brand() {
  return <Link to="/" className="brand" aria-label="AutoSphere home"><Logo /><strong>Auto<span>Sphere</span></strong></Link>
}

function Header() {
  const { locale, setLocale, t } = useLocale()
  const label = useCommerceCopy()
  const { data: user } = useSession()
  const { saved, compared } = useShortlist()
  const location = useLocation()
  const [menuEntry, setMenuEntry] = useState<string | null>(null)
  const menu = menuEntry === location.key
  const menuButton = useRef<HTMLButtonElement>(null)
  const [dark, setDark] = useState(() => localStorage.getItem('autosphere.theme') === 'dark')
  const account = user ? user.role === 'customer' ? '/account' : '/staff' : '/sign-in'
  useEffect(() => {
    document.documentElement.dataset.theme = dark ? 'dark' : 'light'
    localStorage.setItem('autosphere.theme', dark ? 'dark' : 'light')
  }, [dark])
  useEffect(() => {
    if (!menu) return
    const close = () => setMenuEntry(null)
    const desktop = window.matchMedia('(min-width: 1081px)')
    desktop.addEventListener('change', close)
    window.addEventListener('popstate', close)
    return () => {
      desktop.removeEventListener('change', close)
      window.removeEventListener('popstate', close)
    }
  }, [menu])
  const links = <><NavLink to="/" end>{t.home}</NavLink><NavLink to="/rent">{t.rent}</NavLink><NavLink to="/buy">{t.buy}</NavLink><NavLink to="/offers">{t.offers}</NavLink><Link to="/#locations">{t.locations}</Link><Link to="/pages/about">{t.about}</Link><Link to="/pages/contact">{t.contact}</Link></>
  return <header className="site-header" onKeyDown={event => {
    if (menu && event.key === 'Escape') {
      setMenuEntry(null)
      menuButton.current?.focus()
    }
  }} onClickCapture={event => {
    if (menu && event.target instanceof Element && event.target.closest('a')) setMenuEntry(null)
  }}>
    <div className="wrap top-line"><Brand />
      <nav className="desktop-nav" aria-label="Main navigation">{links}</nav>
      <div className="nav-actions">
        <label className="locale-picker"><Globe size={17} /><span className="sr-only">Language</span><select value={locale} aria-label="Language" onChange={event => setLocale(event.target.value as 'en' | 'fr' | 'ar')}>
          <option value="en">EN</option><option value="fr">FR</option><option value="ar">AR</option></select></label>
        <button className="icon-button theme-button" onClick={() => setDark(!dark)} aria-label={dark ? 'Use light theme' : 'Use dark theme'}>{dark ? <Sun size={18} /> : <Moon size={18} />}</button>
        <Link className="icon-button compare-link" to="/compare" aria-label={t.compare + (compared.length ? ' (' + compared.length + ')' : '')}><GitCompareArrows size={19} />{!!compared.length && <span className="nav-count">{compared.length}</span>}</Link>
        <Link className="icon-button favorites-link" to="/favorites" aria-label={t.saved + (saved.length ? ' (' + saved.length + ')' : '')}><Heart size={19} />{!!saved.length && <span className="nav-count">{saved.length}</span>}</Link>
        <Link className="button header-account" to={account} aria-label={t.account}><UserRound size={17} /><span>{t.account}</span></Link>
        <button ref={menuButton} className="icon-button menu-button" aria-label={label(menu ? 'closeNavigation' : 'openNavigation')} aria-controls="mobile-navigation" aria-expanded={menu} onClick={() => setMenuEntry(menu ? null : location.key)}>{menu ? <X /> : <Menu />}</button>
      </div>
    </div>
    <nav id="mobile-navigation" className="mobile-nav wrap" hidden={!menu} aria-label={label('mobileNavigation')}>{links}<Link to="/compare">{t.compare}</Link><Link to="/favorites">{t.saved}</Link></nav>
  </header>
}

function Footer() {
  const { t } = useLocale()
  const { data: meta } = useMeta()
  return <footer className="site-footer"><span className="lightbar" /><div className="wrap">
    <div className="footer-top"><div><Brand /><p>Vehicle rental and sales across Morocco.</p></div>
      <nav aria-label="Footer"><Link to="/rent">{t.rent}</Link><Link to="/buy">{t.buy}</Link><Link to="/guides">{t.guides}</Link><Link to="/#locations">{t.locations}</Link><Link to="/#support">{t.support}</Link></nav>
      <div className="footer-branches">{meta?.branches.map(branch => <Link to={'/rent?branch=' + branch.id} key={branch.id}>{branch.city}</Link>)}</div>
    </div><div className="footer-bottom"><span>© {new Date().getFullYear()} AutoSphere</span>{meta?.demo && <span>{t.demo} · Business and customer records are fictional.</span>}</div>
  </div></footer>
}

/** The opening screen leaves once the first page and its lettering are ready. */
function useIgnition() {
  useEffect(() => {
    const screen = document.getElementById('ignition')
    if (!screen) return
    let alive = true
    const leave = () => { if (alive) screen.classList.add('done') }
    void Promise.race([document.fonts.ready, new Promise(resolve => setTimeout(resolve, 1500))]).then(() => setTimeout(leave, 250))
    return () => { alive = false }
  }, [])
}

function ScrollOnRoute() {
  const { pathname, hash } = useLocation()
  useEffect(() => {
    if (!hash) { window.scrollTo(0, 0); return }
    requestAnimationFrame(() => document.getElementById(hash.slice(1))?.scrollIntoView())
  }, [pathname, hash])
  return null
}

export function App() {
  useIgnition()
  return <><a className="skip-link" href="#main-content">Skip to content</a><Header /><ScrollOnRoute />
    <div id="main-content" tabIndex={-1}><RouteErrorBoundary><Suspense fallback={<main className="wrap page-standard"><Loading /></main>}><Routes>
      <Route index element={<main><Home /></main>} />
      <Route path="rent" element={<Catalog key="rent" mode="rent" />} /><Route path="buy" element={<Catalog key="buy" mode="buy" />} />
      <Route path="offers" element={<Offers />} />
      <Route path="guides" element={<Guides />} /><Route path="guides/:slug" element={<EditorialPage kind="guide" />} />
      <Route path="pages/:slug" element={<EditorialPage kind="page" />} />
      <Route path="vehicle/:slug" element={<VehicleDetail />} /><Route path="favorites" element={<Saved />} /><Route path="compare" element={<Compare />} />
      <Route path="sign-in" element={<Auth key="sign-in" />} /><Route path="register" element={<Auth create key="register" />} />
      <Route path="forgot-password" element={<PasswordRecovery key="forgot" />} /><Route path="reset-password" element={<PasswordRecovery reset key="reset" />} />
      <Route path="account" element={<AccountShell />}><Route index element={<AccountHome />} />
        <Route path="bookings" element={<BookingsList />} /><Route path="bookings/:id" element={<BookingView />} />
        <Route path="sales" element={<CustomerSales />} /><Route path="support" element={<SupportList />} />
        <Route path="support/:id" element={<SupportView />} /><Route path="profile" element={<Profile />} />
        <Route path="notifications" element={<Inbox />} />
      </Route>
      <Route path="staff" element={<StaffShell />}><Route index element={<StaffDashboard />} />
        <Route path="fleet" element={<RoleGate access={roles.fleet}><StaffFleet /></RoleGate>} />
        <Route path="bookings" element={<RoleGate access={roles.booking}><BookingsList staff /></RoleGate>} />
        <Route path="bookings/new" element={<RoleGate access={roles.rental}><NewStaffBooking /></RoleGate>} />
        <Route path="bookings/:id" element={<RoleGate access={roles.booking}><BookingView staff /></RoleGate>} />
        <Route path="calendar" element={<RoleGate access={roles.calendar}><StaffCalendar /></RoleGate>} />
        <Route path="transfers" element={<RoleGate access={roles.fleet}><StaffTransfers /></RoleGate>} />
        <Route path="maintenance" element={<RoleGate access={roles.fleet}><StaffMaintenance /></RoleGate>} />
        <Route path="notifications" element={<RoleGate access={roles.fleet}><Inbox staff /></RoleGate>} />
        <Route path="delivery-zones" element={<RoleGate access={roles.owner}><StaffDeliveryZones /></RoleGate>} />
        <Route path="media" element={<RoleGate access={roles.media}><StaffMedia /></RoleGate>} />
        <Route path="sales" element={<RoleGate access={roles.sales}><StaffSales /></RoleGate>} />
        <Route path="customers" element={<RoleGate access={roles.customers}><StaffCustomers /></RoleGate>} />
        <Route path="support" element={<RoleGate access={roles.support}><SupportList staff /></RoleGate>} />
        <Route path="support/:id" element={<RoleGate access={roles.support}><SupportView staff /></RoleGate>} />
        <Route path="finance" element={<RoleGate access={roles.finance}><StaffFinance /></RoleGate>} />
        <Route path="expenses" element={<RoleGate access={roles.expenses}><StaffExpenses /></RoleGate>} />
        <Route path="promotions" element={<RoleGate access={roles.owner}><StaffPromotions /></RoleGate>} />
        <Route path="site" element={<RoleGate access={roles.site}><StaffSite /></RoleGate>} />
        <Route path="content" element={<RoleGate access={roles.site}><StaffContent /></RoleGate>} />
        <Route path="reviews" element={<RoleGate access={[...roles.site, 'branch_manager']}><StaffReviews /></RoleGate>} />
        <Route path="settings" element={<RoleGate access={roles.owner}><StaffSettings /></RoleGate>} />
        <Route path="audit" element={<RoleGate access={roles.owner}><StaffAudit /></RoleGate>} />
      </Route>
      <Route path="*" element={<PageState problem="missing" />} />
    </Routes></Suspense></RouteErrorBoundary></div><Footer />
  </>
}
