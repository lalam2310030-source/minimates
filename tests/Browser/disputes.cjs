/* Run after tools/disputes-qa.php init, with an isolated server on 8100 and Chrome CDP on 9350. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.DISPUTES_BASE_URL || 'http://127.0.0.1:8100';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9350';
  const directory = 'storage/app/private/disputes-qa';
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
    require('node:child_process').execFileSync('php', ['tools/disputes-qa.php', 'reset-qa-cache'], {stdio:'pipe'});
    await call('Network.clearBrowserCookies');
    await navigate(base + (role === 'admin' ? '/admin/login' : '/login'), 'input[name=email]');
    await evaluate(`document.querySelector('input[name=email]').value=${JSON.stringify(context.accounts[role].email)};document.querySelector('input[name=password]').value=${JSON.stringify(context.accounts[role].password)};document.querySelector('form').requestSubmit()`);
    await wait(`document.readyState==='complete' && !location.pathname.endsWith('/login') && !!document.querySelector('form[action$="/logout"]')`);
  };
  const bodyContains = async text => assert.equal(await evaluate(`document.body.innerText.includes(${JSON.stringify(text)})`), true, `Missing ${text}`);


  const version=()=>evaluate(`Number(document.querySelector('input[name=expected_version]').value)`);
  const adminAction=async(id,action,extra={})=>{
    await navigate(base+'/admin/disputes/'+id,'#admin-main');
    await formPost('/admin/disputes/'+id+'/'+action,{expected_version:await version(),confirmed:'1',reason:'Reviewed the service case and recorded a justified decision based on available information.',...extra});
  };
  const attach=async(selector)=>{
    const root=await call('DOM.getDocument');
    const result=await call('DOM.querySelector',{nodeId:root.root.nodeId,selector});
    await call('DOM.setFileInputFiles',{nodeId:result.nodeId,files:[path.resolve(directory,'evidence.pdf')]});
  };
  await call('Network.clearBrowserCookies');
  await navigate(base+'/admin/login','input[name=email]');
  assert.equal(await get('/disputes'),401);
  await login('provider');
  await navigate(base+'/provider/assignments/'+context.assignment,'main');
  await formPost('/provider/assignments/'+context.assignment+'/acknowledge',{confirmed:'1'});
  await navigate(base+'/provider/assignments/'+context.assignment+'/progress','main');
  await formPost('/provider/assignments/'+context.assignment+'/start',{version:0});
  await formPost('/provider/assignments/'+context.assignment+'/progress',{version:1,note:'Inspected the kitchen pipe and repaired the faulty tap.'});

  await login('customer');
  await navigate(base+'/customer/assignments/'+context.assignment,'main');
  await bodyContains('Open a service dispute');
  await navigate(base+'/disputes/create?service_type=assignment&service_id='+context.assignment,'.dispute-workspace');
  await evaluate(`document.querySelector('[name=category]').value='quality';document.querySelector('[name=subject]').value='Kitchen repair service quality concern';document.querySelector('textarea[name=description]').value='Please investigate the agreed kitchen repair and review the service evidence. I would like a documented explanation from the provider.'`);
  await attach('input[name=evidence]');
  await evaluate(`document.querySelector('form[action$="/disputes"]').requestSubmit()`);
  await wait(`location.pathname.startsWith('/disputes/') && !location.pathname.endsWith('/create') && document.readyState==='complete' && !!document.querySelector('.dispute-reference')`);
  const caseId=await evaluate(`location.pathname.split('/').pop()`);
  const evidenceUrl=await evaluate(`document.querySelector('.dispute-evidence-list a').href`);
  assert.equal(await get(new URL(evidenceUrl).pathname),200);
  for(const role of ['customer_other','provider_other']){
    await login(role);
    assert.equal(await get('/disputes/'+caseId),403);
    assert.equal(await get(new URL(evidenceUrl).pathname),403);
    assert.equal(await evaluate(`fetch(${JSON.stringify(base+'/disputes/'+caseId+'/responses')},{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify({_token:document.querySelector('[name=_token]').value,expected_version:0,message:'Attempted unrelated response.'})}).then(r=>r.status)`),403);
  }
  await login('admin');
  await adminAction(caseId,'review',{priority:'high'});
  await adminAction(caseId,'note',{reason:'Internal investigation note: compare the provider statement with the supplied evidence.'});
  await adminAction(caseId,'request-response',{response_party:'respondent'});
  await login('provider');
  await navigate(base+'/disputes/'+caseId,'.dispute-workspace');
  assert.equal(await evaluate(`document.body.innerText.includes('Internal investigation note:')`),false);
  await bodyContains('Response requested');
  await formPost('/disputes/'+caseId+'/responses',{expected_version:await version(),message:'I inspected the kitchen plumbing and can explain the service scope and repairs completed.'});
  await navigate(base+'/disputes/'+caseId,'.dispute-workspace');
  await bodyContains('Under review');
  await attach('form[action$="/evidence"] input[name=evidence]');
  await evaluate(`document.querySelector('form[action$="/evidence"]').requestSubmit()`);
  await wait(`document.readyState==='complete' && document.querySelectorAll('.dispute-evidence-list a').length===2`);
  await login('admin');
  await navigate(base+'/admin/disputes/'+caseId,'#admin-main');
  await bodyContains('Internal investigation note:');
  await navigate(base+'/admin/assignments/'+context.assignment,'#admin-main');
  await bodyContains('Inspected the kitchen pipe');
  await adminAction(caseId,'escalate');
  await adminAction(caseId,'review');
  await adminAction(caseId,'decision-pending');
  // Browser confirmation must work with page scripts disabled.
  await navigate(base+'/admin/disputes/'+caseId,'#admin-main');
  await call('Emulation.setScriptExecutionDisabled',{value:true});
  await evaluate(`(()=>{const f=document.querySelector('form[action$="/resolve"]');f.parentElement.open=true;f.querySelector('[name=reason]').value='The service explanation has been reviewed and recorded. Further correction is recommended through the original work process.';f.querySelector('[name=outcome]').value='correction_recommended';f.querySelector('[name=confirmed]').checked=true;f.requestSubmit()})()`);
  await new Promise(resolve=>setTimeout(resolve,700));
  await call('Emulation.setScriptExecutionDisabled',{value:false});
  await wait(`document.readyState==='complete' && document.body.innerText.includes('Recorded resolution')`);
  for(const role of ['customer','provider']){
    await login(role);
    await navigate(base+'/disputes/'+caseId,'.dispute-workspace');
    await bodyContains('Correction recommended');
    await bodyContains('No refund');
    assert.equal(await evaluate(`!!document.querySelector('form[action$="/responses"]')`),false);
    assert.equal(await evaluate(`document.body.innerText.includes('Internal investigation note:')`),false);
    await responsive('f82-'+role+'-resolved');
  }
  await login('customer');
  await navigate(base+'/disputes/create?service_type=booking&service_id='+context.booking,'.dispute-workspace');
  await bodyContains('no authenticated assigned provider');
  await evaluate(`document.querySelector('[name=category]').value='communication';document.querySelector('[name=subject]').value='Platform booking confirmation concern';document.querySelector('textarea[name=description]').value='Please explain how this recorded catalog booking request should be handled while provider confirmation is unavailable.';document.querySelector('form[action$="/disputes"]').requestSubmit()`);
  await wait(`location.pathname.startsWith('/disputes/') && !location.pathname.endsWith('/create') && document.readyState==='complete'`);
  const bookingCase=await evaluate(`location.pathname.split('/').pop()`);
  await login('admin');
  await adminAction(bookingCase,'review');
  await adminAction(bookingCase,'request-response',{response_party:'complainant'});
  await login('customer');
  await navigate(base+'/disputes/'+bookingCase,'.dispute-workspace');
  await formPost('/disputes/'+bookingCase+'/responses',{expected_version:await version(),message:'The booking is still pending and I understand it is a catalog request without an assigned worker.'});
  await login('admin');
  await adminAction(bookingCase,'decision-pending');
  await adminAction(bookingCase,'dismiss',{outcome:'explanation',reason:'The booking request behavior has been explained. No authenticated service provider was assigned to this catalog request.'});
  for(const page of ['/admin','/admin/disputes','/admin/disputes/'+caseId,'/admin/disputes/'+bookingCase,'/admin/audit?target_type=dispute','/admin/reports']){
    await navigate(base+page,'#admin-main');
    await responsive('f82'+page.replaceAll('/','-').replaceAll('?','-').replaceAll('=','-'));
  }
  await navigate(base+'/admin/disputes?status=resolved&priority=high&q=Kitchen','#admin-main');
  await bodyContains('Kitchen repair service quality concern');
  await login('customer');
  for(const page of ['/disputes','/customer/dashboard']){
    await navigate(base+page,page==='/disputes'?'.dispute-workspace':'main');
    await responsive('f82-customer'+page.replaceAll('/','-'));
    await bodyContains('Kitchen repair service quality concern');
  }
  await login('provider');
  await navigate(base+'/provider/dashboard','main');
  await bodyContains('Kitchen repair service quality concern');
  await responsive('f82-provider-dashboard');
  await call('Network.clearBrowserCookies');
  assert.equal(await get(new URL(evidenceUrl).pathname),401);
  assert.deepEqual(errors,[]);
  console.log('PASS F8.2 browser: real F5/F6 progress, assignment complaint with private PDF, both-party response/evidence, outsider/guest denial, admin internal-note privacy, escalation and no-JS resolution, platform booking dismissal, queue filters, dashboard outcomes, preserved work and Reports, five responsive widths, zero overflow or JS/asset errors.');
  ws.close();
})().catch(error=>{console.error(error);process.exit(1);});
