import test from "node:test";
import assert from "node:assert/strict";
import { deskLinks } from "../../resources/js/builder/blueprint.js";

const site = (...sections) => ({ pages: [{ sections }] });

test("every new site links to its overview", () => {
  assert.deepEqual(deskLinks(site({ type: "hero", heading: "สวัสดี" }), "u-1").map(([href]) => href), ["/projects/u-1/overview"]);
});

test("a site links to the back-office page of each part it uses", () => {
  const hrefs = deskLinks(site(
    { type: "booking", heading: "จองคิว" },
    { type: "products", heading: "สินค้า" },
    { type: "news", heading: "ข่าว" },
    { type: "cta", heading: "ติดต่อเรา [widget:form]" },
  ), "u-1").map(([href]) => href);
  assert.deepEqual(hrefs, ["/projects/u-1/overview", "/projects/u-1/bookings", "/projects/u-1/shop", "/projects/u-1/posts", "/projects/u-1/inbox"]);
});

test("the project id is made safe for an address", () => {
  assert.equal(deskLinks(site(), "a b")[0][0], "/projects/a%20b/overview");
});
