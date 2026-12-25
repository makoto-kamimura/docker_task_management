import { describe, expect, it } from 'vitest'
import {
  PROFILE_FIELDS, ageOn, draftToProfileInput, entriesOf, formatProfileValue, futureResumeRows, goalNode, goalSteps, hasAnyProfileValue,
  initialEntryForm, previewProfile, profileToDraft, yearOptions,
} from './resume'
import type { ResumeEntry, ResumeProfile, Task } from './types'

const entry = (id: number, year: number, month: number | null, over: Partial<ResumeEntry> = {}): ResumeEntry =>
  ({ id, year, month, kind: 'work', timeline: 'current', content: '', task_id: null, ...over }) as ResumeEntry
const emptyProfile = Object.fromEntries(PROFILE_FIELDS.map((f) => [f.key, null])) as unknown as ResumeProfile
const now = new Date(2026, 11, 25)

describe('履歴書の行', () => {
  const entries = [entry(1, 2020, 4), entry(2, 2020, null), entry(3, 2030, null, { timeline: 'future' }), entry(4, 2016, 4, { kind: 'license' })]

  it('古い順に並べ、月のない行はその年の先頭に置く', () => {
    expect(entriesOf(entries, 'current', ['work']).map((e) => e.id)).toEqual([2, 1])
  })

  it('将来の履歴書は、今の行に将来の行を差し込む', () => {
    expect(futureResumeRows(entries, ['work']).map((e) => e.id)).toEqual([2, 1, 3])
  })

  it('将来の行は来年から、年は今年から先を選べる', () => {
    expect(initialEntryForm('future', 'work', now)).toMatchObject({ year: 2027, month: null })
    expect(initialEntryForm('current', 'work', now)).toMatchObject({ year: 2026, month: 12 })
    expect(yearOptions('future', now)[0]).toBe(2026)
    expect(yearOptions('current', now)[0]).toBe(2026)
  })

  it('将来の行に、目標までのタスクを並べる', () => {
    const tasks = [{ id: 1, parent_id: null }, { id: 2, parent_id: 1 }, { id: 3, parent_id: 2 }] as Task[]
    const node = goalNode(entry(9, 2030, null, { task_id: 1 }), tasks)
    expect(goalSteps(node!).map((n) => n.task.id)).toEqual([2, 3])
    expect(goalNode(entry(9, 2030, null, { task_id: 99 }), tasks)).toBeNull()
  })
})

describe('個人情報', () => {
  it('満年齢は、誕生日の当日に増える', () => {
    expect(ageOn('1990-12-25', now)).toBe(36)
    expect(ageOn('1990-12-26', now)).toBe(35)
    expect(ageOn('平成2年', now)).toBeNull()
  })

  it('入力欄との行き来で、値の型を保つ。空欄は「消す」になる', () => {
    const profile = { ...emptyProfile, name: '山田', commute_minutes: 45, has_spouse: false }
    expect(draftToProfileInput(profileToDraft(profile))).toEqual(profile)
    expect(hasAnyProfileValue(profile)).toBe(true)
    expect(hasAnyProfileValue(emptyProfile)).toBe(false)
  })

  it('見本では、数として読めない入力を空欄にする', () => {
    expect(previewProfile({ ...profileToDraft(emptyProfile), commute_minutes: 'abc' }).commute_minutes).toBeNull()
  })

  it('表示: 未入力・有無・単位', () => {
    const field = (key: string) => PROFILE_FIELDS.find((f) => f.key === key)!
    expect(formatProfileValue(field('name'), null)).toBe('未入力')
    expect(formatProfileValue(field('has_spouse'), false)).toBe('無')
    expect(formatProfileValue(field('commute_minutes'), 45)).toBe('45分')
    expect(formatProfileValue(field('birth_date'), '1990-04-01', now)).toBe('1990年4月1日（満36歳）')
  })
})
