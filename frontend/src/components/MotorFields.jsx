import { Checkbox, Field, Input, Select } from './ui'
import useOptions from '../lib/useOptions'
import useMaster from '../lib/useMaster'
import MasterSelect from './MasterSelect'

export const emptyMotor = {
  brand: '', model: '', year: '', transmission: '', engine_capacity: '', body_type: '',
  mileage: '', ownership_status: '', has_bpkb: true, has_stnk: true, has_faktur: false, has_buku_servis: false,
}

/**
 * Karakteristik motor = fitur model (Tabel 3.3).
 * Pilihan diambil dari data latih supaya ejaannya sama persis.
 */
export default function MotorFields({ value, onChange }) {
  const { categories: c, error, loading, reload } = useOptions()
  const set = (k) => (e) => onChange({ ...value, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })
  const { find } = useMaster()
  // Merek atau model yang belum ada di data latih ML: prediksi tetap jalan tetapi diberi status Perlu cek manual
  const brandOpt = value.brand ? find('merek', value.brand) : null
  const modelOpt = value.model ? find('model', value.model, value.brand) : null
  const belumDikenal = (brandOpt && !brandOpt.ml_known) || (modelOpt && !modelOpt.ml_known)

  return (
    <div>
      {error && (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
          <span>{error}</span>
          <button type="button" onClick={reload} disabled={loading} className="rounded-md bg-amber-600 px-3 py-1.5 font-medium text-white hover:bg-amber-700 disabled:opacity-60">
            {loading ? 'Memuat...' : 'Coba lagi'}
          </button>
        </div>
      )}
      {!error && loading && <p className="mb-3 text-sm text-slate-500">Memuat daftar pilihan...</p>}
      <div className="grid gap-4 md:grid-cols-3">
        <MasterSelect group="merek" label="Merek" value={value.brand} onChange={(v) => onChange({ ...value, brand: v, model: v === value.brand ? value.model : '' })} />
        <MasterSelect group="model" label="Model" parent={value.brand} value={value.model} onChange={(v) => onChange({ ...value, model: v })} />
        <Input label="Tahun" type="number" min="1970" max={new Date().getFullYear() + 1} value={value.year} onChange={set('year')} required />
        <Select label="Transmisi" options={c.transmission} value={value.transmission} onChange={set('transmission')} required />
        <Select label="Kapasitas mesin" options={c.engine_capacity} value={value.engine_capacity} onChange={set('engine_capacity')} required />
        <Select label="Tipe bodi" options={c.body_type} value={value.body_type} onChange={set('body_type')} required />
        <Input label="Jarak tempuh (km)" type="number" min="0" value={value.mileage} onChange={set('mileage')} required />
        <Select label="Status kepemilikan" options={c.ownership_status} value={value.ownership_status} onChange={set('ownership_status')} required />
        <Field label="Dokumen">
          <div className="mt-2 grid grid-cols-2 gap-2 text-sm">
            <Checkbox label="BPKB" checked={value.has_bpkb} onChange={set('has_bpkb')} />
            <Checkbox label="STNK" checked={value.has_stnk} onChange={set('has_stnk')} />
            <Checkbox label="Faktur" checked={value.has_faktur} onChange={set('has_faktur')} />
            <Checkbox label="Buku servis" checked={value.has_buku_servis} onChange={set('has_buku_servis')} />
          </div>
        </Field>
      </div>
      {belumDikenal && (
        <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
          {modelOpt && !modelOpt.ml_known ? `Model ${value.model}` : `Merek ${value.brand}`} belum ada di data latih model ML. Prediksi harga tetap bisa dihitung, tetapi kurang akurat dan DSS akan memberi status Perlu cek manual.
        </p>
      )}
    </div>
  )
}

/** Ubah isian form menjadi angka/boolean yang diharapkan API. */
export function motorPayload(m) {
  return { ...m, year: Number(m.year), mileage: Number(m.mileage) }
}
