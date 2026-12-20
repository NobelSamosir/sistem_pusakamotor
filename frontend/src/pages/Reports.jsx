import { useState } from 'react'
import { Link } from 'react-router-dom'
import useFetch from '../lib/useFetch'
import { monthEnd, monthStart, persen, rupiah, tanggal, today } from '../lib/format'
import { Alert, Button, Card, Input, Loading, PageHeader, Table, Tabs } from '../components/ui'

const tabs = [
  { value: 'stock', label: 'Stok kendaraan' },
  { value: 'purchases-sales', label: 'Pembelian dan penjualan' },
  { value: 'income-statement', label: 'Laba rugi' },
  { value: 'balance-sheet', label: 'Neraca' },
  { value: 'equity-changes', label: 'Perubahan modal' },
  { value: 'cash-flow', label: 'Arus kas' },
]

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
            { key: 'unit', label: 'Unit', render: (r) => (r.payment_method === 'tukar_tambah' ? <>{r.unit} <span className="text-xs text-amber-700">(tukar tambah)</span></> : r.unit) },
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
      <Signed label="Penerimaan dari penjualan motor (tunai dan DP)" value={d.operating.sales_receipts} />
      <Signed label="Pencairan dana dari leasing" value={d.operating.leasing_disbursements} />
      <Signed label="Penerimaan komisi leasing" value={d.operating.leasing_commissions} />
      <Signed label="Penerimaan pendapatan lain (jasa, bonus)" value={d.operating.document_services} />
      <Signed label="Uang muka pelanggan (bersih)" value={d.operating.customer_deposits} />
      <Signed label="Pembayaran pembelian motor" value={d.operating.motorcycle_purchases} />
      <Signed label="Pembayaran biaya kendaraan" value={d.operating.vehicle_costs} />
      <Signed label="Pembelian perlengkapan" value={d.operating.supply_purchases} />
      <Signed label="Pembayaran beban operasional" value={d.operating.operating_expenses} />
      <Signed label="Arus kas bersih aktivitas operasi" value={d.operating.net} bold />
      <h3 className="mb-1 mt-5 font-semibold">Arus kas dari aktivitas pendanaan</h3>
      <Signed label="Setoran modal pemilik" value={d.financing.capital_contributions} />
      <Signed label="Pengambilan pribadi (prive)" value={d.financing.owner_withdrawals} />
      <Signed label="Arus kas bersih aktivitas pendanaan" value={d.financing.net} bold />
      <div className="mt-5" />
      <Signed label="Kenaikan (penurunan) kas" value={d.net_change} bold />
      <Signed label="Kas awal periode" value={d.opening_cash} bold />
      <div className="mt-2 flex justify-between rounded-lg bg-teal-50 px-3 py-3 font-semibold text-teal-900">
        <span>Kas akhir periode</span><span className="tabular-nums">{rupiah(d.closing_cash)}</span>
      </div>
    </div>
  )
}

export default function Reports() {
  const [tab, setTab] = useState('income-statement')
  const [from, setFrom] = useState(monthStart())
  const [to, setTo] = useState(monthEnd())
  const params = tab === 'balance-sheet' ? { date: to, from } : tab === 'stock' ? {} : { from, to }
  const { data: setting } = useFetch('/settings')
  const { data, loading, error } = useFetch(`/reports/${tab}`, params)
  // Saat tab berganti, render pertama masih membawa data tab lama: tunggu sampai bentuk datanya cocok.
  const shape = { stock: 'items', 'purchases-sales': 'totals', 'income-statement': 'revenue', 'balance-sheet': 'assets', 'equity-changes': 'opening_equity', 'cash-flow': 'operating' }
  const ready = data && data[shape[tab]] !== undefined
  const title = tabs.find((t) => t.value === tab).label
  const periode = tab === 'balance-sheet' ? `Per ${tanggal(to)}` : tab === 'stock' ? `Per ${tanggal(today())}` : `Periode ${tanggal(from)} sampai ${tanggal(to)}`

  return (
    <div>
      <PageHeader title="Laporan Keuangan" actions={<Button variant="secondary" onClick={() => window.print()}>Cetak / simpan PDF</Button>} />
      <Tabs tabs={tabs} value={tab} onChange={setTab} />
      <Card>
        <div className="no-print mb-5 flex flex-wrap items-end gap-3">
          {tab !== 'stock' && (
            <>
              <Input label={tab === 'balance-sheet' ? 'Awal periode laba berjalan' : 'Dari'} type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
              <Input label={tab === 'balance-sheet' ? 'Per tanggal' : 'Sampai'} type="date" value={to} onChange={(e) => setTo(e.target.value)} />
            </>
          )}
        </div>
        <div className="mb-5 border-b border-slate-200 pb-4">
          <div className="flex items-center justify-center gap-4">
            {setting?.logo_url && <img src={setting.logo_url} alt="" className="h-14 w-14 object-contain" />}
            <div className="text-center">
              <p className="font-semibold text-slate-800">{setting?.showroom_name || 'Pusaka Motor'}</p>
              {(setting?.showroom_address || setting?.showroom_phone) && (
                <p className="text-xs text-slate-500">{[setting.showroom_address, setting.showroom_city, setting.showroom_phone && `Telp. ${setting.showroom_phone}`].filter(Boolean).join(' · ')}</p>
              )}
            </div>
          </div>
          <div className="mt-3 text-center">
            <p className="text-lg font-semibold">Laporan {title}</p>
            <p className="text-sm text-slate-500">{periode}</p>
          </div>
        </div>
        <Alert>{error}</Alert>
        {loading || !ready ? <Loading /> : (
          <>
            {tab === 'stock' && <Stock d={data} />}
            {tab === 'purchases-sales' && <PurchasesSales d={data} />}
            {tab === 'income-statement' && <Income d={data} />}
            {tab === 'balance-sheet' && <Balance d={data} />}
            {tab === 'equity-changes' && <EquityChanges d={data} />}
            {tab === 'cash-flow' && <CashFlow d={data} />}
          </>
        )}
      </Card>
    </div>
  )
}
