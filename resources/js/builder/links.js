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
