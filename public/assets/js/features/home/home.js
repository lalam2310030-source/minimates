/*
 * Feature: Home cinematic interactions.
 * How it works: Maps scroll position to the hero composition and enables keyboard-controlled care tabs.
 */
// Native scroll composition keeps the content usable without a 3D runtime.
(() => {
  const sequence = document.querySelector('[data-cinematic-sequence]');
  if (!sequence) return;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const image = sequence.querySelector('[data-cinematic-image]');
  const copy = sequence.querySelector('[data-hero-copy]');
  const statement = sequence.querySelector('[data-hero-statement]');
  const header = document.querySelector('[data-cinematic-header]');
  const progressLine = document.querySelector('[data-scroll-progress]');
  const clamp = (value, min=0, max=1) => Math.min(max, Math.max(min, value));
  let scheduled = false;
  function updateScene() {
    const y = scrollY;
    const distance = Math.max(1, sequence.offsetHeight - innerHeight);
    const progress = clamp((y - sequence.offsetTop) / distance);
    if (!reduced.matches) {
      image.style.transform = `translate3d(${-progress*2}%,0,0) scale(${1.035+progress*.08})`;
      copy.style.opacity = String(clamp(1-progress*3.5));
      copy.style.transform = `translate3d(0,${-progress*60}px,0)`;
      statement.style.opacity = String(clamp((progress-.28)*2.8));
    } else {
      image.style.transform = '';
      copy.style.opacity = '1';
      copy.style.transform = '';
      statement.style.opacity = '0';
    }
    // Hidden hero links cannot take keyboard focus while the statement is visible.
    copy.inert = !reduced.matches && progress > .3;
    header.classList.toggle('is-scrolled', y > 40);
    header.classList.toggle('is-light', y >= sequence.offsetTop + sequence.offsetHeight - 95);
    progressLine.style.transform = `scaleX(${clamp(y/Math.max(1,document.documentElement.scrollHeight-innerHeight))})`;
    scheduled = false;
  }
  function requestUpdate() { if(!scheduled){scheduled=true;requestAnimationFrame(updateScene);} }
  addEventListener('scroll', requestUpdate, {passive:true});
  addEventListener('resize', requestUpdate);
  addEventListener('pageshow', requestUpdate);
  reduced.addEventListener('change',requestUpdate);
  updateScene();
  const links = [...header.querySelectorAll('.nav-links a[href^="#"]')];
  const sections = links.map(link => document.querySelector(link.getAttribute('href'))).filter(Boolean);
  if ('IntersectionObserver' in window) {
    const navObserver = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        if(entry.isIntersecting) links.forEach(link => {
          if(link.getAttribute('href') === `#${entry.target.id}`) link.setAttribute('aria-current','true');
          else link.removeAttribute('aria-current');
        });
      });
    }, {rootMargin:'-15% 0px -50% 0px',threshold:0});
    sections.forEach(section => navObserver.observe(section));
  }
})();

// Each category is a real panel with a real catalog destination.
document.querySelectorAll('[data-service-tabs]').forEach(group => {
  const tabs = [...group.querySelectorAll('[role=tab]')];
  function select(tab, focus=false) {
    tabs.forEach(item => {
      const active = item === tab;
      item.setAttribute('aria-selected',String(active));
      item.tabIndex = active ? 0 : -1;
      document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
    });
    if(focus) tab.focus();
  }
  tabs.forEach((tab,index) => {
    tab.addEventListener('click',()=>select(tab));
    tab.addEventListener('keydown',event=>{
      let next;
      if(['ArrowDown','ArrowRight'].includes(event.key)) next=(index+1)%tabs.length;
      if(['ArrowUp','ArrowLeft'].includes(event.key)) next=(index-1+tabs.length)%tabs.length;
      if(event.key==='Home') next=0;
      if(event.key==='End') next=tabs.length-1;
      if(next!==undefined){event.preventDefault();select(tabs[next],true);}
    });
  });
});
