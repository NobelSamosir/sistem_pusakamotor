import { useEffect, useState } from 'react'
import api from './api'

// Nama dan logo showroom (tanpa login), disimpan sekali lalu dipakai bersama sidebar, login, dan laporan
let cache = null
const listeners = new Set()

export async function reloadShowroom() {
  const r = await api.get('/showroom')
  cache = r.data
  listeners.forEach((fn) => fn(cache))
  return cache
}

export default function useShowroom() {
  const [data, setData] = useState(cache)
  useEffect(() => {
    listeners.add(setData)
    if (!cache) reloadShowroom().catch(() => {})
    return () => listeners.delete(setData)
  }, [])
  return { name: data?.name || 'Pusaka Motor', logoUrl: data?.logo_url || null }
}
