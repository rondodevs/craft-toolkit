import type { OpeningHours } from './OpeningHoursRow.vue'

export function hasIncompleteHours(schedule: OpeningHours[]): boolean {
  return schedule.some(({ days, opens, closes, allDay }) => {
    const started = days.length > 0 || opens || closes || allDay
    return Boolean(started && (!days.length || (!allDay && (!opens || !closes || opens === closes))))
  })
}
