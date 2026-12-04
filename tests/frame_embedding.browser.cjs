'use strict';
const assert = require('node:assert/strict');
const {spawnSync} = require('node:child_process');
const {chromium} = require('playwright');

// Collect the actual HTTP headers from PHP, then exercise their enforcement in Chromium.
// Playwright serves test HTTPS origins without certificates or public DNS dependencies.
const {mkdtempSync, writeFileSync, rmSync} = require('node:fs');
const {tmpdir} = require('node:os');
const path = require('node:path');
const {spawn} = require('node:child_process');
const {once} = require('node:events');
const http = require('node:http');

async function main() {
  const tmp = mkdtempSync(path.join(tmpdir(), 'crm-frame-'));
  const router = path.join(tmp, 'index.php');
  const policy = path.resolve(__dirname, '../application/services/FrameEmbedding.php');
  writeFileSync(router, `<?php
require getenv('FRAME_POLICY');
use app\\services\\FrameEmbedding;
$config = isset($_GET['off']) ? '' : 'HTTPS://Hub.Example.Test:443/';
FrameEmbedding::apply($config);
header("Content-Security-Policy: script-src 'none'", false);
if (isset($_GET['deny'])) header('X-Frame-Options: DENY');
echo '<p id="crm">Painel</p>';
`);
  const php = spawn('php', ['-S', '127.0.0.1:0', router], {env: {...process.env, FRAME_POLICY: policy}});
  let browser;
  try {
    const [ready] = await once(php.stderr, 'data');
    const origin = ready.toString().match(/http:\/\/127\.0\.0\.1:\d+/)[0];
    const result = spawnSync('php', ['-r', `require getenv('FRAME_POLICY');
      foreach (['*', 'https://*.example.test', 'http://example.test', 'https://a:b@example.test', 'https://example.test/admin', 'https://example.test?x=y'] as $invalid) {
        try { app\\services\\FrameEmbedding::origins($invalid); exit(1); } catch (InvalidArgumentException $e) {}
      }`], {env: {...process.env, FRAME_POLICY: policy}});
    assert.equal(result.status, 0);
    browser = await chromium.launch(process.env.PWA_CHROMIUM_EXECUTABLE ? {executablePath: process.env.PWA_CHROMIUM_EXECUTABLE} : {});
    for (const [host, query, allowed] of [
      ['hub.example.test', '', true], ['other.example.test', '', false],
      ['hub.example.test', '?off', false], ['hub.example.test', '?deny', false],
      ['crm.example.test', '?off', true]
    ]) {
      const response = await new Promise((resolve, reject) => http.get(origin + '/' + query, resolve).on('error', reject));
      const body = [];
      for await (const chunk of response) body.push(chunk);
      const policies = response.headersDistinct['content-security-policy'];
      assert.ok(policies.includes("script-src 'none'"));
      const headers = {'content-type': 'text/html', 'content-security-policy': policies.join(', ')};
      if (response.headers['x-frame-options']) headers['x-frame-options'] = response.headers['x-frame-options'];
      const page = await browser.newPage();
      await page.route('https://crm.example.test/admin/', route => route.fulfill({body: Buffer.concat(body), headers}));
      await page.route('https://' + host + '/hub', route => route.fulfill({contentType: 'text/html', body: '<iframe src="https://crm.example.test/admin/"></iframe>'}));
      await page.goto('https://' + host + '/hub');
      assert.equal(await page.frames()[1].locator('#crm').count(), allowed ? 1 : 0, host + query);
      await page.close();
    }
    console.log('Iframe validado no Chromium para a origem autorizada, outra origem, revogação e recurso restrito.');
  } finally {
    if (browser) await browser.close();
    php.kill();
    rmSync(tmp, {recursive: true, force: true});
  }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
