import { pathToFileURL } from 'node:url';
import { join } from 'node:path';
import { mkdirSync } from 'node:fs';

const helpers = process.env.CDP_HELPERS || '.';
const { Browser, sleep } = await import(pathToFileURL(join(helpers, 'scripts/lib/cdp.mjs')).href);

const base = process.env.WP_URL || 'http://localhost:8097';
const out = new URL('../docs/shots/', import.meta.url);
const file = (name) => new URL(name, out).pathname.replace(/^\/([A-Z]:)/, '$1');
mkdirSync(file(''), { recursive: true });

const pages = {
  home: '/',
  timetable: '/timetable/',
  passes: '/passes/',
  class: '/classes/aufguss-ritual/',
  visit: '/visit/',
  members: '/members/',
};
const widths = [[1440, 900], [768, 1024], [390, 844]];

const browser = await Browser.launch();
try {
  for (const [width, height] of widths) {
    for (const [name, path] of Object.entries(pages)) {
      const fold = await browser.newPage({ width, height, mobile: width < 600 });
      await fold.goto(base + path, { settleMs: 2500 });
      await fold.screenshot({ path: file(`${name}-${width}.jpg`), quality: 78 });
      await fold.close();
      const full = await browser.newPage({ width, height, mobile: width < 600, reducedMotion: true });
      await full.goto(base + path, { settleMs: 1500 });
      await full.eval(() => document.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; }));
      await sleep(1500);
      await full.screenshot({ path: file(`${name}-${width}-full.jpg`), quality: 70, fullPage: true });
      await full.close();
      console.log(`${name} ${width}`);
    }
  }
} finally {
  await browser.close();
}
