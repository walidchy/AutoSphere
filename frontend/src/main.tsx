import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { BrowserRouter } from 'react-router-dom'
import { App } from './App'
import { LocaleProvider } from './locale'
import { ShortlistProvider } from './shortlist'
import { ToastProvider } from './Toast'
import './styles/base.css'
import './styles/site.css'
import './styles/workspace.css'

const query = new QueryClient({ defaultOptions: { queries: { retry: false, refetchOnWindowFocus: false } } })
createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={query}>
      <BrowserRouter>
        <LocaleProvider>
          <ShortlistProvider><ToastProvider><App /></ToastProvider></ShortlistProvider>
        </LocaleProvider>
      </BrowserRouter>
    </QueryClientProvider>
  </StrictMode>,
)
