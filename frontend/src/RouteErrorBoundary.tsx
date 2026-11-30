import { Component, type ReactNode } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { AlertCircle } from 'lucide-react'
import { useLocale } from './locale'

const messages = {
  en: ['This page could not load', 'Refresh the page or return to the marketplace.', 'Refresh page', 'Go to homepage'],
  fr: ['Impossible de charger cette page', 'Actualisez la page ou revenez au catalogue.', 'Actualiser', 'Retour à l’accueil'],
  ar: ['تعذر تحميل هذه الصفحة', 'حدّث الصفحة أو ارجع إلى السوق.', 'تحديث الصفحة', 'العودة إلى الرئيسية'],
}

function Failure() {
  const { locale } = useLocale()
  const [title, text, refresh, home] = messages[locale]
  return <main className="wrap page-standard"><div className="empty">
    <AlertCircle size={32} /><h1>{title}</h1><p>{text}</p>
    <div className="row-actions"><button className="button primary" onClick={() => window.location.reload()}>{refresh}</button>
      <Link className="button outline" to="/">{home}</Link></div>
  </div></main>
}

class Boundary extends Component<{ children: ReactNode; pathname: string }, { failed: boolean }> {
  state = { failed: false }
  static getDerivedStateFromError() {
    return { failed: true }
  }
  componentDidUpdate(previous: { pathname: string }) {
    if (previous.pathname !== this.props.pathname && this.state.failed) this.setState({ failed: false })
  }
  render() {
    return this.state.failed ? <Failure /> : this.props.children
  }
}

export function RouteErrorBoundary({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  return <Boundary pathname={pathname}>{children}</Boundary>
}
