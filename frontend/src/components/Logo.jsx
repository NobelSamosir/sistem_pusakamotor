/** Logo showroom; tanpa logo tampil huruf awal nama showroom. */
export default function Logo({ url, name, className = 'h-9 w-9 rounded-lg text-sm' }) {
  if (url) return <img src={url} alt={`Logo ${name}`} className={`${className} bg-white object-contain`} />
  const inisial = (name || 'PM').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()
  return <div className={`${className} flex items-center justify-center bg-teal-600 font-bold text-white`}>{inisial}</div>
}
