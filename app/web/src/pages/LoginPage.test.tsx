import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { login } from '@shared/api'
import { ApiError } from '@shared/api-client'
import { AUTH } from '@shared/copy'
import { fetchSsoName } from '@shared/sso'
import { useAuthStore } from '../store/auth-store'
import { LoginPage } from './LoginPage'

vi.mock('@shared/api', async (original) => ({ ...(await original<typeof import('@shared/api')>()), login: vi.fn() }))
vi.mock('@shared/sso', async (original) => ({ ...(await original<typeof import('@shared/sso')>()), fetchSsoName: vi.fn() }))

function open() {
  render(
    <MemoryRouter initialEntries={['/login']}>
      <Routes>
        <Route path="/login" element={<LoginPage />} />
        <Route path="/today" element={<p>今日の一歩の画面</p>} />
      </Routes>
    </MemoryRouter>,
  )
}
function submit() {
  fireEvent.change(screen.getByLabelText(AUTH.email), { target: { value: 'a@example.com' } })
  fireEvent.change(screen.getByLabelText(AUTH.password), { target: { value: 'pw' } })
  fireEvent.click(screen.getByRole('button', { name: AUTH.loginSubmit }))
}

beforeEach(() => void vi.mocked(fetchSsoName).mockResolvedValue(null))
afterEach(() => {
  cleanup()
  useAuthStore.getState().clearToken()
  vi.resetAllMocks()
  window.history.replaceState(null, '', '/')
})

describe('LoginPage', () => {
  it('成功したら、トークンを残して今日の一歩に移る', async () => {
    vi.mocked(login).mockResolvedValue({ token: 't1' } as never)
    open()
    submit()
    await screen.findByText('今日の一歩の画面')
    expect(useAuthStore.getState().token).toBe('t1')
    expect(localStorage.getItem('life-compass-token')).toBe('t1')
  })

  it('失敗したら、理由を出して画面にとどまる', async () => {
    vi.mocked(login).mockRejectedValue(new ApiError(422, '全体', { email: ['メールアドレスかパスワードが違います'] }))
    open()
    submit()
    await screen.findByText('メールアドレスかパスワードが違います')
    expect(useAuthStore.getState().token).toBeNull()
  })

  it('SSO は使えるときだけ出す。戻ってきた理由を出し、URL からは消す', async () => {
    vi.mocked(fetchSsoName).mockResolvedValue('共通アカウント')
    window.history.replaceState(null, '', '/login?sso_error=cancelled')
    open()
    await screen.findByRole('button', { name: '共通アカウント でログイン' })
    screen.getByText('SSO でのログインを中止しました。')
    expect(window.location.search).toBe('')
  })
})
