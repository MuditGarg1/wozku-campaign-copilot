import { createContext, useCallback, useContext, useEffect, useState } from 'react'
import { fetchCurrentAdmin, loginAdmin, logoutAdmin } from '@/api/auth'
import { setUnauthorizedHandler } from '@/api/client'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    setUnauthorizedHandler(() => {
      setUser(null)
    })

    return () => {
      setUnauthorizedHandler(null)
    }
  }, [])

  useEffect(() => {
    let cancelled = false

    fetchCurrentAdmin()
      .then((admin) => {
        if (!cancelled) {
          setUser(admin)
        }
      })
      .catch(() => {
        if (!cancelled) {
          setUser(null)
        }
      })
      .finally(() => {
        if (!cancelled) {
          setLoading(false)
        }
      })

    return () => {
      cancelled = true
    }
  }, [])

  const login = useCallback(async (credentials) => {
    const admin = await loginAdmin(credentials)
    setUser(admin)
    return admin
  }, [])

  const logout = useCallback(async () => {
    try {
      await logoutAdmin()
    } finally {
      setUser(null)
    }
  }, [])

  return (
    <AuthContext.Provider
      value={{
        user,
        loading,
        isAuthenticated: Boolean(user),
        login,
        logout,
      }}
    >
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth() {
  const context = useContext(AuthContext)
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider')
  }
  return context
}
