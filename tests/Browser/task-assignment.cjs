/* Run after tools/task-assignment-qa.php init, with an isolated server on 8095 and Chrome CDP on 9345. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.TASK_ASSIGNMENT_BASE_URL || 'http://127.0.0.1:8095';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9345';
  const directory = 'storage/app/private/task-assignment-qa';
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
  const login = async label => {
    await navigate(base + '/login', '#login-email');
    const account = context.accounts[label];
    await evaluate(`document.querySelector('#login-email').value=${JSON.stringify(account.email)};document.querySelector('#login-password').value=${JSON.stringify(account.password)};document.querySelector('.auth-form').requestSubmit()`);
    await wait(`location.pathname === '/${label.includes('customer') ? 'customer' : 'provider'}/dashboard' && document.readyState === 'complete'`);
  };
  const logout = async () => {
    await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
    await wait(`location.pathname === '/login' && document.readyState === 'complete' && !!document.querySelector('#login-email')`);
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
  let taskId;
  const bids = {};
  try {
    await call('Page.enable'); await call('Runtime.enable'); await call('Network.enable');
    await call('Emulation.setFocusEmulationEnabled', { enabled: true });
    await call('Network.clearBrowserCookies');
    await login('customer');
    await navigate(base + '/customer/bidding-posts', '.bidding-form');
    const title = `F5 browser plumbing request ${Date.now()}`;
    await evaluate(`const form=document.querySelector('.bidding-form');form.elements.title.value=${JSON.stringify(title)};form.elements.category.value='plumbing';form.elements.description.value='Please repair the kitchen tap and inspect the pipes. Bring your tools.';form.elements.location.value='Dhaka';form.elements.budget_min.value='500';form.elements.budget_max.value='2000';form.elements.preferred_date.value=${JSON.stringify(context.preferred_date)};form.elements.bidding_deadline.value=${JSON.stringify(context.bidding_deadline)};form.requestSubmit()`);
    await wait(`!!document.querySelector('.notice') && document.querySelector('.notice').textContent.includes('created successfully')`);
    taskId = Number((await evaluate(`[...document.querySelectorAll('article.detail-card')].find(e=>e.textContent.includes(${JSON.stringify(title)})).querySelector('a[href*="/customer/bidding-posts/"]').href`)).split('/').pop());
    for (const label of ['provider_a', 'provider_b']) {
      await logout(); await login(label);
      await navigate(base + `/provider/tasks/${taskId}/bid`, '#proposal-form');
      await evaluate(`document.querySelector('#proposal-amount').value=${label === 'provider_a' ? 950.25 : 1250.50};document.querySelector('#proposal-message').value='I will repair the kitchen tap and inspect the pipes with my own tools.';document.querySelector('#proposal-form').requestSubmit()`);
      await wait(`location.pathname.startsWith('/provider/bids/') && !!document.querySelector('.proposal-detail')`);
      bids[label] = Number((await evaluate('location.pathname')).split('/').pop());
    }
    await logout(); await login('other_customer');
    assert.equal(await evaluate(`fetch('/customer/bidding-posts/${taskId}/bids',{headers:{Accept:'application/json'}}).then(r=>r.status)`), 404);
    assert.equal(await post(`/customer/bidding-posts/${taskId}/bids/${bids.provider_a}/accept`, { confirmed: 1 }), 404);
    await logout(); await login('customer');
    await navigate(base + `/customer/bidding-posts/${taskId}/bids`, '.selection-grid');
    assert.equal(await evaluate(`document.querySelectorAll('.selection-card').length`), 2);
    await responsive('comparison');
    const confirmUrl = base + `/customer/bidding-posts/${taskId}/bids/${bids.provider_a}/confirm`;
    await call('Emulation.setScriptExecutionDisabled', { value: true });
    await navigate(confirmUrl, '[data-selection-form]');
    assert.equal(await evaluate(`!!document.querySelector('form[method="post"] input[name="confirmed"]')`), true);
    await responsive('confirmation-no-js');
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    await navigate(base + `/customer/bidding-posts/${taskId}/bids`, '.selection-grid');
    await evaluate(`document.querySelector('#proposal-${bids.provider_a} [data-selection-open]').click()`);
    await wait(`document.querySelector('dialog').open`);
    assert.equal(await evaluate(`document.querySelector('[data-selection-provider]').textContent`), 'Provider A F5 QA');
    await responsive('confirmation-dialog');
    await call('Page.bringToFront');
    await evaluate(`document.querySelector('[data-selection-cancel]').focus()`);
    // This headless host drops CDP key events in mobile emulation. Exercise the actual dialog handler.
    await evaluate(`document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }))`);
    await wait(`!document.querySelector('dialog').open`);
    await wait(`document.activeElement.matches('[data-selection-open]')`);
    assert.equal(await evaluate(`document.activeElement.matches('[data-selection-open]')`), true);
    await evaluate(`document.querySelector('#proposal-${bids.provider_a} [data-selection-open]').click();document.querySelector('dialog form').requestSubmit()`);
    await wait(`location.pathname.endsWith('/selection') && !!document.querySelector('.notice')`);
    assert.equal(await evaluate(`document.body.textContent.includes('Provider selected successfully.') && document.body.textContent.includes('BDT 950.25')`), true);
    await responsive('selected');
    assert.equal(await post(`/customer/bidding-posts/${taskId}/bids/${bids.provider_b}/accept`, { confirmed: 1 }), 422);
    assert.equal(await post(`/customer/bidding-posts/${context.withdrawn_task}/bids/${context.withdrawn_bid}/accept`, { confirmed: 1 }), 422);
    await call('Emulation.setScriptExecutionDisabled', { value: true });
    await navigate(base + `/customer/bidding-posts/${context.fallback_task}/bids/${context.fallback_bid}/confirm`, '[data-selection-form]');
    await evaluate(`document.querySelector('[data-selection-form]').requestSubmit()`);
    await wait(`location.pathname === '/customer/bidding-posts/${context.fallback_task}/selection' && document.readyState === 'complete'`);
    assert.equal(await evaluate(`document.body.textContent.includes('Provider selected successfully.')`), true);
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    await logout(); await login('provider_a');
    await navigate(base + `/provider/bids/${bids.provider_a}`, '.proposal-detail');
    assert.equal(await evaluate(`document.body.textContent.includes('Your bid was accepted') && !document.querySelector('.proposal-withdraw')`), true);
    assert.equal(await post(`/provider/bids/${bids.provider_a}/withdraw`, {}, 'PATCH'), 422);
    assert.equal(await post(`/customer/bidding-posts/${taskId}/bids/${bids.provider_a}/accept`, { confirmed: 1 }), 403);
    await responsive('provider-accepted');
    await navigate(base + '/provider/assignments', '.assignment-list');
    assert.equal(await evaluate(`document.body.textContent.includes(${JSON.stringify(title)})`), true);
    await responsive('assignment-list');
    const assignmentUrl = await evaluate(`[...document.querySelectorAll('.assignment-card')].find(card=>card.textContent.includes(${JSON.stringify(title)})).querySelector('h2 a').href`);
    const assignmentId = Number(assignmentUrl.split('/').pop());
    await call('Emulation.setScriptExecutionDisabled', { value: true });
    await navigate(assignmentUrl, '[data-acknowledgement-form]');
    await responsive('assignment-details-no-js');
    await evaluate(`document.querySelector('input[name="confirmed"]').checked=true;document.querySelector('[data-acknowledgement-form]').requestSubmit()`);
    await wait(`!!document.querySelector('.notice') && document.body.textContent.includes('Assignment acknowledged.') && !document.querySelector('[data-acknowledgement-form]')`);
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    await navigate(assignmentUrl, '.assignment-summary');
    assert.equal(await evaluate(`document.body.textContent.includes('Provider Acknowledged')`), true);
    assert.equal(await post(`/provider/assignments/${assignmentId}/acknowledge`, { confirmed: 1 }), 200);
    await navigate(base + '/provider/dashboard', '#recent-assignments');
    await responsive('provider-dashboard');
    const receiptForm = await evaluate(`!!document.querySelector('[data-acknowledgement-form]')`);
    if (receiptForm) {
      await evaluate(`const form=document.querySelector('[data-acknowledgement-form]');form.querySelector('input[name="confirmed"]').checked=true;form.requestSubmit()`);
      await wait(`location.pathname.startsWith('/provider/assignments/') && !!document.querySelector('.notice') && document.body.textContent.includes('Provider Acknowledged')`);
    }
    await logout(); await login('customer');
    await navigate(base + '/customer/dashboard', '#customer-assignments-title');
    assert.equal(await evaluate(`!!document.querySelector('#customer-assignments-title').closest('main')`), true);
    await responsive('customer-dashboard');
    await navigate(base + `/customer/assignments/${assignmentId}`, '.assignment-summary');
    assert.equal(await evaluate(`document.body.textContent.includes('Provider A F5 QA') && document.body.textContent.includes('Your selected provider has acknowledged the assignment.')`), true);
    await responsive('customer-assignment');
    await navigate(base + `/customer/bidding-posts/${taskId}`, '.provider-panel');
    assert.equal(await evaluate(`document.body.textContent.includes('Your selected provider has acknowledged the assignment.')`), true);
    assert.equal(await post(`/provider/assignments/${assignmentId}/acknowledge`, { confirmed: 1 }), 403);
    await logout(); await login('other_customer');
    assert.equal(await evaluate(`fetch('/customer/assignments/${assignmentId}',{headers:{Accept:'application/json'}}).then(r=>r.status)`), 403);
    await logout(); await login('provider_b');
    await navigate(base + `/provider/bids/${bids.provider_b}`, '.proposal-detail');
    assert.equal(await evaluate(`document.body.textContent.includes('Not Selected')`), true);
    assert.equal(await post(`/provider/tasks/${taskId}/bids`, { amount: 800, message: 'This proposal must be rejected after the customer selected a winner.' }), 422);
    assert.equal(await evaluate(`fetch('/provider/assignments/${assignmentId}',{headers:{Accept:'application/json'}}).then(r=>r.status)`), 403);
    assert.equal(await post(`/provider/assignments/${assignmentId}/acknowledge`, { confirmed: 1 }), 403);
    await navigate(base + '/provider/assignments', '.assignment-list');
    assert.equal(await evaluate(`document.body.textContent.includes(${JSON.stringify(title)})`), false);
    await logout();
    assert.equal(await evaluate(`fetch('/provider/assignments/${assignmentId}',{headers:{Accept:'application/json'}}).then(r=>r.status)`), 401);
    assert.equal(await post(`/customer/bidding-posts/${taskId}/bids/${bids.provider_a}/accept`, { confirmed: 1 }), 401);
    assert.deepEqual(errors, []);
    fs.writeFileSync(`${directory}/browser-result.json`, JSON.stringify({ taskId, bids, result: 'passed', widths: [1440, 1024, 768, 390, 320] }, null, 2));
    console.log('F5 assignments: persisted no-JS acknowledgement, provider/customer privacy, repeat safety, responsive pages. F4 regression: customer creation, two provider bids, owner security, comparison, JavaScript-free confirmation, dialog Escape/focus, acceptance, duplicate rejection, provider states, winning withdrawal denial, guest/provider denial, five widths, zero JS/asset errors.');
  } finally {
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    ws.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
