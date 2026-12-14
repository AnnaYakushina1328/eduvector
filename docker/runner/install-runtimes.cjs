const http = require('node:http');
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
function call(method, path, body, timeout = 10000) {
  return new Promise((resolve, reject) => {
    const data = body === undefined ? undefined : JSON.stringify(body);
    const request = http.request({hostname: '127.0.0.1', port: 2000, path: '/api/v2' + path, method,
      headers: data ? {'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(data)} : {}}, res => {
      let text = '';
      res.setEncoding('utf8');
      res.on('data', chunk => { text += chunk; if (text.length > 1000000) request.destroy(new Error('Oversized response')); });
      res.on('error', reject);
      res.on('end', () => {
        if (res.statusCode < 200 || res.statusCode >= 300) return reject(new Error('HTTP ' + res.statusCode));
        try { resolve(JSON.parse(text)); } catch (e) { reject(e); }
      });
    });
    request.setTimeout(timeout, () => request.destroy(new Error('Request timed out')));
    request.on('error', reject);
    request.end(data);
  });
}
(async () => {
  let runtimes;
  for (let i = 0; i < 30; i++) {
    try { runtimes = await call('GET', '/runtimes'); if (Array.isArray(runtimes)) break; } catch { /* container startup */ }
    await wait(2000);
  }
  if (!Array.isArray(runtimes)) throw new Error('Piston not ready');
  for (const [pkg, language, version] of [['python','python','3.12.0'],['node','javascript','20.11.1'],['php','php','8.2.3']]) {
    if (!runtimes.some(r => r.language === language && r.version === version)) {
      console.log(`Installing ${pkg} ${version}`);
      await call('POST', '/packages', {language:pkg, version}, 1200000);
      runtimes = await call('GET', '/runtimes');
    }
    if (!runtimes.some(r => r.language === language && r.version === version)) throw new Error(`Missing ${language} ${version}`);
    console.log(`Ready: ${language} ${version}`);
  }
})().catch(err => { console.error(err.message); process.exitCode = 1; });
