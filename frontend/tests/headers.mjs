import assert from 'node:assert/strict'

const base = process.env.FRONTEND_URL || 'http://127.0.0.1:8081'

async function check(path, status) {
  const response = await fetch(new URL(path, base))
  const headers = response.headers
  assert.equal(response.status, status, path)
  assert.equal(headers.get('x-frame-options'), 'DENY', path)
  assert.equal(headers.get('x-content-type-options'), 'nosniff', path)
  assert.equal(headers.get('referrer-policy'), 'no-referrer', path)
  assert.match(headers.get('content-security-policy'), /frame-ancestors 'none'/, path)
  assert.equal(headers.has('x-upstream-server'), false, path)
  assert.equal(headers.has('x-powered-by'), false, path)
  console.log(status, path)
  return response
}

const html = await (await check('/', 200)).text()
const assets = [...html.matchAll(/(?:src|href)="(\/assets\/[^"]+)"/g)]
assert.ok(assets.length > 0)
for (const [, path] of assets) {
  const asset = await check(path, 200)
  assert.match(asset.headers.get('cache-control'), /immutable/)
}
await check('/api/me', 401)
