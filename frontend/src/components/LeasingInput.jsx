import MasterSelect from './MasterSelect'

/** Perusahaan leasing: dipilih dari data master; leasing baru bisa ditambah langsung. */
export default function LeasingInput({ value, onChange, label = 'Perusahaan leasing', required = true }) {
  return <MasterSelect group="leasing" label={label} value={value} onChange={onChange} required={required} />
}
