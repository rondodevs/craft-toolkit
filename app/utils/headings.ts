import type { InjectionKey } from 'vue'

/** The heading level of a ScreenSection's title, set by the screen around it */
export const sectionHeadingLevelKey: InjectionKey<2 | 3> = Symbol('sectionHeadingLevel')
