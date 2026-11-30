import type { StatusTone } from '~/components/atoms/StatusLine.vue'
import type { ActionResult } from '~/utils/action'

export interface ActionStatus {
  message: string
  error: boolean
  tone?: StatusTone
}

interface AsyncActionOptions {
  /** Asked with confirm() first; the action doesn't run on Cancel */
  confirm?: string | (() => string)
  idle?: string
  pending?: string
}

/** A button's action: pending while it runs, and its last message as the status line */
export function useAsyncAction<T = Record<string, unknown>>(
  name: MaybeRefOrGetter<string>,
  options: AsyncActionOptions = {},
) {
  const pending = ref(false)
  const status = ref<ActionStatus>({ message: options.idle ?? t('ready'), error: false })
  const result = shallowRef<ActionResult<T>>()

  async function run(data?: unknown): Promise<ActionResult<T> | undefined> {
    if (pending.value)
      return

    const question = typeof options.confirm === 'function' ? options.confirm() : options.confirm

    // The browser's own dialog, as Craft uses for its destructive actions
    // eslint-disable-next-line no-alert
    if (question && !window.confirm(question))
      return

    pending.value = true
    status.value = { message: options.pending ?? t('working…'), error: false, tone: 'pending' }
    result.value = await action<T>(toValue(name), data)
    status.value = { message: result.value.message || (result.value.ok ? t('done') : t('failed')), error: !result.value.ok, tone: result.value.ok ? 'success' : 'error' }
    pending.value = false

    return result.value
  }

  return { run, pending, status, result }
}
