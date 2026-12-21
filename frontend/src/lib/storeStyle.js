/**
 * Storefront design, chosen in Admin → Customize → Design:
 * 'studio' (store band, red strip, tabs, story sections) or 'market' (compact header, card shelves).
 * The server writes it into <html data-style> before the app starts, so the first paint is already right.
 */
export const isStudio = document.documentElement.dataset.style !== 'market'
