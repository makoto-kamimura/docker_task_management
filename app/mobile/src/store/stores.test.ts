import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { queryClient } from '../lib/query-client'
import { syncAuthToWatch } from '../watch/sync'
import { useAuthStore } from './auth-store'
import { useSessionStore } from './session-store'
import { useTimerStore } from './timer-store'

const h = vi.hoisted(() => ({ store: new Map<string, string>() }))
vi.mock('expo-secure-store', () => ({
  getItemAsync: async (k: string) => h.store.get(k) ?? null,
  setItemAsync: async (k: string, v: string) => void h.store.set(k, v),
  deleteItemAsync: async (k: string) => void h.store.delete(k),
}))
vi.mock('../watch/sync', () => ({ syncAuthToWatch: vi.fn() }))

const KEY = 'life-compass-token'

beforeEach(() => {
  h.store.clear()
  vi.mocked(syncAuthToWatch).mockClear()
})
afterEach(() => vi.useRealTimers())

describe('ログインの状態', () => {
  it('起動したとき、端末に残したトークンを戻し、Watch にも伝える', async () => {
    h.store.set(KEY, 't1')
    await useAuthStore.getState().hydrate()
    expect(useAuthStore.getState()).toMatchObject({ token: 't1', isHydrated: true })
    expect(syncAuthToWatch).toHaveBeenCalledWith('t1')
  })

  it('ログアウトすると、端末・取得済みのデータ・Watch のすべてから消す', async () => {
    await useAuthStore.getState().setToken('t1')
    queryClient.setQueryData(['tasks'], ['前の人のデータ'])
    await useAuthStore.getState().clearToken()
    expect(h.store.has(KEY)).toBe(false)
    expect(useAuthStore.getState().token).toBeNull()
    expect(queryClient.getQueryData(['tasks'])).toBeUndefined()
    expect(syncAuthToWatch).toHaveBeenLastCalledWith(null)
  })
})

describe('時間の計測', () => {
  it('隙間時間は、最初の一歩からだけ測り始める。続けるときは測り直す', () => {
    vi.useFakeTimers({ now: Date.parse('2026-12-25T00:00:00Z') })
    useSessionStore.getState().startIfIdle()
    const first = useSessionStore.getState().startedAt
    vi.advanceTimersByTime(60_000)
    useSessionStore.getState().startIfIdle()
    expect(useSessionStore.getState().startedAt).toBe(first)
    useSessionStore.getState().restart()
    expect(useSessionStore.getState().startedAt).not.toBe(first)
  })

  it('「終了する」を 2 回押しても、最初に押した時刻を保つ', () => {
    vi.useFakeTimers({ now: 1000 })
    useTimerStore.getState().start({ id: 1, title: 'a', durationMinutes: 15 })
    useTimerStore.getState().stop()
    vi.advanceTimersByTime(5000)
    useTimerStore.getState().stop()
    expect(useTimerStore.getState().stoppedAt).toBe(1000)
  })
})
