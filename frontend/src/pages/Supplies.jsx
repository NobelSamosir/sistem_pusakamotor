import { useState } from 'react'
import api, { errorMessage } from '../lib/api'
import useFetch from '../lib/useFetch'
import useMaster from '../lib/useMaster'
import { rupiah, tanggal, today } from '../lib/format'
import { RowActions, useSave } from '../components/confirm'
import MasterSelect from '../components/MasterSelect'
import MotorPicker from '../components/MotorPicker'
import { Alert, Button, Card, Input, Loading, MoneyInput, PageHeader, StatCard, Table, Tabs, useFlash } from '../components/ui'
import CashSelect from '../components/CashSelect'
import useCashAccounts from '../lib/useCashAccounts'

const jml = (q) => (q === null || q === undefined || q === '' ? '-' : Number(q).toLocaleString('id-ID', { maximumFractionDigits: 2 }))
// Harga per satuan bisa pecahan kecil (misalnya Rp8,5 per ml), jadi jangan dibulatkan
const rpSatuan = (v) => (v === null || v === undefined || v === '' ? '-' : 'Rp' + Number(v).toLocaleString('id-ID', { maximumFractionDigits: 2 }))
const kosongBeli = () => ({ purchase_date: today(), item: '', quantity: '', amount: '', vendor: '', description: '', cash_account: '1101' })
const kosongPakai = () => ({ usage_date: today(), item: '', quantity: '', motorcycle_id: '', notes: '' })

export default function Supplies() {
  const [tab, setTab] = useState('beli')
  const [error, setError] = useState('')
  const [ok, setOk] = useFlash()
  const { data, loading, reload } = useFetch('/supplies')
  const pesan = { setError, setOk, reload }

  return (
    <div>
      <PageHeader title="Perlengkapan" />
      <div className="mb-6 grid gap-4 md:grid-cols-3">
        <StatCard label="Saldo perlengkapan (buku)" value={rupiah(data?.balance)} tone="violet" />
        <StatCard label="Hitung fisik terakhir" value={data?.last_count_date ? tanggal(data.last_count_date) : 'Belum pernah'} tone="sky" />
        <StatCard label="Jenis barang" value={(data?.stock || []).length} tone="teal" />
      </div>
      <Alert>{error}</Alert>
      <Alert type="success">{ok}</Alert>
      <Tabs
        tabs={[
          { value: 'beli', label: 'Pembelian' },
          { value: 'pakai', label: 'Pemakaian' },
          { value: 'hitung', label: 'Stok dan hitung fisik' },
        ]}
        value={tab}
        onChange={(t) => { setTab(t); setError('') }}
      />
      {loading && !data ? <Loading /> : (
        <>
          {tab === 'beli' && <Pembelian data={data} {...pesan} />}
          {tab === 'pakai' && <Pemakaian data={data} {...pesan} />}
          {tab === 'hitung' && <HitungFisik data={data} {...pesan} />}
        </>
      )}
    </div>
  )
}

/* ------------------------------------------------------------------ */
function Pembelian({ data, setError, setOk, reload }) {
  const [form, setForm] = useState(kosongBeli())
  const kas = useCashAccounts()
  const [editId, setEditId] = useState(null)
  const { busy, run } = useSave()
  const { find } = useMaster()
  const satuan = find('barang_perlengkapan', form.item)?.unit || ''
  const hargaSatuan = Number(form.quantity) > 0 && Number(form.amount) > 0 ? Number(form.amount) / Number(form.quantity) : null
  const nama = (r) => r.item_label || r.description || '-'
  const ringkas = (f, label) => [['Tanggal', tanggal(f.purchase_date)], ['Barang', label], ['Jumlah', `${jml(f.quantity)} ${f.unit || satuan}`], ['Total harga', rupiah(f.amount)], ['Dibayar lewat', kas.name(f.cash_account)]]

  const submit = (e) => {
    e.preventDefault(); setError('')
    const label = find('barang_perlengkapan', form.item)?.label || form.item
    run({ title: editId ? 'Simpan perubahan pembelian?' : 'Simpan pembelian perlengkapan?', rows: ringkas(form, label) }, async () => {
      try {
        if (editId) await api.put(`/supplies/${editId}`, form)
        else await api.post('/supplies', form)
        setOk(editId ? 'Pembelian perlengkapan diubah.' : `Pembelian perlengkapan tercatat: Perlengkapan (debit) / ${kas.name(form.cash_account)} (kredit).`)
        setForm({ ...kosongBeli(), purchase_date: form.purchase_date, cash_account: form.cash_account }); setEditId(null)
        reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }
  const ubah = (r) => {
    setEditId(r.id)
    setForm({ purchase_date: r.purchase_date.slice(0, 10), item: r.item || '', quantity: r.quantity ? Number(r.quantity) : '', amount: Number(r.amount), vendor: r.vendor || '', description: r.description || '', cash_account: r.cash_account || '1101' })
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }
  const hapus = (r) => run({ title: 'Hapus pembelian perlengkapan ini?', danger: true, okLabel: 'Ya, hapus', rows: ringkas(r, nama(r)), message: 'Jurnalnya ikut dihapus.' }, async () => {
    setError('')
    try { await api.delete(`/supplies/${r.id}`); setOk('Pembelian perlengkapan dan jurnalnya sudah dihapus.'); reload() } catch (err) { setError(errorMessage(err)) }
  })

  return (
    <>
      <Card title={editId ? 'Ubah pembelian perlengkapan' : 'Beli perlengkapan'}>
        <form onSubmit={submit} className="grid gap-4 md:grid-cols-4">
          <Input label="Tanggal" type="date" value={form.purchase_date} onChange={(e) => setForm({ ...form, purchase_date: e.target.value })} required />
          <MasterSelect group="barang_perlengkapan" label="Barang" value={form.item} onChange={(v) => setForm({ ...form, item: v })} />
          <Input label={`Jumlah${satuan ? ` (${satuan})` : ''}`} type="number" min="0.01" step="0.01" value={form.quantity} onChange={(e) => setForm({ ...form, quantity: e.target.value })} required />
          <MoneyInput label="Total harga" value={form.amount} onChange={(v) => setForm({ ...form, amount: v })} required hint={hargaSatuan ? `${rpSatuan(hargaSatuan)} per ${satuan || 'satuan'}` : undefined} />
          <Input label="Toko (opsional)" value={form.vendor} onChange={(e) => setForm({ ...form, vendor: e.target.value })} />
          <CashSelect value={form.cash_account} onChange={(v) => setForm({ ...form, cash_account: v })} />
          <Input label="Keterangan (opsional)" value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} className="md:col-span-2" />
          <div className="flex items-end justify-end gap-2 md:col-span-4">
            {editId && <Button type="button" variant="secondary" onClick={() => { setEditId(null); setForm(kosongBeli()) }}>Batal ubah</Button>}
            <Button disabled={busy}>{busy ? 'Menyimpan...' : editId ? 'Simpan perubahan' : 'Simpan pembelian'}</Button>
          </div>
        </form>
      </Card>
      <Card title="Riwayat pembelian" className="mt-6">
        <Table
          columns={[
            { key: 'purchase_date', label: 'Tanggal', render: (r) => tanggal(r.purchase_date) },
            { key: 'item', label: 'Barang', render: nama },
            { key: 'quantity', label: 'Jumlah', render: (r) => (r.quantity ? `${jml(r.quantity)} ${r.unit}` : '-') },
            { key: 'harga', label: 'Harga satuan', right: true, render: (r) => (Number(r.quantity) > 0 ? rpSatuan(Number(r.amount) / Number(r.quantity)) : '-') },
            { key: 'amount', label: 'Total', right: true, render: (r) => rupiah(r.amount) },
            { key: 'vendor', label: 'Toko', render: (r) => r.vendor || '-' },
            { key: 'aksi', label: '', render: (r) => <RowActions date={r.purchase_date} disabled={busy} onEdit={() => ubah(r)} onDelete={() => hapus(r)} /> },
          ]}
          rows={data?.purchases}
          empty="Belum ada pembelian perlengkapan."
        />
      </Card>
    </>
  )
}

/* ------------------------------------------------------------------ */
function Pemakaian({ data, setError, setOk, reload }) {
  const [form, setForm] = useState(kosongPakai())
  const [editId, setEditId] = useState(null)
  const { busy, run } = useSave()
  const { find } = useMaster()
  const satuan = find('barang_perlengkapan', form.item)?.unit || ''

  const submit = (e) => {
    e.preventDefault(); setError('')
    const payload = { ...form, motorcycle_id: form.motorcycle_id || null }
    run(null, async () => {
      try {
        if (editId) await api.put(`/supplies/usages/${editId}`, payload)
        else await api.post('/supplies/usages', payload)
        setOk(editId ? 'Catatan pemakaian diubah.' : 'Pemakaian tercatat. Tidak ada jurnal, nilainya dibebankan saat hitung fisik akhir bulan.')
        setForm({ ...kosongPakai(), usage_date: form.usage_date }); setEditId(null)
        reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }
  const ubah = (r) => {
    setEditId(r.id)
    setForm({ usage_date: r.usage_date.slice(0, 10), item: r.item, quantity: Number(r.quantity), motorcycle_id: r.motorcycle_id ? String(r.motorcycle_id) : '', notes: r.notes || '' })
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }
  const hapus = (r) => run({ title: 'Hapus catatan pemakaian ini?', danger: true, okLabel: 'Ya, hapus', rows: [['Tanggal', tanggal(r.usage_date)], ['Barang', r.item_label], ['Jumlah', `${jml(r.quantity)} ${r.unit}`]] }, async () => {
    setError('')
    try { await api.delete(`/supplies/usages/${r.id}`); setOk('Catatan pemakaian dihapus.'); reload() } catch (err) { setError(errorMessage(err)) }
  })

  return (
    <>
      <Card title={editId ? 'Ubah catatan pemakaian' : 'Catat pemakaian'}>
        <form onSubmit={submit} className="grid gap-4 md:grid-cols-4">
          <Input label="Tanggal" type="date" value={form.usage_date} onChange={(e) => setForm({ ...form, usage_date: e.target.value })} required />
          <MasterSelect group="barang_perlengkapan" label="Barang" value={form.item} onChange={(v) => setForm({ ...form, item: v })} />
          <Input label={`Jumlah dipakai${satuan ? ` (${satuan})` : ''}`} type="number" min="0.01" step="0.01" value={form.quantity} onChange={(e) => setForm({ ...form, quantity: e.target.value })} required />
          <MotorPicker label="Untuk motor (opsional)" value={form.motorcycle_id} onChange={(v) => setForm({ ...form, motorcycle_id: v })} required={false} />
          <Input label="Keterangan (opsional)" value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} className="md:col-span-3" />
          <div className="flex items-end justify-end gap-2">
            {editId && <Button type="button" variant="secondary" onClick={() => { setEditId(null); setForm(kosongPakai()) }}>Batal ubah</Button>}
            <Button disabled={busy}>{busy ? 'Menyimpan...' : editId ? 'Simpan perubahan' : 'Simpan pemakaian'}</Button>
          </div>
        </form>
      </Card>
      <Card title="Riwayat pemakaian" className="mt-6">
        <Table
          columns={[
            { key: 'usage_date', label: 'Tanggal', render: (r) => tanggal(r.usage_date) },
            { key: 'item', label: 'Barang', render: (r) => r.item_label },
            { key: 'quantity', label: 'Jumlah', render: (r) => `${jml(r.quantity)} ${r.unit}` },
            { key: 'motor', label: 'Untuk', render: (r) => (r.motorcycle ? `${r.motorcycle.vehicle_code} ${r.motorcycle.brand} ${r.motorcycle.model}` : 'Umum') },
            { key: 'notes', label: 'Keterangan', render: (r) => r.notes || '-' },
            { key: 'aksi', label: '', render: (r) => <RowActions disabled={busy} onEdit={() => ubah(r)} onDelete={() => hapus(r)} /> },
          ]}
          rows={data?.usages}
          empty="Belum ada catatan pemakaian."
        />
      </Card>
    </>
  )
}

/* ------------------------------------------------------------------ */
function HitungFisik({ data, setError, setOk, reload }) {
  const [date, setDate] = useState(today())
  const [isi, setIsi] = useState({}) // item => { quantity, value } yang diubah pengguna
  const [notes, setNotes] = useState('')
  const preview = useFetch('/supplies/count-preview', { date })
  const { busy, run } = useSave()
  const items = preview.data?.items || []

  // Sisa fisik otomatis sama dengan sisa catatan; cukup diubah bila hasil cek gudang berbeda
  const qty = (it) => {
    const r = isi[it.item]
    if (r && r.quantity !== undefined) return r.quantity
    return Number(it.estimated_quantity) > 0 ? Number(it.estimated_quantity) : ''
  }
  const nilai = (it) => {
    const q = qty(it)
    if (q === '') return null
    const v = isi[it.item]?.value
    if (v !== null && v !== undefined && v !== '') return Number(v)
    return Math.round(Number(q) * Number(it.unit_price))
  }
  const terisi = items.filter((it) => qty(it) !== '')
  const totalFisik = terisi.reduce((t, it) => t + (nilai(it) || 0), 0)
  const buku = Number(preview.data?.book_value || 0)
  const beban = buku - totalFisik
  const set = (item, patch) => setIsi((s) => ({ ...s, [item]: { ...s[item], ...patch } }))
  const sudahAda = (data?.counts || []).some((c) => c.period === date.slice(0, 7))

  const simpan = (e) => {
    e.preventDefault(); setError('')
    if (terisi.length === 0) { setError('Belum ada barang yang bisa dihitung.'); return }
    run({
      title: 'Simpan hitung fisik dan jurnal penyesuaian?',
      rows: [['Tanggal', tanggal(date)], ['Saldo buku', rupiah(buku)], ['Nilai sisa fisik', rupiah(totalFisik)], ['Beban perlengkapan', rupiah(beban)], ['Jurnal', 'Beban Perlengkapan (debit) / Perlengkapan (kredit)']],
      message: 'Setelah disimpan, pembelian perlengkapan sampai tanggal ini terkunci.',
    }, async () => {
      try {
        await api.post('/supplies/counts', {
          count_date: date, notes,
          items: terisi.map((it) => {
            const v = isi[it.item]?.value
            return { item: it.item, quantity: Number(qty(it)), value: v === null || v === undefined || v === '' ? null : Number(v) }
          }),
        })
        setOk('Hitung fisik tersimpan dan jurnal penyesuaian sudah dibuat.')
        setIsi({}); setNotes('')
        reload(); preview.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }
  const hapus = (c) => run({ title: `Hapus hitung fisik ${c.count_number}?`, danger: true, okLabel: 'Ya, hapus', message: 'Jurnal penyesuaiannya ikut dihapus dan pembelian di bulan itu bisa diubah lagi.' }, async () => {
    setError('')
    try { await api.delete(`/supplies/counts/${c.id}`); setOk('Hitung fisik dan jurnalnya sudah dihapus.'); reload(); preview.reload() } catch (err) { setError(errorMessage(err)) }
  })

  const th = 'py-2 pr-3 text-right'
  return (
    <>
      <Card title="Stok perlengkapan dan hitung fisik">
        <form onSubmit={simpan}>
          <div className="mb-4 grid gap-4 md:grid-cols-3">
            <Input label="Tanggal hitung (akhir bulan)" type="date" value={date} onChange={(e) => { setDate(e.target.value); setIsi({}) }} required />
            <Input label="Catatan (opsional)" value={notes} onChange={(e) => setNotes(e.target.value)} className="md:col-span-2" />
          </div>
          <Alert>{preview.error}</Alert>
          {preview.loading ? <Loading /> : (
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-slate-200 text-left text-xs uppercase text-slate-500">
                    <th className="py-2 pr-3">Barang</th>
                    <th className={th}>Sisa awal</th>
                    <th className={th}>Dibeli</th>
                    <th className={th}>Dipakai</th>
                    <th className={th}>Sisa catatan</th>
                    <th className="py-2 pr-3">Sisa fisik</th>
                    <th className={th}>Harga beli terakhir</th>
                    <th className="py-2">Nilai sisa</th>
                  </tr>
                </thead>
                <tbody>
                  {items.length === 0 && <tr><td colSpan={8} className="py-6 text-center text-slate-400">Belum ada barang perlengkapan. Tambahkan lewat tab Pembelian atau menu Pengaturan.</td></tr>}
                  {items.map((it) => {
                    const q = qty(it)
                    const selisih = q === '' ? 0 : Number(q) - Number(it.estimated_quantity)
                    return (
                      <tr key={it.item} className="border-b border-slate-100 align-top">
                        <td className="py-2 pr-3 font-medium">{it.label}</td>
                        <td className="py-2 pr-3 text-right text-slate-500">{jml(it.opening_quantity)}</td>
                        <td className="py-2 pr-3 text-right text-emerald-700">+{jml(it.purchased_quantity)}</td>
                        <td className="py-2 pr-3 text-right text-rose-600">-{jml(it.used_quantity)}</td>
                        <td className="py-2 pr-3 text-right font-semibold">{jml(it.estimated_quantity)} {it.unit}</td>
                        <td className="py-2 pr-3">
                          <div className="flex items-center gap-2">
                            <input type="number" min="0" step="0.01" className="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-sm"
                              value={q} onChange={(e) => set(it.item, { quantity: e.target.value })} />
                            <span className="text-xs text-slate-500">{it.unit}</span>
                          </div>
                          {selisih !== 0 && <p className="mt-1 text-xs text-amber-700">selisih {selisih > 0 ? '+' : ''}{jml(selisih)} {it.unit}</p>}
                        </td>
                        <td className="py-2 pr-3 text-right">{rpSatuan(it.unit_price)}</td>
                        <td className="py-2">
                          <MoneyInput value={nilai(it) ?? ''} onChange={(v) => set(it.item, { value: v })} placeholder="otomatis" className="w-36" />
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          )}
          <div className="mt-4 grid gap-3 rounded-lg bg-slate-50 p-4 text-sm md:grid-cols-3">
            <div><p className="text-xs text-slate-500">Saldo perlengkapan di buku</p><p className="font-semibold">{rupiah(buku)}</p></div>
            <div><p className="text-xs text-slate-500">Nilai sisa fisik</p><p className="font-semibold">{rupiah(totalFisik)}</p></div>
            <div><p className="text-xs text-slate-500">Beban perlengkapan (terpakai)</p><p className={`font-semibold ${beban < 0 ? 'text-rose-600' : 'text-violet-700'}`}>{rupiah(beban)}</p></div>
          </div>
          {beban < 0 && <p className="mt-2 text-xs text-rose-600">Nilai sisa fisik lebih besar dari saldo buku. Periksa jumlah atau nilai, atau catat dulu pembelian yang belum masuk.</p>}
          {sudahAda && <p className="mt-2 text-xs text-amber-700">Bulan ini sudah dihitung fisik. Hapus dulu hitung fisiknya di riwayat bila ingin mengulang.</p>}
          <div className="mt-4 flex justify-end"><Button disabled={busy || beban < 0 || sudahAda}>{busy ? 'Menyimpan...' : 'Simpan hitung fisik'}</Button></div>
        </form>
      </Card>
      <Card title="Riwayat hitung fisik" className="mt-6">
        <Table
          columns={[
            { key: 'count_number', label: 'No.' },
            { key: 'count_date', label: 'Tanggal', render: (r) => tanggal(r.count_date) },
            { key: 'book_value', label: 'Saldo buku', right: true, render: (r) => rupiah(r.book_value) },
            { key: 'counted_value', label: 'Nilai sisa fisik', right: true, render: (r) => rupiah(r.counted_value) },
            { key: 'expense_amount', label: 'Beban perlengkapan', right: true, render: (r) => rupiah(r.expense_amount) },
            { key: 'aksi', label: '', render: (r) => (r.count_date?.slice(0, 10) === data?.last_count_date?.slice(0, 10) ? <RowActions date={r.count_date} disabled={busy} onDelete={() => hapus(r)} /> : null) },
          ]}
          rows={data?.counts}
          empty="Belum ada hitung fisik."
        />
      </Card>
    </>
  )
}
