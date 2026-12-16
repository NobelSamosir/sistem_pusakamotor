import { createContext, useContext, useState } from 'react'
import api from './api'

const AuthContext = createContext(null)

// Token disimpan di sessionStorage: begitu browser atau tab ditutup, harus masuk lagi.
// Sisa token lama di localStorage (versi sebelumnya) dibersihkan supaya tidak ada login yang tersimpan permanen.
localStorage.removeItem('pm_token')
localStorage.removeItem('pm_user')

const simpan = (data) => {
  sessionStorage.setItem('pm_token', data.token)
  sessionStorage.setItem('pm_user', JSON.stringify(data.user))
}

export function AuthProvider({ children }) {
  const [user, setUser] = useState(() => {
    try { return JSON.parse(sessionStorage.getItem('pm_user')) } catch { return null }
  })

  /** Langkah 1. Mengembalikan null bila langsung masuk, atau data langkah OTP bila kode diperlukan. */
  const login = async (email, password) => {
    const { data } = await api.post('/login', { email, password })
    if (data.otp_required) return data
    simpan(data); setUser(data.user)
    return null
  }

  /** Langkah 2: kode OTP dari email. */
  const verifyOtp = async (challenge, code) => {
    const { data } = await api.post('/login/otp', { challenge, code })
    simpan(data); setUser(data.user)
  }

  const logout = async () => {
    try { await api.post('/logout') } catch { /* token mungkin sudah kedaluwarsa */ }
    sessionStorage.removeItem('pm_token')
    sessionStorage.removeItem('pm_user')
    setUser(null)
  }

  const updateUser = (u) => {
    sessionStorage.setItem('pm_user', JSON.stringify(u))
    setUser(u)
  }

  return <AuthContext.Provider value={{ user, login, verifyOtp, logout, updateUser }}>{children}</AuthContext.Provider>
}

export const useAuth = () => useContext(AuthContext)
