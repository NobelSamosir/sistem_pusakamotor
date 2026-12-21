import { useState } from 'react'
import { Link } from 'react-router-dom'
import useFetch from '../lib/useFetch'
import { monthEnd, monthStart, persen, rupiah, tanggal, today } from '../lib/format'
import buildSpec, { cashFinancing, cashLines, cashOperating } from '../lib/reportSpecs'
import { downloadExcel, downloadPdf } from '../lib/exportReport'
import { Alert, Button, Card, Input, Loading, PageHeader, Select, Table, Tabs } from '../components/ui'

const tabs = [
  { value: 'stock', label: 'Stok kendaraan' },
  { value: 'purchases-sales', label: 'Pembelian dan penjualan' },
  { value: 'general-ledger', label: 'Buku besar' },
  { value: 'trial-balance', label: 'Neraca saldo' },
  { value: 'income-statement', label: 'Laba rugi' },
  { value: 'equity-changes', label: 'Perubahan modal' },
  { value: 'balance-sheet', label: 'Neraca' },
  { value: 'cash-flow', label: 'Arus kas' },
  { value: 'prediction-accuracy', label: 'Akurasi prediksi' },
]
// Kunci data yang menandakan respons sudah milik tab yang aktif
const shape = {
  stock: 'items', 'purchases-sales': 'totals', 'general-ledger': 'ledgers', 'trial-balance': 'total_debit', 'income-statement': 'revenue',
  'balance-sheet': 'assets', 'equity-changes': 'opening_equity', 'cash-flow': 'operating', 'prediction-accuracy': 'summary',
}
const uang = (v) => (Number(v) < 0 ? `(${rupiah(-Number(v))})` : rupiah(v))
const th = 'px-3 py-2 font-medium'

const Line = ({ label, value, bold, indent, negative }) => (
  <div className={`flex justify-between border-b border-slate-100 py-2 text-sm ${bold ? 'font-semibold text-slate-900' : 'text-slate-700'}`}>
    <span className={indent ? 'pl-6' : ''}>{label}</span>
    <span className="tabular-nums">{(negative && Number(value) > 0) ? `(${rupiah(value)})` : Number(value) < 0 ? `(${rupiah(-Number(value))})` : rupiah(value)}</span>
  </div>
)

const Signed = ({ label, value, bold }) => {
  const v = Number(value)
  return (
    <div className={`flex justify-between border-b border-slate-100 py-2 text-sm ${bold ? 'font-semibold' : ''}`}>
      <span className={bold ? '' : 'pl-6'}>{label}</span>
      <span className="tabular-nums">{v < 0 ? `(${rupiah(-v)})` : rupiah(v)}</span>
    </div>
  )
}

function Stock({ d }) {
  return (
    <div className="space-y-6">
    <Table
      columns={[
        { key: 'vehicle_code', label: 'Kode', render: (r) => <Link className="text-teal-700" to={`/motor/${r.id}`}>{r.vehicle_code}</Link> },
        { key: 'unit', label: 'Unit' },
        { key: 'frame_number', label: 'Nomor rangka' },
        { key: 'status', label: 'Status' },
        { key: 'purchase_date', label: 'Tgl beli', render: (r) => tanggal(r.purchase_date) },
        { key: 'days_in_stock', label: 'Lama di stok', right: true, render: (r) => `${r.days_in_stock} hari` },
        { key: 'purchase_price', label: 'Harga beli', right: true, render: (r) => rupiah(r.purchase_price) },
        { key: 'hpp_costs', label: 'Biaya HPP', right: true, render: (r) => rupiah(r.hpp_costs) },
        { key: 'hpp', label: 'HPP', right: true, render: (r) => rupiah(r.hpp) },
      ]}
      rows={d.items}
      empty="Tidak ada motor di stok."
      footer={<tfoot><tr className="font-semibold"><td className="px-3 py-2" colSpan={8}>Total {d.total_units} unit</td><td className="px-3 py-2 text-right">{rupiah(d.total_hpp)}</td></tr></tfoot>}
    />
    </div>
  )
}

function PurchasesSales({ d }) {
  return (
    <div className="space-y-6">
      <div>
        <h3 className="mb-2 font-semibold">Pembelian ({d.totals.purchase_count} unit)</h3>
        <Table
          columns={[
            { key: 'purchase_number', label: 'No.' },
            { key: 'purchase_date', label: 'Tanggal', render: (r) => tanggal(r.purchase_date) },
            { key: 'unit', label: 'Unit', render: (r) => (r.payment_method === 'tukar_tambah' ? <>{r.unit} <span className="text-xs text-amber-700">(tukar tambah)</span></> : r.payment_method === 'saldo_awal' ? <>{r.unit} <span className="text-xs text-violet-700">(stok awal)</span></> : r.unit) },
            { key: 'frame_number', label: 'Nomor rangka' },
            { key: 'supplier_name', label: 'Penjual' },
            { key: 'purchase_price', label: 'Harga beli', right: true, render: (r) => rupiah(r.purchase_price) },
          ]}
          rows={d.purchases}
          footer={<tfoot><tr className="font-semibold"><td className="px-3 py-2" colSpan={5}>Total pembelian</td><td className="px-3 py-2 text-right">{rupiah(d.totals.purchase_amount)}</td></tr></tfoot>}
        />
      </div>
      <div>
        <h3 className="mb-2 font-semibold">Penjualan ({d.totals.sale_count} unit)</h3>
        <Table
          columns={[
            { key: 'sale_number', label: 'No.' },
            { key: 'sale_date', label: 'Tanggal', render: (r) => tanggal(r.sale_date) },
            { key: 'unit', label: 'Unit' },
            { key: 'customer_name', label: 'Pelanggan' },
            { key: 'jenis', label: 'Jenis', render: (r) => (r.sale_type === 'kredit' ? `Kredit ${r.leasing_company || ''}`.trim() : 'Tunai') + (Number(r.trade_in_value) > 0 ? ` + tukar tambah ${rupiah(r.trade_in_value)}` : '') },
            { key: 'sale_price', label: 'Harga jual', right: true, render: (r) => rupiah(r.sale_price) },
            { key: 'hpp_amount', label: 'HPP', right: true, render: (r) => rupiah(r.hpp_amount) },
            { key: 'gross_profit', label: 'Laba', right: true, render: (r) => rupiah(r.gross_profit) },
            { key: 'markup', label: 'Untung dari modal', right: true, render: (r) => persen(r.markup) },
          ]}
          rows={d.sales}
          footer={<tfoot><tr className="font-semibold"><td className="px-3 py-2" colSpan={5}>Total penjualan</td><td className="px-3 py-2 text-right">{rupiah(d.totals.sale_amount)}</td><td className="px-3 py-2 text-right">{rupiah(d.totals.hpp_amount)}</td><td className="px-3 py-2 text-right">{rupiah(d.totals.gross_profit)}</td><td /></tr></tfoot>}
        />
      </div>
    </div>
  )
}

function Income({ d }) {
  const detail = d.operating_expense_detail || []
  return (
    <div className="max-w-xl">
      <Line label="Pendapatan penjualan kendaraan" value={d.revenue} bold />
      <Line label="Harga pokok penjualan (HPP)" value={d.cogs} indent negative />
      <Line label="Laba kotor" value={d.gross_profit} bold />
      <h4 className="mt-3 text-sm font-semibold text-slate-700">Pendapatan lain</h4>
      {(d.other_income_accounts || []).map((a) => <Line key={a.code} label={`${a.code} ${a.name}`} value={a.amount} indent />)}
      <Line label="Total pendapatan lain" value={d.other_income?.total} bold />
      <h4 className="mt-3 text-sm font-semibold text-slate-700">Beban</h4>
      {(d.expense_accounts || []).map((a) => (
        <div key={a.code}>
          <Line label={`${a.code} ${a.name}`} value={a.amount} indent negative />
          {a.code === '6101' && detail.map((x) => (
            <div key={x.label} className="flex justify-between border-b border-slate-50 py-1.5 text-xs text-slate-500">
              <span className="pl-12">{x.label}</span>
              <span className="tabular-nums">({rupiah(x.amount)})</span>
            </div>
          ))}
        </div>
      ))}
      <Line label="Total beban" value={d.operating_expense} bold negative />
      <div className="mt-2 flex justify-between rounded-lg bg-teal-50 px-3 py-3 font-semibold text-teal-900">
        <span>Laba bersih</span><span className="tabular-nums">{rupiah(d.net_profit)}</span>
      </div>
    </div>
  )
}

function Balance({ d }) {
  const nama = (a) => a.name
  return (
    <div>
      <div className="grid gap-8 md:grid-cols-2">
        <div>
          <h3 className="mb-2 font-semibold">Aset</h3>
          {(d.assets.accounts || []).map((a) => <Line key={a.code} label={nama(a)} value={a.amount} indent />)}
          <Line label="Total aset" value={d.assets.total} bold />
        </div>
        <div>
          <h3 className="mb-2 font-semibold">Kewajiban</h3>
          {(d.liabilities?.accounts || []).map((a) => <Line key={a.code} label={nama(a)} value={a.amount} indent />)}
          <Line label="Total kewajiban" value={d.liabilities?.total} bold />
          <h3 className="mb-2 mt-5 font-semibold">Ekuitas</h3>
          <Line label="Modal pemilik" value={d.equity.capital} indent />
          {(d.equity.other || []).map((a) => <Line key={a.code} label={nama(a)} value={a.amount} indent />)}
          <Line label="Prive pemilik" value={d.equity.prive} indent negative />
          <Line label="Laba ditahan (sebelum periode)" value={d.equity.retained_profit} indent />
          <Line label="Laba periode berjalan" value={d.equity.current_profit} indent />
          <Line label="Total ekuitas" value={d.equity.total} bold />
          <Line label="Total kewajiban dan ekuitas" value={d.liabilities_and_equity} bold />
        </div>
      </div>
      <p className={`mt-4 rounded-lg px-3 py-2 text-sm font-medium ${d.is_balanced ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}`}>
        {d.is_balanced ? 'Seimbang: total aset sama dengan total kewajiban dan ekuitas.' : 'Tidak seimbang, periksa jurnal.'}
      </p>
    </div>
  )
}

function EquityChanges({ d }) {
  return (
    <div className="max-w-xl">
      <Line label="Modal awal periode" value={d.opening_equity} bold />
      <Line label="Setoran modal" value={d.capital_contributions} indent />
      <Line label="Laba bersih periode ini" value={d.net_profit} indent negative={Number(d.net_profit) < 0} />
      <Line label="Prive pemilik" value={d.prive} indent negative />
      <div className="mt-2 flex justify-between rounded-lg bg-teal-50 px-3 py-3 font-semibold text-teal-900">
        <span>Modal akhir periode</span><span className="tabular-nums">{rupiah(d.closing_equity)}</span>
      </div>
      <p className={`mt-3 rounded-lg px-3 py-2 text-sm font-medium ${d.matches_balance_sheet ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}`}>
        {d.matches_balance_sheet ? 'Modal akhir sama dengan total ekuitas di Neraca pada tanggal akhir periode.' : 'Modal akhir berbeda dengan Neraca, periksa jurnal.'}
      </p>
    </div>
  )
}

function CashFlow({ d }) {
  return (
    <div className="max-w-xl">
      <h3 className="mb-1 font-semibold">Arus kas dari aktivitas operasi</h3>
      {cashLines(cashOperating, d.operating).map(([k, label]) => <Signed key={k} label={label} value={d.operating[k]} />)}
      <Signed label="Arus kas bersih aktivitas operasi" value={d.operating.net} bold />
      <h3 className="mb-1 mt-5 font-semibold">Arus kas dari aktivitas pendanaan</h3>
      {cashLines(cashFinancing, d.financing).map(([k, label]) => <Signed key={k} label={label} value={d.financing[k]} />)}
      <Signed label="Arus kas bersih aktivitas pendanaan" value={d.financing.net} bold />
      <div className="mt-5" />
      <Signed label="Kenaikan (penurunan) kas dan bank" value={d.net_change} bold />
      <Signed label="Kas dan bank awal periode" value={d.opening_cash} bold />
      <div className="mt-2 flex justify-between rounded-lg bg-teal-50 px-3 py-3 font-semibold text-teal-900">
        <span>Kas dan bank akhir periode</span><span className="tabular-nums">{rupiah(d.closing_cash)}</span>
      </div>
      {(d.closing_by_account || []).length > 1 && (d.closing_by_account || []).map((a) => <Line key={a.code} label={a.name} value={a.amount} indent />)}
    </div>
  )
}

function Ledger({ d }) {
  if (d.ledgers.length === 0) return <p className="py-6 text-center text-sm text-slate-400">Tidak ada mutasi di periode ini.</p>
  return (
    <div className="space-y-8">
      {d.ledgers.map((l) => (
        <div key={l.code}>
          <h3 className="mb-2 font-semibold">{l.code} {l.name} <span className="text-xs font-normal text-slate-500">(saldo normal {l.normal_balance})</span></h3>
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-slate-200 text-left text-xs uppercase tracking-wide text-slate-500">
                  <th className={th}>Tanggal</th><th className={th}>No. jurnal</th><th className={th}>Keterangan</th>
                  <th className={`${th} text-right`}>Debit</th><th className={`${th} text-right`}>Kredit</th><th className={`${th} text-right`}>Saldo</th>
                </tr>
              </thead>
              <tbody>
                <tr className="border-b border-slate-100 bg-slate-50 font-medium"><td colSpan={5} className="px-3 py-2">Saldo awal</td><td className="px-3 py-2 text-right tabular-nums">{uang(l.opening)}</td></tr>
                {l.rows.map((r, i) => (
                  <tr key={i} className="border-b border-slate-100">
                    <td className="whitespace-nowrap px-3 py-1.5">{tanggal(r.date)}</td>
                    <td className="whitespace-nowrap px-3 py-1.5">{r.journal_number}</td>
                    <td className="px-3 py-1.5">{r.description}</td>
                    <td className="px-3 py-1.5 text-right tabular-nums">{Number(r.debit) > 0 ? rupiah(r.debit) : ''}</td>
                    <td className="px-3 py-1.5 text-right tabular-nums">{Number(r.credit) > 0 ? rupiah(r.credit) : ''}</td>
                    <td className="px-3 py-1.5 text-right tabular-nums">{uang(r.balance)}</td>
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr className="bg-teal-50 font-semibold text-teal-900">
                  <td colSpan={3} className="px-3 py-2">Jumlah dan saldo akhir</td>
                  <td className="px-3 py-2 text-right tabular-nums">{rupiah(l.total_debit)}</td>
                  <td className="px-3 py-2 text-right tabular-nums">{rupiah(l.total_credit)}</td>
                  <td className="px-3 py-2 text-right tabular-nums">{uang(l.closing)}</td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
      ))}
    </div>
  )
}

function TrialBalance({ d }) {
  return (
    <div className="mx-auto max-w-3xl">
      <Table
        columns={[
          { key: 'code', label: 'Kode' },
          { key: 'name', label: 'Nama akun' },
          { key: 'debit', label: 'Debit', right: true, render: (r) => (Number(r.debit) > 0 ? rupiah(r.debit) : '') },
          { key: 'credit', label: 'Kredit', right: true, render: (r) => (Number(r.credit) > 0 ? rupiah(r.credit) : '') },
        ]}
        rows={d.rows.map((r, i) => ({ ...r, id: i }))}
        empty="Belum ada saldo."
        footer={<tfoot><tr className="bg-teal-50 font-semibold text-teal-900"><td className="px-3 py-2" colSpan={2}>Jumlah</td><td className="px-3 py-2 text-right tabular-nums">{rupiah(d.total_debit)}</td><td className="px-3 py-2 text-right tabular-nums">{rupiah(d.total_credit)}</td></tr></tfoot>}
      />
      <p className={`mt-4 rounded-lg px-3 py-2 text-sm font-medium ${d.is_balanced ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}`}>
        {d.is_balanced ? 'Seimbang: total debit sama dengan total kredit.' : 'Tidak seimbang, periksa jurnal.'}
      </p>
    </div>
  )
}

function Accuracy({ d }) {
  const s = d.summary
  const kartu = [
    { label: 'Motor dievaluasi', value: `${s.evaluated} unit`, tone: 'border-slate-400 text-slate-800' },
    { label: 'Rata-rata selisih (MAPE)', value: s.mape === null ? '-' : persen(s.mape), note: s.mae === null ? '' : `MAE ${rupiah(s.mae)}`, tone: 'border-amber-500 text-amber-700' },
    { label: 'Akurasi', value: s.accuracy === null ? '-' : persen(s.accuracy), tone: 'border-emerald-500 text-emerald-700' },
    { label: 'Dalam rentang prediksi', value: s.in_range_pct === null ? '-' : persen(s.in_range_pct), note: `${s.in_range} dari ${s.evaluated} unit`, tone: 'border-sky-500 text-sky-700' },
  ]
  return (
    <div className="space-y-5">
      <div className="grid gap-4 md:grid-cols-4">
        {kartu.map((k) => (
          <div key={k.label} className={`rounded-xl border-l-4 bg-slate-50 px-4 py-3 ${k.tone.split(' ')[0]}`}>
            <p className="text-xs text-slate-500">{k.label}</p>
            <p className={`mt-1 text-xl font-semibold ${k.tone.split(' ')[1]}`}>{k.value}</p>
            {k.note && <p className="text-xs text-slate-500">{k.note}</p>}
          </div>
        ))}
      </div>
      <Table
        columns={[
          { key: 'vehicle_code', label: 'Kode', render: (r) => <Link className="whitespace-nowrap text-teal-700" to={`/motor/${r.motorcycle_id}`}>{r.vehicle_code}</Link> },
          { key: 'unit', label: 'Unit' },
          { key: 'sale_date', label: 'Tgl jual', render: (r) => <span className="whitespace-nowrap">{tanggal(r.sale_date)}</span> },
          { key: 'predicted_price', label: 'Prediksi', right: true, render: (r) => rupiah(r.predicted_price) },
          { key: 'range', label: 'Rentang', right: true, render: (r) => <span className="whitespace-nowrap text-xs text-slate-500">{rupiah(r.lower_bound)} - {rupiah(r.upper_bound)}</span> },
          { key: 'sale_price', label: 'Harga jual', right: true, render: (r) => rupiah(r.sale_price) },
          { key: 'difference', label: 'Selisih', right: true, render: (r) => uang(r.difference) },
          { key: 'error_pct', label: 'Persen', right: true, render: (r) => persen(r.error_pct) },
          { key: 'in_range', label: 'Evaluasi', render: (r) => <span className={`whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ${r.in_range ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'}`}>{r.in_range ? 'Dalam rentang' : 'Di luar rentang'}</span> },
        ]}
        rows={d.rows.map((r) => ({ ...r, id: r.sale_number }))}
        empty="Belum ada motor terjual yang punya prediksi di periode ini."
      />
      {s.without_prediction > 0 && <p className="text-xs text-slate-500">{s.without_prediction} penjualan tanpa prediksi tidak dihitung.</p>}
    </div>
  )
}

export default function Reports() {
  const [tab, setTab] = useState('income-statement')
  const [from, setFrom] = useState(monthStart())
  const [to, setTo] = useState(monthEnd())
  const [account, setAccount] = useState('1101')
  const [exporting, setExporting] = useState('')
  const [exportError, setExportError] = useState('')
  const params = tab === 'balance-sheet' ? { date: to, from } : tab === 'stock' ? {} : tab === 'general-ledger' ? { from, to, account } : { from, to }
  const { data: setting } = useFetch('/settings')
  const accounts = useFetch('/accounts')
  const { data, loading, error } = useFetch(`/reports/${tab}`, params)
  // Saat tab berganti, render pertama masih membawa data tab lama: tunggu sampai bentuk datanya cocok.
  const ready = data && data[shape[tab]] !== undefined
  const title = tabs.find((t) => t.value === tab).label
  const periode = tab === 'balance-sheet' ? `Per ${tanggal(to)}` : tab === 'stock' ? `Per ${tanggal(today())}` : `Periode ${tanggal(from)} sampai ${tanggal(to)}`
  const alamat = [setting?.showroom_address, setting?.showroom_city, setting?.showroom_phone && `Telp. ${setting.showroom_phone}`].filter(Boolean).join(' · ')

  const ekspor = async (jenis) => {
    if (!ready) return
    setExporting(jenis); setExportError('')
    try {
      const spec = {
        ...buildSpec(tab, data),
        title: `Laporan ${title}`,
        period: periode,
        showroom: { name: setting?.showroom_name || 'Pusaka Motor', line: alamat, logoUrl: setting?.logo_url },
      }
      const tgl = tab === 'balance-sheet' ? to : tab === 'stock' ? today() : `${from} sd ${to}`
      const nama = `Laporan ${title} ${tgl}`
      if (jenis === 'pdf') await downloadPdf(spec, `${nama}.pdf`)
      else await downloadExcel(spec, `${nama}.xlsx`)
    } catch {
      setExportError('File gagal dibuat. Coba lagi.')
    } finally { setExporting('') }
  }

  return (
    <div>
      <PageHeader
        title="Laporan Keuangan"
        actions={(
          <>
            <Button variant="secondary" disabled={!ready || !!exporting} onClick={() => ekspor('pdf')}>{exporting === 'pdf' ? 'Membuat PDF...' : 'Unduh PDF'}</Button>
            <Button variant="secondary" disabled={!ready || !!exporting} onClick={() => ekspor('excel')}>{exporting === 'excel' ? 'Membuat Excel...' : 'Unduh Excel'}</Button>
            <Button variant="secondary" onClick={() => window.print()}>Cetak</Button>
          </>
        )}
      />
      <Tabs tabs={tabs} value={tab} onChange={setTab} />
      <Card>
        <div className="no-print mb-5 flex flex-wrap items-end gap-3">
          {tab !== 'stock' && (
            <>
              <Input label={tab === 'balance-sheet' ? 'Awal periode laba berjalan' : 'Dari'} type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
              <Input label={tab === 'balance-sheet' ? 'Per tanggal' : 'Sampai'} type="date" value={to} onChange={(e) => setTo(e.target.value)} />
            </>
          )}
          {tab === 'general-ledger' && (
            <Select label="Akun" className="min-w-64" placeholder="Semua akun" value={account} onChange={(e) => setAccount(e.target.value)}
              options={(accounts.data || []).map((a) => ({ value: a.account_code, label: `${a.account_code} ${a.account_name}` }))} />
          )}
        </div>
        <div className="mb-5 border-b border-slate-200 pb-4">
          <div className="flex items-center justify-center gap-4">
            {setting?.logo_url && <img src={setting.logo_url} alt="" className="h-14 w-14 object-contain" />}
            <div className="text-center">
              <p className="font-semibold text-slate-800">{setting?.showroom_name || 'Pusaka Motor'}</p>
              {alamat && <p className="text-xs text-slate-500">{alamat}</p>}
            </div>
          </div>
          <div className="mt-3 text-center">
            <p className="text-lg font-semibold">Laporan {title}</p>
            <p className="text-sm text-slate-500">{periode}</p>
          </div>
        </div>
        <Alert>{error || exportError}</Alert>
        {loading || !ready ? <Loading /> : (
          <>
            {tab === 'stock' && <Stock d={data} />}
            {tab === 'purchases-sales' && <PurchasesSales d={data} />}
            {tab === 'general-ledger' && <Ledger d={data} />}
            {tab === 'trial-balance' && <TrialBalance d={data} />}
            {tab === 'income-statement' && <Income d={data} />}
            {tab === 'balance-sheet' && <Balance d={data} />}
            {tab === 'equity-changes' && <EquityChanges d={data} />}
            {tab === 'cash-flow' && <CashFlow d={data} />}
            {tab === 'prediction-accuracy' && <Accuracy d={data} />}
          </>
        )}
      </Card>
    </div>
  )
}
