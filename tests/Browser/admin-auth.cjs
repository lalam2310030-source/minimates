/* Run after tools/admin-auth-qa.php init, with an isolated server on 8097 and Chrome CDP on 9347. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.ADMIN_AUTH_BASE_URL || 'http://127.0.0.1:8097';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9347';
  const directory = 'storage/app/private/admin-auth-qa';
  const context = JSON.parse(fs.readFileSync(`${directory}/context.json`, 'utf8'));
  const target = (await (await fetch(`${debug}/json`)).json()).find(t => t.type === 'page');
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
  let sequence = 0;
  const pending = new Map();
  const errors = [];
  ws.addEventListener('message', event => {
    const message = JSON.parse(event.data);
    if (message.id) {
      const operation = pending.get(message.id);
      pending.delete(message.id);
      if (message.error) operation.reject(new Error(message.error.message)); else operation.resolve(message.result);
    }
    if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.text);
    if (message.method === 'Network.responseReceived') {
      const { response, type } = message.params;
      if (response.status >= 500 || (response.status >= 400 && ['Script', 'Stylesheet', 'Image'].includes(type))) errors.push(`${response.status} ${response.url}`);
    }
  });
  const call = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    pending.set(id, { resolve, reject });
    ws.send(JSON.stringify({ id, method, params }));
  });
  const evaluate = async expression => {
    const result = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true, userGesture: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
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
    await wait(`location.href === ${JSON.stringify(url)} && document.readyState === 'complete' && !!document.querySelector(${JSON.stringify(selector)})`);
  };
  const post = (url, values, method = 'POST') => evaluate(`(async()=>{const form=new FormData();form.set('_token',document.querySelector('input[name="_token"]').value);form.set('_method',${JSON.stringify(method)});for(const [key,value] of Object.entries(${JSON.stringify(values)}))form.set(key,value);return(await fetch(${JSON.stringify(url)},{method:'POST',body:form,headers:{Accept:'application/json'}})).status})()`);
  const responsive = async name => {
    for (const width of [1440, 1024, 768, 390, 320]) {
      await call('Emulation.setDeviceMetricsOverride', { width, height: 1100, deviceScaleFactor: 1, mobile: width < 600 });
      assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `${name} overflow at ${width}`);
      if ([1440, 390, 320].includes(width)) {
        const screenshot = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
        fs.writeFileSync(path.join(directory, `${name}-${width}.png`), Buffer.from(screenshot.data, 'base64'));
      }
    }
  };
  const resetLimit = () => require('node:child_process').execFileSync('php', ['tools/admin-auth-qa.php', 'reset-qa-cache'], { stdio: 'pipe' });
  const login = async (role, portal = role === 'admin') => {
    resetLimit();
    const account = context.accounts[role];
    await navigate(base + (portal ? '/admin/login' : '/login'), portal ? '#admin-email' : '#login-email');
    await evaluate(`(()=>{const form=document.querySelector('.auth-form');form.elements.email.value=${JSON.stringify(account.email)};form.elements.password.value=${JSON.stringify(account.password)};form.requestSubmit()})()`);
    await wait(`location.pathname === ${JSON.stringify(role === 'admin' ? '/admin' : `/${role}/dashboard`)} && document.readyState === 'complete'`);
  };
  const logout = async (role) => {
    await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
    await wait(`location.pathname === ${JSON.stringify(role === 'admin' ? '/admin/login' : '/login')} && document.readyState === 'complete' && !!document.querySelector('.auth-form')`);
  };
  const status = url => evaluate(`fetch(${JSON.stringify(url)},{headers:{Accept:'application/json'}}).then(r=>r.status)`);
  try {
    await call('Page.enable'); await call('Runtime.enable'); await call('Network.enable');
    await call('Network.clearBrowserCookies');
    resetLimit();
    await navigate(base + '/admin/login', '#admin-email');
    assert.equal(await status(base + '/admin'), 401);
    await responsive('admin-login');
    assert.equal(await evaluate(`document.querySelectorAll('a[href$="/register"]').length`), 0);
    assert.equal(await evaluate(`getComputedStyle(document.querySelector('#admin-email')).fontSize`), '17px');
    await evaluate(`document.querySelector('[data-password-toggle]').focus();document.querySelector('[data-password-toggle]').click()`);
    assert.equal(await evaluate(`document.querySelector('#admin-password').type`), 'text');
    assert.equal(await evaluate(`document.querySelector('[data-password-toggle]').getAttribute('aria-pressed')`), 'true');
    await evaluate(`document.querySelector('[data-password-toggle]').click()`);
    assert.equal(await evaluate(`document.querySelector('#admin-password').type`), 'password');
    for (const role of ['customer', 'provider']) {
      const account = context.accounts[role];
      assert.equal(await post('/admin/login', { email: account.email, password: account.password, account_type: 'admin' }), 422);
      assert.equal(await status(base + '/admin'), 401);
    }
    await evaluate(`(()=>{const form=document.querySelector('.auth-form');form.elements.email.value=${JSON.stringify(context.accounts.admin.email)};form.elements.password.value='invalid';form.requestSubmit()})()`);
    await wait(`document.readyState === 'complete' && !!document.querySelector('[data-form-errors]')`);
    assert.equal(await evaluate(`document.querySelector('#admin-password').value`), '');
    assert.ok(await evaluate(`document.querySelector('[data-form-errors]').textContent.includes('Invalid email or password.')`));
    await responsive('admin-login-error');
    await call('Emulation.setScriptExecutionDisabled', { value: true });
    await login('admin');
    await responsive('admin-home-no-js');
    assert.ok(await evaluate(`document.body.textContent.includes('Administrator F7 QA') && document.body.textContent.includes('Full platform management arrives in F8.')`));
    assert.equal(await status(base + '/customer/dashboard'), 403);
    assert.equal(await status(base + '/provider/dashboard'), 403);
    const cookies = (await call('Network.getCookies', { urls: [base] })).cookies;
    assert.ok(cookies.some(cookie => cookie.name.includes('session') && cookie.httpOnly && cookie.sameSite === 'Lax'));
    await logout('admin');
    assert.equal(await status(base + '/admin'), 401);
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    await login('admin', false);
    await responsive('admin-home');
    assert.equal(await status(base + `/customer/assignments/${context.assignment}/progress`), 403);
    assert.equal(await post(`/admin/users/${context.accounts.customer.id}/role`, { account_type: 'admin' }), 404);
    await logout('admin');
    await login('customer');
    assert.equal(await status(base + '/admin'), 403);
    for (const [url, selector] of [
      ['/customer/bookings', '.customer-main'],
      [`/customer/bidding-posts/${context.task}`, '.customer-main'],
      [`/customer/bidding-posts/${context.task}/selection`, '.customer-main'],
      [`/customer/assignments/${context.assignment}`, '.assignment-page'],
      [`/customer/assignments/${context.assignment}/progress`, '.task-progress-page'],
    ]) await navigate(base + url, selector);
    assert.ok(await evaluate(`document.body.textContent.includes('Inspected the pipe and identified the faulty tap.')`));
    await logout('customer');
    await login('provider');
    assert.equal(await status(base + '/admin'), 403);
    for (const [url, selector] of [
      ['/provider/bids', '.provider-content'],
      [`/provider/bids/${context.bid}`, '.proposal-detail'],
      [`/provider/assignments/${context.assignment}`, '.assignment-page'],
      [`/provider/assignments/${context.assignment}/progress`, '.task-progress-page'],
    ]) await navigate(base + url, selector);
    assert.ok(await evaluate(`document.body.textContent.includes('Inspected the pipe and identified the faulty tap.')`));
    await logout('provider');
    resetLimit();
    await navigate(base + '/register', '#register-name');
    assert.equal(await post('/register', { name: 'Escalation Attempt', email: 'escalation@f7.example.test', phone: '01712345678', password: context.accounts.customer.password, password_confirmation: context.accounts.customer.password, terms: 'on', account_type: 'admin' }), 422);
    resetLimit();
    await navigate(base + '/admin/login', '#admin-email');
    for (let i = 0; i < 6; i++) {
      assert.equal(await post('/admin/login', { email: context.accounts.admin.email, password: 'invalid' }), 422);
    }
    assert.equal(await post('/admin/login', { email: context.accounts.admin.email, password: context.accounts.admin.password }), 429);
    assert.equal(await status(base + '/admin'), 401);
    assert.deepEqual(errors, []);
    fs.writeFileSync(`${directory}/browser-result.json`, JSON.stringify({ result: 'passed', widths: [1440, 1024, 768, 390, 320], checks: ['login','no-js','roles','logout','public-registration','rate-limit','F1-F6-regression'] }, null, 2));
    console.log('PASS F7 browser: dedicated and standard admin login, no-JS login/logout, password toggle, generic errors, cookie attributes, role separation, registration escalation denial, persistent rate limiting and F1-F6 pages. Five viewport widths; zero JS/asset errors or horizontal overflow.');
  } finally {
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    ws.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
