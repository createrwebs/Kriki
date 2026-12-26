// Where a button on a customer site may send a visitor.
// Kept in step with app/Lab/Builder/SiteLinks.php.

export const LINK_LABEL_MAX = 40;
export const LINK_HREF_MAX = 300;

const ANCHOR = /^s-[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
const UNSAFE = /[\s"'<>\\`]/u;
const HOST = /^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i;
const BLANK = /^[\s\p{Z}\uFEFF]*$/u;

export function linkProblem(href, routes) {
  if (typeof href !== "string" || href === "" || Array.from(href).length > LINK_HREF_MAX)
    return `Enter a link of up to ${LINK_HREF_MAX} characters.`;
  if (UNSAFE.test(href)) return "A link may not contain spaces or quote marks.";
  if (href.startsWith("/") && !href.startsWith("//")) {
    const hash = href.indexOf("#");
    const path = hash === -1 ? href : href.slice(0, hash);
    if (!routes.includes(path)) return "Link to a page of this website.";
    if (hash !== -1 && !ANCHOR.test(href.slice(hash + 1)))
      return "Link to a section of this website.";
    return null;
  }
  if (href.startsWith("tel:"))
    return /^tel:\+?[0-9][0-9-]{5,19}$/.test(href) ? null : "Enter a phone number with digits only.";
  if (href.startsWith("mailto:"))
    return /^mailto:[^@\s?#]+@[^@\s?#]+\.[^@\s?#]+$/.test(href) ? null : "Enter one email address.";
  if (href.startsWith("https://")) {
    let host = "";
    try {
      host = new URL(href).hostname;
    } catch {
      host = "";
    }
    return HOST.test(host) ? null : "Enter a web address that starts with https://.";
  }
  return "Link to a page of this website, a phone number, an email address or an https address.";
}

export function labelProblem(label) {
  if (typeof label !== "string" || BLANK.test(label) || Array.from(label).length > LINK_LABEL_MAX)
    return `Give the button 1 to ${LINK_LABEL_MAX} characters.`;
  return null;
}

/** The href to put on an <a>, or null when the action should not be shown. */
export function safeHref(action, routes) {
  if (!action || labelProblem(action.label) || linkProblem(action.href, routes)) return null;
  return action.href;
}

export function opensElsewhere(href) {
  return typeof href === "string" && href.startsWith("https://");
}

export function anchorFor(sectionId) {
  return `s-${String(sectionId).toLowerCase()}`;
}

// Ways to reach the business, shown in the header, footer and floating buttons.
// Kept in step with app/Lab/Builder/SiteContact.php.
export const CONTACT_KEYS = ["phone", "line", "facebook", "instagram", "email", "hours", "float"];
const LINE_ID = /^@[A-Za-z0-9._-]{2,30}$/;

function hostIn(value, hosts) {
  if (typeof value !== "string" || !value.startsWith("https://") || Array.from(value).length > LINK_HREF_MAX || UNSAFE.test(value))
    return false;
  try {
    return hosts.includes(new URL(value).hostname.toLowerCase());
  } catch {
    return false;
  }
}

function lineUrl(value) {
  if (typeof value !== "string") return null;
  if (LINE_ID.test(value)) return `https://line.me/R/ti/p/${value}`;
  return hostIn(value, ["line.me", "lin.ee"]) ? value : null;
}

export function contactProblems(contact) {
  if (!contact || typeof contact !== "object" || Array.isArray(contact)) return { contact: "Contact details must be a list of fields." };
  const problems = {};
  for (const [key, value] of Object.entries(contact)) {
    let problem = null;
    if (key === "phone") problem = typeof value === "string" && /^\+?[0-9][0-9 -]{5,19}$/.test(value) ? null : "Enter a phone number with digits only.";
    else if (key === "line") problem = lineUrl(value) ? null : "Enter a LINE ID such as @yourshop, or a line.me or lin.ee link.";
    else if (key === "facebook") problem = hostIn(value, ["facebook.com", "www.facebook.com", "m.facebook.com", "fb.com", "www.fb.com"]) ? null : "Enter a facebook.com link.";
    else if (key === "instagram") problem = hostIn(value, ["instagram.com", "www.instagram.com"]) ? null : "Enter an instagram.com link.";
    else if (key === "email") problem = typeof value === "string" && /^[^@\s?#]+@[^@\s?#]+\.[^@\s?#]+$/.test(value) ? null : "Enter one email address.";
    else if (key === "hours") problem = typeof value === "string" && !BLANK.test(value) && Array.from(value).length <= 120 ? null : "Write the opening hours in up to 120 characters.";
    else if (key === "float") problem = typeof value === "boolean" ? null : "Expected true or false.";
    else problem = "Unsupported contact field.";
    if (problem) problems[key] = problem;
  }
  return problems;
}

/** Links for the fields that are valid; bad fields are left out rather than shown. */
export function contactLinks(contact) {
  if (!contact || typeof contact !== "object") return {};
  const ok = (key) => Object.hasOwn(contact, key) && !contactProblems({ [key]: contact[key] })[key];
  const links = {};
  if (ok("phone")) links.phone = `tel:${contact.phone.replace(/[ -]/g, "")}`;
  if (ok("line")) links.line = lineUrl(contact.line);
  if (ok("facebook")) links.facebook = contact.facebook;
  if (ok("instagram")) links.instagram = contact.instagram;
  if (ok("email")) links.email = `mailto:${contact.email}`;
  return links;
}
