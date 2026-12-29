'use strict';

// Temporary Sandbox relay. Tunnel ONLY port 8765, not Laravel's port 8001.
// No dependency, credential, cookie, forwarded host, or arbitrary proxy target.
const http = require('node:http');
const PATH = '/webhooks/midtrans/qris';
const LIMIT = 16 * 1024;

function createRelay(upstreamPort = 8001) {
  return http.createServer({ headersTimeout: 8000, requestTimeout: 10000, maxHeaderSize: 8192 }, (req, res) => {
    function reply(code) {
      if (res.writableEnded || res.destroyed) return;
      res.writeHead(code, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store', Connection: 'close' });
      res.end(JSON.stringify({ status: code === 200 ? 'received' : 'not_processed' }));
    }
    if (req.url !== PATH) { req.resume(); return reply(404); }
    if (req.method !== 'POST') { req.resume(); return reply(405); }
    if (!/^application\/json(?:\s*;|\s*$)/i.test(req.headers['content-type'] || '')) {
      req.resume(); return reply(415);
    }
    if (req.headers['content-length'] && Number(req.headers['content-length']) > LIMIT) {
      req.resume(); return reply(413);
    }

    const chunks = [];
    let size = 0, rejected = false;
    req.on('data', chunk => {
      if (rejected) return;
      size += chunk.length;
      if (size > LIMIT) {
        rejected = true;
        chunks.length = 0;
        reply(413);
        return;
      }
      chunks.push(chunk);
    });
    req.on('error', () => reply(400));
    req.on('end', () => {
      if (rejected || res.writableEnded || res.destroyed) return;
      const payload = Buffer.concat(chunks);
      const proxy = http.request({
        hostname: '127.0.0.1', port: upstreamPort, path: PATH, method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'Content-Length': payload.length },
      });
      const deadline = setTimeout(() => { proxy.destroy(); reply(503); }, 18000);
      proxy.on('response', upstream => {
        clearTimeout(deadline);
        upstream.resume(); // Do not forward response body, cookies, or internal errors.
        const code = upstream.statusCode;
        // Redirects are never followed. Only ACK an explicit successful handler.
        if (code === 200) return reply(upstream.headers['x-kaskita-webhook'] === 'sandbox-v2' ? 200 : 503);
        if ([400,401,403,404,405,413,415,429].includes(code)) return reply(code);
        return reply(503);
      });
      proxy.on('error', () => { clearTimeout(deadline); reply(503); });
      res.on('close', () => { clearTimeout(deadline); if (!proxy.destroyed) proxy.destroy(); });
      proxy.end(payload);
    });
  });
}

if (require.main === module) {
  const server = createRelay();
  server.on('error', error => {
    console.error('Relay gagal:', error.code || 'unknown');
    process.exitCode = 1;
  });
  server.listen(8765, '127.0.0.1', () => {
    console.log('QRIS Sandbox relay: http://127.0.0.1:8765' + PATH);
    console.log('Hanya POST JSON endpoint tersebut diteruskan ke 127.0.0.1:8001. Ctrl+C untuk berhenti.');
  });
}
module.exports = { createRelay };
