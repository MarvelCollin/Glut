(() => {
  const doc = document.documentElement;
  const hasGsap = typeof window.gsap !== 'undefined' && typeof window.ScrollTrigger !== 'undefined';
  if (!hasGsap) doc.classList.remove('motion');
  const motion = doc.classList.contains('motion');
  const header = document.querySelector('[data-header]');
  const isHome = document.body.classList.contains('is-home');
  const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');

  const menu = () => {
    const toggle = document.querySelector('[data-menu-toggle]');
    const panel = document.querySelector('[data-menu-panel]');
    if (!toggle || !panel) return;
    const set = (open) => {
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.textContent = open ? toggle.dataset.close : toggle.dataset.open;
      panel.hidden = !open;
      document.body.classList.toggle('menu-open', open);
      if (window.glutLenis) open ? window.glutLenis.stop() : window.glutLenis.start();
      if (open) panel.querySelector('a').focus();
    };
    toggle.dataset.open = toggle.textContent.trim();
    toggle.dataset.close = toggle.dataset.closeLabel || 'Close';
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
    const tones = new Map(sections.map((s) => [s, getComputedStyle(s).backgroundColor]));
    const paint = (section) => {
      header.classList.toggle('is-light', section.dataset.ink === 'light');
      header.style.setProperty('--header-bg', tones.get(section));
    };
    let inkObserver = null;
    const watchInk = () => {
      if (inkObserver) inkObserver.disconnect();
      const line = Math.round(header.offsetHeight / 2);
      inkObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => { if (entry.isIntersecting) paint(entry.target); });
      }, { rootMargin: `-${line}px 0px -${Math.max(0, window.innerHeight - line - 1)}px 0px` });
      sections.forEach((s) => inkObserver.observe(s));
    };
    watchInk();
    let resizeTimer = 0;
    window.addEventListener('resize', () => { clearTimeout(resizeTimer); resizeTimer = setTimeout(watchInk, 150); });

    const hero = isHome ? document.querySelector('[data-hero]') : null;
    if (hero) {
      new IntersectionObserver(([entry]) => {
        header.classList.toggle('is-solid', !entry.isIntersecting && entry.boundingClientRect.top < 0);
      }, { rootMargin: '-55% 0px 0px 0px' }).observe(hero);
    } else {
      const solid = () => header.classList.toggle('is-solid', window.scrollY > 40);
      solid();
      window.addEventListener('scroll', solid, { passive: true });
    }
  };

  const cursor = () => {
    const el = document.querySelector('[data-cursor]');
    if (!el || !finePointer.matches || !motion) return;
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
    if (!window.Lenis || !finePointer.matches) return null;
    const lenis = new window.Lenis({ lerp: 0.11, wheelMultiplier: 0.95 });
    window.glutLenis = lenis;
    lenis.on('scroll', ScrollTrigger.update);
    gsap.ticker.add((time) => lenis.raf(time * 1000));
    gsap.ticker.lagSmoothing(0);
    document.querySelectorAll('a[href^="#"]').forEach((a) => a.addEventListener('click', (e) => {
      const id = a.getAttribute('href');
      const target = id.length > 1 ? document.querySelector(id) : null;
      if (target) { e.preventDefault(); lenis.scrollTo(target, { offset: -20 }); target.setAttribute('tabindex', '-1'); target.focus({ preventScroll: true }); }
    }));
    return lenis;
  };

  const heroScroll = () => {
    const hero = document.querySelector('[data-hero]');
    if (!hero) return;
    gsap.to(hero.querySelector('[data-hero-mark]'), { yPercent: -22, scale: 0.84, opacity: 0, ease: 'none', scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom 58%', scrub: true } });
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
      const head = fig.classList.contains('page-head__media');
      const bleed = head || fig.classList.contains('bleed__media') || fig.classList.contains('visit__media');
      const target = bleed ? fig : fig.querySelector('img');
      if (!target) return;
      if (head) {
        gsap.to(target, { yPercent: 10, ease: 'none', scrollTrigger: { trigger: fig.parentElement, start: 'top top', end: 'bottom top', scrub: true } });
        return;
      }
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
    const flyers = [...section.querySelectorAll('[data-flyer]')];
    const phases = [...section.querySelectorAll('[data-phase]')];
    const door = section.querySelector('.round__door');
    const paths = [[-0.62, -0.4, -7], [0.56, 0.32, 5], [-0.5, 0.42, 4], [0.6, -0.42, -4], [-0.66, 0.06, -6], [0.66, 0.1, 6], [-0.3, -0.52, 3], [0.36, 0.5, -3]];
    const tl = gsap.timeline({ defaults: { ease: 'none' }, scrollTrigger: { trigger: section, start: 'top top', end: 'bottom bottom', scrub: 0.6, invalidateOnRefresh: true } });
    tl.fromTo(door, { scale: 0.92, opacity: 0.5 }, { scale: 1.08, opacity: 1, duration: 1 }, 0);
    flyers.forEach((fly, i) => {
      const [dx, dy, rot] = paths[i % paths.length];
      const at = i * 0.105;
      tl.fromTo(fly, { scale: 0.05 / 2.2, x: 0, y: 0, rotation: 0, autoAlpha: 0 }, {
        keyframes: [
          { autoAlpha: 1, scale: 0.35 / 2.2, x: () => dx * window.innerWidth * 0.18, y: () => dy * window.innerHeight * 0.18, rotation: rot * 0.4, duration: 0.12 },
          { scale: 1, x: () => dx * window.innerWidth, y: () => dy * window.innerHeight, rotation: rot, duration: 0.16 },
          { autoAlpha: 0, duration: 0.02 },
        ],
      }, at);
    });
    let held = null;
    window.addEventListener('resize', () => { if (held === null && tl.scrollTrigger.isActive) held = tl.scrollTrigger.progress; });
    ScrollTrigger.addEventListener('refresh', () => {
      if (held === null) return;
      const st = tl.scrollTrigger;
      const y = st.start + held * (st.end - st.start);
      held = null;
      if (Math.abs(y - window.scrollY) < 2) return;
      if (window.glutLenis) window.glutLenis.scrollTo(y, { immediate: true, force: true });
      else window.scrollTo(0, y);
    });
    phases.forEach((phase, i) => {
      const start = i / phases.length;
      if (i > 0) tl.fromTo(phase, { autoAlpha: 0, y: 40 }, { autoAlpha: 1, y: 0, duration: 0.06 }, start);
      if (i < phases.length - 1) tl.fromTo(phase, { autoAlpha: 1, y: 0 }, { autoAlpha: 0, y: -40, duration: 0.06, immediateRender: false }, start + 1 / phases.length - 0.06);
    });
  };

  const steps = () => {
    const wrap = document.querySelector('[data-steps]');
    if (!wrap) return;
    gsap.matchMedia().add('(min-width: 901px)', () => {
      wrap.querySelectorAll('[data-step]').forEach((step, i) => {
        gsap.fromTo(step, { y: 0 }, { y: i * 56, ease: 'none', scrollTrigger: { trigger: wrap, start: 'top 85%', end: 'bottom 20%', scrub: true } });
      });
    });
  };

  const reveals = () => {
    const items = [...document.querySelectorAll('[data-reveal]')].filter((el) => el.getBoundingClientRect().top > window.innerHeight * 0.9);
    if (!items.length) return;
    items.forEach((el) => el.classList.add('is-pre'));
    let due = [];
    let queued = false;
    const play = () => {
      queued = false;
      due.forEach((el, i) => {
        el.style.setProperty('--reveal-delay', `${i * 0.07}s`);
        el.classList.add('is-in');
        el.classList.remove('is-pre');
        const done = (e) => {
          if (e.target !== el) return;
          el.removeEventListener('transitionend', done);
          el.classList.remove('is-in');
          el.style.removeProperty('--reveal-delay');
        };
        el.addEventListener('transitionend', done);
      });
      due = [];
    };
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting && entry.boundingClientRect.top > 0) return;
        observer.unobserve(entry.target);
        due.push(entry.target);
      });
      if (due.length && !queued) { queued = true; requestAnimationFrame(play); }
    }, { rootMargin: '0px 0px -3% 0px' });
    items.forEach((el) => observer.observe(el));
  };

  const marquee = () => {
    const track = document.querySelector('[data-marquee]');
    if (!track) return;
    const loop = gsap.to(track, { xPercent: -50, duration: 38, ease: 'none', repeat: -1, paused: true });
    const speed = gsap.quickTo(loop, 'timeScale', { duration: 0.3, ease: 'power1' });
    const clamp = gsap.utils.clamp(-4, 4);
    let inView = false;
    ScrollTrigger.create({
      trigger: track,
      start: 'top bottom',
      end: 'bottom top',
      onUpdate: (self) => speed(clamp(1 + self.getVelocity() / 600)),
      onToggle: (self) => { inView = self.isActive; if (inView && !document.hidden) loop.resume(); else loop.pause(); },
    });
    const resumeAfterTick = () => { gsap.ticker.remove(resumeAfterTick); if (inView && !document.hidden) loop.resume(); };
    document.addEventListener('visibilitychange', () => { if (document.hidden) loop.pause(); else gsap.ticker.add(resumeAfterTick); });
  };

  menu();
  headerInk();
  if (!motion) return;
  gsap.registerPlugin(ScrollTrigger);
  ScrollTrigger.config({ autoRefreshEvents: 'DOMContentLoaded,load,resize' });
  smooth();
  heroScroll();
  words();
  parallax();
  round();
  steps();
  reveals();
  marquee();
  cursor();
  doc.classList.add('is-ready');
  document.addEventListener('glut:day', () => ScrollTrigger.refresh());
  window.addEventListener('load', () => ScrollTrigger.refresh());
})();
