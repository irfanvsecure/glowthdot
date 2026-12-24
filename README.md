# glowthdot

The Glowth website (glowthdot.com): a Laravel app whose pages, blog, images, SEO and settings live in the database, with an MCP server so Claude can manage the whole site (claude.ai custom connector).

## Where things are

| What | Where |
| --- | --- |
| Pages and their sections, blog posts, categories, tags, images, SEO tags, JSON-LD, redirects, settings | the database (`database/migrations/2026_10_28_000001_create_content_tables.php`, `app/Models/`) |
| How a page is rendered | `app/Support/SiteRenderer.php`, templates in `resources/views/site/` |
| Shared head, header, menu, footer | `resources/views/layouts/site.blade.php`, `resources/views/partials/` (their text and links come from settings) |
| Routes | `routes/web.php` (forms, sitemaps, robots.txt, then every page from the database), `routes/ai.php` (MCP) |
| MCP server and tools | `app/Mcp/Servers/SiteServer.php`, `app/Mcp/Tools/` |
| CSS, JS, images, fonts | `public/css/`, `public/js/`, `public/images/`, `public/fonts/` |
| Form and audit leads | `app/Http/Controllers/LeadController.php` (`POST /api/enquiry`, `POST /api/audit`) |
| The content as it was imported | `database/import/` (read once by `php artisan site:import`) |

### How content is built

- **Page:** wrapper markup (`wrapper_open` … `wrapper_close`) around its sections, in order. A section's `content.html` is its exact markup; the design is in those classes and in the page's stylesheets (`assets`).
- **posts_grid section:** shows the latest blog posts where its HTML has `<!--posts-->`.
- **Blog post:** lives at `/{slug}/`; its archive at `/category/{slug}/`, 30 posts a page (an archive page past the last one 301s to page 1).
- **Header menu, footer columns, contact details, top bar:** settings.
- **Hidden page** (`status` hidden): still served, but `noindex`, and links to it go to the free audit. The 27 industry pages are hidden for now.
- **Caching:** rendered pages, sitemaps and settings are cached per content version. Every write through the MCP tools bumps the version, so changes show on the next request.

## Deployment

The first time, on the server:

```
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan site:import          # once: fills the database from database/import/
```

Set the MCP secret in `.env` (at least 32 characters):

```
php -r "echo bin2hex(random_bytes(32));"     # copy the output
MCP_SECRET=<that value>
```

Then clear and rebuild the caches:

```
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Notes:

- **Later deploys:** `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force` and the cache commands. **Do not run `site:import` again.** It refuses once content exists, and `--fresh` would throw away every change made since.
- **Database:** SQLite is in `database/database.sqlite`. It must be writable by the web server, and the folder too (SQLite writes a journal next to it). To use MySQL instead, set `DB_CONNECTION=mysql` and the `DB_*` values before `migrate`.
- **Image uploads:** these need GD with WebP (`php -r "var_dump(function_exists('imagewebp'));"`) and a writable `public/images/`.
- **Static files:** `public/sitemap*.xml` and `public/robots.txt` no longer exist. They are served from the database, so make sure the server has no old copies.
- **Cloudflare:** if Cloudflare (or another proxy) is put in front, the site must trust it (`trustProxies` in `bootstrap/app.php`). Otherwise `/mcp` sees plain HTTP and answers 403.

## Theme (blush and pink)

The site's look is `public/css/theme.css` (colours, Playfair Display and Lato, header, footer, sections, cards, buttons) and `public/js/theme.js` (sticky header, phone menu, sections that fade in). The header and footer come from `resources/views/partials/`, filled from the settings as before.

The page sections in the database are moved to the theme's markup by one command. It changes only the markup and classes: the words, headings, links, images, forms and ids stay as they are.

```
php artisan site:retheme --dry-run                # count what would change, save nothing
php artisan site:retheme                          # every page
php artisan site:retheme --page=home --page=faq   # only these pages
php artisan site:retheme --restore                # put the old markup and stylesheets back
```

- Each converted section keeps a revision (note `retheme`), and the page remembers its old stylesheets (`assets.pre_theme`). `--restore` uses both, so the old design comes back exactly.
- A page already converted is skipped, so running it twice changes nothing.
- Old colours and fonts (violet, lime, Space Grotesk, Inter) are changed to the new pink, Playfair Display and Lato in the sections' inline styles and `<style>` blocks (`app/Support/Retheme/Retint.php`). The page, widget, `location.css` and `service.css` stylesheets are not edited: the command writes recoloured copies to `public/css/pages/gt/` and points the pages at them. `--restore` points the pages back at the originals.
- While a section is rebuilt, `app/Support/Retheme/Fixups.php` also fixes markup from the homepage UI audit (Dec 2026). On every page, comparison tables get `data-label` cells so they stack as cards on phones, and "View More →" links get an `aria-label` naming their card. A select whose first option only repeats its visible label now starts with "Select one". On the home page only: the table header reads "Glowth.", the calculator button links to `/get-a-free-audit/`, the "Botox Dubai" chip stays on the first Paid Ads row only, and section titles written as paragraphs become `h2`, with the blog cards' titles as `h3`. Colours: text and buttons use `#d81b60` (AA with white), and the brighter `#ee2d7a` is kept for glows and the logo dot.
- Links that went nowhere (`href="#"`, round 2 re-test): `Fixups::deadLinks()` points each one at the page it names. The breadcrumb "Industries" goes to `/industries/`, consultation and audit buttons to `/get-a-free-audit/`, "See Our Services" to `/services/`, the legal links to `/privacy-policy-2/` and `/terms-of-service/`, and the day-spas page's link list to the real pages. Each "Read more +" under a service card goes to the blog guide on the same subject (the `READ_MORE` list, keyed by the card's heading). The Google Ads mock-up's sitelinks and the "Cost query" chip become plain `<span>` labels; `google-ads-for-beauty.js` builds the sitelinks as spans too. A dead link the lists do not know is left as it is.
- `Retint` also turns the old WhatsApp green `#1faf55` into `#128c43` (white text, AA) and the light grey `#8a8287` into `#6f686d`. Below 400px the floating WhatsApp button is smaller and sits closer to the corner.
- **Deploy:** after `git pull` and the cache commands, run `php artisan site:retheme` once on the server. It converts the live content where it is: do not copy a local database to the server.
- `--restore` puts back the markup from before the conversion, so edits made to a section after it are lost. Use it only straight after a deploy that went wrong.

## MCP server (claude.ai connector)

The endpoint is `POST /mcp`, over HTTPS only. It needs the secret, either as a header:

```
Authorization: Bearer <MCP_SECRET>
```

or in the address, for clients that cannot send headers:

```
https://glowthdot.com/mcp/<MCP_SECRET>
```

Calls without the right secret get 401. The endpoint has no session, cookies or CSRF. It allows 120 calls a minute per IP. Every call is logged in `storage/logs/mcp-YYYY-MM-DD.log`, and every change goes to the `activity_log` table (the `activity_log` tool) with before and after values.

**Adding it in claude.ai:**

1. Open **Settings → Connectors → Add custom connector**.
2. Name: `Glowthdot.com`.
3. Remote MCP server URL: `https://glowthdot.com/mcp/<MCP_SECRET>`. Leave the OAuth fields empty.
4. Click **Add**, then enable the connector in a chat (the tools menu). Claude sees the 58 tools below.

To change the secret, change `MCP_SECRET`, run `php artisan config:cache`, and update the connector URL.

Safety:

- There are no tools for SQL, shell commands, files or `.env`.
- HTML sent to the tools is cleaned (`app/Services/HtmlSanitizer.php`): scripts other than JSON-LD, `<style>`, event handlers, `javascript:` links and iframes other than YouTube, Vimeo and Google Maps are removed. Every other byte stays as sent.
- **Slugs:** a slug must be valid and free across pages and posts. A new slug on a published page, post or category adds a 301 from the old address.
- **Deletes:** everything goes to the trash first (`list_trash`, `restore_item`). `purge_item` needs `confirm: true`, and `delete_image` refuses an image that is in use unless `force: true`.
- **Revisions:** every section change keeps one (`list_section_revisions`, `restore_section_revision`).

## Tools

**Pages & sections**

| Tool | What it does |
|---|---|
| `list_pages` | List the site's pages: id, slug, address, title, status, template and number of sections. *(read only)* |
| `get_page` | One page with its settings, SEO tags and a list of its sections (key, type, visible, a text preview). *(read only)* |
| `create_page` | Create a page at /{slug}/. It takes the look (body classes, stylesheets, wrapper markup) of an existing page given in "like" (default about-us) and starts with the sections you give, or none. |
| `update_page` | Change a page's title, slug, status (published, draft, hidden) or template. |
| `delete_page` | Move a page to the trash (restore_item brings it back). |
| `get_page_sections` | The sections of a page in order, with their full HTML. *(read only)* |
| `add_page_section` | Add a section to a page: after the section given in "after" (a key), or at the end. |
| `update_page_section` | Change a section: give find + replace for a small text or link change (the text must occur exactly once unless replace_all), or html for the whole section. |
| `delete_page_section` | Move a section to the trash (restore_item with type "section" brings it back). |
| `reorder_page_sections` | Put a page's sections in a new order: the list of all their keys, in the order you want. |
| `toggle_section_visibility` | Show or hide a section without deleting it. |
| `list_section_revisions` | Earlier versions of a section (one is kept on every change), newest first. *(read only)* |
| `restore_section_revision` | Put a section back to an earlier version (list_section_revisions). |
| `search_content` | Find text across all page sections, blog posts and SEO titles/descriptions. *(read only)* |
| `replace_text` | Find and replace text everywhere (page sections, blog post content, excerpts and SEO texts). |

**Blog**

| Tool | What it does |
|---|---|
| `list_blogs` | List blog posts, newest first: id, slug, title, status (draft, published, scheduled), dates, categories. *(read only)* |
| `get_blog` | One blog post with its full content (HTML), excerpt, featured image, categories, tags and SEO tags. *(read only)* |
| `create_blog` | Write a new blog post at /{slug}/. Content is HTML (headings h2/h3, paragraphs, lists, figures, tables). |
| `update_blog` | Change a blog post: title, slug, content (full HTML, or find + replace), excerpt, featured image, author, categories, tags. |
| `delete_blog` | Move a blog post to the trash (restore_item with type "post" brings it back). |
| `publish_blog` | Publish a blog post now (or keep its date if it already has one in the past). |
| `unpublish_blog` | Take a blog post off the site: it becomes a draft. |
| `schedule_blog` | Publish a blog post at a later date and time (ISO 8601, e.g. |
| `list_categories` | Blog categories with their number of published posts and archive address. *(read only)* |
| `create_category` | Add a blog category, with an archive at /category/{slug}/. |
| `update_category` | Rename a category, change its slug (adds a 301 from the old archive) or its description. |
| `delete_category` | Move a category to the trash. Its posts stay; they just leave this category. |
| `list_tags` | Blog tags with their number of posts. *(read only)* |
| `create_tag` | Add a blog tag. |
| `set_blog_taxonomies` | Set a post's categories and/or tags (slugs). The lists replace what the post had. |
| `list_stale_posts` | Published posts whose content has not changed for a number of days (default 180), oldest first: candidates for a refresh. *(read only)* |

**Images**

| Tool | What it does |
|---|---|
| `list_images` | The image library: path, size, alt text, resized copies and where each image is used (pages, posts, SEO, settings, stylesheets). *(read only)* |
| `upload_image` | Add an image from a public URL or base64 data. The file is kept as sent, and a WebP copy (at most 2560 px wide) plus 300/768/1024/1536 px copies for srcset are made. |
| `update_image` | Change an image's alt text or title, or rename its files (every page, post and SEO tag that uses it is updated). |
| `replace_image` | Swap an image for another everywhere it is used (page sections, posts, featured images, SEO images, settings). |
| `delete_image` | Move an image to the trash. Refused while the image is used somewhere, unless force: true. |

**SEO**

| Tool | What it does |
|---|---|
| `get_seo` | The SEO tags of a page, blog post or category: title, meta description, canonical, robots, Open Graph and Twitter tags. *(read only)* |
| `update_seo` | Change SEO tags of a page, blog post or category. Send only the fields to change; an empty string clears one. |
| `audit_seo` | Check the live site, or one address, for SEO problems: missing or duplicate titles and descriptions, lengths, no H1 or several, images without alt text, thin content (under 300 words), missing canonical or og:image, noindex pages in the sitemap. *(read only)* |
| `get_schema` | The JSON-LD blocks of a page, blog post or category (id, type, JSON). *(read only)* |
| `update_schema` | Add, replace or remove JSON-LD on a page, blog post or category: give json (an object with @context and @type) to add a block, block_id + json to replace one, or block_id + remove: true. |
| `generate_schema` | Build valid JSON-LD from the site's own data: Organization or LocalBusiness (settings), Service (a page), FAQPage (the page's question/answer blocks, or the faq list you give), BreadcrumbList (the address), Article (a blog post). |
| `get_internal_links` | Links between the site's own pages: for one address, the pages it links to (outbound) and the pages that link to it (inbound); for the whole site, each page's counts and the pages nothing links to. *(read only)* |
| `check_broken_links` | Find links that lead nowhere: every internal link on the live site is checked, and with include_external also links to other sites (HTTP status, up to 150 of them). *(read only)* |
| `list_redirects` | Old addresses that send visitors on: from, to, 301 or 302, and how often each was used. *(read only)* |
| `save_redirect` | Send an old address to a new one (301 permanent by default, or 302 temporary). |
| `delete_redirect` | Stop redirecting an old address (by id or from address). |
| `validate_sitemap_robots` | Check the sitemaps and robots.txt: every listed address loads and is indexable, published pages and posts are all listed, hidden and draft ones are not, and robots.txt points at the sitemap. *(read only)* |
| `update_robots` | Replace the contents of /robots.txt. Keep a "Sitemap: https://glowthdot.com/sitemap_index.xml" line. |

**Site settings**

| Tool | What it does |
|---|---|
| `get_settings` | The site-wide settings: contact details (phone, WhatsApp, email, address), social links, header top bar and button, header menu, footer tagline, link columns and copyright, robots defaults. *(read only)* |
| `update_settings` | Change one or more site settings: {"settings": {"phone": "+971...", "header_cta": {"label": "...", "url": "/..."}}}. |

**Safety & ops**

| Tool | What it does |
|---|---|
| `list_trash` | Everything deleted and not yet purged: pages, sections, posts, categories, tags, images, redirects and schema blocks, newest first. *(read only)* |
| `restore_item` | Bring something back from the trash (list_trash gives type and id). |
| `purge_item` | Delete something in the trash for good (cannot be undone; an image's files are removed too). |
| `activity_log` | What was changed, by whom and when, with the values before and after. *(read only)* |
| `clear_cache` | Clear the site's caches: rendered pages and sitemaps, compiled views, the combined stylesheets, config and routes (rebuilt straight away), and Cloudflare when it is set up. |
| `audit_performance` | Page weight of one address or the whole site: HTML, stylesheet, script and image bytes, the heaviest images, images without loading="lazy" below the first screen, and images with no width/height. *(read only)* |
| `get_site_info` | An overview: counts of pages, sections, posts, categories, tags, images, redirects; the latest changes; versions of PHP, Laravel and this MCP server. *(read only)* |

## Checks

```
php artisan test
```

The tests cover:

- the pages and their content
- forms and leads
- page speed
- redirects
- every MCP tool: auth, validation, create/update/delete/restore
- the HTML sanitizer

`docs/phase1-diff-report.md` compares every page before and after the move to the database. `scripts/visual/compare-all.ps1` takes full-page screenshots of two running copies of the site and reports the pixels that changed.

### One-off content fixes (Dec 2026)

`app/Support/SiteFixes.php`, run by the migration `2026_12_19_000001_privacy_page_address_and_header_menu`, moves the privacy page from `/privacy-policy-2/` to `/privacy-policy/` (301 from the old address; links in sections, posts, settings, canonical, og:url and the page's JSON-LD updated) and takes Terms of Service out of the header menu (it stays in the footer). It checks first, so it is safe to run on any copy of the site; `php artisan migrate` applies it on the server.

The home page's section order follows the SEO review (`SiteFixes::HOME_ORDER`, migration `2026_12_21_000001_home_sections_in_seo_order`): services first, then how and why, then industries and cities, then guides, FAQ and the audit form.
On the home page, "Why Beauty Salons Choose Glowth" opens the free-audit section (`Fixups::auditIntro`), and the "Who we serve" section is hidden for now (`SiteFixes::HOME_HIDDEN`, migration `2026_12_21_000002_hide_home_who_we_serve`; MCP `toggle_section_visibility` shows it again).
Home headings and layout (`Fixups::homeHeadings`, `Fixups::homeLayout`): one H2 per section (the services intro no longer repeats the cities line), the "Why niche wins" card titles are h3, and sections get a class of their own (`gt-sec--cities`, `--steps`, `--industries`, `--posts`, `--niche`, `--ads`) for their layout in theme.css. City cards link to the city's page when one is published (`Fixups::CITY_PAGES`); re-run `site:retheme --restore --page=home` then `site:retheme --page=home` after adding a city page.
Home interactions (second part of `public/js/theme.js`, styles at the end of `public/css/theme.css`): services as a moving slider of open, coloured cards (paused on hover, focus or with its Pause button; scrolls by hand with reduced motion) (`gt-sec--services`), a chapter rail over SEO / Paid Ads / AI Booking (`gt-sec--chapter`), a scroll-filled line through the five steps, counting numbers in "Why niche wins", a pointer light on industry, city and guide cards, the Glowth column lit in the comparison table and magnetic buttons in the closing call to action. Everything works without the script; reduced motion keeps the layout and drops the movement.
Round 2 of the home looks: SEO / Paid Ads / AI Booking stack like cards on wide screens (`.gt-chstack`, made by theme.js), "Why niche wins" numbers on a dark tile board, industry cards that turn dark with a turning arrow, the guides as one featured card beside two side-by-side cards, and the FAQ (`gt-sec--faq`) with its heading on the left and numbered questions on the right.

### Home, round 3 looks (theme.js + theme.css, no content change)
- **Find your fix**: an index-card file. The five problems are coloured folder tabs; their answers are stacked cards, the chosen one rises to the front (Web Animations, aria-selected still drives it; inactive cards are `inert`). Phones: the tab row scrolls sideways and centres the chosen tab.
- **How it works**: on wide screens the section pins and the five steps travel sideways with a progress line and big outlined numbers (aria-hidden); elsewhere a numbered column with a vertical line.
- **Industries**: expanding photo panels. Five panels in a row; the open one (hover, focus, first by default) widens and shows title, line and arrow, the closed ones show the number and the name standing up. Up to 900px: photo cards that swipe sideways.
- **Why niche wins**: the numbers roll in like an odometer; screen readers get the plain text.
- **Closing CTA**: large outlined words drift behind it (stops with reduced motion).
- SEO / Paid Ads / AI stack: the sticky offset is now a CSS variable (`--stick`), so phones no longer shift those sections up over Find your fix.
- **SEO / Paid Ads / AI Booking** (wide screens, motion allowed): one showcase. The texts scroll on the left beside a progress rail; on the right a sticky stage with a 01/02/03 switcher shows the matching picture (search result, ad numbers, chat). The old sticky card stack and the bottom chapter rail are no longer used there; phones keep the three sections (and the rail) as before.
- The showcase also runs on tablets and phones (decided once at load): a sticky 01/02/03 switcher, the progress rail, and each service with its own framed picture under its heading.
- Odometer digits are sized by a hidden copy of the digit, so numbers never open up while web fonts load.
- **Revenue calculator**: one card, light controls (each slider in its own card with a big value and min/max marks) and a dark result panel with a "Now vs With Glowth" pair of bars worked out from the same sliders, plus two stat tiles. home.js still does the maths; theme.js only adds the bars, marks and slider fill (`--fill`).
- Home hero (theme.js "Home hero", theme.css "Home hero: arch photo"): the slideshow that sat faded behind the whole hero moves into an arch frame beside the audit card (slide dots, slow zoom), with a turning "Free growth audit" badge, the three notes around the arch, a hand-drawn line under "in the UAE" and the trust line as three facts with hairlines. Phones: the arch on top and the card rising over it. Text, form and links unchanged.
- Home hero background: plain white fading to a soft warm grey (#fcfaf9), one faint rose glow behind the arch, no grid, so the photo, card and pink words lead.
- Icons: App\Support\Emoji now turns emoji used as interface icons (top bar gift, ticks, padlocks, pins, calendars, audit choices, guide boxes, hero notes...) into one family of inline line icons (site.css .emoji--ic). Emoji inside chat/social mock-ups (faces, hearts, flag) stay emoji.
- Home comparison: the table becomes two cards face to face (Typical Agency, VS badge, Glowth.), the same point lit on both under the pointer; phones get a Glowth/Typical switch. The table stays in the page, hidden (theme.js .gt-vs).
- Page cache: a cached page whose /css/bundle file is gone (clear_cache, the test suite's clear_cache test, a deploy) is rendered again, which rewrites the bundle, instead of being served unstyled (SiteRenderer::bundleExists).
- Home cities: one light grid of eight equal white cards (pin, name, areas; Dubai/Abu Dhabi/Sharjah add their "Salon marketing in…" link with a round arrow) on a warm cream ground instead of the dark one (theme.js .gt-cidx).

- Inner pages (Dec 2026): theme.js gives the inner pages' shared sections the home page's look by class only, no content change. A section with an accordion and a heading gets `gt-faq2` (heading left and sticky, numbered questions right); a dark band with buttons and nothing else gets `gt-sec--cta` (drifting words, leaning buttons); a grid of four or more icon cards gets `gt-sec--feat` (numbered cards that turn dark under the pointer). Hero figures under the buttons sit in one row with hairlines. Every three-column "Glowth vs. …" comparison, as a `<table>` or as rows of `1.4fr 1fr 1fr` grid divs, becomes the home page's VS cards; the original stays in the page, hidden.
- Header and page tops (Dec 2026): the desktop menu sits in one soft pill, the current section dark; the header button has a round arrow. The breadcrumb strip is moved by theme.js into the top of the page's hero (chevrons, home icon, current page in pink). The Google Maps 3-pack mock becomes a Maps panel (search bar, small street map with pins, results; text left of it on wide screens). The related specialities / cities links sit in one white card with two groups.
- Service and city landing pages (.lp, Dec 2026): theme.css gives them the home page's look. The gold accent is the soft pink; main buttons are pink pills; the section menu marks the current part in dark; the demo band is dark with pink glows; plain cards are numbered and turn dark under the pointer; step badges are dark; case-study figures sit in a row with hairlines; FAQ questions are numbered and left-aligned; widgets kept from the old pages use the site's fonts. Their "Glowth vs. …" tables become the VS cards too (theme.js).
- Landing pages, round 2 (Dec 2026), one layout per section type: stat cards sit in one white panel with hairlines; step cards (process, month by month) hang from one timeline line (a vertical line on phones); plain cards carry a small number pill above the title; the dark goal / case-study band puts the statement left with a large quote mark and the figures stacked right; "before → after" dark bars become metric tiles and the "live" list a dashboard panel (theme.js, same words, the old bars kept hidden); feature rows lose their outer box, the visual sits on a blush panel and rows alternate sides; a "reviews" row that is really a plan (Week 1 …) shows as steps without stars or letter avatars.
- Service pages, round 3 (Dec 2026): each section uses a home page pattern. White hero with the widget floating on it and the figures in a hairline row; blush soft sections; icon cards in the services slider's tile colours; steps as the "how it works" cards with large outline numbers (dark under the pointer); feature rows as the dark showcase (rail with dot, plum frame with a large outline number, widget on a white card); dark bands in the showcase plum; before → after as a split (metric tiles left, plum live panel right). City pages keep their dark hero.

### Service pages, round 4 (Dec 2026)
Round 3 (the home-page plum/colour-tile look on service pages) is removed from `public/css/theme.css` and replaced by a
system of its own, scoped to `.gt-themed .lp.lp--service` (city pages are unchanged):
- Section heads left-aligned, the intro beside them; white and blush sections only; one pink accent band; the final form is the one dark block.
- Four stat cards: a bento (large dark card, two white, one pink). Icon cards: tinted head, gradient icon tile, outline number, list as chips.
- Fewer boxes (round 4c, `theme.js`): step / month cards become numbered rows beside a sticky heading (`.gt-rows`); five or more
  question cards become an accordion beside the heading (`.gt-qa`, answers stay in the page); icon cards with lists become one
  tabbed dark panel (`.gt-ptabs`); the "Map results" widget becomes the industry pages' Maps card (`.gt-maps--lp`).
- Feature rows: one card each; two or more become tabs (`theme.js`, `.gt-ftabs`). Goal / case-study band: a light card.
- Growth chart widget: pink curve, chart card beside 2×2 figure tiles (`.gt-gc`, marked by `theme.js`). Two-card plans: `.gt-plans`.
- Growth chart (round 2): one dark dashboard panel (`.gt-gc`), months as HTML labels, end dot placed by JS, tiles strip below.
- Stat explorer (`.gt-sx`): 3–5 stat cards become a figure list plus a stage that autoplays every 6s until the visitor picks one.
- When the stat section has a heading (the service "about" section), it takes the home hero's layout (`.gt-sx--hx`): heading, intro and figures as a stats row on the left; the selected figure in a white card on an arched frame on the right. All four figures share one grid cell so the card never changes height.
- Service pages share one selling order (`SiteFixes::SERVICE_ORDER`, migration `2026_12_23_000001`): problem, interactive tool, band, what's included, how it works, owner questions, process and timeline, comparison, before → after, case study, reviews, FAQ, and the form last. The "On this page" links follow, and light sections alternate white and blush again (`lp-section--soft` is rewritten in the markup). Run on the server with `php artisan migrate`.
- Copy slips on the service pages are fixed by `SiteFixes::SERVICE_COPY` (migration `2026_12_24_000001`, a section revision is kept before each change): ecommerce/Meta before → after intros, buttons and form titles that named another service, wrong kickers, stray commas.
- Home hero slider (theme.js `.gh-sl`): slide 1 is the hero's own words (the only H1); slides 2–4 are built from the home service stories (kicker, title, opening sentences, their button, "View More" to the service page). The arch photo changes with the slide; it plays every 6.5s, pauses on hover/focus, stops when the visitor uses the arrows, numbers or a swipe, and does not play under reduced motion.
- Hero photo mode (`.gh-bgmode`, owner's choice Dec 2026): the four hero photos leave the arch and fill the whole hero behind a white fade from the left (from the top on phones), one photo per slide with a slow zoom. The arch is hidden; on phones the floating notes are hidden and the card follows the trust facts.
- Service steps (process, month by month) now use the home "How it works" layout (`.gt-svs`, replaces the numbered rows): centred heading, big outline numbers on cards; from 1101px the section pins and the cards travel sideways with the scroll, a line fills along the top and each reached card turns dark; narrower screens get a column with the line down the side.
- Service "first 30 days" plan (a reviews block whose captions are Week 1 / Weeks 2–3 / Week 4) shows as three clean cards (`.gt-wkc`): the week large in pink, the work as a title, the words under a hairline, a small bar for where in the month it falls; the middle card is dark, small arrows link the cards. Stars and letter avatars are removed. (A calendar-strip version was tried and dropped.)
- Service month-by-month / week-by-week steps (badges like "MONTH 1", "WEEK 1–2") are a results timeline (`.gt-tl`), numbered steps stay in the "How it works" layout: one line across the top with each period as a pill on it, the result first (large pink, with an up-arrow), then the title and words; dashed hairlines between periods, no cards. The line fills and the pills turn pink on scroll. Tablets 2×2, phones one line down the side.
