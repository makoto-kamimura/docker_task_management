import { useQuery } from '@tanstack/react-query'
import { queries } from '@shared/queries'

/** AI の分解を使えるか（キーがない・回数が 0 の設定なら、ボタンごと出さない。README 6.7節）。Web の lib/useAiBreakdownEnabled.ts と同じ */
export function useAiBreakdownEnabled(): boolean {
  const { data } = useQuery({ ...queries.aiBreakdownStatus(), staleTime: 60_000 })
  return data?.enabled ?? false
}
