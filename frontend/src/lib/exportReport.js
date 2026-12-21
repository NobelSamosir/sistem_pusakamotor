import { rupiah } from './format'

/**
 * Ekspor laporan ke PDF dan Excel dari satu bentuk data:
 * { title, period, showroom: { name, line, logoUrl }, orientation, sections: [{ heading, columns: [{ label, type }], rows: [{ cells, bold }] }], notes }
 * type kolom: 'text' | 'money' | 'pct' | 'int'
 */

const tampil = (v, type) => {
  if (v === null || v === undefined || v === '') return ''
  if (type === 'money') { const n = Number(v) || 0; return n < 0 ? `(${rupiah(-n)})` : rupiah(n) }
  if (type === 'pct') return (Number(v) * 100).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%'
  if (type === 'int') return Number(v).toLocaleString('id-ID')
  return String(v)
}

async function logoData(url) {
  if (!url) return null
  try {
    const blob = await (await fetch(url)).blob()
    const dataUrl = await new Promise((res, rej) => { const r = new FileReader(); r.onload = () => res(r.result); r.onerror = rej; r.readAsDataURL(blob) })
    const img = await new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = dataUrl })
    // Ubah ke PNG lewat canvas supaya format apa pun (termasuk WEBP) bisa masuk PDF
    const c = document.createElement('canvas'); c.width = img.naturalWidth; c.height = img.naturalHeight
    c.getContext('2d').drawImage(img, 0, 0)
    return { data: c.toDataURL('image/png'), ratio: img.naturalWidth / img.naturalHeight }
  } catch { return null }
}

export async function downloadPdf(spec, fileName) {
  const [{ jsPDF }, { autoTable }] = await Promise.all([import('jspdf'), import('jspdf-autotable')])
  const doc = new jsPDF({ orientation: spec.orientation || 'portrait', unit: 'mm', format: 'a4' })
  const W = doc.internal.pageSize.getWidth()
  const logo = await logoData(spec.showroom?.logoUrl)
  let y = 14
  if (logo) {
    const h = 16; const w = Math.min(h * logo.ratio, 30)
    doc.addImage(logo.data, 'PNG', 14, y - 2, w, w / logo.ratio)
  }
  doc.setFont('helvetica', 'bold'); doc.setFontSize(13)
  doc.text(spec.showroom?.name || 'Pusaka Motor', W / 2, y + 2, { align: 'center' })
  doc.setFont('helvetica', 'normal'); doc.setFontSize(8.5)
  if (spec.showroom?.line) doc.text(spec.showroom.line, W / 2, y + 7, { align: 'center' })
  y += 15
  doc.setDrawColor(203, 213, 225); doc.line(14, y, W - 14, y)
  y += 7
  doc.setFont('helvetica', 'bold'); doc.setFontSize(12)
  doc.text(spec.title, W / 2, y, { align: 'center' })
  doc.setFont('helvetica', 'normal'); doc.setFontSize(9)
  doc.text(spec.period || '', W / 2, y + 5, { align: 'center' })
  y += 11

  for (const sec of spec.sections) {
    if (sec.heading) {
      if (y > doc.internal.pageSize.getHeight() - 30) { doc.addPage(); y = 16 }
      doc.setFont('helvetica', 'bold'); doc.setFontSize(10)
      doc.text(sec.heading, 14, y)
      y += 2
    }
    const right = {}
    sec.columns.forEach((c, i) => { if (c.type && c.type !== 'text') right[i] = { halign: 'right' } })
    autoTable(doc, {
      startY: y,
      head: sec.hideHead ? undefined : [sec.columns.map((c) => c.label)],
      body: sec.rows.map((r) => r.cells.map((v, i) => tampil(v, sec.columns[i]?.type))),
      theme: 'grid',
      styles: { fontSize: 8.5, cellPadding: 1.8, lineColor: [226, 232, 240], lineWidth: 0.1, textColor: [30, 41, 59] },
      headStyles: { fillColor: [15, 118, 110], textColor: 255, fontStyle: 'bold' },
      columnStyles: right,
      margin: { left: 14, right: 14 },
      didParseCell: (h) => {
        if (h.section !== 'body') return
        const row = sec.rows[h.row.index]
        if (row?.bold) { h.cell.styles.fontStyle = 'bold'; h.cell.styles.fillColor = [241, 245, 249] }
        if (row?.indent && h.column.index === 0) h.cell.styles.cellPadding = { left: 1.8 + row.indent * 5, top: 1.8, bottom: 1.8, right: 1.8 }
      },
    })
    y = doc.lastAutoTable.finalY + 8
  }
  if (spec.notes?.length) {
    doc.setFont('helvetica', 'italic'); doc.setFontSize(8.5)
    spec.notes.forEach((n) => { doc.text(n, 14, y); y += 5 })
  }
  const pages = doc.getNumberOfPages()
  for (let p = 1; p <= pages; p++) {
    doc.setPage(p); doc.setFont('helvetica', 'normal'); doc.setFontSize(7.5); doc.setTextColor(100)
    doc.text(`Dicetak ${new Date().toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' })}`, 14, doc.internal.pageSize.getHeight() - 8)
    doc.text(`Halaman ${p} dari ${pages}`, W - 14, doc.internal.pageSize.getHeight() - 8, { align: 'right' })
    doc.setTextColor(0)
  }
  doc.save(fileName)
}

export async function downloadExcel(spec, fileName) {
  const { default: writeXlsxFile } = await import('write-excel-file/universal-single-thread')
  const n = Math.max(...spec.sections.map((s) => s.columns.length), 2)
  const blank = (k) => Array.from({ length: k }, () => null)
  const span = (value, style = {}) => [{ value, columnSpan: n, ...style }, ...blank(n - 1)]
  const data = [
    span(spec.showroom?.name || 'Pusaka Motor', { fontWeight: 'bold', fontSize: 14 }),
    ...(spec.showroom?.line ? [span(spec.showroom.line, { textColor: '#475569' })] : []),
    span(spec.title, { fontWeight: 'bold', fontSize: 12 }),
    span(spec.period || '', { textColor: '#475569' }),
    blank(n),
  ]
  const width = Array.from({ length: n }, () => 10)
  const fill = (cells) => [...cells, ...blank(n - cells.length)]

  for (const sec of spec.sections) {
    if (sec.heading) data.push(fill([{ value: sec.heading, fontWeight: 'bold' }]))
    if (!sec.hideHead) {
      data.push(fill(sec.columns.map((c) => ({ value: c.label, fontWeight: 'bold', textColor: '#ffffff', backgroundColor: '#0f766e', align: c.type && c.type !== 'text' ? 'right' : 'left' }))))
    }
    sec.columns.forEach((c, i) => { width[i] = Math.max(width[i], Math.min(String(c.label).length + 2, 50)) })
    for (const r of sec.rows) {
      data.push(fill(r.cells.map((v, i) => {
        const type = sec.columns[i]?.type
        const base = { fontWeight: r.bold ? 'bold' : undefined, backgroundColor: r.bold ? '#f1f5f9' : undefined }
        if (i === 0 && r.indent) base.indent = r.indent
        const empty = v === null || v === undefined || v === ''
        if (!empty && (type === 'money' || type === 'int')) return { ...base, value: Number(v), type: Number, format: '#,##0;(#,##0)' }
        if (!empty && type === 'pct') return { ...base, value: Number(v), type: Number, format: '0.00%' }
        width[i] = Math.max(width[i], Math.min(String(v ?? '').length + 2 + (r.indent || 0) * 2, 60))
        return { ...base, value: empty ? '' : String(v) }
      })))
      r.cells.forEach((v, i) => { if (['money', 'int'].includes(sec.columns[i]?.type)) width[i] = Math.max(width[i], 16) })
    }
    data.push(blank(n))
  }
  for (const note of spec.notes || []) data.push(span(note, { fontStyle: 'italic' }))

  const blob = await writeXlsxFile(data, { columns: width.map((w) => ({ width: w })), sheet: 'Laporan', orientation: spec.orientation || 'portrait' }).toBlob()
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a'); a.href = url; a.download = fileName; a.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
