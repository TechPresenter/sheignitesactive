import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { api } from '../lib/api'
import { getLang } from '../i18n'
import { useT } from '../i18n/LanguageProvider'
import { setTheme } from '../theme'
import { track } from '../lib/analytics'

const AuthContext = createContext(null)
export const useAuth = () => useContext(AuthContext)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)
  const { setLang } = useT()

  // On sign-in the account's saved language and theme replace the local choices
  const signedIn = useCallback((u) => {
    setUser(u || null)
    const p = u && u.preferences
    if (!p || typeof p !== 'object') return u
    if (p.theme === 'light' || p.theme === 'dark') setTheme(p.theme)
    if ((p.language === 'en' || p.language === 'hi') && p.language !== getLang()) setLang(p.language)
    return u
  }, [setLang])

  const refresh = useCallback(async () => {
    try {
      setUser((await api.get('/auth/me')) || null)
    } catch {
      setUser(null)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { refresh() }, [refresh])

  const value = useMemo(() => ({
    user,
    loading,
    refresh,
    setUser,
    signedIn,
    login: async (email, password) => { const u = signedIn(await api.post('/auth/login', { email, password })); track('login', { method: 'password' }); return u },
    register: async (payload) => { const u = signedIn(await api.post('/auth/register', payload)); track('sign_up', { method: 'email' }); return u },
    logout: async () => { try { await api.post('/auth/logout') } catch { /* ignore */ } setUser(null) },
  }), [user, loading, refresh, signedIn])

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
