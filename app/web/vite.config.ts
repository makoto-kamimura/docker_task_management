import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vitest/config'
import react from '@vitejs/plugin-react'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  resolve: {
    // Web とモバイルの共通コード（src/shared/README.md）
    alias: { '@shared': fileURLToPath(new URL('./src/shared', import.meta.url)) },
  },
  server: {
    host: true,
    port: 3000,
  },
  // 自動テスト（npm test）。API は使わず、画面の動きは jsdom で確かめる
  test: {
    environment: 'jsdom',
    include: ['src/**/*.test.{ts,tsx}'],
    env: { TZ: 'Asia/Tokyo', VITE_API_URL: 'https://api.example.com/api' },
  },
})
