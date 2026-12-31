import { defineConfig } from '@playwright/test'
import { existsSync } from 'node:fs'

const baseURL = 'http://127.0.0.1:8191'
const chrome = process.platform === 'win32' && existsSync('C:/Program Files/Google/Chrome/Application/chrome.exe')
export default defineConfig({
  testDir: './tests/Browser',
  workers: 1,
  timeout: 90000,
  expect: { timeout: 12000 },
  use: { baseURL, channel: chrome ? 'chrome' : undefined, trace: 'retain-on-failure' },
  webServer: {
    command: 'node ops/browser-server.mjs',
    url: baseURL + '/up',
    reuseExistingServer: false,
    timeout: 90000,
    stderr: 'ignore'
  },
})
