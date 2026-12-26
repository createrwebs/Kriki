import { test } from "node:test";
import assert from "node:assert/strict";
import { build } from "esbuild";
import { writeFile, unlink } from "node:fs/promises";

const file = `tests/regressions/.styled-${process.pid}.mjs`;
async function load() {
  const out = await build({ entryPoints: ["resources/js/builder/styled.jsx"], bundle: true, write: false, format: "esm", jsx: "automatic", external: ["react", "react/jsx-runtime"] });
  await writeFile(file, out.outputFiles[0].text);
  try {
    return await import(`../../${file}`);
  } finally {
    await unlink(file);
  }
}

test("a short label before a heading is read from the start of the text, with or without text after it", async () => {
  const { splitEyebrow } = await load();
  assert.deepEqual(splitEyebrow("บริการของเรา · ดูแลครบทุกเรื่อง"), { eyebrow: "บริการของเรา", rest: "ดูแลครบทุกเรื่อง" });
  assert.deepEqual(splitEyebrow("ขั้นตอน ·"), { eyebrow: "ขั้นตอน", rest: "" });
  assert.deepEqual(splitEyebrow("ข้อความธรรมดา ไม่มีป้าย"), { eyebrow: "", rest: "ข้อความธรรมดา ไม่มีป้าย" });
});

test("icons follow the words of each item, and items with no match still get one", async () => {
  const { iconFor } = await load();
  assert.equal(iconFor("ฟอกสีฟันให้ขาว"), "tooth");
  assert.equal(iconFor("ล้างแอร์ถึงบ้าน"), "snow");
  assert.equal(iconFor("สระว่ายน้ำส่วนตัว"), "pool");
  assert.ok(iconFor("อะไรก็ได้", 2));
});

test("the header button leads to the booking page first, else the contact page", async () => {
  const { headerAction } = await load();
  const page = (route, title, type = "text") => ({ route, title, sections: [{ type }] });
  assert.deepEqual(headerAction({ pages: [page("/", "หน้าแรก"), page("/contact", "ติดต่อ"), page("/booking", "จองคิว", "booking")] }).href, "/booking");
  assert.deepEqual(headerAction({ pages: [page("/", "หน้าแรก"), page("/contact", "ติดต่อ")] }), { href: "/contact", label: "ติดต่อเรา" });
  assert.equal(headerAction({ pages: [page("/", "หน้าแรก")] }), null);
});

test("a styled template starts with its look, and the owner can switch the style and colours", async () => {
  const { createBlueprint, editBlueprint, validateBlueprint } = await import("../../resources/js/builder/blueprint.js");
  const catalog = JSON.parse(await (await import("node:fs/promises")).readFile("resources/builder/catalog.json", "utf8"));
  let ids = 0;
  const id = () => `00000000-0000-4000-8000-${String(++ids).padStart(12, "0")}`;
  const villa = createBlueprint(catalog, { kind: "business", templateId: "serene-villa", title: "วิลล่า" }, id);
  assert.equal(villa.theme.style, "luxe");
  assert.deepEqual(validateBlueprint(villa, catalog), {});
  const changed = editBlueprint(villa, { type: "update-theme", patch: { style: "corporate", palette: "ocean" } });
  assert.equal(changed.theme.style, "corporate");
  assert.equal(changed.theme.palette, "ocean");
  assert.deepEqual(validateBlueprint(changed, catalog), {});
  assert.ok(validateBlueprint({ ...changed, theme: { ...changed.theme, style: "neon" } }, catalog)["theme.style"]);
  const classic = createBlueprint(catalog, { kind: "business", templateId: "business-studio", title: "สตูดิโอ" }, id);
  assert.deepEqual(classic.theme, { palette: "forest", font: "sans", radius: "soft" });
});
