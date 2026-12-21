import { useEffect, useState } from 'react'
import api from './api'

// Tanggal tutup buku (YYYY-MM-DD atau null), dipakai bersama semua halaman
let cache
const listeners = new Set()

export async function reloadLock() {
  try {
    const r = await api.get('/period-lock')
    cache = r.data.locked_until || null
  } catch { cache = null }
  listeners.forEach((fn) => fn(cache))
  return cache
}

export const isLocked = (until, date) => Boolean(until && date && String(date).slice(0, 10) <= until)

export default function useLock() {
  const [until, setUntil] = useState(cache ?? null)
  useEffect(() => {
    listeners.add(setUntil)
    if (cache === undefined) reloadLock()
    return () => listeners.delete(setUntil)
  }, [])
  return until
}
