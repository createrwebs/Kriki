import { anchorFor, contactLinks, opensElsewhere, safeHref } from './links.js'
import React from 'react'
import { themeColours } from './colors.js'
import { headerAction, styledBody } from './styled.jsx'

function extractTrustedImageUrl(text) {
    if (typeof text !== 'string' || ! text) return { cleanText: '', imageUrl: null, rawTag: '' }
    const tagMatch = text.match(/\[(?:Hero|Section)\s+Image:\s*((?:https?:\/\/images\.unsplash\.com\/|\/build\/assets\/|\/assets\/|\/storage\/)[^\s\]]+)\]/i)
    if (tagMatch) {
        return {
            cleanText: text.replace(tagMatch[0], '').trim(),
            imageUrl: tagMatch[1],
            rawTag: tagMatch[0],
        }
    }
    const inlineMatch = text.match(/(?:ภาพหลัก|ภาพประกอบ)\s*(?:\([^)]*\))?:\s*((?:https?:\/\/images\.unsplash\.com\/|\/build\/assets\/|\/assets\/|\/storage\/)\S+)/i)
    if (inlineMatch) {
        return {
            cleanText: text.replace(inlineMatch[0], '').replace(/\s*·\s*$/, '').trim(),
            imageUrl: inlineMatch[1],
            rawTag: `[Section Image: ${inlineMatch[1]}]`,
        }
    }
    return { cleanText: text, imageUrl: null, rawTag: '' }
}

function stripWidgetTag(heading) {
    if (typeof heading !== 'string') return { cleanHeading: '', widgetTag: '' }
    const match = heading.match(/\s*(\[widget:(?:form|news|cart)\])\s*/i)
    if (match) {
        return {
            cleanHeading: heading.replace(match[0], ' ').trim() || heading,
            widgetTag: match[1],
        }
    }
    return { cleanHeading: heading, widgetTag: '' }
}

function parseFieldSpec(item) {
    const rawBody = String(item?.body || '').trim()
    let fieldType = 'text'
    let placeholder = rawBody || `กรอก${item?.title || 'ข้อมูล'}`
    let options = []
    const typeMatch = rawBody.match(/\[type:([a-z]+)\]/i)
    if (typeMatch) {
        fieldType = typeMatch[1].toLowerCase()
        if (fieldType === 'select') {
            const optMatch = rawBody.split(/ตัวเลือก:|options:/i)[1]
            options = optMatch ? optMatch.split(',').map((s) => s.trim()).filter(Boolean) : ['ตัวเลือกที่ 1', 'ตัวเลือกที่ 2']
        }
    } else if (/textarea|ข้อความหลายบรรทัด|รายละเอียด/i.test(rawBody)) {
        fieldType = 'textarea'
    } else if (/select|ตัวเลือก:/i.test(rawBody)) {
        fieldType = 'select'
        const optMatch = rawBody.split(/ตัวเลือก:|options:/i)[1]
        options = optMatch ? optMatch.split(',').map((s) => s.trim()).filter(Boolean) : ['ตัวเลือกที่ 1', 'ตัวเลือกที่ 2']
    } else if (/email|อีเมล/i.test(item?.title || rawBody)) {
        fieldType = 'email'
    } else if (/tel|phone|เบอร์โทร/i.test(item?.title || rawBody)) {
        fieldType = 'tel'
    } else if (/date|วันที่/i.test(item?.title || rawBody)) {
        fieldType = 'date'
    } else if (/file|แนบสลิป|อัปโหลด/i.test(item?.title || rawBody)) {
        fieldType = 'file'
    }
    const cleanPlaceholder = placeholder.replace(/\[type:[^\]]+\]/gi, '').trim()
    return { fieldType, placeholder: cleanPlaceholder, options, typeTag: typeMatch ? typeMatch[0] : '' }
}

const FORM_MESSAGES = {
    sent: 'ส่งข้อมูลเรียบร้อยแล้ว ขอบคุณที่ติดต่อเรา',
    tooMany: 'ส่งบ่อยเกินไป กรุณารอสักครู่แล้วลองใหม่',
    failed: 'ส่งไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
    preview: 'ฟอร์มนี้จะส่งข้อมูลได้จริงเมื่อสร้างเป็นโปรเจกต์แล้ว',
}

function firstErrorMessage(body) {
    const errors = body && typeof body === 'object' ? body.errors : null
    if (errors && typeof errors === 'object') {
        const first = Object.values(errors).flat().find((message) => typeof message === 'string')
        if (first) return first
    }
    return typeof body?.message === 'string' && body.message ? body.message : FORM_MESSAGES.failed
}

/** A form a visitor can fill in and send. Without an endpoint (Builder preview) it only shows the fields. */
function LiveForm({ sectionId, items, endpoint }) {
    const fields = items.map((item) => ({ item, spec: parseFieldSpec(item) })).filter(({ spec }) => spec.fieldType !== 'file')
    const [values, setValues] = React.useState({})
    const [trap, setTrap] = React.useState('')
    const [state, setState] = React.useState({ status: 'idle', message: '' })
    const sending = state.status === 'sending'

    const submit = async (event) => {
        event.preventDefault()
        if (! endpoint || sending) return
        setState({ status: 'sending', message: '' })
        try {
            const response = await fetch(`${endpoint}/${sectionId}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ fields: values, website: trap }),
            })
            if (response.ok) {
                setValues({})
                setState({ status: 'sent', message: FORM_MESSAGES.sent })
                return
            }
            const body = await response.json().catch(() => null)
            setState({ status: 'error', message: response.status === 429 ? FORM_MESSAGES.tooMany : firstErrorMessage(body) })
        } catch {
            setState({ status: 'error', message: FORM_MESSAGES.failed })
        }
    }

    const bind = (id) => ({
        name: id,
        value: values[id] ?? '',
        onChange: (e) => setValues((current) => ({ ...current, [id]: e.target.value })),
        readOnly: ! endpoint || undefined,
        disabled: sending || undefined,
    })

    return (
        <form className="bp-widget-form" onSubmit={submit} noValidate={! endpoint || undefined}>
            <div className="bp-form-grid">
                {fields.map(({ item, spec }) => (
                    <label key={item.id} className={spec.fieldType === 'textarea' ? 'bp-form-field bp-form-full' : 'bp-form-field'}>
                        <span className="bp-form-label">{item.title}</span>
                        {spec.fieldType === 'textarea' ? (
                            <textarea rows={3} placeholder={spec.placeholder} {...bind(item.id)} />
                        ) : spec.fieldType === 'select' ? (
                            <select {...bind(item.id)} disabled={! endpoint || sending || undefined}>
                                <option value="">{spec.placeholder.split(/ตัวเลือก:|options:/i)[0].trim() || 'กรุณาเลือก...'}</option>
                                {spec.options.map((opt) => <option key={opt} value={opt}>{opt}</option>)}
                            </select>
                        ) : (
                            <input type={spec.fieldType} placeholder={spec.placeholder} {...bind(item.id)} />
                        )}
                    </label>
                ))}
            </div>
            <input
                type="text" name="website" value={trap} onChange={(e) => setTrap(e.target.value)}
                tabIndex={-1} autoComplete="off" aria-hidden="true" className="bp-form-trap"
            />
            {endpoint ? (
                <button type="submit" className="bp-demo-action" disabled={sending || undefined}>
                    {sending ? 'กำลังส่ง...' : 'ส่งข้อมูล'}
                </button>
            ) : (
                <p className="bp-form-status">{FORM_MESSAGES.preview}</p>
            )}
            {state.message ? (
                <p className={`bp-form-status bp-form-${state.status}`} role={state.status === 'error' ? 'alert' : 'status'}>{state.message}</p>
            ) : null}
        </form>
    )
}

const BOOKING_MESSAGES = {
    loading: 'กำลังโหลดบริการ...',
    closed: 'ตอนนี้ยังไม่เปิดรับจองออนไลน์',
    failed: 'โหลดข้อมูลไม่สำเร็จ กรุณาลองใหม่',
    noTimes: 'วันนี้ไม่มีเวลาว่าง ลองเลือกวันอื่น',
    taken: 'เวลานี้มีคนจองแล้ว กรุณาเลือกเวลาอื่น',
    tooMany: 'จองบ่อยเกินไป กรุณารอสักครู่แล้วลองใหม่',
    preview: 'ส่วนจองคิวจะทำงานเมื่อสร้างเป็นโปรเจกต์ แล้วตั้งบริการและเวลาเปิดในหน้า "การจอง" ของโปรเจกต์',
}

function bookingDates(first, last, openWeekdays = null, closedDates = [], limit = 21) {
    const [y, m, d] = String(first || '').split('-').map(Number)
    if (! y || ! m || ! d) return []
    const dates = []
    for (let i = 0; i < limit; i += 1) {
        const date = new Date(Date.UTC(y, m - 1, d + i))
        const value = date.toISOString().slice(0, 10)
        if (last && value > last) break
        const isoWeekday = date.getUTCDay() === 0 ? 7 : date.getUTCDay()
        dates.push({
            value,
            closed: (Array.isArray(openWeekdays) && ! openWeekdays.includes(isoWeekday)) || closedDates.includes(value),
            weekday: new Intl.DateTimeFormat('th-TH', { weekday: 'short', timeZone: 'UTC' }).format(date),
            label: new Intl.DateTimeFormat('th-TH', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(date),
        })
    }
    return dates
}

function bahtLabel(price) {
    if (price === null || price === undefined) return ''
    return `฿${Number(price).toLocaleString('th-TH', { maximumFractionDigits: 2 })}`
}

/** What the booking section looks like before the site is a project (Builder preview). */
function BookingPreview() {
    return (
        <div className="bp-booking">
            <div className="bp-booking-step">
                <span className="bp-form-label">1. เลือกบริการ</span>
                <div className="bp-booking-chips">
                    <span className="bp-booking-chip bp-booking-on">บริการตัวอย่าง · 60 นาที</span>
                    <span className="bp-booking-chip">บริการตัวอย่าง · 30 นาที</span>
                </div>
            </div>
            <div className="bp-booking-step">
                <span className="bp-form-label">2. เลือกวันและเวลา</span>
                <div className="bp-booking-chips">
                    {['09:00', '10:00', '11:00', '13:00'].map((time) => <span key={time} className="bp-booking-chip">{time}</span>)}
                </div>
            </div>
            <p className="bp-form-status">{BOOKING_MESSAGES.preview}</p>
        </div>
    )
}

/** Lets a visitor pick a service, a day and a free time, and book it. Times come from the site owner's booking desk. */
/** A booking whose deposit is due: pay it on Stripe, then see it confirmed when Stripe tells the shop. */
function DepositPanel({ endpoint, held, onDone }) {
    const [state, setState] = React.useState({ status: 'idle', message: '' })
    const [phase, setPhase] = React.useState(() => {
        if (typeof window === 'undefined') return 'due'
        const value = new URLSearchParams(window.location.search).get('krikkit_deposit')
        return value === 'paid' ? 'checking' : 'due'
    })

    React.useEffect(() => {
        if (typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('krikkit_deposit')) {
            const url = new URL(window.location.href)
            url.searchParams.delete('krikkit_deposit')
            window.history.replaceState(null, '', url.pathname + url.search + url.hash)
        }
        let alive = true
        let tries = 0
        const look = async () => {
            tries += 1
            try {
                const response = await fetch(`${endpoint}/booking?token=${encodeURIComponent(held.token)}`, { headers: { Accept: 'application/json' } })
                const body = await response.json().catch(() => null)
                const booking = body?.booking
                if (! alive) return
                if (response.status === 404) { onDone(null); return }
                if (booking && booking.status !== 'awaiting_deposit') {
                    if (booking.deposit_status === 'paid') {
                        onDone(`ชำระมัดจำแล้ว ${booking.status === 'pending' ? 'ร้านจะยืนยันการจองกับคุณอีกครั้ง' : 'จองเรียบร้อยแล้ว'}: ${booking.service}${booking.staff ? ` กับ ${booking.staff}` : ''}`)
                    } else {
                        onDone('หมดเวลาชำระมัดจำ การจองนี้ถูกยกเลิกแล้ว กรุณาเลือกเวลาใหม่')
                    }
                    return
                }
            } catch { /* look again */ }
            if (alive && phase === 'checking' && tries < 20) setTimeout(look, 3000)
            else if (alive && phase === 'checking') setPhase('slow')
        }
        look()
        return () => { alive = false }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [])

    const pay = async () => {
        setState({ status: 'sending', message: '' })
        try {
            const response = await fetch(`${endpoint}/deposit`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ token: held.token, return_url: window.location.origin + window.location.pathname }),
            })
            const body = await response.json().catch(() => null)
            if (response.ok && typeof body?.url === 'string' && body.url.startsWith('https://checkout.stripe.com/')) {
                window.location.assign(body.url)
                return
            }
            if (response.status === 409 || response.status === 404) { onDone(firstErrorMessage(body)); return }
            setState({ status: 'error', message: response.status === 429 ? BOOKING_MESSAGES.tooMany : firstErrorMessage(body) })
        } catch {
            setState({ status: 'error', message: FORM_MESSAGES.failed })
        }
    }

    const due = held.due ? new Date(held.due) : null
    // The shop's own clock, the same one its booking times are in.
    let dueText = null
    try { dueText = due ? due.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit', ...(held.tz ? { timeZone: held.tz } : {}) }) : null } catch { dueText = null }
    return (
        <div className="bp-booking bp-deposit" role="status">
            <strong>{held.service}{held.time ? ` · ${held.time}` : ''}</strong>
            {phase === 'checking' ? <p className="bp-form-status bp-form-sending">กำลังยืนยันการชำระมัดจำกับ Stripe...</p> : null}
            {phase === 'slow' ? <p className="bp-form-status">Stripe ยังไม่แจ้งยืนยัน ถ้าตัดเงินแล้ว คุณจะได้รับอีเมลยืนยันการจอง</p> : null}
            {phase === 'due' ? (
                <>
                    <p>ชำระมัดจำ <strong>{bahtLabel(held.deposit)}</strong>{dueText ? ` ภายใน ${dueText} น.` : ''} เพื่อยืนยันการจอง ถ้าไม่ชำระ ระบบจะปล่อยเวลานี้ให้คนอื่น</p>
                    <button type="button" className="bp-demo-action" disabled={state.status === 'sending' || undefined} onClick={pay}>
                        {state.status === 'sending' ? 'กำลังเปิดหน้าชำระเงิน...' : `จ่ายมัดจำด้วยบัตรหรือพร้อมเพย์ ${bahtLabel(held.deposit)}`}
                    </button>
                </>
            ) : null}
            {state.message ? <p className={`bp-form-status bp-form-${state.status}`} role="alert">{state.message}</p> : null}
        </div>
    )
}

/** One request for a page's booking details, shared by the booking section and the footer. */
const bookingServiceLoads = new Map()
export function loadBookingServices(endpoint) {
    if (! bookingServiceLoads.has(endpoint)) {
        const load = fetch(`${endpoint}/services`, { headers: { Accept: 'application/json' } })
            .then(async (response) => ({ response, body: await response.json().catch(() => null) }))
        load.catch(() => bookingServiceLoads.delete(endpoint))
        bookingServiceLoads.set(endpoint, load)
    }
    return bookingServiceLoads.get(endpoint)
}

/** The footer's opening hours: the hours the booking calendar uses, or the typed hours until those arrive or when there are none. */
function BookingHours({ endpoint, typed }) {
    const [hours, setHours] = React.useState(null)
    React.useEffect(() => {
        let alive = true
        loadBookingServices(endpoint)
            .then(({ response, body }) => { if (alive && response.ok && typeof body?.hours_text === 'string') setHours(body.hours_text) })
            .catch(() => {})
        return () => { alive = false }
    }, [endpoint])
    const shown = hours || typed
    return shown ? <li><span className="bp-contact-kind">เวลาเปิด</span> {shown}</li> : null
}

function LiveBooking({ endpoint }) {
    const holdKey = `krikkit-booking:${endpoint}`
    const [held, setHeld] = React.useState(() => readStore(holdKey, null))
    const [info, setInfo] = React.useState({ status: 'loading', services: [], first: null, last: null, openWeekdays: null, closedDates: [] })
    const [serviceId, setServiceId] = React.useState(null)
    const [staffId, setStaffId] = React.useState(null)
    const [date, setDate] = React.useState(null)
    const [slots, setSlots] = React.useState({ status: 'idle', list: [] })
    const [start, setStart] = React.useState(null)
    const [form, setForm] = React.useState({ name: '', phone: '', email: '', note: '' })
    const [trap, setTrap] = React.useState('')
    const [state, setState] = React.useState({ status: 'idle', message: '' })
    const sending = state.status === 'sending'

    React.useEffect(() => {
        let alive = true
        loadBookingServices(endpoint)
            .then(({ response, body }) => {
                if (! alive) return
                if (! response.ok || ! Array.isArray(body?.services) || body.services.length === 0) {
                    setInfo({ status: response.status === 404 ? 'closed' : 'failed', services: [], first: null, last: null })
                    return
                }
                const openWeekdays = Array.isArray(body.open_weekdays) ? body.open_weekdays : null
                const closedDates = Array.isArray(body.closed_dates) ? body.closed_dates : []
                setInfo({ status: 'ready', services: body.services, first: body.first_date, last: body.last_date, openWeekdays, closedDates, timezone: body.timezone || null })
                setServiceId(body.services[0].id)
                const firstOpen = bookingDates(body.first_date, body.last_date, openWeekdays, closedDates).find((d) => ! d.closed)
                setDate(firstOpen ? firstOpen.value : body.first_date)
            })
            .catch(() => alive && setInfo({ status: 'failed', services: [], first: null, last: null }))
        return () => { alive = false }
    }, [endpoint])

    const loadSlots = React.useCallback(async (nextService, nextDate, nextStaff = null) => {
        if (! nextService || ! nextDate) return
        setSlots({ status: 'loading', list: [] })
        try {
            const staffPart = nextStaff ? `&staff=${encodeURIComponent(nextStaff)}` : ''
            const response = await fetch(`${endpoint}/slots?service=${encodeURIComponent(nextService)}&date=${encodeURIComponent(nextDate)}${staffPart}`, { headers: { Accept: 'application/json' } })
            const body = await response.json().catch(() => null)
            setSlots(response.ok && Array.isArray(body?.slots) ? { status: 'ready', list: body.slots } : { status: 'failed', list: [] })
        } catch {
            setSlots({ status: 'failed', list: [] })
        }
    }, [endpoint])

    React.useEffect(() => {
        setStart(null)
        loadSlots(serviceId, date, staffId)
    }, [serviceId, date, staffId, loadSlots])

    if (info.status === 'loading') return <div className="bp-booking"><p className="bp-form-status">{BOOKING_MESSAGES.loading}</p></div>
    if (info.status !== 'ready') return <div className="bp-booking"><p className="bp-form-status">{info.status === 'closed' ? BOOKING_MESSAGES.closed : BOOKING_MESSAGES.failed}</p></div>

    const service = info.services.find((s) => s.id === serviceId) || info.services[0]
    const chosen = slots.list.find((slot) => slot.start === start)
    const staffList = Array.isArray(service.staff) ? service.staff : []
    // With a staff step the later steps move down by one.
    const step = (n) => (staffList.length ? n + 1 : n)

    const submit = async (event) => {
        event.preventDefault()
        if (! start || sending) return
        setState({ status: 'sending', message: '' })
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ service: service.id, start, ...form, website: trap, ...(staffId ? { staff: staffId } : {}) }),
            })
            const body = await response.json().catch(() => null)
            if (response.ok && body?.booking?.status === 'awaiting_deposit' && body.booking.token) {
                const hold = { token: body.booking.token, deposit: body.booking.deposit, due: body.booking.deposit_due_at, tz: info.timezone, service: service.name, time: chosen ? chosen.time : null }
                writeStore(holdKey, hold)
                setHeld(hold)
                setState({ status: 'idle', message: '' })
                setForm({ name: '', phone: '', email: '', note: '' })
                setStart(null)
                return
            }
            if (response.ok) {
                const pending = body?.booking?.status === 'pending'
                const withWhom = body?.booking?.staff ? ` กับ ${body.booking.staff}` : ''
                setState({ status: 'sent', message: `${pending ? 'ส่งคำขอจองแล้ว ร้านจะยืนยันกับคุณอีกครั้ง' : 'จองเรียบร้อยแล้ว'}: ${service.name}${withWhom} ${chosen ? `เวลา ${chosen.time}` : ''}`.trim() })
                setForm({ name: '', phone: '', email: '', note: '' })
                setStart(null)
                loadSlots(service.id, date, staffId)
                return
            }
            if (response.status === 409) {
                setState({ status: 'error', message: BOOKING_MESSAGES.taken })
                setStart(null)
                loadSlots(service.id, date, staffId)
                return
            }
            setState({ status: 'error', message: response.status === 429 ? BOOKING_MESSAGES.tooMany : firstErrorMessage(body) })
        } catch {
            setState({ status: 'error', message: FORM_MESSAGES.failed })
        }
    }

    const field = (key) => ({
        value: form[key],
        onChange: (e) => setForm((current) => ({ ...current, [key]: e.target.value })),
        disabled: sending || undefined,
    })

    if (held?.token) {
        return (
            <DepositPanel
                endpoint={endpoint}
                held={held}
                onDone={(message) => {
                    window.localStorage.removeItem(holdKey)
                    setHeld(null)
                    setState(message ? { status: message.startsWith('ชำระมัดจำแล้ว') ? 'sent' : 'error', message } : { status: 'idle', message: '' })
                    loadSlots(serviceId, date, staffId)
                }}
            />
        )
    }

    return (
        <form className="bp-booking" onSubmit={submit}>
            <div className="bp-booking-step">
                <span className="bp-form-label">1. เลือกบริการ</span>
                <div className="bp-booking-chips" role="radiogroup" aria-label="บริการ">
                    {info.services.map((s) => (
                        <button
                            type="button" key={s.id} role="radio" aria-checked={s.id === service.id}
                            className={`bp-booking-chip${s.id === service.id ? ' bp-booking-on' : ''}`}
                            onClick={() => { setServiceId(s.id); setStaffId(null) }}
                        >
                            {s.name} · {s.duration_min} นาที{s.price !== null && s.price !== undefined ? ` · ${bahtLabel(s.price)}` : ''}{s.deposit ? ` · มัดจำ ${bahtLabel(s.deposit)}` : ''}
                        </button>
                    ))}
                </div>
                {service.description ? <p className="bp-booking-note">{service.description}</p> : null}
            </div>
            {staffList.length ? (
                <div className="bp-booking-step">
                    <span className="bp-form-label">2. เลือกผู้ให้บริการ</span>
                    <div className="bp-booking-chips" role="radiogroup" aria-label="ผู้ให้บริการ">
                        <button type="button" role="radio" aria-checked={staffId === null} className={`bp-booking-chip${staffId === null ? ' bp-booking-on' : ''}`} onClick={() => setStaffId(null)}>ใครก็ได้</button>
                        {staffList.map((person) => (
                            <button
                                type="button" key={person.id} role="radio" aria-checked={person.id === staffId}
                                className={`bp-booking-chip${person.id === staffId ? ' bp-booking-on' : ''}`}
                                onClick={() => setStaffId(person.id)}
                            >
                                {person.name}
                            </button>
                        ))}
                    </div>
                </div>
            ) : null}
            <div className="bp-booking-step">
                <span className="bp-form-label">{step(2)}. เลือกวัน</span>
                <div className="bp-booking-chips bp-booking-days" role="radiogroup" aria-label="วัน">
                    {bookingDates(info.first, info.last, info.openWeekdays, info.closedDates).map((d) => (
                        <button
                            type="button" key={d.value} role="radio" aria-checked={d.value === date}
                            className={`bp-booking-chip bp-booking-day${d.value === date ? ' bp-booking-on' : ''}`}
                            disabled={d.closed || undefined}
                            title={d.closed ? 'ปิดทำการ' : undefined}
                            onClick={() => setDate(d.value)}
                        >
                            <small>{d.weekday}</small> {d.label}
                        </button>
                    ))}
                </div>
                <label className="bp-booking-more">
                    <span>หรือเลือกวันอื่น</span>
                    <input type="date" min={info.first || undefined} max={info.last || undefined} value={date || ''} onChange={(e) => e.target.value && setDate(e.target.value)} />
                </label>
            </div>
            <div className="bp-booking-step">
                <span className="bp-form-label">{step(3)}. เลือกเวลา</span>
                {slots.status === 'loading' ? <p className="bp-form-status">กำลังโหลดเวลาว่าง...</p> : null}
                {slots.status === 'failed' ? <p className="bp-form-status bp-form-error">{BOOKING_MESSAGES.failed}</p> : null}
                {slots.status === 'ready' && slots.list.length === 0 ? <p className="bp-form-status">{BOOKING_MESSAGES.noTimes}</p> : null}
                {slots.list.length ? (
                    <div className="bp-booking-chips" role="radiogroup" aria-label="เวลา">
                        {slots.list.map((slot) => (
                            <button
                                type="button" key={slot.start} role="radio" aria-checked={slot.start === start}
                                className={`bp-booking-chip${slot.start === start ? ' bp-booking-on' : ''}`}
                                onClick={() => setStart(slot.start)}
                            >
                                {slot.time}
                            </button>
                        ))}
                    </div>
                ) : null}
            </div>
            {start ? (
                <div className="bp-booking-step">
                    <span className="bp-form-label">{step(4)}. ข้อมูลผู้จอง</span>
                    <div className="bp-form-grid">
                        <label className="bp-form-field"><span className="bp-form-label">ชื่อ</span><input name="name" autoComplete="name" required {...field('name')} /></label>
                        <label className="bp-form-field"><span className="bp-form-label">เบอร์โทร</span><input name="phone" type="tel" autoComplete="tel" required {...field('phone')} /></label>
                        <label className="bp-form-field"><span className="bp-form-label">อีเมล (สำหรับรับการยืนยัน)</span><input name="email" type="email" autoComplete="email" {...field('email')} /></label>
                        <label className="bp-form-field bp-form-full"><span className="bp-form-label">หมายเหตุ</span><textarea name="note" rows={2} {...field('note')} /></label>
                    </div>
                    <input
                        type="text" name="website" value={trap} onChange={(e) => setTrap(e.target.value)}
                        tabIndex={-1} autoComplete="off" aria-hidden="true" className="bp-form-trap"
                    />
                    <button type="submit" className="bp-demo-action" disabled={sending || undefined}>
                        {sending ? 'กำลังจอง...' : `ยืนยันการจอง ${chosen ? chosen.time : ''}`.trim()}
                    </button>
                </div>
            ) : null}
            {state.message ? (
                <p className={`bp-form-status bp-form-${state.status}`} role={state.status === 'error' ? 'alert' : 'status'}>{state.message}</p>
            ) : null}
        </form>
    )
}

/** Section types with their own look, which are never read as a form, a news list or a cart. */
const OWN_TYPES = ['gallery', 'testimonials', 'faq', 'map', 'team', 'pricing', 'news']

const NEWS_MESSAGES = {
    loading: 'กำลังโหลดข่าว...',
    empty: 'ยังไม่มีข่าวหรือบทความ',
    failed: 'โหลดข่าวไม่สำเร็จ ลองรีเฟรชหน้าอีกครั้ง',
    missing: 'ไม่พบบทความนี้แล้ว',
    preview: 'ตัวอย่าง บนเว็บจริงจะแสดงบทความที่คุณเขียนในหน้า "ข่าวและบทความ" ของหลังบ้าน',
}

function NewsPreview() {
    return (
        <div className="bp-news">
            {['ข่าวตัวอย่าง: เปิดตัวบริการใหม่', 'บทความตัวอย่าง: เคล็ดลับดูแลบ้านหน้าฝน', 'ข่าวตัวอย่าง: ผลงานล่าสุดของทีม'].map((title, i) => (
                <article key={title} className="bp-news-card">
                    <div className="bp-news-image bp-shop-noimage" aria-hidden="true" />
                    <small>{i + 2} ธ.ค. 2569</small>
                    <h3>{title}</h3>
                    <p>สรุปสั้น ๆ ของบทความจะขึ้นตรงนี้</p>
                </article>
            ))}
            <p className="bp-form-status">{NEWS_MESSAGES.preview}</p>
        </div>
    )
}

/** The owner's published posts, newest first. Opening one shows it in place, and #news-<key> links straight to it. */
function LiveNews({ endpoint }) {
    const [list, setList] = React.useState({ status: 'loading', posts: [] })
    const [open, setOpen] = React.useState({ status: 'idle', post: null })
    const readHash = () => (typeof window !== 'undefined' ? (window.location.hash.match(/^#news-([a-z0-9]{8})$/) || [])[1] : null) || null

    React.useEffect(() => {
        let alive = true
        fetch(endpoint, { headers: { Accept: 'application/json' } })
            .then(async (response) => {
                const body = await response.json().catch(() => null)
                if (! alive) return
                setList(response.ok && Array.isArray(body?.posts) ? { status: 'ready', posts: body.posts } : { status: 'failed', posts: [] })
            })
            .catch(() => alive && setList({ status: 'failed', posts: [] }))
        return () => { alive = false }
    }, [endpoint])

    const show = React.useCallback(async (key) => {
        if (! key) { setOpen({ status: 'idle', post: null }); return }
        setOpen({ status: 'loading', post: null })
        try {
            const response = await fetch(`${endpoint}/${encodeURIComponent(key)}`, { headers: { Accept: 'application/json' } })
            const body = await response.json().catch(() => null)
            setOpen(response.ok && body?.post ? { status: 'ready', post: body.post } : { status: 'missing', post: null })
        } catch {
            setOpen({ status: 'missing', post: null })
        }
    }, [endpoint])

    React.useEffect(() => {
        show(readHash())
        const onHash = () => show(readHash())
        window.addEventListener('hashchange', onHash)
        return () => window.removeEventListener('hashchange', onHash)
    }, [show])

    const go = (key) => {
        if (key) window.location.hash = `news-${key}`
        else window.history.replaceState(null, '', window.location.pathname + window.location.search)
        show(key)
    }

    if (open.status !== 'idle') {
        return (
            <div className="bp-news">
                <button type="button" className="bp-news-back" onClick={() => go(null)}>← ข่าวทั้งหมด</button>
                {open.status === 'loading' ? <p className="bp-form-status">{NEWS_MESSAGES.loading}</p> : null}
                {open.status === 'missing' ? <p className="bp-form-status">{NEWS_MESSAGES.missing}</p> : null}
                {open.post ? (
                    <article className="bp-news-article">
                        <small>{open.post.date}</small>
                        <h3>{open.post.title}</h3>
                        {open.post.image ? <div className="bp-news-hero" role="img" aria-label={open.post.title} style={{ backgroundImage: `url("${String(open.post.image).replace(/["\\]/g, '')}")` }} /> : null}
                        {String(open.post.body || '').split(/\n\s*\n/).filter((p) => p.trim()).map((paragraph, i) => <p key={i}>{paragraph}</p>)}
                    </article>
                ) : null}
            </div>
        )
    }
    if (list.status === 'loading') return <div className="bp-news"><p className="bp-form-status">{NEWS_MESSAGES.loading}</p></div>
    if (list.status === 'failed') return <div className="bp-news"><p className="bp-form-status">{NEWS_MESSAGES.failed}</p></div>
    if (list.posts.length === 0) return <div className="bp-news"><p className="bp-form-status">{NEWS_MESSAGES.empty}</p></div>

    return (
        <div className="bp-news">
            {list.posts.map((post) => (
                <article key={post.key} className="bp-news-card">
                    {post.image
                        ? <div className="bp-news-image" role="img" aria-label={post.title} style={{ backgroundImage: `url("${String(post.image).replace(/["\\]/g, '')}")` }} />
                        : <div className="bp-news-image bp-shop-noimage" aria-hidden="true" />}
                    {post.date ? <small>{post.date}</small> : null}
                    <h3><a href={`#news-${post.key}`} onClick={(e) => { e.preventDefault(); go(post.key) }}>{post.title}</a></h3>
                    {post.summary ? <p>{post.summary}</p> : null}
                </article>
            ))}
        </div>
    )
}

const SHOP_MESSAGES = {
    loading: 'กำลังโหลดสินค้า...',
    empty: 'ร้านยังไม่มีสินค้าวางขาย',
    closed: 'ร้านปิดรับคำสั่งซื้อชั่วคราว',
    failed: 'โหลดสินค้าไม่สำเร็จ กรุณาลองใหม่',
    tooMany: 'สั่งบ่อยเกินไป กรุณารอสักครู่แล้วลองใหม่',
    preview: 'ส่วนสินค้าจะแสดงสินค้าจริงและรับคำสั่งซื้อได้เมื่อสร้างเป็นโปรเจกต์ แล้วเพิ่มสินค้าในหน้า "ร้านค้า" ของโปรเจกต์',
}

function newKey() {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) return crypto.randomUUID()
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0
        return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16)
    })
}

function readStore(key, fallback) {
    try { return JSON.parse(window.localStorage.getItem(key)) ?? fallback } catch { return fallback }
}

function writeStore(key, value) {
    try { window.localStorage.setItem(key, JSON.stringify(value)) } catch { /* private mode */ }
}

/** What the products section looks like before the site is a project (Builder preview). */
function ProductsPreview() {
    return (
        <div className="bp-shop">
            <div className="bp-shop-grid">
                {['สินค้าตัวอย่าง 1', 'สินค้าตัวอย่าง 2', 'สินค้าตัวอย่าง 3'].map((name, i) => (
                    <article key={name} className="bp-shop-card">
                        <div className="bp-shop-image bp-shop-noimage" aria-hidden="true" />
                        <h3>{name}</h3>
                        <p className="bp-shop-price">฿{(i + 1) * 290}</p>
                        <span className="bp-demo-action">ใส่ตะกร้า</span>
                    </article>
                ))}
            </div>
            <p className="bp-form-status">{SHOP_MESSAGES.preview}</p>
        </div>
    )
}

const ORDER_STATUS = {
    awaiting_payment: 'รอชำระเงิน',
    paid: 'ร้านได้รับเงินแล้ว กำลังเตรียมจัดส่ง',
    shipped: 'จัดส่งแล้ว',
    cancelled: 'คำสั่งซื้อนี้ถูกยกเลิก',
}

/** The buyer's order after checkout: what to pay, the PromptPay QR, and where to send the slip. */
function OrderPanel({ endpoint, order, token, onChange, onClose }) {
    const [file, setFile] = React.useState(null)
    const [state, setState] = React.useState({ status: 'idle', message: '' })
    const payment = order.payment
    const sending = state.status === 'sending'
    const [returning, setReturning] = React.useState(() => {
        if (typeof window === 'undefined') return null
        const params = new URLSearchParams(window.location.search)
        return params.get('krikkit_paid') === order.number ? 'paid' : params.get('krikkit_unpaid') === order.number ? 'unpaid' : null
    })

    // Back from Stripe: the shop learns of the payment from Stripe itself, so ask again for a minute until it shows.
    React.useEffect(() => {
        if (! returning) return undefined
        const url = new URL(window.location.href)
        url.searchParams.delete('krikkit_paid')
        url.searchParams.delete('krikkit_unpaid')
        window.history.replaceState(null, '', url.pathname + url.search + url.hash)
        if (returning !== 'paid' || order.status !== 'awaiting_payment') return undefined
        let tries = 0
        let alive = true
        const tick = async () => {
            tries += 1
            try {
                const response = await fetch(`${endpoint}/orders/${encodeURIComponent(order.number)}?token=${encodeURIComponent(token)}`, { headers: { Accept: 'application/json' } })
                const body = await response.json().catch(() => null)
                if (alive && body?.order) {
                    onChange(body.order)
                    if (body.order.status !== 'awaiting_payment') { setReturning(null); return }
                }
            } catch { /* try again */ }
            if (alive && tries < 20) setTimeout(tick, 3000)
            else if (alive) setReturning('slow')
        }
        tick()
        return () => { alive = false }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [])

    const payWithStripe = async () => {
        if (sending) return
        setState({ status: 'sending', message: '' })
        try {
            const back = window.location.origin + window.location.pathname
            const response = await fetch(`${endpoint}/orders/${encodeURIComponent(order.number)}/stripe?token=${encodeURIComponent(token)}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ return_url: back }),
            })
            const body = await response.json().catch(() => null)
            if (response.ok && typeof body?.url === 'string' && body.url.startsWith('https://checkout.stripe.com/')) {
                window.location.assign(body.url)
                return
            }
            setState({ status: 'error', message: response.status === 429 ? SHOP_MESSAGES.tooMany : firstErrorMessage(body) })
        } catch {
            setState({ status: 'error', message: FORM_MESSAGES.failed })
        }
    }

    const sendSlip = async (event) => {
        event.preventDefault()
        if (! file || sending) return
        setState({ status: 'sending', message: '' })
        const data = new FormData()
        data.append('slip', file)
        try {
            const response = await fetch(`${endpoint}/orders/${encodeURIComponent(order.number)}/slip?token=${encodeURIComponent(token)}`, {
                method: 'POST', headers: { Accept: 'application/json' }, body: data,
            })
            const body = await response.json().catch(() => null)
            if (response.ok && body?.order) {
                setFile(null)
                setState({ status: 'sent', message: 'ส่งสลิปแล้ว ร้านจะตรวจและยืนยันกับคุณ' })
                onChange(body.order)
                return
            }
            setState({ status: 'error', message: response.status === 413 ? 'รูปสลิปใหญ่เกินไป' : response.status === 429 ? SHOP_MESSAGES.tooMany : firstErrorMessage(body) })
        } catch {
            setState({ status: 'error', message: FORM_MESSAGES.failed })
        }
    }

    return (
        <div className="bp-shop-cart" role="status">
            <strong>คำสั่งซื้อเลขที่ {order.number} · {ORDER_STATUS[order.status] || order.status}</strong>
            <p>ยอดรวม {bahtLabel(order.total)}{order.tracking_number ? ` · เลขพัสดุ ${order.tracking_number}` : ''}</p>
            {returning === 'paid' && order.status === 'awaiting_payment' ? <p className="bp-form-status bp-form-sending">กำลังยืนยันการชำระเงินกับ Stripe...</p> : null}
            {returning === 'slow' && order.status === 'awaiting_payment' ? <p className="bp-form-status">Stripe ยังไม่แจ้งยืนยัน ถ้าตัดเงินแล้ว ร้านจะได้รับแจ้งและยืนยันกับคุณทางอีเมล</p> : null}
            {returning === 'unpaid' && order.status === 'awaiting_payment' ? <p className="bp-form-status">ยังไม่ได้ชำระเงิน เลือกวิธีจ่ายอีกครั้งได้</p> : null}
            {order.status === 'awaiting_payment' && order.stripe && returning !== 'paid' ? (
                <button type="button" className="bp-demo-action bp-pay-card" disabled={sending || undefined} onClick={payWithStripe}>
                    {sending ? 'กำลังเปิดหน้าชำระเงิน...' : `จ่ายด้วยบัตรหรือพร้อมเพย์ ${bahtLabel(order.total)}`}
                </button>
            ) : null}
            {order.status === 'awaiting_payment' && payment?.method === 'promptpay' && order.stripe ? <p className="bp-booking-note">หรือโอนเองแล้วแนบสลิป</p> : null}
            {order.status === 'awaiting_payment' && payment?.method === 'promptpay' ? (
                <div className="bp-pay">
                    {payment.qr ? <img className="bp-pay-qr" src={payment.qr} alt={`QR พร้อมเพย์ ยอด ${bahtLabel(payment.amount)}`} width="200" height="200" /> : null}
                    <div className="bp-pay-steps">
                        <p>สแกน QR ด้วยแอปธนาคาร แล้วโอน <strong>{bahtLabel(payment.amount)}</strong></p>
                        {payment.account_name ? <p>ชื่อบัญชี {payment.account_name} ({payment.account})</p> : <p>พร้อมเพย์ {payment.account}</p>}
                        {payment.slip === 'pending_review' ? (
                            <p className="bp-form-status bp-form-sent">ร้านกำลังตรวจสลิปของคุณ</p>
                        ) : (
                            <form onSubmit={sendSlip} className="bp-pay-slip">
                                {payment.slip === 'rejected' ? <p className="bp-form-status bp-form-error">ร้านไม่รับสลิปล่าสุด กรุณาตรวจยอดแล้วส่งสลิปใหม่</p> : null}
                                <label className="bp-form-field">
                                    <span className="bp-form-label">แนบสลิปการโอน</span>
                                    <input type="file" accept="image/png,image/jpeg,image/webp" onChange={(e) => setFile(e.target.files?.[0] || null)} disabled={sending || undefined} />
                                </label>
                                <button type="submit" className="bp-demo-action" disabled={! file || sending || undefined}>{sending ? 'กำลังส่ง...' : 'ส่งสลิป'}</button>
                            </form>
                        )}
                    </div>
                </div>
            ) : order.status === 'awaiting_payment' && ! order.stripe ? (
                <p>ร้านจะติดต่อเรื่องการชำระเงินและการจัดส่ง</p>
            ) : null}
            {state.message ? <p className={`bp-form-status bp-form-${state.status}`} role={state.status === 'error' ? 'alert' : 'status'}>{state.message}</p> : null}
            {order.status !== 'awaiting_payment' ? <button type="button" className="bp-booking-chip" onClick={onClose}>ซ่อน</button> : null}
        </div>
    )
}

/** Products on sale, a cart kept in the browser, and checkout. Products come from the site owner's shop desk. */
function LiveShop({ endpoint }) {
    const cartKey = `krikkit-cart:${endpoint}`
    const [info, setInfo] = React.useState({ status: 'loading', products: [], categories: [], shipping: { fee: 0, free_over: null }, accepting: true })
    const [cart, setCart] = React.useState(() => readStore(cartKey, []))
    // picks[productId][optionIndex] = the value picked for that kind of choice.
    const [picks, setPicks] = React.useState({})
    const [category, setCategory] = React.useState(null)
    const [query, setQuery] = React.useState('')
    const [checkout, setCheckout] = React.useState(false)
    const [form, setForm] = React.useState({ name: '', phone: '', email: '', address: '', note: '' })
    const [trap, setTrap] = React.useState('')
    const [state, setState] = React.useState({ status: 'idle', message: '' })
    const [placed, setPlaced] = React.useState(null)
    const [codeInput, setCodeInput] = React.useState('')
    // The code the shop accepted for this cart: { code, label, discount }.
    const [coupon, setCoupon] = React.useState(null)
    const [codeState, setCodeState] = React.useState({ status: 'idle', message: '' })
    const sending = state.status === 'sending'
    const lastKey = `${cartKey}:last-order`

    React.useEffect(() => {
        const last = readStore(lastKey, null)
        if (! last?.number || ! last?.token) return
        fetch(`${endpoint}/orders/${encodeURIComponent(last.number)}?token=${encodeURIComponent(last.token)}`, { headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : null))
            .then((body) => {
                if (body?.order && body.order.status !== 'cancelled') setPlaced({ order: body.order, token: last.token })
                else window.localStorage.removeItem(lastKey)
            })
            .catch(() => {})
    }, [endpoint, lastKey])

    const load = React.useCallback(async () => {
        try {
            const response = await fetch(`${endpoint}/products`, { headers: { Accept: 'application/json' } })
            const body = await response.json().catch(() => null)
            if (! response.ok || ! Array.isArray(body?.products)) {
                setInfo((current) => ({ ...current, status: 'failed' }))
                return
            }
            setInfo({ status: 'ready', products: body.products, categories: Array.isArray(body.categories) ? body.categories : [], shipping: body.shipping || { fee: 0, free_over: null }, accepting: body.accepting !== false })
        } catch {
            setInfo((current) => ({ ...current, status: 'failed' }))
        }
    }, [endpoint])

    React.useEffect(() => { load() }, [load])
    React.useEffect(() => { writeStore(cartKey, cart) }, [cartKey, cart])

    // A changed cart can change the discount or drop below a code's minimum, so ask the shop again.
    const applyRef = React.useRef(null)
    const cartShape = cart.map((l) => `${l.product}x${l.qty}`).join(',')
    React.useEffect(() => {
        if (coupon?.code && applyRef.current) applyRef.current(coupon.code, true)
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [cartShape])

    if (info.status === 'loading') return <div className="bp-shop"><p className="bp-form-status">{SHOP_MESSAGES.loading}</p></div>
    if (info.status === 'failed') return <div className="bp-shop"><p className="bp-form-status">{SHOP_MESSAGES.failed}</p></div>
    if (info.products.length === 0) return <div className="bp-shop"><p className="bp-form-status">{SHOP_MESSAGES.empty}</p></div>

    const byId = Object.fromEntries(info.products.map((p) => [p.id, p]))
    const lines = cart.filter((line) => byId[line.product])
    const subtotal = lines.reduce((sum, line) => sum + byId[line.product].price * line.qty, 0)
    const discount = coupon ? Math.min(subtotal, coupon.discount) : 0
    // Free shipping is judged on what the goods cost after the discount, as the shop does.
    const shipping = lines.length === 0 ? 0 : (info.shipping.free_over !== null && subtotal - discount >= info.shipping.free_over ? 0 : info.shipping.fee)
    const total = subtotal - discount + shipping
    const needle = query.trim().toLowerCase()
    const shown = info.products.filter((p) => (category === null || p.category === category)
        && (! needle || `${p.name} ${p.description || ''}`.toLowerCase().includes(needle)))
    const inCart = (productId) => lines.filter((l) => l.product === productId).reduce((n, l) => n + l.qty, 0)

    const add = (product) => {
        const kinds = (product.options || []).filter((o) => Array.isArray(o.values) && o.values.length)
        const picked = kinds.map((_, i) => picks[product.id]?.[i] || '')
        const missing = kinds.filter((_, i) => ! picked[i]).map((o) => o.name)
        if (missing.length) {
            setState({ status: 'error', message: `กรุณาเลือก${missing.join(' และ ')}ของ ${product.name}` })
            return
        }
        // The shop names a choice by its values in order: "M / ดำ".
        const choice = kinds.length ? picked.join(' / ') : null
        if (product.stock_left !== null && inCart(product.id) + 1 > product.stock_left) {
            setState({ status: 'error', message: `${product.name} เหลือ ${product.stock_left} ชิ้น` })
            return
        }
        // A product that counts each size or colour on its own.
        if (product.choice_stock && choice) {
            const left = Number(product.choice_stock[choice] ?? 0)
            const taken = lines.filter((l) => l.product === product.id && l.choice === choice).reduce((n, l) => n + l.qty, 0)
            if (taken + 1 > left) {
                setState({ status: 'error', message: left > 0 ? `${product.name} (${choice}) เหลือ ${left} ชิ้น` : `${product.name} (${choice}) หมดแล้ว` })
                return
            }
        }
        setState({ status: 'idle', message: '' })
        setCart((current) => {
            const found = current.find((l) => l.product === product.id && (l.choice || null) === (choice || null))
            return found
                ? current.map((l) => (l === found ? { ...l, qty: Math.min(99, l.qty + 1) } : l))
                : [...current, { product: product.id, choice, qty: 1 }]
        })
    }

    const applyCode = async (typed, quiet = false) => {
        const code = String(typed || '').trim()
        if (! code || lines.length === 0) return
        setCodeState({ status: 'sending', message: '' })
        try {
            const response = await fetch(`${endpoint}/quote`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ code, items: lines.map((l) => ({ product: l.product, qty: l.qty })) }),
            })
            const body = await response.json().catch(() => null)
            if (response.ok && body?.code) {
                setCoupon({ code: body.code, label: body.label, discount: body.discount })
                setCodeState({ status: 'idle', message: quiet ? '' : `ใช้โค้ด ${body.code} แล้ว: ${body.label}` })
                return
            }
            setCoupon(null)
            setCodeState({ status: 'error', message: response.status === 429 ? SHOP_MESSAGES.tooMany : firstErrorMessage(body) })
        } catch {
            setCodeState({ status: 'error', message: FORM_MESSAGES.failed })
        }
    }

    applyRef.current = applyCode

    const setQty = (index, qty) => setCart((current) => current
        .map((l, i) => (i === index ? { ...l, qty: Math.max(0, Math.min(99, qty)) } : l))
        .filter((l) => l.qty > 0))

    const submit = async (event) => {
        event.preventDefault()
        if (sending || lines.length === 0) return
        const keyName = `${cartKey}:checkout-key`
        const key = readStore(keyName, null) || newKey()
        writeStore(keyName, key)
        setState({ status: 'sending', message: '' })
        try {
            const response = await fetch(`${endpoint}/orders`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    idempotency_key: key,
                    items: lines.map((l) => ({ product: l.product, qty: l.qty, choice: l.choice || null })),
                    ...form,
                    website: trap,
                    ...(coupon ? { code: coupon.code } : {}),
                }),
            })
            const body = await response.json().catch(() => null)
            if (response.ok && body?.order) {
                window.localStorage.removeItem(keyName)
                writeStore(lastKey, { number: body.order.number, token: body.token })
                setPlaced({ order: body.order, token: body.token })
                setCart([])
                setCoupon(null)
                setCodeInput('')
                setCodeState({ status: 'idle', message: '' })
                setCheckout(false)
                setForm({ name: '', phone: '', email: '', address: '', note: '' })
                setState({ status: 'idle', message: '' })
                load()
                return
            }
            if (response.status === 422 && body?.errors?.code) setCoupon(null)
            if (response.status === 409) load()
            if (response.status !== 422) window.localStorage.removeItem(keyName)
            setState({ status: 'error', message: response.status === 429 ? SHOP_MESSAGES.tooMany : firstErrorMessage(body) })
        } catch {
            setState({ status: 'error', message: FORM_MESSAGES.failed })
        }
    }

    const field = (key) => ({
        value: form[key],
        onChange: (e) => setForm((current) => ({ ...current, [key]: e.target.value })),
        disabled: sending || undefined,
    })

    return (
        <div className="bp-shop">
            {! info.accepting ? <p className="bp-form-status bp-form-error">{SHOP_MESSAGES.closed}</p> : null}
            {info.categories.length > 0 || info.products.length > 6 ? (
                <div className="bp-shop-filter">
                    {info.categories.length > 0 ? (
                        <div className="bp-booking-chips" role="radiogroup" aria-label="หมวดสินค้า">
                            <button type="button" role="radio" aria-checked={category === null} className={`bp-booking-chip${category === null ? ' bp-booking-on' : ''}`} onClick={() => setCategory(null)}>ทั้งหมด</button>
                            {info.categories.map((c) => (
                                <button type="button" key={c} role="radio" aria-checked={category === c} className={`bp-booking-chip${category === c ? ' bp-booking-on' : ''}`} onClick={() => setCategory(c)}>{c}</button>
                            ))}
                        </div>
                    ) : null}
                    <input type="search" className="bp-shop-search" aria-label="ค้นหาสินค้า" placeholder="ค้นหาสินค้า" value={query} onChange={(e) => setQuery(e.target.value)} />
                </div>
            ) : null}
            {shown.length === 0 ? <p className="bp-form-status">ไม่พบสินค้าที่ค้นหา</p> : null}
            <div className="bp-shop-grid">
                {shown.map((product) => {
                    const kinds = (product.options || []).filter((o) => Array.isArray(o.values) && o.values.length)
                    const soldOut = product.stock_left !== null && product.stock_left <= 0
                    return (
                        <article key={product.id} className="bp-shop-card">
                            {product.image
                                ? <div className="bp-shop-image" role="img" aria-label={product.name} style={{ backgroundImage: `url("${String(product.image).replace(/["\\]/g, '')}")` }} />
                                : <div className="bp-shop-image bp-shop-noimage" aria-hidden="true" />}
                            <h3>{product.name}</h3>
                            {product.description ? <p className="bp-shop-desc">{product.description}</p> : null}
                            <p className="bp-shop-price">{bahtLabel(product.price)}</p>
                            {kinds.map((kind, i) => (
                                <select
                                    key={`${kind.name}-${i}`}
                                    aria-label={`${kind.name} ของ ${product.name}`}
                                    value={picks[product.id]?.[i] || ''}
                                    onChange={(e) => setPicks((current) => ({ ...current, [product.id]: { ...(current[product.id] || {}), [i]: e.target.value } }))}
                                >
                                    <option value="">เลือก{kind.name}</option>
                                    {kind.values.map((c) => {
                                        const gone = kinds.length === 1 && product.choice_stock && Number(product.choice_stock[c] ?? 0) <= 0
                                        return <option key={c} value={c} disabled={gone || undefined}>{gone ? `${c} (หมด)` : c}</option>
                                    })}
                                </select>
                            ))}
                            <button type="button" className="bp-demo-action" disabled={soldOut || ! info.accepting || undefined} onClick={() => add(product)}>
                                {soldOut ? 'สินค้าหมด' : 'ใส่ตะกร้า'}
                            </button>
                        </article>
                    )
                })}
            </div>

            {placed ? (
                <OrderPanel
                    endpoint={endpoint}
                    order={placed.order}
                    token={placed.token}
                    onChange={(order) => setPlaced((current) => ({ ...current, order }))}
                    onClose={() => { window.localStorage.removeItem(lastKey); setPlaced(null) }}
                />
            ) : null}

            {lines.length ? (
                <div className="bp-shop-cart">
                    <strong>ตะกร้าของคุณ</strong>
                    <ul>
                        {cart.map((line, index) => byId[line.product] ? (
                            <li key={`${line.product}-${line.choice || ''}`}>
                                <span>{byId[line.product].name}{line.choice ? ` (${line.choice})` : ''}</span>
                                <span className="bp-shop-qty">
                                    <button type="button" aria-label="ลดจำนวน" onClick={() => setQty(index, line.qty - 1)}>−</button>
                                    <span>{line.qty}</span>
                                    <button type="button" aria-label="เพิ่มจำนวน" onClick={() => setQty(index, line.qty + 1)}>+</button>
                                </span>
                                <span>{bahtLabel(byId[line.product].price * line.qty)}</span>
                            </li>
                        ) : null)}
                    </ul>
                    <div className="bp-shop-code">
                        <input
                            aria-label="โค้ดส่วนลด" placeholder="โค้ดส่วนลด" value={codeInput}
                            onChange={(e) => setCodeInput(e.target.value)}
                            onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); applyCode(codeInput) } }}
                        />
                        <button type="button" disabled={codeState.status === 'sending' || ! codeInput.trim() || undefined} onClick={() => applyCode(codeInput)}>ใช้โค้ด</button>
                        {coupon ? <button type="button" onClick={() => { setCoupon(null); setCodeState({ status: 'idle', message: '' }) }}>เอาโค้ดออก</button> : null}
                    </div>
                    {codeState.message ? <p className={`bp-booking-note bp-form-${codeState.status}`} role={codeState.status === 'error' ? 'alert' : 'status'}>{codeState.message}</p> : null}
                    {discount > 0 ? <p className="bp-shop-sum">ส่วนลด {coupon.code} −{bahtLabel(discount)}</p> : null}
                    <p className="bp-shop-sum">ค่าจัดส่ง {shipping === 0 ? 'ฟรี' : bahtLabel(shipping)} · <strong>รวม {bahtLabel(total)}</strong></p>
                    {info.shipping.free_over !== null && shipping > 0 ? <p className="bp-booking-note">ซื้อครบ {bahtLabel(info.shipping.free_over)} ส่งฟรี</p> : null}
                    {! checkout ? (
                        <button type="button" className="bp-demo-action" disabled={! info.accepting || undefined} onClick={() => setCheckout(true)}>สั่งซื้อ</button>
                    ) : (
                        <form onSubmit={submit} className="bp-shop-checkout">
                            <div className="bp-form-grid">
                                <label className="bp-form-field"><span className="bp-form-label">ชื่อผู้รับ</span><input name="name" autoComplete="name" required {...field('name')} /></label>
                                <label className="bp-form-field"><span className="bp-form-label">เบอร์โทร</span><input name="phone" type="tel" autoComplete="tel" required {...field('phone')} /></label>
                                <label className="bp-form-field bp-form-full"><span className="bp-form-label">อีเมล (สำหรับรับยืนยันคำสั่งซื้อ)</span><input name="email" type="email" autoComplete="email" {...field('email')} /></label>
                                <label className="bp-form-field bp-form-full"><span className="bp-form-label">ที่อยู่จัดส่ง</span><textarea name="address" rows={3} autoComplete="street-address" required {...field('address')} /></label>
                                <label className="bp-form-field bp-form-full"><span className="bp-form-label">หมายเหตุ</span><textarea name="note" rows={2} {...field('note')} /></label>
                            </div>
                            <input
                                type="text" name="website" value={trap} onChange={(e) => setTrap(e.target.value)}
                                tabIndex={-1} autoComplete="off" aria-hidden="true" className="bp-form-trap"
                            />
                            <button type="submit" className="bp-demo-action" disabled={sending || undefined}>
                                {sending ? 'กำลังสั่งซื้อ...' : `ยืนยันคำสั่งซื้อ ${bahtLabel(total)}`}
                            </button>
                        </form>
                    )}
                </div>
            ) : null}
            {state.message ? (
                <p className={`bp-form-status bp-form-${state.status}`} role={state.status === 'error' ? 'alert' : 'status'}>{state.message}</p>
            ) : null}
        </div>
    )
}

function Section({
    section,
    pageId,
    sectionIndex,
    totalSections,
    onEdit,
    onUploadImage,
    onAiSection,
    aiTargetSection,
    aiPrompt,
    onChangeAiPrompt,
    onRunAiSection,
    onCloseAiSection,
    aiLoading,
    formEndpoint = null,
    bookingEndpoint = null,
    shopEndpoint = null,
    postsEndpoint = null,
    routes = [],
    onFollowLink = null,
    pageTitle = '',
}) {
    const { type, variant, heading, body, items } = section
    const { cleanText, imageUrl, rawTag } = extractTrustedImageUrl(body)
    const { cleanHeading, widgetTag } = stripWidgetTag(heading)
    const isBooking = type === 'booking'
    const isProducts = type === 'products'
    const isFormWidget = ! isBooking && ! isProducts && ! OWN_TYPES.includes(type) && /\[widget:form\]|แบบฟอร์ม|ติดต่อเรา|ลงทะเบียน|จองคิว|แจ้งชำระเงิน/i.test(`${heading} ${body}`) && items.length > 0
    const isOwnType = OWN_TYPES.includes(type)
    const isNewsWidget = ! isOwnType && /\[widget:news\]|ข่าวสาร|บทความ|อัปเดต|โปรโมชั่น/i.test(`${heading} ${body}`) && items.length > 0
    const isCartWidget = ! isOwnType && /\[widget:cart\]|ตะกร้าสินค้า|รายการสินค้า|ชำระเงิน|promptpay/i.test(`${heading} ${body}`) && items.length > 0
    const editable = typeof onEdit === 'function'
    const actionHref = safeHref(section.action, routes)
    const isAiTarget = Boolean(
        editable &&
        aiTargetSection &&
        (aiTargetSection.sectionId === section.id || aiTargetSection.id === section.id) &&
        (! aiTargetSection.pageId || aiTargetSection.pageId === pageId)
    )

    const commitHeading = (nextText) => {
        if (! editable) return
        const trimmed = String(nextText || '').replace(/\s+/g, ' ').trim()
        if (! trimmed) return
        const finalHeading = widgetTag ? `${trimmed} ${widgetTag}`.slice(0, 120) : trimmed.slice(0, 120)
        if (finalHeading !== heading) {
            onEdit({
                type: 'update-section',
                pageId,
                sectionId: section.id,
                patch: { heading: finalHeading },
            })
        }
    }

    const commitBody = (nextText) => {
        if (! editable) return
        const trimmed = String(nextText || '').trim()
        const finalBody = rawTag ? (trimmed ? `${trimmed}\n${rawTag}` : rawTag) : trimmed
        if (finalBody.slice(0, 2000) !== body) {
            onEdit({
                type: 'update-section',
                pageId,
                sectionId: section.id,
                patch: { body: finalBody.slice(0, 2000) },
            })
        }
    }

    const commitItemTitle = (itemId, nextTitle) => {
        if (! editable) return
        const trimmed = String(nextTitle || '').replace(/\s+/g, ' ').trim()
        if (! trimmed) return
        onEdit({
            type: 'update-section',
            pageId,
            sectionId: section.id,
            patch: {
                items: items.map((it) => (it.id === itemId ? { ...it, title: trimmed.slice(0, 120) } : it)),
            },
        })
    }

    const commitItemBody = (item, nextBody) => {
        if (! editable) return
        const spec = parseFieldSpec(item)
        const trimmed = String(nextBody || '').trim()
        const finalItemBody = spec.typeTag ? `${spec.typeTag} ${trimmed}`.trim() : trimmed
        onEdit({
            type: 'update-section',
            pageId,
            sectionId: section.id,
            patch: {
                items: items.map((it) => (it.id === item.id ? { ...it, body: finalItemBody.slice(0, 500) } : it)),
            },
        })
    }

    // An element whose text the owner edits in place in the Builder, and plain text on the live site.
    const ed = (Tag, text, commit, className) => (
        <Tag
            className={[className, editable ? 'bp-editable' : null].filter(Boolean).join(' ') || undefined}
            contentEditable={editable || undefined}
            suppressContentEditableWarning={editable || undefined}
            onBlur={editable ? (e) => commit(e.currentTarget.textContent) : undefined}
        >
            {text || (editable && Tag === 'p' ? 'คลิกเพื่อเพิ่มคำอธิบายส่วนนี้...' : text)}
        </Tag>
    )
    const actionNode = actionHref ? (
        <a
            className="bp-demo-action bp-action-link"
            href={actionHref}
            target={opensElsewhere(actionHref) ? '_blank' : undefined}
            rel={opensElsewhere(actionHref) ? 'noopener noreferrer' : undefined}
            onClick={onFollowLink && actionHref.startsWith('/') ? (e) => { e.preventDefault(); onFollowLink(actionHref) } : undefined}
        >
            {section.action.label}
        </a>
    ) : editable && type === 'cta' && ! isFormWidget ? (
        <span className="bp-demo-action bp-action-missing" title="ตั้งปุ่มและลิงก์ได้ในแผงด้านข้าง หัวข้อ ปุ่มของส่วนนี้">ยังไม่ได้ตั้งลิงก์ปุ่ม</span>
    ) : null
    const custom = styledBody({
        section,
        cleanText,
        imageUrl,
        pageTitle,
        action: actionNode,
        ed,
        extract: extractTrustedImageUrl,
        commits: {
            editable,
            heading: { value: cleanHeading, save: commitHeading },
            body: { save: commitBody },
            itemTitle: commitItemTitle,
            itemBody: (item, text) => commitItemBody(item, text),
        },
    })

    return (
        <section id={anchorFor(section.id)} className={`bp-section bp-${type} bp-${variant}${editable ? ' bp-wysiwyg-section' : ''}`}>
            {editable ? (
                <div className="bp-wysiwyg-toolbar" contentEditable={false}>
                    <span className="bp-wysiwyg-badge" title="คลิกที่ข้อความใดก็ได้ในส่วนนี้เพื่อแก้ไขได้ทันที">
                        ✏️ แก้ไขข้อความบนหน้าเว็บได้ทันที (WYSIWYG)
                    </span>
                    <div className="bp-wysiwyg-actions">
                        {onUploadImage ? (
                            <button
                                type="button"
                                className="bp-wysiwyg-btn"
                                onClick={() => onUploadImage(pageId, section.id, body, type === 'hero')}
                            >
                                📷 {imageUrl ? 'เปลี่ยนรูป / อัปโหลดรูป' : 'อัปโหลดรูปภาพ'}
                            </button>
                        ) : null}
                        {imageUrl ? (
                            <button
                                type="button"
                                className="bp-wysiwyg-btn"
                                onClick={() =>
                                    onEdit({
                                        type: 'update-section',
                                        pageId,
                                        sectionId: section.id,
                                        patch: { body: cleanText },
                                    })
                                }
                            >
                                ลบรูป
                            </button>
                        ) : null}
                        {onAiSection ? (
                            <button
                                type="button"
                                className="bp-wysiwyg-btn bp-wysiwyg-ai"
                                onClick={() => onAiSection(pageId, section.id, cleanHeading)}
                            >
                                ✨ สั่ง AI แก้ส่วนนี้
                            </button>
                        ) : null}
                        {! isBooking && ! isProducts && type !== 'news' && items.length < 6 ? (
                            <button
                                type="button"
                                className="bp-wysiwyg-btn"
                                onClick={() =>
                                    onEdit({
                                        type: 'update-section',
                                        pageId,
                                        sectionId: section.id,
                                        patch: {
                                            items: [
                                                ...items,
                                                {
                                                    id: crypto.randomUUID(),
                                                    title: isFormWidget ? `ช่องข้อมูล ${items.length + 1}` : `หัวข้อใหม่ ${items.length + 1}`,
                                                    body: isFormWidget ? '[type:text] กรอกข้อมูล...' : 'คลิกเพื่อแก้ไขรายละเอียด...',
                                                },
                                            ],
                                        },
                                    })
                                }
                            >
                                + เพิ่มรายการ
                            </button>
                        ) : null}
                    </div>
                </div>
            ) : null}

            {isAiTarget && onRunAiSection ? (
                <div className="bp-inline-ai-bar" contentEditable={false}>
                    <strong>✨ AI แก้ส่วน "{cleanHeading || heading}":</strong>
                    <input
                        type="text"
                        className="bp-inline-ai-input"
                        value={aiPrompt || ''}
                        onChange={(e) => onChangeAiPrompt?.(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault()
                                onRunAiSection(aiPrompt, section.id)
                            }
                        }}
                        placeholder="พิมพ์คำสั่งให้ AI แก้ไขส่วนนี้ แล้วกดปุ่มรัน..."
                    />
                    <button
                        type="button"
                        className="bp-wysiwyg-btn bp-wysiwyg-ai"
                        disabled={aiLoading}
                        onClick={() => onRunAiSection(aiPrompt, section.id)}
                    >
                        {aiLoading ? '✨ กำลังแก้…' : '✨ สั่ง AI รันทันที'}
                    </button>
                    {onCloseAiSection ? (
                        <button
                            type="button"
                            className="bp-wysiwyg-btn"
                            onClick={onCloseAiSection}
                        >
                            ✕ ปิด
                        </button>
                    ) : null}
                </div>
            ) : null}

            {custom ?? (<>
            <div className={imageUrl ? 'bp-section-grid' : undefined}>
                <div className="bp-copy">
                    <h2
                        className={editable ? 'bp-editable' : undefined}
                        contentEditable={editable || undefined}
                        suppressContentEditableWarning={editable || undefined}
                        onBlur={editable ? (e) => commitHeading(e.currentTarget.textContent) : undefined}
                    >
                        {cleanHeading}
                    </h2>
                    {cleanText || editable ? (
                        <p
                            className={editable ? 'bp-editable' : undefined}
                            contentEditable={editable || undefined}
                            suppressContentEditableWarning={editable || undefined}
                            onBlur={editable ? (e) => commitBody(e.currentTarget.textContent) : undefined}
                        >
                            {cleanText || (editable ? 'คลิกเพื่อเพิ่มคำอธิบายส่วนนี้...' : '')}
                        </p>
                    ) : null}
                </div>
                {imageUrl ? (
                    <div
                        className={`bp-visual-box${editable ? ' bp-visual-editable' : ''}`}
                        role="img"
                        aria-label={cleanHeading || heading}
                        style={{
                            backgroundImage: `url("${imageUrl.replace(/["\\]/g, '')}")`,
                        }}
                        onClick={editable && onUploadImage ? () => onUploadImage(pageId, section.id, body, type === 'hero') : undefined}
                        title={editable ? 'คลิกเพื่ออัปโหลดรูปภาพใหม่แทนที่รูปนี้' : undefined}
                    >
                        {editable && onUploadImage ? (
                            <span className="bp-visual-overlay">📷 คลิกเพื่อเปลี่ยนรูปภาพ</span>
                        ) : null}
                    </div>
                ) : null}
            </div>

            {isBooking ? (
                bookingEndpoint && ! editable ? <LiveBooking endpoint={bookingEndpoint} /> : <BookingPreview />
            ) : isProducts ? (
                shopEndpoint && ! editable ? <LiveShop endpoint={shopEndpoint} /> : <ProductsPreview />
            ) : type === 'news' ? (
                postsEndpoint && ! editable ? <LiveNews endpoint={postsEndpoint} /> : <NewsPreview />
            ) : isFormWidget && ! editable ? (
                <LiveForm sectionId={section.id} items={items} endpoint={formEndpoint} />
            ) : isFormWidget ? (
                <form className="bp-widget-form" onSubmit={(e) => e.preventDefault()}>
                    <div className="bp-form-grid">
                        {items.map((item) => {
                            const spec = parseFieldSpec(item)
                            return (
                                <label key={item.id} className={spec.fieldType === 'textarea' ? 'bp-form-field bp-form-full' : 'bp-form-field'}>
                                    <span
                                        className={`bp-form-label${editable ? ' bp-editable' : ''}`}
                                        contentEditable={editable || undefined}
                                        suppressContentEditableWarning={editable || undefined}
                                        onBlur={editable ? (e) => commitItemTitle(item.id, e.currentTarget.textContent) : undefined}
                                    >
                                        {item.title}
                                    </span>
                                    {spec.fieldType === 'textarea' ? (
                                        <textarea rows={3} placeholder={spec.placeholder} readOnly />
                                    ) : spec.fieldType === 'select' ? (
                                        <select defaultValue="">
                                            <option value="" disabled>{spec.placeholder || 'กรุณาเลือก...'}</option>
                                            {spec.options.map((opt) => <option key={opt} value={opt}>{opt}</option>)}
                                        </select>
                                    ) : (
                                        <input type={spec.fieldType} placeholder={spec.placeholder} readOnly />
                                    )}
                                </label>
                            )
                        })}
                    </div>
                    <button type="button" className="bp-demo-action">ส่งข้อมูล / ยืนยันแบบฟอร์ม</button>
                </form>
            ) : isNewsWidget ? (
                <div className="bp-items bp-news-grid">
                    {items.map((item, index) => (
                        <article key={item.id} className="bp-item bp-news-card">
                            <span className="bp-news-badge">ข่าวประชาสัมพันธ์ #{index + 1}</span>
                            <h3
                                className={editable ? 'bp-editable' : undefined}
                                contentEditable={editable || undefined}
                                suppressContentEditableWarning={editable || undefined}
                                onBlur={editable ? (e) => commitItemTitle(item.id, e.currentTarget.textContent) : undefined}
                            >
                                {item.title}
                            </h3>
                            {item.body || editable ? (
                                <p
                                    className={editable ? 'bp-editable' : undefined}
                                    contentEditable={editable || undefined}
                                    suppressContentEditableWarning={editable || undefined}
                                    onBlur={editable ? (e) => commitItemBody(item, e.currentTarget.textContent) : undefined}
                                >
                                    {item.body}
                                </p>
                            ) : null}
                            <span className="bp-news-more">อ่านรายละเอียดเพิ่มเติม →</span>
                        </article>
                    ))}
                </div>
            ) : isCartWidget ? (
                <div className="bp-items bp-cart-grid">
                    {items.map((item, index) => (
                        <article key={item.id} className="bp-item bp-cart-card">
                            <span className="bp-item-mark" aria-hidden="true">สินค้า #{index + 1}</span>
                            <h3
                                className={editable ? 'bp-editable' : undefined}
                                contentEditable={editable || undefined}
                                suppressContentEditableWarning={editable || undefined}
                                onBlur={editable ? (e) => commitItemTitle(item.id, e.currentTarget.textContent) : undefined}
                            >
                                {item.title}
                            </h3>
                            {item.body || editable ? (
                                <p
                                    className={editable ? 'bp-editable' : undefined}
                                    contentEditable={editable || undefined}
                                    suppressContentEditableWarning={editable || undefined}
                                    onBlur={editable ? (e) => commitItemBody(item, e.currentTarget.textContent) : undefined}
                                >
                                    {item.body}
                                </p>
                            ) : null}
                            <span className="bp-cart-btn">+ หยิบใส่ตะกร้า / ชำระเงิน</span>
                        </article>
                    ))}
                </div>
            ) : type === 'team' && items.length ? (
                <div className="bp-team">
                    {items.map((item) => {
                        const person = extractTrustedImageUrl(item.body)
                        return (
                            <figure key={item.id} className="bp-team-member">
                                {person.imageUrl
                                    ? <div className="bp-team-photo" role="img" aria-label={item.title} style={{ backgroundImage: `url("${person.imageUrl.replace(/["\\]/g, '')}")` }} />
                                    : <div className="bp-team-photo bp-team-initial" aria-hidden="true">{String(item.title || '?').replace(/^(คุณ|นาย|นาง|นางสาว|ดร\.|Dr\.?)\s*/u, '').charAt(0)}</div>}
                                <figcaption>
                                    <strong
                                        className={editable ? 'bp-editable' : undefined}
                                        contentEditable={editable || undefined}
                                        suppressContentEditableWarning={editable || undefined}
                                        onBlur={editable ? (e) => commitItemTitle(item.id, e.currentTarget.textContent) : undefined}
                                    >
                                        {item.title}
                                    </strong>
                                    {person.cleanText ? <span>{person.cleanText}</span> : null}
                                </figcaption>
                            </figure>
                        )
                    })}
                </div>
            ) : type === 'pricing' && items.length ? (
                <div className="bp-pricing">
                    {items.map((item) => {
                        // "[แนะนำ]" in a plan's name marks it as the one to pick. The first line of its text is the price, the rest its features.
                        const featured = /\[(แนะนำ|recommended)\]/i.test(item.title || '')
                        const name = String(item.title || '').replace(/\s*\[(แนะนำ|recommended)\]\s*/ig, ' ').trim()
                        const [price, ...features] = String(item.body || '').split('\n').map((line) => line.replace(/^\s*[-•]\s*/, '').trim()).filter(Boolean)
                        return (
                            <article key={item.id} className={`bp-plan${featured ? ' bp-plan-featured' : ''}`}>
                                {featured ? <span className="bp-plan-badge">แนะนำ</span> : null}
                                <h3>{name}</h3>
                                {price ? <p className="bp-plan-price">{price}</p> : null}
                                {features.length ? <ul>{features.map((f, i) => <li key={i}>{f}</li>)}</ul> : null}
                            </article>
                        )
                    })}
                </div>
            ) : type === 'faq' && items.length ? (
                <div className="bp-faq">
                    {items.map((item) => editable ? (
                        <div key={item.id} className="bp-faq-item">
                            <h3
                                className={editable ? 'bp-editable' : undefined}
                                contentEditable={editable || undefined}
                                suppressContentEditableWarning={editable || undefined}
                                onBlur={editable ? (e) => commitItemTitle(item.id, e.currentTarget.textContent) : undefined}
                            >
                                {item.title}
                            </h3>
                            <p
                                className={editable ? 'bp-editable' : undefined}
                                contentEditable={editable || undefined}
                                suppressContentEditableWarning={editable || undefined}
                                onBlur={editable ? (e) => commitItemBody(item, e.currentTarget.textContent) : undefined}
                            >
                                {item.body}
                            </p>
                        </div>
                    ) : (
                        <details key={item.id} className="bp-faq-item">
                            <summary>{item.title}</summary>
                            {item.body ? <p>{item.body}</p> : null}
                        </details>
                    ))}
                </div>
            ) : type === 'testimonials' && items.length ? (
                <div className="bp-items bp-quotes">
                    {items.map((item) => (
                        <figure key={item.id} className="bp-item bp-quote">
                            <blockquote>
                                <p
                                className={editable ? 'bp-editable' : undefined}
                                contentEditable={editable || undefined}
                                suppressContentEditableWarning={editable || undefined}
                                onBlur={editable ? (e) => commitItemBody(item, e.currentTarget.textContent) : undefined}
                            >
                                {item.body}
                            </p>
                            </blockquote>
                            <figcaption>
                                <span
                                className={editable ? 'bp-editable' : undefined}
                                contentEditable={editable || undefined}
                                suppressContentEditableWarning={editable || undefined}
                                onBlur={editable ? (e) => commitItemTitle(item.id, e.currentTarget.textContent) : undefined}
                            >
                                {item.title}
                            </span>
                            </figcaption>
                        </figure>
                    ))}
                </div>
            ) : type === 'gallery' && items.length ? (
                <div className="bp-gallery">
                    {items.map((item) => {
                        const picture = extractTrustedImageUrl(item.body)
                        return (
                            <figure key={item.id} className="bp-gallery-item">
                                {picture.imageUrl ? (
                                    <div className="bp-gallery-image" role="img" aria-label={item.title} style={{ backgroundImage: `url("${picture.imageUrl.replace(/["\\]/g, '')}")` }} />
                                ) : (
                                    <div className="bp-gallery-image bp-shop-noimage" aria-hidden="true" />
                                )}
                                <figcaption>
                                    <span
                                className={editable ? 'bp-editable' : undefined}
                                contentEditable={editable || undefined}
                                suppressContentEditableWarning={editable || undefined}
                                onBlur={editable ? (e) => commitItemTitle(item.id, e.currentTarget.textContent) : undefined}
                            >
                                {item.title}
                            </span>
                                </figcaption>
                            </figure>
                        )
                    })}
                </div>
            ) : type === 'map' ? (
                <div className="bp-map">
                    {cleanText ? (
                        <a className="bp-demo-action" href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(cleanText)}`} target="_blank" rel="noopener noreferrer">เปิดแผนที่</a>
                    ) : null}
                </div>
            ) : items.length ? (
                <div className="bp-items">
                    {items.map((item, index) => (
                        <article key={item.id} className="bp-item">
                            <span className="bp-item-mark" aria-hidden="true">{String(index + 1).padStart(2, '0')}</span>
                            <h3
                                className={editable ? 'bp-editable' : undefined}
                                contentEditable={editable || undefined}
                                suppressContentEditableWarning={editable || undefined}
                                onBlur={editable ? (e) => commitItemTitle(item.id, e.currentTarget.textContent) : undefined}
                            >
                                {item.title}
                            </h3>
                            {item.body || editable ? (
                                <p
                                    className={editable ? 'bp-editable' : undefined}
                                    contentEditable={editable || undefined}
                                    suppressContentEditableWarning={editable || undefined}
                                    onBlur={editable ? (e) => commitItemBody(item, e.currentTarget.textContent) : undefined}
                                >
                                    {item.body}
                                </p>
                            ) : null}
                        </article>
                    ))}
                </div>
            ) : null}

            {actionNode}
            </>)}
        </section>
    )
}

const CONTACT_LABELS = { phone: 'โทร', line: 'LINE', facebook: 'Facebook', instagram: 'Instagram', email: 'อีเมล' }

/** Code-owned renderer shared by editor preview and exported customer source. */
export function SitePage({
    blueprint,
    catalog,
    page,
    onSelectPage = null,
    onEdit = null,
    onUploadImage = null,
    onAiSection = null,
    aiTargetSection = null,
    aiPrompt = '',
    onChangeAiPrompt = null,
    onRunAiSection = null,
    onCloseAiSection = null,
    aiLoading = false,
    formEndpoint = null,
    bookingEndpoint = null,
    shopEndpoint = null,
    postsEndpoint = null,
}) {
    const palette = themeColours(blueprint.theme, catalog.palettes)
    const editable = typeof onEdit === 'function'
    const routes = blueprint.pages.map((p) => p.route)
    const contact = blueprint.shared.contact ?? {}
    const links = contactLinks(contact)
    // A live site that takes bookings shows the hours its booking calendar uses, so the two never disagree.
    const hoursEndpoint = ! editable && bookingEndpoint && blueprint.pages.some((p) => p.sections.some((s) => s.type === 'booking')) ? bookingEndpoint : null
    const contactItems = [
        ['phone', contact.phone, links.phone],
        ['line', contact.line?.startsWith('@') ? contact.line : 'แอดไลน์', links.line],
        ['facebook', 'เพจของเรา', links.facebook],
        ['instagram', 'ติดตามเรา', links.instagram],
        ['email', contact.email, links.email],
    ].filter(([, , href]) => href)
    // In the Builder preview a button switches the previewed page instead of leaving the Builder.
    const followLink = onSelectPage
        ? (href) => {
            const hash = href.indexOf('#')
            const target = blueprint.pages.find((p) => p.route === (hash === -1 ? href : href.slice(0, hash)))
            if (target) onSelectPage(target.id)
            if (hash !== -1 && typeof document !== 'undefined') {
                setTimeout(() => document.getElementById(href.slice(hash + 1))?.scrollIntoView({ behavior: 'smooth' }), 50)
            }
        }
        : null
    // A style changes the look of every section; sites made before styles existed keep the classic look.
    const styleId = catalog.styles && Object.hasOwn(catalog.styles, blueprint.theme.style ?? '') ? blueprint.theme.style : 'classic'
    const styled = styleId !== 'classic'
    const headingFont = catalog.fonts[catalog.styles?.[styleId]?.heading_font] || 'inherit'
    const cta = styled ? headerAction(blueprint) : null
    const style = {
        '--bp-bg': palette.background, '--bp-surface': palette.surface,
        '--bp-text': palette.text, '--bp-accent': palette.accent,
        '--bp-radius': catalog.radii[blueprint.theme.radius], fontFamily: catalog.fonts[blueprint.theme.font],
        '--bp-heading-font': headingFont,
    }
    const pageLink = (p, className) => onSelectPage ? (
        <button type="button" key={p.id} className={className} aria-current={p.id === page.id ? 'page' : undefined} onClick={() => onSelectPage(p.id)}>{p.title}</button>
    ) : (
        <a key={p.id} className={className} href={p.route} aria-current={p.id === page.id ? 'page' : undefined}>{p.title}</a>
    )

    const commitBrand = (nextBrand) => {
        if (! editable) return
        const trimmed = String(nextBrand || '').replace(/\s+/g, ' ').trim()
        if (trimmed && trimmed !== blueprint.shared.brand) {
            onEdit({ type: 'update-shared', patch: { brand: trimmed.slice(0, 80) } })
        }
    }

    const commitFooter = (nextFooter) => {
        if (! editable) return
        const trimmed = String(nextFooter || '').replace(/\s+/g, ' ').trim()
        if (trimmed !== blueprint.shared.footer) {
            onEdit({ type: 'update-shared', patch: { footer: trimmed.slice(0, 240) } })
        }
    }

    return (
        <div className={`bp-site bp-style-${styleId}${styled ? ' bp-styled' : ''}`} style={style}>
            <header className="bp-header">
                <strong
                    className={editable ? 'bp-editable' : undefined}
                    contentEditable={editable || undefined}
                    suppressContentEditableWarning={editable || undefined}
                    onBlur={editable ? (e) => commitBrand(e.currentTarget.textContent) : undefined}
                >
                    {blueprint.shared.brand}
                </strong>
                <nav aria-label={`${page.title} ${onSelectPage ? 'preview navigation' : 'navigation'}`}>
                    {blueprint.pages.filter(p => p.navigation).map(p => onSelectPage ? (
                        <button type="button" key={p.id} aria-current={p.id === page.id ? 'page' : undefined} onClick={() => onSelectPage(p.id)}>{p.title}</button>
                    ) : (
                        <a key={p.id} href={p.route} aria-current={p.id === page.id ? 'page' : undefined}>{p.title}</a>
                    ))}
                </nav>
                {cta ? (
                    onSelectPage ? (
                        <button type="button" className="bp-header-cta" onClick={() => followLink(cta.href)}>{cta.label}</button>
                    ) : <a className="bp-header-cta" href={cta.href}>{cta.label}</a>
                ) : links.phone ? <a className="bp-header-call" href={links.phone}>โทร {contact.phone}</a> : null}
            </header>
            {blueprint.kind === 'ecommerce' && ! blueprint.pages.some((p) => p.sections.some((x) => x.type === 'products')) ? <p className="bp-notice">Storefront design demo · No cart, checkout or payments connected</p> : null}
            {blueprint.kind === 'blog' ? <p className="bp-notice">Journal design demo · No publishing system connected</p> : null}
            <main className="bp-content">
                {page.sections.map((section, idx) => (
                    <Section
                        key={section.id}
                        section={section}
                        pageId={page.id}
                        sectionIndex={idx}
                        totalSections={page.sections.length}
                        onEdit={onEdit}
                        onUploadImage={onUploadImage}
                        onAiSection={onAiSection}
                        aiTargetSection={aiTargetSection}
                        aiPrompt={aiPrompt}
                        onChangeAiPrompt={onChangeAiPrompt}
                        onRunAiSection={onRunAiSection}
                        onCloseAiSection={onCloseAiSection}
                        aiLoading={aiLoading}
                        formEndpoint={formEndpoint}
                        bookingEndpoint={bookingEndpoint}
                        shopEndpoint={shopEndpoint}
                        postsEndpoint={postsEndpoint}
                        routes={routes}
                        onFollowLink={followLink}
                        pageTitle={page.title}
                    />
                ))}
            </main>
            {styled ? (
                <footer className="bp-footer bp-footer-cols">
                    <div className="bp-footer-brand">
                        <strong
                            className={editable ? 'bp-editable' : undefined}
                            contentEditable={editable || undefined}
                            suppressContentEditableWarning={editable || undefined}
                            onBlur={editable ? (e) => commitBrand(e.currentTarget.textContent) : undefined}
                        >
                            {blueprint.shared.brand}
                        </strong>
                        <span
                            className={editable ? 'bp-editable' : undefined}
                            contentEditable={editable || undefined}
                            suppressContentEditableWarning={editable || undefined}
                            onBlur={editable ? (e) => commitFooter(e.currentTarget.textContent) : undefined}
                        >
                            {blueprint.shared.footer}
                        </span>
                    </div>
                    <nav className="bp-footer-links" aria-label="เมนูท้ายเว็บ">
                        <h4>เมนู</h4>
                        {blueprint.pages.filter((p) => p.navigation).map((p) => pageLink(p))}
                    </nav>
                    {contactItems.length || contact.hours || hoursEndpoint ? (
                        <div className="bp-footer-contact">
                            <h4>ติดต่อเรา</h4>
                            <ul className="bp-contact" aria-label="ช่องทางติดต่อ">
                                {contactItems.map(([key, label, href]) => (
                                    <li key={key}>
                                        <a href={href} target={opensElsewhere(href) ? '_blank' : undefined} rel={opensElsewhere(href) ? 'noopener noreferrer' : undefined}>
                                            <span className="bp-contact-kind">{CONTACT_LABELS[key]}</span> {label}
                                        </a>
                                    </li>
                                ))}
                                {hoursEndpoint
                                    ? <BookingHours endpoint={hoursEndpoint} typed={contact.hours} />
                                    : contact.hours ? <li><span className="bp-contact-kind">เวลาเปิด</span> {contact.hours}</li> : null}
                            </ul>
                        </div>
                    ) : null}
                    <p className="bp-footer-copy">© {blueprint.shared.brand}</p>
                </footer>
            ) : (
                <footer className="bp-footer">
                    <strong
                        className={editable ? 'bp-editable' : undefined}
                        contentEditable={editable || undefined}
                        suppressContentEditableWarning={editable || undefined}
                        onBlur={editable ? (e) => commitBrand(e.currentTarget.textContent) : undefined}
                    >
                        {blueprint.shared.brand}
                    </strong>
                    <span
                        className={editable ? 'bp-editable' : undefined}
                        contentEditable={editable || undefined}
                        suppressContentEditableWarning={editable || undefined}
                        onBlur={editable ? (e) => commitFooter(e.currentTarget.textContent) : undefined}
                    >
                        {blueprint.shared.footer}
                    </span>
                    {contactItems.length || contact.hours || hoursEndpoint ? (
                        <ul className="bp-contact" aria-label="ช่องทางติดต่อ">
                            {contactItems.map(([key, label, href]) => (
                                <li key={key}>
                                    <a href={href} target={opensElsewhere(href) ? '_blank' : undefined} rel={opensElsewhere(href) ? 'noopener noreferrer' : undefined}>
                                        <span className="bp-contact-kind">{CONTACT_LABELS[key]}</span> {label}
                                    </a>
                                </li>
                            ))}
                            {hoursEndpoint
                                ? <BookingHours endpoint={hoursEndpoint} typed={contact.hours} />
                                : contact.hours ? <li><span className="bp-contact-kind">เวลาเปิด</span> {contact.hours}</li> : null}
                        </ul>
                    ) : null}
                </footer>
            )}
            {contact.float !== false && (links.line || links.phone) ? (
                <div className={`bp-float${onSelectPage || editable ? ' bp-float-inline' : ''}`}>
                    {links.line ? <a className="bp-float-line" href={links.line} target="_blank" rel="noopener noreferrer" aria-label="แชทกับเราทาง LINE">LINE</a> : null}
                    {links.phone ? <a className="bp-float-call" href={links.phone} aria-label={`โทร ${contact.phone}`}>โทร</a> : null}
                </div>
            ) : null}
        </div>
    )
}
