import { useState } from 'react'
import api, { errorMessage } from '../lib/api'
import useFetch from '../lib/useFetch'
import { monthEnd, monthStart, rupiah, tanggal, today } from '../lib/format'
import { RowActions, useSave } from '../components/confirm'
import { Alert, Button, Card, Input, Loading, MoneyInput, PageHeader, Pagination, Select, Tabs, useFlash } from '../components/ui'
import CashSelect from '../components/CashSelect'
import useCashAccounts from '../lib/useCashAccounts'

const ref = {
  purchase: 'Pembelian', vehicle_cost: 'Biaya kendaraan', vehicle_cost_batch: 'Biaya kendaraan', sale: 'Penjualan', operating_expense: 'Beban', manual: 'Setoran modal',
  prive: 'Prive', leasing_disbursement: 'Pencairan leasing', leasing_commission: 'Komisi leasing', deposit: 'Uang muka',
  supply_purchase: 'Pembelian perlengkapan', supply_count: 'Hitung fisik perlengkapan', document_service: 'Pendapatan lain',
  general: 'Jurnal umum', opening: 'Saldo awal', transfer: 'Pindah dana',
}
// Akun yang dirinci per unit atau per transaksi, dikoreksi lewat menu transaksinya
const AKUN_TERKUNCI = ['1201', '1102', '2101']
const barisKosong = () => ({ account_code: '', debit: '', credit: '' })
const jurnalKosong = () => ({ entry_date: today(), description: '', lines: [barisKosong(), barisKosong()] })

function GeneralForm({ value, onChange, accounts, busy, onSubmit, onCancel, submitLabel }) {
  const set = (i, patch) => onChange({ ...value, lines: value.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)) })
  const totalD = value.lines.reduce((t, l) => t + Number(l.debit || 0), 0)
  const totalK = value.lines.reduce((t, l) => t + Number(l.credit || 0), 0)
  const seimbang = totalD > 0 && totalD === totalK
  return (
    <form onSubmit={onSubmit}>
      <div className="grid gap-4 md:grid-cols-4">
        <Input label="Tanggal" type="date" value={value.entry_date} onChange={(e) => onChange({ ...value, entry_date: e.target.value })} required />
        <Input label="Keterangan" className="md:col-span-3" value={value.description} onChange={(e) => onChange({ ...value, description: e.target.value })} required />
      </div>
      <div className="mt-4 space-y-2">
        {value.lines.map((l, i) => (
          <div key={i} className="grid items-end gap-3 md:grid-cols-[1fr_180px_180px_40px]">
            <Select label={i === 0 ? 'Akun' : undefined} options={accounts} value={l.account_code} onChange={(e) => set(i, { account_code: e.target.value })} />
            <MoneyInput label={i === 0 ? 'Debit' : undefined} value={l.debit} onChange={(v) => set(i, { debit: v, credit: v ? '' : l.credit })} />
            <MoneyInput label={i === 0 ? 'Kredit' : undefined} value={l.credit} onChange={(v) => set(i, { credit: v, debit: v ? '' : l.debit })} />
            <button type="button" disabled={value.lines.length <= 2} onClick={() => onChange({ ...value, lines: value.lines.filter((_, j) => j !== i) })}
              className="mb-0.5 h-9 rounded-lg text-lg text-slate-400 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-30">×</button>
          </div>
        ))}
      </div>
      <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
        <Button type="button" variant="ghost" onClick={() => onChange({ ...value, lines: [...value.lines, barisKosong()] })}>+ Tambah baris</Button>
        <div className="flex flex-wrap items-center gap-4 text-sm">
          <span>Debit <b className="tabular-nums">{rupiah(totalD)}</b></span>
          <span>Kredit <b className="tabular-nums">{rupiah(totalK)}</b></span>
          <span className={`rounded-full px-3 py-1 text-xs font-medium ${seimbang ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'}`}>
            {seimbang ? 'Seimbang' : `Selisih ${rupiah(Math.abs(totalD - totalK))}`}
          </span>
          {onCancel && <Button type="button" variant="secondary" onClick={onCancel}>Batal</Button>}
          <Button disabled={busy || !seimbang}>{submitLabel}</Button>
        </div>
      </div>
    </form>
  )
}

export default function Journals() {
  const [from, setFrom] = useState(monthStart())
  const [to, setTo] = useState(monthEnd())
  const [page, setPage] = useState(1)
  const [tab, setTab] = useState('modal')
  const list = useFetch('/journals', { from, to, page })
  const akun = useFetch('/accounts')
  const kas = useCashAccounts()
  const [cap, setCap] = useState({ entry_date: today(), amount: '', description: 'Setoran modal pemilik', cash_account: '1101' })
  const [prv, setPrv] = useState({ entry_date: today(), amount: '', description: 'Pengambilan pribadi pemilik', cash_account: '1101' })
  const [pd, setPd] = useState({ entry_date: today(), amount: '', description: '', cash_account: '1101', to_account: '' })
  const [ju, setJu] = useState(jurnalKosong())
  const [error, setError] = useState('')
  const [ok, setOk] = useFlash()
  const [edit, setEdit] = useState(null)
  const { busy, run } = useSave()

  const accounts = (akun.data || []).filter((a) => a.is_active && !AKUN_TERKUNCI.includes(a.account_code))
    .map((a) => ({ value: a.account_code, label: `${a.account_code} ${a.account_name}` }))
  const namaAkun = (code) => (akun.data || []).find((a) => a.account_code === code)?.account_name || code
  const baris = (f) => [['Tanggal', tanggal(f.entry_date)], ['Nominal', rupiah(f.amount)], ['Akun', kas.name(f.cash_account)], ['Keterangan', f.description]]
  const bankPertama = kas.options.find((o) => o.value !== '1101')?.value || ''
  const tujuan = (f) => f.to_account || (f.cash_account === '1101' ? bankPertama : '1101')
  const barisPd = (f) => [['Tanggal', tanggal(f.entry_date)], ['Dari', kas.name(f.cash_account)], ['Ke', kas.name(tujuan(f))], ['Nominal', rupiah(f.amount)]]
  const barisJu = (f) => [['Tanggal', tanggal(f.entry_date)], ['Keterangan', f.description],
    ...f.lines.filter((l) => l.account_code).map((l) => [`${l.account_code} ${namaAkun(l.account_code)}`, l.debit ? `D ${rupiah(l.debit)}` : `K ${rupiah(l.credit)}`])]
  const linesPayload = (f) => f.lines.filter((l) => l.account_code || l.debit || l.credit).map((l) => ({ account_code: l.account_code, debit: l.debit || 0, credit: l.credit || 0 }))

  const saveCapital = (e) => {
    e.preventDefault(); setError('')
    run({ title: 'Catat setoran modal?', rows: baris(cap) }, async () => {
      try {
        await api.post('/journals/capital', cap)
        setOk('Setoran modal tercatat.'); setCap({ ...cap, amount: '' }); list.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }

  const saveWithdrawal = (e) => {
    e.preventDefault(); setError('')
    run({ title: 'Catat prive pemilik?', rows: baris(prv), danger: true, okLabel: 'Ya, catat' }, async () => {
      try {
        await api.post('/journals/withdrawal', prv)
        setOk('Prive tercatat.'); setPrv({ ...prv, amount: '' }); list.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }

  const saveTransfer = (e) => {
    e.preventDefault(); setError('')
    run({ title: 'Catat pindah dana?', rows: barisPd(pd) }, async () => {
      try {
        await api.post('/journals/transfer', { ...pd, to_account: tujuan(pd) })
        setOk('Pindah dana tercatat.'); setPd({ ...pd, amount: '', description: '' }); list.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }

  const saveGeneral = (e) => {
    e.preventDefault(); setError('')
    run({ title: 'Simpan jurnal umum?', rows: barisJu(ju) }, async () => {
      try {
        await api.post('/journals/general', { entry_date: ju.entry_date, description: ju.description, lines: linesPayload(ju) })
        setOk('Jurnal umum tersimpan.'); setJu(jurnalKosong()); list.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }

  const bisaUbah = (e) => ['manual', 'prive', 'general', 'transfer'].includes(e.reference_type)
  const nominal = (e) => e.lines.reduce((t, l) => t + Number(l.debit), 0)
  const ubah = (e) => {
    setError('')
    if (e.reference_type === 'general') {
      setEdit({
        id: e.id, number: e.journal_number, general: true, entry_date: e.entry_date.slice(0, 10), description: e.description || '',
        lines: e.lines.map((l) => ({ account_code: l.account.account_code, debit: Number(l.debit) || '', credit: Number(l.credit) || '' })),
      })
    } else {
      const akunD = e.lines.find((l) => Number(l.debit) > 0)?.account.account_code
      const akunK = e.lines.find((l) => Number(l.credit) > 0)?.account.account_code
      setEdit({
        id: e.id, number: e.journal_number, type: e.reference_type, entry_date: e.entry_date.slice(0, 10), amount: nominal(e), description: e.description || '',
        cash_account: e.reference_type === 'manual' ? akunD : akunK, to_account: e.reference_type === 'transfer' ? akunD : '',
      })
    }
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }
  const simpanUbah = (ev) => {
    ev.preventDefault(); setError('')
    run({ title: `Simpan perubahan ${edit.number}?`, rows: edit.general ? barisJu(edit) : edit.type === 'transfer' ? barisPd(edit) : baris(edit) }, async () => {
      try {
        await api.put(`/journals/${edit.id}`, edit.general
          ? { entry_date: edit.entry_date, description: edit.description, lines: linesPayload(edit) }
          : { entry_date: edit.entry_date, amount: edit.amount, description: edit.description, cash_account: edit.cash_account, to_account: edit.to_account || undefined })
        setOk('Jurnal diubah.'); setEdit(null); list.reload()
      } catch (err) { setError(errorMessage(err)) }
    })
  }
  const hapus = (e) => run({ title: `Hapus jurnal ${e.journal_number}?`, danger: true, okLabel: 'Ya, hapus', rows: [['Tanggal', tanggal(e.entry_date)], ['Jenis', ref[e.reference_type]], ['Nominal', rupiah(nominal(e))], ['Keterangan', e.description]] }, async () => {
    setError('')
    try { await api.delete(`/journals/${e.id}`); setOk('Jurnal sudah dihapus.'); if (edit?.id === e.id) setEdit(null); list.reload() } catch (err) { setError(errorMessage(err)) }
  })

  const entries = list.data?.data || []
  const totalD = entries.flatMap((e) => e.lines).reduce((t, l) => t + Number(l.debit), 0)
  const totalK = entries.flatMap((e) => e.lines).reduce((t, l) => t + Number(l.credit), 0)

  return (
    <div>
      <PageHeader title="Jurnal Umum" />
      <Alert>{error}</Alert>
      <Alert type="success">{ok}</Alert>

      {edit ? (
        <Card title={`Ubah ${ref[edit.general ? 'general' : edit.type].toLowerCase()} ${edit.number}`} className="ring-2 ring-teal-200">
          {edit.general ? (
            <GeneralForm value={edit} onChange={setEdit} accounts={accounts} busy={busy} onSubmit={simpanUbah} onCancel={() => setEdit(null)} submitLabel="Simpan perubahan" />
          ) : (
            <form onSubmit={simpanUbah} className="grid gap-4 md:grid-cols-4">
              <Input label="Tanggal" type="date" value={edit.entry_date} onChange={(e) => setEdit({ ...edit, entry_date: e.target.value })} required />
              <MoneyInput label="Nominal" value={edit.amount} onChange={(v) => setEdit({ ...edit, amount: v })} required />
              <CashSelect label={edit.type === 'transfer' ? 'Dari' : edit.type === 'prive' ? 'Diambil dari' : 'Disetor ke'} value={edit.cash_account} onChange={(v) => setEdit({ ...edit, cash_account: v })} />
              {edit.type === 'transfer' && <CashSelect label="Ke" value={edit.to_account} onChange={(v) => setEdit({ ...edit, to_account: v })} />}
              <Input label="Keterangan" value={edit.description} onChange={(e) => setEdit({ ...edit, description: e.target.value })} />
              <div className="flex items-end gap-2">
                <Button type="button" variant="secondary" onClick={() => setEdit(null)}>Batal</Button>
                <Button disabled={busy}>Simpan</Button>
              </div>
            </form>
          )}
        </Card>
      ) : (
        <>
          <Tabs tabs={[{ value: 'modal', label: 'Setoran modal' }, { value: 'prive', label: 'Prive' }, { value: 'pindah', label: 'Pindah dana' }, { value: 'umum', label: 'Jurnal umum (koreksi)' }]} value={tab} onChange={setTab} />
          <Card>
            {tab === 'modal' && (
              <form onSubmit={saveCapital} className="grid gap-4 md:grid-cols-4">
                <Input label="Tanggal" type="date" value={cap.entry_date} onChange={(e) => setCap({ ...cap, entry_date: e.target.value })} required />
                <MoneyInput label="Nominal" value={cap.amount} onChange={(v) => setCap({ ...cap, amount: v })} required />
                <CashSelect label="Disetor ke" value={cap.cash_account} onChange={(v) => setCap({ ...cap, cash_account: v })} />
                <Input label="Keterangan" value={cap.description} onChange={(e) => setCap({ ...cap, description: e.target.value })} />
                <div className="flex items-end justify-end md:col-span-4"><Button disabled={busy}>Catat setoran</Button></div>
              </form>
            )}
            {tab === 'prive' && (
              <form onSubmit={saveWithdrawal} className="grid gap-4 md:grid-cols-4">
                <Input label="Tanggal" type="date" value={prv.entry_date} onChange={(e) => setPrv({ ...prv, entry_date: e.target.value })} required />
                <MoneyInput label="Nominal" value={prv.amount} onChange={(v) => setPrv({ ...prv, amount: v })} required />
                <CashSelect label="Diambil dari" value={prv.cash_account} onChange={(v) => setPrv({ ...prv, cash_account: v })} />
                <Input label="Keterangan" value={prv.description} onChange={(e) => setPrv({ ...prv, description: e.target.value })} />
                <div className="flex items-end justify-end md:col-span-4"><Button variant="danger" disabled={busy}>Catat prive</Button></div>
              </form>
            )}
            {tab === 'pindah' && (
              <form onSubmit={saveTransfer} className="grid gap-4 md:grid-cols-4">
                <Input label="Tanggal" type="date" value={pd.entry_date} onChange={(e) => setPd({ ...pd, entry_date: e.target.value })} required />
                <CashSelect label="Dari" value={pd.cash_account} onChange={(v) => setPd({ ...pd, cash_account: v, to_account: v === tujuan(pd) ? '' : pd.to_account })} />
                <CashSelect label="Ke" value={tujuan(pd)} onChange={(v) => setPd({ ...pd, to_account: v })} />
                <MoneyInput label="Nominal" value={pd.amount} onChange={(v) => setPd({ ...pd, amount: v })} required />
                <Input label="Keterangan (opsional)" className="md:col-span-3" placeholder="Contoh: setor tunai ke bank" value={pd.description} onChange={(e) => setPd({ ...pd, description: e.target.value })} />
                <div className="flex items-end justify-end"><Button disabled={busy}>Catat pindah dana</Button></div>
              </form>
            )}
            {tab === 'umum' && <GeneralForm value={ju} onChange={setJu} accounts={accounts} busy={busy} onSubmit={saveGeneral} submitLabel="Simpan jurnal" />}
          </Card>
        </>
      )}

      <Card title="Daftar jurnal" className="mt-6">
        <div className="mb-4 flex gap-3">
          <Input label="Dari" type="date" value={from} onChange={(e) => { setFrom(e.target.value); setPage(1) }} />
          <Input label="Sampai" type="date" value={to} onChange={(e) => { setTo(e.target.value); setPage(1) }} />
        </div>
        {list.loading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-slate-200 text-left text-xs uppercase text-slate-500">
                  <th className="px-3 py-2">Tanggal</th><th className="px-3 py-2">No. / Sumber</th><th className="px-3 py-2">Akun</th>
                  <th className="px-3 py-2 text-right">Debit</th><th className="px-3 py-2 text-right">Kredit</th><th className="px-3 py-2" />
                </tr>
              </thead>
              <tbody>
                {entries.length === 0 && <tr><td colSpan={6} className="py-6 text-center text-slate-400">Belum ada jurnal di periode ini.</td></tr>}
                {entries.map((e) => e.lines.map((l, i) => (
                  <tr key={l.id} className={i === e.lines.length - 1 ? 'border-b border-slate-200' : ''}>
                    <td className="px-3 py-1.5 align-top">{i === 0 ? tanggal(e.entry_date) : ''}</td>
                    <td className="px-3 py-1.5 align-top">{i === 0 && (<><p className="font-medium">{e.journal_number}</p><p className="text-xs text-slate-500">{ref[e.reference_type]} · {e.description}</p></>)}</td>
                    <td className={`px-3 py-1.5 ${Number(l.credit) > 0 ? 'pl-10' : ''}`}>{l.account.account_code} {l.account.account_name}</td>
                    <td className="px-3 py-1.5 text-right tabular-nums">{Number(l.debit) > 0 ? rupiah(l.debit) : ''}</td>
                    <td className="px-3 py-1.5 text-right tabular-nums">{Number(l.credit) > 0 ? rupiah(l.credit) : ''}</td>
                    <td className="px-3 py-1.5 align-top">{i === 0 && bisaUbah(e) && <RowActions date={e.entry_date} disabled={busy} onEdit={() => ubah(e)} onDelete={() => hapus(e)} />}</td>
                  </tr>
                )))}
              </tbody>
              <tfoot>
                <tr className="font-semibold"><td colSpan={3} className="px-3 py-2">Total halaman ini</td><td className="px-3 py-2 text-right">{rupiah(totalD)}</td><td className="px-3 py-2 text-right">{rupiah(totalK)}</td><td /></tr>
              </tfoot>
            </table>
          </div>
        )}
        <Pagination meta={list.data} onPage={setPage} />
      </Card>
    </div>
  )
}
