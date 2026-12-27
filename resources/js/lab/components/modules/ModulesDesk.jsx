import { useEffect, useRef, useState } from 'react'
import { Package, ReceiptText, CreditCard, Newspaper, Inbox, Settings2, ArrowUpRight, RefreshCw } from 'lucide-react'
import '../../../../css/studio.css'
import * as modulesApi from '../../lib/modules.js'
import { moduleBufferConflicts } from '../../lib/moduleSource.js'
import ContactInbox from './ContactInbox.jsx'
import NewsDesk from './NewsDesk.jsx'
import { CatalogDesk, OrdersDesk, PromptPaySettingsDesk } from './CommerceDesk.jsx'
import { LAB_BTN_OUTLINE, LAB_BTN_PRIMARY } from '../../lib/labConstants'

const {
    applyModuleProposal,
    cancelModuleProposal,
    embedModule,
    moduleEmbedPlan,
    listModules,
    prepareModule,
    proposeModuleSchema,
    selectModule,
    setModuleState,
} = modulesApi

/** Built-in back-office pages that a Builder site's forms, bookings, shop and news post to. */
const BUILT_IN_DESKS = [
    ['overview', 'ภาพรวมเว็บ'],
    ['bookings', 'จองคิว'],
    ['shop', 'ร้านค้าและคำสั่งซื้อ'],
    ['posts', 'ข่าวและบทความ'],
    ['inbox', 'ข้อความจากฟอร์ม'],
]

const titles = {
    contact: 'ฟอร์มติดต่อ (Contact Form)',
    news: 'ข่าวสาร & ประชาสัมพันธ์ (News Feed)',
    catalog: 'จัดการสินค้า (Catalog)',
    orders: 'คำสั่งซื้อ & ตรวจสลิป (Orders & Slips)',
    manual_payments: 'ชำระผ่าน PromptPay (PromptPay QR)',
    custom_data: 'ข้อมูลเพิ่มเติม',
    booking: 'การจองเดิม',
}

const statusText = {
    prepared: 'เตรียมแล้ว · รออนุมัติ schema',
    ready: 'พร้อมใช้งาน (Ready)',
    failed: 'ติดตั้งไม่สำเร็จ',
}
const schemaReady = module => module?.installation?.status === 'ready' && module.installation.schema_version === module.schema_version

const TAB_OPTIONS = [
    { id: 'catalog', label: 'จัดการสินค้า', icon: Package, moduleKey: 'catalog' },
    { id: 'orders', label: 'คำสั่งซื้อและสลิป', icon: ReceiptText, moduleKey: 'orders' },
    { id: 'promptpay', label: 'บัญชี PromptPay', icon: CreditCard, moduleKey: 'manual_payments' },
    { id: 'news', label: 'ข่าวสารและบทความ', icon: Newspaper, moduleKey: 'news' },
    { id: 'contact', label: 'ข้อความติดต่อ', icon: Inbox, moduleKey: 'contact' },
    { id: 'overview', label: 'ระบบและฐานข้อมูล', icon: Settings2, moduleKey: null },
]

export default function ModulesDesk({ projectUuid, vfsContents = {}, onConnectDatastore = null }) {
    const currentBuffers = useRef(vfsContents)
    currentBuffers.current = vfsContents
    const [data, setData] = useState(null)
    const [templatePlan, setTemplatePlan] = useState(null)
    const [activeTab, setActiveTab] = useState('catalog')
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    useEffect(() => {
        const conflict = event => { if (event.detail?.projectUuid === projectUuid) setError('ไฟล์ใน editor เปลี่ยนระหว่างติดตั้ง จึงเก็บ draft เดิมไว้ กรุณาตรวจไฟล์และโหลด widget รุ่นล่าสุดก่อน build') }
        if (typeof window === 'undefined') return undefined
        window.addEventListener('krikkit-module-files-conflict', conflict)
        return () => window.removeEventListener('krikkit-module-files-conflict', conflict)
    }, [projectUuid])
    const [notice, setNotice] = useState('')
    const [proposal, setProposal] = useState(null)
    const running = useRef(false)
    const preparations = useRef(new Map())

    const refresh = async () => {
        const next = await listModules(projectUuid)
        setData(next)
        return next
    }

    useEffect(() => {
        setData(null)
        setTemplatePlan(null)
        setProposal(null)
        setError('')
        setNotice('')
        preparations.current.clear()
        if (! projectUuid) return undefined
        let cancelled = false
        listModules(projectUuid)
            .then((next) => {
                if (! cancelled) setData(next)
            })
            .catch((err) => {
                if (! cancelled) setError(err.message)
            })
        if (typeof modulesApi.getTemplatePlan === 'function') {
            modulesApi.getTemplatePlan(projectUuid)
                .then((next) => { if (! cancelled) setTemplatePlan(next?.plan || null) })
                .catch(() => { if (! cancelled) setTemplatePlan(null) })
        }
        return () => {
            cancelled = true
        }
    }, [projectUuid])

    const act = async (operation) => {
        if (running.current) return
        running.current = true
        setBusy(true)
        setError('')
        setNotice('')
        try {
            await operation?.()
            await refresh()
        } catch (err) {
            setError(err.status === 409 ? `${err.message} กรุณาโหลดข้อมูลล่าสุดก่อนลองอีกครั้ง` : err.message)
            if (err.status === 409) {
                try {
                    await refresh()
                } catch {
                    // Preserve conflict
                }
            }
        } finally {
            running.current = false
            setBusy(false)
        }
    }

    const prepare = (module) =>
        act(async () => {
            if (! preparations.current.has(module.key)) {
                preparations.current.set(module.key, {
                    key: module.key,
                    expected_revision: data.revision,
                    config: {},
                    idempotency_key: crypto.randomUUID(),
                })
            }
            try {
                await prepareModule(projectUuid, preparations.current.get(module.key))
            } catch (err) {
                if (err.status === 409) preparations.current.delete(module.key)
                throw err
            }
            preparations.current.delete(module.key)
            setNotice('ผูกโมดูลกับฐานข้อมูลแล้ว ยังไม่มีการเปลี่ยน schema หรือเปิดรับข้อมูลลูกค้า')
        })

    const embed = (module, route = '/') =>
        act(async () => {
            const plan = await moduleEmbedPlan(projectUuid, module.uuid, route)
            const snapshot = { ...currentBuffers.current }
            const conflicts = await moduleBufferConflicts(snapshot, plan.expected_files)
            for (const path of Object.keys(plan.expected_files)) if (snapshot[path] !== currentBuffers.current[path] && !conflicts.includes(path)) conflicts.push(path)
            if (conflicts.length) throw new Error(`มีไฟล์ที่ยังไม่บันทึกหรือเปลี่ยนระหว่างตรวจ กรุณาจัดการก่อนติดตั้ง widget: ${conflicts.join(', ')}`)
            const result = await embedModule(projectUuid, module.uuid, route, plan.expected_files['src/App.jsx'], plan.expected_files, plan.impact_hash)
            window.dispatchEvent(
                new CustomEvent('krikkit-module-files-installed', {
                    detail: { projectUuid, files: result.files, expectedFiles: result.expected_files },
                })
            )
            setNotice(`เพิ่ม ${titles[module.key] || module.key} ในหน้า ${route} แล้ว`)
        })

    const prepareNextModule = async () => {
        if (running.current) return
        running.current = true
        setBusy(true)
        setError('')
        setNotice('กำลังเตรียมโมดูลถัดไปสำหรับตรวจ schema ก่อน Apply')
        try {
            let current = data || (await listModules(projectUuid))
            const target = TAB_OPTIONS.find(tab => tab.id === activeTab)?.moduleKey
            const keys = []
            const visit = key => {
                if (keys.includes(key)) return
                const module = current.modules.find(item => item.key === key)
                for (const dependency of module?.dependencies || []) visit(dependency)
                keys.push(key)
            }
            const roots = target ? [target] : ['contact', 'news', 'catalog', 'orders', 'manual_payments'].filter(key => current.modules.find(module => module.key === key)?.entitled)
            roots.forEach(visit)
            for (const key of keys) {
                let mod = current.modules.find((m) => m.key === key)
                if (! mod) continue
                if (! mod.selected) {
                    await selectModule(projectUuid, key, true, current.revision)
                    current = await listModules(projectUuid)
                    mod = current.modules.find((m) => m.key === key)
                }
                if (! mod.installation) {
                    await prepareModule(projectUuid, {
                        key,
                        expected_revision: current.revision,
                        config: {},
                        idempotency_key: crypto.randomUUID(),
                    })
                    current = await listModules(projectUuid)
                    mod = current.modules.find((m) => m.key === key)
                }
                if (mod.installation && !schemaReady(mod)) {
                    const { proposal: p } = await proposeModuleSchema(
                        projectUuid,
                        mod.installation.uuid,
                        mod.installation.revision
                    )
                    setProposal(p)
                    setData(current)
                    setActiveTab('overview')
                    setNotice('ตรวจฐานข้อมูลและ SQL ด้านล่างก่อนกด Apply การเตรียมยังไม่เปลี่ยน schema')
                    return
                }
            }
            setData(current)
            setActiveTab('overview')
            setNotice('schema ของโมดูลที่รองรับพร้อมแล้ว เลือกเปิดใช้งานแต่ละโมดูลเมื่อพร้อมรับข้อมูลจริง')
        } catch (err) {
            setNotice('')
            setError(err?.message || 'เตรียมโมดูลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง')
        } finally {
            running.current = false
            setBusy(false)
        }
    }

    if (! projectUuid) return <p className="p-6">เปิดหรือสร้างโปรเจกต์ก่อนจัดการหลังบ้าน</p>

    const catalogMod = data?.modules?.find((m) => m.key === 'catalog')
    const ordersMod = data?.modules?.find((m) => m.key === 'orders')
    const manualPaymentsMod = data?.modules?.find((m) => m.key === 'manual_payments')
    const newsMod = data?.modules?.find((m) => m.key === 'news')
    const contactMod = data?.modules?.find((m) => m.key === 'contact')

    const catalogReady = schemaReady(catalogMod)
    const ordersReady = schemaReady(ordersMod)
    const manualPaymentsReady = schemaReady(manualPaymentsMod)
    const newsReady = schemaReady(newsMod)
    const contactReady = schemaReady(contactMod)

    const allReady = catalogReady && ordersReady && manualPaymentsReady && newsReady && contactReady
    const writable = Boolean(data?.business_writes_ready)
    const recommendedRoute = (key, fallback = '/') => templatePlan?.modules?.find(item => item.module === key)?.route || fallback

    const activeModuleKey = TAB_OPTIONS.find(tab => tab.id === activeTab)?.moduleKey || null
    const activeModule = activeModuleKey ? data?.modules?.find(m => m.key === activeModuleKey) : null
    const activeModuleReady = activeModule ? schemaReady(activeModule) : false

    const toggleModuleEnabled = (mod) => {
        if (!mod?.installation) return
        return act(async () => {
            const nextState = mod.installation.enabled ? 'disabled' : 'enabled'
            await setModuleState(
                projectUuid,
                mod.installation.uuid,
                nextState,
                mod.installation.revision
            )
            setNotice(
                nextState === 'enabled'
                    ? `เปิดใช้งาน ${titles[mod.key] || mod.key} เรียบร้อยแล้ว สามารถเพิ่มและแก้ไขข้อมูลได้ทันที`
                    : `ปิดรับข้อมูลใหม่ของ ${titles[mod.key] || mod.key} แล้ว`
            )
        })
    }

    const renderModuleWriteGateBanner = (mod) => {
        if (!data || !mod || !schemaReady(mod)) return null
        if (!writable) {
            return (
                <aside className="studio-write-gate-banner mb-4 rounded-xl border border-amber-300 bg-amber-50/90 p-3.5 text-xs text-amber-950" role="status">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <strong className="font-semibold text-amber-950">โหมดอ่านอย่างเดียว (Read-Only Gate): ระบบปิดการเขียนข้อมูลธุรกิจชั่วคราว</strong>
                            <p className="mt-0.5 text-amber-900">
                                ขณะนี้ค่า <code className="rounded bg-amber-100 px-1 py-0.5 font-mono text-[11px]">business_writes_ready = false</code> จึงสามารถดูข้อมูลและตรวจโครงสร้าง Schema ได้อย่างเดียว หากต้องการเปิดรับข้อมูลหรือบันทึกฟอร์ม กรุณาเปิด <code className="rounded bg-amber-100 px-1 py-0.5 font-mono text-[11px]">lab-modules.business_writes_enabled</code> ในระบบหลังบ้าน
                            </p>
                        </div>
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => setActiveTab('overview')}
                            className={`rounded-lg px-3 py-1.5 text-xs font-medium ${LAB_BTN_OUTLINE}`}
                        >
                            ดูสถานะระบบและฐานข้อมูล
                        </button>
                    </div>
                </aside>
            )
        }
        if (!mod.installation?.enabled) {
            return (
                <aside className="studio-write-gate-banner mb-4 rounded-xl border border-teal-300 bg-teal-50/90 p-3.5 text-xs text-teal-950" role="status">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <strong className="font-semibold text-teal-950">โมดูลนี้ติดตั้งตารางฐานข้อมูลพร้อมแล้ว แต่ยังไม่ได้เปิดใช้งาน (ฟอร์มจึงถูกล็อกอยู่)</strong>
                            <p className="mt-0.5 text-teal-900">
                                กดปุ่มเปิดใช้งานด้านขวาเพื่อปลดล็อกฟอร์มและเริ่มเพิ่ม/แก้ไขข้อมูลของ {titles[mod.key] || mod.key} ได้ทันที
                            </p>
                        </div>
                        <button
                            type="button"
                            disabled={busy || !mod.selected || !mod.entitled}
                            onClick={() => toggleModuleEnabled(mod)}
                            className={`rounded-lg px-3.5 py-1.5 text-xs font-semibold ${LAB_BTN_PRIMARY}`}
                        >
                            เปิดใช้งานโมดูลนี้ทันที
                        </button>
                    </div>
                </aside>
            )
        }
        return null
    }

    return (
        <section className="studio-owner-container" aria-label="Owner Back-office">
        <div className="studio-modules">
            {/* Header & Sub-Navigation */}
            <div className="studio-module-header">
                <div className="studio-module-heading">
                    <div>
                        <h1 className="text-lg font-bold text-krikkit-fg">
                            ระบบหลังบ้าน
                        </h1>
                        <p className="text-xs text-krikkit-muted">
                            จัดการสินค้า คำสั่งซื้อ ตรวจสอบสลิปเงิน ตั้งค่า PromptPay ข่าวสาร และฟอร์มติดต่อ
                        </p>
                    </div>
                    <div className="studio-module-actions">
                        <a
                            href={`/lab/builder?project=${encodeURIComponent(projectUuid)}`}
                            className="inline-flex items-center gap-1 rounded-lg border border-krikkit-accent bg-krikkit-soft px-3 py-1.5 text-xs font-semibold text-krikkit-accent transition hover:bg-krikkit-accent hover:text-white"
                        >
                            <ArrowUpRight size={15} aria-hidden="true" /> แก้ไขหน้าเว็บ
                        </a>
                        <button
                            type="button"
                            disabled={busy}
                            className={`rounded-lg px-3 py-1.5 text-xs ${LAB_BTN_OUTLINE}`}
                            onClick={() => {
                                if (onConnectDatastore) {
                                    onConnectDatastore()
                                } else if (typeof window !== 'undefined') {
                                    window.dispatchEvent(new CustomEvent('krikkit-datastore-await'))
                                }
                            }}
                        >
                            เชื่อมต่อฐานข้อมูล (Supabase)
                        </button>
                        {! allReady && (
                            <button
                                type="button"
                                disabled={busy}
                                onClick={prepareNextModule}
                                className={`inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold ${LAB_BTN_PRIMARY}`}
                            >
                                เตรียมโมดูลถัดไปเพื่อตรวจ schema
                            </button>
                        )}
                        <button
                            type="button"
                            disabled={busy}
                            className={`rounded-lg px-3 py-1.5 text-xs ${LAB_BTN_OUTLINE}`}
                            onClick={() => act()}
                        >
                            <RefreshCw size={14} aria-hidden="true" className="inline-block mr-1.5" /> โหลดล่าสุด
                        </button>
                    </div>
                </div>

                {templatePlan ? (
                    <aside className="studio-template-plan" aria-label="หลังบ้านในตัวของเว็บนี้">
                        <strong>เว็บนี้ใช้หลังบ้านในตัว ไม่ต้องเชื่อมฐานข้อมูลเอง</strong>
                        <span>ฟอร์ม การจองคิว ร้านค้า และข่าวสารบนเว็บนี้ส่งข้อมูลเข้าหน้าเหล่านี้โดยตรง</span>
                        <div className="studio-template-plan-list">
                            {BUILT_IN_DESKS.map(([path, label]) => (
                                <a key={path} href={`/projects/${encodeURIComponent(projectUuid)}/${path}`} target="_top">{label}</a>
                            ))}
                        </div>
                    </aside>
                ) : null}

            </div>
                <nav className="studio-module-nav" aria-label="เมนูจัดการเว็บไซต์">
                    <div className="studio-module-brand"><img src="/brand/createai-logo.jpg" alt="CreateAI" width="199" height="66" /></div>
                    <p>จัดการเว็บไซต์ของคุณ</p>
                    {TAB_OPTIONS.map((t) => {
                        const active = activeTab === t.id
                        const Icon = t.icon
                        return (
                            <button
                                key={t.id}
                                type="button"
                                onClick={() => setActiveTab(t.id)}
                                aria-current={active ? 'page' : undefined}
                            >
                                <Icon aria-hidden="true" />
                                {t.label}
                            </button>
                        )
                    })}
                </nav>

            {/* Content Body */}
            <div className="studio-module-content">
                {! data && ! error ? <p role="status">กำลังโหลดข้อมูลระบบหลังบ้าน…</p> : null}
                {error ? (
                    <div role="alert" className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                        <span>
                            {/Supabase project/i.test(error)
                                ? `กรุณาเชื่อมต่อและเลือกโปรเจกต์ฐานข้อมูล (Supabase) ก่อนเตรียมโมดูล (${error})`
                                : error}
                        </span>
                        {/Supabase project/i.test(error) ? (
                            <button
                                type="button"
                                className={`rounded-lg px-3 py-1.5 text-xs font-semibold ${LAB_BTN_PRIMARY}`}
                                onClick={() => {
                                    if (onConnectDatastore) {
                                        onConnectDatastore()
                                    } else if (typeof window !== 'undefined') {
                                        window.dispatchEvent(new CustomEvent('krikkit-datastore-await'))
                                    }
                                }}
                            >
                                เชื่อมต่อฐานข้อมูล Supabase ทันที
                            </button>
                        ) : null}
                    </div>
                ) : null}
                {notice ? <p role="status" className="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{notice}</p> : null}

                {/* Active Proposal View */}
                {proposal ? (
                    <section className="mb-5 rounded-xl border border-krikkit-line bg-krikkit-surface p-4" aria-label="ตรวจ schema ก่อน Apply">
                        <h2 className="font-semibold text-krikkit-fg">ตรวจการติดตั้ง {titles[proposal.impact.key]}</h2>
                        <p className="mt-1 text-xs text-krikkit-muted">Supabase: {proposal.impact.project_ref} · schema รุ่น {proposal.impact.schema_version}</p>
                        {proposal.impact.key === 'manual_payments' ? <p className="mt-2 text-xs">รวมการสร้าง bucket สลิปส่วนตัวของโมดูล และ policy ป้องกันการอ่าน/เขียนไฟล์โดยตรงจาก browser จะไม่ยึด bucket เดิมที่ไม่ใช่ของโมดูลนี้</p> : null}
                        <p className="mt-2 text-xs">คำขอนี้เพิ่มตารางและ RPC สำหรับโมดูล รวมถึงปิดสิทธิ์อ่านข้อมูลโดยตรงจาก browser การ Apply จะเปลี่ยนฐานข้อมูลที่ระบุด้านบน และปิดรับข้อมูลใหม่จนกว่าจะเลือกเปิดใช้งานโมดูลอีกครั้ง</p>
                        <details className="mt-3">
                            <summary className="cursor-pointer text-xs font-medium text-krikkit-accent">ดู SQL ที่จะใช้</summary>
                            <pre className="mt-2 max-h-60 overflow-auto rounded bg-krikkit-canvas p-2 text-[11px]">{proposal.sql}</pre>
                        </details>
                        <div className="mt-3 flex gap-2">
                            <button disabled={busy} className={`rounded-lg px-3 py-1.5 text-xs ${LAB_BTN_PRIMARY}`} onClick={() => act(async () => { await applyModuleProposal(projectUuid, proposal); setProposal(null); setNotice('ติดตั้ง schema เรียบร้อยแล้ว') })}>Apply schema นี้</button>
                            <button disabled={busy} className={`rounded-lg px-3 py-1.5 text-xs ${LAB_BTN_OUTLINE}`} onClick={() => act(async () => { await cancelModuleProposal(projectUuid, proposal); setProposal(null); setNotice('ยกเลิกคำขอแล้ว') })}>ยกเลิก</button>
                        </div>
                    </section>
                ) : null}

                {/* Tab: Catalog (สินค้า) */}
                {activeTab === 'catalog' && (
                    <div>
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-semibold text-krikkit-fg">จัดการสินค้าและราคา</h2>
                                <p className="text-xs text-krikkit-muted">เพิ่มสินค้า แก้ไขชื่อ รายละเอียด ราคาบาท และเปิด/ปิดการจำหน่าย</p>
                            </div>
                            {catalogReady && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    className={`rounded-lg px-3 py-1.5 text-xs ${LAB_BTN_OUTLINE}`}
                                    onClick={() => embed(catalogMod.installation, recommendedRoute('catalog', '/shop'))}
                                >
                                    + ติดตั้งหน้าร้านค้าใน {recommendedRoute('catalog', '/shop')}
                                </button>
                            )}
                        </div>
                        {renderModuleWriteGateBanner(catalogMod)}
                        {catalogReady ? (
                            <CatalogDesk
                                key={catalogMod.installation.uuid}
                                projectUuid={projectUuid}
                                module={catalogMod.installation}
                                writable={writable && catalogMod.installation.enabled}
                            />
                        ) : (
                            <div className="rounded-xl border border-dashed border-krikkit-line p-6 text-center">
                                <p className="mb-2 text-sm text-krikkit-muted">โมดูลร้านค้ายังไม่ได้ติดตั้งในฐานข้อมูล</p>
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={prepareNextModule}
                                    className={`rounded-lg px-4 py-2 text-xs font-semibold ${LAB_BTN_PRIMARY}`}
                                >
                                    เตรียมโมดูลและตรวจ schema
                                </button>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab: Orders (คำสั่งซื้อ & ตรวจสลิป) */}
                {activeTab === 'orders' && (
                    <div>
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-semibold text-krikkit-fg">รายการคำสั่งซื้อและตรวจสลิป</h2>
                                <p className="text-xs text-krikkit-muted">ตรวจดูคำสั่งซื้อของลูกค้า ยอดเงิน สินค้าที่สั่ง และตรวจสลิปโอนเงิน PromptPay</p>
                            </div>
                            {ordersReady && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    className={`rounded-lg px-3 py-1.5 text-xs ${LAB_BTN_OUTLINE}`}
                                    onClick={() => embed(ordersMod.installation, recommendedRoute('orders'))}
                                >
                                    + ฝังวิดเจ็ตตะกร้าสินค้าใน {recommendedRoute('orders')}
                                </button>
                            )}
                        </div>
                        {renderModuleWriteGateBanner(ordersMod)}
                        {ordersReady ? (
                            <OrdersDesk
                                key={ordersMod.installation.uuid}
                                projectUuid={projectUuid}
                                module={ordersMod.installation}
                                paymentModule={manualPaymentsMod?.installation || null}
                                writable={writable && ordersMod.installation.enabled}
                            />
                        ) : (
                            <div className="rounded-xl border border-dashed border-krikkit-line p-6 text-center">
                                <p className="mb-2 text-sm text-krikkit-muted">โมดูลคำสั่งซื้อยังไม่ได้ติดตั้งในฐานข้อมูล</p>
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={prepareNextModule}
                                    className={`rounded-lg px-4 py-2 text-xs font-semibold ${LAB_BTN_PRIMARY}`}
                                >
                                    เตรียมโมดูลและตรวจ schema
                                </button>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab: PromptPay Settings */}
                {activeTab === 'promptpay' && (
                    <div>
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-semibold text-krikkit-fg">ตั้งค่าการรับเงิน PromptPay</h2>
                                <p className="text-xs text-krikkit-muted">กำหนดเบอร์โทรศัพท์/เลขประจำตัวผู้เสียภาษี และชื่อบัญชีสำหรับสร้าง QR ให้ลูกค้าสแกนจ่าย</p>
                            </div>
                            {manualPaymentsReady && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    className={`rounded-lg px-3 py-1.5 text-xs ${LAB_BTN_OUTLINE}`}
                                    onClick={() => embed(manualPaymentsMod.installation, recommendedRoute('manual_payments'))}
                                >
                                    + อัปเดตวิดเจ็ตชำระเงินใน {recommendedRoute('manual_payments')}
                                </button>
                            )}
                        </div>
                        {renderModuleWriteGateBanner(manualPaymentsMod)}
                        {manualPaymentsReady ? (
                            <PromptPaySettingsDesk
                                key={manualPaymentsMod.installation.uuid}
                                projectUuid={projectUuid}
                                module={manualPaymentsMod.installation}
                                writable={writable && manualPaymentsMod.installation.enabled}
                            />
                        ) : (
                            <div className="rounded-xl border border-dashed border-krikkit-line p-6 text-center">
                                <p className="mb-2 text-sm text-krikkit-muted">โมดูลชำระเงิน PromptPay ยังไม่ได้ติดตั้ง</p>
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={prepareNextModule}
                                    className={`rounded-lg px-4 py-2 text-xs font-semibold ${LAB_BTN_PRIMARY}`}
                                >
                                    เตรียมโมดูลและตรวจ schema
                                </button>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab: News (ข่าวสาร) */}
                {activeTab === 'news' && (
                    <div>
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-semibold text-krikkit-fg">จัดการข่าวสารและบทความ</h2>
                                <p className="text-xs text-krikkit-muted">เพิ่มข่าวใหม่ แก้ไขบทความ และปรับสถานะเผยแพร่ (Draft / Published)</p>
                            </div>
                            {newsReady && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    className={`rounded-lg px-3 py-1.5 text-xs ${LAB_BTN_OUTLINE}`}
                                    onClick={() => embed(newsMod.installation, recommendedRoute('news'))}
                                >
                                    + ฝังฟีดข่าวสารใน {recommendedRoute('news')}
                                </button>
                            )}
                        </div>
                        {renderModuleWriteGateBanner(newsMod)}
                        {newsReady ? (
                            <NewsDesk
                                key={newsMod.installation.uuid}
                                projectUuid={projectUuid}
                                module={newsMod.installation}
                                writable={writable && newsMod.installation.enabled}
                            />
                        ) : (
                            <div className="rounded-xl border border-dashed border-krikkit-line p-6 text-center">
                                <p className="mb-2 text-sm text-krikkit-muted">โมดูลข่าวสารยังไม่ได้ติดตั้งในฐานข้อมูล</p>
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={prepareNextModule}
                                    className={`rounded-lg px-4 py-2 text-xs font-semibold ${LAB_BTN_PRIMARY}`}
                                >
                                    เตรียมโมดูลและตรวจ schema
                                </button>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab: Contact (ข้อความติดต่อ) */}
                {activeTab === 'contact' && (
                    <div>
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-semibold text-krikkit-fg">กล่องข้อความจากผู้ติดต่อ</h2>
                                <p className="text-xs text-krikkit-muted">ตรวจสอบข้อความที่ลูกค้าส่งผ่านฟอร์มหน้าเว็บ</p>
                            </div>
                            {contactReady && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    className={`rounded-lg px-3 py-1.5 text-xs ${LAB_BTN_OUTLINE}`}
                                    onClick={() => embed(contactMod.installation, recommendedRoute('contact'))}
                                >
                                    + ฝังฟอร์มติดต่อใน {recommendedRoute('contact')}
                                </button>
                            )}
                        </div>
                        {renderModuleWriteGateBanner(contactMod)}
                        {contactReady ? (
                            <ContactInbox
                                key={contactMod.installation.uuid}
                                projectUuid={projectUuid}
                                module={contactMod.installation}
                                writable={writable && contactMod.installation.enabled}
                            />
                        ) : (
                            <div className="rounded-xl border border-dashed border-krikkit-line p-6 text-center">
                                <p className="mb-2 text-sm text-krikkit-muted">โมดูลฟอร์มติดต่อยังไม่ได้ติดตั้งในฐานข้อมูล</p>
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={prepareNextModule}
                                    className={`rounded-lg px-4 py-2 text-xs font-semibold ${LAB_BTN_PRIMARY}`}
                                >
                                    เตรียมโมดูลและตรวจ schema
                                </button>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab: Overview & Database Configuration */}
                {activeTab === 'overview' && (
                    <div className="space-y-4">
                        <div className="mb-2">
                            <h2 className="text-base font-semibold text-krikkit-fg">ภาพรวมโมดูลและการเชื่อมต่อฐานข้อมูล</h2>
                            <p className="text-xs text-krikkit-muted">เปิด/ปิดสิทธิ์โมดูล ตรวจสอบความปลอดภัยของ Schema และสิทธิ์ RPC ฝั่งฐานข้อมูล</p>
                        </div>
                        {data && !writable ? (
                            <aside className="rounded-xl border border-amber-300 bg-amber-50/90 p-3.5 text-xs text-amber-950" role="status">
                                <strong className="font-semibold">สถานะการเปิดรับข้อมูลธุรกิจ: ปิดกั้นชั่วคราว (Readiness Gate)</strong>
                                <p className="mt-0.5 text-amber-900">
                                    คุณสามารถเลือกโมดูล เตรียมฐานข้อมูล และตรวจ/Apply Schema ได้ตามปกติ แต่ปุ่ม <span className="font-semibold">เปิดใช้งาน</span> จะเปิดให้กดเมื่อระบบยืนยัน <code className="rounded bg-amber-100 px-1 py-0.5 font-mono text-[11px]">business_writes_ready = true</code> แล้ว
                                </p>
                            </aside>
                        ) : null}
                        {data?.modules.map((module) => (
                            <article key={module.key} className="rounded-xl border border-krikkit-line bg-krikkit-surface p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="font-semibold text-krikkit-fg">{titles[module.key] || module.title}</h3>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {schemaReady(module) && (
                                            <span className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${module.installation?.enabled ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}>
                                                {module.installation?.enabled ? 'เปิดรับข้อมูลแล้ว' : 'ปิดรับข้อมูลอยู่'}
                                            </span>
                                        )}
                                        <span className="rounded-full border border-krikkit-line px-2 py-0.5 text-xs">
                                            {module.installation ? statusText[module.installation.status] || module.installation.status : 'ยังไม่ได้เตรียม'}
                                        </span>
                                    </div>
                                </div>
                                {! module.entitled ? <p className="mt-2 text-xs text-krikkit-muted">แพ็กเกจยังไม่ได้เปิดสิทธิ์โมดูลนี้</p> : null}
                                <label className="mt-3 flex items-center gap-2 text-xs">
                                    <input
                                        type="checkbox"
                                        checked={module.selected}
                                        disabled={busy || (! module.entitled && ! module.selected)}
                                        onChange={(event) => act(() => selectModule(projectUuid, module.key, event.target.checked, data.revision))}
                                    />
                                    เลือกใช้ในโปรเจกต์นี้
                                </label>
                                {module.installation ? (
                                    <div className="mt-3 text-xs">
                                        <p className="text-krikkit-muted">Supabase: {module.installation.project_ref} · รุ่น {module.installation.revision}</p>
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            {['contact', 'news', 'catalog', 'orders', 'manual_payments'].includes(module.key) && (
                                                    <button
                                                        disabled={busy || ! module.selected || ! module.entitled}
                                                        className={`rounded-lg px-2.5 py-1 text-xs ${LAB_BTN_OUTLINE}`}
                                                        onClick={() =>
                                                            act(async () => {
                                                                const result = await proposeModuleSchema(
                                                                    projectUuid,
                                                                    module.installation.uuid,
                                                                    module.installation.revision
                                                                )
                                                                setProposal(result.proposal)
                                                            })
                                                        }
                                                    >
                                                        {module.installation.status === 'ready' ? 'ตรวจ schema อีกครั้ง' : 'ตรวจ schema ก่อนติดตั้ง'}
                                                    </button>
                                                )}
                                    {schemaReady(module) && (
                                                <button
                                                    disabled={busy || (! module.installation.enabled && (! data.business_writes_ready || ! module.selected || ! module.entitled))}
                                                    className={`rounded-lg px-2.5 py-1 text-xs ${LAB_BTN_OUTLINE}`}
                                                    onClick={() =>
                                                        act(() =>
                                                            setModuleState(
                                                                projectUuid,
                                                                module.installation.uuid,
                                                                module.installation.enabled ? 'disabled' : 'enabled',
                                                                module.installation.revision
                                                            )
                                                        )
                                                    }
                                                >
                                                    {module.installation.enabled ? 'ปิดรับข้อมูลใหม่' : 'เปิดใช้งาน'}
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ) : (
                                    <button
                                        disabled={busy || ! module.selected || ! module.entitled}
                                        className={`mt-3 rounded-lg px-3 py-1 text-xs ${LAB_BTN_PRIMARY}`}
                                        onClick={() => prepare(module)}
                                    >
                                        เตรียมฐานข้อมูล
                                    </button>
                                )}
                            </article>
                        ))}
                    </div>
                )}
            </div>
        </div>
        </section>
    )
}
