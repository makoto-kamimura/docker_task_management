import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError, apiData, apiRequest, configureApiClient, errorMessage } from './api-client'

const fetchMock = vi.fn<typeof fetch>()
const onUnauthorized = vi.fn()
const json = (status: number, body: unknown = {}) => new Response(JSON.stringify(body), { status })
let token: string | null

beforeEach(() => {
  token = 't1'
  vi.stubGlobal('fetch', fetchMock)
  configureApiClient({ baseUrl: 'https://api.example.com', getToken: () => token, onUnauthorized })
})
afterEach(() => {
  fetchMock.mockReset()
  onUnauthorized.mockReset()
  vi.unstubAllGlobals()
})

describe('apiRequest', () => {
  it('トークンと条件を付ける。未指定の条件は送らない', async () => {
    fetchMock.mockResolvedValue(json(200, { data: [1] }))
    await expect(apiData('/tasks', { params: { status: ['a', 'b'], page: 2, q: undefined } })).resolves.toEqual([1])
    const [url, init] = fetchMock.mock.calls[0]
    expect(decodeURIComponent(String(url))).toBe('https://api.example.com/tasks?status[]=a&status[]=b&page=2')
    expect(new Headers(init?.headers).get('Authorization')).toBe('Bearer t1')
  })

  it('ログイン前は、トークンを付けない。204 は中身なし', async () => {
    token = null
    fetchMock.mockResolvedValue(new Response(null, { status: 204 }))
    await expect(apiRequest('/x', { method: 'DELETE' })).resolves.toBeUndefined()
    expect(new Headers(fetchMock.mock.calls[0][1]?.headers).has('Authorization')).toBe(false)
  })

  it('401 なら、ログイン画面に戻す処理を呼んでからエラーにする', async () => {
    fetchMock.mockResolvedValue(json(401, { message: 'Unauthenticated.' }))
    await expect(apiRequest('/me')).rejects.toMatchObject({ status: 401 })
    expect(onUnauthorized).toHaveBeenCalledTimes(1)
  })

  it('JSON でないエラーでも、決まった文にする', async () => {
    fetchMock.mockResolvedValue(new Response('<html>', { status: 502 }))
    await expect(apiRequest('/me')).rejects.toMatchObject({ status: 502, message: 'リクエストに失敗しました' })
    expect(onUnauthorized).not.toHaveBeenCalled()
  })
})

describe('errorMessage', () => {
  it('入力の誤りは最初の項目の理由、通信の失敗は決まった文', () => {
    expect(errorMessage(new ApiError(422, '全体', { title: ['名前は必須です'] }), '失敗')).toBe('名前は必須です')
    expect(errorMessage(new ApiError(409, '重複しています'), '失敗')).toBe('重複しています')
    expect(errorMessage(new TypeError('Failed to fetch'), '失敗')).toBe('失敗')
  })
})
