'use strict';
const { test } = require('node:test');
const assert = require('node:assert/strict');
const http = require('node:http');
const { createRelay } = require('./qris-webhook-relay.cjs');

test('relay forwards only exact POST JSON path, strips headers and response data', async t => {
  const seen = [];
  const upstream = http.createServer((req, res) => {
    let body = '';
    req.on('data', part => body += part);
    req.on('end', () => {
      seen.push({ path: req.url, method: req.method, headers: req.headers, body });
      res.writeHead(body.includes('retry') ? 503 : 200, { 'Set-Cookie': 'private=test', ...(body.includes('wrong-app') ? {} : { 'X-Kaskita-Webhook': 'sandbox-v2' }) });
      res.end('internal content should not be forwarded');
    });
  });
  await new Promise(resolve => upstream.listen(0, '127.0.0.1', resolve));
  const relay = createRelay(upstream.address().port);
  await new Promise(resolve => relay.listen(0, '127.0.0.1', resolve));
  t.after(() => {
    relay.closeAllConnections();
    upstream.closeAllConnections();
    relay.close();
    upstream.close();
  });

  const base = 'http://127.0.0.1:' + relay.address().port;
  const path = '/webhooks/midtrans/qris';
  const post = (url, body, headers = {}) => fetch(base + url, {
    method: 'POST', headers: { 'Content-Type': 'application/json', ...headers }, body,
  });
  assert.equal((await fetch(base + '/')).status, 404);
  assert.equal((await fetch(base + '/bendahara/dashboard')).status, 404);
  assert.equal((await fetch(base + '/.env')).status, 404);
  assert.equal((await fetch(base + path)).status, 405);
  assert.equal((await post(path + '?x=1','{}')).status, 404);
  assert.equal((await post(path,'x',{ 'Content-Type':'text/plain' })).status, 415);
  assert.equal((await post(path,'x'.repeat(17000))).status, 413);
  assert.equal(seen.length, 0);
  const body = '{"gross_amount":"150000.00"}';
  const response = await post(path, body, { Cookie:'secret=abc', Authorization:'Bearer private', 'X-Forwarded-Host':'evil.test' });
  assert.equal(response.status, 200);
  assert.equal(response.headers.get('set-cookie'), null);
  assert.deepEqual(await response.json(), { status:'received' });
  assert.equal(seen.length,1);
  assert.equal(seen[0].body,body);
  assert.equal(seen[0].path,path);
  assert.equal(seen[0].method,'POST');
  for (const key of ['authorization','cookie','x-forwarded-host']) assert.equal(seen[0].headers[key],undefined);
  assert.equal((await post(path,'{"retry":true}')).status,503);
  assert.equal((await post(path,'{"wrong-app":true}')).status,503);
});
