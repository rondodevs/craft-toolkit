#!/usr/bin/env node
/**
 * Spacing guard for the CP app (run by `pnpm lint`). Every margin, padding and gap in `app/`
 * comes from the Toolkit UI scale (app/styles/toolkit-ui.css), so two screens can never space
 * the same thing differently:
 *
 * - CSS: `var(--tk-space-…)`, `calc()` of those, `0`, `auto`, or `-1px` (a border overlapping
 *   another). No rem, px or em.
 * - UnoCSS: the steps of the scale only (`gap-2`, `mt-6`…): 0, 0.5, 1, 2, 3, 4, 6, 9.
 *
 * - `:uno:` opens the class attribute: anywhere else UnoCSS doesn't compile the utilities after
 *   it, and they vanish without an error (a dialog lost its padding that way).
 *
 * A line that must keep its own value (an imitation of another product's UI, a pixel alignment)
 * ends with a `spacing-exempt: <reason>` comment; a whole file starts with
 * `spacing-exempt-file: <reason>`. `--fix` moves each value to the nearest step.
 */
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import process from 'node:process'

const root = new URL('..', import.meta.url).pathname
const fix = process.argv.includes('--fix')

/** The scale, in rem, and its tokens */
const steps = [
  [0.125, 'hair'],
  [0.25, '1'],
  [0.5, '2'],
  [0.75, '3'],
  [1, '4'],
  [1.5, '5'],
  [2.25, '6'],
]
/** UnoCSS steps (× 0.25rem) */
const unoSteps = new Set(['0', '0.5', '1', '2', '3', '4', '6', '9'])

const propertyName = /^\s*((?:margin|padding|gap|row-gap|column-gap|inset)[a-z-]*)\s*:/
const length = /(-?)(\d+(?:\.\d+)?|\.\d+)(rem|px|em)\b/g
const unoClass = /(?<=[\s"':])(-?)((?:m|p)[xytrblse]?|gap(?:-[xy])?|space-[xy]|inset(?:-[xy])?)-(\d+(?:\.\d+)?)(?=[\s"'])/g

function toRem(value, unit) {
  return unit === 'px' ? value / 16 : value
}

// Halfway between two steps goes to the larger one: tight spacing is the usual mistake
function nearestStep(rem) {
  return steps.reduce((best, step) => Math.abs(step[0] - rem) <= Math.abs(best[0] - rem) ? step : best)
}

function nearestUno(value) {
  return [...unoSteps].map(Number).reduce((best, step) => Math.abs(step - value) <= Math.abs(best - value) ? step : best)
}

function files(dir) {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name)
    if (statSync(path).isDirectory())
      return files(path)
    return /\.(?:vue|css)$/.test(name) ? [path] : []
  })
}

const problems = []

/** A margin, padding or gap declaration with a length in it: the line moved to the scale */
function checkCss(line, where) {
  const head = line.match(propertyName)
  if (!head)
    return line

  const start = head[0].length
  const semicolon = line.indexOf(';', start)
  const end = semicolon < 0 ? line.length : semicolon
  const value = line.slice(start, end)

  // `-1px` lets a border overlap another one (tabs over their rule): not spacing
  if (![...value.replace(/-1px\b/g, '').matchAll(length)].length)
    return line

  problems.push(`${where}  ${head[1]}: ${value.trim()}`)
  const fixed = value
    // Fallbacks of our own tokens: the tokens are always defined where the app runs
    .replace(/var\((--tk-space-[\w-]+),[^)]+\)/g, 'var($1)')
    .replace(length, (all, minus, number, unit) => {
      const rem = toRem(Number(number), unit)
      if (all === '-1px' || rem === 0)
        return all === '-1px' ? all : '0'
      const token = `var(--tk-space-${nearestStep(rem)[1]})`
      return minus ? `calc(${token} * -1)` : token
    })

  return line.slice(0, start) + fixed + line.slice(end)
}

/** UnoCSS in a template: `:uno:` first, spacing on the scale */
function checkTemplate(line, where) {
  // The static attribute only: a `:class` binding holds strings that each start with :uno:
  const staticClass = line.match(/(?<![:\w-])class="([^"]*)"/)
  if (staticClass?.[1].includes(':uno:') && !staticClass[1].startsWith(':uno:'))
    problems.push(`${where}  :uno: must open the class attribute, or its utilities are not compiled`)

  if (!line.includes(':uno:'))
    return line

  return line.replace(unoClass, (all, minus, prefix, value) => {
    if (unoSteps.has(value))
      return all
    const step = nearestUno(Number(value))
    problems.push(`${where}  ${all} (use ${minus}${prefix}-${step})`)
    return `${minus}${prefix}-${step}`
  })
}

function checkFile(file) {
  const source = readFileSync(file, 'utf8')
  if (source.includes('spacing-exempt-file:'))
    return

  const isVue = file.endsWith('.vue')
  let inStyle = !isVue

  const lines = source.split('\n').map((line, index) => {
    if (isVue && /^<\/?style/.test(line))
      inStyle = line.startsWith('<style')
    if (line.includes('spacing-exempt:'))
      return line

    const where = `${relative(root, file)}:${index + 1}`
    return inStyle ? checkCss(line, where) : isVue ? checkTemplate(line, where) : line
  })

  const fixed = lines.join('\n')
  if (fix && fixed !== source)
    writeFileSync(file, fixed)
}

files(join(root, 'app')).forEach(checkFile)

if (problems.length && !fix) {
  console.error(`Toolkit UI rules broken (app/styles/toolkit-ui.css, AGENTS.md "Toolkit UI"):\n\n${problems.join('\n')}\n\n${problems.length} problem(s). \`node scripts/check-spacing.mjs --fix\` moves them to the nearest step; a value that must stay ends its line with a \`spacing-exempt: <reason>\` comment.`)
  process.exit(1)
}

if (fix)
  console.log(`${problems.length} value(s) moved to the scale.`)
