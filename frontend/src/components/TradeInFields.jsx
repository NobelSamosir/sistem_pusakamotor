import { useState } from 'react'
import api, { errorMessage } from '../lib/api'
import useOptions from '../lib/useOptions'
import { rupiah } from '../lib/format'
import MotorFields, { emptyMotor, motorPayload } from './MotorFields'
import { Button, Input, MoneyInput } from './ui'

export const emptyTradeIn = {
  ident: { frame_number: '', engine_number: '', license_plate: '', color: '' },
  motor: emptyMotor,
  value: '',
  rec: null, // hasil cek DSS beli
}

/** Data motor lama untuk dikirim ke server. */
export const tradeInPayload = (t) => ({
  motorcycle: { ...motorPayload(t.motor), ...t.ident },
  value: Number(t.value || 0),
  recommendation_id: t.rec?.id || null,
})

/**
 * Isian motor lama pelanggan pada penjualan tukar tambah:
 * identitas, karakteristik (sama seperti form pembelian), dan nilai tukar.
 * Tombol Cek nilai wajar memakai DSS beli untuk melihat batas nilai tukar.
 */
export default function TradeInFields({ value, onChange }) {
  const { defaultMarkup } = useOptions()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const set = (patch) => onChange({ ...value, ...patch })
  const setI = (k) => (e) => set({ ident: { ...value.ident, [k]: e.target.value } })
  const rec = value.rec
  const batas = rec ? Number(rec.rules?.max_paid_to_seller ?? rec.max_purchase_price ?? 0) : null
  const nilai = Number(value.value || 0)

  const cekDss = async () => {
    setBusy(true); setError('')
    try {
      const { data } = await api.post('/dss/purchase', {
        ...motorPayload(value.motor), target_markup: defaultMarkup, estimated_service_cost: 0, seller_deduction: 0, offer_price: null,
      })
      set({ rec: data })
    } catch (err) { setError(errorMessage(err)) } finally { setBusy(false) }
  }

  return (
    <div className="space-y-4 rounded-xl border border-amber-200 bg-amber-50/40 p-4">
      <p className="font-semibold text-slate-800">Motor lama pelanggan</p>
      <div className="grid gap-4 md:grid-cols-4">
        <Input label="Nomor rangka" value={value.ident.frame_number} onChange={setI('frame_number')} required />
        <Input label="Nomor mesin" value={value.ident.engine_number} onChange={setI('engine_number')} required />
        <Input label="Nomor polisi" value={value.ident.license_plate} onChange={setI('license_plate')} />
        <Input label="Warna" value={value.ident.color} onChange={setI('color')} />
      </div>
      <MotorFields value={value.motor} onChange={(motor) => set({ motor, rec: null })} />
      <div className="grid items-end gap-4 md:grid-cols-3">
        <MoneyInput label="Nilai tukar motor lama" value={value.value} onChange={(v) => set({ value: v })} required />
        <Button type="button" variant="secondary" disabled={busy || !value.motor.brand || !value.motor.model || !value.motor.year} onClick={cekDss}>
          {busy ? 'Menghitung...' : 'Cek nilai wajar (DSS)'}
        </Button>
      </div>
      {error && <p className="text-sm text-rose-600">{error}</p>}
      {rec && (
        <div className="grid gap-3 rounded-lg bg-white p-3 text-sm md:grid-cols-2">
          <div><p className="text-slate-500">Perkiraan harga pasar</p><p className="font-semibold">{rupiah(rec.prediction?.predicted_price)}</p></div>
          <div><p className="text-slate-500">Nilai tukar maksimal</p><p className="font-semibold text-teal-800">{rupiah(batas)}</p></div>
          {nilai > 0 && batas !== null && (
            <p className={`md:col-span-2 ${nilai > batas ? 'text-rose-600' : 'text-emerald-700'}`}>
              {nilai > batas ? `Nilai tukar ${rupiah(nilai)} melebihi batas DSS. Showroom berisiko untung tipis atau rugi saat menjual lagi.` : 'Nilai tukar masih di bawah batas DSS.'}
            </p>
          )}
          {rec.decision_status === 'Perlu cek manual' && <p className="md:col-span-2 text-amber-700">Perlu cek manual: {rec.notes}</p>}
        </div>
      )}
    </div>
  )
}
