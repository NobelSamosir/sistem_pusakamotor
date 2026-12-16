import { useState } from 'react'
import { errorMessage } from '../lib/api'
import useMaster from '../lib/useMaster'
import { Button, Input, Select } from './ui'

const NAMA = {
  merek: 'merek', model: 'model', leasing: 'leasing', kategori_biaya: 'kategori', kategori_beban: 'kategori',
  jenis_pendapatan: 'jenis pendapatan', satuan: 'satuan', barang_perlengkapan: 'barang',
}

/**
 * Dropdown dari data master dengan tombol "+ Tambah" untuk pilihan baru.
 * group: grup data master; parent: induk (merek untuk model); extra: isian tambahan saat menambah (misal unit).
 */
export default function MasterSelect({ group, label, value, onChange, parent, extra, required = true, hint, className, allowAdd = true, disabled, placeholder }) {
  const { list, add, loading } = useMaster()
  const [adding, setAdding] = useState(false)
  const [text, setText] = useState('')
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState(false)
  const [unit, setUnit] = useState('pcs') // satuan untuk barang perlengkapan baru

  const needParent = group === 'model' && !parent
  const options = list(group, group === 'model' ? parent || '' : undefined).map((o) => ({ value: o.value, label: o.label }))
  // Nilai lama yang tidak ada di daftar (misalnya sudah dinonaktifkan) tetap ditampilkan
  if (value && !options.some((o) => o.value === value)) options.unshift({ value, label: value })

  const simpan = async () => {
    if (!text.trim()) return
    setErr(''); setBusy(true)
    try {
      const o = await add({ group, label: text.trim(), parent: parent || null, ...(group === 'barang_perlengkapan' ? { unit } : {}), ...(extra || {}) })
      onChange(o.value)
      setAdding(false); setText('')
    } catch (e) { setErr(errorMessage(e)) } finally { setBusy(false) }
  }

  return (
    <div className={className}>
      <Select
        label={label}
        options={options}
        value={value || ''}
        onChange={(e) => onChange(e.target.value)}
        required={required}
        hint={hint}
        disabled={disabled || needParent}
        placeholder={needParent ? 'Pilih merek dulu' : loading ? 'Memuat...' : placeholder}
      />
      {allowAdd && !disabled && !needParent && (adding ? (
        <div className="mt-2 flex items-start gap-2">
          <Input
            className="flex-1"
            value={text}
            autoFocus
            placeholder={`Nama ${NAMA[group] || 'pilihan'} baru`}
            onChange={(e) => setText(e.target.value)}
            onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); simpan() } if (e.key === 'Escape') setAdding(false) }}
          />
          {group === 'barang_perlengkapan' && (
            <select className="mt-1 rounded-lg border border-slate-300 px-2 py-2 text-sm" value={unit} onChange={(e) => setUnit(e.target.value)} title="Satuan">
              {list('satuan').map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
            </select>
          )}
          <Button type="button" className="mt-1 px-3 py-2" disabled={busy || !text.trim()} onClick={simpan}>{busy ? '...' : 'Simpan'}</Button>
          <Button type="button" variant="secondary" className="mt-1 px-3 py-2" onClick={() => { setAdding(false); setErr('') }}>Batal</Button>
        </div>
      ) : (
        <button type="button" className="mt-1 text-xs font-medium text-teal-700 hover:underline" onClick={() => setAdding(true)}>
          + Tambah {NAMA[group] || 'pilihan'} baru
        </button>
      ))}
      {err && <p className="mt-1 text-xs text-rose-600">{err}</p>}
    </div>
  )
}
