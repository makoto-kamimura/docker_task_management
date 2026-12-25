import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { configureApiClient } from '@shared/api-client'
import { COMPARE, TIMER, TODAY } from '@shared/copy'
import { useSessionStore } from '../store/session-store'
import { useTimerStore } from '../store/timer-store'
import { DashboardPage } from './DashboardPage'
import { TimerPage } from './TimerPage'
import { TodayPage } from './TodayPage'

const task = (id: number, title: string) => ({ id, title, parent_id: null, rating: 1000, duration_minutes: 15, needs_breakdown: false })

/** API の代わり。二択に答えると rating が変わり、勝った方が今日の一歩になる（README の 4 章の流れ） */
let tasks: ReturnType<typeof task>[]
let compared: boolean
let sent: { path: string; body: Record<string, unknown> }[]
let nextPairQueries: string[]

function respond(path: string, query: string, init?: RequestInit): unknown {
  if (init?.method && init.method !== 'GET') {
    const body = JSON.parse(String(init.body))
    sent.push({ path, body })
    if (path === '/comparisons') {
      compared = true
      tasks = tasks.map((t) => ({ ...t, rating: t.rating + (t.id === body.winner_task_id ? 16 : -16) }))
    }
    return {}
  }
  switch (path) {
    case '/compass/today':
      return compared
        ? { kind: 'task', data: [...tasks].sort((a, b) => b.rating - a.rating)[0], path: [] }
        : { kind: 'compare', data: null, path: [] }
    case '/comparisons/next':
      nextPairQueries.push(decodeURIComponent(query))
      return { data: { left: tasks[0], right: tasks[1] } }
    case '/tasks':
      return { data: tasks }
    case '/dashboard':
      return { data: { today_recommendation: null, completed_this_week: 0, comparison_count: 1, streak_days: 0 } }
    default:
      return { data: [] }
  }
}

function open(path: string) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path="/today" element={<TodayPage />} />
          <Route path="/timer" element={<TimerPage />} />
          <Route path="/dashboard" element={<DashboardPage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

beforeEach(() => {
  tasks = [task(1, '英語の勉強'), task(2, '部屋の片付け')]
  compared = false
  sent = []
  nextPairQueries = []
  configureApiClient({ baseUrl: 'https://api.example.com', getToken: () => 't1', onUnauthorized: () => {} })
  vi.stubGlobal('fetch', async (url: string, init?: RequestInit) => {
    const { pathname, search } = new URL(url)
    return new Response(JSON.stringify(respond(pathname, search, init)))
  })
})
afterEach(() => {
  cleanup()
  useTimerStore.getState().clear()
  useSessionStore.getState().clear()
  vi.unstubAllGlobals()
})

describe('比較 → ランキング → 今日の一歩', () => {
  it('二択で選んだ方が今日の一歩になり、終えたら結果を記録して戻る', async () => {
    open('/today')
    fireEvent.click(await screen.findByRole('button', { name: '部屋の片付け' }))
    fireEvent.click(await screen.findByRole('button', { name: TODAY.start }))
    expect(sent).toEqual([{ path: '/comparisons', body: { winner_task_id: 2, loser_task_id: 1 } }])
    screen.getByRole('heading', { name: '部屋の片付け' })

    fireEvent.click(screen.getByRole('button', { name: TIMER.stop }))
    fireEvent.click(await screen.findByRole('button', { name: '完了' }))
    await screen.findByRole('button', { name: TODAY.start })
    expect(sent[1]).toMatchObject({ path: '/task-logs', body: { task_id: 2, result: 'done', source: 'web' } })
  })

  it('選んだ結果が、ランキングの順に出る', async () => {
    compared = true
    tasks = [{ ...tasks[0], rating: 984 }, { ...tasks[1], rating: 1016 }]
    open('/dashboard')
    await screen.findByText('1016')
    expect(screen.getAllByRole('listitem').map((li) => li.textContent)).toEqual(['部屋の片付け1016', '英語の勉強984'])
  })

  it('「あとで決める」は回答にせず、その組を次の候補から外す', async () => {
    open('/today')
    fireEvent.click(await screen.findByRole('button', { name: COMPARE.skip }))
    await waitFor(() => expect(nextPairQueries.at(-1)).toContain('exclude[]=1_2'))
    expect(sent).toEqual([])
  })

  it('矢印キーでも選べる', async () => {
    open('/today')
    await screen.findByRole('button', { name: '英語の勉強' })
    act(() => void fireEvent.keyDown(window, { key: 'ArrowLeft' }))
    await screen.findByRole('button', { name: TODAY.start })
    expect(sent[0].body).toEqual({ winner_task_id: 1, loser_task_id: 2 })
  })

  it('始めていないのにタイマーを開いたら、今日の一歩に戻す', async () => {
    open('/timer')
    await screen.findByText(TODAY.compareLead)
  })
})
