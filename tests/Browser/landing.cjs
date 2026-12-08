/* Start Laravel on 8110 and an isolated Chrome CDP instance on 9360; see docs/IMMERSIVE_REDESIGN.md. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const base = process.env.LANDING_BASE_URL || 'http://127.0.0.1:8110';
  const debug = process.env.CHROME_DEBUG_URL || 'http://127.0.0.1:9360';
  const output = 'storage/app/private/landing-qa';
  fs.mkdirSync(output, { recursive: true });
  const target = (await (await fetch(`${debug}/json`)).json()).find(tab => tab.type === 'page');
  assert(target, 'Chrome must expose an isolated page target');
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
  let sequence = 0;
  const pending = new Map();
  const errors = [];
  ws.addEventListener('message', event => {
    const message = JSON.parse(event.data);
    if (message.id) {
      const operation = pending.get(message.id);
      if (!operation) return;
      pending.delete(message.id);
      clearTimeout(operation.timer);
      if (message.error) operation.reject(new Error(message.error.message)); else operation.resolve(message.result);
    }
    if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.exception?.description || message.params.exceptionDetails.text);
    if (message.method === 'Network.responseReceived') {
      const { response, type } = message.params;
      if (response.status >= 500 || (response.status >= 400 && ['Script', 'Stylesheet', 'Image', 'Font'].includes(type))) errors.push(`${response.status} ${response.url}`);
    }
  });
  const call = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    const timer = setTimeout(() => { pending.delete(id); reject(new Error(`CDP timeout: ${method}`)); }, 15000);
    pending.set(id, { resolve, reject, timer });
    ws.send(JSON.stringify({ id, method, params }));
  });
  const evaluate = async expression => {
    const result = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true, userGesture: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
    return result.result.value;
  };
  const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
  const wait = async expression => {
    for (let i = 0; i < 80; i++) { if (await evaluate(expression)) return; await sleep(100); }
    throw new Error(`Timed out: ${expression}`);
  };
  const viewport = (width, height = 960) => call('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 768 });
  const navigate = async url => { await call('Page.navigate', { url: base + url }); await wait('document.readyState === "complete"'); };
  const screenshot = async name => {
    const result = await call('Page.captureScreenshot', { format: 'webp', quality: 85 });
    fs.writeFileSync(path.join(output, `${name}.webp`), Buffer.from(result.data, 'base64'));
  };
  try {
    await call('Page.enable');
    await call('Runtime.enable');
    await call('Network.enable');
    await call('Network.setCacheDisabled', { cacheDisabled: true });
    await call('Page.addScriptToEvaluateOnNewDocument', { source: `window.qaMetrics={cls:0,lcp:0};new PerformanceObserver(l=>{for(const e of l.getEntries())if(!e.hadRecentInput)window.qaMetrics.cls+=e.value}).observe({type:'layout-shift',buffered:true});new PerformanceObserver(l=>{for(const e of l.getEntries())window.qaMetrics.lcp=e.startTime}).observe({type:'largest-contentful-paint',buffered:true});` });
    await viewport(1440);
    await navigate('/');
    await wait('document.querySelector("[data-ribbon-path]").style.strokeDasharray !== ""');
    await evaluate('document.fonts.ready');
    for (const width of [1440, 390]) {
      await viewport(width, 960);
      if (width === 390) await evaluate('document.querySelector(".menu-toggle").click()');
      await evaluate('document.querySelector(".role-login summary").click()');
      assert(await evaluate('document.querySelector(".role-login").open'), 'Role dropdown opens');
      assert.deepEqual(await evaluate('[...document.querySelectorAll(".role-login-options a")].map(a=>a.textContent.trim())'), ['Customer Login', 'Provider Login']);
      await screenshot(`member-login-${width}`);
      await evaluate('document.querySelector(".role-login summary").focus()');
      await call('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape' });
      assert(await evaluate('!document.querySelector(".role-login").open && document.activeElement.matches(".role-login summary")'), 'Escape closes dropdown and returns focus');
      if (width === 390) await evaluate('document.querySelector(".menu-toggle").click()');
    }
    await viewport(1440);
    await sleep(1200);
    assert.equal(await evaluate('document.querySelectorAll("[data-ribbon-path]").length'), 1);
    assert.equal(await evaluate('document.querySelectorAll("h1").length'), 1);
    assert(await evaluate('[...document.querySelectorAll("a")].filter(a=>a.getAttribute("href").startsWith("#")).every(a=>document.getElementById(a.hash.slice(1)))'), 'All anchors resolve');
    const performance = await evaluate('({ ...window.qaMetrics, transferBytes:performance.getEntriesByType("resource").reduce((n,r)=>n+r.transferSize,0), resources:performance.getEntriesByType("resource").length, navigation:performance.getEntriesByType("navigation")[0].toJSON() })');
    await screenshot('desktop-hero');
    const start = await evaluate('parseFloat(document.querySelector("[data-ribbon-path]").style.strokeDashoffset)');
    const initialRibbon = await evaluate('({ y:scrollY, height:document.querySelector("main").offsetHeight, length:document.querySelector("[data-ribbon-path]").getTotalLength(), width:innerWidth, dash:document.querySelector("[data-ribbon-path]").style.strokeDasharray })');
    await evaluate('document.querySelector(".closing").scrollIntoView({behavior:"instant"})');
    await sleep(900);
    const end = await evaluate('parseFloat(document.querySelector("[data-ribbon-path]").style.strokeDashoffset)');
    assert(end < start, 'Ribbon draws forward');
    await evaluate('window.scrollTo({top:0,behavior:"instant"})');
    await sleep(900);
    const reverse = await evaluate('parseFloat(document.querySelector("[data-ribbon-path]").style.strokeDashoffset)');
    assert(Math.abs(reverse - start) < 3, `Ribbon reverses without discontinuity: ${start}, ${end}, ${reverse}, ${JSON.stringify(initialRibbon)}`);
    await evaluate('document.querySelector(".service-panel").scrollIntoView({behavior:"instant"})');
    await sleep(1000);
    await screenshot('desktop-service');
    const links = await evaluate('[...new Set([...document.querySelectorAll(".category-index a,.featured-card a,.car-care-link")].map(a=>a.href))]');
    for (const url of links) assert.equal((await fetch(url)).status, 200, url);
    for (const width of [360, 390, 768, 1024, 1440, 1920]) {
      await viewport(width, width < 768 ? 844 : 960);
      await sleep(250);
      for (const selector of ['.hero', '.introduction', '.services-intro', '.service-panel', '.process', '.featured', '.closing', '.site-footer']) {
        await evaluate(`document.querySelector('${selector}').scrollIntoView({behavior:'instant'})`);
        assert(await evaluate('document.documentElement.scrollWidth <= innerWidth + 1'), `No overflow at ${width}: ${selector}`);
      }
    }
    await viewport(390, 844);
    await evaluate('window.scrollTo({top:0,behavior:"instant"})');
    await sleep(1100);
    assert(await evaluate('[...document.querySelectorAll(".hero-description p,.hero-tagline,[data-hero-line]")].every(e=>e.getBoundingClientRect().left >= 20)'), 'Mobile hero text stays within its gutter');
    await screenshot('mobile-hero');
    await evaluate('document.querySelector(".menu-toggle").click()');
    assert(await evaluate('document.querySelector(".menu-toggle").getAttribute("aria-expanded") === "true"'));
    await call('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape' });
    assert(await evaluate('document.querySelector(".menu-toggle").getAttribute("aria-expanded") === "false" && document.activeElement === document.querySelector(".menu-toggle")'));
    await evaluate('document.querySelector(".menu-toggle").click();document.querySelector(".nav-links a").click()');
    assert(await evaluate('document.querySelector(".menu-toggle").getAttribute("aria-expanded") === "false"'));
    await call('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
    await sleep(250);
    assert(await evaluate('document.querySelector("[data-ribbon-path]").style.strokeDashoffset === ""'), 'Reduced motion shows static ribbon');
    assert(await evaluate('[...document.querySelectorAll("[data-animate]")].every(e=>getComputedStyle(e).opacity === "1")'), 'Reduced motion keeps text visible');
    await navigate('/register?account_type=provider');
    assert(await evaluate('document.querySelector("input[name=account_type]:checked").value === "provider"'), 'Provider CTA preselects provider');
    assert(await evaluate('!!document.querySelector("input[name=_token]")'), 'Registration keeps CSRF');
    assert(await evaluate('document.documentElement.scrollWidth <= innerWidth + 1'), 'Registration mobile fits');
    await screenshot('mobile-register');
    await viewport(1440);
    await navigate('/login');
    assert(await evaluate('!!document.querySelector("input[name=_token]") && !!document.querySelector("input[name=password]")'), 'Login keeps original fields');
    await evaluate('document.querySelector("[data-password-toggle]").click()');
    assert(await evaluate('document.querySelector("input[name=password]").type === "text"'));
    await screenshot('desktop-login');
    await navigate('/register');
    assert(await evaluate('document.querySelector("input[name=account_type]:checked").value === "customer"'));
    await screenshot('desktop-register');
    await viewport(390, 844);
    await call('Emulation.setScriptExecutionDisabled', { value: true });
    await navigate('/');
    assert(await evaluate('getComputedStyle(document.querySelector(".nav-menu")).display !== "none"'), 'No-JS menu remains available');
    assert(await evaluate('[...document.querySelectorAll("[data-animate]")].every(e=>getComputedStyle(e).opacity === "1")'), 'No-JS content visible');
    await call('Emulation.setScriptExecutionDisabled', { value: false });
    assert.deepEqual(errors, [], 'No browser exceptions or failed assets');
    fs.writeFileSync(`${output}/results.json`, JSON.stringify({ passed: true, widths: [360,390,768,1024,1440,1920], links: links.length, errors, performance }, null, 2));
    console.log(JSON.stringify({ passed: true, widths: 6, catalogLinks: links.length, screenshots: output, performance }, null, 2));
  } finally { ws.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
