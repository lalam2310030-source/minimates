/* Run after tools/admin-management-qa.php init, with an isolated server on 8099 and Chrome CDP on 9349. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.ADMIN_MANAGEMENT_BASE_URL || 'http://127.0.0.1:8099';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9349';
  const directory = 'storage/app/private/admin-management-qa';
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
    require('node:child_process').execFileSync('php', ['tools/admin-management-qa.php', 'reset-qa-cache'], {stdio:'pipe'});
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

  const decision=(state,reason='Reviewed this concern and recorded a platform policy decision.')=>({expected_status:state,reason,confirmed:'1'});
  const newestRequest=async()=>{
    await navigate(base+'/admin/verification?status=pending','#admin-main');
    return evaluate(`document.querySelector('.admin-table tbody a').href.split('/').pop()`);
  };
  await login('provider');
  await navigate(base+'/provider/verification','.management-member-content');
  await evaluate(`document.querySelector('[name=professional_details]').value='I have four years of professional plumbing experience and relevant service training for household repairs.';document.querySelector('form[action$="/provider/verification"]').requestSubmit()`);
  await wait(`document.readyState==='complete' && document.body.innerText.includes('Pending')`);
  await login('admin');
  let verification=await newestRequest();
  await navigate(base+'/admin/verification/'+verification,'#admin-main');
  await formPost('/admin/verification/'+verification+'/reject',decision('pending','Please add details about your relevant professional training.'));
  await login('provider');
  await navigate(base+'/provider/verification','.management-member-content');
  await bodyContains('Please add details');
  await evaluate(`document.querySelector('[name=professional_details]').value='Updated professional training and four years of experience with plumbing maintenance and safe household repairs.';document.querySelector('form[action$="/provider/verification"]').requestSubmit()`);
  await wait(`document.readyState==='complete' && document.body.innerText.includes('Pending')`);
  await login('admin');
  verification=await newestRequest();
  await navigate(base+'/admin/verification/'+verification,'#admin-main');
  await formPost('/admin/verification/'+verification+'/approve',decision('pending'));
  await navigate(base+'/admin/providers/'+context.accounts.provider.id,'#admin-main');
  await bodyContains('Verified');

  await login('provider');
  await navigate(base+'/provider/tasks/'+context.open_task,'main');
  await bodyContains('F8.1 moderation visibility test');
  await navigate(base+'/reports/create?target_type=task&target_id='+context.open_task,'.management-member-content');
  await evaluate(`document.querySelector('[name=reason]').value='inappropriate_content';document.querySelector('textarea[name=description]').value='Please review this task content for a possible platform policy concern.';document.querySelector('form[action$="/reports"]').requestSubmit()`);
  await wait(`location.pathname==='/reports' && document.readyState==='complete' && document.body.innerText.includes('Report submitted')`);
  const savedProviderCookies=(await call('Network.getCookies',{urls:[base]})).cookies;
  await login('admin');
  await navigate(base+'/admin/reports?status=submitted','#admin-main');
  const report=await evaluate(`document.querySelector('.admin-table tbody a').href.split('/').pop()`);
  await navigate(base+'/admin/reports/'+report,'#admin-main');
  await formPost('/admin/reports/'+report+'/review',decision('submitted'));
  await formPost('/admin/reports/'+report+'/resolve',decision('under_review','Concern reviewed. Task visibility is managed through a separate moderation decision.'));
  await navigate(base+'/admin/tasks/'+context.open_task,'#admin-main');
  await formPost('/admin/tasks/'+context.open_task+'/hide',decision('visible'));
  await navigate(base+'/admin/providers/'+context.accounts.provider.id,'#admin-main');
  await formPost('/admin/providers/'+context.accounts.provider.id+'/suspend',{...decision('active'),_method:'PATCH'});
  await call('Network.clearBrowserCookies');
  await call('Network.setCookies',{cookies:savedProviderCookies.map(({name,value,domain,path,expires,httpOnly,secure,sameSite})=>({name,value,domain,path,expires,httpOnly,secure,sameSite}))});
  await call('Page.navigate',{url:base+'/provider/dashboard'});
  await wait(`location.pathname==='/login' && document.readyState==='complete' && !!document.querySelector('input[name=email]')`);
  await bodyContains('Your account is suspended');
  // Reactivation does not alter existing work or verification approval.
  await login('admin');
  await navigate(base+'/admin/providers/'+context.accounts.provider.id,'#admin-main');
  await formPost('/admin/providers/'+context.accounts.provider.id+'/reactivate',{...decision('suspended'),_method:'PATCH'});
  await login('provider');
  await navigate(base+'/provider/tasks','main');
  assert.equal(await evaluate(`document.body.innerText.includes('F8.1 moderation visibility test')`),false);
  assert.equal(await get('/provider/tasks/'+context.open_task),404);
  await navigate(base+'/provider/assignments/'+context.assignment+'/progress','main');
  await bodyContains('Completed');
  await navigate(base+'/provider/verification','.management-member-content');
  await bodyContains('Approved');
  await login('admin');
  await navigate(base+'/admin/tasks/'+context.open_task,'#admin-main');
  await formPost('/admin/tasks/'+context.open_task+'/restore',decision('hidden'));
  await login('customer');
  await navigate(base+'/reports/create?target_type=user&target_id='+context.accounts.provider.id,'.management-member-content');
  await evaluate(`document.querySelector('[name=reason]').value='other';document.querySelector('textarea[name=description]').value='Please review a separate concern related to this provider assignment.';document.querySelector('form[action$="/reports"]').requestSubmit()`);
  await wait(`location.pathname==='/reports' && document.readyState==='complete'`);
  await login('admin');
  await navigate(base+'/admin/reports?status=submitted','#admin-main');
  const other=await evaluate(`document.querySelector('.admin-table tbody a').href.split('/').pop()`);
  await navigate(base+'/admin/reports/'+other,'#admin-main');
  await formPost('/admin/reports/'+other+'/dismiss',decision('submitted'));
  await navigate(base+'/admin/customers/'+context.accounts.customer.id,'#admin-main');
  await formPost('/admin/customers/'+context.accounts.customer.id+'/suspend',{...decision('active'),_method:'PATCH'});
  await formPost('/admin/customers/'+context.accounts.customer.id+'/reactivate',{...decision('suspended'),_method:'PATCH'});
  for(const page of ['/admin','/admin/customers','/admin/providers','/admin/customers/'+context.accounts.customer.id,'/admin/providers/'+context.accounts.provider.id,'/admin/tasks/'+context.open_task,'/admin/verification','/admin/verification/'+verification,'/admin/reports','/admin/reports/'+report,'/admin/audit']){
    await navigate(base+page,'#admin-main');
    await responsive('f81'+page.replaceAll('/','-'));
  }
  await navigate(base+'/admin/tasks/'+context.open_task,'#admin-main');
  await call('Emulation.setScriptExecutionDisabled',{value:true});
  await evaluate(`document.querySelector('details').open=true;const f=document.querySelector('[data-management-form]');f.querySelector('[name=reason]').value='Reviewed the content and confirmed a temporary visibility restriction.';f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()`);
  await new Promise(resolve=>setTimeout(resolve,700));
  await call('Emulation.setScriptExecutionDisabled',{value:false});
  await wait(`document.readyState==='complete' && document.body.innerText.includes('Hidden')`);
  await formPost('/admin/tasks/'+context.open_task+'/restore',decision('hidden'));
  assert.deepEqual(errors,[]);
  console.log('PASS F8.1 browser: real booking/F6 completion; verification rejection/resubmission/approval; reports review/resolve/dismiss; suspension blocks pre-existing session; reactivation; hidden discovery; restore; audit; no-JS confirmation; 11 admin pages at five widths; no overflow or asset/JS errors.');
  ws.close();
})().catch(error=>{console.error(error);process.exit(1);});
