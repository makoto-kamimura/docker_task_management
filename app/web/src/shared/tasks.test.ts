import { describe, expect, it } from 'vitest'
import { buildBreakdownItems, buildTaskTree, canAddChild, findBreakdownItem, flattenTaskTree, isStepLeaf, rankTasks } from './tasks'
import { durationOf, formatClock, timerSnapshot } from './timer'
import { sessionSnapshot } from './today'
import type { Task } from './types'

const task = (id: number, parent_id: number | null = null, over: Partial<Task> = {}): Task =>
  ({ id, parent_id, title: `t${id}`, needs_breakdown: false, rating: 1000, duration_minutes: null, ...over }) as Task

describe('やりたいことのツリー', () => {
  it('親から順に並べる。親が一覧になければ、いちばん上に置く', () => {
    const rows = flattenTaskTree(buildTaskTree([task(1), task(2), task(3, 1), task(4, 3), task(5, 99)]))
    expect(rows.map((n) => [n.task.id, n.depth])).toEqual([[1, 1], [3, 2], [4, 3], [2, 1], [5, 1]])
  })

  it('5 階層まで。子のない「やりたいこと」そのものは、今日の一歩にしない', () => {
    const rows = flattenTaskTree(buildTaskTree([task(1), task(2, 1), task(3, 2), task(4, 3), task(5, 4), task(6)]))
    const of = (id: number) => rows.find((n) => n.task.id === id)!
    expect([canAddChild(of(4)), canAddChild(of(5))]).toEqual([true, false])
    expect([isStepLeaf(of(5)), isStepLeaf(of(4)), isStepLeaf(of(6))]).toEqual([true, false, false])
  })

  it('分解待ちは、指した 1 件。取り直せていなければ先頭で代用する', () => {
    const tasks = [task(1, null, { needs_breakdown: true }), task(2, 1), task(3, null, { needs_breakdown: true })]
    expect(buildBreakdownItems(tasks).map((i) => i.children.length)).toEqual([1, 0])
    expect(findBreakdownItem(tasks, 3)?.task.id).toBe(3)
    expect(findBreakdownItem(tasks, 99)?.task.id).toBe(1)
    expect(findBreakdownItem([], 1)).toBeNull()
  })

  it('並べ替えても、元の一覧は変えない', () => {
    const tasks = [task(1, null, { rating: 900 }), task(2, null, { rating: 1100 })]
    expect(rankTasks(tasks).map((t) => t.id)).toEqual([2, 1])
    expect(tasks.map((t) => t.id)).toEqual([1, 2])
  })
})

describe('タイマー', () => {
  const start = '2026-12-25T00:00:00Z'
  const after = (seconds: number) => Date.parse(start) + seconds * 1000

  it('開始時刻との差で求め、時間を使い切ったら終わる', () => {
    expect(timerSnapshot(start, 15, null, after(60))).toEqual({ remainingSeconds: 840, elapsedSeconds: 60, isFinished: false })
    expect(timerSnapshot(start, 15, null, after(3600))).toEqual({ remainingSeconds: 0, elapsedSeconds: 900, isFinished: true })
  })

  it('途中で終えたら、その時点で止まる。時計が戻っても負にしない', () => {
    expect(timerSnapshot(start, 15, after(60), after(600))).toMatchObject({ elapsedSeconds: 60, isFinished: true })
    expect(timerSnapshot(start, 15, null, after(-10)).elapsedSeconds).toBe(0)
  })

  it('長さが未設定なら 15 分。隙間時間も 15 分で区切る', () => {
    expect(durationOf(task(1))).toBe(15)
    expect(sessionSnapshot(start, after(899)).isOver).toBe(false)
    expect(sessionSnapshot(start, after(900))).toEqual({ remainingSeconds: 0, isOver: true })
    expect(formatClock(65)).toBe('01:05')
  })
})
