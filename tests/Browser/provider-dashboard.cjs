/* Run against tools/provider-browser-fixtures.php and an isolated Laravel server. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.PROVIDER_BASE_URL || 'http://127.0.0.1:8092';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9342';
  const targets = await (await fetch(`${debug}/json`)).json();
  const target = targets.find(t => t.type === 'page');
  assert.ok(target, 'Dedicated browser page required');
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
  let sequence = 0;
  const pending = new Map();
  const errors = [];
  ws.addEventListener('message', event => {
    const message = JSON.parse(event.data);
    if (message.id) {
      const task = pending.get(message.id);
      pending.delete(message.id);
      if (message.error) task.reject(new Error(message.error.message));
      else task.resolve(message.result);
    }
    if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.text);
    if (message.method === 'Network.responseReceived' && message.params.response.status >= 400) errors.push(`${message.params.response.status} ${message.params.response.url}`);
  });
  const call = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    pending.set(id, { resolve, reject });
    ws.send(JSON.stringify({ id, method, params }));
  });
  const evaluate = async expression => {
    const result = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.text);
    return result.result.value;
  };
  const wait = async expression => {
    for (let i = 0; i < 100; i++) {
      if (await evaluate(expression)) return;
      await new Promise(resolve => setTimeout(resolve, 100));
    }
    throw new Error(`Timed out: ${expression}`);
  };
  const navigate = async (url, selector) => {
    await call('Page.navigate', { url });
    await wait(`document.readyState === 'complete' && !!document.querySelector(${JSON.stringify(selector)})`);
  };
  const output = path.resolve('storage/app/private/provider-qa/screenshots');
  fs.mkdirSync(output, { recursive: true });
  const screenshot = async name => {
    await evaluate('document.fonts.ready.then(() => true)');
    const result = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    fs.writeFileSync(path.join(output, `${name}.png`), Buffer.from(result.data, 'base64'));
  };
  try {
    await call('Page.enable');
    await call('Runtime.enable');
    await call('Network.enable');
    await call('Network.clearBrowserCookies');
    await navigate(`${base}/login`, '#login-email');
    await evaluate(`document.querySelector('#login-email').value = 'provider@qa.example.test'; document.querySelector('#login-password').value = 'password'; document.querySelector('.auth-form').requestSubmit()`);
    await wait(`location.pathname === '/provider/dashboard' && !!document.querySelector('.provider-stats')`);
    assert.deepEqual(await evaluate(`[...document.querySelectorAll('.provider-stat strong')].map(e => Number(e.textContent))`), [14, 2, 1, 1]);
    for (const [url, selector, name] of [
      ['/provider/dashboard', '.provider-stats', 'dashboard'], ['/provider/tasks', '.provider-filter', 'tasks'],
      ['/provider/tasks/1', '.provider-detail-grid', 'task'], ['/provider/profile', '.provider-profile-form', 'profile'],
      ['/provider/bids', '.provider-bid-filter', 'bids'],
    ]) {
      await navigate(base + url, selector);
      for (const width of [1440, 1024, 768, 390, 320]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
        assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `${name} overflows at ${width}px`);
        if ([1440, 390].includes(width)) await screenshot(`${name}-${width}`);
      }
    }
    await navigate(`${base}/provider/tasks`, '.provider-filter');
    await evaluate(`document.querySelector('[data-menu-toggle]').click()`);
    assert.equal(await evaluate(`document.querySelector('[data-menu-toggle]').getAttribute('aria-expanded')`), 'true');
    await evaluate(`document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))`);
    await wait(`document.querySelector('[data-menu-toggle]').getAttribute('aria-expanded') === 'false'`);
    assert.equal(await evaluate(`document.querySelector('[data-menu-toggle]').getAttribute('aria-expanded')`), 'false');
    await evaluate(`document.querySelector('select[name="category"]').value = 'plumbing'; document.querySelector('.provider-filter').requestSubmit()`);
    await wait(`location.search.includes('category=plumbing') && document.querySelectorAll('.provider-task-card').length === 7`);
    await navigate(`${base}/provider/bids?status=withdrawn`, '.provider-bid-filter');
    assert.equal(await evaluate(`document.querySelectorAll('.provider-bid').length`), 1);
    await navigate(`${base}/provider/profile`, '.provider-profile-form');
    await evaluate(`const f = document.querySelector('.provider-profile-form'); f.elements.headline.value = 'Experienced home maintenance professional'; f.elements.bio.value = 'I help households with reliable plumbing repairs and maintenance.'; f.elements.service_area.value = 'Dhanmondi, Dhaka'; f.querySelector('[value="plumbing"]').checked = true; f.requestSubmit()`);
    await wait(`!!document.querySelector('.notice') && document.querySelector('.notice').textContent.includes('saved')`);
    await navigate(`${base}/provider/dashboard`, '.provider-stats');
    assert.equal(await evaluate(`document.querySelector('.provider-profile-callout h2').textContent`), 'Experienced home maintenance professional');
    assert.deepEqual(errors, []);
    console.log('Provider browser QA passed: login, 5 pages at 5 widths, filters, bid history, mobile menu/Escape, profile save; no HTTP or JavaScript errors.');
  } finally {
    ws.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
