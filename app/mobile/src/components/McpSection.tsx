import { useCallback, useEffect, useState } from 'react'
import { Alert, Share, StyleSheet, Text, View } from 'react-native'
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
import { colors } from '../theme'
import { Card, Chip, ErrorText, Hint, Label, PrimaryButton, SecondaryButton, TextField } from './ui'

/**
 * アカウントの「AI との連携」（MCP。README の 5.1 節）。MCP が無効な環境では何も出さない。
 * クリップボードのパッケージを足さないよう、作ったトークンは選べる文字と共有シートで渡す
 */
export function McpSection() {
  const [settings, setSettings] = useState<McpSettings | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [name, setName] = useState('')
  const [permission, setPermission] = useState<McpPermission>('read_write')
  const [days, setDays] = useState(90)
  const [issued, setIssued] = useState<(McpToken & { token: string }) | null>(null)

  const load = useCallback(async () => {
    setSettings(await fetchMcpSettings())
  }, [])

  useEffect(() => {
    let alive = true
    fetchMcpSettings()
      .then((s) => alive && setSettings(s))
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

  if (!settings?.enabled) return null

  return (
    <Card style={styles.card}>
      <Text style={styles.title}>{MCP_COPY.title}</Text>
      {!settings.available ? (
        <Hint>{MCP_COPY.demo}</Hint>
      ) : (
        <>
          <Hint>{MCP_COPY.description}</Hint>
          <ErrorText>{error}</ErrorText>

          <View style={styles.group}>
            <Label>{MCP_COPY.accessLabel}</Label>
            <View style={styles.chips}>
              {MCP_ACCESS_OPTIONS.map((o) => (
                <Chip
                  key={o.value}
                  label={o.label}
                  selected={settings.access === o.value}
                  onPress={() => {
                    if (!busy && settings.access !== o.value) void run(() => setMcpAccess(o.value))
                  }}
                />
              ))}
            </View>
            <Hint>{MCP_COPY.accessHint[settings.access]}</Hint>
          </View>

          <View style={styles.group}>
            <Label>{MCP_COPY.tokensTitle}</Label>
            {settings.tokens.length === 0 ? (
              <Hint>{MCP_COPY.none}</Hint>
            ) : (
              settings.tokens.map((t) => (
                <View key={t.id} style={styles.row}>
                  <Text style={styles.body}>
                    {t.name}（{MCP_PERMISSION_LABEL[t.permission]}）{t.expired ? MCP_COPY.expired : ''}
                  </Text>
                  <Hint>{MCP_COPY.tokenMeta(formatMcpDate(t.created_at), formatMcpDate(t.last_used_at), formatMcpDate(t.expires_at))}</Hint>
                  <SecondaryButton
                    title={MCP_COPY.revoke}
                    disabled={busy}
                    style={styles.gapSmall}
                    onPress={() =>
                      Alert.alert(MCP_COPY.revokeConfirm(t.name), undefined, [
                        { text: COMMON.cancel, style: 'cancel' },
                        { text: MCP_COPY.revoke, style: 'destructive', onPress: () => void run(() => revokeMcpToken(t.id)) },
                      ])
                    }
                  />
                </View>
              ))
            )}

            <View style={styles.form}>
              <Label>{MCP_COPY.nameLabel}</Label>
              <TextField value={name} onChangeText={setName} maxLength={MCP_TOKEN_NAME_MAX} placeholder={MCP_COPY.namePlaceholder} />
              <Label>{MCP_COPY.permissionLabel}</Label>
              <View style={styles.chips}>
                {MCP_PERMISSION_OPTIONS.map((o) => (
                  <Chip key={o.value} label={o.label} selected={permission === o.value} onPress={() => setPermission(o.value)} />
                ))}
              </View>
              <Label>{MCP_COPY.expiresLabel}</Label>
              <View style={styles.chips}>
                {MCP_EXPIRES_OPTIONS.map((o) => (
                  <Chip key={o.value} label={o.label} selected={days === o.value} onPress={() => setDays(o.value)} />
                ))}
              </View>
              <PrimaryButton
                title={MCP_COPY.create}
                disabled={busy || name.trim() === ''}
                style={styles.gap}
                onPress={() =>
                  void run(async () => {
                    setIssued(await createMcpToken(name.trim(), permission, days))
                    setName('')
                  })
                }
              />
            </View>

            {issued && (
              <View style={styles.issued}>
                <Text style={styles.body}>{MCP_COPY.issued(issued.name)}</Text>
                {mcpConnectExamples(settings.endpoint, settings.server_name, issued.token).map((ex) => (
                  <View key={ex.label} style={styles.gapSmall}>
                    <Hint>{ex.label}</Hint>
                    <Text selectable style={styles.code}>
                      {ex.text}
                    </Text>
                    <SecondaryButton title={MCP_COPY.copy} style={styles.gapSmall} onPress={() => void Share.share({ message: ex.text })} />
                  </View>
                ))}
                <SecondaryButton title={MCP_COPY.close} style={styles.gap} onPress={() => setIssued(null)} />
              </View>
            )}
          </View>

          {settings.oauth && (
            <View style={styles.group}>
              <Hint>{MCP_COPY.oauth(settings.endpoint)}</Hint>
            </View>
          )}

          <View style={styles.group}>
            <Label>{MCP_COPY.callsTitle}</Label>
            {settings.calls.length === 0 ? (
              <Hint>{MCP_COPY.none}</Hint>
            ) : (
              settings.calls.slice(0, 20).map((c) => (
                <View key={c.id} style={styles.callRow}>
                  <Text style={[styles.body, styles.callTitle]}>{c.title}</Text>
                  <Text style={styles.muted}>
                    {formatMcpDate(c.created_at)}・{c.ok ? MCP_COPY.ok : MCP_COPY.failed}
                  </Text>
                </View>
              ))
            )}
          </View>
        </>
      )}
    </Card>
  )
}

const styles = StyleSheet.create({
  card: { marginTop: 16 },
  title: { fontSize: 17, fontWeight: '600', color: colors.text, marginBottom: 8 },
  group: { marginTop: 16, paddingTop: 12, borderTopWidth: 1, borderTopColor: colors.border },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginVertical: 6 },
  row: { paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: colors.border },
  body: { color: colors.text },
  muted: { color: colors.textMuted, fontSize: 12 },
  form: { marginTop: 12 },
  issued: { marginTop: 12, padding: 12, borderRadius: 8, borderWidth: 1, borderColor: colors.accent, backgroundColor: colors.accentBg },
  code: { fontFamily: 'Courier', fontSize: 12, color: colors.text, backgroundColor: colors.background, padding: 8, borderRadius: 6, marginTop: 4 },
  callRow: { flexDirection: 'row', justifyContent: 'space-between', gap: 8, paddingVertical: 4 },
  callTitle: { flexShrink: 1 },
  gap: { marginTop: 12 },
  gapSmall: { marginTop: 8 },
})
