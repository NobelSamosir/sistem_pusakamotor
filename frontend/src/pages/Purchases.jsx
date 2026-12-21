import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import api, { errorMessage } from '../lib/api'
import useFetch from '../lib/useFetch'
import { rupiah, tanggal, today } from '../lib/format'
import MotorFields, { emptyMotor, motorPayload } from '../components/MotorFields'
import IdentityFields, { emptyIdentity as emptyParty, identityPayload } from '../components/IdentityFields'
import { RowActions, useSave } from '../components/confirm'
import PhotoPicker from '../components/PhotoPicker'
import CashSelect from '../components/CashSelect'
import useCashAccounts from '../lib/useCashAccounts'
import { Alert, Button, Card, Input, MoneyInput, PageHeader, Pagination, Table, Textarea } from '../components/ui'

const STOK_AWAL = { value: 'saldo_awal', label: 'Stok awal (tanpa kas)' }
// Nilai pilihan: kode akun kas/bank, atau saldo_awal
const bayar = (v) => (v === 'saldo_awal' ? { payment_method: 'saldo_awal' } : { payment_method: v === '1101' ? 'tunai' : 'transfer', cash_account: v || '1101' })
const emptyIdentity = { frame_number: '', engine_number: '', license_plate: '', bpkb_number: '', color: '', condition_notes: '' }

export default function Purchases() {
  const navigate = useNavigate()
  const navState = useLocation().state
  const kas = useCashAccounts()
  const fromDss = navState?.stokAwal ? null : navState // dikirim dari halaman Rekomendasi Harga (DSS beli)
  const [motor, setMotor] = useState(fromDss?.motor || emptyMotor)
  const [ident, setIdent] = useState(emptyIdentity)
  const [form, setForm] = useState({
    // Dari DSS beli: harga beli = harga penawaran dikurangi perkiraan biaya (uang yang dibayar ke penjual)
    purchase_date: today(), purchase_price: fromDss?.price ? Math.max(Number(fromDss.price) - Number(fromDss.deduction || 0), 0) : '', payment_method: navState?.stokAwal ? 'saldo_awal' : '1101', notes: '',
  })
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')
  const [edit, setEdit] = useState(null)
  const { busy, run } = useSave()
  const [page, setPage] = useState(1)
  const list = useFetch('/purchases', { page })

  const setI = (k) => (e) => setIdent({ ...ident, [k]: e.target.value })
  const [seller, setSeller] = useState(emptyParty)
  const [foto, setFoto] = useState(null)
  const harga = Number(form.purchase_price || 0)

  const submit = (e) => {
    e.preventDefault(); setError('')
    run({
      title: 'Simpan pembelian ini?',
      rows: [
        ['Unit', `${motor.brand || ''} ${motor.model || ''} ${motor.year || ''}`],
        ['Nomor rangka', ident.frame_number],
        ['Penjual', seller.name],
        ['Harga beli', rupiah(harga)],
        ['Dibayar lewat', form.payment_method === 'saldo_awal' ? STOK_AWAL.label : kas.name(form.payment_method)],
      ],
    }, async () => {
    try {
      const { data } = await api.post('/purchases', {
        motorcycle: { ...motorPayload(motor), ...ident },
        seller: identityPayload(seller),
        purchase_date: form.purchase_date,
        purchase_price: harga,
        ...bayar(form.payment_method),
        notes: form.notes,
        recommendation_id: fromDss?.recommendationId || null,
      })
      let fotoGagal = ''
      if (foto) {
        try {
          const body = new FormData(); body.append('photo', foto)
          await api.post(`/motorcycles/${data.motorcycle_id}/photo`, body, { headers: { 'Content-Type': 'multipart/form-data' } })
        } catch (err) { fotoGagal = errorMessage(err) }
      }
      navigate(`/motor/${data.motorcycle_id}`, { state: fotoGagal ? { fotoGagal } : undefined })
    } catch (err) { setError(errorMessage(err)) }
    })
  }

  const ubah = (r) => {
    setEdit({
      id: r.id, number: r.purchase_number, unit: `${r.motorcycle.vehicle_code} · ${r.motorcycle.brand} ${r.motorcycle.model} ${r.motorcycle.year}`,
      purchase_date: r.purchase_date.slice(0, 10), purchase_price: Number(r.purchase_price), payment_method: r.payment_method === 'saldo_awal' ? 'saldo_awal' : (r.cash_account || '1101'), notes: r.notes || '',
      seller: r.supplier ? { ...emptyParty, id: r.supplier_id, name: r.supplier.supplier_name, phone: r.supplier.phone || '', id_number: r.supplier.id_number || '', address: r.supplier.address || '' } : emptyParty,
    })
    setOk(''); setError('')
    setTimeout(() => document.getElementById('form-ubah-beli')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 50)
  }

  const simpanUbah = (e) => {
    e.preventDefault(); setError('')
    const paid = Number(edit.purchase_price || 0)
    run({ title: `Simpan perubahan ${edit.number}?`, rows: [['Unit', edit.unit], ['Penjual', edit.seller.name], ['Harga beli', rupiah(paid)]], message: 'Jurnal pembelian dan HPP unit ikut disesuaikan.' }, async () => {
      try {
        await api.put(`/purchases/${edit.id}`, {
          purchase_date: edit.purchase_date, purchase_price: paid,
          ...bayar(edit.payment_method), notes: edit.notes, seller: identityPayload(edit.seller),
        })
        setOk('Pembelian diubah dan jurnalnya disesuaikan.'); setEdit(null); list.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }

  const hapus = (r) => run({
    title: 'Hapus pembelian ini?', danger: true, okLabel: 'Ya, hapus',
    rows: [['No.', r.purchase_number], ['Unit', `${r.motorcycle.brand} ${r.motorcycle.model} ${r.motorcycle.year}`], ['Penjual', r.supplier?.supplier_name], ['Harga beli', rupiah(r.purchase_price)]],
    message: 'Data motor dan jurnal pembeliannya ikut dihapus. Hanya bisa bila motor belum dijual dan belum punya uang muka atau biaya.',
  }, async () => {
    setError('')
    try { await api.delete(`/purchases/${r.id}`); setOk('Pembelian, data motor, dan jurnalnya sudah dihapus.'); if (edit?.id === r.id) setEdit(null); list.reload() } catch (err) { setError(errorMessage(err)) }
  })

  return (
    <div>
      <PageHeader title="Pembelian Motor" />
      {fromDss && (
        <Alert type="info">
          Data diisi dari hasil DSS beli ({fromDss.status}). Lengkapi nomor rangka, nomor mesin, dan pemasok, lalu simpan.
        </Alert>
      )}
      <form onSubmit={submit} className="space-y-6">
        <Card title="Identitas unit">
          <div className="grid gap-4 md:grid-cols-3">
            <Input label="Nomor rangka" value={ident.frame_number} onChange={setI('frame_number')} required hint="Otomatis jadi huruf besar tanpa spasi" />
            <Input label="Nomor mesin" value={ident.engine_number} onChange={setI('engine_number')} required />
            <Input label="Nomor polisi" value={ident.license_plate} onChange={setI('license_plate')} />
            <Input label="Nomor BPKB" value={ident.bpkb_number} onChange={setI('bpkb_number')} />
            <Input label="Warna" value={ident.color} onChange={setI('color')} />
            <Textarea label="Catatan kondisi" value={ident.condition_notes} onChange={setI('condition_notes')} />
            <PhotoPicker className="md:col-span-3" file={foto} onPick={setFoto} onRemove={() => setFoto(null)} onError={setError} />
          </div>
        </Card>
        <Card title="Karakteristik motor (fitur model)">
          <MotorFields value={motor} onChange={setMotor} />
        </Card>
        <Card title="Transaksi pembelian">
          <Alert>{error}</Alert>
          <div className="grid gap-4 md:grid-cols-2">
            <div className="md:col-span-2">
              <IdentityFields kind="supplier" title="Identitas penjual" value={seller} onChange={setSeller} />
            </div>
            <Input label="Tanggal beli" type="date" value={form.purchase_date} onChange={(e) => setForm({ ...form, purchase_date: e.target.value })} required />
            <MoneyInput label="Harga beli" value={form.purchase_price} onChange={(v) => setForm({ ...form, purchase_price: v })} required />
            <CashSelect extra={[STOK_AWAL]} value={form.payment_method} onChange={(v) => setForm({ ...form, payment_method: v })} />
            <Textarea label="Keterangan" className="md:col-span-2" value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} />
          </div>
          <div className="mt-5 flex justify-end">
            <Button disabled={busy}>{busy ? 'Menyimpan...' : 'Simpan pembelian'}</Button>
          </div>
        </Card>
      </form>

      {edit && (
        <div id="form-ubah-beli"><Card title={`Ubah pembelian ${edit.number}`} className="mt-6 ring-2 ring-teal-200">
          <form onSubmit={simpanUbah} className="grid gap-4 md:grid-cols-2">
            <Input label="Unit" value={edit.unit} readOnly disabled className="md:col-span-2" />
            <div className="md:col-span-2"><IdentityFields kind="supplier" title="Identitas penjual" value={edit.seller} onChange={(v) => setEdit({ ...edit, seller: v })} /></div>
            <Input label="Tanggal beli" type="date" value={edit.purchase_date} onChange={(e) => setEdit({ ...edit, purchase_date: e.target.value })} required />
            <MoneyInput label="Harga beli" value={edit.purchase_price} onChange={(v) => setEdit({ ...edit, purchase_price: v })} required />
            <CashSelect extra={[STOK_AWAL]} value={edit.payment_method} onChange={(v) => setEdit({ ...edit, payment_method: v })} />
            <Textarea label="Keterangan" value={edit.notes} onChange={(e) => setEdit({ ...edit, notes: e.target.value })} />
            <div className="md:col-span-2 flex justify-end gap-2">
              <Button type="button" variant="secondary" onClick={() => setEdit(null)}>Batal ubah</Button>
              <Button disabled={busy}>{busy ? 'Menyimpan...' : 'Simpan perubahan'}</Button>
            </div>
          </form>
        </Card></div>
      )}

      <Card title="Riwayat pembelian" className="mt-6">
        {!edit && <><Alert>{error}</Alert><Alert type="success">{ok}</Alert></>}
        {edit && <Alert>{error}</Alert>}
        <Table
          columns={[
            { key: 'purchase_number', label: 'No.' },
            { key: 'purchase_date', label: 'Tanggal', render: (r) => tanggal(r.purchase_date) },
            { key: 'unit', label: 'Unit', render: (r) => <Link className="text-teal-700" to={`/motor/${r.motorcycle_id}`}>{r.motorcycle.brand} {r.motorcycle.model} {r.motorcycle.year}</Link> },
            { key: 'supplier', label: 'Penjual', render: (r) => <>{r.supplier?.supplier_name}{r.payment_method === 'saldo_awal' && <span className="ml-2 rounded-full bg-violet-100 px-2 py-0.5 text-xs text-violet-700">Stok awal</span>}</> },
            { key: 'purchase_price', label: 'Harga beli', right: true, render: (r) => rupiah(r.purchase_price) },
            { key: 'aksi', label: '', render: (r) => (r.payment_method === 'tukar_tambah'
              ? <span className="text-xs text-amber-700">Dari tukar tambah</span>
              : <RowActions date={r.purchase_date} disabled={busy} onEdit={r.motorcycle.status !== 'terjual' ? () => ubah(r) : null} onDelete={r.motorcycle.status !== 'terjual' ? () => hapus(r) : null} />) },
          ]}
          rows={list.data?.data}
        />
        <Pagination meta={list.data} onPage={setPage} />
      </Card>
    </div>
  )
}
