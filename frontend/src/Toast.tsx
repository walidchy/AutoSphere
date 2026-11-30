import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import { CheckCircle, X } from 'lucide-react'

const ToastContext = createContext<(text: string) => void>(() => undefined)

export function ToastProvider({ children }: { children: ReactNode }) {
  const [notice, setNotice] = useState<{ text: string }>()
  useEffect(() => {
    if (!notice) return
    const timer = window.setTimeout(() => setNotice(undefined), 4200)
    return () => window.clearTimeout(timer)
  }, [notice])

  return <ToastContext.Provider value={text => setNotice({ text })}>
    {children}
    <div className="toast-region" aria-live="polite">
      {notice && <div className="toast"><CheckCircle size={20} /><span>{notice.text}</span>
        <button className="icon-button" aria-label="Dismiss notification" onClick={() => setNotice(undefined)}><X size={16} /></button></div>}
    </div>
  </ToastContext.Provider>
}

export const useToast = () => useContext(ToastContext)
