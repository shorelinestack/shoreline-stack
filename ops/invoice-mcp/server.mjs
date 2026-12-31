import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js'
import { createServer } from './adapter.mjs'

const token = process.env.SHORELINE_DRAFT_TOKEN
if (!token?.trim()) {
  console.error('Set SHORELINE_DRAFT_TOKEN in your local MCP client environment.')
  process.exit(1)
}
await createServer(token).connect(new StdioServerTransport())
