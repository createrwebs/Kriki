import test from "node:test";
import assert from "node:assert/strict";
import { readFile, unlink, writeFile } from "node:fs/promises";
import { build } from "esbuild";
import { renderToStaticMarkup } from "react-dom/server";
import { createElement } from "react";
import { createBlueprint, editBlueprint, validateBlueprint } from "../../resources/js/builder/blueprint.js";
import { linkProblem } from "../../resources/js/builder/links.js";

const catalog = JSON.parse(await readFile(new URL("../../resources/builder/catalog.json", import.meta.url)));
let counter = 0;
const id = () => `00000000-0000-4000-8000-${String(++counter).padStart(12, "0")}`;
const clinic = () =>
  createBlueprint(catalog, { kind: "business", templateId: "booking-clinic", title: "คลินิกฟันดี", summary: "" }, id);

test("the same links pass and fail as on the server", () => {
  const routes = ["/", "/booking"];
  for (const href of ["/booking", "/", `/booking#s-${id()}`, "tel:0812345678", "mailto:a@b.co", "https://line.me/R/ti/p/@x"])
    assert.equal(linkProblem(href, routes), null, href);
  for (const href of ["javascript:alert(1)", "http://x.test", "/missing", "//evil.test", "tel:abc", "mailto:a@b.co?x=1", "https://a b.test", ""])
    assert.notEqual(linkProblem(href, routes), null, href);
});

test("a new clinic draft comes with a booking button that validates", () => {
  const bp = clinic();
  assert.deepEqual(bp.pages[0].sections[0].action, { label: "จองคิวเลย", href: "/booking" });
  assert.deepEqual(validateBlueprint(bp, catalog), {});
});

test("a broken button is named, not silently kept", () => {
  const bp = clinic();
  bp.pages[0].sections[0].action = { label: "ไป", href: "javascript:alert(1)" };
  assert.ok(validateBlueprint(bp, catalog)["pages.0.sections.0.action.href"]);
  bp.pages[0].sections[0].action = { label: "ไป", href: "/booking", extra: 1 };
  assert.ok(validateBlueprint(bp, catalog)["pages.0.sections.0.action.extra"]);
});

test("the owner can set and remove a button", () => {
  let bp = clinic();
  const page = bp.pages[0];
  const section = page.sections[1];
  bp = editBlueprint(bp, { type: "set-section-action", pageId: page.id, sectionId: section.id, action: { label: "โทรหาเรา", href: "tel:021234567" } });
  assert.deepEqual(bp.pages[0].sections[1].action, { label: "โทรหาเรา", href: "tel:021234567" });
  bp = editBlueprint(bp, { type: "set-section-action", pageId: page.id, sectionId: section.id, action: null });
  assert.equal(Object.hasOwn(bp.pages[0].sections[1], "action"), false);
});

test("buttons follow a page that moves and disappear with a page that is removed", () => {
  let bp = clinic();
  const booking = bp.pages.find((p) => p.route === "/booking");
  bp = editBlueprint(bp, { type: "update-page", pageId: booking.id, patch: { route: "/จองคิว" } });
  assert.equal(bp.pages[0].sections[0].action.href, "/จองคิว");
  assert.deepEqual(validateBlueprint(bp, catalog), {});
  bp = editBlueprint(bp, { type: "remove-page", pageId: booking.id });
  assert.equal(Object.hasOwn(bp.pages[0].sections[0], "action"), false);
  assert.deepEqual(validateBlueprint(bp, catalog), {});
});

async function sitePage() {
  const result = await build({ entryPoints: ["resources/js/builder/SitePage.jsx"], bundle: true, write: false, format: "esm", jsx: "automatic", external: ["react", "react-dom", "react/jsx-runtime"] });
  const file = new URL(`./.bundle-site-buttons-${process.pid}.mjs`, import.meta.url);
  await writeFile(file, result.outputFiles[0].text);
  try {
    return await import(file.href);
  } finally {
    await unlink(file);
  }
}

test("the live site shows the button as a real link and a section anchor", async () => {
  const { SitePage } = await sitePage();
  const bp = clinic();
  bp.pages[0].sections[1].action = { label: "แชท LINE", href: "https://line.me/R/ti/p/@clinic" };
  bp.pages[0].sections[2].action = { label: "ร้าย", href: "javascript:alert(1)" };
  const html = renderToStaticMarkup(createElement(SitePage, { blueprint: bp, catalog, page: bp.pages[0] }));
  assert.match(html, /<a class="bp-demo-action bp-action-link" href="\/booking">จองคิวเลย<\/a>/);
  assert.match(html, /href="https:\/\/line.me\/R\/ti\/p\/@clinic" target="_blank" rel="noopener noreferrer"/);
  assert.doesNotMatch(html, /javascript:/);
  assert.match(html, new RegExp(`id="s-${bp.pages[0].sections[0].id}"`));
});
