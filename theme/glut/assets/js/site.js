(() => {
  const doc = document.documentElement;
  const motion = doc.classList.contains('motion');
  const header = document.querySelector('[data-header]');
  const isHome = document.body.classList.contains('is-home');
  const hasGsap = typeof window.gsap !== 'undefined' && typeof window.ScrollTrigger !== 'undefined';
  const desktop = window.matchMedia('(min-width: 901px)');
  const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');

  const menu = () => {
    const toggle = document.querySelector('[data-menu-toggle]');
    const panel = document.querySelector('[data-menu-panel]');
    if (!toggle || !panel) return;
    const set = (open) => {
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.textContent = open ? toggle.dataset.close || 'Close' : toggle.dataset.open || 'Menu';
      panel.hidden = !open;
      document.body.classList.toggle('menu-open', open);
      if (window.glutLenis) open ? window.glutLenis.stop() : window.glutLenis.start();
      if (open) panel.querySelector('a').focus();
    };
    toggle.dataset.open = toggle.textContent.trim();
    toggle.dataset.close = 'Close';
    toggle.addEventListener('click', () => set(panel.hidden));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !panel.hidden) { set(false); toggle.focus(); } });
  };

  const splitWords = (el) => {
    if (el.dataset.split) return [...el.querySelectorAll('.word')];
    const text = el.textContent;
    el.textContent = '';
    const spoken = document.createElement('span');
    spoken.className = 'screen-reader-text';
    spoken.textContent = text.trim();
    el.appendChild(spoken);
    const words = text.trim().split(/(\s+)/).map((part) => {
      if (/^\s+$/.test(part)) { el.appendChild(document.createTextNode(' ')); return null; }
      const span = document.createElement('span');
      span.className = 'word';
      span.setAttribute('aria-hidden', 'true');
      span.textContent = part;
      el.appendChild(span);
      return span;
    }).filter(Boolean);
    el.dataset.split = '1';
    return words;
  };

  const headerInk = () => {
    if (!header) return;
    const sections = [...document.querySelectorAll('[data-ink]')];
    const probe = () => {
      const y = header.offsetHeight / 2;
      const hit = sections.find((s) => { const r = s.getBoundingClientRect(); return r.top <= y && r.bottom > y; });
      header.classList.toggle('is-light', !!hit && hit.dataset.ink === 'light');
      const hero = isHome ? document.querySelector('[data-hero]') : null;
      header.classList.toggle('is-solid', hero ? hero.getBoundingClientRect().bottom < window.innerHeight * 0.55 : window.scrollY > 40);
    };
    probe();
    window.addEventListener('scroll', probe, { passive: true });
    window.addEventListener('resize', probe);
  };

  const cursor = () => {
    const el = document.querySelector('[data-cursor]');
    if (!el || !finePointer.matches || !motion || !hasGsap) return;
    const label = el.querySelector('span');
    const x = gsap.quickTo(el, 'x', { duration: 0.35, ease: 'power3' });
    const y = gsap.quickTo(el, 'y', { duration: 0.35, ease: 'power3' });
    window.addEventListener('pointermove', (e) => { x(e.clientX); y(e.clientY); el.classList.add('is-on'); }, { passive: true });
    document.addEventListener('pointerleave', () => el.classList.remove('is-on'));
    document.addEventListener('pointerover', (e) => {
      const target = e.target.closest('[data-cursor-label]');
      el.classList.toggle('is-big', !!target);
      label.textContent = target ? target.dataset.cursorLabel : '';
    });
  };

  const smooth = () => {
    if (!motion || !window.Lenis) return null;
    const lenis = new window.Lenis({ lerp: 0.11, wheelMultiplier: 0.95 });
    window.glutLenis = lenis;
    if (hasGsap) {
      lenis.on('scroll', ScrollTrigger.update);
      gsap.ticker.add((time) => lenis.raf(time * 1000));
      gsap.ticker.lagSmoothing(0);
    } else {
      const raf = (time) => { lenis.raf(time); requestAnimationFrame(raf); };
      requestAnimationFrame(raf);
    }
    document.querySelectorAll('a[href^="#"]').forEach((a) => a.addEventListener('click', (e) => {
      const target = document.querySelector(a.getAttribute('href'));
      if (target) { e.preventDefault(); lenis.scrollTo(target, { offset: -20 }); target.setAttribute('tabindex', '-1'); target.focus({ preventScroll: true }); }
    }));
    return lenis;
  };

  const heroIntro = () => {
    const hero = document.querySelector('[data-hero]');
    if (!hero) return;
    const media = hero.querySelector('[data-hero-media] img');
    const mark = hero.querySelector('[data-hero-mark]');
    const copy = hero.querySelectorAll('.hero__title, .hero__lead, .hero__copy .btn');
    const letters = [...mark.textContent.trim()].map((c) => `<span class="mark-c" style="display:inline-block">${c}</span>`).join('');
    mark.innerHTML = letters;
    const tl = gsap.timeline({ defaults: { ease: 'expo.out' } });
    tl.fromTo(media, { scale: 1.16 }, { scale: 1, duration: 2.4 }, 0)
      .fromTo(mark.querySelectorAll('.mark-c'), { yPercent: 105 }, { yPercent: 0, duration: 1.4, stagger: 0.07 }, 0.15)
      .fromTo(copy, { y: 24, opacity: 0 }, { y: 0, opacity: 1, duration: 1, stagger: 0.08 }, 0.45);
    gsap.to(mark, { yPercent: -18, scale: 0.86, opacity: 0, ease: 'none', scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom 35%', scrub: true } });
    gsap.to(hero.querySelector('[data-hero-media]'), { yPercent: 14, ease: 'none', scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom top', scrub: true } });
  };

  const words = () => {
    document.querySelectorAll('[data-words]').forEach((el) => {
      const parts = splitWords(el);
      gsap.fromTo(parts, { opacity: 0.4 }, {
        opacity: 1,
        stagger: 0.12,
        ease: 'none',
        scrollTrigger: { trigger: el, start: 'top 82%', end: 'bottom 48%', scrub: true },
      });
    });
  };

  const parallax = () => {
    document.querySelectorAll('[data-parallax]').forEach((fig) => {
      const bleed = fig.classList.contains('bleed__media') || fig.classList.contains('visit__media') || fig.classList.contains('page-head__media');
      const target = bleed ? fig : fig.querySelector('img');
      if (!target) return;
      gsap.fromTo(target, { yPercent: bleed ? -7 : -9 }, {
        yPercent: bleed ? 7 : 0,
        ease: 'none',
        scrollTrigger: { trigger: fig.parentElement, start: 'top bottom', end: 'bottom top', scrub: true },
      });
    });
  };

  const round = () => {
    const section = document.querySelector('[data-round]');
    if (!section) return;
    section.classList.add('is-live');
    const flyers = [...section.querySelectorAll('[data-flyer]')];
    const phases = [...section.querySelectorAll('[data-phase]')];
    const door = section.querySelector('.round__door');
    const paths = [[-0.62, -0.4, -7], [0.56, 0.32, 5], [-0.5, 0.42, 4], [0.6, -0.42, -4], [-0.66, 0.06, -6], [0.66, 0.1, 6], [-0.3, -0.52, 3], [0.36, 0.5, -3]];
    const tl = gsap.timeline({ defaults: { ease: 'none' }, scrollTrigger: { trigger: section, start: 'top top', end: 'bottom bottom', scrub: 0.6 } });
    tl.fromTo(door, { scale: 0.9, opacity: 0.4 }, { scale: 1.25, opacity: 1, duration: 1 }, 0);
    flyers.forEach((fly, i) => {
      const [dx, dy, rot] = paths[i % paths.length];
      const at = i * 0.105;
      tl.fromTo(fly, { scale: 0.05, x: 0, y: 0, rotation: 0, autoAlpha: 0 }, {
        keyframes: [
          { autoAlpha: 1, scale: 0.35, x: () => dx * window.innerWidth * 0.18, y: () => dy * window.innerHeight * 0.18, rotation: rot * 0.4, duration: 0.12 },
          { scale: 2.2, x: () => dx * window.innerWidth, y: () => dy * window.innerHeight, rotation: rot, duration: 0.16 },
          { autoAlpha: 0, duration: 0.02 },
        ],
      }, at);
    });
    phases.forEach((phase, i) => {
      const start = i / phases.length;
      if (i > 0) tl.fromTo(phase, { autoAlpha: 0, y: 40 }, { autoAlpha: 1, y: 0, duration: 0.06 }, start);
      else gsap.set(phase, { autoAlpha: 1 });
      if (i < phases.length - 1) tl.to(phase, { autoAlpha: 0, y: -40, duration: 0.06 }, start + 1 / phases.length - 0.06);
    });
  };

  const steps = () => {
    const wrap = document.querySelector('[data-steps]');
    if (!wrap) return;
    const mm = gsap.matchMedia();
    mm.add('(min-width: 901px)', () => {
      wrap.querySelectorAll('[data-step]').forEach((step, i) => {
        gsap.fromTo(step, { y: 0 }, { y: i * 56, ease: 'none', scrollTrigger: { trigger: wrap, start: 'top 85%', end: 'bottom 20%', scrub: true } });
      });
    });
  };

  const reveals = () => {
    const items = [...document.querySelectorAll('[data-reveal]')].filter((el) => el.getBoundingClientRect().top > window.innerHeight * 0.9);
    items.forEach((el) => el.classList.add('is-pre'));
    let waiting = items;
    let queued = false;
    const sweep = () => {
      queued = false;
      const line = window.innerHeight * 0.97;
      const due = waiting.filter((el) => el.getBoundingClientRect().top < line);
      if (!due.length) return;
      waiting = waiting.filter((el) => !due.includes(el));
      gsap.to(due, {
        opacity: 1,
        y: 0,
        duration: 0.7,
        ease: 'expo.out',
        stagger: 0.07,
        onComplete: () => due.forEach((el) => { el.classList.remove('is-pre'); el.style.removeProperty('transform'); el.style.removeProperty('opacity'); }),
      });
      if (!waiting.length) window.removeEventListener('scroll', request);
    };
    const request = () => { if (!queued) { queued = true; requestAnimationFrame(sweep); } };
    window.addEventListener('scroll', request, { passive: true });
    window.addEventListener('resize', request);
    request();
  };

  const marquee = () => {
    const track = document.querySelector('[data-marquee]');
    if (!track) return;
    const loop = gsap.to(track, { xPercent: -50, duration: 38, ease: 'none', repeat: -1 });
    ScrollTrigger.create({
      trigger: track,
      start: 'top bottom',
      end: 'bottom top',
      onUpdate: (self) => gsap.to(loop, { timeScale: gsap.utils.clamp(-4, 4, 1 + self.getVelocity() / 600), duration: 0.3, overwrite: true }),
      onLeave: () => loop.pause(),
      onEnterBack: () => loop.resume(),
      onEnter: () => loop.resume(),
      onLeaveBack: () => loop.pause(),
    });
  };

  menu();
  headerInk();
  if (!hasGsap || !motion) return;
  gsap.registerPlugin(ScrollTrigger);
  smooth();
  heroIntro();
  words();
  parallax();
  round();
  steps();
  reveals();
  marquee();
  cursor();
  document.addEventListener('glut:day', () => ScrollTrigger.refresh());
  window.addEventListener('load', () => ScrollTrigger.refresh());
})();
