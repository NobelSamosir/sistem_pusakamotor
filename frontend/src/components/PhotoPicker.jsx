import { useEffect, useRef, useState } from 'react'
import { Button } from './ui'

const MAKS = 5 * 1024 * 1024
const JENIS = ['image/jpeg', 'image/png', 'image/webp']

/** Cek file gambar sebelum diunggah. Mengembalikan pesan salah, atau '' bila aman. */
export const cekFoto = (f) => {
  if (!JENIS.includes(f.type)) return 'Foto harus berupa gambar JPG, PNG, atau WEBP.'
  if (f.size > MAKS) return 'Ukuran foto paling besar 5 MB.'
  return ''
}

/** Kotak foto motor: pratinjau, tombol pilih atau ganti, dan hapus. */
export default function PhotoPicker({ file, url, onPick, onRemove, onError, busy, className = '' }) {
  const ref = useRef(null)
  const [preview, setPreview] = useState(null)
  useEffect(() => {
    if (!file) { setPreview(null); return undefined }
    const u = URL.createObjectURL(file)
    setPreview(u)
    return () => URL.revokeObjectURL(u)
  }, [file])
  const gambar = preview || url

  const pilih = (f) => {
    if (ref.current) ref.current.value = ''
    if (!f) return
    const salah = cekFoto(f)
    if (salah) { onError?.(salah); return }
    onError?.('')
    onPick(f)
  }

  return (
    <div className={className}>
      <p className="mb-1 text-sm font-medium text-slate-700">Foto motor</p>
      <div className="flex items-center gap-4">
        <div className="flex h-28 w-40 items-center justify-center overflow-hidden rounded-lg border border-dashed border-slate-300 bg-slate-50">
          {gambar ? <img src={gambar} alt="Foto motor" className="h-full w-full object-cover" /> : <span className="text-xs text-slate-400">Belum ada foto</span>}
        </div>
        <div className="flex flex-col gap-2">
          <input ref={ref} type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={(e) => pilih(e.target.files?.[0])} />
          <Button type="button" variant="secondary" disabled={busy} onClick={() => ref.current?.click()}>{busy ? 'Mengunggah...' : gambar ? 'Ganti foto' : 'Pilih foto'}</Button>
          {gambar && onRemove && <Button type="button" variant="secondary" disabled={busy} onClick={onRemove}>Hapus foto</Button>}
        </div>
      </div>
    </div>
  )
}
