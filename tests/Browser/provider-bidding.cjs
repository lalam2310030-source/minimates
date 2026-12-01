/* F3 end-to-end QA against the isolated MariaDB database from tools/provider-bidding-qa.php. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.PROVIDER_BIDDING_BASE_URL || 'http://127.0.0.1:8093';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9343';
  const context = JSON.parse(fs.readFileSync('storage/app/private/provider-bidding-qa/context.json', 'utf8'));
  const target = (await (await fetch(`${debug}/json`)).json()).find(t => t.type === 'page');
  assert.ok(target, 'Dedicated Chrome debug page required');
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
      if (message.error) task.reject(new Error(message.error.message)); else task.resolve(message.result);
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
    await wait(`document.readyState === 'complete' && !!document.querySelector(${JSON.stringify(selector)})`);
  };
  const login = async label => {
    await navigate(base + '/login', '#login-email');
    const account = context.accounts[label];
    await evaluate(`document.querySelector('#login-email').value=${JSON.stringify(account.email)};document.querySelector('#login-password').value=${JSON.stringify(account.password)};document.querySelector('.auth-form').requestSubmit()`);
    await wait(`location.pathname === '/${label.includes('customer') ? 'customer' : 'provider'}/dashboard' && document.readyState === 'complete'`);
  };
  const logout = async () => {
    await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
    await wait(`location.pathname === '/login' && !!document.querySelector('#login-email')`);
  };
  const output = path.resolve('storage/app/private/provider-bidding-qa/screenshots');
  fs.mkdirSync(output, { recursive: true });
  const screenshot = async name => {
    await evaluate('document.fonts.ready.then(() => true)');
    const result = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    fs.writeFileSync(path.join(output, `${name}.png`), Buffer.from(result.data, 'base64'));
  };
  const responsive = async name => {
    for (const width of [1440, 1024, 768, 390, 320]) {
      await call('Emulation.setDeviceMetricsOverride', { width, height: 1100, deviceScaleFactor: 1, mobile: width < 600 });
      assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true, `${name} overflows at ${width}px`);
      if ([1440, 390].includes(width)) await screenshot(`${name}-${width}`);
    }
  };
  const stats = () => evaluate(`Object.fromEntries([...document.querySelectorAll('.provider-stat')].map(e=>[e.querySelector('span').textContent,Number(e.querySelector('strong').textContent)]))`);
  let taskId;
  let bidId;
  try {
    await call('Page.enable'); await call('Runtime.enable'); await call('Network.enable');
    await call('Network.clearBrowserCookies');
    await login('customer');
    await navigate(base + '/customer/bidding-posts', '.bidding-form');
    await evaluate(`const form=document.querySelector('.bidding-form');form.elements.title.value='F3 browser plumbing request';form.elements.category.value='plumbing';form.elements.description.value='Please repair the kitchen tap and inspect the pipes. Bring all necessary tools.';form.elements.location.value='Dhanmondi, Dhaka';form.elements.budget_min.value='500';form.elements.budget_max.value='1500';form.elements.preferred_date.value=${JSON.stringify(context.preferred_date)};form.elements.bidding_deadline.value=${JSON.stringify(context.bidding_deadline)};form.requestSubmit()`);
    await wait(`!!document.querySelector('.notice') && document.querySelector('.notice').textContent.includes('created successfully')`);
    const receivedUrl = await evaluate(`[...document.querySelectorAll('article.detail-card')].find(e=>e.textContent.includes('F3 browser plumbing request')).querySelector('a[href*="/customer/bidding-posts/"]').href`);
    taskId = Number(receivedUrl.split('/').pop());
    await navigate(receivedUrl, '#received-proposals-title');
    assert.equal(await evaluate(`document.body.textContent.includes('No proposals yet.')`), true);
    await logout(); await login('provider');
    await navigate(base + '/provider/tasks', '.provider-filter');
    await evaluate(`[...document.querySelectorAll('.provider-task-card h3 a')].find(e=>e.textContent==='F3 browser plumbing request').click()`);
    await wait(`location.pathname==='/provider/tasks/${taskId}' && !!document.querySelector('.provider-budget')`);
    await evaluate(`document.querySelector('a[href$="/bid"]').click()`);
    await wait(`!!document.querySelector('#proposal-form')`);
    await responsive('submit-proposal');
    const invalid = await evaluate(`(async()=>{const form=document.querySelector('#proposal-form');const data=new FormData(form);data.set('amount','0');data.set('message','A sufficiently detailed proposal message.');const r=await fetch(form.action,{method:'POST',body:data,headers:{Accept:'application/json'}});return r.status})()`);
    assert.equal(invalid, 422);
    await evaluate(`document.querySelector('#proposal-amount').value='3000.50';document.querySelector('#proposal-amount').dispatchEvent(new Event('input'));document.querySelector('#proposal-message').value='I will bring professional tools and repair your kitchen tap. This includes materials and a complete inspection.';document.querySelector('#proposal-message').dispatchEvent(new Event('input'))`);
    assert.equal(await evaluate(`document.querySelector('#budget-feedback').textContent.includes('outside')`), true);
    await evaluate(`document.querySelector('#proposal-form').requestSubmit()`);
    await wait(`!!document.querySelector('.proposal-detail') && !!document.querySelector('.notice')`);
    bidId = Number((await evaluate('location.pathname')).split('/').pop());
    assert.equal(await evaluate(`document.querySelector('.proposal-price').textContent`), 'BDT 3,000.50');
    await responsive('proposal-details');
    await navigate(base + '/provider/bids', '.provider-bid-filter');
    assert.equal(await evaluate(`document.querySelectorAll('.provider-bid').length`), 1);
    await responsive('my-bids');
    await navigate(base + '/provider/dashboard', '.provider-stats');
    assert.equal((await stats())['Submitted bids'], 1);
    const duplicateStatus = await evaluate(`(async()=>{const data=new FormData();data.set('_token',document.querySelector('input[name="_token"]').value);data.set('amount','999');data.set('message','This duplicate proposal must be rejected safely.');return(await fetch('/provider/tasks/${taskId}/bids',{method:'POST',body:data,headers:{Accept:'application/json'}})).status})()`);
    assert.equal(duplicateStatus, 422);
    await logout(); await login('customer');
    await navigate(receivedUrl, '#received-proposals-title');
    assert.equal(await evaluate(`document.body.textContent.includes('1 submitted') && document.body.textContent.includes('Provider QA') && document.body.textContent.includes('BDT 3,000.50')`), true);
    assert.equal(await evaluate(`document.body.textContent.includes('provider@f3.example.test')`), false);
    await responsive('received-proposals');
    await logout(); await login('other_customer');
    const deniedCustomer = await evaluate(`fetch('/customer/bidding-posts/${taskId}',{headers:{Accept:'application/json'}}).then(r=>r.status)`);
    assert.equal(deniedCustomer, 404);
    await logout(); await login('other_provider');
    const deniedBid = await evaluate(`fetch('/provider/bids/${bidId}',{headers:{Accept:'application/json'}}).then(r=>r.status)`);
    assert.equal(deniedBid, 404);
    const deniedWithdraw = await evaluate(`(async()=>{const data=new FormData();data.set('_token',document.querySelector('input[name="_token"]').value);data.set('_method','PATCH');return(await fetch('/provider/bids/${bidId}/withdraw',{method:'POST',body:data,headers:{Accept:'application/json'}})).status})()`);
    assert.equal(deniedWithdraw, 404);
    await logout(); await login('provider');
    await navigate(base + `/provider/bids/${bidId}`, '.proposal-detail');
    // Headless Chrome in this environment auto-dismisses native confirm dialogs.
    // Exercise both choices with a confirm stub while keeping the application's real submit listener.
    await evaluate(`window.confirm=()=>false;document.querySelector('.proposal-withdraw').requestSubmit()`);
    assert.equal(await evaluate(`document.querySelector('.proposal-status').textContent`), 'Submitted');
    await evaluate(`window.confirm=message=>{window.qaConfirmation=message;return true};document.querySelector('.proposal-withdraw').requestSubmit()`);
    await wait(`!!document.querySelector('.notice') && document.querySelector('.notice').textContent.includes('withdrawn')`);
    assert.equal(await evaluate(`document.querySelector('.proposal-status').textContent`), 'Withdrawn');
    assert.equal(await evaluate(`!!document.querySelector('.proposal-withdraw')`), false);
    await navigate(base + '/provider/dashboard', '.provider-stats');
    assert.equal((await stats())['Withdrawn bids'], 1);
    assert.equal((await stats())['Submitted bids'], 0);
    await responsive('dashboard');
    await logout(); await login('customer');
    await navigate(receivedUrl, '#received-proposals-title');
    assert.equal(await evaluate(`document.body.textContent.includes('0 submitted') && document.body.textContent.includes('Withdrawn')`), true);
    assert.deepEqual(errors, []);
    fs.writeFileSync(path.resolve('storage/app/private/provider-bidding-qa/browser-result.json'), JSON.stringify({ taskId, bidId, result: 'passed', widths: [1440, 1024, 768, 390, 320] }, null, 2));
    console.log('F3 MariaDB browser QA passed: customer task creation, provider submission, budget warning, My Bids, customer received proposals, duplicate rejection, both ownership checks, withdrawal, live counts, and 5 responsive pages at 5 widths.');
  } finally { ws.close(); }
})().catch(error => { console.error(error); process.exit(1); });
