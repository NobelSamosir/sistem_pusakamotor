import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import api, { errorMessage } from '../lib/api'
import useFetch from '../lib/useFetch'
import { rupiah, tanggal, today } from '../lib/format'
import MotorPicker from '../components/MotorPicker'
import MasterSelect from '../components/MasterSelect'
import useMaster from '../lib/useMaster'
import { RowActions, useSave } from '../components/confirm'
import { Alert, Button, Card, Checkbox, Input, MoneyInput, PageHeader, Pagination, Table, useFlash } from '../components/ui'
import CashSelect from '../components/CashSelect'
import useCashAccounts from '../lib/useCashAccounts'


const itemKosong = () => ({ cost_category: 'servis', description: '', amount: '', hpp_included: true })

/**
 * Biaya kendaraan. Satu kali input boleh berisi beberapa item untuk satu motor;
 * semua item dicatat dalam satu jurnal majemuk (Dr Persediaan / Dr Beban, Cr Kas).
 */
export default function Costs() {
  const [params] = useSearchParams()
  const { label: masterLabel } = useMaster()
  const namaKategori = (k) => masterLabel('kategori_biaya', k) // label kategori dari data master
  const [form, setForm] = useState({ motorcycle_id: params.get('motor') || '', cost_date: today(), cash_account: '1101' })
  const [items, setItems] = useState([itemKosong()])
  const kas = useCashAccounts()
  const [edit, setEdit] = useState(null) // satu item yang sedang diubah
  const { busy, run } = useSave()
  const [error, setError] = useState('')
  const [ok, setOk] = useFlash()
  const [page, setPage] = useState(1)
  const list = useFetch('/vehicle-costs', { page })
  const motorId = edit ? edit.motorcycle_id : form.motorcycle_id
  const hpp = useFetch(motorId ? `/motorcycles/${motorId}` : null)

  const unitLabelOf = (m) => (m ? `${m.vehicle_code} · ${m.brand} ${m.model}` : '')
  const total = items.reduce((t, it) => t + Number(it.amount || 0), 0)
  const totalHpp = items.reduce((t, it) => t + (it.hpp_included ? Number(it.amount || 0) : 0), 0)

  const setItem = (i, patch) => setItems(items.map((it, j) => (j === i ? { ...it, ...patch } : it)))
  const tambahBaris = () => setItems([...items, itemKosong()])
  const hapusBaris = (i) => setItems(items.length > 1 ? items.filter((_, j) => j !== i) : [itemKosong()])

  const simpan = (e) => {
    e.preventDefault(); setError('')
    const rows = [
      ['Unit', unitLabelOf(hpp.data)],
      ['Tanggal', tanggal(form.cost_date)],
      ...items.map((it, i) => [`Item ${i + 1}`, `${namaKategori(it.cost_category)}${it.description ? ` (${it.description})` : ''} · ${rupiah(it.amount)}${it.hpp_included ? '' : ' · tidak masuk HPP'}`]),
      ['Total', rupiah(total)],
      ['Dibayar lewat', kas.name(form.cash_account)],
    ]
    run({ title: `Simpan ${items.length} item biaya?`, rows, message: 'Semua item dicatat dalam satu jurnal.' }, async () => {
      try {
        await api.post('/vehicle-costs', {
          motorcycle_id: Number(form.motorcycle_id),
          cost_date: form.cost_date,
          cash_account: form.cash_account,
          items: items.map((it) => ({ ...it, amount: Number(it.amount) })),
        })
        setOk(`${items.length} item biaya tersimpan dalam satu jurnal.`)
        setItems([itemKosong()]); list.reload(); hpp.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }

  const ubah = (r) => {
    setEdit({
      id: r.id, motorcycle_id: String(r.motorcycle_id), motorcycle: r.motorcycle, batch: r.batch?.batch_number,
      cost_date: r.cost_date.slice(0, 10), cost_category: r.cost_category, description: r.description || '', amount: Number(r.amount), hpp_included: !!r.hpp_included,
    })
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  const simpanUbah = (e) => {
    e.preventDefault(); setError('')
    run({
      title: 'Simpan perubahan biaya?',
      rows: [['Unit', unitLabelOf(edit.motorcycle)], ['Tanggal', tanggal(edit.cost_date)], ['Kategori', namaKategori(edit.cost_category)], ['Keterangan', edit.description], ['Masuk HPP', edit.hpp_included ? 'Ya' : 'Tidak'], ['Nominal', rupiah(edit.amount)]],
      message: edit.batch ? `Jurnal kelompok ${edit.batch} ikut disesuaikan. Tanggal berlaku untuk semua item dalam kelompok ini.` : undefined,
    }, async () => {
      try {
        const { id, motorcycle, batch, motorcycle_id: _m, ...data } = edit
        await api.put(`/vehicle-costs/${id}`, data)
        setOk('Biaya diubah dan jurnalnya diperbarui.'); setEdit(null); list.reload(); hpp.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }

  const hapus = (r) => run({
    title: 'Hapus biaya ini?', danger: true, okLabel: 'Ya, hapus',
    message: r.batch ? `Item ini dihapus dari kelompok ${r.batch.batch_number}; jurnal kelompoknya disesuaikan dan HPP unit berkurang.` : 'Jurnalnya ikut dihapus dan HPP unit berkurang.',
    rows: [['Unit', unitLabelOf(r.motorcycle)], ['Tanggal', tanggal(r.cost_date)], ['Kategori', namaKategori(r.cost_category)], ['Nominal', rupiah(r.amount)]],
  }, async () => {
    setError('')
    try { await api.delete(`/vehicle-costs/${r.id}`); setOk('Biaya dihapus dan jurnalnya disesuaikan.'); if (edit?.id === r.id) setEdit(null); list.reload(); hpp.reload() } catch (err) { setError(errorMessage(err)) }
  })

  const HppBox = () => (
    <div className="rounded-lg bg-teal-50 px-4 py-3">
      <p className="text-xs text-teal-800">HPP berjalan unit ini</p>
      <p className="text-lg font-semibold text-teal-900">{hpp.data ? rupiah(hpp.data.hpp_current) : '-'}</p>
    </div>
  )

  return (
    <div>
      <PageHeader title="Biaya Kendaraan" />
      <Alert>{error}</Alert>
      <Alert type="success">{ok}</Alert>

      {edit ? (
        <Card title={`Ubah item biaya${edit.batch ? ` (${edit.batch})` : ''}`} className="ring-2 ring-teal-200">
          <form onSubmit={simpanUbah} className="grid gap-4 md:grid-cols-3">
            <div className="md:col-span-2"><Input label="Unit motor" value={unitLabelOf(edit.motorcycle)} disabled /></div>
            <HppBox />
            <Input label="Tanggal" type="date" value={edit.cost_date} onChange={(e) => setEdit({ ...edit, cost_date: e.target.value })} required />
            <MasterSelect group="kategori_biaya" label="Kategori" value={edit.cost_category} onChange={(v) => setEdit({ ...edit, cost_category: v })} />
            <MoneyInput label="Nominal" value={edit.amount} onChange={(v) => setEdit({ ...edit, amount: v })} required />
            <Input label="Keterangan" className="md:col-span-2" value={edit.description} onChange={(e) => setEdit({ ...edit, description: e.target.value })} />
            <div className="flex items-end pb-2">
              <Checkbox label="Masuk HPP unit" checked={edit.hpp_included} onChange={(e) => setEdit({ ...edit, hpp_included: e.target.checked })} />
            </div>
            <div className="md:col-span-3 flex justify-end gap-2">
              <Button type="button" variant="secondary" onClick={() => setEdit(null)}>Batal ubah</Button>
              <Button disabled={busy}>{busy ? 'Menyimpan...' : 'Simpan perubahan'}</Button>
            </div>
          </form>
        </Card>
      ) : (
        <Card title="Catat biaya">
          <form onSubmit={simpan}>
            <div className="grid gap-4 md:grid-cols-3">
              <div className="md:col-span-2"><MotorPicker value={form.motorcycle_id} onChange={(v) => setForm({ ...form, motorcycle_id: v })} /></div>
              <HppBox />
              <Input label="Tanggal" type="date" value={form.cost_date} onChange={(e) => setForm({ ...form, cost_date: e.target.value })} required />
              <CashSelect value={form.cash_account} onChange={(v) => setForm({ ...form, cash_account: v })} />
            </div>

            <div className="mt-5 overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-slate-200 text-left text-xs text-slate-500">
                    <th className="py-2 pr-2 font-medium">No</th>
                    <th className="py-2 pr-2 font-medium">Kategori</th>
                    <th className="py-2 pr-2 font-medium">Keterangan</th>
                    <th className="py-2 pr-2 font-medium">Nominal</th>
                    <th className="py-2 pr-2 font-medium">Masuk HPP</th>
                    <th className="py-2" />
                  </tr>
                </thead>
                <tbody>
                  {items.map((it, i) => (
                    <tr key={i} className="border-b border-slate-100 align-top">
                      <td className="py-2 pr-2 pt-4 text-slate-500">{i + 1}</td>
                      <td className="py-2 pr-2"><MasterSelect group="kategori_biaya" value={it.cost_category} onChange={(v) => setItem(i, { cost_category: v })} /></td>
                      <td className="py-2 pr-2"><Input value={it.description} onChange={(e) => setItem(i, { description: e.target.value })} placeholder="Ganti oli, kampas rem" /></td>
                      <td className="py-2 pr-2"><MoneyInput value={it.amount} onChange={(v) => setItem(i, { amount: v })} required /></td>
                      <td className="py-2 pr-2 pt-4"><Checkbox label="Ya" checked={it.hpp_included} onChange={(e) => setItem(i, { hpp_included: e.target.checked })} /></td>
                      <td className="py-2 pt-3"><Button type="button" variant="ghost" className="px-2 py-1 text-rose-600" onClick={() => hapusBaris(i)}>Hapus</Button></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
              <Button type="button" variant="secondary" onClick={tambahBaris}>+ Tambah item</Button>
              <div className="text-right text-sm">
                <p className="text-slate-500">Masuk HPP {rupiah(totalHpp)} · Tidak masuk HPP {rupiah(total - totalHpp)}</p>
                <p className="text-lg font-semibold text-slate-900">Total {rupiah(total)}</p>
              </div>
            </div>
            <div className="mt-4 flex justify-end">
              <Button disabled={busy || !form.motorcycle_id}>{busy ? 'Menyimpan...' : `Simpan ${items.length} item biaya`}</Button>
            </div>
          </form>
        </Card>
      )}

      <Card title="Riwayat biaya" className="mt-6">
        <Table
          columns={[
            { key: 'batch', label: 'No.', render: (r) => r.batch?.batch_number || '-' },
            { key: 'cost_date', label: 'Tanggal', render: (r) => tanggal(r.cost_date) },
            { key: 'unit', label: 'Unit', render: (r) => unitLabelOf(r.motorcycle) },
            { key: 'cost_category', label: 'Kategori', render: (r) => namaKategori(r.cost_category) },
            { key: 'description', label: 'Keterangan', render: (r) => r.description || '-' },
            { key: 'hpp_included', label: 'Masuk HPP', render: (r) => (r.hpp_included ? 'Ya' : 'Tidak') },
            { key: 'amount', label: 'Nominal', right: true, render: (r) => rupiah(r.amount) },
            { key: 'aksi', label: '', render: (r) => <RowActions date={r.cost_date} disabled={busy} onEdit={() => ubah(r)} onDelete={() => hapus(r)} /> },
          ]}
          rows={list.data?.data}
        />
        <Pagination meta={list.data} onPage={setPage} />
      </Card>
    </div>
  )
}
