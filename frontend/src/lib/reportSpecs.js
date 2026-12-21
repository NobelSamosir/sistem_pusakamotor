import { tanggal } from './format'

// Bentuk data ekspor (PDF/Excel) untuk setiap tab laporan
const T = (label) => ({ label, type: 'text' })
const M = (label) => ({ label, type: 'money' })
const P = (label) => ({ label, type: 'pct' })
const line = (label, value, opt = {}) => ({ cells: [label, value], ...opt })
const neg = (v) => (v === null || v === undefined ? v : -Math.abs(Number(v)) || 0)
const statement = (rows) => ({ hideHead: true, columns: [T('Keterangan'), M('Jumlah')], rows })

const specs = {
  stock: (d) => ({
    orientation: 'landscape',
    sections: [{
      columns: [T('Kode'), T('Unit'), T('Nomor rangka'), T('Status'), T('Tgl beli'), { label: 'Lama di stok (hari)', type: 'int' }, M('Harga beli'), M('Biaya HPP'), M('HPP')],
      rows: [
        ...d.items.map((r) => ({ cells: [r.vehicle_code, r.unit, r.frame_number, r.status, tanggal(r.purchase_date), r.days_in_stock, r.purchase_price, r.hpp_costs, r.hpp] })),
        { cells: [`Total ${d.total_units} unit`, '', '', '', '', '', '', '', d.total_hpp], bold: true },
      ],
    }],
  }),

  'purchases-sales': (d) => ({
    orientation: 'landscape',
    sections: [
      {
        heading: `Pembelian (${d.totals.purchase_count} unit)`,
        columns: [T('No.'), T('Tanggal'), T('Unit'), T('Nomor rangka'), T('Penjual'), M('Harga beli')],
        rows: [
          ...d.purchases.map((r) => ({ cells: [r.purchase_number, tanggal(r.purchase_date), r.unit + (r.payment_method === 'tukar_tambah' ? ' (tukar tambah)' : r.payment_method === 'saldo_awal' ? ' (stok awal)' : ''), r.frame_number, r.supplier_name, r.purchase_price] })),
          { cells: ['Total pembelian', '', '', '', '', d.totals.purchase_amount], bold: true },
        ],
      },
      {
        heading: `Penjualan (${d.totals.sale_count} unit)`,
        columns: [T('No.'), T('Tanggal'), T('Unit'), T('Pelanggan'), T('Jenis'), M('Harga jual'), M('HPP'), M('Laba'), P('Untung dari modal')],
        rows: [
          ...d.sales.map((r) => ({ cells: [r.sale_number, tanggal(r.sale_date), r.unit, r.customer_name, (r.sale_type === 'kredit' ? `Kredit ${r.leasing_company || ''}`.trim() : 'Tunai') + (Number(r.trade_in_value) > 0 ? ' + tukar tambah' : ''), r.sale_price, r.hpp_amount, r.gross_profit, r.markup] })),
          { cells: ['Total penjualan', '', '', '', '', d.totals.sale_amount, d.totals.hpp_amount, d.totals.gross_profit, ''], bold: true },
        ],
      },
    ],
  }),

  'general-ledger': (d) => ({
    orientation: 'landscape',
    sections: d.ledgers.map((l) => ({
      heading: `${l.code} ${l.name}`,
      columns: [T('Tanggal'), T('No. jurnal'), T('Keterangan'), M('Debit'), M('Kredit'), M('Saldo')],
      rows: [
        { cells: ['', '', 'Saldo awal', '', '', l.opening], bold: true },
        ...l.rows.map((r) => ({ cells: [tanggal(r.date), r.journal_number, r.description, Number(r.debit) || '', Number(r.credit) || '', r.balance] })),
        { cells: ['', '', 'Jumlah dan saldo akhir', l.total_debit, l.total_credit, l.closing], bold: true },
      ],
    })),
  }),

  'trial-balance': (d) => ({
    sections: [{
      columns: [T('Kode'), T('Nama akun'), M('Debit'), M('Kredit')],
      rows: [
        ...d.rows.map((r) => ({ cells: [r.code, r.name, Number(r.debit) || '', Number(r.credit) || ''] })),
        { cells: ['', 'Jumlah', d.total_debit, d.total_credit], bold: true },
      ],
    }],
    notes: [d.is_balanced ? 'Seimbang: total debit sama dengan total kredit.' : 'Tidak seimbang, periksa jurnal.'],
  }),

  'income-statement': (d) => ({
    sections: [statement([
      line('Pendapatan penjualan kendaraan', d.revenue, { bold: true }),
      line('Harga pokok penjualan (HPP)', neg(d.cogs), { indent: 1 }),
      line('Laba kotor', d.gross_profit, { bold: true }),
      line('Pendapatan lain', '', { bold: true }),
      ...(d.other_income_accounts || []).map((a) => line(`${a.code} ${a.name}`, a.amount, { indent: 1 })),
      line('Total pendapatan lain', d.other_income?.total, { bold: true }),
      line('Beban', '', { bold: true }),
      ...(d.expense_accounts || []).flatMap((a) => [
        line(`${a.code} ${a.name}`, neg(a.amount), { indent: 1 }),
        ...(a.code === '6101' ? (d.operating_expense_detail || []).map((x) => line(x.label, neg(x.amount), { indent: 2 })) : []),
      ]),
      line('Total beban', neg(d.operating_expense), { bold: true }),
      line('Laba bersih', d.net_profit, { bold: true }),
    ])],
  }),

  'balance-sheet': (d) => ({
    sections: [
      { heading: 'Aset', ...statement([...(d.assets.accounts || []).map((a) => line(a.name, a.amount, { indent: 1 })), line('Total aset', d.assets.total, { bold: true })]) },
      { heading: 'Kewajiban', ...statement([...(d.liabilities?.accounts || []).map((a) => line(a.name, a.amount, { indent: 1 })), line('Total kewajiban', d.liabilities?.total, { bold: true })]) },
      {
        heading: 'Ekuitas',
        ...statement([
          line('Modal pemilik', d.equity.capital, { indent: 1 }),
          ...(d.equity.other || []).map((a) => line(a.name, a.amount, { indent: 1 })),
          line('Prive pemilik', neg(d.equity.prive), { indent: 1 }),
          line('Laba ditahan (sebelum periode)', d.equity.retained_profit, { indent: 1 }),
          line('Laba periode berjalan', d.equity.current_profit, { indent: 1 }),
          line('Total ekuitas', d.equity.total, { bold: true }),
          line('Total kewajiban dan ekuitas', d.liabilities_and_equity, { bold: true }),
        ]),
      },
    ],
    notes: [d.is_balanced ? 'Seimbang: total aset sama dengan total kewajiban dan ekuitas.' : 'Tidak seimbang, periksa jurnal.'],
  }),

  'equity-changes': (d) => ({
    sections: [statement([
      line('Modal awal periode', d.opening_equity, { bold: true }),
      line('Setoran modal', d.capital_contributions, { indent: 1 }),
      line('Laba bersih periode ini', d.net_profit, { indent: 1 }),
      line('Prive pemilik', neg(d.prive), { indent: 1 }),
      line('Modal akhir periode', d.closing_equity, { bold: true }),
    ])],
  }),

  'cash-flow': (d) => ({
    sections: [statement([
      line('Arus kas dari aktivitas operasi', '', { bold: true }),
      ...cashLines(cashOperating, d.operating).map(([k, label]) => line(label, d.operating[k], { indent: 1 })),
      line('Arus kas bersih aktivitas operasi', d.operating.net, { bold: true }),
      line('Arus kas dari aktivitas pendanaan', '', { bold: true }),
      ...cashLines(cashFinancing, d.financing).map(([k, label]) => line(label, d.financing[k], { indent: 1 })),
      line('Arus kas bersih aktivitas pendanaan', d.financing.net, { bold: true }),
      line('Kenaikan (penurunan) kas dan bank', d.net_change, { bold: true }),
      line('Kas dan bank awal periode', d.opening_cash, { bold: true }),
      line('Kas dan bank akhir periode', d.closing_cash, { bold: true }),
      ...((d.closing_by_account || []).length > 1 ? d.closing_by_account.map((a) => line(a.name, a.amount, { indent: 1 })) : []),
    ])],
  }),

  'prediction-accuracy': (d) => ({
    orientation: 'landscape',
    sections: [
      {
        heading: 'Ringkasan',
        hideHead: true,
        columns: [T('Ukuran'), T('Nilai')],
        rows: [
          { cells: ['Motor terjual yang dievaluasi', `${d.summary.evaluated} unit`] },
          { cells: ['Rata-rata selisih (MAE)', d.summary.mae === null ? '-' : `Rp${Math.round(Number(d.summary.mae)).toLocaleString('id-ID')}`] },
          { cells: ['Rata-rata persentase selisih (MAPE)', pct(d.summary.mape)] },
          { cells: ['Akurasi (100% - MAPE)', pct(d.summary.accuracy)] },
          { cells: ['Harga jual dalam rentang prediksi', `${d.summary.in_range} dari ${d.summary.evaluated} (${pct(d.summary.in_range_pct)})`] },
        ],
      },
      {
        heading: 'Rincian',
        columns: [T('Kode'), T('Unit'), T('Tgl jual'), M('Prediksi'), M('Batas bawah'), M('Batas atas'), M('Harga jual'), M('Selisih'), P('Selisih %'), T('Evaluasi')],
        rows: d.rows.map((r) => ({ cells: [r.vehicle_code, r.unit, tanggal(r.sale_date), r.predicted_price, r.lower_bound, r.upper_bound, r.sale_price, r.difference, r.error_pct, r.in_range ? 'Dalam rentang' : 'Di luar rentang'] })),
      },
    ],
    notes: d.summary.without_prediction > 0 ? [`${d.summary.without_prediction} penjualan tanpa prediksi tidak dihitung.`] : [],
  }),
}

const pct = (v) => (v === null || v === undefined ? '-' : (Number(v) * 100).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%')

export const cashOperating = [
  ['sales_receipts', 'Penerimaan dari penjualan motor (tunai dan DP)'],
  ['leasing_disbursements', 'Pencairan dana dari leasing'],
  ['leasing_commissions', 'Penerimaan komisi leasing'],
  ['document_services', 'Penerimaan pendapatan lain (jasa, bonus)'],
  ['customer_deposits', 'Uang muka pelanggan (bersih)'],
  ['motorcycle_purchases', 'Pembayaran pembelian motor'],
  ['vehicle_costs', 'Pembayaran biaya kendaraan'],
  ['supply_purchases', 'Pembelian perlengkapan'],
  ['operating_expenses', 'Pembayaran beban operasional'],
  ['general_adjustments', 'Koreksi kas lewat jurnal umum'],
]
export const cashFinancing = [
  ['capital_contributions', 'Setoran modal pemilik'],
  ['owner_withdrawals', 'Pengambilan pribadi (prive)'],
  ['opening_balance', 'Saldo awal kas dan bank'],
]

// Baris koreksi jurnal umum dan saldo awal hanya tampil bila ada nilainya
const OPSIONAL = ['general_adjustments', 'opening_balance']
export const cashLines = (list, values) => list.filter(([k]) => !OPSIONAL.includes(k) || Number(values?.[k] || 0) !== 0)

export default function buildSpec(tab, data) {
  return specs[tab](data)
}
