import { afterEach, describe, expect, it, vi } from 'vitest'
import { createScheduleBlock } from './api'
import {
  buildSlices, copyFailureMessage, copyScheduleBlock, dayStats, donutGeometry, endMinuteOptions, formatDuration, formatTimeRange,
  initialScheduleForm, scheduleFormReducer, startMinuteOptions, titleSuggestions, visibleDayStats, weekdayAccessibilityLabel,
} from './schedule'
import type { ScheduleBlock } from './types'

vi.mock('./api', () => ({ createScheduleBlock: vi.fn() }))
afterEach(() => vi.resetAllMocks())

let nextId = 1
const block = (title: string, start: number, end: number, over: Partial<ScheduleBlock> = {}): ScheduleBlock =>
  ({
    id: nextId++, title, day_of_week: 1, start_minute: start, end_minute: end, duration_minutes: end - start,
    task_id: null, notify_at_start: false, ...over,
  }) as ScheduleBlock

describe('時刻', () => {
  it('24:00 まで書ける。0 の単位は出さない', () => {
    expect(formatTimeRange(9 * 60, 1440)).toBe('9:00〜24:00')
    expect([formatDuration(45), formatDuration(120), formatDuration(90)]).toEqual(['45分', '2時間', '1時間30分'])
  })

  it('選択肢は 15 分刻み。終わりは、始まりより後だけ', () => {
    expect(startMinuteOptions().at(-1)).toBe(23 * 60 + 45)
    expect(endMinuteOptions(23 * 60 + 45)).toEqual([1440])
  })
})

describe('色と合計', () => {
  it('同じ名前は同じ色。9 種類目からは、色を増やさず模様を重ねる', () => {
    const names = [...'ABCDEFGHI']
    const slices = buildSlices([...names.map((n, i) => block(n, i * 60, i * 60 + 30)), block(' A ', 1000, 1060)])
    expect(slices.map((s) => s.colorIndex)).toEqual([0, 1, 2, 3, 4, 5, 6, 7, 0, 0])
    expect(slices.map((s) => s.patternLevel)).toEqual([0, 0, 0, 0, 0, 0, 0, 0, 1, 0])
  })

  it('睡眠と昼寝を合わせ、運動は名前の一部でも数える。スキマは通知の指定で数える', () => {
    const stats = dayStats([
      block('睡眠', 0, 420), block('昼寝（30分）', 780, 810), block('朝ジム', 420, 480), block('移動', 480, 510, { notify_at_start: true }),
    ])
    expect(stats).toEqual({ planned: 540, sleep: 450, exercise: 60, notify: 30 })
    expect(visibleDayStats({ ...stats, exercise: 0 }).map((s) => s.key)).toEqual(['sleep', 'notify'])
    expect(weekdayAccessibilityLabel(1, stats)).toBe('月曜、空き 15時間、睡眠 7時間30分、運動 1時間、スキマ 30分')
  })
})

describe('予定のフォーム', () => {
  it('続けて登録するとき、1 日の終わりを越えない', () => {
    expect(initialScheduleForm(1440)).toMatchObject({ startMinute: 1425, endMinute: 1440 })
  })

  it('始まりを終わりより後にしたら、終わりを 1 時間後にずらす', () => {
    const form = initialScheduleForm(540)
    expect(scheduleFormReducer(form, { type: 'setStart', minute: 570 })).toMatchObject({ startMinute: 570, endMinute: 600 })
    expect(scheduleFormReducer(form, { type: 'setStart', minute: 700 })).toMatchObject({ startMinute: 700, endMinute: 760 })
  })

  it('やりたいことを選んだら、名前が空のときだけ写す', () => {
    const form = initialScheduleForm()
    expect(scheduleFormReducer(form, { type: 'setTask', taskId: 1, taskTitle: '英語' }).title).toBe('英語')
    expect(scheduleFormReducer({ ...form, title: '朝' }, { type: 'setTask', taskId: 1, taskTitle: '英語' }).title).toBe('朝')
  })

  it('候補は、打った文字を含むもの。同じものは出さない', () => {
    const presets = ['睡眠', '仕事', '仕事（在宅）'].map((label, id) => ({ id, label, is_default: true }))
    expect(titleSuggestions(presets as never, '仕事').map((p) => p.label)).toEqual(['仕事（在宅）'])
    expect(titleSuggestions(presets as never, ' ')).toHaveLength(3)
  })

  it('ほかの曜日へのコピーは、失敗した曜日だけを知らせる', async () => {
    vi.mocked(createScheduleBlock).mockImplementation(async (input) => {
      if (input.day_of_week === 3) throw new Error('重複')
      return {} as never
    })
    const failed = await copyScheduleBlock(block('仕事', 540, 600), [2, 3, 4])
    expect(failed).toEqual([3])
    expect(createScheduleBlock).toHaveBeenCalledTimes(3)
    expect(copyFailureMessage(failed)).toContain('水曜は')
  })
})

describe('円グラフ', () => {
  it('0 時を上にして時計回り。12 時間を超える予定は、大きい側の弧で描く', () => {
    const g = donutGeometry(100, 100, 50, 30)
    const [x, y] = g.pointOf(g.angleOf(0), 50)
    expect([Math.round(x), Math.round(y)]).toEqual([100, 50])
    expect(Math.round(g.pointOf(g.angleOf(360), 50)[0])).toBe(150)
    expect(g.slicePath(0, 800)).toContain('A 50 50 0 1 1')
    expect(g.slicePath(0, 600)).toContain('A 50 50 0 0 1')
  })
})
