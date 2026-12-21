import useCashAccounts from '../lib/useCashAccounts'
import { Select } from './ui'

/** Pilihan akun kas atau bank tempat uang dibayar/diterima. */
export default function CashSelect({ label = 'Dibayar lewat', value, onChange, extra = [], className }) {
  const { options } = useCashAccounts()
  return (
    <Select label={label} className={className} placeholder="Kas" options={[...options, ...extra]}
      value={value || '1101'} onChange={(e) => onChange(e.target.value || '1101')} />
  )
}
