import { Component, type ReactNode } from 'react'
import { useLocation } from 'react-router-dom'
import { PageState } from './PageState'

class Boundary extends Component<{ children: ReactNode; pathname: string }, { failed: boolean }> {
  state = { failed: false }
  static getDerivedStateFromError() {
    return { failed: true }
  }
  componentDidUpdate(previous: { pathname: string }) {
    if (previous.pathname !== this.props.pathname && this.state.failed) this.setState({ failed: false })
  }
  render() {
    return this.state.failed ? <PageState problem="server" retry={() => window.location.reload()} /> : this.props.children
  }
}

export function RouteErrorBoundary({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  return <Boundary pathname={pathname}>{children}</Boundary>
}
