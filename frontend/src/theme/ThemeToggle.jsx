import Icon from '../components/Icon'
import { useTheme } from './index'

/**
 * Theme switch. `variant="icon"` is a single sun/moon button (header top bar);
 * the default is a segmented control with both options (footer preferences).
 */
export default function ThemeToggle({ variant = 'segmented', className = '' }) {
  const [theme, setTheme] = useTheme()
  if (variant === 'icon') {
    const next = theme === 'dark' ? 'light' : 'dark'
    return (
      <button type="button" onClick={() => setTheme(next)} aria-label={next === 'dark' ? 'Switch to dark mode' : 'Switch to light mode'} title={next === 'dark' ? 'Dark mode' : 'Light mode'} className={`grid h-[1.65rem] w-[1.65rem] shrink-0 place-items-center rounded-full opacity-90 transition-opacity hover:bg-white/15 hover:opacity-100 ${className}`}>
        <Icon name={theme === 'dark' ? 'sun' : 'moon'} className="h-[1.05rem] w-[1.05rem]" />
      </button>
    )
  }
  return (
    <div role="group" aria-label="Theme" className={`flex overflow-hidden rounded-full bg-white/10 p-0.5 ring-1 ring-white/15 ${className}`}>
      {[['light', 'sun', 'Light'], ['dark', 'moon', 'Dark']].map(([value, icon, label]) => (
        <button key={value} type="button" onClick={() => setTheme(value)} aria-pressed={theme === value} className={`flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[0.72rem] font-bold transition-colors duration-200 ${theme === value ? 'bg-white text-[#1c1c1e]' : 'text-white/80 hover:text-white'}`}>
          <Icon name={icon} className="h-3.5 w-3.5" />{label}
        </button>
      ))}
    </div>
  )
}
