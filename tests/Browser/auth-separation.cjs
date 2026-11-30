/* Feature: Login/Registration browser regression checks. Requires Node 22+ and a Chrome debug endpoint. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.AUTH_BASE_URL || 'http://localhost:8080/minimates';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9338';
  const targets = await (await fetch(`${debug}/json`)).json();
  const target = targets.find((item) => item.type === 'page');
  assert.ok(target, 'Chrome must expose a page target');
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
    if (message.method === 'Network.responseReceived' && message.params.response.status >= 400) {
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
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.text);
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
  try {
    await call('Page.enable');
    await call('Runtime.enable');
    await call('Network.enable');
    const output = path.resolve('storage/app/private/design-qa/auth-separation');
    fs.mkdirSync(output, { recursive: true });
    for (const width of [1440, 768, 390, 320]) {
      await call('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
      for (const [route, feature, selector] of [['login', 'login', '#login-email'], ['register', 'registration', '#register-name']]) {
        await navigate(`${base}/${route}`, selector);
        await evaluate('document.fonts.ready.then(() => true)');
        assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `${route} overflows at ${width}px`);
        assert.equal(await evaluate(`document.querySelectorAll('link[data-feature-style="${feature}"]').length`), 1);
        assert.equal(await evaluate('document.querySelectorAll(".mm-form-panel").length'), 1);
        const screenshot = await call('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(path.join(output, `${route}-${width}.png`), Buffer.from(screenshot.data, 'base64'));
      }
    }
    await navigate(`${base}/login`, '#login-email');
    await evaluate(`document.querySelector('#login-email').value = 'retained@example.test'; window.authDocumentMarker = true; document.querySelector('[data-auth-view="register"]').click()`);
    await waitFor(`location.pathname.endsWith('/register') && !!document.querySelector('#register-password') && !!document.querySelector('.mm-register-panel[data-initialized]')`);
    assert.equal(await evaluate('window.authDocumentMarker'), true, 'Switch should stay in the same document');
    assert.equal(await evaluate('document.querySelectorAll("link[data-feature-style=login]").length'), 0);
    assert.equal(await evaluate(`document.querySelector('script[data-feature-script="registration"]') !== null`), true);
    await evaluate(`document.querySelector('#register-name').value = 'Retained Name'; document.querySelector('#register-password').value = 'safe-password'; document.querySelector('#register-confirm').value = 'different'; document.querySelector('#register-confirm').dispatchEvent(new Event('input'))`);
    assert.equal(await evaluate(`document.querySelector('#register-confirm').validationMessage`), 'Passwords do not match.');
    await evaluate(`document.querySelector('[data-password-toggle="register-password"]').click()`);
    assert.equal(await evaluate(`document.querySelector('#register-password').type`), 'text');
    assert.equal(await evaluate(`document.querySelector('[data-password-toggle="register-password"]').getAttribute('aria-pressed')`), 'true');
    await evaluate('history.back()');
    await waitFor(`location.pathname.endsWith('/login') && !!document.querySelector('#login-email')`);
    assert.equal(await evaluate(`document.querySelector('#login-email').value`), 'retained@example.test');
    await evaluate(`document.querySelector('[data-password-toggle="login-password"]').click()`);
    assert.equal(await evaluate(`document.querySelector('#login-password').type`), 'text');
    await evaluate('history.forward()');
    await waitFor(`location.pathname.endsWith('/register') && !!document.querySelector('#register-name')`);
    assert.equal(await evaluate(`document.querySelector('#register-name').value`), 'Retained Name');
    await evaluate(`document.querySelector('[data-auth-view="login"]').click()`);
    await waitFor(`location.pathname.endsWith('/login') && !!document.querySelector('#login-email')`);
    // A second initialization must not duplicate the visibility click handler.
    await evaluate(`document.querySelector('[data-password-toggle="login-password"]').click()`);
    assert.equal(await evaluate(`document.querySelector('#login-password').type`), 'password');
    await call('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
    await evaluate(`document.querySelector('[data-auth-view="register"]').click()`);
    await waitFor(`location.pathname.endsWith('/register') && document.activeElement?.id === 'register-heading'`);
    await call('Emulation.setEmulatedMedia', { features: [] });
    // A failed enhancement must still reach the ordinary destination route.
    await evaluate(`window.fetch = async () => { throw new Error('Simulated navigation failure'); }; const link = document.querySelector('[data-auth-view="login"]'); link.href = ${JSON.stringify(`${base}/login?auth-navigation-check=1`)}; link.click()`);
    await waitFor(`location.pathname.endsWith('/login') && document.readyState === 'complete' && !!document.querySelector('#login-email') && !window.authDocumentMarker`);
    // Server rejection exercises CSRF, validation feedback and safe input recovery without creating an account.
    await navigate(`${base}/register`, '#register-name');
    await evaluate(`document.querySelector('#register-name').value = 'Browser Validation'; document.querySelector('#register-email').value = 'browser-validation@example.test'; document.querySelector('#register-phone').value = 'invalid'; document.querySelector('#register-password').value = 'safe-password'; document.querySelector('#register-confirm').value = 'safe-password'; document.querySelector('#register-confirm').dispatchEvent(new Event('input')); document.querySelector('[name=terms]').checked = true; document.querySelector('form').requestSubmit()`);
    await waitFor(`!!document.querySelector('[data-form-errors]') && document.querySelector('#register-phone')?.getAttribute('aria-invalid') === 'true'`);
    assert.equal(await evaluate(`document.querySelector('#register-name').value`), 'Browser Validation');
    assert.equal(await evaluate(`document.querySelector('#register-password').value`), '');
    await navigate(`${base}/login`, '#login-email');
    await evaluate(`document.querySelector('#login-email').value = 'absent-browser-check@example.test'; document.querySelector('#login-password').value = 'incorrect-password'; document.querySelector('form').requestSubmit()`);
    await waitFor(`!!document.querySelector('[data-form-errors]') && document.querySelector('#login-email')?.getAttribute('aria-invalid') === 'true'`);
    assert.equal(await evaluate(`document.querySelector('#login-password').value`), '');
    // Optional end-to-end accounts are generated with authentication-fixtures.php
    // against the dedicated testing SQLite database, never the development database.
    if (process.env.F3_AUTH_FIXTURES_JSON) {
      const accounts = JSON.parse(fs.readFileSync(process.env.F3_AUTH_FIXTURES_JSON, 'utf8'));
      for (const [role, account] of Object.entries(accounts)) {
        await call('Network.clearBrowserCookies');
        await navigate(`${base}/login`, '#login-email');
        await evaluate(`document.querySelector('#login-email').value = ${JSON.stringify(account.email)};
          document.querySelector('#login-password').value = ${JSON.stringify(account.password)};
          document.querySelector('#login-remember').checked = true;
          document.querySelector('form').requestSubmit()`);
        await waitFor(`location.pathname.endsWith('/${role}/dashboard') && !!document.querySelector('#account-heading')`);
        assert.equal(await evaluate(`document.body.textContent.includes('You are now logged in.')`), true);
        const deniedRole = role === 'admin' ? 'customer' : 'admin';
        assert.equal(await evaluate(`fetch('${base}/${deniedRole}/dashboard').then(r => r.status)`), 403);
        const cookies = (await call('Network.getCookies', { urls: [base] })).cookies;
        assert.ok(cookies.some(cookie => cookie.name.startsWith('remember_web_') && cookie.httpOnly));
        for (const cookie of cookies.filter(cookie => cookie.name === 'minimates_f3_qa')) {
          await call('Network.deleteCookies', { name: cookie.name, domain: cookie.domain, path: cookie.path });
        }
        await navigate(`${base}/${role}/dashboard`, '#account-heading');
        assert.equal(await evaluate(`document.querySelector('#account-heading') !== null`), true);
        assert.equal(await evaluate(`fetch('${base}/logout', { method: 'POST' }).then(r => r.status)`), 419);
        await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
        await waitFor(`location.pathname.endsWith('/login') && document.body.textContent.includes('logged out successfully')`);
        await navigate(`${base}/${role}/dashboard`, '#login-email');
        assert.equal(await evaluate(`location.pathname.endsWith('/login')`), true);
      }
      await call('Network.clearBrowserCookies');
      await navigate(`${base}/login`, '#login-email');
      const failures = await evaluate(`(async () => {
        const results = [];
        for (let i = 0; i < 6; i++) {
          const body = new URLSearchParams({ _token: document.querySelector('[name=_token]').value,
            email: 'browser-throttle@example.test', password: 'incorrect-password' });
          results.push(await (await fetch('${base}/login', { method: 'POST',
            headers: { Accept: 'application/json' }, body })).json());
        }
        return results;
      })()`);
      assert.equal(failures[4].errors.email[0], 'Invalid email or password.');
      assert.match(failures[5].errors.email[0], /Too many login attempts/);
      console.log('Browser authentication passed: all roles, role denial, Remember Me recovery, CSRF rejection, logout, protected pages, and rate limiting.');
      // These deliberate failures exercise the backend and are asserted above.
      errors.splice(0, errors.length, ...errors.filter(error => !/^(403|419|422):/.test(error)));
    }
    // Links remain ordinary routes with scripting disabled.
    await call('Emulation.setScriptExecutionDisabled', { value: true });
    await navigate(`${base}/register`, '#register-name');
    assert.equal(await evaluate(`document.querySelector('[data-auth-view="login"]').href`), `${base}/login`);
    await navigate(`${base}/login`, '#login-email');
    assert.deepEqual(errors, []);
    console.log('Browser checks passed: four widths, independent assets, switching, Back/Forward, retained fields, visibility, confirmation, reduced motion, navigation fallback, server errors, and no-JavaScript pages.');
    console.log(`Screenshots: ${output}`);
  } finally {
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    ws.close();
  }
})().catch((error) => { console.error(error); process.exitCode = 1; });
