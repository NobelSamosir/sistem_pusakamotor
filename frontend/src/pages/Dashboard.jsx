import { Link } from 'react-router-dom'
import { Bar, CartesianGrid, ComposedChart, Legend, Line, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import useFetch from '../lib/useFetch'
import { persen, rupiah, tanggal } from '../lib/format'
import { Alert, Card, Loading, PageHeader } from '../components/ui'

const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']
const bulanPanjang = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']
const juta = (v) => (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt'

const GRADIENT = {
  emerald: 'from-emerald-500 to-emerald-700',
  sky: 'from-sky-500 to-sky-700',
  violet: 'from-violet-500 to-violet-700',
  amber: 'from-amber-500 to-orange-600',
  rose: 'from-rose-500 to-rose-700',
}
const BORDER = { teal: 'border-l-teal-500', sky: 'border-l-sky-500', amber: 'border-l-amber-500', emerald: 'border-l-emerald-500', violet: 'border-l-violet-500' }
const TEXT = { teal: 'text-teal-700', sky: 'text-sky-700', amber: 'text-amber-700', emerald: 'text-emerald-700', violet: 'text-violet-700' }
const ALERT = {
  rose: 'border-rose-500 bg-rose-50 text-rose-800',
  amber: 'border-amber-500 bg-amber-50 text-amber-900',
  sky: 'border-sky-500 bg-sky-50 text-sky-900',
}
const BAR = { emerald: 'bg-emerald-500', amber: 'bg-amber-500', rose: 'bg-rose-500' }

function Kpi({ label, value, note, tone, to }) {
  const body = (
    <div className={`h-full rounded-xl bg-gradient-to-br ${GRADIENT[tone]} p-5 text-white shadow-sm transition hover:shadow-md`}>
      <p className="text-sm text-white/80">{label}</p>
      <p className="mt-2 text-2xl font-semibold tabular-nums">{value}</p>
      {note && <p className="mt-1 text-xs text-white/80">{note}</p>}
    </div>
  )
  return to ? <Link to={to}>{body}</Link> : body
}

function Mini({ label, value, note, tone, to }) {
  return (
    <Link to={to} className={`block rounded-xl border border-l-4 border-slate-200 ${BORDER[tone]} bg-white px-4 py-3 shadow-sm hover:bg-slate-50`}>
      <p className="text-xs text-slate-500">{label}</p>
      <p className={`mt-1 text-lg font-semibold tabular-nums ${TEXT[tone]}`}>{value}</p>
      {note && <p className="text-xs text-slate-400">{note}</p>}
    </Link>
  )
}

export default function Dashboard() {
  const { data: d, loading, error } = useFetch('/dashboard')
  if (loading) return <Loading />
  if (error) return <Alert>{error}</Alert>

  const namaBulan = bulanPanjang[Number(d.month.slice(5)) - 1] + ' ' + d.month.slice(0, 4)
  const chart = d.chart.map((c) => ({
    bulan: bulan[Number(c.month.slice(5)) - 1],
    Penjualan: Number(c.sales_amount),
    Pembelian: Number(c.purchase_amount),
    'Laba bersih': Number(c.net_profit),
  }))
  const laba = Number(d.this_month.net_profit)
  const totalStok = d.stock_age.reduce((t, a) => t + a.units, 0)
  const status = [
    ['Tersedia', d.motorcycles.tersedia, 'bg-emerald-100 text-emerald-700'],
    ['Perbaikan', d.motorcycles.perbaikan, 'bg-amber-100 text-amber-700'],
    ['Dipesan', d.motorcycles.dipesan || 0, 'bg-sky-100 text-sky-700'],
    ['Terjual', d.motorcycles.terjual, 'bg-slate-200 text-slate-600'],
  ]
  const hariTone = (h) => (h > 60 ? 'bg-rose-100 text-rose-700' : h > 30 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700')

  return (
    <div>
      <PageHeader title="Dashboard" subtitle={namaBulan} />

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Kpi label="Kas dan bank" value={rupiah(d.outstanding.cash)} note={`Kas ${rupiah(d.outstanding.cash_only)} · Bank ${rupiah(d.outstanding.bank)}`} tone={Number(d.outstanding.cash) < 0 ? 'rose' : 'emerald'} to="/laporan" />
        <Kpi label="Penjualan bulan ini" value={rupiah(d.this_month.sale_amount)} note={`${d.this_month.sale_units} unit · laba kotor ${rupiah(d.this_month.gross_profit)}`} tone="sky" to="/penjualan" />
        <Kpi label="Laba bersih bulan ini" value={rupiah(laba)} note={laba < 0 ? 'Rugi' : 'Untung'} tone={laba < 0 ? 'rose' : 'violet'} to="/laporan" />
        <Kpi label="Motor di showroom" value={`${totalStok} unit`} note={`Nilai persediaan ${rupiah(d.inventory)}`} tone="amber" to="/motor" />
      </div>

      <div className="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Mini label="Pembelian bulan ini" value={rupiah(d.this_month.purchase_amount)} note={`${d.this_month.purchase_units} unit`} tone="teal" to="/pembelian" />
        <Mini label="Piutang leasing" value={rupiah(d.outstanding.leasing_receivable)} note={`${d.outstanding.leasing_waiting} menunggu cair`} tone="sky" to="/leasing" />
        <Mini label="Uang muka pelanggan" value={rupiah(d.outstanding.customer_deposits)} note={`${d.motorcycles.dipesan || 0} unit dipesan`} tone="amber" to="/uang-muka" />
        <Mini label="Akurasi prediksi harga" value={d.accuracy.accuracy === null ? '-' : persen(d.accuracy.accuracy)} note={d.accuracy.evaluated ? `MAPE ${persen(d.accuracy.mape)} dari ${d.accuracy.evaluated} unit terjual` : 'Belum ada motor terjual yang diprediksi'} tone="emerald" to="/laporan" />
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        <Card title="Penjualan, pembelian, dan laba bersih 12 bulan" className="lg:col-span-2">
          <div className="h-72">
            <ResponsiveContainer>
              <ComposedChart data={chart}>
                <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#e2e8f0" />
                <XAxis dataKey="bulan" tick={{ fontSize: 12 }} />
                <YAxis tickFormatter={juta} tick={{ fontSize: 12 }} width={60} />
                <Tooltip formatter={(v) => rupiah(v)} />
                <Legend />
                <Bar dataKey="Penjualan" fill="#0ea5e9" radius={[4, 4, 0, 0]} />
                <Bar dataKey="Pembelian" fill="#cbd5e1" radius={[4, 4, 0, 0]} />
                <Line type="monotone" dataKey="Laba bersih" stroke="#7c3aed" strokeWidth={2.5} dot={{ r: 3 }} />
              </ComposedChart>
            </ResponsiveContainer>
          </div>
        </Card>
        <Card title="Perlu perhatian">
          {d.alerts.length === 0 ? (
            <p className="rounded-lg border-l-4 border-emerald-500 bg-emerald-50 px-3 py-3 text-sm font-medium text-emerald-800">Semua aman, tidak ada yang perlu ditindaklanjuti.</p>
          ) : (
            <div className="space-y-2">
              {d.alerts.map((a) => (
                <Link key={a.text} to={a.link} className={`block rounded-lg border-l-4 px-3 py-2.5 text-sm font-medium hover:opacity-90 ${ALERT[a.tone]}`}>{a.text}</Link>
              ))}
            </div>
          )}
        </Card>
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        <Card title="Stok motor">
          <div className="mb-4 flex flex-wrap gap-2">
            {status.map(([label, n, cls]) => <span key={label} className={`rounded-full px-3 py-1 text-xs font-medium ${cls}`}>{label} {n}</span>)}
          </div>
          <p className="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500">Lama di stok</p>
          <div className="space-y-3">
            {d.stock_age.map((a) => (
              <div key={a.label}>
                <div className="flex justify-between text-sm"><span>{a.label}</span><span className="font-semibold">{a.units} unit</span></div>
                <div className="mt-1 h-2.5 rounded-full bg-slate-100">
                  <div className={`h-2.5 rounded-full ${BAR[a.tone]}`} style={{ width: `${totalStok ? (a.units / totalStok) * 100 : 0}%` }} />
                </div>
              </div>
            ))}
          </div>
        </Card>
        <Card title="Paling lama di stok" actions={<Link to="/rekomendasi" className="text-sm text-teal-700">Cek harga jual</Link>}>
          {d.oldest_stock.length === 0 ? <p className="text-sm text-slate-400">Tidak ada motor di stok.</p> : (
            <ul className="divide-y divide-slate-100">
              {d.oldest_stock.map((m) => (
                <li key={m.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                  <Link to={`/motor/${m.id}`} className="min-w-0">
                    <p className="font-medium text-teal-700">{m.vehicle_code}</p>
                    <p className="truncate text-xs text-slate-500">{m.unit} · HPP {rupiah(m.hpp)}</p>
                  </Link>
                  <span className={`shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium ${hariTone(m.days_in_stock)}`}>{m.days_in_stock} hari</span>
                </li>
              ))}
            </ul>
          )}
        </Card>
        <Card title="Penjualan terbaru" actions={<Link to="/penjualan" className="text-sm text-teal-700">Lihat semua</Link>}>
          {d.latest_sales.length === 0 ? <p className="text-sm text-slate-400">Belum ada penjualan.</p> : (
            <ul className="divide-y divide-slate-100">
              {d.latest_sales.map((s) => (
                <li key={s.sale_number} className="flex items-center justify-between gap-3 py-2 text-sm">
                  <Link to={`/motor/${s.motorcycle_id}`} className="min-w-0">
                    <p className="truncate font-medium text-slate-800">{s.brand} {s.model}</p>
                    <p className="text-xs text-slate-500">{tanggal(s.sale_date)} · {s.sale_type === 'kredit' ? 'Kredit' : 'Tunai'}</p>
                  </Link>
                  <div className="shrink-0 text-right">
                    <p className="font-medium tabular-nums">{rupiah(s.sale_price)}</p>
                    <p className={`text-xs tabular-nums ${Number(s.gross_profit) < 0 ? 'text-rose-600' : 'text-emerald-600'}`}>Laba {rupiah(s.gross_profit)}</p>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </Card>
      </div>
    </div>
  )
}
