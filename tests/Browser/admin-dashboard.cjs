/* Run after tools/admin-dashboard-qa.php init, with an isolated server on 8098 and Chrome CDP on 9348. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.ADMIN_AUTH_BASE_URL || 'http://127.0.0.1:8098';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9348';
  const directory = 'storage/app/private/admin-dashboard-qa';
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

  await call('Page.enable');
  await call('Runtime.enable');
  await call('Network.enable');
  const csrf = () => evaluate('document.querySelector("input[name=_token]").value');
  const get = (url) => evaluate(`fetch(${JSON.stringify(base + url)},{headers:{Accept:'application/json'}}).then(r=>r.status)`);
  const formPost = async (url, values) => {
    const result = await evaluate(`(async()=>{const data=new FormData();data.set('_token',${JSON.stringify(await csrf())});for(const[k,v]of Object.entries(${JSON.stringify(values)}))data.set(k,v);const r=await fetch(${JSON.stringify(base + url)},{method:'POST',body:data,headers:{Accept:'application/json'}});return {status:r.status,body:await r.text()}})()`);
    assert.equal(result.status, 200, `${url}: ${result.status} ${result.body.slice(0, 200)}`);
  };
  const login = async role => {
    require('node:child_process').execFileSync('php', ['tools/admin-dashboard-qa.php', 'reset-qa-cache'], {stdio:'pipe'});
    await call('Network.clearBrowserCookies');
    await navigate(base + (role === 'admin' ? '/admin/login' : '/login'), 'input[name=email]');
    await evaluate(`document.querySelector('input[name=email]').value=${JSON.stringify(context.accounts[role].email)};document.querySelector('input[name=password]').value=${JSON.stringify(context.accounts[role].password)};document.querySelector('form').requestSubmit()`);
    await wait(`document.readyState==='complete' && !location.pathname.endsWith('/login') && !!document.querySelector('form[action$="/logout"]')`);
  };
  const bodyContains = async text => assert.equal(await evaluate(`document.body.innerText.includes(${JSON.stringify(text)})`), true, `Missing ${text}`);

  await call('Network.clearBrowserCookies');
  await navigate(base + '/admin/login', 'input[name=email]');
  assert.equal(await get('/admin'), 401);
  await login('customer');
  assert.equal(await get('/admin/bookings'), 403);
  await navigate(base + '/customer/bookings/create?service=home-cleaning', '#booking-form');
  await evaluate(`document.querySelector('[name=booking_date]').value=${JSON.stringify(new Date(Date.now()+3*86400000).toISOString().slice(0,10))};document.querySelector('[name=service_address]').value='QA residence, Dhaka';document.querySelector('#booking-form').requestSubmit()`);
  await wait(`location.pathname.startsWith('/customer/bookings/') && !location.pathname.endsWith('/create') && document.readyState==='complete'`);
  await bodyContains('Pending');

  await login('provider');
  assert.equal(await get('/admin/tasks'), 403);
  await navigate(base + '/provider/assignments/' + context.assignment, 'main');
  await formPost('/provider/assignments/' + context.assignment + '/acknowledge', {confirmed: '1'});
  await navigate(base + '/provider/assignments/' + context.assignment + '/progress', 'main');
  await formPost('/provider/assignments/' + context.assignment + '/start', {version: 0});
  await formPost('/provider/assignments/' + context.assignment + '/progress', {version: 1, note:'Inspected the plumbing and repaired the faulty tap.'});
  await formPost('/provider/assignments/' + context.assignment + '/completion', {version: 2, note:'Repair completed and tested for leaks under pressure.'});
  await login('customer');
  await navigate(base + '/customer/assignments/' + context.assignment + '/progress', 'main');
  await formPost('/customer/assignments/' + context.assignment + '/request-revision', {version: 3, note:'Please inspect the remaining leak near the pipe joint.'});
  await login('provider');
  await navigate(base + '/provider/assignments/' + context.assignment + '/progress', 'main');
  await formPost('/provider/assignments/' + context.assignment + '/completion', {version: 4, note:'The pipe joint is sealed and all leaks are resolved.'});
  await login('customer');
  await navigate(base + '/customer/assignments/' + context.assignment + '/progress', 'main');
  await formPost('/customer/assignments/' + context.assignment + '/confirm-completion', {version: 5});

  await login('admin');
  for (const page of ['', '/customers', '/providers', '/bookings', '/tasks', '/bids', '/assignments', '/analytics', '/audit', '/customers/' + context.accounts.customer.id, '/providers/' + context.accounts.provider.id, '/bookings/1', '/tasks/' + context.task, '/assignments/' + context.assignment]) {
    await navigate(base + '/admin' + page, '#admin-main');
    await responsive('f8' + (page.replaceAll('/', '-') || '-overview'));
    assert.equal(await evaluate('Array.from(document.styleSheets).every(s=>{try{return s.cssRules.length>0}catch{return true}})'), true);
  }
  await navigate(base + '/admin/customers?q=Customer', '#admin-main');
  await bodyContains('Customer F8 QA');
  await navigate(base + '/admin/customers?page=2', '#admin-main');
  await bodyContains('Page 2 of 2');
  await navigate(base + '/admin/providers/' + context.accounts.provider.id, '#admin-main');
  await bodyContains('Local plumbing specialist');
  await bodyContains('Verification not implemented');
  await navigate(base + '/admin/bookings?status=pending', '#admin-main');
  await bodyContains('Customer F8 QA');
  await navigate(base + '/admin/tasks/' + context.task, '#admin-main');
  await bodyContains('Selected offer');
  await bodyContains('BDT 950.25');
  await navigate(base + '/admin/assignments/' + context.assignment, '#admin-main');
  await bodyContains('Completion confirmed');
  await bodyContains('Correction requested');
  await bodyContains('Please inspect the remaining leak');
  await bodyContains('Inspected the plumbing');
  await bodyContains('Provider F8 QA');

  // Keyboard-operated mobile navigation and Escape restore focus.
  await evaluate(`document.querySelector('.admin-menu').focus();document.querySelector('.admin-menu').click()`);
  assert.equal(await evaluate(`document.querySelector('.admin-menu').getAttribute('aria-expanded')`), 'true');
  await call('Input.dispatchKeyEvent', {type:'keyDown', key:'Escape', code:'Escape'});
  assert.equal(await evaluate(`document.activeElement === document.querySelector('.admin-menu') && document.querySelector('.admin-menu').getAttribute('aria-expanded')==='false'`), true);
  // GET filtering and navigation must work without JavaScript.
  await call('Emulation.setScriptExecutionDisabled', {value:true});
  await call('Page.navigate', {url:base + '/admin/tasks?status=closed&category=plumbing'});
  await new Promise(resolve=>setTimeout(resolve,800));
  await call('Emulation.setScriptExecutionDisabled', {value:false});
  await wait(`document.readyState==='complete' && !!document.querySelector('#admin-main')`);
  await bodyContains('F8 kitchen plumbing inspection');
  assert.equal(await evaluate(`getComputedStyle(document.querySelector('.admin-sidebar')).display!=='none'`), true);
  assert.deepEqual(errors, []);
  console.log('PASS: isolated MariaDB booking, F5/F6 progress and correction through HTTP, all 14 admin pages at 1440/1024/768/390/320px, search, pagination, details, selected bids, analytics, audit, keyboard menu, no-JS filters and role protection; no asset or JS errors.');
  ws.close();
})().catch(error => {console.error(error); process.exit(1);});
