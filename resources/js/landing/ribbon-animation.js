// One path in document coordinates: every section contributes a connection point.
export function createRibbon(ScrollTrigger, main, mobile) {
  const svg = main.querySelector('[data-ribbon]');
  const path = svg.querySelector('[data-ribbon-path]');
  let length = 0;
  const layout = () => {
    const width = main.clientWidth;
    const height = main.offsetHeight;
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    const points = [{ x: width * .91, y: -60 }];
    main.querySelectorAll('[data-ribbon-section]').forEach((section, index) => {
      points.push({ x: width * (mobile ? (index % 2 ? .98 : .91) : (index % 2 ? .92 : .79)), y: section.offsetTop + section.offsetHeight });
    });
    let d = `M ${points[0].x} ${points[0].y}`;
    for (let i = 1; i < points.length; i++) {
      const a = points[i - 1], b = points[i];
      const distance = b.y - a.y;
      // Keep the ribbon in the decorative right-hand lane, clear of body copy.
      d += ` C ${width * (mobile ? 1.06 : 1.04)} ${a.y + distance * .3}, ${width * (mobile ? .79 : .58)} ${a.y + distance * .64}, ${b.x} ${b.y}`;
    }
    path.setAttribute('d', d);
    path.setAttribute('stroke-width', mobile ? '26' : String(Math.min(76, width * .049)));
    length = path.getTotalLength();
    path.style.strokeDasharray = `${length} ${length}`;
  };
  layout();
  const paint = self => { path.style.strokeDashoffset = String(length * (1 - self.progress)); };
  // Map scroll position directly to path length. This avoids a second playhead
  // drifting during content resize, scroll restoration or a direction change.
  const trigger = ScrollTrigger.create({ trigger: main, start: 'top bottom', end: 'bottom bottom', onUpdate: paint, onRefresh: paint });
  const refresh = () => { layout(); paint(trigger); };
  ScrollTrigger.addEventListener('refreshInit', refresh);
  paint(trigger);
  return () => {
    ScrollTrigger.removeEventListener('refreshInit', refresh);
    trigger.kill();
    path.style.removeProperty('stroke-dasharray');
    path.style.removeProperty('stroke-dashoffset');
  };
}
