/* Feature: Booking browser QA. Uses isolated accounts prepared by tools/booking-browser-fixtures.php. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.BOOKING_BASE_URL || 'http://localhost:8080/minimates';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9339';
  const fixturePath = process.env.BOOKING_FIXTURES || 'storage/app/private/booking-qa/browser-fixtures.json';
  const fixtures = JSON.parse(fs.readFileSync(fixturePath, 'utf8'));
  const output = path.resolve('storage/app/private/booking-qa/screenshots');
  fs.mkdirSync(output, { recursive: true });
  const target = (await (await fetch(`${debug}/json`)).json()).find((item) => item.type === 'page');
  assert.ok(target, 'A dedicated Chrome debug page is required');
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((resolve) => ws.addEventListener('open', resolve, { once: true }));
  let sequence = 0;
  const pending = new Map();
  const errors = [];
  ws.addEventListener('message', (event) => {
    const message = JSON.parse(event.data);
    if (message.id) {
      const task = pending.get(message.id);
      pending.delete(message.id);
      if (message.error) task.reject(message.error);
      else task.resolve(message.result);
    }
    if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.text);
    if (message.method === 'Network.responseReceived' && message.params.response.status >= 400 && message.params.type !== 'Document' && message.params.type !== 'Fetch') {
      errors.push(`${message.params.response.status}: ${message.params.response.url}`);
    }
  });
  const call = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    pending.set(id, { resolve, reject });
    ws.send(JSON.stringify({ id, method, params }));
  });
  const evaluate = async (expression) => {
    const result = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
    return result.result.value;
  };
  const waitFor = async (expression) => {
    for (let attempt = 0; attempt < 100; attempt++) {
      if (await evaluate(expression)) return;
      await new Promise((resolve) => setTimeout(resolve, 100));
    }
    throw new Error(`Timed out: ${expression}`);
  };
  const navigate = async (url, selector) => {
    await call('Page.navigate', { url });
    await waitFor(`document.readyState === 'complete' && !!document.querySelector('${selector}')`);
  };
  const login = async (label, destination) => {
    await navigate(`${base}/login`, '#login-email');
    const account = fixtures.accounts[label];
    await evaluate(`document.querySelector('#login-email').value = ${JSON.stringify(account.email)}; document.querySelector('#login-password').value = ${JSON.stringify(account.password)}; document.querySelector('.auth-form').requestSubmit()`);
    await waitFor(`document.readyState === 'complete' && location.href === ${JSON.stringify(base + destination)}`);
  };
  const logout = async () => {
    await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
    await waitFor(`location.pathname.endsWith('/login') && !!document.querySelector('#login-email')`);
  };
  const screenshot = async (name) => {
    await evaluate('document.fonts.ready.then(() => true)');
    const metrics = await call('Page.getLayoutMetrics');
    const clip = { x: 0, y: 0, width: metrics.cssContentSize.width, height: metrics.cssContentSize.height, scale: 1 };
    const result = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip });
    fs.writeFileSync(path.join(output, `${name}.png`), Buffer.from(result.data, 'base64'));
  };
  try {
    await call('Page.enable');
    await call('Runtime.enable');
    await call('Network.enable');
    await call('Network.clearBrowserCookies');
    await navigate(`${base}/services/details?service=home-cleaning`, '.detail-book-button');
    assert.equal(await evaluate(`document.querySelector('.detail-book-button').textContent.trim()`), 'Request Booking');
    await evaluate(`document.querySelector('.detail-book-button').click()`);
    await waitFor(`location.pathname.endsWith('/login') && !!document.querySelector('#login-email')`);
    await login('customer', '/customer/bookings/create?service=home-cleaning');
    await navigate(`${base}/customer/bookings`, '.booking-empty');
    assert.equal(await evaluate(`document.querySelector('.booking-empty h2').textContent`), "You haven't requested any services yet.");
    await navigate(`${base}/customer/dashboard`, '.stats-grid');
    const stats = `Object.fromEntries([...document.querySelectorAll('.stat-card')].map(c => [c.querySelector('.stat-label').textContent.trim(), Number(c.querySelector('strong').textContent)]))`;
    assert.deepEqual(await evaluate(stats), { 'Total bookings': 0, Completed: 0, Pending: 0, Cancelled: 0 });
    await navigate(`${base}/customer/bookings/create?service=home-cleaning`, '#booking-form');
    for (const width of [1440, 1024, 768, 390, 320]) {
      await call('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
      assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `Form overflows at ${width}px`);
      assert.equal(await evaluate(`document.querySelectorAll('link[data-feature-style="booking"]').length`), 1);
      assert.equal(await evaluate(`Number.parseFloat(getComputedStyle(document.querySelector('#booking-address')).fontSize) >= 16`), true);
      await screenshot(`create-${width}`);
    }
    await evaluate(`document.querySelector('#booking-date').value = ${JSON.stringify(fixtures.date)}; document.querySelector('#booking-date').dispatchEvent(new Event('change')); document.querySelector('#booking-notes').value = 'Please use the side entrance.'; document.querySelector('#booking-notes').dispatchEvent(new Event('input'))`);
    assert.equal(await evaluate(`document.querySelector('[data-booking-date-feedback]').textContent.includes('not a confirmed appointment')`), true);
    assert.equal(await evaluate(`document.querySelector('[data-booking-notes-count]').textContent`), '29 / 2,000');
    // Spaces pass native required validation but are correctly rejected by Laravel.
    await evaluate(`document.querySelector('#booking-address').value = '   '; document.querySelector('.booking-submit').click()`);
    await waitFor(`!!document.querySelector('[data-form-errors]') && document.querySelector('#booking-address')?.getAttribute('aria-invalid') === 'true'`);
    assert.equal(await evaluate(`document.querySelector('#booking-notes').value`), 'Please use the side entrance.');
    await screenshot('validation-320');
    await evaluate(`document.querySelector('#booking-address').value = 'Booking QA Road 12, Dhaka'`);
    const payload = await evaluate(`Array.from(new FormData(document.querySelector('#booking-form')).entries())`);
    const loading = await evaluate(`const button = document.querySelector('.booking-submit'); button.click(); ({disabled: button.disabled, text: button.textContent})`);
    assert.equal(loading.disabled, true);
    assert.equal(loading.text, 'Please wait...');
    await waitFor(`new RegExp('/customer/bookings/[0-9]+$').test(location.pathname) && !!document.querySelector('.booking-details')`);
    const bookingUrl = await evaluate('location.href');
    assert.equal(await evaluate(`document.body.textContent.includes('Your booking request has been recorded. Provider confirmation is not available in the current version.')`), true);
    assert.equal(await evaluate(`document.body.textContent.includes('Booking QA Road 12, Dhaka')`), true);
    assert.equal(await evaluate(`document.body.textContent.includes('BDT 1,500.00')`), true);
    const replay = await evaluate(`fetch(${JSON.stringify(base + '/customer/bookings')}, { method: 'POST', body: new URLSearchParams(${JSON.stringify(payload)}) }).then(async r => ({url:r.url, text:await r.text()}))`);
    assert.equal(replay.url, bookingUrl);
    assert.equal(replay.text.includes('This request has already been recorded.'), true);
    for (const width of [1440, 390, 320]) {
      await call('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
      await navigate(bookingUrl, '.booking-details');
      assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `Details overflow at ${width}px`);
      await screenshot(`show-${width}`);
      await navigate(`${base}/customer/bookings`, '.booking-list');
      assert.equal(await evaluate(`document.querySelectorAll('.booking-list-item').length`), 1);
      assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `History overflows at ${width}px`);
      await screenshot(`history-${width}`);
    }
    await navigate(`${base}/customer/dashboard`, '.stats-grid');
    assert.deepEqual(await evaluate(stats), { 'Total bookings': 1, Completed: 0, Pending: 1, Cancelled: 0 });
    assert.equal(await evaluate(`!!document.querySelector('a[href=${JSON.stringify(bookingUrl)}]')`), true);
    await logout();
    await login('other', '/customer/dashboard');
    assert.equal(await evaluate(`fetch(${JSON.stringify(bookingUrl)}).then(r => r.status)`), 404);
    await navigate(`${base}/customer/bookings`, '.booking-empty');
    // Prove that a real request works without any feature or shared JavaScript.
    await call('Emulation.setScriptExecutionDisabled', { value: true });
    await navigate(`${base}/customer/bookings/create?service=car-wash`, '#booking-form');
    await evaluate(`document.querySelector('#booking-date').value = ${JSON.stringify(fixtures.date)}; document.querySelector('#booking-address').value = 'Booking QA Other Road, Dhaka'; document.querySelector('.booking-submit').click()`);
    await waitFor(`new RegExp('/customer/bookings/[0-9]+$').test(location.pathname) && !!document.querySelector('.booking-details')`);
    assert.equal(await evaluate(`document.body.textContent.includes('Car Wash & Detailing')`), true);
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    await navigate(`${base}/customer/bookings`, '.booking-list');
    assert.equal(await evaluate(`document.querySelector('.booking-list').textContent.includes('Deep Home Cleaning')`), false);
    await logout();
    await login('provider', '/');
    for (const route of ['/customer/bookings', '/customer/bookings/create?service=home-cleaning']) {
      assert.equal(await evaluate(`fetch(${JSON.stringify(base + route)}).then(r => r.status)`), 403);
    }
    assert.equal(await evaluate(`fetch(${JSON.stringify(bookingUrl)}).then(r => r.status)`), 403);
    assert.equal(await evaluate(`fetch(${JSON.stringify(base + '/customer/bookings')}, {method:'POST', body:new URLSearchParams(${JSON.stringify(payload)})}).then(r => r.status)`), 419);
    const providerToken = await evaluate(`fetch(${JSON.stringify(base + '/login')}).then(r => r.text()).then(html => new DOMParser().parseFromString(html,'text/html').querySelector('[name="_token"]').value)`);
    const providerPayload = payload.map(([key, value]) => [key, key === '_token' ? providerToken : value]);
    assert.equal(await evaluate(`fetch(${JSON.stringify(base + '/customer/bookings')}, {method:'POST', body:new URLSearchParams(${JSON.stringify(providerPayload)})}).then(r => r.status)`), 403);
    assert.deepEqual(errors, []);
    fs.writeFileSync(path.join(output, '..', 'browser-result.json'), JSON.stringify({ passed: true, bookingUrl, widths: [1440, 1024, 768, 390, 320], noJavaScriptSubmission: true, databaseEvidence: 'Run php tools/booking-browser-fixtures.php inspect before cleanup.' }, null, 2));
    console.log('Browser checks passed: catalog/login/form/confirmation/history/dashboard, real POST and retry, five widths, validation, loading, private records, provider restrictions, CSRF and a no-JavaScript submission.');
    console.log(`Screenshots: ${output}`);
  } finally {
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    ws.close();
  }
})().catch((error) => { console.error(error); process.exitCode = 1; });
