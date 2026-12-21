import { useMemo, useState } from 'react'
import Icon from '../components/Icon'
import { Collapse, EmptyState, PageHeader, PageLoader, PillButton, Reveal } from '../components/ui'
import { api } from '../lib/api'
import { useAsync, useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import PageBlocks from '../builder/PageBlocks'
import { v } from '../builder/lib'
import { t } from '../i18n'

function Question({ item, open, onToggle }) {
  return (
    <div className={`border-b border-line last:border-0 ${open ? 'bg-zebra' : ''}`}>
      <h3>
        <button type="button" onClick={onToggle} aria-expanded={open} className="flex w-full items-center justify-between gap-4 px-4 py-4 text-left text-[0.95rem] font-semibold text-ink transition-colors hover:text-brand md:px-6">
          <span>{item.question}</span>
          <span className={`grid h-7 w-7 shrink-0 place-items-center rounded-full transition-all duration-300 ${open ? 'rotate-180 bg-brand text-white' : 'bg-tile text-ink'}`}><Icon name="chevron-down" className="h-4 w-4" strokeWidth={2} /></span>
        </button>
      </h3>
      <Collapse open={open}>
        {/* answer_html is trusted, pre-rendered by the server */}
        {item.answer_html ? <div className="prose-si px-4 pb-5 text-sm md:px-6" dangerouslySetInnerHTML={{ __html: item.answer_html }} /> : <p className="whitespace-pre-line px-4 pb-5 text-sm leading-relaxed text-ink-soft md:px-6">{item.answer}</p>}
      </Collapse>
    </div>
  )
}

export default function Faqs() {
  useTitle(t('Frequently asked questions'))
  const { contact, chatEnabled } = useStore()
  const { data, loading, error } = useAsync(() => api.get('/faqs'), [])
  const [q, setQ] = useState('')
  const [cat, setCat] = useState('')
  const [openId, setOpenId] = useState(null)
  const groups = useMemo(() => ((data && Array.isArray(data.groups) && data.groups) || []).filter((g) => g && Array.isArray(g.items) && g.items.length), [data])
  const term = q.trim().toLowerCase()
  const shown = useMemo(() => groups
    .filter((g) => !cat || g.category === cat)
    .map((g) => ({ ...g, items: term ? g.items.filter((it) => `${it.question} ${it.answer || ''}`.toLowerCase().includes(term)) : g.items }))
    .filter((g) => g.items.length), [groups, cat, term])
  const idOf = (g, it, i) => it.id || `${g.category}-${i}`

  return (
    <PageBlocks page="faqs" native={{
      faqs_head: (c) => <PageHeader crumbs={[{ to: '/', label: t('Home') }, { label: t('FAQs') }]} title={v(c, 'title')} text={v(c, 'text')} />,
      faqs_list: (c) => <div className="container-x max-w-[58rem] pt-5">
        {c.search !== false && <label className="flex h-13 items-center gap-3 rounded-full bg-tile px-5 transition-shadow focus-within:shadow-[0_0_0_2px_var(--color-brand)]">
          <Icon name="search" className="h-5 w-5 shrink-0 text-ink-soft" />
          <span className="sr-only">{t('Search questions')}</span>
          <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search questions')} autoComplete="off" className="h-full w-full min-w-0 bg-transparent text-[0.95rem] text-ink outline-none placeholder:text-muted" />
        </label>}
        {groups.length > 1 && (
          <div className="no-scrollbar -mx-4 mt-4 flex gap-2 overflow-x-auto px-4 sm:mx-0 sm:flex-wrap sm:px-0">
            <button type="button" onClick={() => setCat('')} aria-pressed={!cat} className={`chip shrink-0 ${!cat ? '!border-brand !bg-brand !text-white' : ''}`}>{t('All topics')}</button>
            {groups.map((g) => <button key={g.category} type="button" onClick={() => setCat(g.category)} aria-pressed={cat === g.category} className={`chip shrink-0 ${cat === g.category ? '!border-brand !bg-brand !text-white' : ''}`}>{g.category}</button>)}
          </div>
        )}

        {loading ? <PageLoader /> : error || groups.length === 0 ? (
          <EmptyState icon="chat" title={t('Answers are on their way')} text={t('We are putting our most asked questions together. Until then, write to us and we will help.')}>
            <PillButton to="/contact">{t('Contact us')}</PillButton>
          </EmptyState>
        ) : shown.length === 0 ? (
          <EmptyState icon="search" title={t('No matching questions')} text={t('Try a different word, or ask us directly.')}>
            <PillButton variant="outline" onClick={() => { setQ(''); setCat('') }}>{t('Clear search')}</PillButton>
          </EmptyState>
        ) : (
          <div className="mt-7 space-y-7" aria-live="polite">
            {shown.map((g) => (
              <Reveal as="section" key={g.category}>
                <h2 className="mb-3 text-lg font-bold md:text-xl">{g.category}</h2>
                <div className="overflow-hidden rounded-2xl bg-surface ring-1 ring-line">
                  {g.items.map((it, i) => { const id = idOf(g, it, i); return <Question key={id} item={it} open={openId === id} onToggle={() => setOpenId(openId === id ? null : id)} /> })}
                </div>
              </Reveal>
            ))}
          </div>
        )}

      </div>,
      faqs_help: (c) => <div className="container-x max-w-[58rem] pb-6 pt-10"><Reveal>
          <div className="bx-card rounded-2xl bg-soft px-5 py-7 text-center ring-1 ring-line md:px-10 md:py-9">
            <span className="mx-auto grid h-12 w-12 place-items-center rounded-full bg-surface text-brand ring-1 ring-line"><Icon name="chat" className="h-5 w-5" /></span>
            <h2 className="mt-3 text-xl font-bold">{v(c, 'title')}</h2>
            <p className="mx-auto mt-1 max-w-md text-sm text-muted">{v(c, 'text')}</p>
            <div className="mt-5 flex flex-wrap justify-center gap-3">
              <PillButton to="/contact">{t('Contact us')}</PillButton>
              {contact.waLink && <PillButton href={contact.waLink} target="_blank" rel="noopener noreferrer" variant="outline" icon="whatsapp">{t('WhatsApp us')}</PillButton>}
              {chatEnabled && <PillButton variant="outline" icon="spark" onClick={() => window.dispatchEvent(new Event('si:chat-open'))}>{t('Ask our assistant')}</PillButton>}
            </div>
          </div>
        </Reveal></div>,
    }} />
  )
}
