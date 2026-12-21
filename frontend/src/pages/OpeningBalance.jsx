import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import api, { errorMessage } from '../lib/api'
import useFetch from '../lib/useFetch'
import { rupiah, tanggal, today } from '../lib/format'
import { useSave } from '../components/confirm'
import { Alert, Button, Card, Input, Loading, MoneyInput, PageHeader, useFlash } from '../components/ui'

export default function OpeningBalance() {
  const navigate = useNavigate()
  const { data, loading, error, reload } = useFetch('/opening-balance')
  const [form, setForm] = useState({ entry_date: today(), cash: '', supplies: '', banks: {} })
  const [err, setErr] = useState('')
  const [ok, setOk] = useFlash()
  const { busy, run } = useSave()

  useEffect(() => {
    if (data) setForm({ entry_date: data.entry_date || today(), cash: Number(data.cash) || '', supplies: Number(data.supplies) || '', banks: Object.fromEntries((data.banks || []).map((b) => [b.code, Number(b.amount) || ''])) })
  }, [data])

  if (loading && !data) return <Loading />

  const banks = data?.banks || []
  const totalBank = banks.reduce((t, b) => t + Number(form.banks[b.code] || 0), 0)
  const modal = Number(form.cash || 0) + totalBank + Number(form.supplies || 0) + Number(data?.motor_amount || 0)
  const simpan = (e) => {
    e.preventDefault(); setErr('')
    run({
      title: 'Simpan saldo awal?',
      rows: [['Tanggal', tanggal(form.entry_date)], ['Kas', rupiah(form.cash || 0)], ...banks.map((b) => [b.name, rupiah(form.banks[b.code] || 0)]), ['Perlengkapan', rupiah(form.supplies || 0)]],
    }, async () => {
      try {
        await api.put('/opening-balance', { entry_date: form.entry_date, cash: form.cash || 0, supplies: form.supplies || 0, banks: Object.fromEntries(banks.map((b) => [b.code, form.banks[b.code] || 0])) })
        setOk('Saldo awal tersimpan.'); reload()
      } catch (e2) { setErr(errorMessage(e2)) }
    })
  }

  return (
    <div>
      <PageHeader title="Saldo Awal" />
      <Alert>{error || err}</Alert>
      <Alert type="success">{ok}</Alert>
      <div className="grid gap-6 lg:grid-cols-3">
        <Card title="Kas, bank, dan perlengkapan" className="self-start lg:col-span-2">
          <form onSubmit={simpan} className="grid gap-4 md:grid-cols-3">
            <Input label="Tanggal mulai memakai sistem" type="date" value={form.entry_date} onChange={(e) => setForm({ ...form, entry_date: e.target.value })} disabled={data?.locked} required />
            <MoneyInput label="Kas awal" value={form.cash} onChange={(v) => setForm({ ...form, cash: v })} disabled={data?.locked} />
            {banks.map((b) => (
              <MoneyInput key={b.code} label={`Saldo awal ${b.name}`} value={form.banks[b.code] ?? ''} onChange={(v) => setForm({ ...form, banks: { ...form.banks, [b.code]: v } })} disabled={data?.locked} />
            ))}
            <MoneyInput label="Perlengkapan awal" value={form.supplies} onChange={(v) => setForm({ ...form, supplies: v })} disabled={data?.locked} />
            <div className="flex items-center justify-between md:col-span-3">
              <span className="text-sm text-slate-500">{data?.journal_number ? `Jurnal ${data.journal_number}` : ''}</span>
              {data?.locked ? <span className="text-sm text-slate-400">Terkunci (sudah tutup buku)</span> : <Button disabled={busy}>Simpan saldo awal</Button>}
            </div>
          </form>
        </Card>
        <div className="space-y-4">
          <div className="rounded-xl border-l-4 border-violet-500 bg-white p-5 shadow-sm">
            <p className="text-sm text-slate-500">Motor stok awal</p>
            <p className="mt-1 text-2xl font-semibold text-violet-700">{data?.motor_units || 0} unit</p>
            <p className="text-sm text-slate-500">{rupiah(data?.motor_amount || 0)}</p>
            <Button variant="secondary" className="mt-3 w-full" onClick={() => navigate('/pembelian', { state: { stokAwal: true } })}>Tambah motor stok awal</Button>
          </div>
          <div className="rounded-xl bg-gradient-to-br from-teal-600 to-teal-800 p-5 text-white shadow-sm">
            <p className="text-sm text-teal-100">Modal awal</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{rupiah(modal)}</p>
            <p className="text-xs text-teal-100">Kas + bank + perlengkapan + motor stok awal</p>
          </div>
        </div>
      </div>
    </div>
  )
}
