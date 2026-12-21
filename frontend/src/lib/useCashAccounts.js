import { useEffect, useState } from 'react'
import api from './api'

// Akun kas dan bank (1101 Kas + akun bergolongan aset yang ditandai bank), dipakai bersama semua form
let cache
let loading
const listeners = new Set()

export async function reloadCashAccounts() {
  try {
    const r = await api.get('/accounts')
    cache = r.data.filter((a) => a.account_code === '1101' || a.is_bank)
  } catch { cache = cache || [] }
  listeners.forEach((fn) => fn(cache))
  return cache
}

export default function useCashAccounts() {
  const [list, setList] = useState(cache || [])
  useEffect(() => {
    listeners.add(setList)
    if (!cache && !loading) loading = reloadCashAccounts().finally(() => { loading = null })
    return () => listeners.delete(setList)
  }, [])
  const options = list.filter((a) => a.is_active).map((a) => ({ value: a.account_code, label: a.account_name }))
  const name = (code) => list.find((a) => a.account_code === (code || '1101'))?.account_name || 'Kas'
  return { options, name }
}
