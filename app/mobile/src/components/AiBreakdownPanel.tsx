import { useState } from 'react'
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ionicons } from '@expo/vector-icons'
import { createSubtasks, suggestAiBreakdown } from '@shared/api'
import { errorMessage } from '@shared/api-client'
import { allStepKeys, countSubtasks, selectedSubtasks, stepKey, toggleStep } from '@shared/aiBreakdown'
import { AI_BREAKDOWN, COMMON } from '@shared/copy'
import { invalidate, invalidates, queries, queryKeys } from '@shared/queries'
import type { AiBreakdownStep } from '@shared/types'
import { ErrorText, Hint, PrimaryButton, SecondaryButton, TextField } from './ui'
import { colors } from '../theme'

/**
 * AI によるタスク分解（README 6.7節）。Web の components/AiBreakdownPanel.tsx と同じ振る舞い。
 * 補足を書いて案を作り、使うものを選んで子タスクとして足す。案は保存しない（閉じれば消える）。
 */
export function AiBreakdownPanel({
  taskId,
  onClose,
  testIDPrefix,
}: {
  taskId: number
  onClose: () => void
  testIDPrefix: string
}) {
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

  const remaining = status?.remaining ?? 0
  const busy = suggest.isPending || apply.isPending

  return (
    <View style={styles.container}>
      <Hint>{AI_BREAKDOWN.description}</Hint>
      <TextField
        value={hint}
        onChangeText={setHint}
        placeholder={AI_BREAKDOWN.hintPlaceholder}
        accessibilityLabel={AI_BREAKDOWN.hintLabel}
        maxLength={200}
        editable={!busy}
        testID={`${testIDPrefix}-hint`}
      />
      <View style={styles.actions}>
        <PrimaryButton
          title={steps ? AI_BREAKDOWN.regenerate : AI_BREAKDOWN.generate}
          onPress={() => suggest.mutate()}
          disabled={busy || remaining === 0}
          testID={`${testIDPrefix}-generate`}
          style={styles.button}
        />
        <SecondaryButton title={COMMON.close} onPress={onClose} style={styles.button} />
      </View>
      {status && (
        <Hint>{remaining > 0 ? AI_BREAKDOWN.remaining(remaining, status.limit) : AI_BREAKDOWN.noneLeft}</Hint>
      )}
      {suggest.isPending && (
        <View style={styles.loading}>
          <ActivityIndicator />
          <Hint>{AI_BREAKDOWN.generating}</Hint>
        </View>
      )}
      <ErrorText>{suggest.isError ? errorMessage(suggest.error, AI_BREAKDOWN.failed) : null}</ErrorText>

      {steps && !suggest.isPending && (
        <View>
          {steps.map((step, i) => (
            <View key={stepKey(i)}>
              <StepCheckbox
                label={step.title}
                minutes={step.duration_minutes}
                checked={selected.has(stepKey(i))}
                onPress={() => setSelected((s) => toggleStep(s, steps, stepKey(i)))}
                testID={`${testIDPrefix}-step-${i}`}
              />
              {step.children.map((child, j) => (
                <View key={stepKey(i, j)} style={styles.child}>
                  <StepCheckbox
                    label={child.title}
                    minutes={child.duration_minutes}
                    checked={selected.has(stepKey(i, j))}
                    onPress={() => setSelected((s) => toggleStep(s, steps, stepKey(i, j)))}
                    testID={`${testIDPrefix}-step-${i}-${j}`}
                  />
                </View>
              ))}
            </View>
          ))}
          <PrimaryButton
            title={AI_BREAKDOWN.apply(countSubtasks(items))}
            onPress={() => apply.mutate()}
            disabled={busy || items.length === 0}
            testID={`${testIDPrefix}-apply`}
            style={styles.apply}
          />
          <ErrorText>{apply.isError ? errorMessage(apply.error, AI_BREAKDOWN.applyFailed) : null}</ErrorText>
        </View>
      )}
      <Hint>{AI_BREAKDOWN.privacy}</Hint>
    </View>
  )
}

function StepCheckbox({
  label,
  minutes,
  checked,
  onPress,
  testID,
}: {
  label: string
  minutes: number | null
  checked: boolean
  onPress: () => void
  testID: string
}) {
  return (
    <Pressable
      style={styles.item}
      onPress={onPress}
      accessibilityRole="checkbox"
      accessibilityState={{ checked }}
      testID={testID}
    >
      <Ionicons name={checked ? 'checkbox' : 'square-outline'} size={20} color={checked ? colors.accent : colors.textMuted} />
      <Text style={styles.itemTitle}>{label}</Text>
      {minutes !== null && <Text style={styles.minutes}>{AI_BREAKDOWN.minutes(minutes)}</Text>}
    </Pressable>
  )
}

const styles = StyleSheet.create({
  container: {
    marginTop: 4,
    marginBottom: 12,
    padding: 12,
    gap: 8,
    borderWidth: 1,
    borderColor: colors.accent,
    borderRadius: 12,
    backgroundColor: colors.accentBg,
  },
  actions: { flexDirection: 'row', gap: 8 },
  button: { flex: 1, paddingVertical: 10 },
  loading: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  item: { flexDirection: 'row', alignItems: 'flex-start', gap: 8, paddingVertical: 6 },
  itemTitle: { flex: 1, fontSize: 15, color: colors.text },
  minutes: { fontSize: 13, color: colors.textMuted },
  child: { marginLeft: 28 },
  apply: { marginTop: 8 },
})
