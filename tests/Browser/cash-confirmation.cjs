/* Run after tools/minipay-qa.php init, with an isolated server on 8102 and Chrome CDP on 9352. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.PAYMENTS_BASE_URL || 'http://127.0.0.1:8102';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9352';
  const directory = 'storage/app/private/minipay-qa';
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
    require('node:child_process').execFileSync('php', ['tools/minipay-qa.php', 'reset-qa-cache'], {stdio:'pipe'});
    await call('Network.clearBrowserCookies');
    await navigate(base + (role === 'admin' ? '/admin/login' : '/login'), 'input[name=email]');
    await evaluate(`document.querySelector('input[name=email]').value=${JSON.stringify(context.accounts[role].email)};document.querySelector('input[name=password]').value=${JSON.stringify(context.accounts[role].password)};document.querySelector('form').requestSubmit()`);
    await wait(`document.readyState==='complete' && !location.pathname.endsWith('/login') && !!document.querySelector('form[action$="/logout"]')`);
  };
  const bodyContains = async text => assert.equal(await evaluate(`document.body.innerText.includes(${JSON.stringify(text)})`), true, `Missing ${text}`);



  const send=async(url,data)=>evaluate(`(async()=>{const f=new FormData();f.set('_token',document.querySelector('[name=_token]').value);for(const[k,v]of Object.entries(${JSON.stringify(data)}))f.set(k,v);const r=await fetch(${JSON.stringify(base+url)},{method:'POST',body:f,headers:{Accept:'application/json'}});return {status:r.status,body:await r.text()}})()`);
  const accepted=async(url,data)=>{const r=await send(url,data);assert.equal(r.status,200,`${url}: ${r.status} ${r.body.slice(0,250)}`);};
  const blocked=async(url,data,status)=>assert.equal((await send(url,data)).status,status,url);
  const reason='Investigated the two participant statements and recorded a claimed cash handover outcome; physical cash was not independently verified.';
  const position=state=>({idempotency_key:crypto.randomUUID(),position:state,confirmed:'1'});
  await login('customer');
  const payments=[];
  for(const method of ['cash','card']){
    const a=context.assignments[method];
    await navigate(base+'/customer/assignments/'+a,'main');
    await evaluate(`(()=>{const f=document.querySelector('form[action$="/payments/initiate"]');f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()})()`);
    await wait(`location.pathname.startsWith('/payments/') && document.readyState==='complete' && !!document.querySelector('[data-payment-preview]')`);
    const id=await evaluate(`location.pathname.split('/').pop()`);payments.push(id);
    await accepted('/payments/'+id+'/cash-arrangement',{idempotency_key:crypto.randomUUID(),confirmed:'1',payment_method:'cash'});
    await accepted('/payments/'+id+'/cash-confirmation',position('acknowledged'));
  }
  const [matching,conflicting]=payments;
  await login('provider_other');
  await navigate(base+'/provider/dashboard','main');
  await bodyContains('No cash payments need your confirmation.');
  await blocked('/payments/'+matching+'/cash-confirmation',position('acknowledged'),403);
  await login('customer_other');
  await blocked('/payments/'+matching+'/cash-confirmation',position('acknowledged'),403);
  await login('provider');
  await navigate(base+'/provider/dashboard','main');
  await bodyContains('Cash Payments Awaiting Confirmation');await bodyContains('Customer F831 QA');
  assert.equal(await evaluate(`!!document.querySelector('a[href="${base}/provider/earnings/${matching}"]')`),true);
  await responsive('cash-fix-provider-dashboard');
  await navigate(base+'/provider/earnings?cash=awaiting','main');await bodyContains('Cash Payments Awaiting Confirmation');
  await navigate(base+'/provider/earnings/'+matching,'main');await bodyContains('Customer:');await bodyContains('acknowledged');await bodyContains('I acknowledge receiving the claimed cash');
  await responsive('cash-fix-provider-confirmation');
  const replayKey=await evaluate(`document.querySelector('form[action$="/cash-confirmation"] [name=idempotency_key]').value`);
  await evaluate(`(()=>{const f=document.querySelector('form[action$="/cash-confirmation"]');f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()})()`);
  await wait(`document.readyState==='complete' && document.body.innerText.includes('cash acknowledged')`);
  await accepted('/payments/'+matching+'/cash-confirmation',{idempotency_key:replayKey,position:'acknowledged',confirmed:'1'});
  await blocked('/payments/'+matching+'/cash-confirmation',position('acknowledged'),422);
  await navigate(base+'/provider/earnings/'+conflicting,'main');
  await evaluate(`(()=>{const f=document.querySelector('form[action$="/cash-confirmation"]');f.querySelector('[name=position]').value='disputed';f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()})()`);
  await wait(`document.readyState==='complete' && document.body.innerText.includes('Cash claim pending or reviewed by administration')`);
  const reviewCase=await evaluate(`document.querySelector('.finance-hold a[href*="/disputes/"]').href.split('/').pop()`);
  await navigate(base+'/provider/dashboard','main');
  assert.equal(await evaluate(`!!document.querySelector('a[href="${base}/provider/earnings/${matching}"]')`),false);
  await login('admin');
  await navigate(base+'/admin/financial-analytics','#admin-main');await bodyContains('Cash Payment Monitoring');await responsive('cash-fix-financial-dashboard');
  await navigate(base+'/admin/cash-payments?cash_state=matching','#admin-main');await bodyContains('Matching acknowledgements');await bodyContains('F831 cash browser service');
  await navigate(base+'/admin/cash-payments?cash_state=conflicting','#admin-main');await bodyContains('F831 card browser service');await bodyContains('Pending admin review');await bodyContains('Reconciliation case');
  await responsive('cash-fix-admin-conflicting-queue');
  await navigate(base+'/admin/disputes/'+reviewCase,'#admin-main');await bodyContains('Cash handover reconciliation');
  await navigate(base+'/admin/payments/'+conflicting,'#admin-main');await bodyContains('provider #');
  await accepted('/admin/cash-payments/'+conflicting+'/reconcile',{expected_status:'pending_cash_confirmation',reason,confirmed:'1'});
  await blocked('/admin/cash-payments/'+conflicting+'/reconcile',{expected_status:'pending_cash_confirmation',reason,confirmed:'1'},422);
  await blocked('/admin/commission-settlements/'+conflicting,{expected_status:'cash_acknowledged',reason,confirmed:'1'},422);
  await navigate(base+'/admin/cash-payments?cash_state=reconciled','#admin-main');await bodyContains('Historical cash reconciliation decisions');await bodyContains(reason);await responsive('cash-fix-admin-reconciliation-history');
  await login('customer');
  await navigate(base+'/payments/'+conflicting,'.finance-workspace');await bodyContains('Cash acknowledged');
  await navigate(base+'/disputes/'+reviewCase,'.dispute-workspace');
  assert.equal(await evaluate(`document.body.innerText.includes(${JSON.stringify(reason)})`),false,'Internal administrative reasoning leaked');
  assert.deepEqual(errors,[]);
  fs.writeFileSync(path.join(directory,'cash-fix-browser-results.json'),JSON.stringify({matching,conflicting,reviewCase}));
  console.log('PASS cash confirmation Chrome: provider dashboard queue/customer statement/assignment, native independent confirmation, matching cash acknowledgement, duplicate and unrelated actor blocks, conflicting statement -> admin service case, financial dashboard monitoring/filter/history, reasoned reconciliation without commission settlement, internal-note privacy; five changed screens at five widths without overflow or JS/asset errors.');
  ws.close();
})().catch(error=>{console.error(error);process.exit(1);});
