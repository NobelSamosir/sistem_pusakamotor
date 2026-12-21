import { useEffect, useRef, useState } from 'react'
import api, { errorMessage } from '../lib/api'
import { useAuth } from '../lib/auth'
import { reloadShowroom } from '../lib/useShowroom'
import Logo from '../components/Logo'
import useFetch from '../lib/useFetch'
import useOptions from '../lib/useOptions'
import useMaster, { reloadMaster } from '../lib/useMaster'
import { useSave } from '../components/confirm'
import { Alert, Badge, Button, Card, Checkbox, Input, PageHeader, Pagination, Select, Table, Tabs, Textarea, useFlash } from '../components/ui'
import { monthStart, today } from '../lib/format'
import { reloadCashAccounts } from '../lib/useCashAccounts'

const GRUP = [
  { value: 'merek', label: 'Merek motor' },
  { value: 'model', label: 'Model motor' },
  { value: 'leasing', label: 'Perusahaan leasing' },
  { value: 'kategori_biaya', label: 'Kategori biaya kendaraan' },
  { value: 'kategori_beban', label: 'Kategori beban operasional' },
  { value: 'jenis_pendapatan', label: 'Jenis pendapatan lain' },
  { value: 'satuan', label: 'Satuan perlengkapan' },
  { value: 'barang_perlengkapan', label: 'Barang perlengkapan' },
]
// Grup yang namanya boleh diganti (yang tersimpan di transaksi adalah kodenya, bukan namanya)
const BISA_GANTI_NAMA = ['kategori_biaya', 'kategori_beban', 'jenis_pendapatan', 'barang_perlengkapan']
const GOLONGAN = [
  { value: 'aset', label: 'Aset (kode 1xxx)' },
  { value: 'kewajiban', label: 'Kewajiban (kode 2xxx)' },
  { value: 'ekuitas', label: 'Ekuitas (kode 3xxx)' },
  { value: 'pendapatan', label: 'Pendapatan (kode 4xxx)' },
  { value: 'beban', label: 'Beban (kode 6xxx)' },
]
const NAMA_GOLONGAN = { aset: 'Aset', kewajiban: 'Kewajiban', ekuitas: 'Ekuitas', pendapatan: 'Pendapatan', beban_pokok: 'Beban pokok', beban: 'Beban' }

export default function Settings() {
  const [tab, setTab] = useState('profil')
  return (
    <div>
      <PageHeader title="Pengaturan" />
      <Tabs
        tabs={[
          { value: 'profil', label: 'Profil showroom' },
          { value: 'master', label: 'Data master (dropdown)' },
          { value: 'akun', label: 'Kode rekening' },
          { value: 'saya', label: 'Akun dan kata sandi' },
          { value: 'riwayat', label: 'Riwayat aktivitas' },
          { value: 'cadangan', label: 'Cadangan data' },
        ]}
        value={tab}
        onChange={setTab}
      />
      {tab === 'profil' && <Profile />}
      {tab === 'master' && <MasterData />}
      {tab === 'akun' && <Accounts />}
      {tab === 'saya' && <MyAccount />}
      {tab === 'riwayat' && <ActivityLog />}
      {tab === 'cadangan' && <Backup />}
    </div>
  )
}

/* ------------------------------------------------------------------ */
/* Data master                                                          */
/* ------------------------------------------------------------------ */
function MasterData() {
  const [group, setGroup] = useState('merek')
  const [merek, setMerek] = useState('Honda')
  const list = useFetch('/master-options', { group })
  const accounts = useFetch('/accounts')
  const { list: masterList } = useMaster()
  const { busy, run } = useSave()
  const [error, setError] = useState('')
  const [ok, setOk] = useFlash()
  const [form, setForm] = useState({ label: '', account_code: '', unit: '' })
  const [rename, setRename] = useState(null) // { id, label }

  const butuhAkun = group === 'kategori_beban' || group === 'jenis_pendapatan'
  const jenisAkun = group === 'kategori_beban' ? 'beban' : 'pendapatan'
  const akunOptions = (accounts.data || [])
    .filter((a) => a.account_type === jenisAkun && a.is_active && a.account_code !== '4101')
    .map((a) => ({ value: a.account_code, label: `${a.account_code} ${a.account_name}` }))
  const satuanOptions = masterList('satuan').map((o) => ({ value: o.value, label: o.label }))
  // Hanya baris milik jenis data yang sedang dipilih (data jenis sebelumnya tidak ikut tampil saat memuat)
  const rows = (list.data || []).filter((r) => r.group === group && (group !== 'model' || r.parent === merek))
  const namaAkun = (code) => (accounts.data || []).find((a) => a.account_code === code)?.account_name

  const segarkan = async () => { list.reload(); await reloadMaster().catch(() => {}) }
  const aksi = async (fn, pesan) => {
    setError('')
    try { await fn(); setOk(pesan); await segarkan() } catch (e) { setError(errorMessage(e)) }
  }

  const tambah = (e) => {
    e.preventDefault()
    aksi(async () => {
      await api.post('/master-options', {
        group, label: form.label, parent: group === 'model' ? merek : null,
        account_code: butuhAkun ? form.account_code || null : null, unit: group === 'barang_perlengkapan' ? form.unit : null,
      })
      setForm({ label: '', account_code: '', unit: '' })
    }, `"${form.label}" ditambahkan.`)
  }
  const ubah = (r, data, pesan) => aksi(() => api.put(`/master-options/${r.id}`, data), pesan)
  const hapus = (r) => run({ title: `Hapus "${r.label}"?`, danger: true, okLabel: 'Ya, hapus', message: 'Hanya bisa untuk pilihan yang belum pernah dipakai transaksi.' },
    () => aksi(() => api.delete(`/master-options/${r.id}`), `"${r.label}" dihapus.`))

  const columns = [
    { key: 'label', label: 'Nama', render: (r) => (rename?.id === r.id ? (
      <span className="flex gap-2">
        <input className="w-48 rounded border border-slate-300 px-2 py-1 text-sm" value={rename.label} onChange={(e) => setRename({ ...rename, label: e.target.value })} />
        <Button className="px-2 py-1" onClick={() => { ubah(r, { label: rename.label }, 'Nama diubah.'); setRename(null) }}>Simpan</Button>
        <Button variant="secondary" className="px-2 py-1" onClick={() => setRename(null)}>Batal</Button>
      </span>
    ) : r.label) },
    ...(group === 'merek' || group === 'model' ? [{ key: 'ml_known', label: 'Dikenal model ML', render: (r) => (r.ml_known ? 'Ya' : <span className="text-amber-700">Belum (Perlu cek manual)</span>) }] : []),
    ...(butuhAkun ? [{ key: 'account_code', label: 'Akun', render: (r) => (
      <select className="rounded border border-slate-300 px-2 py-1 text-sm" value={r.account_code || ''} onChange={(e) => ubah(r, { account_code: e.target.value }, 'Akun kategori diubah. Transaksi berikutnya memakai akun ini.')}>
        {!r.account_code && <option value="">Pilih akun...</option>}
        {akunOptions.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
        {r.account_code && !akunOptions.some((o) => o.value === r.account_code) && <option value={r.account_code}>{r.account_code} {namaAkun(r.account_code) || ''}</option>}
      </select>
    ) }] : []),
    ...(group === 'barang_perlengkapan' ? [{ key: 'unit', label: 'Satuan' }] : []),
    { key: 'is_active', label: 'Status', render: (r) => <Badge>{r.is_active ? 'aktif' : 'nonaktif'}</Badge> },
    { key: 'is_used', label: 'Dipakai', render: (r) => (r.is_used ? 'Ya' : '-') },
    { key: 'aksi', label: '', render: (r) => (
      <span className="flex justify-end gap-1">
        {BISA_GANTI_NAMA.includes(group) && <button type="button" className="rounded px-2 py-1 text-xs font-medium text-teal-700 hover:bg-teal-50" onClick={() => setRename({ id: r.id, label: r.label })}>Ganti nama</button>}
        <button type="button" className="rounded px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100" onClick={() => ubah(r, { is_active: !r.is_active }, r.is_active ? `"${r.label}" dinonaktifkan.` : `"${r.label}" diaktifkan lagi.`)}>
          {r.is_active ? 'Nonaktifkan' : 'Aktifkan'}
        </button>
        {!r.is_used && <button type="button" disabled={busy} className="rounded px-2 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50" onClick={() => hapus(r)}>Hapus</button>}
      </span>
    ) },
  ]

  return (
    <Card>
      <div className="mb-4 grid gap-4 md:grid-cols-3">
        <Select label="Jenis data" options={GRUP} value={group} onChange={(e) => { setGroup(e.target.value); setRename(null) }} required />
        {group === 'model' && (
          <Select label="Merek" options={masterList('merek').map((o) => ({ value: o.value, label: o.label }))} value={merek} onChange={(e) => setMerek(e.target.value)} required />
        )}
      </div>
      <Alert>{error || list.error}</Alert>
      <Alert type="success">{ok}</Alert>

      <form onSubmit={tambah} className="mb-5 grid gap-3 rounded-lg bg-slate-50 p-4 md:grid-cols-4">
        <Input label={`Tambah ${GRUP.find((g) => g.value === group).label.toLowerCase()}${group === 'model' ? ` untuk ${merek}` : ''}`} value={form.label} onChange={(e) => setForm({ ...form, label: e.target.value })} required className="md:col-span-2" />
        {butuhAkun && <Select label="Dicatat ke akun" options={akunOptions} value={form.account_code} onChange={(e) => setForm({ ...form, account_code: e.target.value })} placeholder={jenisAkun === 'beban' ? '6101 Beban Operasional' : '4203 Pendapatan Lain-lain'} required={false} />}
        {group === 'barang_perlengkapan' && <Select label="Satuan" options={satuanOptions} value={form.unit} onChange={(e) => setForm({ ...form, unit: e.target.value })} required />}
        <div className="flex items-end"><Button disabled={busy}>Tambah</Button></div>
      </form>
      {list.loading && rows.length === 0 ? <p className="py-6 text-center text-sm text-slate-400">Memuat...</p> : <Table columns={columns} rows={rows} empty="Belum ada data." />}
    </Card>
  )
}

/* ------------------------------------------------------------------ */
/* Kode rekening                                                        */
/* ------------------------------------------------------------------ */
function Accounts() {
  const list = useFetch('/accounts')
  const [error, setError] = useState('')
  const [ok, setOk] = useFlash()
  const [form, setForm] = useState({ account_type: 'beban', account_code: '', account_name: '', is_bank: false })
  const [rename, setRename] = useState(null)
  const awal = { aset: '1', kewajiban: '2', ekuitas: '3', pendapatan: '4', beban: '6' }[form.account_type]

  const aksi = async (fn, pesan) => {
    setError('')
    try { await fn(); setOk(pesan); list.reload(); reloadCashAccounts() } catch (e) { setError(errorMessage(e)) }
  }
  const tambah = (e) => {
    e.preventDefault()
    aksi(async () => { await api.post('/accounts', { ...form, is_bank: form.account_type === 'aset' && form.is_bank }); setForm({ ...form, account_code: '', account_name: '', is_bank: false }) }, `Akun ${form.account_code} ${form.account_name} ditambahkan.`)
  }

  return (
    <Card>
      <Alert>{error}</Alert>
      <Alert type="success">{ok}</Alert>
      <form onSubmit={tambah} className="mb-5 grid gap-3 rounded-lg bg-slate-50 p-4 md:grid-cols-4">
        <Select label="Golongan" options={GOLONGAN} value={form.account_type} onChange={(e) => setForm({ ...form, account_type: e.target.value })} required />
        <Input label="Kode akun" value={form.account_code} onChange={(e) => setForm({ ...form, account_code: e.target.value.replace(/\D/g, '').slice(0, 4) })} placeholder={`${awal}xxx`} hint={`4 angka, diawali ${awal}`} required />
        <Input label="Nama akun" value={form.account_name} onChange={(e) => setForm({ ...form, account_name: e.target.value })} placeholder={form.is_bank ? 'Bank BCA' : 'Beban Gaji'} required />
        <div className="flex items-end justify-between gap-3">
          {form.account_type === 'aset' ? <span className="pb-2"><Checkbox label="Akun bank" checked={form.is_bank} onChange={(e) => setForm({ ...form, is_bank: e.target.checked })} /></span> : <span />}
          <Button>Tambah akun</Button>
        </div>
      </form>
      <Table
        columns={[
          { key: 'account_code', label: 'Kode' },
          { key: 'account_name', label: 'Nama akun', render: (r) => (rename?.id === r.id ? (
            <span className="flex gap-2">
              <input className="w-56 rounded border border-slate-300 px-2 py-1 text-sm" value={rename.name} onChange={(e) => setRename({ ...rename, name: e.target.value })} />
              <Button className="px-2 py-1" onClick={() => { aksi(() => api.put(`/accounts/${r.id}`, { account_name: rename.name }), 'Nama akun diubah.'); setRename(null) }}>Simpan</Button>
              <Button variant="secondary" className="px-2 py-1" onClick={() => setRename(null)}>Batal</Button>
            </span>
          ) : <>{r.account_name}{r.is_bank && <span className="ml-2 rounded-full bg-sky-100 px-2 py-0.5 text-xs text-sky-700">Bank</span>}</>) },
          { key: 'account_type', label: 'Golongan', render: (r) => NAMA_GOLONGAN[r.account_type] || r.account_type },
          { key: 'normal_balance', label: 'Saldo normal' },
          { key: 'is_core', label: 'Keterangan', render: (r) => [r.is_core && 'Akun inti', r.is_used && 'Sudah dipakai'].filter(Boolean).join(', ') || '-' },
          { key: 'is_active', label: 'Status', render: (r) => <Badge>{r.is_active ? 'aktif' : 'nonaktif'}</Badge> },
          { key: 'aksi', label: '', render: (r) => (
            <span className="flex justify-end gap-1">
              <button type="button" className="rounded px-2 py-1 text-xs font-medium text-teal-700 hover:bg-teal-50" onClick={() => setRename({ id: r.id, name: r.account_name })}>Ganti nama</button>
              {!r.is_core && (
                <button type="button" className="rounded px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100" onClick={() => aksi(() => api.put(`/accounts/${r.id}`, { is_active: !r.is_active }), r.is_active ? 'Akun dinonaktifkan.' : 'Akun diaktifkan lagi.')}>
                  {r.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                </button>
              )}
            </span>
          ) },
        ]}
        rows={list.data}
      />
    </Card>
  )
}

/* ------------------------------------------------------------------ */
/* Profil showroom                                                      */
/* ------------------------------------------------------------------ */
function Profile() {
  const { data, reload } = useFetch('/settings')
  const { categories: c, error: mlError } = useOptions()
  const [form, setForm] = useState(null)
  const [error, setError] = useState('')
  const [ok, setOk] = useFlash()
  const [busy, setBusy] = useState(false)
  const fileRef = useRef(null)
  const f = form || data
  const opsi = (list, current) => [...new Set([...(list || []), current].filter(Boolean))]
  const set = (patch) => setForm({ ...f, ...patch })

  const simpan = async (e) => {
    e.preventDefault(); setError('')
    try {
      await api.put('/settings/profile', f)
      setOk('Profil showroom disimpan.'); setForm(null); reload(); reloadShowroom()
    } catch (err) { setError(errorMessage(err)) }
  }
  const unggahLogo = async (file) => {
    if (!file) return
    setError(''); setBusy(true)
    try {
      const body = new FormData(); body.append('logo', file)
      await api.post('/settings/logo', body, { headers: { 'Content-Type': 'multipart/form-data' } })
      setOk('Logo disimpan.'); reload(); reloadShowroom()
    } catch (err) { setError(errorMessage(err)) } finally { setBusy(false); if (fileRef.current) fileRef.current.value = '' }
  }
  const hapusLogo = async () => {
    setError(''); setBusy(true)
    try { await api.delete('/settings/logo'); setOk('Logo dihapus.'); reload(); reloadShowroom() } catch (err) { setError(errorMessage(err)) } finally { setBusy(false) }
  }

  if (!f) return <Card><p className="text-sm text-slate-500">Memuat...</p></Card>
  return (
    <Card>
      <Alert>{error}</Alert>
      <Alert type="success">{ok}</Alert>
      <div className="mb-6 flex items-center gap-5">
        <Logo url={data?.logo_url} name={f.showroom_name} className="h-20 w-20 rounded-xl border border-slate-200 text-2xl" />
        <div className="flex flex-wrap gap-2">
          <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" onChange={(e) => unggahLogo(e.target.files?.[0])} />
          <Button type="button" variant="secondary" disabled={busy} onClick={() => fileRef.current?.click()}>{busy ? 'Mengunggah...' : data?.logo_url ? 'Ganti logo' : 'Unggah logo'}</Button>
          {data?.logo_url && <Button type="button" variant="secondary" disabled={busy} onClick={hapusLogo}>Hapus logo</Button>}
        </div>
      </div>
      <form onSubmit={simpan} className="grid gap-4 md:grid-cols-2">
        <Input label="Nama showroom" value={f.showroom_name} onChange={(e) => set({ showroom_name: e.target.value })} required />
        <Input label="Nama pemilik" value={f.owner_name || ''} onChange={(e) => set({ owner_name: e.target.value })} />
        <Textarea label="Alamat" value={f.showroom_address || ''} onChange={(e) => set({ showroom_address: e.target.value })} className="md:col-span-2" />
        <Select label="Kota" options={opsi(c.kota, f.showroom_city)} value={f.showroom_city} onChange={(e) => set({ showroom_city: e.target.value })} required />
        <Select label="Provinsi" options={opsi(c.provinsi, f.showroom_province)} value={f.showroom_province} onChange={(e) => set({ showroom_province: e.target.value })} required />
        <Input label="Nomor telepon / WhatsApp" value={f.showroom_phone || ''} onChange={(e) => set({ showroom_phone: e.target.value })} />
        <Input label="Email" type="email" value={f.showroom_email || ''} onChange={(e) => set({ showroom_email: e.target.value })} />
        {mlError && <p className="md:col-span-2 text-xs text-amber-700">Daftar kota dan provinsi diambil dari layanan model. Nyalakan layanan model (uvicorn) untuk memilih kota lain.</p>}
        <div className="md:col-span-2 flex justify-end"><Button>Simpan profil</Button></div>
      </form>
    </Card>
  )
}

/* ------------------------------------------------------------------ */
/* Akun dan kata sandi                                                  */
/* ------------------------------------------------------------------ */
function MyAccount() {
  const { user, updateUser } = useAuth()
  const [nama, setNama] = useState(user?.name || '')
  const [mail, setMail] = useState({ email: user?.email || '', current_password: '', code: '', terkirim: false, via_log: false })
  const [otpSandi, setOtpSandi] = useState('')
  const [sandi, setSandi] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [error, setError] = useState('')
  const [ok, setOk] = useFlash()

  // Ambil data akun terbaru (status OTP dan email)
  useEffect(() => { api.get('/me').then(({ data }) => { updateUser(data); setMail((m) => ({ ...m, email: data.email })) }).catch(() => {}) }, []) // eslint-disable-line react-hooks/exhaustive-deps

  const aksi = async (fn, pesan) => {
    setError('')
    try { await fn(); if (pesan) setOk(pesan) } catch (err) { setError(errorMessage(err)) }
  }
  const simpanNama = (e) => { e.preventDefault(); aksi(async () => { const { data } = await api.put('/me', { name: nama }); updateUser(data) }, 'Nama disimpan.') }
  const kirimKode = (e) => {
    e.preventDefault()
    aksi(async () => {
      const { data } = await api.post('/me/email/code', { email: mail.email, current_password: mail.current_password })
      setMail({ ...mail, current_password: '', code: '', terkirim: true, via_log: data.via_log })
      setOk(data.message)
    })
  }
  const verifikasi = (e) => {
    e.preventDefault()
    aksi(async () => {
      const { data } = await api.put('/me/email', { email: mail.email, code: mail.code })
      updateUser(data); setMail({ ...mail, code: '', terkirim: false })
    }, 'Email terverifikasi. Mulai sekarang setiap masuk akan diminta kode OTP dari email ini.')
  }
  const ubahOtp = (enabled) => aksi(async () => {
    const { data } = await api.put('/me/otp', { enabled, current_password: otpSandi })
    updateUser(data); setOtpSandi('')
  }, enabled ? 'Kode OTP saat masuk dinyalakan.' : 'Kode OTP saat masuk dimatikan.')
  const gantiSandi = (e) => {
    e.preventDefault()
    aksi(async () => {
      await api.put('/me/password', sandi)
      setSandi({ current_password: '', password: '', password_confirmation: '' })
    }, 'Kata sandi sudah diganti. Masuk berikutnya memakai kata sandi baru.')
  }

  const terverifikasi = Boolean(user?.otp_email_verified_at)
  return (
    <div className="space-y-6">
      <Alert>{error}</Alert>
      <Alert type="success">{ok}</Alert>
      <div className="grid gap-6 md:grid-cols-2">
        <Card title="Akun saya">
          <form onSubmit={simpanNama} className="grid gap-4">
            <Input label="Nama" value={nama} onChange={(e) => setNama(e.target.value)} required />
            <Input label="Email untuk masuk" value={user?.email || ''} disabled />
            <div className="flex justify-end"><Button>Simpan nama</Button></div>
          </form>
        </Card>

        <Card title="Email dan kode OTP">
          <div className="mb-4 rounded-lg bg-slate-50 p-3 text-sm">
            <p>Email: <b>{user?.email}</b> {terverifikasi ? <Badge>terverifikasi</Badge> : <span className="text-amber-700">(belum diverifikasi)</span>}</p>
            <p className="mt-1">Kode OTP saat masuk: <b>{user?.login_otp ? 'aktif' : 'tidak aktif'}</b></p>
          </div>
          {!mail.terkirim ? (
            <form onSubmit={kirimKode} className="grid gap-4">
              <Input label={terverifikasi ? 'Ganti ke email lain' : 'Email yang didaftarkan'} type="email" value={mail.email} onChange={(e) => setMail({ ...mail, email: e.target.value })} required />
              <Input label="Kata sandi" type="password" autoComplete="current-password" value={mail.current_password} onChange={(e) => setMail({ ...mail, current_password: e.target.value })} required />
              <div className="flex justify-end"><Button>{terverifikasi ? 'Kirim kode ke email ini' : 'Kirim kode verifikasi'}</Button></div>
            </form>
          ) : (
            <form onSubmit={verifikasi} className="grid gap-4">
              {mail.via_log && <p className="rounded-lg bg-amber-50 p-2 text-xs text-amber-800">Email pengirim belum diatur di file .env, jadi kode ditulis di backend/storage/logs/laravel.log.</p>}
              <Input label={`Kode dari ${mail.email}`} inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={mail.code} onChange={(e) => setMail({ ...mail, code: e.target.value.replace(/\D/g, '').slice(0, 6) })} required />
              <div className="flex justify-end gap-2">
                <Button type="button" variant="secondary" onClick={() => setMail({ ...mail, terkirim: false, code: '' })}>Batal</Button>
                <Button disabled={mail.code.length !== 6}>Verifikasi</Button>
              </div>
            </form>
          )}
          {terverifikasi && (
            <div className="mt-5 grid gap-3 border-t border-slate-100 pt-4">
              <Input label="Kata sandi (untuk menyalakan atau mematikan OTP)" type="password" value={otpSandi} onChange={(e) => setOtpSandi(e.target.value)} />
              <div className="flex justify-end">
                <Button type="button" variant="secondary" disabled={!otpSandi} onClick={() => ubahOtp(!user?.login_otp)}>
                  {user?.login_otp ? 'Matikan kode OTP' : 'Nyalakan kode OTP'}
                </Button>
              </div>
            </div>
          )}
        </Card>
      </div>

      <Card title="Ganti kata sandi" className="md:max-w-xl">
        <form onSubmit={gantiSandi} className="grid gap-4">
          <Input label="Kata sandi lama" type="password" autoComplete="current-password" value={sandi.current_password} onChange={(e) => setSandi({ ...sandi, current_password: e.target.value })} required />
          <Input label="Kata sandi baru" type="password" autoComplete="new-password" minLength={8} value={sandi.password} onChange={(e) => setSandi({ ...sandi, password: e.target.value })} required hint="Minimal 8 karakter" />
          <Input label="Ulangi kata sandi baru" type="password" autoComplete="new-password" value={sandi.password_confirmation} onChange={(e) => setSandi({ ...sandi, password_confirmation: e.target.value })} required />
          <div className="flex justify-end"><Button>Ganti kata sandi</Button></div>
        </form>
      </Card>
    </div>
  )
}

/* ------------------------------------------------------------------ */
/* Riwayat aktivitas                                                    */
/* ------------------------------------------------------------------ */
const WARNA_AKSI = {
  Tambah: 'bg-emerald-100 text-emerald-700', Ubah: 'bg-sky-100 text-sky-700', Hapus: 'bg-rose-100 text-rose-700',
  Masuk: 'bg-slate-100 text-slate-600', Keluar: 'bg-slate-100 text-slate-600', 'Gagal masuk': 'bg-amber-100 text-amber-800',
  'Tutup buku': 'bg-violet-100 text-violet-700', 'Buka kembali': 'bg-orange-100 text-orange-800', Unduh: 'bg-teal-100 text-teal-700',
}
const waktu = (v) => new Date(v).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })

function ActivityLog() {
  const [from, setFrom] = useState(monthStart())
  const [to, setTo] = useState(today())
  const [page, setPage] = useState(1)
  const list = useFetch('/activity-logs', { from, to, page })
  return (
    <Card>
      <div className="mb-4 flex gap-3">
        <Input label="Dari" type="date" value={from} onChange={(e) => { setFrom(e.target.value); setPage(1) }} />
        <Input label="Sampai" type="date" value={to} onChange={(e) => { setTo(e.target.value); setPage(1) }} />
      </div>
      <Alert>{list.error}</Alert>
      <Table
        columns={[
          { key: 'created_at', label: 'Waktu', render: (r) => <span className="whitespace-nowrap">{waktu(r.created_at)}</span> },
          { key: 'user', label: 'Pengguna', render: (r) => r.user?.name || '-' },
          { key: 'action', label: 'Aktivitas', render: (r) => <span className={`whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ${WARNA_AKSI[r.action] || 'bg-slate-100 text-slate-600'}`}>{r.action}</span> },
          { key: 'module', label: 'Menu' },
          { key: 'reference', label: 'Nomor', render: (r) => r.reference || '-' },
          { key: 'description', label: 'Keterangan', render: (r) => r.description || '-' },
        ]}
        rows={list.data?.data}
        empty={list.loading ? 'Memuat data...' : 'Belum ada aktivitas di periode ini.'}
      />
      <Pagination meta={list.data} onPage={setPage} />
    </Card>
  )
}

/* ------------------------------------------------------------------ */
/* Cadangan data                                                        */
/* ------------------------------------------------------------------ */
function Backup() {
  const last = useFetch('/backup/last')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const [ok, setOk] = useFlash()

  const unduh = async () => {
    setBusy(true); setErr('')
    try {
      const res = await api.get('/backup', { responseType: 'blob' })
      const name = /filename="?([^";]+)"?/.exec(res.headers['content-disposition'] || '')?.[1] || 'cadangan-pusaka-motor.zip'
      const url = URL.createObjectURL(res.data)
      const a = document.createElement('a'); a.href = url; a.download = name; a.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
      setOk(`Cadangan diunduh: ${name}`); last.reload()
    } catch (e) { setErr(errorMessage(e)) } finally { setBusy(false) }
  }

  return (
    <Card title="Cadangan data" className="max-w-2xl">
      <Alert>{err}</Alert>
      <Alert type="success">{ok}</Alert>
      <div className="flex flex-wrap items-center justify-between gap-4 rounded-lg bg-slate-50 px-4 py-4">
        <div>
          <p className="text-sm text-slate-500">Terakhir diunduh</p>
          <p className="font-semibold text-slate-800">{last.data?.last ? waktu(last.data.last) : 'Belum pernah'}</p>
        </div>
        <Button onClick={unduh} disabled={busy}>{busy ? 'Menyiapkan file...' : 'Unduh cadangan data'}</Button>
      </div>
      <p className="mt-3 text-xs text-slate-500">Memulihkan: <code className="rounded bg-slate-100 px-1">php artisan sia:pulihkan-cadangan nama-file.zip</code></p>
    </Card>
  )
}
