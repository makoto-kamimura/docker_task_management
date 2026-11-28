import { useState, type SubmitEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Sparkles } from 'lucide-react'
import { createSubtasks, suggestAiBreakdown } from '@shared/api'
import { errorMessage } from '@shared/api-client'
import { allStepKeys, countSubtasks, selectedSubtasks, stepKey, toggleStep } from '@shared/aiBreakdown'
import { AI_BREAKDOWN, COMMON } from '@shared/copy'
import { invalidate, invalidates, queries, queryKeys } from '@shared/queries'
import type { AiBreakdownStep } from '@shared/types'

/** 「AIで分解」のボタン。押すと下にパネルを開く */
export function AiBreakdownButton({ onClick }: { onClick: () => void }) {
  return (
    <button className="tree-action leaf-with-icon" type="button" onClick={onClick}>
      <Sparkles size={14} aria-hidden="true" />
      {AI_BREAKDOWN.open}
    </button>
  )
}

/**
 * AI によるタスク分解（README 6.7節）。補足を書いて案を作り、使うものを選んで子タスクとして足す。
 * 案は保存しない（閉じれば消える）。
 */
export function AiBreakdownPanel({ taskId, onClose }: { taskId: number; onClose: () => void }) {
  const queryClient = useQueryClient()
  const { data: status } = useQuery(queries.aiBreakdownStatus())
  const [hint, setHint] = useState('')
  const [steps, setSteps] = useState<AiBreakdownStep[] | null>(null)
  const [selected, setSelected] = useState<Set<string>>(new Set())

  const suggest = useMutation({
    mutationFn: () => suggestAiBreakdown(taskId, hint.trim() || undefined),
    onSuccess: (res) => {
      setSteps(res.data.steps)
      setSelected(new Set(allStepKeys(res.data.steps)))
      queryClient.setQueryData(queryKeys.aiBreakdown, { enabled: true, ...res.meta })
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: queryKeys.aiBreakdown }),
  })

  const items = steps ? selectedSubtasks(steps, selected) : []
  const apply = useMutation({
    mutationFn: () => createSubtasks(taskId, items),
    onSuccess: () => {
      invalidate(queryClient, invalidates.task)
      onClose()
    },
  })

  function handleSuggest(event: SubmitEvent) {
    event.preventDefault()
    suggest.mutate()
  }

  const remaining = status?.remaining ?? 0
  const busy = suggest.isPending || apply.isPending

  return (
    <div className="ai-breakdown">
      <p className="hint-text">{AI_BREAKDOWN.description}</p>
      <form className="subtask-form" onSubmit={handleSuggest}>
        <input
          value={hint}
          onChange={(e) => setHint(e.target.value)}
          placeholder={AI_BREAKDOWN.hintPlaceholder}
          aria-label={AI_BREAKDOWN.hintLabel}
          maxLength={200}
          disabled={busy}
        />
        <button className="button" type="submit" disabled={busy || remaining === 0}>
          {steps ? AI_BREAKDOWN.regenerate : AI_BREAKDOWN.generate}
        </button>
        <button className="button-secondary" type="button" onClick={onClose}>
          {COMMON.close}
        </button>
      </form>
      {status && (
        <p className="hint-text">
          {remaining > 0 ? AI_BREAKDOWN.remaining(remaining, status.limit) : AI_BREAKDOWN.noneLeft}
        </p>
      )}
      {suggest.isPending && <p className="hint-text">{AI_BREAKDOWN.generating}</p>}
      {suggest.isError && <p className="error-text">{errorMessage(suggest.error, AI_BREAKDOWN.failed)}</p>}

      {steps && !suggest.isPending && (
        <>
          <ul className="ai-breakdown-list">
            {steps.map((step, i) => (
              <li key={stepKey(i)}>
                <StepCheckbox
                  label={step.title}
                  minutes={step.duration_minutes}
                  checked={selected.has(stepKey(i))}
                  onChange={() => setSelected((s) => toggleStep(s, steps, stepKey(i)))}
                />
                {step.children.length > 0 && (
                  <ul className="ai-breakdown-children">
                    {step.children.map((child, j) => (
                      <li key={stepKey(i, j)}>
                        <StepCheckbox
                          label={child.title}
                          minutes={child.duration_minutes}
                          checked={selected.has(stepKey(i, j))}
                          onChange={() => setSelected((s) => toggleStep(s, steps, stepKey(i, j)))}
                        />
                      </li>
                    ))}
                  </ul>
                )}
              </li>
            ))}
          </ul>
          <div className="button-row ai-breakdown-actions">
            <button className="button" type="button" onClick={() => apply.mutate()} disabled={busy || items.length === 0}>
              {AI_BREAKDOWN.apply(countSubtasks(items))}
            </button>
          </div>
          {apply.isError && <p className="error-text">{errorMessage(apply.error, AI_BREAKDOWN.applyFailed)}</p>}
        </>
      )}
      <p className="hint-text muted-text">{AI_BREAKDOWN.privacy}</p>
    </div>
  )
}

function StepCheckbox({
  label,
  minutes,
  checked,
  onChange,
}: {
  label: string
  minutes: number | null
  checked: boolean
  onChange: () => void
}) {
  return (
    <label className="ai-breakdown-item">
      <input type="checkbox" checked={checked} onChange={onChange} />
      <span>{label}</span>
      {minutes !== null && <span className="muted-text">{AI_BREAKDOWN.minutes(minutes)}</span>}
    </label>
  )
}
