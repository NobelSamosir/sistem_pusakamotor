import { useCallback, useEffect, useState } from 'react'
import api from './api'

// Satu salinan data master untuk semua komponen; diperbarui bersama setelah ada tambahan.
let cache = null
let pending = null
const listeners = new Set()

export function reloadMaster() {
  if (!pending) {
    pending = api.get('/master/options')
      .then((r) => { cache = r.data; listeners.forEach((f) => f(cache)); return cache })
      .finally(() => { pending = null })
  }
  return pending
}

/** Isi dropdown dari data master (menu Pengaturan): merek, model, leasing, kategori, satuan. */
export default function useMaster() {
  const [data, setData] = useState(cache)
  useEffect(() => {
    listeners.add(setData)
    if (!cache) reloadMaster().catch(() => {})
    return () => { listeners.delete(setData) }
  }, [])

  const list = useCallback((group, parent) => (data?.[group] || []).filter((o) => parent === undefined || o.parent === parent), [data])
  const find = useCallback((group, value, parent) => (data?.[group] || []).find((o) => o.value === value && (parent === undefined || o.parent === parent)), [data])
  const label = useCallback((group, value) => find(group, value)?.label || value, [find])
  const add = useCallback(async (payload) => {
    const r = await api.post('/master-options', payload)
    await reloadMaster()
    return r.data
  }, [])

  return { data, loading: !data, list, find, label, add }
}
