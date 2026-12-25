import * as Notifications from 'expo-notifications'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { registerDeviceToken } from '@shared/api'
import { LATER_ACTION, START_ACTION, requestPermissionsAndRegisterDevice, resolveDeepLinkFromResponse } from './notification-service'

const h = vi.hoisted(() => ({ os: 'ios' }))
vi.mock('react-native', () => ({ Platform: { get OS() { return h.os } } }))
vi.mock('expo-notifications', () => ({
  setNotificationHandler: vi.fn(),
  setNotificationCategoryAsync: vi.fn(),
  getPermissionsAsync: vi.fn(),
  requestPermissionsAsync: vi.fn(),
  getDevicePushTokenAsync: vi.fn(async () => ({ data: 'device-token' })),
}))
vi.mock('@shared/api', () => ({ registerDeviceToken: vi.fn() }))

const status = (value: string) => ({ status: value }) as never

beforeEach(() => {
  h.os = 'ios'
  vi.mocked(Notifications.getPermissionsAsync).mockReset().mockResolvedValue(status('granted'))
  vi.mocked(Notifications.requestPermissionsAsync).mockReset().mockResolvedValue(status('denied'))
  vi.mocked(registerDeviceToken).mockReset()
})

describe('通知の登録', () => {
  it('許可済みなら、聞き直さずに端末を登録する', async () => {
    await expect(requestPermissionsAndRegisterDevice()).resolves.toBe(true)
    expect(Notifications.requestPermissionsAsync).not.toHaveBeenCalled()
    expect(registerDeviceToken).toHaveBeenCalledWith({ platform: 'ios', token: 'device-token' })
  })

  it('断られたら、登録しない', async () => {
    vi.mocked(Notifications.getPermissionsAsync).mockResolvedValue(status('undetermined'))
    await expect(requestPermissionsAndRegisterDevice()).resolves.toBe(false)
    expect(registerDeviceToken).not.toHaveBeenCalled()
  })

  it('ブラウザで動かすときは、何もしない', async () => {
    h.os = 'web'
    await expect(requestPermissionsAndRegisterDevice()).resolves.toBe(false)
    expect(Notifications.getPermissionsAsync).not.toHaveBeenCalled()
  })
})

describe('通知を押したとき', () => {
  const press = (actionIdentifier: string) => resolveDeepLinkFromResponse({ actionIdentifier } as Notifications.NotificationResponse)

  it('「開始」と本体のタップは今日の一歩を始める。「あとで」は何もしない', () => {
    const today = { pathname: '/(tabs)/today', params: { autostart: '1' } }
    expect(press(START_ACTION)).toEqual(today)
    expect(press('expo.modules.notifications.actions.DEFAULT')).toEqual(today)
    expect(press(LATER_ACTION)).toBeNull()
  })
})
