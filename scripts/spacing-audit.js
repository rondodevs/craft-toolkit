/**
 * Spacing audit for the Toolkit's CP screens, the check `scripts/check-spacing.mjs` can't do:
 * it measures the real distances in the browser. Paste it in the console of any CP page as an
 * administrator, then run `await tkAuditAll()`: it opens every Toolkit screen in a hidden frame,
 * opens each of their dialogs, and lists every distance that isn't on the scale (AGENTS.md,
 * "Toolkit UI"). Run it before merging a change to the CP app's layout: the answer must be
 * "0 off" everywhere.
 */

window.tkAudit = (scope = document) => {
  const stacks = '.toolkitStack, .toolkitScreenBody, .toolkitSectionBody, .toolkitDisclosureBody, .toolkitTabPanel, .toolkitDialogBody, [data-tk-app] form:not(.toolkitInline), [data-toolkit-dialog] form:not(.toolkitInline)'
  const blocks = 'div, form, section, header, p, ul, ol, dl, table, fieldset, details, pre, nav, .field'
  const notWrappers = `${stacks}, .field, .heading, .input, .instructions, .toolkitCallout, .toolkitTableRegion`
  const rem = Number.parseFloat(getComputedStyle(document.documentElement).fontSize)
  const steps = [1.5 * rem, 2.25 * rem]
  const issues = []
  let pairs = 0

  const visible = el => el.getClientRects().length > 0 && el.offsetHeight > 0 && !['absolute', 'fixed'].includes(getComputedStyle(el).position)
  const name = el => el.tagName.toLowerCase() + (typeof el.className === 'string' && el.className ? `.${el.className.trim().split(/\s+/).filter(c => !c.startsWith('tk-') && !c.startsWith(':')).slice(0, 2).join('.')}` : '')
  const gap = (a, b) => Math.round(b.getBoundingClientRect().top - a.getBoundingClientRect().bottom)

  // Each pair of consecutive blocks: `check` says whether the gap between them is right
  function measure(container, children, check, note = '') {
    for (let i = 1; i < children.length; i++) {
      const distance = gap(children[i - 1], children[i])
      pairs++
      if (!check(distance))
        issues.push(`${distance}px${note}  ${name(container)}: ${name(children[i - 1])} -> ${name(children[i])}`)
    }
  }

  for (const stack of scope.querySelectorAll(stacks)) {
    if (!stack.getClientRects().length)
      continue
    const children = [...stack.children].filter(visible)
    measure(stack, children, distance => steps.some(step => Math.abs(step - distance) <= 1))

    // A plain wrapper inside a stack: its blocks must not touch each other
    for (const wrapper of children.filter(el => getComputedStyle(el).display === 'block' && !el.matches(notWrappers))) {
      const inner = [...wrapper.children].filter(el => visible(el) && el.matches(blocks) && getComputedStyle(el).display !== 'inline')
      measure(wrapper, inner, distance => distance < 0 || distance >= 8, ' (touching)')
    }
  }

  for (const header of scope.querySelectorAll('.toolkitSection > .sectionHeader')) {
    if (header.getClientRects().length && header.nextElementSibling?.offsetHeight)
      measure(header.parentElement, [header, header.nextElementSibling], distance => Math.abs(distance - 0.75 * rem) <= 1, ' (title to content)')
  }

  return { pairs, issues }
}

window.tkAuditAll = async (pages = [
  ...['health', 'site-config', 'frontend', 'kv-cache', 'cloudflare', 'uploads', 'average-color', 'streaming-video', 'unused-assets', 'block-presets', 'block-preview', 'seo', 'redirect'].map(id => `/admin/toolkit/${id}`),
  '/admin/toolkit-redirects',
  '/admin/toolkit-static-labels',
  '/admin/toolkit-org-schema',
]) => {
  const sleep = ms => new Promise(resolve => setTimeout(resolve, ms))
  const report = (label, { pairs, issues }) => console.log(`${label}: ${pairs} measured, ${issues.length} off`, ...issues.map(issue => `\n  ${issue}`))
  let off = 0

  async function auditDialogs(win) {
    // Only buttons that say they open a dialog: any other one could run an action (reorder,
    // purge…). "View Cache Rules" calls Cloudflare's API, so it's left out.
    for (const button of win.document.querySelectorAll('[data-tk-app] [aria-haspopup="dialog"]')) {
      if (!button.offsetParent || button.disabled || button.textContent.includes('Cache Rules'))
        continue
      const before = win.document.querySelectorAll('[data-toolkit-dialog]').length
      button.click()
      await sleep(700)
      const dialogs = win.document.querySelectorAll('[data-toolkit-dialog]')
      if (dialogs.length === before)
        continue
      const dialog = [...dialogs].at(-1)
      const result = win.tkAudit(dialog)
      off += result.issues.length
      report(`  dialog "${button.textContent.trim()}"`, result)
      ;[...dialog.querySelectorAll('button')].find(close => close.textContent.trim() === 'Close')?.click()
      await sleep(250)
    }
  }

  for (const path of pages) {
    const frame = document.createElement('iframe')
    frame.style.cssText = 'position:fixed;inset:0 auto auto 0;width:1280px;height:900px;opacity:0;pointer-events:none;z-index:-1'
    frame.src = path
    document.body.append(frame)
    await new Promise(resolve => frame.onload = resolve)
    await sleep(2000)

    const win = frame.contentWindow
    win.eval(`window.tkAudit = ${window.tkAudit.toString()}`)
    const result = win.tkAudit(win.document)
    off += result.issues.length
    report(path, result)
    await auditDialogs(win)
    frame.remove()
  }

  console.log(off ? `${off} distance(s) off the scale` : 'Every distance is on the scale')
  return off
}
