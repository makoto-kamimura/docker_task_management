/**
 * AI の分解の案から、利用者が選んだものを API の入力にする（README 6.7節）。
 * Web とモバイルで同じ規則にするため、ここに置く（npm パッケージを import しない）。
 *
 * 選択のキーは、子が "0"・"1"…、孫が "0.0"・"0.1"…。孫は、親の子も選んだときだけ足す。
 */
import type { AiBreakdownStep, SubtaskItemInput } from './types'

export function stepKey(index: number, childIndex?: number): string {
  return childIndex === undefined ? String(index) : `${index}.${childIndex}`
}

/** 案のすべてのキー（最初はすべて選んだ状態にする） */
export function allStepKeys(steps: AiBreakdownStep[]): string[] {
  return steps.flatMap((step, i) => [stepKey(i), ...step.children.map((_, j) => stepKey(i, j))])
}

/** 子の選択を切り替える。子を外すと孫も外し、子を選ぶと孫もすべて選ぶ */
export function toggleStep(selected: ReadonlySet<string>, steps: AiBreakdownStep[], key: string): Set<string> {
  const next = new Set(selected)
  const [i, j] = key.split('.').map(Number)
  const step = steps[i!]
  if (!step) return next
  if (j !== undefined) {
    if (next.has(key)) next.delete(key)
    else {
      next.add(key)
      next.add(stepKey(i!))
    }
    return next
  }
  const on = !next.has(key)
  for (const k of [key, ...step.children.map((_, c) => stepKey(i!, c))]) {
    if (on) next.add(k)
    else next.delete(k)
  }
  return next
}

export function selectedSubtasks(steps: AiBreakdownStep[], selected: ReadonlySet<string>): SubtaskItemInput[] {
  return steps.flatMap((step, i) => {
    if (!selected.has(stepKey(i))) return []
    const children = step.children
      .filter((_, j) => selected.has(stepKey(i, j)))
      .map((c) => ({ title: c.title, duration_minutes: c.duration_minutes }))
    return [{ title: step.title, duration_minutes: step.duration_minutes, ...(children.length > 0 ? { children } : {}) }]
  })
}

/** 足す件数（子と孫の合計） */
export function countSubtasks(items: SubtaskItemInput[]): number {
  return items.reduce((n, item) => n + 1 + (item.children?.length ?? 0), 0)
}
