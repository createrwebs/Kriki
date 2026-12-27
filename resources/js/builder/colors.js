// Colour rules for a site's own brand colours. Mirrors app/Lab/Builder/ThemeColors.php,
// so the Builder, the generated site and the server agree on what is readable.
export const HEX = /^#[0-9a-f]{6}$/i
export const MIN_CONTRAST = 4.5

export function luminance(hex) {
    const [r, g, b] = [1, 3, 5].map((i) => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4
    })
    return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

export function contrast(a, b) {
    const [la, lb] = [luminance(a), luminance(b)]
    return Math.round(((Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05)) * 100) / 100
}

/** Card colour: white on a light background, a slightly lighter shade on a dark one. */
export function surfaceFor(background) {
    if (luminance(background) >= 0.4) return '#ffffff'
    return '#' + [1, 3, 5].map((i) => {
        const c = parseInt(background.slice(i, i + 2), 16)
        return Math.round(c + (255 - c) * 0.08).toString(16).padStart(2, '0')
    }).join('')
}

/** Problems with a custom colour set, keyed by field (accent, background, text). */
export function colourProblems(custom) {
    const errors = {}
    for (const key of ['accent', 'background', 'text']) {
        if (typeof custom?.[key] !== 'string' || ! HEX.test(custom[key])) errors[key] = 'Use a colour code like #1f6f4a.'
    }
    if (Object.keys(errors).length) return errors
    const surface = surfaceFor(custom.background)
    if (Math.min(contrast(custom.text, custom.background), contrast(custom.text, surface)) < MIN_CONTRAST) {
        errors.text = 'This text colour is hard to read on the background. Pick a darker or lighter one.'
    }
    if (contrast(surface, custom.accent) < MIN_CONTRAST) {
        errors.accent = 'Button text is hard to read on this accent colour. Pick a deeper one.'
    }
    return errors
}

/** The four colours a page is drawn with: a custom set when it is readable, else the palette. */
export function themeColours(theme, palettes) {
    const custom = theme?.custom
    if (custom && Object.keys(colourProblems(custom)).length === 0) {
        return { background: custom.background, surface: surfaceFor(custom.background), text: custom.text, accent: custom.accent }
    }
    return palettes[theme?.palette] ?? Object.values(palettes)[0]
}
