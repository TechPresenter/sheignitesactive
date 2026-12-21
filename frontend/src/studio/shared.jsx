// Shared bits for the home page sections.

/** Reference-style section title: bold uppercase title, lighter grey subtitle, centred. */
export function Title({ title, sub, tone = 'ink', className = '', as: Tag = 'h2' }) {
  const color = tone === 'white' ? '!text-white' : tone === 'red' ? '!text-brand' : ''
  return (
    <div className={`text-center ${className}`}>
      <Tag className={`st-display text-[1.75rem] md:text-[2.15rem] ${color}`}>{title}</Tag>
      {sub && <p className={`mt-1 text-base font-light md:text-lg ${tone === 'white' ? 'text-white/65' : 'text-muted'}`}>{sub}</p>}
    </div>
  )
}

export const isPhoto = (url) => /\.(jpe?g|png|webp)(\?|$)/i.test(url || '')
