/**
 * The CP app's translations, from the same files as Craft::t('toolkit', …) on the PHP side:
 * src/translations/<language>/toolkit.json, keyed by the English text. The language is the CP's
 * own (`<html lang>`, the user's preferred language); English, the source, has no file.
 *
 * `t()` is synchronous: islands.ts awaits `loadTranslations()` before it imports any component,
 * so module-level labels (labels.ts) are translated too.
 */
type Catalog = Record<string, string>

const catalogs = import.meta.glob<Catalog>('../../src/translations/*/toolkit.json', { import: 'default' })

let catalog: Catalog = {}
let language = 'en'

/** The CP's language, as a key of src/translations (`it-IT` → `it`) */
export function cpLanguage(): string {
  const lang = (document.documentElement.lang || 'en').toLowerCase()
  const available = Object.keys(catalogs).map(path => path.split('/').at(-2)!)

  return available.find(code => code === lang) ?? available.find(code => lang.startsWith(`${code}-`)) ?? 'en'
}

export async function loadTranslations(): Promise<void> {
  language = cpLanguage()
  const load = catalogs[`../../src/translations/${language}/toolkit.json`]
  catalog = load ? await load() : {}
}

/** `{name}` in the text replaced by `params.name`, as Craft.t() does */
function format(text: string, params?: Record<string, string | number>): string {
  return params ? text.replace(/\{(\w+)\}/g, (all, name: string) => name in params ? String(params[name]) : all) : text
}

/**
 * The text in the CP's language: `t('Save settings')`, `t('{count} videos queued.', { count })`.
 * The key is the English text: a missing translation shows the English.
 */
export function t(text: string, params?: Record<string, string | number>): string {
  return format(catalog[text] || text, params)
}

/**
 * A text with a count, by the language's plural rules: `tc(count, '{count} preset', '{count} presets')`.
 * Each English form is a key; languages with more forms than English use the two keys' translations
 * (French "0 préréglage" is singular, as Intl.PluralRules says).
 */
export function tc(count: number, one: string, other: string, params?: Record<string, string | number>): string {
  const form = new Intl.PluralRules(language).select(count) === 'one' ? one : other
  return t(form, { count, ...params })
}

/** A date as the CP shows it, in its language */
export function formatDate(value: string | number | Date, options: Intl.DateTimeFormatOptions = { dateStyle: 'medium', timeStyle: 'short' }): string {
  return new Intl.DateTimeFormat(language, options).format(new Date(value))
}
