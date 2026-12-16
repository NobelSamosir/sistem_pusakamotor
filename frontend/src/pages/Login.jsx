import { useEffect, useState } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { useAuth } from '../lib/auth'
import api, { errorMessage } from '../lib/api'
import { Alert, Button, Input } from '../components/ui'
import Logo from '../components/Logo'
import useShowroom from '../lib/useShowroom'

const CATATAN_LOG = 'Email pengirim belum diatur di file .env, jadi kode ditulis di backend/storage/logs/laravel.log.'

/** Hitung mundur sederhana untuk tombol kirim ulang kode. */
function useMundur() {
  const [sisa, setSisa] = useState(0)
  useEffect(() => {
    if (sisa <= 0) return undefined
    const t = setTimeout(() => setSisa((s) => s - 1), 1000)
    return () => clearTimeout(t)
  }, [sisa])
  return [sisa, setSisa]
}

/**
 * Halaman masuk dengan empat langkah:
 *  masuk (email + kata sandi) -> otp (kode dari email, bila aktif)
 *  lupa (minta kode ke email) -> atur (kode + kata sandi baru)
 */
export default function Login() {
  const showroom = useShowroom()
  const { user, login, verifyOtp } = useAuth()
  const navigate = useNavigate()
  const [langkah, setLangkah] = useState('masuk')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [otp, setOtp] = useState(null) // { challenge, email, minutes, via_log }
  const [kode, setKode] = useState('')
  const [baru, setBaru] = useState({ password: '', password_confirmation: '' })
  const [viaLog, setViaLog] = useState(false)
  const [error, setError] = useState('')
  const [info, setInfo] = useState('')
  const [busy, setBusy] = useState(false)
  const [mundur, setMundur] = useMundur()

  if (user) return <Navigate to="/" replace />

  const jalankan = async (fn) => {
    setBusy(true); setError('')
    try { await fn() } catch (err) { setError(errorMessage(err)) } finally { setBusy(false) }
  }
  const ke = (l) => { setLangkah(l); setError(''); setInfo(''); setKode('') }

  const masuk = (e) => {
    e.preventDefault()
    jalankan(async () => {
      const step = await login(email, password)
      if (!step) { navigate('/'); return }
      setOtp(step); setMundur(step.resend_in || 60); setPassword(''); ke('otp')
    })
  }
  const cekOtp = (e) => {
    e.preventDefault()
    jalankan(async () => { await verifyOtp(otp.challenge, kode); navigate('/') })
  }
  const kirimUlang = () => jalankan(async () => {
    const { data } = await api.post('/login/otp/resend', { challenge: otp.challenge })
    setOtp(data); setMundur(data.resend_in || 60); setKode(''); setInfo('Kode baru sudah dikirim. Kode sebelumnya tidak berlaku lagi.')
  })
  const mintaKodeLupa = (e) => {
    e.preventDefault()
    jalankan(async () => {
      const { data } = await api.post('/password/forgot', { email })
      setViaLog(data.via_log); setMundur(60); ke('atur'); setInfo(data.message)
    })
  }
  const aturUlang = (e) => {
    e.preventDefault()
    jalankan(async () => {
      const { data } = await api.post('/password/reset', { email, code: kode, ...baru })
      setBaru({ password: '', password_confirmation: '' }); ke('masuk'); setInfo(data.message)
    })
  }

  const tautan = 'text-sm font-medium text-teal-700 hover:underline disabled:text-slate-400 disabled:no-underline'
  const inputKode = (
    <Input label="Kode 6 angka" inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={kode}
      onChange={(e) => setKode(e.target.value.replace(/\D/g, '').slice(0, 6))} required autoFocus className="[&_input]:text-center [&_input]:text-xl [&_input]:tracking-[0.5em]" />
  )

  return (
    <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-slate-900 to-teal-900 p-4">
      <div className="w-full max-w-sm rounded-2xl bg-white p-8 shadow-xl">
        <div className="mb-6 text-center">
          <Logo url={showroom.logoUrl} name={showroom.name} className="mx-auto h-14 w-14 rounded-xl text-base" />
          <h1 className="mt-4 text-xl font-semibold text-slate-800">{showroom.name}</h1>
          <p className="text-sm text-slate-500">Sistem Informasi Akuntansi dan DSS Harga</p>
        </div>
        <Alert>{error}</Alert>
        <Alert type="success">{info}</Alert>

        {langkah === 'masuk' && (
          <form onSubmit={masuk} className="space-y-4">
            <Input label="Email" type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus />
            <Input label="Kata sandi" type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
            <Button className="w-full" disabled={busy}>{busy ? 'Memproses...' : 'Masuk'}</Button>
            <div className="text-center"><button type="button" className={tautan} onClick={() => ke('lupa')}>Lupa kata sandi</button></div>
          </form>
        )}

        {langkah === 'otp' && otp && (
          <form onSubmit={cekOtp} className="space-y-4">
            <p className="text-sm text-slate-600">Kode masuk sudah dikirim ke <b>{otp.email}</b>. Kode berlaku {otp.minutes} menit.</p>
            {otp.via_log && <p className="rounded-lg bg-amber-50 p-2 text-xs text-amber-800">{CATATAN_LOG}</p>}
            {inputKode}
            <Button className="w-full" disabled={busy || kode.length !== 6}>{busy ? 'Memeriksa...' : 'Verifikasi dan masuk'}</Button>
            <div className="flex justify-between">
              <button type="button" className={tautan} onClick={() => { setOtp(null); ke('masuk') }}>Kembali</button>
              <button type="button" className={tautan} disabled={busy || mundur > 0} onClick={kirimUlang}>
                {mundur > 0 ? `Kirim ulang (${mundur})` : 'Kirim ulang kode'}
              </button>
            </div>
          </form>
        )}

        {langkah === 'lupa' && (
          <form onSubmit={mintaKodeLupa} className="space-y-4">
            <p className="text-sm text-slate-600">Masukkan email akun. Kode untuk membuat kata sandi baru akan dikirim ke email itu.</p>
            <Input label="Email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus />
            <Button className="w-full" disabled={busy}>{busy ? 'Mengirim...' : 'Kirim kode'}</Button>
            <div className="text-center"><button type="button" className={tautan} onClick={() => ke('masuk')}>Kembali ke halaman masuk</button></div>
          </form>
        )}

        {langkah === 'atur' && (
          <form onSubmit={aturUlang} className="space-y-4">
            {viaLog && <p className="rounded-lg bg-amber-50 p-2 text-xs text-amber-800">{CATATAN_LOG}</p>}
            {inputKode}
            <Input label="Kata sandi baru" type="password" autoComplete="new-password" minLength={8} value={baru.password} onChange={(e) => setBaru({ ...baru, password: e.target.value })} required hint="Minimal 8 karakter" />
            <Input label="Ulangi kata sandi baru" type="password" autoComplete="new-password" value={baru.password_confirmation} onChange={(e) => setBaru({ ...baru, password_confirmation: e.target.value })} required />
            <Button className="w-full" disabled={busy || kode.length !== 6}>{busy ? 'Menyimpan...' : 'Simpan kata sandi baru'}</Button>
            <div className="flex justify-between">
              <button type="button" className={tautan} onClick={() => ke('masuk')}>Kembali</button>
              <button type="button" className={tautan} disabled={busy || mundur > 0} onClick={() => jalankan(async () => {
                const { data } = await api.post('/password/forgot', { email }); setViaLog(data.via_log); setMundur(60); setInfo('Bila email terdaftar, kode baru sudah dikirim.')
              })}>
                {mundur > 0 ? `Kirim ulang (${mundur})` : 'Kirim ulang kode'}
              </button>
            </div>
          </form>
        )}
      </div>
    </div>
  )
}
