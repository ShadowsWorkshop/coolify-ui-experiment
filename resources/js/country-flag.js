// Square country flags (flag-icons 1x1 SVGs). Vite emits each file as an asset; a browser loads only the flags it shows.
const flags = import.meta.glob('../../node_modules/flag-icons/flags/1x1/*.svg', { eager: true, query: '?url', import: 'default' });

// ISO 3166-1 alpha-2 code ("de") -> flag URL, or null when there is no flag.
export function countryFlagUrl(code) {
    if (!code) return null;

    return flags[`../../node_modules/flag-icons/flags/1x1/${String(code).toLowerCase()}.svg`] ?? null;
}
