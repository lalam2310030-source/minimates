/* Run after tools/task-progress-qa.php init, with an isolated server on 8096 and Chrome CDP on 9346. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.TASK_PROGRESS_BASE_URL || 'http://127.0.0.1:8096';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9346';
  const directory = 'storage/app/private/task-progress-qa';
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
  const text = () => evaluate('document.body.textContent');
  const submit = async (selector, note, message) => {
    await evaluate(`(()=>{const form=document.querySelector(${JSON.stringify(selector)});if(form.elements.note)form.elements.note.value=${JSON.stringify(note || '')};form.requestSubmit()})()`);
    await evaluate(`document.querySelector('.task-progress-dialog[open] [data-progress-accept]')?.click()`);
    await wait(`document.readyState === 'complete' && !!document.querySelector('.notice') && document.querySelector('.notice').textContent.includes(${JSON.stringify(message)})`);
  };
  const progressPost = async (url, note, version) => post(url, { version: version ?? await evaluate(`document.querySelector('.task-progress-page input[name="version"]')?.value ?? 0`), ...(note ? { note } : {}) });
  await call('Page.enable');
  await call('Runtime.enable'); await call('Network.enable');
  await call('Network.clearBrowserCookies');
  try {
    await login('customer');
    await navigate(base + '/customer/bidding-posts', '.bidding-form');
    const title = `F6 browser plumbing request ${Date.now()}`;
    await evaluate(`(()=>{const form=document.querySelector('.bidding-form');Object.assign(form.elements.title,{value:${JSON.stringify(title)}});form.elements.category.value='plumbing';form.elements.description.value='Please repair the kitchen tap and inspect the pipes. Bring your tools.';form.elements.location.value='Dhaka';form.elements.budget_min.value='500';form.elements.budget_max.value='2000';form.elements.preferred_date.value=${JSON.stringify(context.preferred_date)};form.elements.bidding_deadline.value=${JSON.stringify(context.bidding_deadline)};form.requestSubmit()})()`);
    await wait(`!!document.querySelector('.notice') && document.querySelector('.notice').textContent.includes('created successfully')`);
    const taskId = Number((await evaluate(`[...document.querySelectorAll('article.detail-card')].find(e=>e.textContent.includes(${JSON.stringify(title)})).querySelector('a[href*="/customer/bidding-posts/"]').href`)).split('/').pop());
    await logout(); await login('provider_a');
    await navigate(base + `/provider/tasks/${taskId}/bid`, '#proposal-form');
    await evaluate(`document.querySelector('#proposal-amount').value='950.25';document.querySelector('#proposal-message').value='I will repair the tap and inspect the pipes with my own tools.';document.querySelector('#proposal-form').requestSubmit()`);
    await wait(`location.pathname.startsWith('/provider/bids/') && !!document.querySelector('.proposal-detail')`);
    const bidId = Number((await evaluate('location.pathname')).split('/').pop());
    await logout(); await login('customer');
    await call('Emulation.setScriptExecutionDisabled', { value: true });
    await navigate(base + `/customer/bidding-posts/${taskId}/bids/${bidId}/confirm`, '[data-selection-form]');
    await evaluate(`document.querySelector('[data-selection-form]').requestSubmit()`);
    await wait(`location.pathname.endsWith('/selection') && !!document.querySelector('.notice')`);
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    await logout(); await login('provider_a');
    await navigate(base + '/provider/assignments', '.assignment-list');
    const assignmentId = Number((await evaluate(`[...document.querySelectorAll('.assignment-card')].find(card=>card.textContent.includes(${JSON.stringify(title)})).querySelector('h2 a').href`)).split('/').pop());
    const providerUrl = base + `/provider/assignments/${assignmentId}/progress`;
    const customerUrl = base + `/customer/assignments/${assignmentId}/progress`;
    await navigate(providerUrl, '.task-progress-page');
    assert.ok((await text()).includes('Acknowledge your assignment'));
    assert.equal(await progressPost(`/provider/assignments/${assignmentId}/start`), 422);
    await navigate(base + `/provider/assignments/${assignmentId}`, '[data-acknowledgement-form]');
    await evaluate(`document.querySelector('input[name="confirmed"]').checked=true;document.querySelector('[data-acknowledgement-form]').requestSubmit()`);
    await wait(`!!document.querySelector('.notice') && document.body.textContent.includes('Assignment acknowledged.')`);
    await call('Emulation.setScriptExecutionDisabled', { value: true });
    await navigate(providerUrl, '.task-progress-page');
    await responsive('provider-ready-no-js');
    await submit('form[action$="/start"]', '', 'Work started.');
    await submit('form[action$="/progress"]', 'Inspected the pipe and replaced the faulty tap.', 'Progress update saved.');
    await navigate(providerUrl, '#completion-note');
    assert.ok((await text()).includes('Inspected the pipe and replaced the faulty tap.'));
    await responsive('provider-in-progress');
    await submit('form[action$="/completion"]', 'Tap repaired and water pressure tested.', 'Completion submitted.');
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    await navigate(providerUrl, '.task-progress-completion');
    assert.ok((await text()).includes('Awaiting customer confirmation'));
    await logout(); await login('customer');
    await navigate(customerUrl, '#revision-note');
    assert.ok((await text()).includes('Tap repaired and water pressure tested.'));
    await evaluate(`document.querySelector('form[action$="/confirm-completion"]').requestSubmit()`);
    await wait(`!!document.querySelector('.task-progress-dialog[open]')`);
    await responsive('customer-confirmation-dialog');
    await evaluate(`document.querySelector('[data-progress-cancel]').click()`);
    await wait(`!document.querySelector('.task-progress-dialog[open]') && document.activeElement.matches('form[action$="/confirm-completion"] button')`);
    assert.ok((await text()).includes('Review completion'));
    const staleVersion = await evaluate(`document.querySelector('input[name="version"]').value`);
    await responsive('customer-review');
    assert.equal(await progressPost(`/customer/assignments/${assignmentId}/request-revision`, '   '), 422);
    await submit('form[action$="/request-revision"]', 'Please seal and retest the remaining pipe joint.', 'Correction requested.');
    await logout(); await login('provider_a');
    await navigate(providerUrl, '#progress-note');
    assert.ok((await text()).includes('Please seal and retest the remaining pipe joint.'));
    await submit('form[action$="/progress"]', 'Sealed and retested the remaining pipe joint.', 'Progress update saved.');
    await submit('form[action$="/completion"]', 'All joints are now sealed and pressure tested.', 'Completion submitted.');
    await logout(); await login('customer');
    await navigate(customerUrl, '#revision-note');
    assert.equal(await progressPost(`/customer/assignments/${assignmentId}/confirm-completion`, null, staleVersion), 422);
    await submit('form[action$="/confirm-completion"]', '', 'Task completed successfully.');
    await responsive('customer-completed');
    assert.equal(await evaluate(`!!document.querySelector('.task-progress-page textarea')`), false);
    await navigate(base + '/customer/dashboard', '#customer-assignments-title');
    assert.ok((await text()).includes('Completed'));
    await logout(); await login('provider_a');
    await navigate(base + '/provider/dashboard', '#recent-assignments');
    assert.ok((await text()).includes('Completed Tasks'));
    await navigate(providerUrl, '.task-progress-confirmation');
    await responsive('provider-completed');
    assert.equal(await progressPost(`/provider/assignments/${assignmentId}/progress`, 'Cannot update a completed task.', 6), 422);
    await logout(); await login('provider_b');
    assert.equal(await evaluate(`fetch(${JSON.stringify(providerUrl)},{headers:{Accept:'application/json'}}).then(r=>r.status)`), 403);
    assert.equal(await progressPost(`/provider/assignments/${assignmentId}/start`, null, 0), 403);
    assert.equal(await progressPost(`/provider/assignments/${assignmentId}/progress`, 'Unauthorized progress attempt.', 0), 403);
    await logout(); await login('other_customer');
    assert.equal(await evaluate(`fetch(${JSON.stringify(customerUrl)},{headers:{Accept:'application/json'}}).then(r=>r.status)`), 403);
    assert.equal(await progressPost(`/customer/assignments/${assignmentId}/confirm-completion`, null, 6), 403);
    await logout();
    assert.equal(await evaluate(`fetch(${JSON.stringify(customerUrl)},{headers:{Accept:'application/json'}}).then(r=>r.status)`), 401);
    assert.deepEqual(errors, []);
    fs.writeFileSync(`${directory}/browser-result.json`, JSON.stringify({ taskId, bidId, assignmentId, result: 'passed', widths: [1440, 1024, 768, 390, 320] }, null, 2));
    console.log('PASS F6 browser lifecycle: task creation, bid, selection, acknowledgement, no-JS start/progress/completion, correction, resubmission, stale confirmation rejection, final confirmation, both dashboards, privacy and five viewport widths; zero JS/asset errors.');
  } finally {
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    ws.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
