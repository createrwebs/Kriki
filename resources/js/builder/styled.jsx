import React from 'react'

// Layouts that the styled templates use. Each returns the body of a section, or null when the
// section keeps the classic layout. Text stays editable in the Builder the same way as elsewhere.

const ICON_PATHS = {
    tooth: 'M7 3c-2.2 0-4 1.9-4 4.6 0 2.5 1.2 4.1 1.8 6.6.5 2.3.9 6.8 2.6 6.8 1.5 0 1.6-3.6 2.4-5.4.4-.9.7-1.3 1.2-1.3s.8.4 1.2 1.3c.8 1.8.9 5.4 2.4 5.4 1.7 0 2.1-4.5 2.6-6.8.6-2.5 1.8-4.1 1.8-6.6C21 4.9 19.2 3 17 3c-1.9 0-3 1-5 1S8.9 3 7 3Z',
    sparkle: 'M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6',
    leaf: 'M5 19c0-8 5-14 14-14 0 9-6 14-14 14Zm0 0 7-7',
    drop: 'M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11Z',
    home: 'M3 11 12 4l9 7M5 10v10h14V10M10 20v-6h4v6',
    building: 'M4 21V5l8-2v18M12 9h8v12M7 8h2M7 12h2M7 16h2M15 13h2M15 17h2M3 21h18',
    bolt: 'M13 2 4 14h7l-1 8 9-12h-7l1-8Z',
    wind: 'M3 8h11a3 3 0 1 0-3-3M3 12h15a3 3 0 1 1-3 3M3 16h8',
    snow: 'M12 2v20M4.9 6.5l14.2 11M19.1 6.5 4.9 17.5M9 4l3 2 3-2M9 20l3-2 3 2',
    tool: 'M14.7 6.3a4 4 0 0 0-5.4 5.2L3 17.8V21h3.2l6.3-6.3a4 4 0 0 0 5.2-5.4l-2.6 2.6-2.4-.6-.6-2.4 2.6-2.6Z',
    calendar: 'M4 6h16v14H4zM4 10h16M8 3v5M16 3v5',
    chat: 'M4 5h16v11H9l-5 4V5Z',
    shield: 'M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6l-8-3Zm-3 9 2 2 4-4',
    star: 'm12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9L12 3Z',
    chart: 'M4 20V10M10 20V4M16 20v-7M22 20H2',
    target: 'M12 3a9 9 0 1 0 9 9M12 7a5 5 0 1 0 5 5M12 11a1 1 0 1 0 1 1M21 3l-9 9',
    pen: 'M4 20h4L19 9l-4-4L4 16v4ZM13 7l4 4',
    heart: 'M12 20s-8-4.6-8-10.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 8 2.5C20 15.4 12 20 12 20Z',
    pool: 'M3 17c2 1.3 4 1.3 6 0s4-1.3 6 0 4 1.3 6 0M3 21c2 1.3 4 1.3 6 0s4-1.3 6 0 4 1.3 6 0M8 15V5a2 2 0 0 1 4 0M16 15V5a2 2 0 0 0-4 0M8 9h8',
    sun: 'M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10ZM12 1v3M12 20v3M1 12h3M20 12h3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1',
    plate: 'M12 6a6 6 0 1 0 0 12 6 6 0 0 0 0-12ZM3 4v7a2 2 0 0 0 2 2v7M5 4v5M21 4c-2 0-3 2-3 5s1 4 3 4v7',
    user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4 21a8 8 0 0 1 16 0',
    phone: 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z',
    clipboard: 'M9 4h6v3H9zM7 5H5v16h14V5h-2M9 12l2 2 4-4',
}

const ICON_WORDS = [
    [/ฟัน|ทันต|จัดฟัน|อุด|ขูด|รากฟัน|tooth|dental/i, 'tooth'],
    [/ฟอกสี|ขาว|เงา|ใส|whit|glow/i, 'sparkle'],
    [/ผิว|หน้า|ความงาม|ทรีตเมนต์|facial|skin/i, 'drop'],
    [/สปา|นวด|ธรรมชาติ|สมุนไพร|ออร์แกนิก|spa|herb/i, 'leaf'],
    [/สระ|ว่ายน้ำ|pool|วิลล่า/i, 'pool'],
    [/อาหาร|ดินเนอร์|ร้านอาหาร|ห้องอาหาร|dining|chef/i, 'plate'],
    [/ทริป|ท่องเที่ยว|เดินทาง|ทะเล|ชายหาด|พระอาทิตย์|journey|beach/i, 'sun'],
    [/แอร์|ความเย็น|เย็น|cool|air/i, 'snow'],
    [/ล้าง|ทำความสะอาด|ฝุ่น|ท่อลม|clean|duct/i, 'wind'],
    [/ไฟฟ้า|ไฟ|พลังงาน|electric|energy/i, 'bolt'],
    [/ซ่อม|ติดตั้ง|ช่าง|บำรุง|repair|install|fix/i, 'tool'],
    [/บ้าน|ที่อยู่|residential|home/i, 'home'],
    [/อาคาร|สำนักงาน|โรงงาน|พาณิชย์|commercial|office/i, 'building'],
    [/การตลาด|โฆษณา|ยอดขาย|เติบโต|รายงาน|marketing|growth/i, 'chart'],
    [/แบรนด์|ออกแบบ|ดีไซน์|โลโก้|brand|design/i, 'pen'],
    [/กลยุทธ์|เป้าหมาย|แผน|strategy|goal/i, 'target'],
    [/นัด|จอง|ตาราง|ปฏิทิน|book|schedule/i, 'calendar'],
    [/ปรึกษา|พูดคุย|ติดต่อ|consult|chat/i, 'chat'],
    [/ปลอดภัย|รับประกัน|มาตรฐาน|ประกัน|safe|warrant|insur/i, 'shield'],
    [/ดูแล|ใส่ใจ|รัก|care|love/i, 'heart'],
    [/ทีม|ผู้เชี่ยวชาญ|แพทย์|หมอ|team|expert/i, 'user'],
    [/โทร|สายด่วน|call|phone/i, 'phone'],
    [/แผนการรักษา|ประเมิน|ตรวจ|plan|check/i, 'clipboard'],
]

export function iconFor(text, index = 0) {
    const found = ICON_WORDS.find(([pattern]) => pattern.test(String(text || '')))
    const fallback = ['sparkle', 'star', 'shield', 'heart', 'target', 'chat']
    return found ? found[1] : fallback[index % fallback.length]
}

export function Icon({ name, className = 'bp-icon' }) {
    return (
        <svg className={className} viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d={ICON_PATHS[name] || ICON_PATHS.sparkle} fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    )
}

function picture(url) {
    return url ? { backgroundImage: `url("${String(url).replace(/["\\]/g, '')}")` } : undefined
}

/** A short label written as "label · rest of the text" at the start of a section's body, shown above the heading. */
export function splitEyebrow(text) {
    const match = String(text || '').match(/^\s*([^\n·]{1,40})\s·(?:\s+([\s\S]*))?$/u)
    return match ? { eyebrow: match[1].trim(), rest: match[2] ?? '' } : { eyebrow: '', rest: String(text || '') }
}

/**
 * The body of a section in one of the styled layouts, or null to keep the classic one.
 * `ed` makes an editable element: ed('h2', text, commit, className).
 */
export function styledBody({ section, cleanText, imageUrl, pageTitle, action, ed, commits, extract }) {
    const { type, variant, items } = section
    const { eyebrow, rest } = splitEyebrow(cleanText)
    // The small label above a heading is kept when the owner edits the text under it, and the other way round.
    const saveBody = (text) => commits.body.save(eyebrow ? `${eyebrow} · ${String(text || '').trim()}` : text)
    const saveEyebrow = (text) => {
        const label = String(text || '').replace(/[·\n]/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 40)
        commits.body.save(label ? `${label} · ${rest}` : rest)
    }
    const heading = ed('h2', commits.heading.value, commits.heading.save)
    const lead = rest || commits.editable ? ed('p', rest, saveBody) : null
    const top = eyebrow ? ed('span', eyebrow, saveEyebrow, 'bp-eyebrow') : null
    const itemTitle = (item, tag = 'h3') => ed(tag, item.title, (text) => commits.itemTitle(item.id, text))
    const itemBody = (item, text, tag = 'p') => (text || commits.editable ? ed(tag, text, (next) => commits.itemBody(item, next)) : null)

    if (type === 'hero' && variant === 'image') {
        return (
            <>
                <div className={`bp-hero-photo${imageUrl ? '' : ' bp-art'}`} style={picture(imageUrl)} aria-hidden="true" />
                <div className="bp-hero-inner">
                    {top}
                    {heading}
                    {lead}
                    {action}
                </div>
                {items.length ? (
                    <ul className="bp-strip" aria-label="จุดเด่น">
                        {items.map((item) => <li key={item.id}>{itemTitle(item, 'span')}</li>)}
                    </ul>
                ) : null}
            </>
        )
    }

    if (type === 'hero' && variant === 'banner') {
        return (
            <>
                <div className={`bp-hero-photo${imageUrl ? '' : ' bp-art'}`} style={picture(imageUrl)} aria-hidden="true" />
                <div className="bp-hero-inner">
                    {heading}
                    {lead}
                    <p className="bp-crumbs" aria-label="ตำแหน่งของหน้านี้">หน้าแรก <span aria-hidden="true">›</span> <b>{pageTitle}</b></p>
                    {action}
                </div>
            </>
        )
    }

    if (type === 'feature-grid' && variant === 'icons') {
        return (
            <>
                <div className="bp-copy bp-center">{top}{heading}{lead}</div>
                <div className="bp-tiles">
                    {items.map((item, index) => (
                        <article key={item.id} className="bp-tile">
                            <span className="bp-tile-icon"><Icon name={iconFor(`${item.title} ${item.body}`, index)} /></span>
                            {itemTitle(item)}
                            {itemBody(item, item.body)}
                        </article>
                    ))}
                </div>
                {action}
            </>
        )
    }

    if (type === 'cards' && variant === 'photo') {
        return (
            <>
                <div className="bp-copy bp-center">{top}{heading}{lead}</div>
                <div className="bp-photo-cards">
                    {items.map((item, index) => {
                        const photo = extract(item.body)
                        return (
                            <article key={item.id} className="bp-photo-card">
                                <div className={`bp-photo-card-image${photo.imageUrl ? '' : ' bp-art'}`} style={picture(photo.imageUrl)} aria-hidden="true" />
                                <div className="bp-photo-card-panel">
                                    <span className="bp-tile-icon"><Icon name={iconFor(`${item.title} ${photo.cleanText}`, index)} /></span>
                                    {itemTitle(item)}
                                    {itemBody(item, photo.cleanText)}
                                </div>
                            </article>
                        )
                    })}
                </div>
                {action}
            </>
        )
    }

    if (type === 'steps') {
        return (
            <div className={imageUrl ? 'bp-steps-grid' : undefined}>
                <div>
                    <div className="bp-copy">{top}{heading}{lead}</div>
                    <ol className="bp-steps-list">
                        {items.map((item, index) => (
                            <li key={item.id}>
                                <span className="bp-step-icon"><Icon name={iconFor(`${item.title} ${item.body}`, index)} /></span>
                                <div>
                                    {itemTitle(item)}
                                    {itemBody(item, item.body)}
                                </div>
                            </li>
                        ))}
                    </ol>
                    {action}
                </div>
                {imageUrl ? <div className="bp-steps-photo" style={picture(imageUrl)} role="img" aria-label={commits.heading.value} /> : null}
            </div>
        )
    }

    if (type === 'stats') {
        return (
            <>
                <div className="bp-copy bp-center">{top}{heading}{lead}</div>
                <dl className="bp-stats-list">
                    {items.map((item) => (
                        <div key={item.id} className="bp-stat">
                            {ed('dt', item.title, (text) => commits.itemTitle(item.id, text))}
                            {ed('dd', item.body, (text) => commits.itemBody(item, text))}
                        </div>
                    ))}
                </dl>
                {action}
            </>
        )
    }

    if (type === 'logos') {
        return (
            <div className="bp-logos-row">
                <div className="bp-copy">{top}{heading}{lead}</div>
                <ul className="bp-logo-list">
                    {items.map((item, index) => (
                        <li key={item.id} className={`bp-logo bp-logo-${index % 4}`}>
                            <span className="bp-logo-mark" aria-hidden="true" />
                            {itemTitle(item, 'span')}
                        </li>
                    ))}
                </ul>
            </div>
        )
    }

    if (type === 'cta' && variant === 'image') {
        return (
            <div className="bp-banner">
                <div className={`bp-banner-photo${imageUrl ? '' : ' bp-art'}`} style={picture(imageUrl)} aria-hidden="true" />
                <div className="bp-banner-copy">
                    {top}
                    {heading}
                    {lead}
                    {action}
                </div>
            </div>
        )
    }

    return null
}

/** The page the header button leads to: the booking page, else the contact page. */
export function headerAction(blueprint) {
    const booking = blueprint.pages.find((p) => p.sections.some((s) => s.type === 'booking'))
    if (booking) return { href: booking.route, label: 'นัดหมาย / จองคิว' }
    const contact = blueprint.pages.find((p) => p.route === '/contact' || /ติดต่อ/.test(p.title))
    return contact ? { href: contact.route, label: 'ติดต่อเรา' } : null
}
