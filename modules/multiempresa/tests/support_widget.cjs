const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {runInNewContext} = require('node:vm');
const {test} = require('node:test');

const source = readFileSync(require.resolve('../assets/support-widget.js'), 'utf8');
function page() {
  const callbacks = {};
  const frames = [];
  const runs = [];
  let sdk;
  const window = {
    addEventListener(name, handler) { callbacks[name] = handler; },
    hubSDK: {run(options) { runs.push(options); }}
  };
  const document = {
    readyState: 'interactive',
    currentScript: {dataset: {baseUrl: 'https://hub.invalid', token: 'public-test'}, isConnected: true},
    getElementById() { return sdk; },
    createElement() { return {remove() { sdk = undefined; }}; },
    head: {appendChild(node) { sdk = node; }}
  };
  runInNewContext(source, {
    window, document,
    requestAnimationFrame(fn) { frames.push(fn); },
    setTimeout(fn, ms) { assert.equal(ms, 5000); callbacks.timeout = fn; return 1; },
    clearTimeout() { delete callbacks.timeout; }
  });
  assert.equal(sdk, undefined);
  callbacks.load();
  frames.shift()();
  assert.equal(sdk, undefined);
  frames.shift()();
  assert.equal(sdk.src, 'https://hub.invalid/packs/js/sdk.js');
  return {sdk, runs, callbacks, current: () => sdk};
}

test('inicializa o canal depois da carga e de uma oportunidade de pintura', () => {
  const {sdk, runs, callbacks} = page();
  sdk.onload();
  assert.equal(runs.length, 1);
  assert.equal(runs[0].websiteToken, 'public-test');
  assert.equal(callbacks.timeout, undefined);
});

test('Hub indisponível encerra a tentativa sem iniciar o canal', () => {
  const {sdk, runs, callbacks, current} = page();
  callbacks.timeout();
  assert.equal(current(), undefined);
  assert.equal(sdk.onload, null);
  assert.equal(runs.length, 0);
});
