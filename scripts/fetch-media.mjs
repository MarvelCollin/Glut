import { writeFile, mkdir } from 'node:fs/promises';
import { existsSync } from 'node:fs';

const out = new URL('../media-src/', import.meta.url);
const files = {
  'steam-leil': 'Leil_in_an_Estonian_smoke_sauna.jpg',
  'heater-stones': 'Sauna_stones_on_heater.jpg',
  'smoke-stove': 'Wood_stove_of_smoke_sauna_of_Kuusijärvi,_Kuninkaanmäki,_Vantaa,_Finland,_2023_April_-_2.jpg',
  'birch-whisks': 'Making_of_sauna_birch_whisks_1960_(JOKAMT2Ku01-1).tif',
  'bucket-vihta': 'Sauna_bucket_and_vihta_20180814.jpg',
  'ladle-bucket': 'Sauna_ladle_and_bucket_2016.jpg',
  'barrel-sauna': 'Barrel_sauna_in_Lahälla_5.jpg',
  'winter-steps': 'Trappa_Ribergsborgsstranden_brygga_10_vinterbad_februari_2021_01.jpg',
  'ice-lake': 'Köhniönjärvi3.JPG',
  'altona-ferry': 'HADAC_Fähre_Altona_(4).jpg',
};

const strip = (html = '') => html.replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();
const ua = { 'User-Agent': 'portfolio-demo-media-fetch/1.0' };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
async function getJson(url) {
  for (let attempt = 0; attempt < 6; attempt++) {
    await sleep(1200 + attempt * 4000);
    const text = await (await fetch(url, { headers: ua })).text();
    if (text.startsWith('{')) return JSON.parse(text);
  }
  throw new Error('Wikimedia API kept refusing ' + url);
}
await mkdir(out, { recursive: true });
const credits = {};

for (const [slug, title] of Object.entries(files)) {
  const api = `https://commons.wikimedia.org/w/api.php?action=query&format=json&prop=imageinfo&iiprop=url|extmetadata|size&iiurlwidth=1800&titles=${encodeURIComponent('File:' + title)}`;
  const data = await getJson(api);
  const page = Object.values(data.query.pages)[0];
  if (!page.imageinfo) {
    console.log('missing', slug, title);
    continue;
  }
  const info = page.imageinfo[0];
  const meta = info.extmetadata;
  const file = new URL(`${slug}.jpg`, out);
  if (!existsSync(file)) {
    const res = await fetch(info.thumburl, { headers: ua });
    await writeFile(file, Buffer.from(await res.arrayBuffer()));
  }
  credits[slug] = {
    title: strip(meta.ObjectName?.value) || title.replace(/_/g, ' ').replace(/\.\w+$/, ''),
    creator: strip(meta.Artist?.value) || 'Unknown',
    licence: strip(meta.LicenseShortName?.value),
    licenceUrl: meta.LicenseUrl?.value || '',
    source: info.descriptionurl,
    width: info.thumbwidth,
    height: info.thumbheight,
  };
  console.log(slug, credits[slug].licence, credits[slug].creator, `${info.thumbwidth}x${info.thumbheight}`);
}
await writeFile(new URL('credits.json', out), JSON.stringify(credits, null, 2));
