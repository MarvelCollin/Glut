# Reference notes: casamomo.at (home page only)

Studied on 8 December 2026 in Brave over the Chrome DevTools Protocol, home page only, at 1490px wide and at 390px (phone emulation). No other pages were opened, no links followed.

## What the page is

Boutique holiday apartments in the old town of Graz. One long page (about 17,500px at desktop) that sells a mood first (warm, lived-in, vintage) and the apartments second. Built in Framer, so the motion comes from Framer's own animator (`animator` inline runtime, appear effects, scroll transforms), not GSAP. Smooth scrolling is Lenis (`html.lenis lenis-scrolling`). No canvas or WebGL; every effect is DOM transforms and opacity.

## Effects and interactions

| Effect | What it does | How it is made |
| --- | --- | --- |
| Smooth scroll | Inertial wheel scrolling over the whole page, so every scroll-linked move glides instead of stepping. | Lenis on `<html>`. |
| Video hero | A full-bleed, dark, slow film of an interior (lamp, books, corduroy sofa) loops muted behind everything. | `<video loop muted>` from Vercel blob storage, in a "Video Grow" layer. |
| Split wordmark | The name is set huge in a flared serif and split between two corners of the hero (first word top left, second bottom right), with the one sentence and the button bottom left. | Absolutely placed text layers over the video. |
| Wordmark docks into the header | Once you scroll, the giant name is gone and a small version sits in the header top left, over every section. | A fixed header layer; the hero lettering scrolls away underneath. |
| Header ink flips | The header's text and button swap from cream-on-dark to dark-on-cream when the page field turns light. | Header variants keyed to the colour section in view. |
| Field colour change | The page ground is one fixed layer ("Color Change") that eases between olive black and cream as whole chapters pass, so sections never need their own backgrounds. | Fixed full-screen layer whose background colour is scroll-driven. |
| Word-lit statement | A huge right-aligned sentence (115px grotesk) is set word by word; as you scroll each word brightens from about 0.4 to full opacity, top-left to bottom-right, so the sentence "reads itself". The same light-up runs on smaller paragraphs further down. | Each word in its own span, opacity scrubbed by scroll position. |
| Parallax pictures | Full-bleed photographs sit in a frame shorter than the image and drift about 30 to 60px against the scroll. Two small caption chips sit bottom right (apartment name, room). | `translateY` on the image wrapper scrubbed by scroll, overflow hidden on the frame. |
| Big heading and count | Section headings are huge and pushed to the right; a small dark chip on the left holds a count and a label (for example "9 Apartments"). | Plain layout, chips with a tone step, no border. |
| Alternating grid | The apartments alternate a square picture and a landscape picture in two columns, so the rows never line up the same way twice. | Two-column grid with two item variants. |
| Fly-through | A sticky stage (about five screens of scroll) holds a centred line ("Feel at Home. Beautifully."). Cut-out objects (cushion, vase, lilies, radio) start tiny at a vanishing point inside a thin line drawing of a window and fly out past the viewer, each growing from about 0.1 to over 2 and drifting outward with a few degrees of rotation, one after another. | `position: sticky` child in a 3,280px parent; per object `translate(vw, vh) scale() rotate()` computed from scroll progress, then `scale(0)` once past. |
| Staggered panels | Three panels (dark, terracotta, light) sit side by side; on scroll each one drops a little more than the one before (0, 17, 34px), so the row steps down like stairs. Their paragraphs light up word by word. | Scroll-scrubbed `translateY` per panel with increasing distance. |
| Marquee headings | The reviews heading and the footer wordmark run sideways as an endless strip. | Duplicated text in a translating track. |
| Letter-roll buttons | On hover every letter of a button or link rolls up and is replaced by its copy from below, letter by letter with a stagger. | Each letter doubled in a clipped span pair (`B B o o o o k k`), translated on hover. |
| Custom cursor | The native cursor is hidden (a 1px transparent PNG cursor) and a "Morph Cursor" element follows the pointer and changes shape over things you can click. | Fixed 20px element moved by pointer events. |
| Phone | At 390px the same chapters stack in one column, type scales down, paragraphs keep the line-by-line light-up and the button stays inline. | Framer breakpoints. |

## Type, colour, rhythm

- Ground olive black `#0e1201`, cream ink `#fff0ca`, terracotta `#bc6f45`, a pale sand tone step for cards.
- Two faces: a flared, wedge-serif display (EL PACRE) for the name only, and a neutral grotesk (Lay Grotesk) for everything else, used very large (100 to 115px) for headings and statements.
- Large margins (60px at desktop), headings pushed right and answered by a small chip on the left, long quiet stretches between chapters.
- Buttons are small, square-cornered, cream fill with an arrow.

## What site 3 takes from it, and what it changes

Taken as a kind of effect: Lenis smooth scroll, a full-bleed slow hero picture, a huge wordmark that hands over to the header, header ink that flips with the ground under it, word-lit statement, parallax pictures, a sticky fly-through, stepped panels, an alternating picture grid, a marquee wordmark in the footer, letter-roll buttons and a cursor follower.

Changed: a different business (a sauna and cold plunge house in Hamburg), its own name, words, pictures and palette (soot, linen, ember, Elbe ice). Instead of one fixed field easing between two colours, each chapter has its own solid ground (soot for heat, linen for the timetable, ice for passes, ember for the hosts and footer), so the colour holds without scroll scripting and still reads hot to cold. The fly-through runs through the round itself: a sauna door drawing, eight pictures of stove, stones, bucket, ice and steps flying out, and the three phases 90°, 4° and 21° in turn, instead of furniture. The wordmark sits across the foot of the hero and fades as the small header brand appears, instead of docking letter by letter. The stepped panels carry the three rooms as large temperatures. The word light-up runs on the statement headline only, starting at 0.4 so the dim words still pass contrast. There are no reviews, so no review marquee and no count chips; one pair of caption chips is kept on the full-bleed ferry picture.
