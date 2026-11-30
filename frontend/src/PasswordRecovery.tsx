import { useMutation } from '@tanstack/react-query'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { api } from './api'
import { useLocale } from './locale'
import { ErrorBox, Field } from './ui'

const text = {
  en: ['Recover your account', 'Reset password', 'Email address', 'Send recovery link', 'If the email is registered, you’ll receive a link to reset your password.', 'New password', 'Confirm new password', 'Save password', 'Return to sign in', 'Open the link from your recovery email.'],
  fr: ['Récupérer votre compte', 'Réinitialiser le mot de passe', 'Adresse e-mail', 'Envoyer le lien', 'Si cette adresse est enregistrée, vous recevrez un lien de réinitialisation.', 'Nouveau mot de passe', 'Confirmer le nouveau mot de passe', 'Enregistrer le mot de passe', 'Revenir à la connexion', 'Ouvrez le lien reçu par e-mail.'],
  ar: ['استعادة حسابك', 'إعادة تعيين كلمة المرور', 'البريد الإلكتروني', 'إرسال رابط الاستعادة', 'إذا كان البريد مسجلاً، فستتلقى رابطاً لإعادة تعيين كلمة المرور.', 'كلمة المرور الجديدة', 'تأكيد كلمة المرور الجديدة', 'حفظ كلمة المرور', 'الرجوع إلى تسجيل الدخول', 'افتح الرابط الموجود في رسالة الاستعادة.'],
}

export default function PasswordRecovery({ reset = false }: { reset?: boolean }) {
  const { locale } = useLocale()
  const [recover, newPassword, email, send, sent, password, confirm, save, back, tokenMissing] = text[locale]
  const location = useLocation()
  const token = new URLSearchParams(location.hash.slice(1))
  const navigate = useNavigate()
  const result = useMutation({
    mutationFn: (body: FormData) => api(reset ? '/auth/reset-password' : '/auth/forgot-password', {
      method: 'POST', body: { ...Object.fromEntries(body), ...(reset ? { email: token.get('email'), token: token.get('token') } : {}) },
    }),
    onSuccess: () => { if (reset) navigate('/sign-in?password=reset', { replace: true }) },
  })
  return <main className="wrap page-standard"><div className="page-heading"><h1>{reset ? newPassword : recover}</h1></div>
    <section className="surface recovery-panel">
      {reset && !token.get('token') ? <p>{tokenMissing}</p> : <form className="stack" onSubmit={event => {
        event.preventDefault(); result.mutate(new FormData(event.currentTarget))
      }}>
        {!reset && <Field label={email}><input name="email" type="email" autoComplete="email" maxLength={254} required /></Field>}
        {reset && <><Field label={password}><input name="password" type="password" autoComplete="new-password" minLength={12} maxLength={128} required /></Field>
          <Field label={confirm}><input name="password_confirmation" type="password" autoComplete="new-password" minLength={12} maxLength={128} required /></Field></>}
        <ErrorBox error={result.error} />
        {!reset && result.isSuccess && <p role="status">{sent}</p>}
        <button className="button primary" disabled={result.isPending}>{reset ? save : send}</button>
      </form>}
      <Link className="text-button" to="/sign-in">{back}</Link>
    </section>
  </main>
}
