import { useState } from 'react'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { api, useMeta } from './api'
import { useLocale } from './locale'
import { useCommerceCopy } from './commerceCopy'
import { fleetPhoto } from './photos'
import type { User } from './types'
import { ErrorBox, Field } from './ui'

const credentials = z.object({ name: z.string().max(100), email: z.email(), password: z.string().min(1).max(128) })
type Credentials = z.infer<typeof credentials>
const registration = credentials.extend({ name: z.string().trim().min(2).max(100), password: z.string().min(12).max(128) })

export function Auth({ create = false }: { create?: boolean }) {
  const [params] = useSearchParams()
  const [error, setError] = useState<unknown>()
  const client = useQueryClient()
  const navigate = useNavigate()
  const { data: meta } = useMeta()
  const { locale } = useLocale()
  const label = useCommerceCopy()
  const { register, handleSubmit, formState } = useForm<Credentials>({
    resolver: zodResolver(create ? registration : credentials),
    defaultValues: { name: '', email: '', password: '' },
  })
  const next = params.get('next') || ''
  async function submit(values: Credentials) {
    setError(undefined)
    try {
      const user = await api<User>(create ? '/auth/register' : '/auth/login', { method: 'POST', body: create ? { ...values, locale } : values })
      client.setQueryData(['session'], user)
      const safe = next.startsWith('/') && !next.startsWith('//') && !next.includes(String.fromCharCode(92))
      navigate(safe ? next : user.role === 'customer' ? '/account' : '/staff', { replace: true })
    } catch (failure) { setError(failure) }
  }
  return <main className="wrap auth-layout">
    <div className="auth-art"><div><h1>{create ? 'Make the road yours.' : 'Welcome back.'}</h1><p>Manage your reservations, inquiries, and favorites.</p></div>
      <span className="lightbar" /><img src={fleetPhoto('/images/fleet/' + (create ? 'volkswagen-golf-gti' : 'porsche-cayman-s') + '.webp')?.large} alt="" /></div>
    <section className="auth-panel">
      <p className="eyebrow"><span /> AUTOSPHERE</p><h2>{label(create ? 'register' : 'signIn')}</h2>
      {params.get('verified') === '1' && <p role="status" className="notice success">Email verified.</p>}
      {params.get('password') === 'reset' && <p role="status" className="notice success">Password changed. Sign in with your new password.</p>}
      <form className="stack" noValidate onSubmit={handleSubmit(submit)}>
        {create && <Field label={label('name')}><input autoComplete="name" {...register('name')} />{formState.errors.name && <small role="alert">Enter your name.</small>}</Field>}
        <Field label={label('email')}><input type="email" autoComplete="email" {...register('email')} />{formState.errors.email && <small role="alert">Enter a valid email address.</small>}</Field>
        <Field label={label('password')}><input type="password" autoComplete={create ? 'new-password' : 'current-password'} {...register('password')} />{formState.errors.password && <small role="alert">{create ? 'Use at least 12 characters.' : 'Enter your password.'}</small>}</Field>
        <ErrorBox error={error} />
        <button className="button primary wide" disabled={formState.isSubmitting}>{label(create ? 'register' : 'signIn')}</button>
      </form>
      {create ? <p>Already registered? <Link to={'/sign-in' + (next ? '?next=' + encodeURIComponent(next) : '')}>Sign in</Link></p> :
        <p>New to AutoSphere? <Link to={'/register' + (next ? '?next=' + encodeURIComponent(next) : '')}>Create account</Link></p>}
      {meta?.demo && <small className="muted">Local demo environment. Use fictional contact information.</small>}
      {!create && meta?.email_delivery && <Link to="/forgot-password">{label('forgot')}</Link>}
    </section>
  </main>
}
