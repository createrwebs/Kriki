import { useEffect, useRef, useState } from "react";
import {
  createBlueprint,
  editBlueprint,
  isUuid,
  prepareSave,
  readDraftList,
  sameBlueprint,
  validateBlueprint,
  deskLinks,
} from "./blueprint.js";
import { builderRequest } from "./transport.js";
import { themeColours } from "./colors.js";
import { anchorFor, contactProblems, labelProblem, linkProblem } from "./links.js";
import { BlueprintPreview } from "./BlueprintPreview.jsx";
import { SitePage } from "./SitePage.jsx";

function Field({
  label,
  value,
  onChange,
  multiline = false,
  limit,
  disabled = false,
}) {
  const Tag = multiline ? "textarea" : "input";
  return (
    <label className="builder-field">
      <span>{label}</span>
      <Tag
        value={value}
        onChange={(e) => onChange(e.target.value)}
        disabled={disabled}
        rows={multiline ? 3 : undefined}
        aria-invalid={Array.from(value).length > limit || undefined}
      />
      <small className="builder-hint">
        {Array.from(value).length} / {limit} characters
      </small>
    </label>
  );
}

function fieldLabel(path, blueprint) {
  const labels = {
    blueprint: "Draft size",
    title: "Website title",
    summary: "Website brief",
    kind: "Website kind",
    template_id: "Template",
    schema_version: "Design version",
    start_mode: "Starting method",
    pages: "Page structure",
    "shared.brand": "Brand name",
    "shared.footer": "Footer text",
    "theme.palette": "Palette",
    "theme.font": "Typography",
    "theme.radius": "Corners",
    "theme.custom.accent": "Brand accent colour",
    "theme.custom.background": "Brand background colour",
    "theme.custom.text": "Brand text colour",
  };
  if (Object.hasOwn(labels, path)) return labels[path];
  const match = path.match(
    /^pages\.(\d+)(?:\.sections\.(\d+)(?:\.items\.(\d+))?)?(?:\.(\w+))?$/,
  );
  if (!match) return "Draft details";
  const [, p, s, i, key] = match;
  const page = blueprint?.pages[Number(p)];
  const location = [
    page?.title || `Page ${Number(p) + 1}`,
    s !== undefined ? `section ${Number(s) + 1}` : null,
    i !== undefined ? `item ${Number(i) + 1}` : null,
  ]
    .filter(Boolean)
    .join(", ");
  return `${location}: ${{ route: "page path", navigation: "navigation visibility", title: "title", heading: "heading", body: "description", variant: "layout", type: "section type", id: "identity", items: "items", sections: "sections" }[key] || "details"}`;
}

/** Picks where a section's button goes: a page, a section, a phone number, an email or an https page. */
function ActionEditor({ blueprint, section, onChange }) {
  const action = section.action ?? null;
  const href = action?.href ?? "";
  const kind = !action
    ? "none"
    : href.startsWith("tel:")
      ? "tel"
      : href.startsWith("mailto:")
        ? "mail"
        : href.startsWith("https://")
          ? "web"
          : `page:${href}`;
  const routes = blueprint.pages.map((p) => p.route);
  const pick = (value) => {
    if (value === "none") return onChange(null);
    const label = action?.label || "ดูเพิ่มเติม";
    const next = { tel: "tel:", mail: "mailto:", web: "https://" }[value] ?? value.slice(5);
    onChange({ label, href: next });
  };
  const detail = { tel: ["เบอร์โทร", "tel:"], mail: ["อีเมล", "mailto:"], web: ["ที่อยู่เว็บ เช่น LINE หรือ Facebook", ""] }[kind];
  const problem = action ? labelProblem(action.label) || linkProblem(action.href, routes) : null;
  return (
    <fieldset className="builder-field builder-action">
      <legend>ปุ่มของส่วนนี้</legend>
      <label className="builder-field">
        <span>ปุ่มพาไปที่</span>
        <select value={kind} onChange={(e) => pick(e.target.value)}>
          <option value="none">ไม่มีปุ่ม</option>
          {blueprint.pages.map((p) => (
            <optgroup key={p.id} label={`หน้า ${p.title}`}>
              <option value={`page:${p.route}`}>หน้า {p.title} ({p.route})</option>
              {p.sections.map((x) => (
                <option key={x.id} value={`page:${p.route}#${anchorFor(x.id)}`}>
                  {p.title} › {x.heading.replace(/\s*\[widget:[^\]]*\]/gi, "")}
                </option>
              ))}
            </optgroup>
          ))}
          <option value="tel">โทรหาร้าน</option>
          <option value="mail">ส่งอีเมล</option>
          <option value="web">LINE, Facebook หรือเว็บอื่น</option>
          {kind.startsWith("page:") && !routes.includes(href.split("#")[0]) ? (
            <option value={kind}>ลิงก์เดิม (หน้านี้ไม่มีแล้ว)</option>
          ) : null}
        </select>
      </label>
      {action ? (
        <Field
          label="ข้อความบนปุ่ม"
          value={action.label}
          onChange={(v) => onChange({ ...action, label: v })}
          limit={40}
        />
      ) : null}
      {detail ? (
        <label className="builder-field">
          <span>{detail[0]}</span>
          <input
            value={href.slice(detail[1].length)}
            placeholder={kind === "web" ? "https://line.me/R/ti/p/@yourshop" : kind === "tel" ? "0812345678" : "hello@yourshop.com"}
            onChange={(e) => onChange({ ...action, href: detail[1] + e.target.value.trim() })}
          />
        </label>
      ) : null}
      {problem ? <small className="builder-hint" role="alert">{problem}</small> : null}
    </fieldset>
  );
}

const CONTACT_FIELDS = [
  ["phone", "เบอร์โทร", "081-234-5678"],
  ["line", "LINE", "@yourshop หรือลิงก์ line.me"],
  ["facebook", "Facebook", "https://www.facebook.com/yourshop"],
  ["instagram", "Instagram", "https://www.instagram.com/yourshop"],
  ["email", "อีเมล", "hello@yourshop.com"],
  ["hours", "เวลาเปิด", "จันทร์ถึงเสาร์ 9:00 ถึง 18:00"],
];

/** Phone, LINE and other details shown in the site footer and as floating buttons. */
function ContactEditor({ contact, onChange }) {
  const problems = contactProblems(contact);
  return (
    <fieldset className="builder-field builder-action">
      <legend>ช่องทางติดต่อ</legend>
      {CONTACT_FIELDS.map(([key, label, placeholder]) => (
        <label key={key} className="builder-field">
          <span>{label}</span>
          <input
            value={contact[key] ?? ""}
            placeholder={placeholder}
            aria-invalid={problems[key] ? true : undefined}
            onChange={(e) => onChange({ [key]: e.target.value })}
          />
          {problems[key] ? <small className="builder-hint" role="alert">{problems[key]}</small> : null}
        </label>
      ))}
      <label className="builder-check">
        <input
          type="checkbox"
          checked={contact.float !== false}
          onChange={(e) => onChange({ float: e.target.checked ? null : false })}
        />{" "}
        แสดงปุ่ม LINE และโทรลอยที่มุมจอ
      </label>
      <small className="builder-hint">ใส่เฉพาะช่องที่มี ช่องที่เว้นว่างจะไม่แสดงบนเว็บ เว็บที่มีส่วนจองคิวจะแสดงเวลาเปิดจากหน้าตั้งค่าจองคิวแทนช่องเวลาเปิด</small>
    </fieldset>
  );
}

// Names for section layouts, shown where the owner picks one.
const VARIANT_LABELS = {
  split: "แบ่งครึ่ง",
  centered: "ข้อความกลางหน้า",
  image: "ภาพเต็มความกว้าง",
  banner: "แถบหัวหน้า",
  default: "มาตรฐาน",
  icons: "ไอคอน",
  photo: "การ์ดมีภาพ",
};

// A small picture of a template's first page, drawn by the same renderer as the site itself.
function TemplateThumb({ catalog, kind, template }) {
  const [blueprint] = useState(() => {
    try {
      return createBlueprint(catalog, { kind, templateId: template.id, title: template.label });
    } catch {
      return null;
    }
  });
  if (!blueprint) return null;
  return (
    <span className="builder-template-thumb" aria-hidden="true" inert="">
      <span className="builder-template-thumb-page">
        <SitePage blueprint={blueprint} catalog={catalog} page={blueprint.pages[0]} />
      </span>
    </span>
  );
}

export function BuilderApp({ bootstrap }) {
  const { catalog, storage_ready: storageReady } = bootstrap;
  // Fixed same-origin paths: response data and query parameters never choose a URL.
  const endpoint = "/lab/builder/drafts";
  const [blueprint, setBlueprint] = useState(null);
  const [draft, setDraft] = useState({ uuid: null, revision: null });
  const [saved, setSaved] = useState(null);
  const [history, setHistory] = useState([]);
  const [kind, setKind] = useState("business");
  const [templateId, setTemplateId] = useState("business-studio");
  const [title, setTitle] = useState("My new website");
  const [summary, setSummary] = useState("");
  const [pageId, setPageId] = useState(null);
  const [overview, setOverview] = useState(true);
  const [drafts, setDrafts] = useState([]);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);
  const [pendingCreate, setPendingCreate] = useState(null);
  const [notice, setNotice] = useState("");
  const [creatingProject, setCreatingProject] = useState(false);
  const [createdProject, setCreatedProject] = useState(null);
  const busyRef = useRef(false);
  const [aiPrompt, setAiPrompt] = useState("");
  const [aiScope, setAiScope] = useState("all");
  const [aiTargetSection, setAiTargetSection] = useState(null);
  const [aiLoading, setAiLoading] = useState(false);
  const [uploadingImage, setUploadingImage] = useState(false);
  const uploadTargetRef = useRef(null);
  const fileInputRef = useRef(null);
  const [projectsList, setProjectsList] = useState([]);
  const [loadingProjects, setLoadingProjects] = useState(false);
  // Keep this new entry state after the long-lived editor state so headless
  // regression fixtures that inspect the existing hook slots stay stable.
  const [startMode, setStartMode] = useState("template");
  const dirty = Boolean(
    blueprint &&
      (saved === null || !sameBlueprint(blueprint, JSON.parse(saved))),
  );
  const locked = busy || loading || Boolean(pendingCreate) || aiLoading || uploadingImage;
  const validation = blueprint ? validateBlueprint(blueprint, catalog) : {};
  const page =
    blueprint?.pages.find((p) => p.id === pageId) ?? blueprint?.pages[0];
  // The picker shows a kind's templates in the order the kind lists them, the styled ones first.
  const kindTemplateIds = catalog.kinds.find((k) => k.id === kind)?.template_ids ?? [];
  const compatible = catalog.templates
    .filter((t) => t.kinds.includes(kind))
    .sort((a, b) => kindTemplateIds.indexOf(a.id) - kindTemplateIds.indexOf(b.id));

  const refreshDrafts = async () => {
    if (!storageReady) return;
    const result = await builderRequest(endpoint);
    setDrafts(readDraftList(result, catalog));
  };
  const acceptDraft = (
    result,
    { loaded = true, uuid, revision, blueprint: submitted } = {},
  ) => {
    if (
      !result ||
      !isUuid(result.uuid) ||
      !Number.isInteger(result.revision) ||
      result.revision < 1 ||
      Object.keys(validateBlueprint(result.blueprint, catalog)).length
    )
      throw new Error(
        "The saved draft has an unsupported format. Your current edits are still here.",
      );
    if (
      (uuid !== undefined &&
        result.uuid.toLowerCase() !== uuid.toLowerCase()) ||
      (revision !== undefined && result.revision !== revision) ||
      (submitted !== undefined && !sameBlueprint(result.blueprint, submitted))
    )
      throw new Error(
        "The saved draft could not be confirmed for this request. Your edits are still here. The server may have a different saved revision.",
      );
    setBlueprint(result.blueprint);
    setDraft({ uuid: result.uuid, revision: result.revision });
    setSaved(JSON.stringify(result.blueprint));
    setPendingCreate(null);
    if (loaded) {
      setCreatedProject(null);
      setHistory([]);
      setPageId(result.blueprint.pages[0].id);
    }
    window.history.replaceState(null, "", `/lab/builder?draft=${result.uuid}`);
  };
  const loadDraft = async (uuid, initial = false) => {
    if (busyRef.current || !isUuid(uuid)) return;
    if (
      !initial &&
      dirty &&
      !window.confirm("Discard your unsaved edits and load this saved draft?")
    )
      return;
    busyRef.current = true;
    setLoading(true);
    setError(null);
    setNotice("");
    try {
      const result = await builderRequest(`${endpoint}/${uuid}`);
      acceptDraft(result?.draft, { uuid });
    } catch (e) {
      setError(e);
    } finally {
      busyRef.current = false;
      setLoading(false);
    }
  };
  useEffect(() => {
    let active = true;
    if (storageReady)
      builderRequest(endpoint)
        .then((result) => {
          const list = readDraftList(result, catalog);
          if (active) setDrafts(list);
        })
        .catch((e) => {
          if (active) setError(e);
        });
    const params = new URLSearchParams(window.location.search);
    const query = params.get("draft");
    const projectQuery = params.get("project");
    if (projectQuery && isUuid(projectQuery) && storageReady) {
      fetch(`/lab/builder/project-draft/${encodeURIComponent(projectQuery)}`, {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
      })
        .then((r) => r.json())
        .then((data) => {
          if (active && data?.draft_uuid) {
            loadDraft(data.draft_uuid, true);
            setCreatedProject({ uuid: projectQuery, revision: data.draft_revision });
          }
        })
        .catch(() => {});
    } else if (query && !isUuid(query))
      setError(
        new Error("The draft link is invalid. Choose a saved draft below."),
      );
    else if (query && storageReady) loadDraft(query, true);
    else if (!query && (params.get("from") === "studio" || params.get("template") || params.get("seed"))) {
      try {
        const seedParam = params.get("seed");
        const seedKey = seedParam
          ? `krikkit.studio.seed.${String(seedParam).toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "") || "default"}`
          : null;
        const raw =
          (seedKey && window.localStorage?.getItem(seedKey)) ||
          window.localStorage?.getItem("krikkit.builder.studio-handoff") ||
          window.sessionStorage?.getItem("krikkit.builder.studio-handoff");
        if (raw) {
          const parsed = JSON.parse(raw);
          const candidate = parsed?.blueprint;
          if (candidate && Array.isArray(candidate.pages) && candidate.pages.length > 0) {
            // Ensure section variants match catalog even if saved from an older localStorage entry
            const repaired = structuredClone(candidate);
            repaired.pages.forEach((p) => {
              if (!Array.isArray(p.sections)) return;
              p.sections.forEach((s) => {
                const st = catalog.section_types.find((t) => t.id === s.type);
                if (st && !st.variants.includes(s.variant)) {
                  s.variant = st.variants[0] || "default";
                }
              });
            });
            if (Object.keys(validateBlueprint(repaired, catalog)).length === 0) {
              setBlueprint(repaired);
              setPageId(repaired.pages[0].id);
              setKind(repaired.kind);
              setTemplateId(repaired.template_id);
              setTitle(repaired.title);
              setSummary(repaired.summary);
            }
          }
        }
      } catch {
        // Ignore invalid handoff state
      }
    }
    return () => {
      active = false;
    };
  }, []);
  useEffect(() => {
    if (!dirty) return;
    const guard = (e) => {
      e.preventDefault();
      e.returnValue = "";
    };
    window.addEventListener("beforeunload", guard);
    return () => window.removeEventListener("beforeunload", guard);
  }, [dirty]);

  const edit = (operation) => {
    if (locked || busyRef.current) return;
    try {
      const next = editBlueprint(blueprint, operation);
      setHistory((h) => [...h.slice(-39), blueprint]);
      setBlueprint(next);
      setError(null);
    } catch (e) {
      setError(e);
    }
  };
  const newDraft = () => {
    if (busyRef.current) return;
    if (
      dirty &&
      !window.confirm(
        "Discard your unsaved edits and start a new design draft?",
      )
    )
      return;
    setBlueprint(null);
    setCreatedProject(null);
    setDraft({ uuid: null, revision: null });
    setStartMode("template");
    setSaved(null);
    setHistory([]);
    setPendingCreate(null);
    setError(null);
    setNotice("");
    window.history.replaceState(null, "", "/lab/builder");
  };
  const start = () => {
    try {
      const next = createBlueprint(catalog, {
        kind,
        templateId,
        title,
        summary,
      });
      const errors = validateBlueprint(next, catalog);
      if (Object.keys(errors).length) {
        setError({ message: "Check the highlighted draft details.", errors });
        return;
      }
      setBlueprint(next);
      setPageId(next.pages[0].id);
      setSaved(null);
      setHistory([]);
      setError(null);
      setNotice("");
    } catch (e) {
      setError(e);
    }
  };
  const startAiPlan = async () => {
    if (busyRef.current || loading) return;
    const prompt = String(summary || "").trim();
    if (!prompt) {
      setError({ message: "กรุณาเขียน Brief ให้ AI วางแผนเว็บไซต์ก่อน" });
      return;
    }
    busyRef.current = true;
    setAiLoading(true);
    setError(null);
    setNotice("กำลังวางแผนโครงสร้างเว็บไซต์จาก Brief…");
    try {
      const result = await builderRequest("/lab/builder/ai-plan", {
        method: "POST",
        // The AI start shows no template choice, so the server picks the template that fits the brief.
        body: { prompt: prompt.slice(0, 2000), kind, template_id: startMode === "template" ? templateId : null, title },
      });
      if (!result?.blueprint || Object.keys(validateBlueprint(result.blueprint, catalog)).length) {
        throw new Error("แผนจาก AI มีรูปแบบไม่ตรงกับโครงสร้างที่รองรับ ข้อมูลเดิมของคุณยังคงอยู่ครบถ้วน");
      }
      setBlueprint(result.blueprint);
      setDraft({ uuid: null, revision: null });
      setSaved(null);
      setHistory([]);
      setPageId(result.blueprint.pages[0].id);
      setTitle(result.blueprint.title);
      setSummary(result.blueprint.summary);
      setKind(result.blueprint.kind);
      setTemplateId(result.blueprint.template_id);
      setNotice(`${result.message || "สร้างแผนเว็บไซต์แล้ว"} ตรวจหน้าและกด Save draft เมื่อพร้อม`);
    } catch (e) {
      setError(e);
      setNotice("");
    } finally {
      busyRef.current = false;
      setAiLoading(false);
    }
  };
  const save = async () => {
    if (
      busyRef.current ||
      !storageReady ||
      !blueprint ||
      Object.keys(validation).length
    )
      return;
    const snapshot = prepareSave(blueprint, draft, pendingCreate);
    busyRef.current = true;
    setBusy(true);
    setError(null);
    setNotice("");
    if (!draft.uuid) setPendingCreate(snapshot);
    try {
      const result = await builderRequest(
        draft.uuid ? `${endpoint}/${draft.uuid}` : endpoint,
        {
          method: draft.uuid ? "PUT" : "POST",
          body: draft.uuid
            ? {
                expected_revision: snapshot.revision,
                blueprint: snapshot.blueprint,
              }
            : { request_id: snapshot.requestId, blueprint: snapshot.blueprint },
        },
      );
      acceptDraft(result?.draft, {
        loaded: false,
        uuid: snapshot.uuid ?? undefined,
        revision: snapshot.uuid ? snapshot.revision + 1 : 1,
        blueprint: snapshot.blueprint,
      });
      refreshDrafts().catch(() =>
        setNotice(
          "Your draft was saved, but the saved draft list could not refresh. Reload this page to refresh the list.",
        ),
      );
    } catch (e) {
      // A validation/authorization rejection is definitive. Network/5xx and
      // unreadable successes remain uncertain and retain the creation key.
      if (!draft.uuid && e.status >= 400 && e.status < 500)
        setPendingCreate(null);
      setError(e);
    } finally {
      busyRef.current = false;
      setBusy(false);
    }
  };
  const undo = () => {
    if (locked || busyRef.current || !history.length) return;
    setBlueprint(history.at(-1));
    setHistory((h) => h.slice(0, -1));
    setError(null);
  };
  const createProject = async () => {
    if (busyRef.current || locked || dirty || !draft.uuid) return;
    const snapshot = { ...draft };
    busyRef.current = true;
    setBusy(true);
    setCreatingProject(true);
    setError(null);
    try {
      const result = await builderRequest(`${endpoint}/${snapshot.uuid}/project`, {
        method: "POST", body: { expected_revision: snapshot.revision },
      });
      if (!isUuid(result?.project?.uuid) || result?.source?.draft_uuid !== snapshot.uuid
        || result.source.draft_revision !== snapshot.revision) {
        throw new Error("The website project response could not be confirmed. Retry to recover the same project.");
      }
      setCreatedProject({ uuid: result.project.uuid, revision: snapshot.revision });
    } catch (e) {
      setError(e);
    } finally {
      busyRef.current = false;
      setBusy(false);
      setCreatingProject(false);
    }
  };
  const selectPage = (id) => {
    setPageId(id);
    setOverview(false);
  };
  const runAiEdit = async (customPrompt = null, customScope = null, customSectionId = null) => {
    if (busyRef.current || locked || !blueprint) return;
    const text = String(customPrompt ?? aiPrompt ?? blueprint.summary ?? "").trim();
    if (!text) {
      setError({ message: "กรุณาพิมพ์คำสั่ง Prompt หรือกรอก Website brief เพื่อให้ AI ช่วยแก้ไขหน้าเว็บ" });
      return;
    }
    const targetScope = customScope || aiScope || "all";
    const targetSecId = customSectionId ?? (targetScope === "section" ? aiTargetSection?.id : null);
    busyRef.current = true;
    setAiLoading(true);
    setError(null);
    setNotice("กำลังส่งคำสั่งให้ AI ปรับปรุงโครงสร้างและเนื้อหาหน้าเว็บ…");
    try {
      const result = await builderRequest("/lab/builder/ai-edit", {
        method: "POST",
        body: {
          prompt: text.slice(0, 2000),
          scope: targetScope,
          page_id: page?.id || blueprint.pages[0]?.id,
          section_id: targetSecId,
          blueprint,
        },
      });
      if (!result?.blueprint || Object.keys(validateBlueprint(result.blueprint, catalog)).length) {
        throw new Error("ผลลัพธ์จาก AI มีรูปแบบไม่ตรงกับโครงสร้างหน้าเว็บ ข้อมูลเดิมของคุณยังคงอยู่ครบถ้วน");
      }
      setHistory((h) => [...h.slice(-39), blueprint]);
      setBlueprint(result.blueprint);
      if (!result.blueprint.pages.some((p) => p.id === pageId)) {
        setPageId(result.blueprint.pages[0].id);
      }
      setNotice(result.message || "AI ปรับปรุงโครงสร้างและเนื้อหาตามคำสั่งเรียบร้อยแล้ว (กด Undo ได้หากต้องการย้อนกลับ)");
    } catch (e) {
      setError(e);
      setNotice("");
    } finally {
      busyRef.current = false;
      setAiLoading(false);
    }
  };
  const triggerImageUpload = (targetPageId, targetSectionId, currentBody = "", isHero = false) => {
    if (busyRef.current || locked) return;
    uploadTargetRef.current = {
      pageId: targetPageId || page?.id,
      sectionId: targetSectionId,
      currentBody: String(currentBody || ""),
      isHero: Boolean(isHero),
    };
    if (fileInputRef.current) {
      fileInputRef.current.value = "";
      fileInputRef.current.click();
    }
  };
  const handleFileInputChange = (e) => {
    const file = e.target?.files?.[0];
    const target = uploadTargetRef.current;
    if (!file || !target || !blueprint) return;
    if (file.size > 8 * 1024 * 1024) {
      setError({ message: "ขนาดไฟล์รูปภาพต้องไม่เกิน 8 MB" });
      return;
    }
    const reader = new FileReader();
    reader.onload = async () => {
      const dataUrl = String(reader.result || "");
      if (!dataUrl.startsWith("data:image/")) {
        setError({ message: "รองรับเฉพาะไฟล์รูปภาพ JPG, PNG, WEBP, GIF หรือ AVIF" });
        return;
      }
      busyRef.current = true;
      setUploadingImage(true);
      setError(null);
      setNotice("กำลังอัปโหลดรูปภาพ…");
      try {
        const res = await builderRequest("/lab/builder/upload-image", {
          method: "POST",
          body: { data_url: dataUrl, name: file.name },
        });
        if (!res?.url) throw new Error("ไม่สามารถอัปโหลดรูปภาพได้");
        const tagLabel = target.isHero ? "Hero Image" : "Section Image";
        const newTag = `[${tagLabel}: ${res.url}]`;
        const cleaned = target.currentBody
          .replace(/\[(?:Hero|Section)\s+Image:\s*[^\]]+\]/gi, "")
          .trim();
        const nextBody = (cleaned ? `${cleaned}\n${newTag}` : newTag).slice(0, 2000);
        const next = editBlueprint(blueprint, {
          type: "update-section",
          pageId: target.pageId,
          sectionId: target.sectionId,
          patch: { body: nextBody },
        });
        setHistory((h) => [...h.slice(-39), blueprint]);
        setBlueprint(next);
        setNotice("อัปโหลดและเปลี่ยนรูปภาพเรียบร้อยแล้ว! กด Save draft เพื่อบันทึก");
      } catch (err) {
        setError(err);
        setNotice("");
      } finally {
        busyRef.current = false;
        setUploadingImage(false);
      }
    };
    reader.readAsDataURL(file);
  };
  const handleAiSectionTrigger = (targetPageId, targetSectionId, sectionHeading) => {
    if (targetPageId) setPageId(targetPageId);
    setAiScope("section");
    setAiTargetSection({
      id: targetSectionId,
      sectionId: targetSectionId,
      pageId: targetPageId || page?.id,
      heading: sectionHeading || "ส่วนที่เลือก",
    });
    setNotice(`เลือกเป้าหมาย AI: แก้ไขเฉพาะส่วน "${sectionHeading || "ส่วนที่เลือก"}" — พิมพ์คำสั่งในแถบ ✨ AI บนส่วนนี้ หรือในกล่องด้านซ้ายได้เลย`);
  };
  const loadProjectsList = async () => {
    if (!storageReady) return;
    setLoadingProjects(true);
    try {
      const res = await builderRequest("/lab/builder/projects");
      if (Array.isArray(res?.projects)) {
        setProjectsList(res.projects);
      }
    } catch {
      // ignore
    } finally {
      setLoadingProjects(false);
    }
  };
  const deleteDraftById = async (targetUuid, draftTitle = "") => {
    if (!targetUuid || busyRef.current || locked) return;
    if (
      typeof window !== "undefined" &&
      window.confirm &&
      !window.confirm(`ยืนยันการลบแบบร่าง "${draftTitle || targetUuid}" ถาวรหรือไม่?`)
    ) {
      return;
    }
    busyRef.current = true;
    setBusy(true);
    setError(null);
    try {
      await builderRequest(`${endpoint}/${targetUuid}`, { method: "DELETE" });
      setDrafts((prev) => prev.filter((d) => d.uuid !== targetUuid));
      if (draft.uuid === targetUuid) {
        setBlueprint(null);
        setCreatedProject(null);
        setDraft({ uuid: null, revision: null });
    setStartMode("template");
        setSaved(null);
        setHistory([]);
        setPendingCreate(null);
        window.history.replaceState(null, "", "/lab/builder");
      }
      setNotice(`ลบแบบร่าง "${draftTitle || targetUuid}" เรียบร้อยแล้ว`);
    } catch (e) {
      setError(e);
    } finally {
      busyRef.current = false;
      setBusy(false);
    }
  };
  const deleteProjectById = async (targetProjectUuid, projectTitle = "") => {
    if (!targetProjectUuid || busyRef.current || locked) return;
    if (
      typeof window !== "undefined" &&
      window.confirm &&
      !window.confirm(`ยืนยันการลบโปรเจกต์ "${projectTitle || targetProjectUuid}" ถาวรหรือไม่? (คืนโควต้าโปรเจกต์ทันที)`)
    ) {
      return;
    }
    busyRef.current = true;
    setBusy(true);
    setError(null);
    try {
      await builderRequest(`/lab/builder/projects/${targetProjectUuid}`, { method: "DELETE" });
      setProjectsList((prev) => prev.filter((p) => p.uuid !== targetProjectUuid));
      if (createdProject?.uuid === targetProjectUuid) {
        setCreatedProject(null);
      }
      setNotice(`ลบโปรเจกต์ "${projectTitle || targetProjectUuid}" และคืนโควต้าเรียบร้อยแล้ว`);
    } catch (e) {
      setError(e);
    } finally {
      busyRef.current = false;
      setBusy(false);
    }
  };

  return (
    <div className="builder-app">
      <header className="builder-header">
        <a href="/lab" className="builder-brand">
          <img src="/brand/createai-logo.jpg" alt="CreateAI" width="199" height="66" /><span>Design workspace</span>
        </a>
        <div className="builder-header-actions">
          <span className="builder-save-state" role="status">
            {busy
              ? creatingProject ? "Creating website project…" : "Saving…"
              : loading
                ? "Loading…"
                : blueprint
                  ? dirty
                    ? "Unsaved changes"
                    : `Saved · revision ${draft.revision}`
                  : "New design draft"}
          </span>
          <a href="/lab">Back to Lab</a>
          {blueprint ? (
            <button
              type="button"
              className="builder-primary"
              onClick={save}
              disabled={
                busy ||
                loading ||
                !storageReady ||
                (!dirty && !pendingCreate) ||
                Boolean(Object.keys(validation).length)
              }
            >
              {pendingCreate && !busy
                ? "Retry save"
                : busy
                  ? "Saving…"
                  : "Save draft"}
            </button>
          ) : null}
        </div>
      </header>
      <div className="builder-shell">
        <div className="builder-intro">
          <div>
            <h1>
              {blueprint
                ? "Shape your website"
                : "Start with a clear direction"}
            </h1>
            <p>
              {blueprint
                ? "Edit the structure and see every page take shape."
                : "Choose a starting design, then make the pages and style your own."}
            </p>
          </div>
          {blueprint ? (
            <div className="builder-row-actions">
              <button
                type="button"
                className="builder-secondary"
                onClick={newDraft}
                disabled={busy || loading}
              >
                New draft
              </button>
              {draft.uuid ? (
                <button
                  type="button"
                  className="builder-danger"
                  onClick={() => deleteDraftById(draft.uuid, blueprint.title)}
                  disabled={busy || loading}
                >
                  🗑 ลบแบบร่างนี้ (Delete draft)
                </button>
              ) : null}
            </div>
          ) : null}
        </div>
        <p className="builder-disclosure">
          Save your design, then create a real React website project to build and
          preview in Lab. Creating a project uses your existing project quota.
          After creating the project, use the links that appear to set up bookings,
          products, news and form messages. Publishing is separate.
        </p>
        {blueprint ? (
          <div className="builder-row-actions" style={{ flexWrap: "wrap", gap: "8px" }}>
            <button type="button" className="builder-primary" onClick={createProject}
              disabled={locked || dirty || !draft.uuid || Boolean(Object.keys(validation).length)}>
              {creatingProject ? "Creating website project…" : "Create website project"}
            </button>
            {dirty || !draft.uuid ? <span className="builder-hint">Save your draft before creating its website project.</span> : null}
            {createdProject ? (
              <>
                <a href={`/lab/${createdProject.uuid}/workspace`}>Open website workspace · draft revision {createdProject.revision}</a>
                {deskLinks(blueprint, createdProject.uuid).map(([href, label]) => <a key={href} href={href}>{label}</a>)}
                <button
                  type="button"
                  className="builder-danger"
                  onClick={() => deleteProjectById(createdProject.uuid, blueprint.title)}
                  disabled={locked}
                >
                  🗑 ลบโปรเจกต์ที่สร้างนี้
                </button>
              </>
            ) : null}
          </div>
        ) : null}
        {storageReady ? (
          <details
            className="builder-group builder-project-drawer"
            onToggle={(e) => {
              if (e.currentTarget.open) loadProjectsList();
            }}
          >
            <summary>
              🗂 จัดการโปรเจกต์และแบบร่างที่ทำแล้ว (เปิดดู / ลบโปรเจกต์เพื่อคืนโควต้า / ลบแบบร่าง)
            </summary>
            <div className="builder-project-drawer-body">
              <div>
                <div className="builder-project-drawer-head">
                  <strong>โปรเจกต์เว็บไซต์ที่สร้างแล้ว (Created Projects)</strong>
                  <button type="button" className="builder-btn-sm" onClick={loadProjectsList} disabled={loadingProjects}>
                    {loadingProjects ? "กำลังโหลด…" : "↻ รีเฟรชรายการโปรเจกต์"}
                  </button>
                </div>
                {projectsList.length ? (
                  <div className="builder-project-list">
                    {projectsList.map((proj) => (
                      <div
                        key={proj.uuid}
                        className="builder-project-card"
                      >
                        <div>
                          <strong>{proj.title}</strong>
                          <small className="builder-hint">{proj.project_type} · {proj.uuid.slice(0, 8)}</small>
                        </div>
                        <div className="builder-row-actions">
                          <a href={proj.workspace_url} className="builder-btn-sm">เปิด Workspace</a>
                          <button
                            type="button"
                            className="builder-danger builder-btn-sm"
                            onClick={() => deleteProjectById(proj.uuid, proj.title)}
                            disabled={locked}
                          >
                            🗑 ลบโปรเจกต์
                          </button>
                        </div>
                      </div>
                    ))}
                  </div>
                ) : (
                  <p className="builder-hint">
                    {loadingProjects ? "กำลังโหลดโปรเจกต์…" : "ยังไม่มีโปรเจกต์ที่สร้างไว้ หรือกดปุ่ม ↻ รีเฟรชรายการโปรเจกต์"}
                  </p>
                )}
              </div>
              {drafts.length ? (
                <div>
                  <strong className="builder-subheading">
                    แบบร่างที่บันทึกไว้ (Saved Drafts · {drafts.length})
                  </strong>
                  <div className="builder-project-list">
                    {drafts.map((d) => (
                      <div
                        key={d.uuid}
                        className="builder-draft-card"
                      >
                        <div>
                          <strong>{d.title}</strong>
                          <small className="builder-hint">{d.kind} · revision {d.revision}</small>
                        </div>
                        <div className="builder-row-actions">
                          <button
                            type="button"
                            className="builder-btn-sm"
                            onClick={() => loadDraft(d.uuid)}
                            disabled={loading}
                          >
                            เปิดแก้ไข
                          </button>
                          <button
                            type="button"
                            className="builder-danger builder-btn-sm"
                            onClick={() => deleteDraftById(d.uuid, d.title)}
                            disabled={locked}
                          >
                            🗑 ลบแบบร่าง
                          </button>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              ) : null}
            </div>
          </details>
        ) : null}
        {!storageReady ? (
          <div className="builder-alert" role="status">
            Saving is not available yet. You can explore templates and edit a
            design in this session.
          </div>
        ) : null}
        {notice ? (
          <div className="builder-alert" role="status">
            {notice}
          </div>
        ) : null}
        {error ? (
          <div className="builder-alert builder-error" role="alert">
            <strong>
              {error.status === 409
                ? "This draft has changed on the server."
                : error.status === 419
                  ? "Your session has expired."
                  : error.status === 429
                    ? "Too many requests."
                    : error.status === 503
                      ? "Draft storage is unavailable."
                      : "Your draft needs attention."}
            </strong>
            <p>{error.message}</p>
            {error.status === 409 && draft.uuid ? (
              <button
                type="button"
                onClick={() => loadDraft(draft.uuid)}
                disabled={busy || loading}
              >
                Reload saved draft (discards local edits)
              </button>
            ) : null}
            {error.errors && Object.keys(error.errors).length ? (
              <ul>
                {Object.entries(error.errors).map(([path, messages]) => (
                  <li key={path}>
                    {fieldLabel(path.replace(/^blueprint\./, ""), blueprint)}:{" "}
                    {Array.isArray(messages) ? messages.join(" ") : messages}
                  </li>
                ))}
              </ul>
            ) : null}
          </div>
        ) : null}
        {pendingCreate && !busy ? (
          <div className="builder-alert" role="status">
            The first save may have reached the server. Your exact design is
            held for a safe retry. Choose “Retry save” to recover it, or “New
            draft” to discard this local design.
          </div>
        ) : null}
        {!blueprint ? (
          <div className="builder-start">
            <main>
              <section className="builder-start-section">
                <h2>1. What kind of website?</h2>
                <div className="builder-kind-grid">
                  {catalog.kinds.map((k) => (
                    <button
                      type="button"
                      key={k.id}
                      className={
                        kind === k.id
                          ? "builder-choice selected"
                          : "builder-choice"
                      }
                      aria-pressed={kind === k.id}
                      onClick={() => {
                        setKind(k.id);
                        setTemplateId(k.template_ids[0]);
                      }}
                    >
                      <strong>{k.label}</strong>
                      <span>{k.description}</span>
                    </button>
                  ))}
                </div>
              </section>
              <section className="builder-start-section">
                <h2>2. Choose how to start</h2>
                <div className="builder-methods">
                  <button
                    type="button"
                    className={startMode === "template" ? "builder-choice selected" : "builder-choice"}
                    aria-pressed={startMode === "template"}
                    onClick={() => setStartMode("template")}
                  >
                    <strong>Template</strong>
                    <span>
                      Original designs with editable pages, sections and themes.
                    </span>
                  </button>
                  <button
                    type="button"
                    className={startMode === "ai" ? "builder-choice selected" : "builder-choice"}
                    aria-pressed={startMode === "ai"}
                    onClick={() => setStartMode("ai")}
                  >
                    <strong>AI site builder</strong>
                    <span>
                      เขียน Brief แล้วให้ตัวช่วยเสนอหน้า ส่วน และ widget ที่ตรวจแก้ได้ก่อนบันทึก
                    </span>
                  </button>
                </div>
                {startMode === "template" ? <div className="builder-template-grid">
                  {compatible.map((t) => (
                    <button
                      type="button"
                      key={t.id}
                      className={
                        templateId === t.id
                          ? "builder-template selected"
                          : "builder-template"
                      }
                      aria-pressed={templateId === t.id}
                      onClick={() => setTemplateId(t.id)}
                    >
                      {t.theme?.style ? (
                        <TemplateThumb key={`${kind}-${t.id}`} catalog={catalog} kind={kind} template={t} />
                      ) : (
                        <span className="builder-template-map" aria-hidden="true">
                          {t.pages.slice(0, 3).map((p, i) => (
                            <span key={p.route}>
                              <i />
                              <i />
                              <i style={{ width: `${65 - i * 12}%` }} />
                            </span>
                          ))}
                        </span>
                      )}
                      <strong>{t.label}</strong>
                      <span>{t.description}</span>
                      <small>
                        {t.pages.length} pages · Editable design demo
                      </small>
                    </button>
                  ))}
                </div> : (
                  <div className="builder-ai-start" role="status">
                    <strong>AI plan เป็นข้อเสนอที่ตรวจได้</strong>
                    <p>ระบบจะสร้างแบบร่างจาก Brief โดยใช้เฉพาะ section และ widget ที่รองรับ จะยังไม่สร้างโปรเจกต์ ไม่เผยแพร่ และไม่แก้ข้อมูลธุรกิจ</p>
                  </div>
                )}
              </section>
              <section className="builder-start-section">
                <h2>3. Give your design a name</h2>
                <Field
                  label="Website title"
                  value={title}
                  onChange={setTitle}
                  limit={120}
                />
                <Field
                  label={startMode === "ai" ? "Website brief สำหรับ AI planner" : "Your website brief (optional)"}
                  value={summary}
                  onChange={setSummary}
                  multiline
                  limit={2000}
                />
                <button
                  type="button"
                  className="builder-primary"
                  onClick={startMode === "ai" ? startAiPlan : start}
                  disabled={loading || aiLoading}
                >
                  {startMode === "ai" ? (aiLoading ? "กำลังวางแผน…" : "✨ สร้างแผนด้วย AI") : "Open design workspace"}
                </button>
              </section>
            </main>
            <aside className="builder-resume">
              <h2>Your saved drafts</h2>
              <p>Resume one of your latest 20 designs.</p>
              {drafts.length ? (
                drafts.map((d) => (
                  <div key={d.uuid} className="builder-resume-row">
                    <button
                      type="button"
                      onClick={() => loadDraft(d.uuid)}
                      disabled={loading}
                    >
                      <strong>{d.title}</strong>
                      <span>
                        {d.kind} · revision {d.revision}
                      </span>
                    </button>
                    <button
                      type="button"
                      className="builder-danger"
                      onClick={() => deleteDraftById(d.uuid, d.title)}
                      disabled={loading || busy}
                      title="ลบแบบร่างนี้"
                    >
                      🗑
                    </button>
                  </div>
                ))
              ) : (
                <p>
                  {loading
                    ? "Loading drafts…"
                    : storageReady
                      ? "No saved drafts yet. Your first design starts here."
                      : "Saved drafts will appear when storage is ready."}
                </p>
              )}
            </aside>
          </div>
        ) : (
          <div className="builder-workspace">
            <aside className="builder-editor">
              <div className="builder-editor-top">
                <h2>Design details</h2>
                <button
                  type="button"
                  onClick={undo}
                  disabled={locked || !history.length}
                >
                  Undo
                </button>
              </div>
              <p className="builder-hint">
                Undo applies to edits in this session.
              </p>
              <fieldset disabled={locked}>
                <Field
                  label="Website title"
                  value={blueprint.title}
                  onChange={(value) =>
                    edit({ type: "update-details", patch: { title: value } })
                  }
                  limit={120}
                />
                <Field
                  label="Website brief"
                  value={blueprint.summary}
                  onChange={(value) =>
                    edit({ type: "update-details", patch: { summary: value } })
                  }
                  multiline
                  limit={2000}
                />
                <input
                  ref={fileInputRef}
                  type="file"
                  accept="image/jpeg,image/png,image/webp,image/gif,image/avif"
                  style={{ display: "none" }}
                  onChange={handleFileInputChange}
                />
                <div className="builder-ai-panel">
                  <div className="builder-ai-panel-head">
                    <strong>
                      ✨ สั่ง AI ช่วยออกแบบและแก้ไขหน้าเว็บ
                    </strong>
                    {aiLoading ? (
                      <small className="builder-ai-status">กำลังประมวลผล AI…</small>
                    ) : null}
                  </div>
                  <p className="builder-hint">
                    พิมพ์คำสั่งให้ AI แก้ไขเนื้อหา เพิ่มหน้า เพิ่มฟอร์ม/สินค้า/ข่าวสาร หรือเปลี่ยนโทนสีได้ทันที (กด Undo ย้อนกลับได้)
                  </p>
                  <label className="builder-field">
                    <span>ขอบเขตที่ต้องการให้ AI แก้ไข</span>
                    <select
                      value={aiScope}
                      onChange={(e) => {
                        setAiScope(e.target.value);
                        if (e.target.value !== "section") setAiTargetSection(null);
                      }}
                    >
                      <option value="all">แก้ทั้งเว็บไซต์ (ทุกหน้า & ธีมสี)</option>
                      <option value="page">แก้เฉพาะหน้าปัจจุบัน ({page.title})</option>
                      {aiTargetSection ? (
                        <option value="section">แก้เฉพาะส่วน: {aiTargetSection.heading}</option>
                      ) : null}
                    </select>
                  </label>
                  <label className="builder-field">
                    <span>คำสั่ง Prompt สำหรับ AI</span>
                    <textarea
                      rows={3}
                      value={aiPrompt}
                      onChange={(e) => setAiPrompt(e.target.value)}
                      placeholder="เช่น เปลี่ยนเป็นเว็บคลินิกทันตกรรม โทนสีเขียวมิ้นต์ เพิ่มฟอร์มจองคิวที่มีช่องเลือกวันที่และแนบสลิป..."
                    />
                  </label>
                  <div className="builder-row-actions">
                    <button
                      type="button"
                      className="builder-primary"
                      disabled={locked}
                      onClick={() => runAiEdit(aiPrompt || blueprint.summary, aiScope)}
                    >
                      {aiLoading ? "✨ AI กำลังแก้ไขหน้าเว็บ…" : "✨ สั่ง AI แก้ไขตาม Prompt"}
                    </button>
                    {blueprint.summary ? (
                      <button
                        type="button"
                        disabled={locked}
                        onClick={() => {
                          setAiPrompt(blueprint.summary);
                          runAiEdit(blueprint.summary, "all");
                        }}
                      >
                        ใช้ Website Brief สั่ง AI
                      </button>
                    ) : null}
                  </div>
                  <div className="builder-row-actions">
                    {[
                      ["✨ เขียนเนื้อหาใหม่ตาม Brief", blueprint.summary || `ปรับปรุงเนื้อหาทุกหน้าของ ${blueprint.shared.brand} ให้เป็นมืออาชีพและน่าเชื่อถือ`, "all"],
                      ["📝 ให้ AI เพิ่มฟอร์มจองคิว/ติดต่อ", `เพิ่มแบบฟอร์มจองคิวและติดต่อเราในหน้า ${page.title} โดยมีช่อง ชื่อ เบอร์โทร อีเมล วันที่นัดหมาย เลือกบริการ และแนบไฟล์สลิป`, "page"],
                      ["🛒 ให้ AI เพิ่มสินค้า & ตะกร้า", `เพิ่มรายการสินค้าและแพ็กเกจราคาพร้อมปุ่มตะกร้าสั่งซื้อและชำระเงิน PromptPay ในหน้า ${page.title}`, "page"],
                      ["📰 ให้ AI เขียนข่าวสาร 3 เรื่อง", `เพิ่มส่วนข่าวสารและบทความประชาสัมพันธ์ 3 เรื่องในหน้า ${page.title}`, "page"],
                    ].map(([label, presetPrompt, presetScope]) => (
                      <button
                        key={label}
                        type="button"
                        className="builder-preset-chip"
                        disabled={locked}
                        onClick={() => {
                          setAiPrompt(presetPrompt);
                          setAiScope(presetScope);
                          runAiEdit(presetPrompt, presetScope);
                        }}
                      >
                        {label}
                      </button>
                    ))}
                  </div>
                </div>
                <details className="builder-group" open>
                  <summary>Theme & shared content</summary>
                  <div className="builder-theme-grid">
                    {[
                      ...(catalog.styles ? [["style", "Style", catalog.styles]] : []),
                      ["palette", "Palette", catalog.palettes],
                      ["font", "Typography", catalog.fonts],
                      ["radius", "Corners", catalog.radii],
                    ].map(([key, label, values]) => (
                      <label className="builder-field" key={key}>
                        <span>{label}</span>
                        <select
                          value={blueprint.theme[key] ?? (key === "style" ? "classic" : "")}
                          onChange={(e) =>
                            edit({
                              type: "update-theme",
                              // Picking a ready-made palette switches brand colours off so the choice shows.
                              patch: key === "palette" && blueprint.theme.custom
                                ? { palette: e.target.value, custom: null }
                                : { [key]: e.target.value },
                            })
                          }
                        >
                          {Object.keys(values).map((value) => (
                            <option key={value} value={value}>
                              {typeof values[value] === "object"
                                ? values[value].label
                                : value}
                            </option>
                          ))}
                        </select>
                      </label>
                    ))}
                  </div>
                  <div className="builder-brand-colours">
                    <label className="builder-check">
                      <input
                        type="checkbox"
                        checked={Boolean(blueprint.theme.custom)}
                        onChange={(e) => {
                          const current = themeColours(blueprint.theme, catalog.palettes);
                          edit({
                            type: "update-theme",
                            patch: {
                              custom: e.target.checked
                                ? { accent: current.accent, background: current.background, text: current.text }
                                : null,
                            },
                          });
                        }}
                      />
                      <span>ใช้สีแบรนด์ของฉันเอง</span>
                    </label>
                    {blueprint.theme.custom ? (
                      <div className="builder-theme-grid">
                        {[
                          ["accent", "สีหลัก (ปุ่มและลิงก์)"],
                          ["background", "สีพื้นหลัง"],
                          ["text", "สีตัวหนังสือ"],
                        ].map(([key, label]) => {
                          const custom = blueprint.theme.custom;
                          const set = (value) =>
                            edit({ type: "update-theme", patch: { custom: { ...custom, [key]: value } } });
                          const problem = validation[`theme.custom.${key}`];
                          return (
                            <label className="builder-field" key={key}>
                              <span>{label}</span>
                              <span className="builder-colour-row">
                                <input
                                  type="color"
                                  aria-label={label}
                                  value={/^#[0-9a-f]{6}$/i.test(custom[key] || "") ? custom[key] : "#000000"}
                                  onChange={(e) => set(e.target.value)}
                                />
                                <input
                                  type="text"
                                  value={custom[key] || ""}
                                  maxLength={7}
                                  spellCheck={false}
                                  onChange={(e) => set(e.target.value.trim())}
                                />
                              </span>
                              {problem ? <small className="builder-colour-problem" role="alert">{problem}</small> : null}
                            </label>
                          );
                        })}
                      </div>
                    ) : null}
                  </div>
                  <Field
                    label="Brand name"
                    value={blueprint.shared.brand}
                    onChange={(v) =>
                      edit({ type: "update-shared", patch: { brand: v } })
                    }
                    limit={80}
                  />
                  <Field
                    label="Footer text"
                    value={blueprint.shared.footer}
                    onChange={(v) =>
                      edit({ type: "update-shared", patch: { footer: v } })
                    }
                    limit={240}
                  />
                  <ContactEditor
                    contact={blueprint.shared.contact ?? {}}
                    onChange={(patch) => edit({ type: "update-contact", patch })}
                  />
                </details>
                <div className="builder-group">
                  <div className="builder-editor-top">
                    <h3>
                      Pages <span>{blueprint.pages.length}/5</span>
                    </h3>
                    <button
                      type="button"
                      disabled={blueprint.pages.length >= 5}
                      onClick={() => edit({ type: "add-page" })}
                    >
                      Add page
                    </button>
                  </div>
                  <div className="builder-page-tabs">
                    {blueprint.pages.map((p) => (
                      <button
                        type="button"
                        key={p.id}
                        aria-pressed={p.id === page.id}
                        onClick={() => setPageId(p.id)}
                      >
                        {p.title || "Untitled page"}
                      </button>
                    ))}
                  </div>
                  <Field
                    label="Page title"
                    value={page.title}
                    onChange={(v) =>
                      edit({
                        type: "update-page",
                        pageId: page.id,
                        patch: { title: v },
                      })
                    }
                    limit={80}
                  />
                  <Field
                    label="Page path"
                    value={page.route}
                    onChange={(v) =>
                      edit({
                        type: "update-page",
                        pageId: page.id,
                        patch: { route: v },
                      })
                    }
                    disabled={page.id === blueprint.pages[0].id}
                    limit={160}
                  />
                  <p className="builder-hint">
                    Changing the title or path updates the preview navigation.
                    Paths must be unique and lowercase.
                  </p>
                  <Field
                    label="คำอธิบายหน้า (แสดงใน Google และตอนแชร์ลิงก์)"
                    value={page.description ?? ""}
                    onChange={(v) =>
                      edit({
                        type: "update-page",
                        pageId: page.id,
                        patch: { description: v },
                      })
                    }
                    multiline
                    limit={160}
                  />
                  <p className="builder-hint">เว้นว่างไว้ได้ ระบบจะใช้ข้อความแรกของหน้านี้แทน</p>
                  <label className="builder-check">
                    <input
                      type="checkbox"
                      checked={page.navigation}
                      onChange={(e) =>
                        edit({
                          type: "update-page",
                          pageId: page.id,
                          patch: { navigation: e.target.checked },
                        })
                      }
                    />
                    Show in navigation
                  </label>
                  {page.id !== blueprint.pages[0].id ? (
                    <div className="builder-row-actions">
                      <button
                        type="button"
                        onClick={() =>
                          edit({
                            type: "move-page",
                            pageId: page.id,
                            to: blueprint.pages.indexOf(page) - 1,
                          })
                        }
                        disabled={blueprint.pages.indexOf(page) <= 1}
                      >
                        Move up
                      </button>
                      <button
                        type="button"
                        onClick={() =>
                          edit({
                            type: "move-page",
                            pageId: page.id,
                            to: blueprint.pages.indexOf(page) + 1,
                          })
                        }
                        disabled={
                          blueprint.pages.indexOf(page) ===
                          blueprint.pages.length - 1
                        }
                      >
                        Move down
                      </button>
                      <button
                        type="button"
                        className="builder-danger"
                        onClick={() =>
                          edit({ type: "remove-page", pageId: page.id })
                        }
                      >
                        Remove page
                      </button>
                    </div>
                  ) : null}
                </div>
                <div className="builder-group">
                  <h3>
                    Sections & Widgets ({page.title}) <span>{page.sections.length}/12</span>
                  </h3>
                  <div className="builder-widget-bar">
                    <strong>
                      + เพิ่ม Widget ลงในหน้า "{page.title}"
                    </strong>
                    <p className="builder-hint">
                      เลือกหน้าจากแท็บ Pages ด้านบน แล้วกดปุ่มเพื่อเพิ่มแบบฟอร์ม (กำหนด field ได้), ส่วนจองคิว, ข่าวสาร, สินค้า/ตะกร้า หรือคำถามพบบ่อยลงในหน้านั้นทันที
                    </p>
                    <div className="builder-row-actions">
                      <button
                        type="button"
                        disabled={page.sections.length >= 12}
                        onClick={() =>
                          edit({
                            type: "add-widget",
                            pageId: page.id,
                            sectionType: "cta",
                            variant: "default",
                            heading: "แบบฟอร์มติดต่อและลงทะเบียน [widget:form]",
                            body: "กรอกข้อมูลด้านล่างเพื่อติดต่อสอบถาม สั่งซื้อ หรือจองคิวบริการ (สามารถเพิ่ม/ลบ/แก้ไข Field ได้ด้านล่าง)",
                            items: [
                              { title: "ชื่อ - นามสกุล", body: "[type:text] กรอกชื่อและนามสกุลของคุณ" },
                              { title: "เบอร์โทรศัพท์", body: "[type:tel] 08X-XXX-XXXX" },
                              { title: "อีเมลติดต่อ", body: "[type:email] name@example.com" },
                              { title: "หัวข้อที่ต้องการติดต่อ", body: "[type:select] ตัวเลือก: สอบถามบริการ, สั่งซื้อสินค้า, แจ้งชำระเงิน, อื่นๆ" },
                              { title: "รายละเอียดเพิ่มเติม", body: "[type:textarea] ระบุข้อความหรือรายละเอียดที่ต้องการแจ้ง" },
                            ],
                          })
                        }
                      >
                        + แบบฟอร์ม (กำหนด Field ได้)
                      </button>
                      <button
                        type="button"
                        disabled={page.sections.length >= 12}
                        onClick={() =>
                          edit({
                            type: "add-widget",
                            pageId: page.id,
                            sectionType: "booking",
                            variant: "default",
                            heading: "จองคิวออนไลน์",
                            body: "เลือกบริการ วัน และเวลาที่สะดวก",
                            items: [],
                          })
                        }
                      >
                        + จองคิว (เลือกวันและเวลาว่าง)
                      </button>
                      <button
                        type="button"
                        disabled={page.sections.length >= 12}
                        onClick={() =>
                          edit({
                            type: "add-widget",
                            pageId: page.id,
                            sectionType: "news",
                            variant: "default",
                            heading: "ข่าวและบทความ",
                            body: "อัปเดตข่าวประชาสัมพันธ์ บทความสาระน่ารู้ และกิจกรรมใหม่ของธุรกิจ",
                            items: [],
                          })
                        }
                      >
                        + ข่าวสาร / บทความ
                      </button>
                      <button
                        type="button"
                        disabled={page.sections.length >= 12}
                        onClick={() =>
                          edit({
                            type: "add-widget",
                            pageId: page.id,
                            sectionType: "products",
                            variant: "default",
                            heading: "สินค้าของเรา",
                            body: "เลือกสินค้า ใส่ตะกร้า แล้วสั่งซื้อได้เลย",
                            items: [],
                          })
                        }
                      >
                        + สินค้าและตะกร้า (ขายได้จริง)
                      </button>
                      <button
                        type="button"
                        disabled={page.sections.length >= 12}
                        onClick={() =>
                          edit({
                            type: "add-widget",
                            pageId: page.id,
                            sectionType: "faq",
                            variant: "default",
                            heading: "คำถามที่พบบ่อย (FAQ)",
                            body: "รวบรวมคำตอบสำหรับข้อสงสัยในการสั่งซื้อและการให้บริการ",
                            items: [
                              { title: "สามารถชำระเงินผ่านช่องทางใดได้บ้าง?", body: "รองรับการสแกน QR PromptPay โอนผ่านธนาคาร และแนบสลิปยืนยันในหน้าเว็บ" },
                              { title: "ใช้เวลาจัดส่งหรือดำเนินการกี่วัน?", body: "จัดส่งภายใน 1–2 วันทำการหลังยืนยันการชำระเงิน" },
                            ],
                          })
                        }
                      >
                        + คำถามพบบ่อย (FAQ)
                      </button>
                    </div>
                  </div>
                  {page.sections.map((s, index) => {
                    const isFormSection = /\[widget:form\]|แบบฟอร์ม/i.test(`${s.heading} ${s.body}`);
                    return (
                    <details key={s.id} className="builder-section" open={index === page.sections.length - 1 && isFormSection}>
                      <summary>
                        {index + 1}. {s.heading || "Untitled section"}{" "}
                        <small>{isFormSection ? "form-widget" : s.type}</small>
                      </summary>
                      <label className="builder-field">
                        <span>Layout</span>
                        <select
                          value={s.variant}
                          onChange={(e) =>
                            edit({
                              type: "update-section",
                              pageId: page.id,
                              sectionId: s.id,
                              patch: { variant: e.target.value },
                            })
                          }
                        >
                          {catalog.section_types
                            .find((t) => t.id === s.type)
                            .variants.map((v) => (
                              <option key={v} value={v}>
                                {VARIANT_LABELS[v] ?? v}
                              </option>
                            ))}
                        </select>
                      </label>
                      <Field
                        label="Heading"
                        value={s.heading}
                        onChange={(v) =>
                          edit({
                            type: "update-section",
                            pageId: page.id,
                            sectionId: s.id,
                            patch: { heading: v },
                          })
                        }
                        limit={120}
                      />
                      <Field
                        label="Body"
                        value={s.body}
                        onChange={(v) =>
                          edit({
                            type: "update-section",
                            pageId: page.id,
                            sectionId: s.id,
                            patch: { body: v },
                          })
                        }
                        multiline
                        limit={2000}
                      />
                      {!["booking", "products"].includes(s.type) && !/\[widget:form\]/i.test(s.heading) ? (
                        <ActionEditor
                          blueprint={blueprint}
                          section={s}
                          onChange={(action) =>
                            edit({ type: "set-section-action", pageId: page.id, sectionId: s.id, action })
                          }
                        />
                      ) : null}
                      <div className="builder-row-actions" style={{ marginBottom: "10px", flexWrap: "wrap", gap: "6px" }}>
                        <button
                          type="button"
                          onClick={() => triggerImageUpload(page.id, s.id, s.body, s.type === "hero")}
                        >
                          📷 {/\[(?:Hero|Section)\s+Image:/i.test(s.body) ? "เปลี่ยนรูปภาพ (อัปโหลดจากเครื่อง)" : "อัปโหลดรูปภาพลงส่วนนี้"}
                        </button>
                        {/\[(?:Hero|Section)\s+Image:/i.test(s.body) ? (
                          <button
                            type="button"
                            onClick={() =>
                              edit({
                                type: "update-section",
                                pageId: page.id,
                                sectionId: s.id,
                                patch: {
                                  body: s.body.replace(/\[(?:Hero|Section)\s+Image:\s*[^\]]+\]/gi, "").trim(),
                                },
                              })
                            }
                          >
                            ลบรูปภาพส่วนนี้
                          </button>
                        ) : null}
                        <button
                          type="button"
                          onClick={() => handleAiSectionTrigger(page.id, s.id, s.heading)}
                        >
                          ✨ สั่ง AI แก้ส่วนนี้
                        </button>
                      </div>
                      {s.items.map((item, i) => (
                        <div className="builder-item" key={item.id}>
                          <Field
                            label={isFormSection ? `Field ${i + 1} label (ชื่อช่องข้อมูล)` : `Item ${i + 1} title`}
                            value={item.title}
                            onChange={(v) =>
                              edit({
                                type: "update-section",
                                pageId: page.id,
                                sectionId: s.id,
                                patch: {
                                  items: s.items.map((it) =>
                                    it.id === item.id
                                      ? { ...it, title: v }
                                      : it,
                                  ),
                                },
                              })
                            }
                            limit={120}
                          />
                          {isFormSection ? (
                            <label className="builder-field">
                              <span>ประเภท Field (Field Type)</span>
                              <select
                                value={
                                  /\[type:textarea\]/i.test(item.body)
                                    ? "textarea"
                                    : /\[type:select\]/i.test(item.body)
                                      ? "select"
                                      : /\[type:email\]/i.test(item.body)
                                        ? "email"
                                        : /\[type:tel\]/i.test(item.body)
                                          ? "tel"
                                          : /\[type:date\]/i.test(item.body)
                                            ? "date"
                                            : /\[type:file\]/i.test(item.body)
                                              ? "file"
                                              : "text"
                                }
                                onChange={(e) => {
                                  const nextType = e.target.value;
                                  const stripped = String(item.body || "").replace(/\[type:[^\]]+\]\s*/gi, "");
                                  const defaultHint =
                                    nextType === "select" && !/ตัวเลือก:|options:/i.test(stripped)
                                      ? `ตัวเลือก: ตัวเลือก 1, ตัวเลือก 2, ตัวเลือก 3`
                                      : stripped;
                                  edit({
                                    type: "update-section",
                                    pageId: page.id,
                                    sectionId: s.id,
                                    patch: {
                                      items: s.items.map((it) =>
                                        it.id === item.id
                                          ? { ...it, body: `[type:${nextType}] ${defaultHint}`.slice(0, 500) }
                                          : it,
                                      ),
                                    },
                                  });
                                }}
                              >
                                <option value="text">ข้อความสั้น (Text Input)</option>
                                <option value="tel">เบอร์โทรศัพท์ (Phone)</option>
                                <option value="email">อีเมล (Email)</option>
                                <option value="select">ตัวเลือกดรอปดาวน์ (Select Dropdown)</option>
                                <option value="date">วันที่ / นัดหมาย (Date Picker)</option>
                                <option value="file">อัปโหลดไฟล์ / แนบสลิป (File Upload)</option>
                                <option value="textarea">ข้อความหลายบรรทัด (Textarea)</option>
                              </select>
                            </label>
                          ) : null}
                          <Field
                            label={isFormSection ? "Placeholder / ตัวเลือก (คั่นด้วยลูกน้ำ ,)" : "Item description"}
                            value={item.body}
                            onChange={(v) =>
                              edit({
                                type: "update-section",
                                pageId: page.id,
                                sectionId: s.id,
                                patch: {
                                  items: s.items.map((it) =>
                                    it.id === item.id ? { ...it, body: v } : it,
                                  ),
                                },
                              })
                            }
                            multiline
                            limit={500}
                          />
                          <button
                            type="button"
                            onClick={() =>
                              edit({
                                type: "update-section",
                                pageId: page.id,
                                sectionId: s.id,
                                patch: {
                                  items: s.items.filter(
                                    (it) => it.id !== item.id,
                                  ),
                                },
                              })
                            }
                          >
                            {isFormSection ? "ลบ Field นี้" : "Remove item"}
                          </button>
                        </div>
                      ))}
                      <button
                        type="button"
                        disabled={s.items.length >= 6}
                        onClick={() =>
                          edit({
                            type: "update-section",
                            pageId: page.id,
                            sectionId: s.id,
                            patch: {
                              items: [
                                ...s.items,
                                {
                                  id: crypto.randomUUID(),
                                  title: isFormSection ? `ช่องกรอกข้อมูล ${s.items.length + 1}` : "New item",
                                  body: isFormSection ? "[type:text] กรอกข้อมูล..." : "",
                                },
                              ],
                            },
                          })
                        }
                      >
                        {isFormSection ? `+ เพิ่ม Field ในฟอร์ม (${s.items.length}/6)` : `Add item (${s.items.length}/6)`}
                      </button>
                      <div className="builder-row-actions">
                        <button
                          type="button"
                          disabled={index === 0}
                          onClick={() =>
                            edit({
                              type: "move-section",
                              pageId: page.id,
                              sectionId: s.id,
                              to: index - 1,
                            })
                          }
                        >
                          Up
                        </button>
                        <button
                          type="button"
                          disabled={index === page.sections.length - 1}
                          onClick={() =>
                            edit({
                              type: "move-section",
                              pageId: page.id,
                              sectionId: s.id,
                              to: index + 1,
                            })
                          }
                        >
                          Down
                        </button>
                        <button
                          type="button"
                          disabled={page.sections.length >= 12}
                          onClick={() =>
                            edit({
                              type: "duplicate-section",
                              pageId: page.id,
                              sectionId: s.id,
                            })
                          }
                        >
                          Duplicate
                        </button>
                        <button
                          type="button"
                          className="builder-danger"
                          disabled={page.sections.length <= 1}
                          onClick={() =>
                            edit({
                              type: "remove-section",
                              pageId: page.id,
                              sectionId: s.id,
                            })
                          }
                        >
                          Remove
                        </button>
                      </div>
                    </details>
                  )})}
                  <label className="builder-field">
                    <span>Add section</span>
                    <select
                      value=""
                      disabled={page.sections.length >= 12}
                      onChange={(e) => {
                        if (e.target.value)
                          edit({
                            type: "add-section",
                            pageId: page.id,
                            sectionType: e.target.value,
                          });
                      }}
                    >
                      <option value="">Choose a section…</option>
                      {catalog.section_types.map((t) => (
                        <option key={t.id} value={t.id}>
                          {t.label}
                        </option>
                      ))}
                    </select>
                  </label>
                </div>
              </fieldset>
              {Object.keys(validation).length ? (
                <div className="builder-validation" role="status">
                  <strong>Fix these details before saving</strong>
                  <ul>
                    {Object.entries(validation).map(([path, message]) => (
                      <li key={path}>
                        {fieldLabel(path, blueprint)}: {message}
                      </li>
                    ))}
                  </ul>
                </div>
              ) : null}
            </aside>
            <main className="builder-preview">
              <div className="builder-preview-toolbar">
                <div>
                  <h2>Live design preview</h2>
                  <p>
                    {overview
                      ? "Every page, using your current content and theme."
                      : `${page.title} · ${page.route}`}
                  </p>
                </div>
                <div className="builder-view-switch">
                  <button
                    type="button"
                    aria-pressed={overview}
                    onClick={() => setOverview(true)}
                  >
                    All pages
                  </button>
                  <button
                    type="button"
                    aria-pressed={!overview}
                    onClick={() => {
                      setOverview(false);
                      setPageId(page.id);
                    }}
                  >
                    One page
                  </button>
                </div>
              </div>
              <BlueprintPreview
                blueprint={blueprint}
                catalog={catalog}
                pageId={page.id}
                onSelectPage={selectPage}
                overview={overview}
                onEdit={edit}
                onUploadImage={triggerImageUpload}
                onAiSection={handleAiSectionTrigger}
                aiTargetSection={aiTargetSection}
                aiPrompt={aiPrompt}
                onChangeAiPrompt={setAiPrompt}
                onRunAiSection={(promptText, secId) => runAiEdit(promptText, "section", secId)}
                onCloseAiSection={() => {
                  setAiTargetSection(null);
                  setAiScope("page");
                }}
                aiLoading={aiLoading}
              />
            </main>
          </div>
        )}
      </div>
    </div>
  );
}
