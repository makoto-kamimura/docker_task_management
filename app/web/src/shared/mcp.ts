/**
 * 「AI との連携」（MCP。README の 5.1 節・18.11 節）の API と文言。Web とモバイルで共通。
 * コピーの仕方と確認のダイアログだけが端末ごとに違うので、その部分は各アプリの McpSection に置く。
 */
import { apiRequest } from './api-client'

export type McpAccess = 'off' | 'read' | 'read_write'
export type McpPermission = 'read' | 'read_write'

export interface McpToken {
  id: number
  name: string
  permission: McpPermission
  created_at: string
  last_used_at: string | null
  expires_at: string
  expired: boolean
}

export interface McpCall {
  id: number
  created_at: string
  tool: string
  title: string
  ok: boolean
  error_code: string | null
}

export type McpSettings =
  | { enabled: false }
  | {
      enabled: true
      /** デモ用のアカウントでは false */
      available: boolean
      access: McpAccess
      endpoint: string
      server_name: string
      /** 認証サーバーのアカウントでの接続（OAuth）を受け付けるか */
      oauth: boolean
      tokens: McpToken[]
      calls: McpCall[]
    }

export function fetchMcpSettings() {
  return apiRequest<McpSettings>('/me/mcp')
}

export function setMcpAccess(access: McpAccess) {
  return apiRequest<{ access: McpAccess }>('/me/mcp-access', { method: 'PUT', body: { access } })
}

/** 平文のトークンは、この応答で 1 回だけ返る */
export function createMcpToken(name: string, permission: McpPermission, expiresInDays: number) {
  return apiRequest<McpToken & { token: string }>('/me/mcp-tokens', {
    method: 'POST',
    body: { name, permission, expires_in_days: expiresInDays },
  })
}

export function revokeMcpToken(id: number) {
  return apiRequest<{ revoked: boolean }>(`/me/mcp-tokens/${id}`, { method: 'DELETE' })
}

export const MCP_TOKEN_NAME_MAX = 50

export const MCP_ACCESS_OPTIONS: { value: McpAccess; label: string }[] = [
  { value: 'off', label: 'オフ' },
  { value: 'read', label: '読むだけ' },
  { value: 'read_write', label: '読み書き' },
]

export const MCP_PERMISSION_OPTIONS: { value: McpPermission; label: string }[] = [
  { value: 'read', label: '読むだけ' },
  { value: 'read_write', label: '読み書き' },
]

export const MCP_PERMISSION_LABEL: Record<McpPermission, string> = { read: '読むだけ', read_write: '読み書き' }

export const MCP_EXPIRES_OPTIONS: { value: number; label: string }[] = [
  { value: 30, label: '30 日' },
  { value: 90, label: '90 日' },
  { value: 365, label: '365 日' },
]

export const MCP_COPY = {
  title: 'AI との連携',
  description:
    'AI アシスタント（Claude など）から、あなたの権限で 人生のコンパス を使えるようにします。AI の提供元に、ツールの結果（やりたいことのタイトル・時間割・実施の記録）が送られます。履歴書の内容は送りません。',
  demo: 'デモ用のアカウントでは使えません。',
  accessLabel: 'AI からの利用',
  accessHint: {
    off: 'AI からは何もできません。',
    read: '今日の一歩・やりたいことの一覧・ダッシュボード・時間割を尋ねられます。登録や記録はできません。',
    read_write:
      '尋ねるほか、話しかけてやりたいことの登録・分解、一歩の記録、二択の結果の登録ができます。二択はあなたが選んだものだけを送ります。削除はできません。',
  } satisfies Record<McpAccess, string>,
  tokensTitle: 'AI 連携トークン',
  none: 'まだありません。',
  expired: '（期限切れ）',
  tokenMeta: (created: string, lastUsed: string, expires: string) => `作成 ${created} / 最後に使った日 ${lastUsed} / 期限 ${expires}`,
  revoke: '取り消す',
  revokeConfirm: (name: string) => `「${name}」を取り消しますか？ このトークンを使っている AI はつながらなくなります。`,
  nameLabel: '名前',
  namePlaceholder: '例: Claude Code（自宅の PC）',
  permissionLabel: '権限',
  expiresLabel: '期限',
  create: 'トークンを作る',
  issued: (name: string) => `「${name}」を作りました。このトークンは今しか表示しません。コピーして、AI アシスタントに設定してください。`,
  copy: 'コピー',
  copied: 'コピーしました',
  copyFailed: 'コピーできませんでした。選んでコピーしてください。',
  close: '閉じる',
  oauth: (endpoint: string) =>
    `SSO のアカウントで接続することもできます。AI アシスタントに URL ${endpoint} だけを入れると、認証サーバーのログイン画面が開きます（上の SSO の連携が必要です）。`,
  callsTitle: '最近の AI からの操作',
  ok: '成功',
  failed: '失敗',
  /** タスクの横に付ける、AI アシスタントから作った印 */
  createdByAi: 'AI',
  createdByAiTitle: 'AI アシスタントから登録しました',
} as const

/** 作ったトークンで MCP クライアントにつなぐ例 */
export function mcpConnectExamples(endpoint: string, serverName: string, token: string): { label: string; text: string }[] {
  return [
    {
      label: 'Claude Code',
      text: `claude mcp add --transport http ${serverName} ${endpoint} --header "Authorization: Bearer ${token}"`,
    },
    { label: 'claude.ai のカスタムコネクタ', text: `URL: ${endpoint}\nリクエストヘッダー: Authorization: Bearer ${token}` },
    { label: 'n8n（MCP Client Tool）', text: `Endpoint: ${endpoint}\n認証: Bearer（${token}）` },
  ]
}

export function formatMcpDate(iso: string | null): string {
  if (!iso) return '—'

  return new Date(iso).toLocaleString('ja-JP', { timeZone: 'Asia/Tokyo', dateStyle: 'medium', timeStyle: 'short' })
}
