import test from "node:test";
import assert from "node:assert/strict";
import { readFile, unlink, writeFile } from "node:fs/promises";
import { build } from "esbuild";
import { renderToStaticMarkup } from "react-dom/server";
import { createElement } from "react";
import { createBlueprint, editBlueprint, validateBlueprint } from "../../resources/js/builder/blueprint.js";
import { contactLinks, contactProblems } from "../../resources/js/builder/links.js";

const catalog = JSON.parse(await readFile(new URL("../../resources/builder/catalog.json", import.meta.url)));
let counter = 0;
const id = () => `00000000-0000-4000-8000-${String(++counter).padStart(12, "0")}`;
const shop = () => createBlueprint(catalog, { kind: "ecommerce", templateId: "storefront-demo", title: "ร้านเสื้อยืด", summary: "" }, id);

test("contact rules match the server", () => {
  assert.deepEqual(contactProblems({ phone: "081-234-5678", line: "@shop", facebook: "https://www.facebook.com/shop", instagram: "https://instagram.com/shop", email: "a@b.co", hours: "ทุกวัน 10:00 ถึง 20:00", float: true }), {});
  assert.deepEqual(Object.keys(contactProblems({ phone: "call", line: "https://evil.test", facebook: "https://evil.test", email: "x", hours: " ", float: "yes", whatsapp: "1" })), ["phone", "line", "facebook", "email", "hours", "float", "whatsapp"]);
  assert.deepEqual(contactLinks({ phone: "081-234 5678", line: "@shop", email: "a@b.co" }), { phone: "tel:0812345678", line: "https://line.me/R/ti/p/@shop", email: "mailto:a@b.co" });
});

test("the owner fills in and clears contact details", () => {
  let bp = shop();
  bp = editBlueprint(bp, { type: "update-contact", patch: { phone: "021234567", line: "@shop" } });
  assert.deepEqual(bp.shared.contact, { phone: "021234567", line: "@shop" });
  assert.deepEqual(validateBlueprint(bp, catalog), {});
  bp = editBlueprint(bp, { type: "update-contact", patch: { phone: "", line: "  " } });
  assert.equal(Object.hasOwn(bp.shared, "contact"), false);
  assert.throws(() => editBlueprint(bp, { type: "update-contact", patch: { whatsapp: "1" } }));
});

test("a wrong LINE link is named before saving", () => {
  const bp = editBlueprint(shop(), { type: "update-contact", patch: { line: "https://evil.test/line" } });
  assert.ok(validateBlueprint(bp, catalog)["shared.contact.line"]);
});

async function sitePage() {
  const result = await build({ entryPoints: ["resources/js/builder/SitePage.jsx"], bundle: true, write: false, format: "esm", jsx: "automatic", external: ["react", "react-dom", "react/jsx-runtime"] });
  const file = new URL(`./.bundle-site-contact-${process.pid}.mjs`, import.meta.url);
  await writeFile(file, result.outputFiles[0].text);
  try {
    return await import(file.href);
  } finally {
    await unlink(file);
  }
}

test("the site shows contact links, opening hours and floating buttons", async () => {
  const { SitePage } = await sitePage();
  const bp = editBlueprint(shop(), { type: "update-contact", patch: { phone: "081-234-5678", line: "@shop", hours: "ทุกวัน 10:00 ถึง 20:00", email: "a@b.co" } });
  const html = renderToStaticMarkup(createElement(SitePage, { blueprint: bp, catalog, page: bp.pages[0] }));
  assert.match(html, /class="bp-header-call" href="tel:0812345678"/);
  assert.match(html, /href="https:\/\/line.me\/R\/ti\/p\/@shop" target="_blank" rel="noopener noreferrer"/);
  assert.match(html, /เวลาเปิด<\/span> ทุกวัน 10:00 ถึง 20:00/);
  assert.match(html, /class="bp-float"/);
  const noFloat = editBlueprint(bp, { type: "update-contact", patch: { float: false } });
  assert.doesNotMatch(renderToStaticMarkup(createElement(SitePage, { blueprint: noFloat, catalog, page: bp.pages[0] })), /bp-float/);
});

test("a site without contact details shows none", async () => {
  const { SitePage } = await sitePage();
  const bp = shop();
  const html = renderToStaticMarkup(createElement(SitePage, { blueprint: bp, catalog, page: bp.pages[0] }));
  assert.doesNotMatch(html, /bp-contact|bp-float|bp-header-call/);
});

test("a page description can be set, is limited to 160 characters and cleared", () => {
  let bp = shop();
  const page = bp.pages[1];
  bp = editBlueprint(bp, { type: "update-page", pageId: page.id, patch: { description: "เสื้อยืดคอตตอนทุกไซซ์" } });
  assert.equal(bp.pages[1].description, "เสื้อยืดคอตตอนทุกไซซ์");
  assert.deepEqual(validateBlueprint(bp, catalog), {});
  const long = editBlueprint(bp, { type: "update-page", pageId: page.id, patch: { description: "ก".repeat(161) } });
  assert.ok(validateBlueprint(long, catalog)["pages.1.description"]);
  bp = editBlueprint(bp, { type: "update-page", pageId: page.id, patch: { description: "" } });
  assert.equal(Object.hasOwn(bp.pages[1], "description"), false);
});
