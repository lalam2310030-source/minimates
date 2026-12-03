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



  const postStatus=async(url,values,method='POST')=>evaluate(`(async()=>{const f=new FormData();f.set('_token',document.querySelector('[name=_token]').value);f.set('_method',${JSON.stringify(method)});for(const[k,v]of Object.entries(${JSON.stringify(values)}))f.set(k,v);const r=await fetch(${JSON.stringify(base+url)},{method:'POST',body:f,headers:{Accept:'application/json'}});return {status:r.status,body:await r.text()}})()`);
  const accepted=async(url,values,method='POST')=>{const r=await postStatus(url,values,method);assert.equal(r.status,200,`${url}: ${r.status} ${r.body.slice(0,300)}`);};
  const rejected=async(url,values,expected=422,method='POST')=>{const r=await postStatus(url,values,method);assert.equal(r.status,expected,`${url}: ${r.status}`);};
  const reason='Reviewed the separate academic simulation records and confirmed this accounting decision.';
  const action=async(id,name,state)=>{await navigate(base+'/admin/refunds/'+id,'#admin-main');await accepted('/admin/refunds/'+id+'/'+name,{expected_status:state,reason,confirmed:'1'});};
  const initiate=async method=>{
    await navigate(base+'/customer/assignments/'+context.assignments[method],'main');
    await bodyContains('Pay Now');
    await evaluate(`(()=>{const f=document.querySelector('form[action$="/payments/initiate"]');f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()})()`);
    await wait(`location.pathname.startsWith('/payments/') && document.readyState==='complete' && !!document.querySelector('[data-payment-preview]')`);
    return await evaluate(`location.pathname.split('/').pop()`);
  };
  const requestRefund=async(payment,amount)=>{
    await navigate(base+'/payments/'+payment+'/refund','.finance-workspace');
    await evaluate(`(()=>{const f=document.querySelector('form[action$="/refund"]');f.querySelector('[name=requested_amount]').value=${JSON.stringify(amount)};f.querySelector('[name=reason]').value=${JSON.stringify(reason)};f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()})()`);
    await wait(`location.pathname.startsWith('/refunds/') && document.readyState==='complete'`);
    return await evaluate(`location.pathname.split('/').pop()`);
  };
  const positions=()=>({idempotency_key:crypto.randomUUID(),position:'acknowledged',confirmed:'1'});
  await login('admin');
  await navigate(base+'/admin/minipay/offers','#admin-main');
  const offerFields={title:'Browser MiniPay five percent',code:'BROWSER5',eligible_method:'minipay',discount_type:'percentage',discount_value:'5.00',maximum_discount:'1000.00',minimum_order:'100.00',starts_at:'2026-12-01 00:00:00',ends_at:'2026-12-31 23:59:00',usage_limit:10,per_customer_limit:1,expected_version:0,reason,confirmed:'1'};
  await accepted('/admin/minipay/offers',offerFields);
  await navigate(base+'/admin/minipay/offers','#admin-main');
  const offer=await evaluate(`[...document.querySelectorAll('form[action*="/activate"]')].find(f=>f.closest('section').innerText.includes('BROWSER5')).action.split('/').at(-2)`);
  await accepted('/admin/minipay/offers/'+offer+'/activate',{expected_version:1,reason,confirmed:'1'});
  await login('provider');
  const assignment=context.assignments.minipay;
  await navigate(base+'/provider/assignments/'+assignment,'main');
  await accepted('/provider/assignments/'+assignment+'/acknowledge',{confirmed:'1'});
  await accepted('/provider/assignments/'+assignment+'/start',{version:0});
  await accepted('/provider/assignments/'+assignment+'/completion',{version:1,note:'Work is completed and tested for customer confirmation.'});
  await login('customer');
  await navigate(base+'/customer/assignments/'+assignment+'/progress','main');
  assert.equal(await evaluate(`document.body.innerText.includes('Pay Now')`),false);
  await accepted('/customer/assignments/'+assignment+'/confirm-completion',{version:2});
  const payment=await initiate('minipay');
  await bodyContains('Cash');await bodyContains('Digital Payment');await bodyContains('Card');await bodyContains('MiniPay');
  assert.equal(await evaluate(`document.querySelectorAll('input[type=radio][name=method]').length`),4);
  await evaluate(`document.querySelector('[name=method][value=minipay]').click()`);
  await wait(`new URL(location.href).searchParams.get('method')==='minipay' && document.readyState==='complete'`);
  await evaluate(`(()=>{const f=document.querySelector('[data-payment-preview]');f.querySelector('[name=promo_code]').value='BROWSER5';f.requestSubmit()})()`);
  await wait(`new URL(location.href).searchParams.get('promo_code')==='BROWSER5' && document.readyState==='complete' && document.body.innerText.includes('BDT 11,400.00')`);
  await responsive('f831-minipay-checkout');
  await evaluate(`(()=>{const f=document.querySelector('form[action$="/simulate-failure"]');f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()})()`);
  await wait(`document.readyState==='complete' && !!document.querySelector('.management-badge.failed')`);
  assert.equal(await evaluate(`document.querySelector('form[action$="/simulate-success"] [name=payment_method]').value`),'minipay');
  const key=await evaluate(`document.querySelector('form[action$="/simulate-success"] [name=idempotency_key]').value`);
  await call('Emulation.setScriptExecutionDisabled',{value:true});
  await evaluate(`(()=>{const f=document.querySelector('form[action$="/simulate-success"]');f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()})()`);
  await new Promise(resolve=>setTimeout(resolve,700));
  await call('Emulation.setScriptExecutionDisabled',{value:false});
  await wait(`document.readyState==='complete' && !!document.querySelector('.management-badge.paid')`);
  await bodyContains('BDT 11,400.00');await bodyContains('BDT 10,800.00');await bodyContains('BDT 600.00');
  await accepted('/payments/'+payment+'/simulate-success',{idempotency_key:key,payment_method:'minipay',promo_code:'BROWSER5',confirmed:'1'});
  await rejected('/payments/'+payment+'/simulate-success',{idempotency_key:crypto.randomUUID(),payment_method:'card',confirmed:'1'});
  await navigate(base+'/customer/assignments/'+assignment,'main');await bodyContains('View Receipt');assert.equal(await evaluate(`document.body.innerText.includes('Pay Now')`),false);
  const electronic={minipay:payment};
  for(const method of ['digital','card']){
    const id=await initiate(method);electronic[method]=id;
    await navigate(base+'/payments/'+id+'?method='+method,'.finance-workspace');
    assert.equal(await evaluate(`!!document.querySelector('input[name=card_number],input[name=cvv],input[name=pin],input[name=otp]')`),false);
    await accepted('/payments/'+id+'/simulate-success',{idempotency_key:crypto.randomUUID(),payment_method:method,confirmed:'1'});
  }
  const cash=await initiate('cash');
  await navigate(base+'/payments/'+cash+'?method=cash','.finance-workspace');
  await accepted('/payments/'+cash+'/cash-arrangement',{idempotency_key:crypto.randomUUID(),payment_method:'cash',confirmed:'1'});
  await navigate(base+'/payments/'+cash,'.finance-workspace');await bodyContains('Awaiting Cash Confirmation');
  await accepted('/payments/'+cash+'/cash-confirmation',positions());
  await rejected('/payments/'+cash+'/simulate-success',{idempotency_key:crypto.randomUUID(),payment_method:'card',confirmed:'1'});
  await login('provider_other');
  await rejected('/payments/'+cash+'/cash-confirmation',positions(),403);
  assert.equal(await get('/provider/earnings/'+cash),403);
  await login('provider');
  await navigate(base+'/provider/earnings/'+cash,'.finance-workspace');await bodyContains('Awaiting Cash Confirmation');
  await accepted('/payments/'+cash+'/cash-confirmation',positions());
  await navigate(base+'/provider/earnings/'+cash,'.finance-workspace');await bodyContains('cash acknowledged');await bodyContains('BDT 1,200.00');
  await responsive('f831-provider-cash-earnings');
  await login('customer');
  await navigate(base+'/payments/'+payment,'.finance-workspace');
  await rejected('/payments/'+payment+'/refund',{requested_amount:'12000.00',reason,confirmed:'1'});
  const refund=await requestRefund(payment,'5700.00');
  const cashRefund=await requestRefund(cash,'1200.00');
  await login('admin');
  await action(refund,'review','submitted');await action(refund,'approve','under_review');
  await navigate(base+'/admin/payments/'+payment,'#admin-main');await bodyContains('BDT 0.00');
  await navigate(base+'/admin/payouts','#admin-main');
  const payout=await evaluate(`[...document.querySelectorAll('.admin-table tbody tr')].find(e=>e.textContent.includes('F831 minipay browser service')).querySelector('a').href.split('/').pop()`);
  await rejected('/admin/payouts/'+payout+'/process',{expected_status:'pending',reason,confirmed:'1'});
  await action(refund,'process','approved');
  await rejected('/admin/refunds/'+refund+'/process',{expected_status:'approved',reason,confirmed:'1'});
  await navigate(base+'/admin/payouts/'+payout,'#admin-main');await bodyContains('BDT 5,400.00');
  await accepted('/admin/payouts/'+payout+'/process',{expected_status:'pending',reason,confirmed:'1'});
  await rejected('/admin/payouts/'+payout+'/process',{expected_status:'pending',reason,confirmed:'1'});
  await action(cashRefund,'review','submitted');await action(cashRefund,'approve','under_review');
  await rejected('/admin/refunds/'+cashRefund+'/process',{expected_status:'approved',reason,confirmed:'1'});
  await login('customer');
  await navigate(base+'/refunds/'+cashRefund,'.finance-workspace');
  await accepted('/refunds/'+cashRefund+'/cash-confirmation',positions());
  await login('provider');
  await navigate(base+'/provider/earnings/'+cash,'.finance-workspace');
  await accepted('/refunds/'+cashRefund+'/cash-confirmation',positions());
  await login('admin');
  await action(cashRefund,'process','approved');
  await navigate(base+'/admin/payments/'+cash,'#admin-main');
  await accepted('/admin/commission-settlements/'+cash,{expected_status:'partially_refunded',reason,confirmed:'1'});
  await rejected('/admin/commission-settlements/'+cash,{expected_status:'partially_refunded',reason,confirmed:'1'});
  await navigate(base+'/admin/commission','#admin-main');
  const policy=await evaluate(`document.querySelector('form[action$="/commission"] [name=expected_version]').value`);
  await accepted('/admin/commission',{rate:'12.50',expected_version:policy,reason,confirmed:'1'},'PATCH');
  await navigate(base+'/admin/payments/'+payment,'#admin-main');await bodyContains('10.00%');
  for(const page of ['/admin','/admin/minipay','/admin/minipay/offers','/admin/commission','/admin/cash-payments','/admin/commission-settlements','/admin/payments/'+cash,'/admin/payments/'+payment,'/admin/refunds/'+cashRefund,'/admin/refunds/'+refund,'/admin/financial-analytics']){await navigate(base+page,'#admin-main');await responsive('f831'+page.replaceAll('/','-'));}
  await login('provider');
  for(const page of ['/provider/earnings','/provider/earnings/'+cash,'/provider/earnings/'+payment,'/provider/payouts']){await navigate(base+page,'main');await responsive('f831'+page.replaceAll('/','-'));}
  await login('customer_other');assert.equal(await get('/payments/'+payment),403);assert.equal(await get('/admin/commission'),403);
  await login('customer');
  for(const page of ['/payments','/payments/'+payment,'/payments/'+cash,'/refunds/'+cashRefund]){await navigate(base+page,'.finance-workspace');await responsive('f831-customer'+page.replaceAll('/','-'));}
  fs.writeFileSync(path.join(directory,'browser-results.json'),JSON.stringify({electronic,cash,refund,cashRefund,payout,offer}));
  assert.deepEqual(errors,[]);
  console.log('PASS F8.3.1 Chrome: completed-assignment Pay Now, exactly four method cards, dynamic server quote, MiniPay failure/no-JS success and replay, digital/card persistence, independent cash handover, provider privacy, discounted refund and net payout, cash-return acknowledgements, separate commission settlement, immutable old policy, admin offers/analytics, over-refund/duplicate/authorization blocks; checkout plus 19 pages at five widths without overflow or JS/asset errors. Simulation Only.');
  ws.close();
})().catch(error=>{console.error(error);process.exit(1);});
