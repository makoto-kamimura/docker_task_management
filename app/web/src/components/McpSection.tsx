import { useCallback, useEffect, useState } from 'react'
import { Bot, Copy } from 'lucide-react'
import { errorMessage } from '@shared/api-client'
import { COMMON } from '@shared/copy'
import {
  MCP_ACCESS_OPTIONS,
  MCP_COPY,
  MCP_EXPIRES_OPTIONS,
  MCP_PERMISSION_LABEL,
  MCP_PERMISSION_OPTIONS,
  MCP_TOKEN_NAME_MAX,
  createMcpToken,
  fetchMcpSettings,
  formatMcpDate,
  mcpConnectExamples,
  revokeMcpToken,
  setMcpAccess,
  type McpPermission,
  type McpSettings,
  type McpToken,
} from '@shared/mcp'

/** アカウントの「AI との連携」（MCP。README の 5.1 節）。MCP が無効な環境では何も出さない */
export function McpSection() {
  const [settings, setSettings] = useState<McpSettings | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [name, setName] = useState('')
  const [permission, setPermission] = useState<McpPermission>('read_write')
  const [days, setDays] = useState(90)
  const [issued, setIssued] = useState<(McpToken & { token: string }) | null>(null)
  const [copied, setCopied] = useState<string | null>(null)

  const load = useCallback(async () => {
    setSettings(await fetchMcpSettings())
  }, [])

  useEffect(() => {
    let alive = true
    fetchMcpSettings()
      .then((s) => alive && setSettings(s))
      // 取れないとき（古い API など）は欄を出さない
      .catch(() => alive && setSettings({ enabled: false }))

    return () => {
      alive = false
    }
  }, [])

  async function run(fn: () => Promise<unknown>) {
    setBusy(true)
    setError(null)
    try {
      await fn()
      await load()
    } catch (e) {
      setError(errorMessage(e, COMMON.unexpectedError))
    } finally {
      setBusy(false)
    }
  }

  async function copy(text: string, key: string) {
    try {
      await navigator.clipboard.writeText(text)
      setCopied(key)
    } catch {
      setError(MCP_COPY.copyFailed)
    }
  }

  if (!settings?.enabled) return null

  return (
    <section className="card stack mcp-section">
      <h2 className="title-with-icon">
        <Bot size={18} aria-hidden="true" /> {MCP_COPY.title}
      </h2>
      {!settings.available ? (
        <p className="hint-text">{MCP_COPY.demo}</p>
      ) : (
        <>
          <p className="hint-text">{MCP_COPY.description}</p>
          {error && <p className="error-text">{error}</p>}

          <fieldset className="mcp-group">
            <legend>{MCP_COPY.accessLabel}</legend>
            <div className="button-row">
              {MCP_ACCESS_OPTIONS.map((o) => (
                <button
                  key={o.value}
                  type="button"
                  disabled={busy}
                  aria-pressed={settings.access === o.value}
                  className={settings.access === o.value ? 'button' : 'button-secondary'}
                  onClick={() => void run(() => setMcpAccess(o.value))}
                >
                  {o.label}
                </button>
              ))}
            </div>
            <p className="hint-text">{MCP_COPY.accessHint[settings.access]}</p>
          </fieldset>

          <div className="mcp-group">
            <h3>{MCP_COPY.tokensTitle}</h3>
            {settings.tokens.length === 0 ? (
              <p className="hint-text">{MCP_COPY.none}</p>
            ) : (
              <ul className="mcp-list">
                {settings.tokens.map((t) => (
                  <li key={t.id}>
                    <span>
                      <strong>{t.name}</strong>（{MCP_PERMISSION_LABEL[t.permission]}）
                      <span className="hint-text mcp-meta">
                        {MCP_COPY.tokenMeta(formatMcpDate(t.created_at), formatMcpDate(t.last_used_at), formatMcpDate(t.expires_at))}
                        {t.expired && MCP_COPY.expired}
                      </span>
                    </span>
                    <button
                      type="button"
                      className="button-secondary"
                      disabled={busy}
                      onClick={() => {
                        if (window.confirm(MCP_COPY.revokeConfirm(t.name))) void run(() => revokeMcpToken(t.id))
                      }}
                    >
                      {MCP_COPY.revoke}
                    </button>
                  </li>
                ))}
              </ul>
            )}

            <form
              className="mcp-form"
              onSubmit={(e) => {
                e.preventDefault()
                void run(async () => {
                  setIssued(await createMcpToken(name.trim(), permission, days))
                  setCopied(null)
                  setName('')
                })
              }}
            >
              <div className="field">
                <label htmlFor="mcp-token-name">{MCP_COPY.nameLabel}</label>
                <input
                  id="mcp-token-name"
                  value={name}
                  maxLength={MCP_TOKEN_NAME_MAX}
                  placeholder={MCP_COPY.namePlaceholder}
                  onChange={(e) => setName(e.target.value)}
                />
              </div>
              <div className="field">
                <label htmlFor="mcp-token-permission">{MCP_COPY.permissionLabel}</label>
                <select id="mcp-token-permission" value={permission} onChange={(e) => setPermission(e.target.value as McpPermission)}>
                  {MCP_PERMISSION_OPTIONS.map((o) => (
                    <option key={o.value} value={o.value}>
                      {o.label}
                    </option>
                  ))}
                </select>
              </div>
              <div className="field">
                <label htmlFor="mcp-token-expires">{MCP_COPY.expiresLabel}</label>
                <select id="mcp-token-expires" value={days} onChange={(e) => setDays(Number(e.target.value))}>
                  {MCP_EXPIRES_OPTIONS.map((o) => (
                    <option key={o.value} value={o.value}>
                      {o.label}
                    </option>
                  ))}
                </select>
              </div>
              <button type="submit" className="button" disabled={busy || name.trim() === ''}>
                {MCP_COPY.create}
              </button>
            </form>

            {issued && (
              <div className="mcp-issued">
                <p>
                  <strong>{MCP_COPY.issued(issued.name)}</strong>
                </p>
                {mcpConnectExamples(settings.endpoint, settings.server_name, issued.token).map((ex) => (
                  <div key={ex.label}>
                    <div className="card-header">
                      <span className="hint-text">{ex.label}</span>
                      <button type="button" className="button-secondary" onClick={() => void copy(ex.text, ex.label)}>
                        <Copy size={14} aria-hidden="true" />
                        {copied === ex.label ? MCP_COPY.copied : MCP_COPY.copy}
                      </button>
                    </div>
                    <pre>{ex.text}</pre>
                  </div>
                ))}
                <button type="button" className="button-secondary" onClick={() => setIssued(null)}>
                  {MCP_COPY.close}
                </button>
              </div>
            )}
          </div>

          {settings.oauth && <p className="hint-text mcp-group">{MCP_COPY.oauth(settings.endpoint)}</p>}

          <div className="mcp-group">
            <h3>{MCP_COPY.callsTitle}</h3>
            {settings.calls.length === 0 ? (
              <p className="hint-text">{MCP_COPY.none}</p>
            ) : (
              <ul className="mcp-list mcp-calls">
                {settings.calls.map((c) => (
                  <li key={c.id}>
                    <span>{c.title}</span>
                    <span className="hint-text">
                      {formatMcpDate(c.created_at)}・{c.ok ? MCP_COPY.ok : MCP_COPY.failed}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </>
      )}
    </section>
  )
}
