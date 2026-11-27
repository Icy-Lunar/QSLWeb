import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';

const previewPort = Number(process.argv[2] || 3000);
const phpPort = Number(process.argv[3] || 8080);
const clients = new Set();
let debounceTimer;

const reloadClient = `
<script data-qsl-live-preview>
(() => {
  const stream = new EventSource('/__live_reload');
  stream.addEventListener('reload', () => location.reload());
})();
</script>`;

const server = http.createServer((request, response) => {
  if (!['GET', 'HEAD', 'POST'].includes(request.method || 'GET')) {
    response.writeHead(405, { Allow: 'GET, HEAD, POST', 'Content-Type': 'text/plain; charset=utf-8' });
    response.end('Method not allowed');
    return;
  }

  const host = String(request.headers.host || '').toLowerCase();
  if (!/^(?:127\.0\.0\.1|localhost)(?::\d+)?$/.test(host)) {
    response.writeHead(400, { 'Content-Type': 'text/plain; charset=utf-8' });
    response.end('Bad request');
    return;
  }

  const contentLength = Number(request.headers['content-length'] || 0);
  if (!Number.isFinite(contentLength) || contentLength > 2 * 1024 * 1024) {
    response.writeHead(413, { 'Content-Type': 'text/plain; charset=utf-8' });
    response.end('Request too large');
    return;
  }

  let requestPath;
  try {
    requestPath = decodeURIComponent(new URL(request.url || '/', 'http://preview.local').pathname).replaceAll('\\', '/');
  } catch {
    response.writeHead(400, { 'Content-Type': 'text/plain; charset=utf-8' });
    response.end('Bad request');
    return;
  }
  const isSensitivePath = /(?:^|\/)\./.test(requestPath)
    || /^\/(?:app|config|database|docker|storage|tools)(?:\/|$)/i.test(requestPath)
    || /\.(?:bak|conf|dist|example|ini|log|md|sql|ya?ml)$/i.test(requestPath);
  if (isSensitivePath) {
    response.writeHead(404, { 'Content-Type': 'text/plain; charset=utf-8' });
    response.end('Not found');
    return;
  }
  if (request.url === '/__live_reload') {
    response.writeHead(200, {
      'Content-Type': 'text/event-stream',
      'Cache-Control': 'no-cache, no-transform',
      'Connection': 'keep-alive',
      'Access-Control-Allow-Origin': '*',
    });
    response.write(': connected\n\n');
    clients.add(response);
    request.on('close', () => clients.delete(response));
    return;
  }

  const proxy = http.request({
    hostname: '127.0.0.1',
    port: phpPort,
    path: request.url,
    method: request.method,
    headers: { ...request.headers, host: `127.0.0.1:${phpPort}` },
  }, (upstream) => {
    const contentType = String(upstream.headers['content-type'] || '');
    if (!contentType.includes('text/html')) {
      response.writeHead(upstream.statusCode || 500, upstream.headers);
      upstream.pipe(response);
      return;
    }

    const chunks = [];
    upstream.on('data', (chunk) => chunks.push(chunk));
    upstream.on('end', () => {
      let html = Buffer.concat(chunks).toString('utf8');
      html = html.includes('</body>')
        ? html.replace('</body>', `${reloadClient}</body>`)
        : html + reloadClient;
      const headers = { ...upstream.headers };
      delete headers['content-length'];
      headers['cache-control'] = 'no-store';
      response.writeHead(upstream.statusCode || 500, headers);
      response.end(html);
    });
  });

  proxy.on('error', (error) => {
    response.writeHead(502, { 'Content-Type': 'text/plain; charset=utf-8' });
    response.end('PHP preview server is unavailable.');
  });
  request.pipe(proxy);
});

const watchExtensions = new Set(['.php', '.css', '.js', '.html']);
fs.watch(process.cwd(), { recursive: true }, (_eventType, filename) => {
  if (!filename || !watchExtensions.has(path.extname(filename).toLowerCase())) return;
  if (filename.includes('assets\\vendor') || filename.includes('assets/vendor')) return;
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => {
    for (const client of clients) client.write('event: reload\ndata: changed\n\n');
    process.stdout.write(`[live] reloaded after ${filename}\n`);
  }, 120);
});

server.listen(previewPort, '127.0.0.1', () => {
  process.stdout.write(`QSL live preview: http://127.0.0.1:${previewPort}\n`);
  process.stdout.write(`Proxying PHP server: http://127.0.0.1:${phpPort}\n`);
});

function shutdown() {
  for (const client of clients) client.end();
  server.close(() => process.exit(0));
}
process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
