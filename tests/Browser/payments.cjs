/* Run after tools/payments-qa.php init, with an isolated server on 8101 and Chrome CDP on 9351. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.PAYMENTS_BASE_URL || 'http://127.0.0.1:8101';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9351';
  const directory = 'storage/app/private/payments-qa';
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
    require('node:child_process').execFileSync('php', ['tools/payments-qa.php', 'reset-qa-cache'], {stdio:'pipe'});
    await call('Network.clearBrowserCookies');
    await navigate(base + (role === 'admin' ? '/admin/login' : '/login'), 'input[name=email]');
    await evaluate(`document.querySelector('input[name=email]').value=${JSON.stringify(context.accounts[role].email)};document.querySelector('input[name=password]').value=${JSON.stringify(context.accounts[role].password)};document.querySelector('form').requestSubmit()`);
    await wait(`document.readyState==='complete' && !location.pathname.endsWith('/login') && !!document.querySelector('form[action$="/logout"]')`);
  };
  const bodyContains = async text => assert.equal(await evaluate(`document.body.innerText.includes(${JSON.stringify(text)})`), true, `Missing ${text}`);



  const caseAction=async(id,action,extra={})=>{
    await navigate(base+'/admin/disputes/'+id,'#admin-main');
    const version=await evaluate(`Number(document.querySelector('[name=expected_version]').value)`);
    await formPost('/admin/disputes/'+id+'/'+action,{expected_version:version,reason:'Reviewed this completed service for a separately justified simulated financial review.',confirmed:'1',...extra});
  };
  const refundAction=async(id,action,state)=>{
    await navigate(base+'/admin/refunds/'+id,'#admin-main');
    await formPost('/admin/refunds/'+id+'/'+action,{expected_status:state,reason:'Reviewed this academic simulation refund and confirmed the separate accounting decision.',confirmed:'1'});
  };
  const postStatus=async(url,values)=>evaluate(`(async()=>{const f=new FormData();f.set('_token',document.querySelector('[name=_token]').value);for(const[k,v]of Object.entries(${JSON.stringify(values)}))f.set(k,v);return(await fetch(${JSON.stringify(base+url)},{method:'POST',body:f,headers:{Accept:'application/json'}})).status})()`);
  await call('Network.clearBrowserCookies');
  await navigate(base+'/admin/login','input[name=email]');
  assert.equal(await get('/payments'),401);
  await login('provider');
  await navigate(base+'/provider/assignments/'+context.assignment,'main');
  await formPost('/provider/assignments/'+context.assignment+'/acknowledge',{confirmed:'1'});
  await navigate(base+'/provider/assignments/'+context.assignment+'/progress','main');
  await formPost('/provider/assignments/'+context.assignment+'/start',{version:0});
  await formPost('/provider/assignments/'+context.assignment+'/progress',{version:1,note:'Inspected and repaired the household kitchen plumbing.'});
  await formPost('/provider/assignments/'+context.assignment+'/completion',{version:2,note:'The service is complete and tested for customer review.'});
  await login('customer');
  await navigate(base+'/customer/assignments/'+context.assignment+'/progress','main');
  await formPost('/customer/assignments/'+context.assignment+'/confirm-completion',{version:3});
  await navigate(base+'/customer/assignments/'+context.assignment,'main');
  await evaluate(`const f=document.querySelector('form[action$="/payments/initiate"]');f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()`);
  await wait(`location.pathname.startsWith('/payments/') && document.readyState==='complete' && document.body.innerText.includes('Simulated checkout')`);
  const payment=await evaluate(`location.pathname.split('/').pop()`);
  await bodyContains('BDT 950.25');
  await evaluate(`const f=document.querySelector('form[action$="/simulate-failure"]');f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()`);
  await wait(`document.readyState==='complete' && !!document.querySelector('.management-badge.failed')`);
  const key=await evaluate(`document.querySelector('form[action$="/simulate-success"] [name=idempotency_key]').value`);
  await call('Emulation.setScriptExecutionDisabled',{value:true});
  await evaluate(`const f=document.querySelector('form[action$="/simulate-success"]');f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()`);
  await new Promise(resolve=>setTimeout(resolve,700));
  await call('Emulation.setScriptExecutionDisabled',{value:false});
  await wait(`document.readyState==='complete' && !!document.querySelector('.management-badge.paid')`);
  await formPost('/payments/'+payment+'/simulate-success',{idempotency_key:key,confirmed:'1'});
  assert.equal(await postStatus('/payments/'+payment+'/simulate-success',{idempotency_key:crypto.randomUUID(),confirmed:'1'}),422);
  await navigate(base+'/disputes/create?service_type=assignment&service_id='+context.assignment,'.dispute-workspace');
  await evaluate(`document.querySelector('[name=category]').value='quality';document.querySelector('[name=subject]').value='F83 simulated financial review';document.querySelector('textarea[name=description]').value='Please investigate this completed service and document whether a separate simulated financial review is justified.';document.querySelector('form[action$="/disputes"]').requestSubmit()`);
  await wait(`location.pathname.startsWith('/disputes/') && !location.pathname.endsWith('/create') && document.readyState==='complete'`);
  const dispute=await evaluate(`location.pathname.split('/').pop()`);
  await login('admin');
  await caseAction(dispute,'review');await caseAction(dispute,'decision-pending');await caseAction(dispute,'resolve',{outcome:'manual_financial_review'});
  await login('customer');
  await navigate(base+'/payments/'+payment,'main');
  await bodyContains('Paid');await bodyContains('No refund requests');
  await navigate(base+'/payments/'+payment+'/refund','.finance-workspace');
  await evaluate(`document.querySelector('[name=requested_amount]').value='100.25';document.querySelector('textarea[name=reason]').value='Please separately review this simulated refund following the resolved service case.';document.querySelector('[name=dispute_id]').value=${JSON.stringify(dispute)};document.querySelector('form[action$="/refund"] [name=confirmed]').checked=true;document.querySelector('form[action$="/refund"]').requestSubmit()`);
  await wait(`location.pathname.startsWith('/refunds/') && document.readyState==='complete'`);
  const refund=await evaluate(`location.pathname.split('/').pop()`);
  await login('admin');
  await refundAction(refund,'review','submitted');await refundAction(refund,'approve','under_review');
  await navigate(base+'/admin/payments/'+payment,'#admin-main');
  await bodyContains('Paid');
  const refundedBefore=await evaluate(`[...document.querySelectorAll('.finance-facts dt')].find(e=>e.textContent.includes('Simulated refunds processed')).nextElementSibling.textContent`);
  assert.equal(refundedBefore.trim(),'BDT 0.00');
  await navigate(base+'/admin/payouts','#admin-main');
  const payout=await evaluate(`[...document.querySelectorAll('.admin-table tbody tr')].find(e=>e.textContent.includes('F83 browser payment service')).querySelector('a').href.split('/').pop()`);
  await navigate(base+'/admin/payouts/'+payout,'#admin-main');
  await bodyContains('unresolved refund request');
  await refundAction(refund,'process','approved');
  assert.equal(await postStatus('/admin/refunds/'+refund+'/process',{expected_status:'approved',reason:'Attempt to repeat an already processed simulated refund.',confirmed:'1'}),422);
  await login('customer');
  await navigate(base+'/payments/'+payment,'main');
  await bodyContains('Partially refunded');await bodyContains('BDT 100.25');
  assert.equal(await postStatus('/payments/'+payment+'/refund',{requested_amount:'9999.00',reason:'An excessive refund must not be saved or processed.',confirmed:'1'}),422);
  await navigate(base+'/disputes/'+dispute,'.dispute-workspace');await bodyContains('Referred for manual financial review');
  await navigate(base+'/customer/bookings/'+context.booking,'main');await bodyContains('Payment unavailable until service confirmation is implemented.');
  await login('admin');
  await navigate(base+'/admin/payouts/'+payout,'#admin-main');await bodyContains('BDT 850.00');
  await formPost('/admin/payouts/'+payout+'/process',{expected_status:'pending',reason:'Reviewed zero-fee simulated settlement after the processed partial refund.',confirmed:'1'});
  assert.equal(await postStatus('/admin/payouts/'+payout+'/process',{expected_status:'pending',reason:'Repeated simulated payout must be rejected without another ledger entry.',confirmed:'1'}),422);
  for(const page of ['/admin','/admin/payments','/admin/payments/'+payment,'/admin/refunds','/admin/refunds/'+refund,'/admin/payouts','/admin/payouts/'+payout,'/admin/financial-analytics','/admin/audit?target_type=refund_request']){
    await navigate(base+page,'#admin-main');await responsive('f83'+page.replaceAll('/','-').replaceAll('?','-').replaceAll('=','-'));
  }
  await login('provider');
  for(const page of ['/provider/payouts','/provider/payouts/'+payout]){await navigate(base+page,'.finance-workspace');await responsive('f83'+page.replaceAll('/','-'));}
  await bodyContains('BDT 850.00');await bodyContains('Simulation Only');
  await login('provider_other');assert.equal(await get('/provider/payouts/'+payout),403);
  await login('customer_other');assert.equal(await get('/payments/'+payment),403);assert.equal(await get('/refunds/'+refund),403);assert.equal(await get('/admin/refunds/'+refund),403);
  await login('customer');
  for(const page of ['/payments','/payments/'+payment,'/refunds/'+refund]){await navigate(base+page,'.finance-workspace');await responsive('f83-customer'+page.replaceAll('/','-'));}
  assert.deepEqual(errors,[]);
  console.log('PASS F8.3 browser: real F3?F6 completion, failure and no-JS success checkout, idempotent replay/duplicate block, independent dispute review, linked partial refund approval/execution, net zero-fee payout, owner isolation, over-refund/duplicate rejection, unconfirmed-booking notice, financial dashboards and ledger; 14 pages at five widths; no overflow or JS/asset errors. Simulation Only.');
  ws.close();
})().catch(error=>{console.error(error);process.exit(1);});
