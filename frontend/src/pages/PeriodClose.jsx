import { useEffect, useState } from 'react'
import api, { errorMessage } from '../lib/api'
import useFetch from '../lib/useFetch'
import { reloadLock } from '../lib/useLock'
import { rupiah } from '../lib/format'
import { useSave } from '../components/confirm'
import { Alert, Button, Card, Loading, PageHeader, Select, useFlash } from '../components/ui'

const akhirBulan = (ym) => { const [y, m] = ym.split('-').map(Number); return new Date(y, m, 0).toLocaleDateString('en-CA') }

export default function PeriodClose() {
  const lock = useFetch('/period-lock')
  const [month, setMonth] = useState('')
  const [err, setErr] = useState('')
  const [ok, setOk] = useFlash()
  const { busy, run } = useSave()
  const closable = lock.data?.closable || []

  useEffect(() => { if (closable.length && !closable.some((c) => c.value === month)) setMonth(closable[closable.length - 1].value) }, [closable, month])

  const from = month ? `${month}-01` : null
  const to = month ? akhirBulan(month) : null
  const laba = useFetch(month ? '/reports/income-statement' : null, { from, to })
  const neraca = useFetch(month ? '/reports/balance-sheet' : null, { date: to, from })
  const label = closable.find((c) => c.value === month)?.label

  const after = async (msg) => { setOk(msg); await reloadLock(); lock.reload() }
  const tutup = () => run({
    title: `Tutup buku sampai ${label}?`, okLabel: 'Ya, tutup buku',
    message: 'Transaksi sampai akhir bulan ini tidak bisa ditambah, diubah, atau dihapus lagi.',
    rows: [['Laba bersih bulan ini', rupiah(laba.data?.net_profit)], ['Neraca', neraca.data?.is_balanced ? 'Seimbang' : 'Tidak seimbang']],
  }, async () => {
    setErr('')
    try { await api.post('/period-lock', { month }); await after(`Buku sudah ditutup sampai ${label}.`) } catch (e) { setErr(errorMessage(e)) }
  })
  const buka = () => run({ title: `Buka kembali ${lock.data.locked_label}?`, danger: true, okLabel: 'Ya, buka kembali' }, async () => {
    setErr('')
    try { await api.delete('/period-lock'); await after('Bulan terakhir dibuka kembali.') } catch (e) { setErr(errorMessage(e)) }
  })

  if (lock.loading && !lock.data) return <Loading />

  return (
    <div>
      <PageHeader title="Tutup Buku" />
      <Alert>{lock.error || err}</Alert>
      <Alert type="success">{ok}</Alert>
      <div className="grid gap-6 lg:grid-cols-3">
        <div className={`rounded-xl p-6 shadow-sm ${lock.data?.locked_until ? 'bg-gradient-to-br from-teal-600 to-teal-800 text-white' : 'border border-slate-200 bg-white'}`}>
          <p className={`text-sm ${lock.data?.locked_until ? 'text-teal-100' : 'text-slate-500'}`}>Buku terkunci sampai</p>
          <p className="mt-2 text-2xl font-semibold">{lock.data?.locked_label || 'Belum ada'}</p>
          {lock.data?.locked_until && (
            <button type="button" disabled={busy} onClick={buka} className="mt-4 rounded-lg bg-white/15 px-3 py-1.5 text-sm hover:bg-white/25">Buka kembali bulan ini</button>
          )}
        </div>
        <Card title="Tutup buku bulanan" className="lg:col-span-2">
          {closable.length === 0 ? (
            <p className="text-sm text-slate-400">Belum ada bulan yang bisa ditutup.</p>
          ) : (
            <div className="grid items-end gap-4 md:grid-cols-[1fr_auto]">
              <Select label="Tutup sampai bulan" placeholder="Pilih bulan" options={closable} value={month} onChange={(e) => setMonth(e.target.value)} />
              <Button disabled={busy || !month} onClick={tutup}>Tutup buku</Button>
              {month && (
                <div className="grid gap-3 md:col-span-2 md:grid-cols-2">
                  <div className="rounded-lg bg-slate-50 px-4 py-3">
                    <p className="text-xs text-slate-500">Laba bersih {label}</p>
                    <p className={`font-semibold tabular-nums ${Number(laba.data?.net_profit) < 0 ? 'text-rose-700' : 'text-emerald-700'}`}>{laba.data ? rupiah(laba.data.net_profit) : '...'}</p>
                  </div>
                  <div className={`rounded-lg px-4 py-3 ${neraca.data?.is_balanced === false ? 'bg-rose-50' : 'bg-slate-50'}`}>
                    <p className="text-xs text-slate-500">Neraca akhir bulan</p>
                    <p className={`font-semibold ${neraca.data?.is_balanced === false ? 'text-rose-700' : 'text-emerald-700'}`}>{neraca.data ? (neraca.data.is_balanced ? 'Seimbang' : 'Tidak seimbang') : '...'}</p>
                  </div>
                </div>
              )}
            </div>
          )}
        </Card>
      </div>
    </div>
  )
}
