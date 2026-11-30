import { useState } from 'react'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { api, useMeta } from './api'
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
  const { register, handleSubmit, formState } = useForm<Credentials>({
    resolver: zodResolver(create ? registration : credentials),
    defaultValues: { name: '', email: '', password: '' },
  })
  const next = params.get('next') || ''
  async function submit(values: Credentials) {
    setError(undefined)
    try {
      const user = await api<User>(create ? '/auth/register' : '/auth/login', { method: 'POST', body: values })
      client.setQueryData(['session'], user)
      const safe = next.startsWith('/') && !next.startsWith('//') && !next.includes(String.fromCharCode(92))
      navigate(safe ? next : user.role === 'customer' ? '/account' : '/staff', { replace: true })
    } catch (failure) { setError(failure) }
  }
  return <main className="wrap auth-layout">
    <div className="auth-art"><div><h1>{create ? 'Make the road yours.' : 'Welcome back.'}</h1><p>Manage your reservations, inquiries, and favorites.</p></div></div>
    <section className="auth-panel">
      <p className="eyebrow"><span /> AUTOSPHERE ACCOUNT</p><h2>{create ? 'Create account' : 'Sign in'}</h2>
      <form className="stack" noValidate onSubmit={handleSubmit(submit)}>
        {create && <Field label="Full name"><input autoComplete="name" {...register('name')} />{formState.errors.name && <small role="alert">Enter your name.</small>}</Field>}
        <Field label="Email address"><input type="email" autoComplete="email" {...register('email')} />{formState.errors.email && <small role="alert">Enter a valid email address.</small>}</Field>
        <Field label="Password"><input type="password" autoComplete={create ? 'new-password' : 'current-password'} {...register('password')} />{formState.errors.password && <small role="alert">{create ? 'Use at least 12 characters.' : 'Enter your password.'}</small>}</Field>
        <ErrorBox error={error} />
        <button className="button primary wide" disabled={formState.isSubmitting}>{create ? 'Create account' : 'Sign in'}</button>
      </form>
      {create ? <p>Already registered? <Link to={'/sign-in' + (next ? '?next=' + encodeURIComponent(next) : '')}>Sign in</Link></p> :
        <p>New to AutoSphere? <Link to={'/register' + (next ? '?next=' + encodeURIComponent(next) : '')}>Create account</Link></p>}
      {meta?.demo && <small className="muted">Local demo environment. Use fictional contact information.</small>}
    </section>
  </main>
}
