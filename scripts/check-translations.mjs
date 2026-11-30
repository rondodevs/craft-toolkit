#!/usr/bin/env node
/**
 * Translation guard (run by `pnpm lint`): every text an editor reads goes through the
 * translations, and every language has every text.
 *
 * - Vue templates (parsed by Vue's compiler): no text, text attribute (label, title,
 *   placeholder, aria-label…) or string in an expression in English outside `t()`, `tc()` or
 *   `<Translate>`.
 * - Scripts (parsed by TypeScript): no sentence in a string outside `t()` / `tc()`, except
 *   errors for developers, console output, imports and selectors.
 * - PHP: no editor-facing string (`'label' =>`, `asFailure('…')`…) outside
 *   `Craft::t('toolkit', …)`.
 * - src/translations/<language>/toolkit.json has every key the code uses, no key it doesn't,
 *   and the same `{placeholders}` as the English.
 *
 * What must stay as it is (a code sample, a product name) is exempt: in a template, an
 * `<!-- i18n-exempt: <reason> -->` comment right before the element; in a script or PHP, an
 * `i18n-exempt: <reason>` comment on the line; a whole file starts with
 * `i18n-exempt-file: <reason>`. `--write` adds the missing keys to every language (empty, to be
 * translated) and removes the unused ones.
 */
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import process from 'node:process'
import ts from 'typescript'
import { parse } from 'vue/compiler-sfc'

const root = new URL('..', import.meta.url).pathname
const write = process.argv.includes('--write')
const problems = []
const keys = new Map()

const textAttributes = new Set(['label', 'title', 'placeholder', 'instructions', 'description', 'tip', 'warning', 'aria-label', 'empty-text', 'disabled-reason', 'reset-label', 'alt', 'text'])
const codeElements = new Set(['code', 'pre', 'kbd', 'samp'])

function files(dir, pattern) {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name)
    if (['dist', 'node_modules', 'translations', 'migrations'].includes(name))
      return []
    if (statSync(path).isDirectory())
      return files(path, pattern)
    return pattern.test(name) ? [path] : []
  })
}

/** English an editor reads: words, in a sentence or capitalised, and nothing that looks like code */
function isProse(text) {
  // Tags around words don't make them code: `Set <code>X</code> on the app` is a sentence
  const plain = text.replace(/<\/?[a-z][^>]*>/gi, ' ').replace(/&\w+;/g, ' ').trim()
  // Not: selectors, paths, URLs, CSS values (`0 0 3px var(--x)`), identifiers (`MedicalClinic`, `toolkit.seo`)
  if (!/[a-z]{3}/i.test(plain) || /^(?:[.#[/@$]|https?:|:uno:|--)|[={};<>]|^\w+(?:[.:-]\w+)+$|\b\d+(?:px|rem|em|%)\b|var\(|^(?:[A-Z][a-z]+){2,}$/.test(plain))
    return false
  return /\s/.test(plain) || /^[A-Z][a-z]/.test(plain) || /[….!?]$/.test(plain)
}

function use(key, where) {
  if (!keys.has(key))
    keys.set(key, where)
}

/** The strings in a piece of TypeScript (a script, or an expression in a template) */
function scanCode(code, file, lineOffset = 0, exemptLines = new Set()) {
  const source = ts.createSourceFile(file, code, ts.ScriptTarget.Latest, true, ts.ScriptKind.TS)
  const lineOf = node => source.getLineAndCharacterOfPosition(node.getStart(source)).line
  const where = node => `${relative(root, file)}:${lineOf(node) + lineOffset + 1}`
  const exempt = node => exemptLines.has(lineOf(node)) || code.split('\n')[lineOf(node)]?.includes('i18n-exempt:')

  function calleeName(call) {
    const expression = call.expression
    // `i18n.t()`: the module as a namespace (dynamic imports), same as `t()`
    if (ts.isPropertyAccessExpression(expression) && expression.expression.getText(source) === 'i18n')
      return expression.name.text
    return ts.isIdentifier(expression) ? expression.text : ts.isPropertyAccessExpression(expression) ? `${expression.expression.getText(source)}.${expression.name.text}` : ''
  }

  const callsWithCode = /^(?:console\.\w+|Error|TypeError|.*querySelector(?:All)?|.*closest|.*matches|.*getAttribute|.*setAttribute|.*addEventListener|.*dispatchEvent|action|fetch|.*\.(?:includes|startsWith|endsWith|split|replace|join|test))$/

  // Where a string is not shown to an editor: imports, types, keys, comparisons, DOM and console calls
  function isCodeContext(node) {
    const parent = node.parent
    const isKey = ts.isPropertyAssignment(parent) && parent.name === node
    const isComparison = ts.isBinaryExpression(parent) && /[=!]==?/.test(parent.operatorToken.getText(source))
    if (isKey || isComparison || ts.isImportDeclaration(parent) || ts.isExportDeclaration(parent) || ts.isLiteralTypeNode(parent) || ts.isElementAccessExpression(parent) || ts.isCaseClause(parent))
      return true
    if (ts.isCallExpression(parent))
      return callsWithCode.test(calleeName(parent))
    if (ts.isNewExpression(parent))
      return callsWithCode.test(parent.expression.getText(source))
    return false
  }

  // t('key') and tc(count, 'one', 'other'): the keys must be plain strings
  function collectKeys(call) {
    const name = calleeName(call)
    const texts = name === 't' ? call.arguments.slice(0, 1) : call.arguments.slice(1, 3)
    for (const text of texts) {
      if (ts.isStringLiteral(text) || ts.isNoSubstitutionTemplateLiteral(text))
        use(text.text, where(text))
      else if (!exempt(text))
        problems.push(`${where(text)}  ${name}() needs a plain string, the key: ${text.getText(source)}`)
    }
    return name === 't' ? call.arguments.slice(1) : [call.arguments[0], ...call.arguments.slice(3)]
  }

  function checkLiteral(node) {
    const isLiteral = ts.isStringLiteral(node) || ts.isNoSubstitutionTemplateLiteral(node) || ts.isTemplateExpression(node)
    if (!isLiteral || exempt(node) || isCodeContext(node))
      return
    if ((ts.isStringLiteral(node) || ts.isNoSubstitutionTemplateLiteral(node)) && isProse(node.text))
      problems.push(`${where(node)}  ${JSON.stringify(node.text)} is not translated: t(${JSON.stringify(node.text)})`)
    // Around the variables: a word next to a space is text (`${title} sections`), `${id}-help` is not
    const around = ts.isTemplateExpression(node) ? [node.head.text, ...node.templateSpans.map(span => span.literal.text)].join(' ') : ''
    if (ts.isTemplateExpression(node) && /\s[a-z]{3,}|[a-z]{3,}\s/i.test(around) && !/[={};<>]|:uno:/.test(around))
      problems.push(`${where(node)}  ${node.getText(source)} is not translated: t('… {name} …', { name })`)
  }

  function visit(node) {
    if (ts.isCallExpression(node) && ['t', 'tc'].includes(calleeName(node))) {
      collectKeys(node).filter(Boolean).forEach(visit)
      return
    }
    checkLiteral(node)
    ts.forEachChild(node, visit)
  }

  visit(source)
}

/** A Vue template's AST: texts, attributes and the expressions in it */
function scanTemplate(ast, file) {
  const where = node => `${relative(root, file)}:${node.loc.start.line}`

  function checkProp(element, prop) {
    if (prop.type === 6 && prop.value) {
      if (element.tag === 'Translate' && prop.name === 'text')
        use(prop.value.content, where(prop))
      else if (textAttributes.has(prop.name) && isProse(prop.value.content))
        problems.push(`${where(prop)}  ${prop.name}="${prop.value.content}" is not translated: :${prop.name}="t('…')"`)
      return
    }
    if (prop.type !== 7 || !prop.exp?.content || prop.name === 'for' || prop.name === 'slot')
      return
    // <Translate :text="cond ? 'A' : 'B'">: the strings in it are keys
    if (element.tag === 'Translate' && prop.arg?.content === 'text') {
      for (const match of prop.exp.content.matchAll(/'((?:[^'\\]|\\.)*)'/g))
        use(match[1].replace(/\\'/g, '\''), where(prop))
      return
    }
    scanCode(`(${prop.exp.content})`, file, prop.loc.start.line - 1)
  }

  function checkNode(child, inCode) {
    if (child.type === 2 && !inCode && isProse(child.content))
      problems.push(`${where(child)}  "${child.content.trim()}" is not translated: {{ t('…') }} or <Translate>`)
    if (child.type === 5)
      scanCode(child.content.content, file, child.loc.start.line - 1)
    if (child.type === 1) {
      child.props.forEach(prop => checkProp(child, prop))
      walk(child, inCode || codeElements.has(child.tag))
    }
  }

  // An <!-- i18n-exempt: … --> comment exempts the element right after it
  function walk(node, inCode = false) {
    let exemptNext = false
    for (const child of node.children ?? []) {
      if (child.type === 3)
        exemptNext = child.content.includes('i18n-exempt:')
      else if (exemptNext)
        exemptNext = false
      else
        checkNode(child, inCode)
    }
  }

  walk(ast)
}

for (const file of files(join(root, 'app'), /\.(?:vue|ts)$/)) {
  const source = readFileSync(file, 'utf8')
  if (source.includes('i18n-exempt-file:') || file.endsWith('.d.ts') || file.endsWith('i18n.ts'))
    continue

  if (!file.endsWith('.vue')) {
    scanCode(source, file)
    continue
  }

  const { descriptor } = parse(source, { filename: file })
  for (const script of [descriptor.script, descriptor.scriptSetup].filter(Boolean))
    scanCode(script.content, file, script.loc.start.line - 1)
  if (descriptor.template?.ast)
    scanTemplate(descriptor.template.ast, file)
}

const phpLiteral = /'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)"/g
const phpUnquote = (text, quote) => quote === '\'' ? text.replace(/\\'/g, '\'').replace(/\\\\/g, '\\') : text
// Where a PHP string is not shown in the CP: logs, SQL, command lines
const phpCodeLine = /Craft::(?:info|warning|error|debug|trace)\(|->(?:addColumn|createTable|execute|where|andWhere|orWhere|having)\(|\bNOT NULL\b|\bDEFAULT\b/

/** A sentence in PHP: words with a space, nothing that looks like code or a command line */
function isPhpProse(text) {
  return isProse(text) && /[a-z]{3,}\s+[a-z]/i.test(text) && !/^\s*-|\s-[a-z_]+\b/.test(text)
}

for (const file of files(join(root, 'src'), /\.php$/)) {
  const source = readFileSync(file, 'utf8')
  if (source.includes('i18n-exempt-file:') || /\/(?:graphql|console|compat)\//.test(file))
    continue

  source.split('\n').forEach((line, index) => {
    const where = `${relative(root, file)}:${index + 1}`
    for (const match of line.matchAll(/Craft::t\(\s*'toolkit'\s*,\s*'((?:[^'\\]|\\.)*)'/g))
      use(phpUnquote(match[1], '\''), where)
    if (line.includes('i18n-exempt:') || /^\s*(?:\/\/|\*|\/\*)/.test(line) || phpCodeLine.test(line))
      return
    for (const match of line.matchAll(phpLiteral)) {
      const text = match[1] ?? match[2]
      const translated = /Craft::t\(\s*'(?:toolkit|app)'\s*,\s*$/.test(line.slice(0, match.index))
      if (!translated && isPhpProse(phpUnquote(text, match[0][0])))
        problems.push(`${where}  ${match[0].slice(0, 80)} is not translated: Craft::t('toolkit', …), or i18n-exempt: <reason>`)
    }
  })
}

// Each language: every key, nothing else, the same placeholders
const placeholders = text => [...text.matchAll(/\{(\w+)\}/g)].map(match => match[1]).sort().join(',')

for (const language of readdirSync(join(root, 'src/translations'))) {
  const path = join(root, 'src/translations', language, 'toolkit.json')
  const catalog = JSON.parse(readFileSync(path, 'utf8'))

  for (const [key, where] of keys) {
    if (!catalog[key])
      problems.push(`${relative(root, path)}  missing: ${JSON.stringify(key)} (${where})`)
    else if (placeholders(catalog[key]) !== placeholders(key))
      problems.push(`${relative(root, path)}  placeholders differ: ${JSON.stringify(key)} → ${JSON.stringify(catalog[key])}`)
  }
  for (const key of Object.keys(catalog)) {
    if (!keys.has(key))
      problems.push(`${relative(root, path)}  unused: ${JSON.stringify(key)}`)
  }

  if (write) {
    const next = Object.fromEntries([...keys.keys()].sort((a, b) => a.localeCompare(b)).map(key => [key, catalog[key] ?? '']))
    writeFileSync(path, `${JSON.stringify(next, null, 2)}\n`)
  }
}

if (problems.length) {
  console.error(`Translations (src/translations, AGENTS.md "Translations"):\n\n${problems.join('\n')}\n\n${problems.length} problem(s).`)
  process.exit(1)
}
