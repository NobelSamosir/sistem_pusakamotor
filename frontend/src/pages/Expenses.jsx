import { useState } from 'react'
import api, { errorMessage } from '../lib/api'
import useFetch from '../lib/useFetch'
import { rupiah, tanggal, today } from '../lib/format'
import { RowActions, useSave } from '../components/confirm'
import { Alert, Button, Card, Input, MoneyInput, PageHeader, Pagination, Table, useFlash } from '../components/ui'
import MasterSelect from '../components/MasterSelect'
import useMaster from '../lib/useMaster'
import CashSelect from '../components/CashSelect'
import useCashAccounts from '../lib/useCashAccounts'

const kosong = () => ({ expense_date: today(), category: 'listrik', description: '', amount: '', cash_account: '1101' })

export default function Expenses() {
  const { label: masterLabel } = useMaster()
  const namaKategori = (k) => masterLabel('kategori_beban', k) // label kategori dari data master (menu Pengaturan)
  const [form, setForm] = useState(kosong())
  const kas = useCashAccounts()
  const [editId, setEditId] = useState(null)
  const [error, setError] = useState('')
  const [ok, setOk] = useFlash()
  const [page, setPage] = useState(1)
  const list = useFetch('/operating-expenses', { page })
  const { busy, run } = useSave()

  const ringkas = (f) => [['Tanggal', tanggal(f.expense_date)], ['Kategori', namaKategori(f.category)], ['Keterangan', f.description], ['Nominal', rupiah(f.amount)], ['Dibayar lewat', kas.name(f.cash_account)]]

  const submit = (e) => {
    e.preventDefault(); setError('')
    run({ title: editId ? 'Simpan perubahan beban?' : 'Simpan beban ini?', rows: ringkas(form), message: editId ? 'Jurnal lama diganti dengan jurnal baru.' : 'Jurnal dibuat otomatis.' }, async () => {
      try {
        if (editId) await api.put(`/operating-expenses/${editId}`, form)
        else await api.post('/operating-expenses', form)
        setOk(editId ? 'Beban diubah dan jurnalnya diperbarui.' : 'Beban tersimpan dan jurnal otomatis dibuat.')
        setForm({ ...kosong(), expense_date: form.expense_date, category: form.category, cash_account: form.cash_account }); setEditId(null)
        list.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }

  const edit = (r) => {
    setEditId(r.id)
    setForm({ expense_date: r.expense_date.slice(0, 10), category: r.category, description: r.description || '', amount: Number(r.amount), cash_account: r.cash_account || '1101' })
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  const hapus = (r) => run({ title: 'Hapus beban ini?', danger: true, okLabel: 'Ya, hapus', rows: ringkas({ ...r, expense_date: r.expense_date }), message: 'Jurnalnya ikut dihapus.' }, async () => {
    setError('')
    try { await api.delete(`/operating-expenses/${r.id}`); setOk('Beban dan jurnalnya sudah dihapus.'); if (editId === r.id) { setEditId(null); setForm(kosong()) } list.reload() } catch (err) { setError(errorMessage(err)) }
  })

  return (
    <div>
      <PageHeader title="Beban Operasional" />
      <Card title={editId ? 'Ubah beban' : undefined}>
        <Alert>{error}</Alert>
        <Alert type="success">{ok}</Alert>
        <form onSubmit={submit} className="grid gap-4 md:grid-cols-4">
          <Input label="Tanggal" type="date" value={form.expense_date} onChange={(e) => setForm({ ...form, expense_date: e.target.value })} required />
          <MasterSelect group="kategori_beban" label="Kategori" value={form.category} onChange={(v) => setForm({ ...form, category: v })} />
          <MoneyInput label="Nominal" value={form.amount} onChange={(v) => setForm({ ...form, amount: v })} required />
          <CashSelect value={form.cash_account} onChange={(v) => setForm({ ...form, cash_account: v })} />
          <Input label="Keterangan" className="md:col-span-4" value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
          <div className="md:col-span-4 flex justify-end gap-2">
            {editId && <Button type="button" variant="secondary" onClick={() => { setEditId(null); setForm(kosong()) }}>Batal ubah</Button>}
            <Button disabled={busy}>{busy ? 'Menyimpan...' : editId ? 'Simpan perubahan' : 'Simpan beban'}</Button>
          </div>
        </form>
      </Card>
      <Card title="Riwayat beban" className="mt-6">
        <Table
          columns={[
            { key: 'expense_date', label: 'Tanggal', render: (r) => tanggal(r.expense_date) },
            { key: 'category', label: 'Kategori', render: (r) => namaKategori(r.category) },
            { key: 'description', label: 'Keterangan', render: (r) => r.description || '-' },
            { key: 'amount', label: 'Nominal', right: true, render: (r) => rupiah(r.amount) },
            { key: 'aksi', label: '', render: (r) => <RowActions date={r.expense_date} disabled={busy} onEdit={() => edit(r)} onDelete={() => hapus(r)} /> },
          ]}
          rows={list.data?.data}
        />
        <Pagination meta={list.data} onPage={setPage} />
      </Card>
    </div>
  )
}
