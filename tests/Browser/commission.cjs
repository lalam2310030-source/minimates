/* Run after tools/commission-qa.php init, with an isolated server on 8103 and Chrome CDP on 9353. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.PAYMENTS_BASE_URL || 'http://127.0.0.1:8103';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9353';
  const directory = 'storage/app/private/' + (process.env.COMMISSION_QA_RUN || 'commission-qa');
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
    require('node:child_process').execFileSync('php', ['tools/commission-qa.php', 'reset-qa-cache'], {stdio:'pipe'});
    await call('Network.clearBrowserCookies');
    await navigate(base + (role === 'admin' ? '/admin/login' : '/login'), 'input[name=email]');
    await evaluate(`document.querySelector('input[name=email]').value=${JSON.stringify(context.accounts[role].email)};document.querySelector('input[name=password]').value=${JSON.stringify(context.accounts[role].password)};document.querySelector('form').requestSubmit()`);
    await wait(`document.readyState==='complete' && !location.pathname.endsWith('/login') && !!document.querySelector('form[action$="/logout"]')`);
  };
  const bodyContains = async text => assert.equal(await evaluate(`document.body.innerText.includes(${JSON.stringify(text)})`), true, `Missing ${text}`);



  const send=async(url,data)=>evaluate(`(async()=>{const f=new FormData();f.set('_token',document.querySelector('[name=_token]').value);for(const[k,v]of Object.entries(${JSON.stringify(data)}))f.set(k,v);const r=await fetch(${JSON.stringify(base+url)},{method:'POST',body:f,headers:{Accept:'application/json'}});return {status:r.status,body:await r.text()}})()`);
  const accepted=async(url,data)=>{const r=await send(url,data);assert.equal(r.status,200,`${url}: ${r.status} ${r.body.slice(0,300)}`);};
  const rejected=async(url,data,status=422)=>assert.equal((await send(url,data)).status,status,url);
  const reason='Reviewed the academic settlement records and confirmed this separate simulated financial operation.';
  const nativeSubmit=async suffix=>evaluate(`(()=>{const f=document.querySelector('form[action$=${JSON.stringify(suffix)}]');f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()})()`);
  const initiateCustomer=async assignment=>{
    await navigate(base+'/customer/assignments/'+assignment,'main');await nativeSubmit('/payments/initiate');
    await wait(`location.pathname.startsWith('/payments/') && document.readyState==='complete' && !!document.querySelector('[data-payment-preview]')`);
    return await evaluate(`location.pathname.split('/').pop()`);
  };
  const obligationFromList=async title=>{
    await navigate(base+'/provider/commissions','main');
    return await evaluate(`[...document.querySelectorAll('article.provider-panel')].find(e=>e.innerText.includes(${JSON.stringify(title)})).querySelector('a[href*="/provider/commissions/"]').href.split('/').at(-2)`);
  };
  await login('provider');
  const cashAssignment=context.assignments.cash;
  await navigate(base+'/provider/assignments/'+cashAssignment,'main');
  await accepted('/provider/assignments/'+cashAssignment+'/acknowledge',{confirmed:'1'});
  await accepted('/provider/assignments/'+cashAssignment+'/start',{version:0});
  await accepted('/provider/assignments/'+cashAssignment+'/completion',{version:1,note:'Service work is complete and tested for customer confirmation.'});
  await login('customer');
  await navigate(base+'/customer/assignments/'+cashAssignment+'/progress','main');
  await accepted('/customer/assignments/'+cashAssignment+'/confirm-completion',{version:2});
  await navigate(base+'/customer/assignments/'+cashAssignment+'/progress','main');
  const workConfirmed=await evaluate(`[...document.querySelectorAll('p')].find(p=>p.textContent.startsWith('Confirmed completed:')).querySelector('time').dateTime`);
  await bodyContains('Service work completed. Provider commission settlement pending.');
  assert.equal(await evaluate(`document.body.innerText.includes('100% Finished')`),false);
  const cashPayment=await initiateCustomer(cashAssignment);
  assert.equal(await evaluate(`document.querySelectorAll('input[type=radio][name=method]').length`),4);
  await navigate(base+'/payments/'+cashPayment+'?method=cash','.finance-workspace');
  await nativeSubmit('/cash-arrangement');
  await wait(`document.readyState==='complete' && document.body.innerText.includes('Awaiting Cash Confirmation')`);
  await nativeSubmit('/cash-confirmation');
  await wait(`document.readyState==='complete' && document.body.innerText.includes('Customer:')`);
  await login('provider');
  await navigate(base+'/provider/earnings/'+cashPayment,'main');await nativeSubmit('/cash-confirmation');
  await wait(`document.readyState==='complete' && document.body.innerText.includes('cash acknowledged')`);
  await navigate(base+'/provider/dashboard','main');await bodyContains('Pay Commission');await bodyContains('Work Completed');
  const cashObligation=await obligationFromList('F832 cash browser service');
  await navigate(base+'/provider/commissions/'+cashObligation+'/checkout','main');
  const methods=await evaluate(`[...document.querySelectorAll('input[type=radio][name=method]')].map(e=>e.value)`);
  assert.deepEqual(methods,['digital','card']);
  assert.equal(await evaluate(`!!document.querySelector('[name=card_number],[name=cvv],[name=pin],[name=otp]')`),false);
  await bodyContains('BDT 1,200.00');await bodyContains('BDT 10,800.00');
  await responsive('f832-provider-checkout');
  await nativeSubmit('/initiate');
  await wait(`location.pathname.includes('/attempts/') && document.readyState==='complete'`);
  const failedAttempt=await evaluate(`location.pathname.split('/').pop()`);
  await bodyContains('Selection and initiation have not settled commission.');
  assert.equal(await evaluate(`document.body.innerText.includes('100% Finished')`),false);
  await nativeSubmit('/simulate-failure');
  await wait(`document.readyState==='complete' && document.body.innerText.includes('Payment Failed / Retry')`);
  assert.equal(await evaluate(`document.body.innerText.includes('100% Finished')`),false);
  await evaluate(`(()=>{const f=document.querySelector('form[action$="/initiate"]');f.querySelector('[name=method][value=card]').checked=true;const tampered=document.createElement('input');tampered.type='hidden';tampered.name='amount';tampered.value='0.01';f.append(tampered)})()`);
  await nativeSubmit('/initiate');
  await wait(`location.pathname.includes('/attempts/') && document.readyState==='complete'`);
  const paidAttempt=await evaluate(`location.pathname.split('/').pop()`);
  await bodyContains('BDT 1,200.00');
  await call('Emulation.setScriptExecutionDisabled',{value:true});
  await nativeSubmit('/simulate-success');
  await new Promise(r=>setTimeout(r,700));
  await call('Emulation.setScriptExecutionDisabled',{value:false});
  await wait(`document.readyState==='complete' && document.body.innerText.includes('Commission Paid') && document.body.innerText.includes('100% Finished')`);
  const firstClosed=await evaluate(`[...document.querySelectorAll('dt')].find(e=>e.textContent==='First financial closure').nextElementSibling.textContent`);
  await accepted('/provider/commissions/'+cashObligation+'/attempts/'+paidAttempt+'/simulate-success',{confirmed:'1'});
  await rejected('/provider/commissions/'+cashObligation+'/attempts/'+paidAttempt+'/simulate-failure',{confirmed:'1'});
  await rejected('/provider/commissions/'+cashObligation+'/initiate',{method:'digital',confirmed:'1',idempotency_key:crypto.randomUUID()});
  await responsive('f832-provider-paid-receipt');
  await login('provider_other');
  assert.equal(await get('/provider/commissions/'+cashObligation),403);
  await rejected('/provider/commissions/'+cashObligation+'/initiate',{method:'card',confirmed:'1',idempotency_key:crypto.randomUUID()},403);
  await rejected('/provider/commissions/'+cashObligation+'/attempts/'+paidAttempt+'/simulate-success',{confirmed:'1'},403);
  await login('customer');
  assert.equal(await get('/admin/commission-wallet'),403);
  await navigate(base+'/customer/assignments/'+cashAssignment,'main');await bodyContains('100% Finished');
  const digitalPayment=await initiateCustomer(context.assignments.digital);
  await nativeSubmit('/simulate-success');
  await wait(`document.readyState==='complete' && !!document.querySelector('.management-badge.paid')`);
  await login('provider');
  const digitalObligation=await obligationFromList('F832 digital browser service');
  await navigate(base+'/provider/commissions/'+digitalObligation+'/receipt','main');
  await bodyContains('Already retained from the electronic customer payment. No second provider commission charge is required.');
  assert.equal(await evaluate(`!!document.querySelector('form[action$="/initiate"]')`),false);
  assert.equal(await evaluate(`document.body.innerText.includes('100% Finished')`),false);
  await rejected('/provider/commissions/'+digitalObligation+'/initiate',{method:'digital',confirmed:'1',idempotency_key:crypto.randomUUID()});
  await login('admin');
  await navigate(base+'/admin/payouts','#admin-main');
  const payout=await evaluate(`[...document.querySelectorAll('.admin-table tbody tr')].find(e=>e.textContent.includes('F832 digital browser service')).querySelector('a').href.split('/').pop()`);
  await navigate(base+'/admin/payouts/'+payout,'#admin-main');await bodyContains('BDT 10,800.00');
  await accepted('/admin/payouts/'+payout+'/process',{expected_status:'pending',confirmed:'1',reason});
  for(const page of ['/admin/commissions','/admin/commissions/'+cashObligation,'/admin/commissions/'+digitalObligation,'/admin/commission-wallet','/admin/unsettled-assignments']){await navigate(base+page,'#admin-main');await responsive('f832'+page.replaceAll('/','-'));}
  await bodyContains('Simulated');
  await login('customer');
  await navigate(base+'/customer/assignments/'+context.assignments.digital,'main');await bodyContains('100% Finished');
  await navigate(base+'/disputes/create?service_type=assignment&service_id='+cashAssignment,'.dispute-workspace');
  await evaluate(`(()=>{const f=document.querySelector('form[action$="/disputes"]');f.querySelector('[name=category]').value='quality';f.querySelector('[name=subject]').value='Review after simulated commission settlement';f.querySelector('[name=description]').value='Investigate a service concern while preserving the prior commission transaction and financial closure history.';f.requestSubmit()})()`);
  await wait(`location.pathname.startsWith('/disputes/') && !location.pathname.endsWith('/create') && document.readyState==='complete'`);
  const dispute=await evaluate(`location.pathname.split('/').pop()`);
  await login('provider');
  await navigate(base+'/provider/commissions/'+cashObligation,'main');await bodyContains('Reconciliation Required');await bodyContains('Commission Paid');
  assert.equal(await evaluate(`document.body.innerText.includes('100% Finished')`),false);
  assert.equal(await evaluate(`[...document.querySelectorAll('dt')].find(e=>e.textContent==='First financial closure').nextElementSibling.textContent`),firstClosed);
  await login('admin');
  for(const action of ['review','decision-pending','resolve']){
    await navigate(base+'/admin/disputes/'+dispute,'#admin-main');
    const version=await evaluate(`document.querySelector('[name=expected_version]').value`);
    await accepted('/admin/disputes/'+dispute+'/'+action,{expected_version:version,reason:'The recorded explanation resolves this service concern without any financial adjustment.',confirmed:'1',outcome:'explanation'});
  }
  await login('provider');
  await navigate(base+'/provider/commissions/'+cashObligation,'main');await bodyContains('100% Finished');
  assert.equal(await evaluate(`[...document.querySelectorAll('dt')].find(e=>e.textContent==='First financial closure').nextElementSibling.textContent`),firstClosed);
  for(const page of ['/provider/commissions','/provider/dashboard','/provider/assignments/'+cashAssignment,'/provider/earnings/'+cashPayment]){await navigate(base+page,'main');await responsive('f832'+page.replaceAll('/','-'));}
  await login('customer');
  for(const page of ['/customer/dashboard','/customer/bidding-posts','/customer/assignments/'+cashAssignment]){await navigate(base+page,'main');await responsive('f832'+page.replaceAll('/','-'));}
  assert.deepEqual(errors,[]);
  fs.writeFileSync(path.join(directory,'browser-results.json'),JSON.stringify({cashPayment,cashObligation,failedAttempt,paidAttempt,digitalPayment,digitalObligation,payout,dispute,work_confirmed_at:workConfirmed,firstClosed}));
  console.log('PASS F8.3.2 Chrome: F5/F6 completion, separate cash acknowledgements, commission Due -> pending -> failed -> Card retry -> no-JS verified success, simulated wallet/receipt/closure, forged amount and duplicate/ownership blocks, four customer methods, electronic withholding without second charge and net payout, post-closure case/reopening/resolution with preserved dates; 14 screens at five widths, no overflow or JS/asset errors.');
  ws.close();
})().catch(e=>{console.error(e);process.exit(1)});
