import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { createRibbon } from './ribbon-animation.js';
import { initializeNavigation } from './scroll-controller.js';

initializeNavigation();
gsap.registerPlugin(ScrollTrigger);
const main = document.querySelector('.landing-main');
let media;
let observer;
let refreshFrame;
let active = false;

function initializeMotion() {
  if (active) return;
  active = true;
  media = gsap.matchMedia();
  media.add({ mobile: '(max-width: 767px)', desktop: '(min-width: 768px)', reduced: '(prefers-reduced-motion: reduce)' }, context => {
    const { mobile, reduced } = context.conditions;
    // Reduced motion leaves a complete static ribbon and never hides content.
    if (reduced) return;
    const cleanupRibbon = createRibbon(ScrollTrigger, main, mobile);
    gsap.timeline({ defaults: { duration: .85, ease: 'power3.out' } })
      .from('[data-hero-line]', { y: 42, opacity: 0, stagger: .12 })
      .from('.hero-bottom', { y: 20, opacity: 0 }, '-=.4');
    main.querySelectorAll('[data-animate]').forEach(element => {
      gsap.from(element, { y: mobile ? 20 : 45, opacity: 0, duration: .8, ease: 'power3.out', scrollTrigger: { trigger: element, start: 'top 94%', toggleActions: 'play none none reverse' } });
    });
    main.querySelectorAll('[data-object]').forEach(element => {
      gsap.fromTo(element, { y: mobile ? 12 : 35, rotation: -9 }, { y: mobile ? -12 : -45, rotation: 9, ease: 'none', scrollTrigger: { trigger: element.closest('section'), start: 'top bottom', end: 'bottom top', scrub: .65 } });
    });
    main.querySelectorAll('[data-number]').forEach(element => {
      gsap.from(element, { y: 60, opacity: .3, scrollTrigger: { trigger: element.closest('section'), start: 'top bottom', end: 'center center', scrub: .5 } });
    });
    main.querySelectorAll('[data-card]').forEach(element => {
      gsap.from(element.querySelector('.card-photo'), { clipPath: 'inset(12% 0 0 0)', y: 25, duration: .9, ease: 'power3.out', scrollTrigger: { trigger: element, start: 'top 94%', toggleActions: 'play none none reverse' } });
    });
    return cleanupRibbon;
  });
  let previous = '';
  observer = new ResizeObserver(entries => {
    const { width, height } = entries[0].contentRect;
    const size = `${Math.round(width)}:${Math.round(height)}`;
    if (size === previous) return;
    previous = size;
    cancelAnimationFrame(refreshFrame);
    refreshFrame = requestAnimationFrame(() => ScrollTrigger.refresh());
  });
  observer.observe(main);
  document.fonts.ready.then(() => { if (active) ScrollTrigger.refresh(); });
}
initializeMotion();
window.addEventListener('pagehide', () => {
  media.kill();
  observer?.disconnect();
  cancelAnimationFrame(refreshFrame);
  active = false;
});
window.addEventListener('pageshow', event => { if (event.persisted) initializeMotion(); });
