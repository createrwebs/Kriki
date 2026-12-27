import test from "node:test";
import assert from "node:assert/strict";
import { unlink, writeFile } from "node:fs/promises";
import { build } from "esbuild";

async function sitePage() {
  const result = await build({ entryPoints: ["resources/js/builder/SitePage.jsx"], bundle: true, write: false, format: "esm", jsx: "automatic", external: ["react", "react-dom", "react/jsx-runtime"] });
  const file = new URL(`./.bundle-site-booking-hours-${process.pid}.mjs`, import.meta.url);
  await writeFile(file, result.outputFiles[0].text);
  try {
    return await import(file.href);
  } finally {
    await unlink(file);
  }
}

test("the booking section and the footer share one request for booking details", async () => {
  const { loadBookingServices } = await sitePage();
  const calls = [];
  const realFetch = globalThis.fetch;
  globalThis.fetch = async (url) => { calls.push(url); return new Response(JSON.stringify({ services: [{ id: 1 }], hours_text: "จันทร์–เสาร์ 10:00–19:00" }), { status: 200 }); };
  try {
    const [a, b] = await Promise.all([loadBookingServices("https://app.test/api/site-bookings/u"), loadBookingServices("https://app.test/api/site-bookings/u")]);
    assert.equal(calls.length, 1);
    assert.equal(a.body.hours_text, "จันทร์–เสาร์ 10:00–19:00");
    assert.strictEqual(a, b);
  } finally {
    globalThis.fetch = realFetch;
  }
});

test("a failed request is tried again next time", async () => {
  const { loadBookingServices } = await sitePage();
  let calls = 0;
  const realFetch = globalThis.fetch;
  globalThis.fetch = async () => { calls++; if (calls === 1) throw new Error("offline"); return new Response("{}", { status: 200 }); };
  try {
    await assert.rejects(loadBookingServices("https://app.test/api/site-bookings/v"));
    await new Promise((r) => setTimeout(r, 0));
    await loadBookingServices("https://app.test/api/site-bookings/v");
    assert.equal(calls, 2);
  } finally {
    globalThis.fetch = realFetch;
  }
});
