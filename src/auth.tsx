import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'
import { ApiError, auth, session } from './api'
import type { Session } from './domain'

type AuthState = { value?: Session; error?: string; refresh: () => Promise<void>; send: (action: string, data?: FormData) => Promise<string> }
const Auth = createContext<AuthState | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [value, setValue] = useState<Session>()
  const [error, setError] = useState<string>()
  const current = useRef<Session>(undefined)
  const pending = useRef<Promise<Session>>(undefined)
  const load = useCallback(() => {
    pending.current ??= session().then(result => {
      current.current = result
      setValue(result)
      setError(undefined)
      return result
    }).finally(() => { pending.current = undefined })
    return pending.current
  }, [])

  useEffect(() => {
    let active = true
    void load().catch((failure: Error) => { if (active) setError(failure.message) })
    return () => { active = false }
  }, [load])

  async function refresh() { await load() }

  async function send(action: string, data = new FormData()) {
    const initial = await (pending.current ?? current.current ?? load())
    const submit = (session: Session) => {
      data.set('csrf', session.csrf)
      return auth(action, data)
    }
    const result = await submit(initial).catch(async (failure: unknown) => {
      if (!(failure instanceof ApiError) || failure.status !== 403 || failure.code !== 'a7r_invalid_csrf') throw failure
      const renewed = await load()
      if (action === 'logout' && (!renewed.authenticated || renewed.user?.id !== initial.user?.id)) {
        throw new ApiError('Sessão inválida para esta ação.', 403)
      }
      return submit(renewed)
    })
    if (action === 'login' || action === 'logout') {
      if (pending.current) await Promise.allSettled([pending.current])
      await refresh()
    }
    return result.message
  }
  return <Auth.Provider value={{ value, error, send, refresh }}>{children}</Auth.Provider>
}

export function useAuth() { return useContext(Auth)! }
