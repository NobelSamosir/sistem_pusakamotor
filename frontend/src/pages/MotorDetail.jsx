import { useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import api, { errorMessage } from '../lib/api'
import MotorFields, { emptyMotor, motorPayload } from '../components/MotorFields'
import { useSave } from '../components/confirm'
import PhotoPicker from '../components/PhotoPicker'
import useFetch from '../lib/useFetch'
import { persen, rupiah, tanggal } from '../lib/format'
import { Alert, Badge, Button, Card, Input, Loading, PageHeader, Table, Textarea } from '../components/ui'

const IDENT = ['frame_number', 'engine_number', 'license_plate', 'bpkb_number', 'color', 'condition_notes']

const Row = ({ k, v }) => (
  <div className="flex justify-between border-b border-slate-100 py-2 text-sm">
    <span className="text-slate-500">{k}</span><span className="text-right font-medium text-slate-800">{v}</span>
  </div>
)

export default function MotorDetail() {
  const { id } = useParams()
  const { data: m, loading, error, reload } = useFetch(`/motorcycles/${id}`)
  const [edit, setEdit] = useState(null)
  const [msg, setMsg] = useState({ ok: '', err: '' })
  const { busy, run } = useSave()
  if (loading) return <Loading />
  if (error) return <Alert>{error}</Alert>

  const dok = [m.has_bpkb && 'BPKB', m.has_stnk && 'STNK', m.has_faktur && 'Faktur', m.has_buku_servis && 'Buku servis'].filter(Boolean).join(', ') || 'Tidak ada'
  const sold = m.status === 'terjual'
  const gone = sold
  const deposit = (m.deposits || []).find((x) => x.status === 'aktif')

  const mulaiUbah = () => {
    const v = {}
    Object.keys(emptyMotor).forEach((k) => { v[k] = m[k] ?? emptyMotor[k] })
    IDENT.forEach((k) => { v[k] = m[k] || '' })
    setEdit(v); setMsg({ ok: '', err: '' })
  }
  const setE = (k) => (e) => setEdit({ ...edit, [k]: e.target.value })
  const simpan = (e) => {
    e.preventDefault()
    run({ title: 'Simpan perubahan data motor?', rows: [['Unit', `${edit.brand} ${edit.model} ${edit.year}`], ['Nomor rangka', edit.frame_number], ['Nomor mesin', edit.engine_number]], message: 'Perubahan ini tidak mengubah jurnal.' }, async () => {
      try {
        const body = { ...motorPayload(edit) }
        IDENT.forEach((k) => { if (body[k] === '') body[k] = null })
        await api.put(`/motorcycles/${m.id}`, body)
        setEdit(null); setMsg({ ok: 'Data motor diubah.', err: '' }); reload()
      } catch (err) { setMsg({ ok: '', err: errorMessage(err) }) }
    })
  }

  return (
    <div>
      <PageHeader
        title={`${m.brand} ${m.model} ${m.year}`}
        subtitle={`${m.vehicle_code} · Nomor rangka ${m.frame_number}`}
        actions={!gone && (
          <>
            <Button variant="secondary" onClick={mulaiUbah}>Ubah data motor</Button>
            <Link to={`/biaya?motor=${m.id}`}><Button variant="secondary">+ Biaya</Button></Link>
            <Link to={`/rekomendasi?tab=jual&motor=${m.id}`}><Button variant="secondary">Rekomendasi harga jual</Button></Link>
            <Link to={`/penjualan?motor=${m.id}`}><Button>Catat penjualan</Button></Link>
          </>
        )}
      />
      <Alert>{msg.err}</Alert>
      <Alert type="success">{msg.ok}</Alert>
      {edit && (
        <Card title="Ubah data motor" className="mb-6 ring-2 ring-teal-200">
          <form onSubmit={simpan} className="space-y-5">
            <div className="grid gap-4 md:grid-cols-3">
              <Input label="Nomor rangka" value={edit.frame_number} onChange={setE('frame_number')} required />
              <Input label="Nomor mesin" value={edit.engine_number} onChange={setE('engine_number')} required />
              <Input label="Nomor polisi" value={edit.license_plate} onChange={setE('license_plate')} />
              <Input label="Nomor BPKB" value={edit.bpkb_number} onChange={setE('bpkb_number')} />
              <Input label="Warna" value={edit.color} onChange={setE('color')} />
              <Textarea label="Catatan kondisi" value={edit.condition_notes} onChange={setE('condition_notes')} />
            </div>
            <MotorFields value={edit} onChange={setEdit} />
            <div className="flex justify-end gap-2">
              <Button type="button" variant="secondary" onClick={() => setEdit(null)}>Batal ubah</Button>
              <Button disabled={busy}>{busy ? 'Menyimpan...' : 'Simpan perubahan'}</Button>
            </div>
          </form>
        </Card>
      )}
      {deposit && (
        <Alert type="warning">
          Dipesan {deposit.customer?.customer_name} dengan uang muka {rupiah(deposit.amount)} ({deposit.deposit_number}, {tanggal(deposit.deposit_date)}).
        </Alert>
      )}
      <div className="grid gap-6 lg:grid-cols-3">
        <Card title="Identitas dan karakteristik">
          <FotoMotor m={m} reload={reload} />
          <Row k="Status" v={<Badge>{m.status}</Badge>} />
          <Row k="Nomor mesin" v={m.engine_number} />
          <Row k="Nomor polisi" v={m.license_plate || '-'} />
          <Row k="Nomor BPKB" v={m.bpkb_number || '-'} />
          <Row k="Warna" v={m.color || '-'} />
          <Row k="Transmisi" v={m.transmission} />
          <Row k="Kapasitas mesin" v={m.engine_capacity} />
          <Row k="Tipe bodi" v={m.body_type} />
          <Row k="Jarak tempuh" v={`${Number(m.mileage).toLocaleString('id-ID')} km`} />
          <Row k="Kepemilikan" v={m.ownership_status} />
          <Row k="Dokumen" v={dok} />
        </Card>

        <Card title="HPP unit (identifikasi khusus)" className="lg:col-span-2">
          <Row k={`${m.purchase?.trade_in_sale ? 'Nilai tukar' : 'Harga beli'} (${tanggal(m.purchase?.purchase_date)}, dari ${m.purchase?.supplier?.supplier_name || '-'})`} v={rupiah(m.purchase?.purchase_price)} />
          {m.purchase?.trade_in_sale && (
            <p className="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
              Masuk lewat tukar tambah pada penjualan {m.purchase.trade_in_sale.sale_number}
              {m.purchase.trade_in_sale.motorcycle && <> (ditukar dengan <Link className="font-medium underline" to={`/motor/${m.purchase.trade_in_sale.motorcycle.id}`}>{m.purchase.trade_in_sale.motorcycle.vehicle_code} {m.purchase.trade_in_sale.motorcycle.brand} {m.purchase.trade_in_sale.motorcycle.model}</Link>)</>}.
            </p>
          )}
          <Table
            columns={[
              { key: 'cost_date', label: 'Tanggal', render: (r) => tanggal(r.cost_date) },
              { key: 'cost_category', label: 'Kategori' },
              { key: 'description', label: 'Keterangan', render: (r) => r.description || '-' },
              { key: 'hpp', label: 'Masuk HPP', render: (r) => (r.hpp_included ? 'Ya' : 'Tidak (beban)') },
              { key: 'amount', label: 'Nominal', right: true, render: (r) => rupiah(r.amount) },
            ]}
            rows={m.costs}
            empty="Belum ada biaya kendaraan."
          />
          <div className="mt-3 flex justify-between rounded-lg bg-teal-50 px-4 py-3 font-semibold text-teal-900">
            <span>HPP {sold ? 'saat dijual' : 'berjalan'}</span>
            <span>{rupiah(sold ? m.sale?.hpp_amount : m.hpp_current)}</span>
          </div>
          {sold && m.sale && (
            <div className="mt-4 grid gap-3 md:grid-cols-4">
              <div><p className="text-xs text-slate-500">Harga jual</p><p className="font-semibold">{rupiah(m.sale.sale_price)}</p></div>
              <div><p className="text-xs text-slate-500">Laba kotor</p><p className="font-semibold text-emerald-700">{rupiah(m.sale.gross_profit)}</p></div>
              <div><p className="text-xs text-slate-500">Untung dari modal</p><p className="font-semibold">{persen(m.sale.gross_profit / m.sale.hpp_amount)}</p></div>
              <div><p className="text-xs text-slate-500">Pembeli</p><p className="font-semibold">{m.sale.customer?.customer_name} · {tanggal(m.sale.sale_date)}</p></div>
              {m.sale.trade_in?.motorcycle && (
                <p className="md:col-span-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                  Tukar tambah: pelanggan menyerahkan <Link className="font-medium underline" to={`/motor/${m.sale.trade_in.motorcycle.id}`}>{m.sale.trade_in.motorcycle.vehicle_code} {m.sale.trade_in.motorcycle.brand} {m.sale.trade_in.motorcycle.model} {m.sale.trade_in.motorcycle.year}</Link> senilai {rupiah(m.sale.trade_in_value)}.
                </p>
              )}
              {m.prediction_check && (
                <div className={`md:col-span-4 grid gap-3 rounded-lg px-4 py-3 md:grid-cols-4 ${m.prediction_check.in_range ? 'bg-emerald-50' : 'bg-amber-50'}`}>
                  <div><p className="text-xs text-slate-500">Prediksi model</p><p className="font-semibold">{rupiah(m.prediction_check.predicted_price)}</p></div>
                  <div><p className="text-xs text-slate-500">Rentang prediksi</p><p className="font-semibold">{rupiah(m.prediction_check.lower_bound)} - {rupiah(m.prediction_check.upper_bound)}</p></div>
                  <div><p className="text-xs text-slate-500">Selisih dengan harga jual</p><p className="font-semibold">{Number(m.prediction_check.difference) < 0 ? '-' : '+'}{rupiah(Math.abs(Number(m.prediction_check.difference)))} ({persen(m.prediction_check.error_pct)})</p></div>
                  <div><p className="text-xs text-slate-500">Evaluasi</p><p className={`font-semibold ${m.prediction_check.in_range ? 'text-emerald-700' : 'text-amber-700'}`}>{m.prediction_check.in_range ? 'Dalam rentang' : 'Di luar rentang'}</p></div>
                </div>
              )}
              {m.sale.sale_type === 'kredit' && (
                <p className="md:col-span-4 text-sm text-sky-800">
                  Kredit melalui {m.sale.leasing_company}: DP {rupiah(m.sale.down_payment)}, dibiayai {rupiah(m.sale.financed_amount)}, pencairan {m.sale.disbursement_status}.
                </p>
              )}
            </div>
          )}
        </Card>
      </div>

      <Card title="Riwayat rekomendasi harga" className="mt-6">
        <Table
          columns={[
            { key: 'created_at', label: 'Tanggal', render: (r) => tanggal(r.created_at) },
            { key: 'recommendation_type', label: 'Jenis', render: (r) => (r.recommendation_type === 'jual' ? 'Harga jual' : 'Harga beli') },
            { key: 'target_markup', label: 'PL', render: (r) => persen(r.target_markup, 0) },
            { key: 'decision_status', label: 'Status', render: (r) => <Badge>{r.decision_status}</Badge> },
            { key: 'recommended_price', label: 'Rekomendasi', right: true, render: (r) => rupiah(r.recommended_price) },
          ]}
          rows={m.recommendations}
          empty="Belum ada rekomendasi untuk unit ini."
        />
      </Card>
    </div>
  )
}

/** Foto utama motor di halaman detail: unggah, ganti, atau hapus. */
function FotoMotor({ m, reload }) {
  const location = useLocation()
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState(location.state?.fotoGagal ? `Pembelian tersimpan, tetapi foto gagal diunggah: ${location.state.fotoGagal}` : '')
  const unggah = async (file) => {
    setBusy(true); setErr('')
    try {
      const body = new FormData(); body.append('photo', file)
      await api.post(`/motorcycles/${m.id}/photo`, body, { headers: { 'Content-Type': 'multipart/form-data' } })
      reload()
    } catch (e) { setErr(errorMessage(e)) } finally { setBusy(false) }
  }
  const hapus = async () => {
    setBusy(true); setErr('')
    try { await api.delete(`/motorcycles/${m.id}/photo`); reload() } catch (e) { setErr(errorMessage(e)) } finally { setBusy(false) }
  }
  return (
    <div className="mb-4">
      {m.photo_url && <img src={m.photo_url} alt={`${m.brand} ${m.model}`} className="mb-3 aspect-[4/3] w-full rounded-lg object-cover" />}
      <Alert>{err}</Alert>
      {m.photo_url ? (
        <div className="flex gap-2">
          <label className="cursor-pointer rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
            {busy ? 'Mengunggah...' : 'Ganti foto'}
            <input type="file" accept="image/jpeg,image/png,image/webp" className="hidden" disabled={busy} onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) unggah(f) }} />
          </label>
          <button type="button" disabled={busy} onClick={hapus} className="rounded-lg px-3 py-1.5 text-sm font-medium text-rose-600 hover:bg-rose-50">Hapus foto</button>
        </div>
      ) : (
        <PhotoPicker busy={busy} onPick={unggah} onError={setErr} />
      )}
    </div>
  )
}
