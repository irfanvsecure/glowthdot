/**
 * Glowth theme behaviour (styles: public/css/theme.css): the sticky header's shadow, the phone
 * menu and its sub-menus, and sections easing in as they scroll into view.
 */
(function () {
  'use strict';

  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var $all = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  // ----- Header -----
  var header = document.querySelector('.gt-header');
  var nav = document.getElementById('gt-nav');
  var burger = document.querySelector('.gt-burger');

  if (header) {
    var stuck = function () { header.classList.toggle('is-stuck', window.pageYOffset > 8); };
    stuck();
    window.addEventListener('scroll', stuck, { passive: true });
  }

  function setMenu(open) {
    if (!nav || !burger) return;
    // The menu opens right under the header, wherever the header sits
    if (open && header) document.documentElement.style.setProperty('--gt-nav-top', Math.max(0, header.getBoundingClientRect().bottom) + 'px');
    nav.classList.toggle('is-open', open);
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    burger.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    document.body.classList.toggle('gt-nav-open', open);
  }
  if (burger) {
    burger.addEventListener('click', function () { setMenu(!nav.classList.contains('is-open')); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && nav.classList.contains('is-open')) { setMenu(false); burger.focus(); }
    });
    window.addEventListener('resize', function () { if (window.innerWidth > 1080) setMenu(false); });
  }

  $all('.gt-menu__toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var li = btn.closest('.gt-menu__item');
      var open = !li.classList.contains('is-open');
      $all('.gt-menu__item.is-open').forEach(function (o) {
        if (o !== li) { o.classList.remove('is-open'); o.querySelector('.gt-menu__toggle').setAttribute('aria-expanded', 'false'); }
      });
      li.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });
  document.addEventListener('click', function (e) {
    if (!e.target.closest('.gt-menu__item--parent')) {
      $all('.gt-menu__item.is-open').forEach(function (o) {
        o.classList.remove('is-open');
        o.querySelector('.gt-menu__toggle').setAttribute('aria-expanded', 'false');
      });
    }
  });

  // ----- Sections ease in -----
  if (reduce || !('IntersectionObserver' in window) || !document.body.classList.contains('gt-themed')) return;
  var items = [];
  $all('.gt-sec:not(.gt-sec--hero) .gt-wrap').forEach(function (wrap) {
    $all(':scope > :is(.gt-kicker, .gt-h2, .gt-text, .gt-sublabel)', wrap).forEach(function (el) { items.push([el, 0]); });
    $all('.gt-grid > .gt-cell', wrap).forEach(function (el) {
      var i = Array.prototype.indexOf.call(el.parentNode.children, el);
      items.push([el, Math.min(i, 5) * 0.08]);
    });
  });
  if (!items.length) return;
  // The hidden start state exists only while this script runs (.gt-js): without it everything shows
  document.documentElement.classList.add('gt-js');
  var waiting = [];
  function show(el) {
    el.classList.add('is-in');
    io.unobserve(el);
    var i = waiting.indexOf(el);
    if (i > -1) waiting.splice(i, 1);
  }
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) { if (e.isIntersecting) show(e.target); });
  }, { threshold: 0.1 });
  // All positions are read first, then the classes are written: reading after each write made the browser
  // lay the page out again for every block
  var vh = window.innerHeight;
  var below = items.map(function (it) { return it[0].getBoundingClientRect().top >= vh; });
  items.forEach(function (it, i) {
    var el = it[0];
    // Already on screen: no animation, nothing hidden
    if (!below[i]) return;
    el.classList.add('gt-reveal');
    if (it[1]) el.style.setProperty('--gt-d', it[1] + 's');
    waiting.push(el);
    io.observe(el);
  });
  // A fast scroll or a jump to an anchor can pass a block before the observer sees it: every block
  // above the furthest point the screen has reached is shown, so no section stays blank
  var reached = 0, queued = false;
  window.addEventListener('scroll', function () {
    reached = Math.max(reached, window.pageYOffset + window.innerHeight);
    if (queued || !waiting.length) return;
    queued = true;
    setTimeout(function () {
      queued = false;
      waiting.slice().forEach(function (el) {
        if (el.getBoundingClientRect().top + window.pageYOffset < reached) show(el);
      });
    }, 100);
  }, { passive: true });
})();

/**
 * Home sections (classes from App\Support\Retheme\Fixups::homeLayout). Each one works without this script;
 * the script adds the interaction, and with reduced motion only the parts that are not movement.
 *  - Services: the nine cards, all open, move in a loop (paused on hover, on focus or with the button).
 *  - SEO / Paid Ads / AI Booking: they stack like cards as you scroll; a chapter rail shows which one you are reading.
 *  - How it works: a line fills as the section scrolls through and lights each step it reaches.
 *  - Why niche wins: the numbers count up once.
 *  - Industries, cities, guides: a soft light follows the pointer over the cards.
 *  - Closing call to action: the buttons lean towards the pointer.
 */
(function () {
  'use strict';
  if (!document.body || !document.body.classList.contains('gt-themed')) return;
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var $all = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };

  // ----- Breadcrumb: the trail moves into the top of the page's hero (no white strip between the header and the
  // hero); its slashes become small chevrons and the last item is marked as the current page. -----
  $all('#content .gt-sec').forEach(function (sec) {
    var txt = sec.querySelector(':scope > .gt-wrap > .gt-text:only-child');
    var p = txt && txt.querySelector('p');
    if (!p || sec.children.length !== 1 || !p.querySelector('a[href="/"]') || p.textContent.indexOf(' / ') < 0) return;
    var nav = document.createElement('nav');
    nav.className = 'gt-crumb';
    nav.setAttribute('aria-label', 'Breadcrumb');
    var parts = [];
    [].slice.call(p.childNodes).forEach(function (n) {
      if (n.nodeType === 3) {
        n.textContent.split('/').forEach(function (bit, i) {
          if (i > 0) parts.push(null);
          if (bit.trim()) parts.push(document.createTextNode(bit.trim()));
        });
      } else parts.push(n);
    });
    parts.forEach(function (n, i) {
      if (n === null) {
        var sep = document.createElement('span');
        sep.className = 'gt-crumb__sep';
        sep.setAttribute('aria-hidden', 'true');
        nav.appendChild(sep);
      } else if (n.nodeType === 3) {
        var cur = document.createElement('span');
        cur.className = 'gt-crumb__cur';
        if (i === parts.length - 1) cur.setAttribute('aria-current', 'page');
        cur.textContent = n.textContent;
        nav.appendChild(cur);
      } else {
        n.removeAttribute('style');
        nav.appendChild(n);
      }
    });
    var next = sec.nextElementSibling;
    var host = next && next.matches('.gt-sec--hero') && next.querySelector(':scope > .gt-wrap');
    if (host) {
      host.insertBefore(nav, host.firstChild);
      next.classList.add('gt-has-crumb');
      sec.hidden = true;
    } else {
      txt.replaceChild(nav, p);
      sec.classList.add('gt-crumb-sec');
    }
  });

  // ----- Google Maps 3-pack mock: becomes a Maps panel (search bar, a small street map with the three pins,
  // the results under it). Same words. -----
  $all('#content .gt-sec').forEach(function (sec) {
    var box = [].filter.call(sec.querySelectorAll('.gt-text'), function (t) {
      var f = t.firstElementChild;
      return f && f.tagName === 'DIV' && /Map results/.test(f.textContent);
    })[0];
    if (!box || box.classList.contains('gt-maps')) return;
    box.classList.add('gt-maps');
    var map = document.createElement('div');
    map.className = 'gt-maps__map';
    map.setAttribute('aria-hidden', 'true');
    map.innerHTML = '<i class="gt-maps__pin gt-maps__pin--1"></i><i class="gt-maps__pin gt-maps__pin--2">B</i><i class="gt-maps__pin gt-maps__pin--3">C</i>';
    box.insertBefore(map, box.children[1] || null);
    sec.classList.add('gt-maps-on');
  });

  // ----- Landing pages: a "reviews" row that is really a plan (Week 1, Weeks 2–3 …) is shown as steps:
  // no stars, no letter avatar; the week leads each card. -----
  $all('.lp .lp-section--reviews').forEach(function (sec) {
    var caps = $all('.lp-review figcaption b', sec);
    if (caps.length && caps.every(function (b) { return /^(week|weeks|day|days|month|months)\b/i.test(b.textContent.trim()); })) {
      sec.classList.add('gt-rv-steps');
    }
  });

  // ----- Service pages: that plan (Week 1, Weeks 2–3, Week 4) as clean cards: the week large, the work as a title,
  // the words under a hairline, and a small bar showing where in the month it falls; small arrows between the cards.
  // Same words; the stars and letter avatars (left over from the reviews block) go. -----
  $all('.lp--service .gt-rv-steps .lp-reviews').forEach(function (box) {
    var figs = $all(':scope > .lp-review', box);
    var spans = figs.map(function (f) {
      var b = f.querySelector('figcaption b');
      var m = b && b.textContent.trim().match(/^(weeks?|days?|months?)\s+(\d+)(?:\s*[\u2013\u2014-]\s*(\d+))?$/i);
      return m ? { from: +m[2], to: +(m[3] || m[2]), b: b } : null;
    });
    if (spans.length < 2 || spans.some(function (x) { return !x; })) return;
    var first = spans[0].from, total = 0;
    spans.forEach(function (x) { total = Math.max(total, x.to - first + 1); });
    var sec = box.closest('.lp-section');
    sec.classList.remove('gt-rv-steps');
    sec.classList.add('gt-wkc-sec');
    box.classList.add('gt-wkc');
    figs.forEach(function (f, i) {
      var x = spans[i];
      f.classList.add('gt-wkc__card');
      if (figs.length === 3 && i === 1) f.classList.add('gt-wkc__card--hi');
      var stars = f.querySelector('.lp-review__stars');
      if (stars) stars.parentNode.removeChild(stars);
      var top = document.createElement('div');
      top.className = 'gt-wkc__top';
      top.appendChild(x.b);
      var n = document.createElement('span');
      n.className = 'gt-wkc__n';
      n.setAttribute('aria-hidden', 'true');
      n.textContent = pad(i + 1);
      top.appendChild(n);
      f.insertBefore(top, f.firstChild);
      var small = f.querySelector('figcaption small'), cap = f.querySelector('figcaption');
      if (small && cap) {
        var t = document.createElement('p');
        t.className = 'gt-wkc__t';
        t.textContent = small.textContent;
        f.insertBefore(t, top.nextSibling);
        cap.parentNode.removeChild(cap);
      }
      var bar = document.createElement('div');
      bar.className = 'gt-wkc__span';
      bar.setAttribute('aria-hidden', 'true');
      bar.innerHTML = '<i></i>';
      bar.firstChild.style.left = ((x.from - first) / total * 100) + '%';
      bar.firstChild.style.width = ((x.to - x.from + 1) / total * 100) + '%';
      f.appendChild(bar);
    });
  });

  // ----- Landing pages, "before → after" widgets: the dark full-width bars (label + value) become one row of
  // metric tiles; the "live" list under them becomes a clean dashboard panel. Same words. -----
  $all('.lp .lp-section--embed .lp-raw').forEach(function (raw) {
    if (raw.querySelector('.gt-mx')) return;
    var bars = [];
    $all('.w-heading + .w-heading', raw).forEach(function (second) {
      var val = second.querySelector('.x-heading-title > span[style*="ff8fb8" i]');
      var row = second.parentElement, bar = row && row.parentElement;
      if (!val || !bar || !bar.querySelector('.irow') || bars.some(function (b) { return b.bar === bar; })) return;
      bars.push({ bar: bar, label: second.previousElementSibling.textContent.trim(), value: val.textContent.trim() });
    });
    if (bars.length >= 2) {
      var grid = document.createElement('div');
      grid.className = 'gt-mx';
      grid.style.setProperty('--n', Math.min(bars.length, 4));
      bars.forEach(function (b, i) {
        var t = document.createElement('div');
        t.className = 'gt-mx__tile';
        t.innerHTML = '<span class="gt-mx__n">' + pad(i + 1) + '</span><b></b><small></small>';
        t.querySelector('b').textContent = b.value;
        t.querySelector('small').textContent = b.label;
        grid.appendChild(t);
      });
      bars[0].bar.parentNode.insertBefore(grid, bars[0].bar);
      bars.forEach(function (b) { b.bar.hidden = true; b.bar.classList.add('gt-mx__src'); });
    }
    $all('.c-con', raw).forEach(function (box) {
      var rows = $all(':scope > .c-con', box).filter(function (r) { return r.querySelectorAll(':scope > .w-heading').length === 2; });
      if (rows.length >= 3 && box.querySelector(':scope > .w-heading') && !box.closest('.gt-live')) {
        box.classList.add('gt-live');
        rows.forEach(function (r) { r.classList.add('gt-live__row'); });
      }
    });
  });

  // ----- Service pages: step badges that are only a number ("1", "2" …) hide behind the big counter; a row of just
  // two step cards with a widget inside is a pair of plans; two or more feature rows become tabs (one panel at a time,
  // same words, every panel stays in the page). -----
  $all('.lp--service .lp-card--step .lp-card__badge').forEach(function (b) {
    if (/^\d+$/.test(b.textContent.trim())) b.classList.add('gt-badge-num');
  });
  $all('.lp--service .lp-cards').forEach(function (cards) {
    var steps = $all(':scope > .lp-card--step', cards);
    var all = $all(':scope > .lp-card', cards);
    if (all.length === 2 && steps.length && all.some(function (c) { return c.querySelector('.lp-checks'); })) cards.classList.add('gt-plans');
  });
  // Growth chart widget: brand-pink curve, no empty band under the month labels; the chart card and its figure
  // tiles are marked so theme.css can lay them out side by side.
  $all('.lp--service .lp-raw .chart-container').forEach(function (cc) {
    var svg = cc.querySelector('svg');
    if (svg) {
      $all('stop', svg).forEach(function (st) {
        var c = (st.getAttribute('stop-color') || '').toLowerCase();
        if (c === '#6d3cff') st.setAttribute('stop-color', '#ff8fb8');
        else if (c === '#8b5cf6') st.setAttribute('stop-color', '#ee2d7a');
      });
      if (svg.getAttribute('viewBox') === '0 0 800 420' && !cc.querySelector('.gt-gc__months')) {
        // The chart stretches to the panel's width: the month labels and the end dot move out of the SVG so
        // they never stretch with it.
        svg.setAttribute('viewBox', '40 20 720 262');
        svg.setAttribute('preserveAspectRatio', 'none');
        var labels = svg.querySelector('.labels');
        var months = document.createElement('div');
        months.className = 'gt-gc__months';
        if (labels) {
          $all('text', labels).forEach(function (t) {
            var sp = document.createElement('span');
            sp.textContent = t.textContent;
            months.appendChild(sp);
          });
          labels.style.display = 'none';
        }
        var paths = svg.querySelectorAll('path[stroke]'), line = paths[paths.length - 1];
        if (line && line.getTotalLength) {
          var end = line.getPointAtLength(line.getTotalLength());
          var dot = document.createElement('i');
          dot.className = 'gt-gc__dot';
          dot.setAttribute('aria-hidden', 'true');
          dot.style.left = ((end.x - 40) / 720 * 100) + '%';
          dot.style.top = ((end.y - 20) / 262 * 100) + '%';
          var plot = document.createElement('div');
          plot.className = 'gt-gc__plot';
          svg.parentNode.insertBefore(plot, svg);
          plot.appendChild(svg);
          plot.appendChild(dot);
        }
        cc.appendChild(months);
      }
    }
    var card = cc.closest('.c-con'), root = card && card.parentElement, tiles = card && card.nextElementSibling;
    if (!root || !root.classList.contains('c-con') || !tiles || $all('.w-icon-box', tiles).length < 3) return;
    root.classList.add('gt-gc');
    card.classList.add('gt-gc__chart');
    tiles.classList.add('gt-gc__tiles');
    $all('.w-icon-box', tiles).forEach(function (b, i) { b.classList.add('gt-gc__tile'); if (!i) b.classList.add('gt-gc__tile--lead'); });
  });
  // ----- Service pages, fewer boxes: steps and month-by-month cards become numbered rows beside the heading;
  // five or more question cards become an accordion beside the heading (answers stay in the page); a set of
  // icon cards with lists becomes one tabbed panel; the "Map results" widget becomes the Maps card used on the
  // industry pages. Same words everywhere. -----
  $all('.lp--service .lp-cards').forEach(function (cards) {
    var sec = cards.closest('.lp-section');
    if (!sec || cards.classList.contains('gt-plans')) return;
    var kids = $all(':scope > .lp-card', cards);
    if (kids.length && kids.every(function (c) { return c.classList.contains('lp-card--step'); })) {
      // numbered steps → the home "How it works" layout; steps that are periods (Month 1, Weeks 3–4 …) → a results timeline
      var numbered = kids.every(function (c) { var b = c.querySelector('.lp-card__badge'); return !b || /^\s*\d+\s*$/.test(b.textContent); });
      if (numbered) {
        cards.classList.add('gt-svs__grid');
        sec.classList.add('gt-svs');
      } else {
        cards.classList.add('gt-tl');
        sec.classList.add('gt-tl-sec');
        cards.style.setProperty('--n', kids.length);
        kids.forEach(function (c, i) { c.style.setProperty('--i', i); });
        if ('IntersectionObserver' in window && !reduce) {
          var tio = new IntersectionObserver(function (es) {
            es.forEach(function (en) { if (en.isIntersecting) { cards.classList.add('is-in'); tio.disconnect(); } });
          }, { threshold: 0.25 });
          tio.observe(cards);
        } else cards.classList.add('is-in');
      }
    } else if (kids.length >= 5 && !cards.querySelector('.lp-card__stat, .lp-card__icon, .lp-card--step')) {
      cards.classList.add('gt-qa');
      sec.classList.add('gt-split-sec');
      kids.forEach(function (c, i) {
        var h = c.querySelector('h3');
        if (!h) return;
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'gt-qa__q';
        b.setAttribute('aria-expanded', i === 0 ? 'true' : 'false');
        b.innerHTML = '<span class="gt-qa__n">' + pad(i + 1) + '</span>';
        while (h.firstChild) b.appendChild(h.firstChild);
        h.appendChild(b);
        if (i === 0) c.classList.add('is-open');
        b.addEventListener('click', function () {
          var open = !c.classList.contains('is-open');
          c.classList.toggle('is-open', open);
          b.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
      });
    }
  });

  // Stat cards (three to five): a "stat explorer". The figures are listed on the left; the selected one is shown
  // large on a dark stage with its explanation and source. It moves on by itself every few seconds until the
  // visitor picks one. Every card stays in the page.
  $all('.lp--service .lp-cards').forEach(function (cards, si) {
    var kids = $all(':scope > .lp-card', cards);
    if (kids.length < 3 || kids.length > 5 || !kids.every(function (c) { return c.querySelector('.lp-card__stat'); })) return;
    var wrap = document.createElement('div');
    wrap.className = 'gt-sx';
    var list = document.createElement('div');
    list.className = 'gt-sx__list';
    list.setAttribute('role', 'tablist');
    cards.parentNode.insertBefore(wrap, cards);
    wrap.appendChild(list);
    wrap.appendChild(cards);
    cards.classList.add('gt-sx__stage');
    var bar = document.createElement('i');
    bar.className = 'gt-sx__bar';
    bar.setAttribute('aria-hidden', 'true');
    cards.appendChild(bar);
    var cur = 0, timer = null, reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    var btns = kids.map(function (c, i) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'gt-sx__item';
      b.id = 'gt-sx-' + si + '-' + i;
      c.id = c.id || b.id + '-panel';
      b.setAttribute('role', 'tab');
      b.setAttribute('aria-controls', c.id);
      c.setAttribute('role', 'tabpanel');
      c.setAttribute('aria-labelledby', b.id);
      b.innerHTML = '<b></b><span></span>';
      b.querySelector('b').textContent = c.querySelector('.lp-card__stat').textContent.trim();
      var h = c.querySelector('h3');
      b.querySelector('span').textContent = h ? h.textContent.trim() : '';
      list.appendChild(b);
      return b;
    });
    // Hero-style split (the first stat section of a service page): heading, intro and the figures as a
    // small stats row on the left; the selected figure in a white card on an arched frame on the right.
    var head = wrap.parentNode.querySelector(':scope > .lp-head');
    if (head) {
      wrap.classList.add('gt-sx--hx');
      var copy = document.createElement('div');
      copy.className = 'gt-hx__copy';
      copy.appendChild(head);
      copy.appendChild(list);
      var vis = document.createElement('div');
      vis.className = 'gt-hx__visual';
      vis.innerHTML = '<span class="gt-hx__arch" aria-hidden="true"></span>' +
        '<span class="gt-hx__seal" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg></span>';
      wrap.insertBefore(copy, wrap.firstChild);
      wrap.appendChild(vis);
      vis.appendChild(cards);
      kids.forEach(function (c, i) {
        var n = document.createElement('span');
        n.className = 'gt-hx__count';
        n.setAttribute('aria-hidden', 'true');
        n.textContent = pad(i + 1) + ' / ' + pad(kids.length);
        c.insertBefore(n, c.firstChild);
      });
    }
    function show(n, focus) {
      cur = n;
      kids.forEach(function (c, i) {
        c.hidden = i !== n;
        btns[i].setAttribute('aria-selected', i === n ? 'true' : 'false');
        btns[i].tabIndex = i === n ? 0 : -1;
      });
      bar.style.animation = 'none';
      void bar.offsetWidth;
      bar.style.animation = '';
      if (focus) btns[n].focus();
    }
    function stop() { if (timer) { clearInterval(timer); timer = null; } wrap.classList.add('is-paused'); }
    btns.forEach(function (b, i) {
      b.addEventListener('click', function () { stop(); show(i); });
      b.addEventListener('mouseenter', function () { if (matchMedia('(hover: hover)').matches) { stop(); show(i); } });
      b.addEventListener('keydown', function (e) {
        var n = null, L = btns.length;
        if (e.key === 'ArrowDown' || e.key === 'ArrowRight') n = (i + 1) % L;
        else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') n = (i - 1 + L) % L;
        if (n !== null) { e.preventDefault(); stop(); show(n, true); }
      });
    });
    show(0);
    if (reduce || !('IntersectionObserver' in window)) { wrap.classList.add('is-paused'); return; }
    new IntersectionObserver(function (es) {
      es.forEach(function (en) {
        if (en.isIntersecting && !timer && !wrap.classList.contains('is-stopped')) {
          timer = setInterval(function () { show((cur + 1) % kids.length); }, 6000);
          wrap.classList.remove('is-paused');
        } else if (!en.isIntersecting && timer) { clearInterval(timer); timer = null; wrap.classList.add('is-paused'); }
      });
    }, { threshold: 0.4 }).observe(wrap);
    [list, cards].forEach(function (el) {
      el.addEventListener('click', function () { wrap.classList.add('is-stopped'); });
      el.addEventListener('mouseenter', function () { if (matchMedia('(hover: hover)').matches) wrap.classList.add('is-stopped'); });
    });
  });

  // ----- Service steps (process, month by month) in the home page's "How it works" layout: the heading in the
  // middle, then the steps as big-number cards in a row. On wide screens the section pins and the cards travel
  // sideways with the scroll, a line fills along the top and each card turns dark as it is reached; on narrow
  // screens they stack in a column with the same line down the side. -----
  $all('.lp--service .gt-svs').forEach(function (sec) {
    var grid = sec.querySelector('.gt-svs__grid');
    var wrap = sec.querySelector(':scope > .lp-wrap');
    if (!grid || !wrap) return;
    var steps = $all(':scope > .lp-card', grid);
    steps.forEach(function (s, i) {
      var n = document.createElement('span');
      n.className = 'gt-svs__n';
      n.setAttribute('aria-hidden', 'true');
      n.textContent = pad(i + 1);
      s.insertBefore(n, s.firstChild);
    });
    var view = document.createElement('div');
    view.className = 'gt-svs__view';
    grid.parentNode.insertBefore(view, grid);
    view.appendChild(grid);
    var line = document.createElement('span');
    line.className = 'gt-svs__line';
    line.setAttribute('aria-hidden', 'true');
    line.innerHTML = '<i></i>';
    grid.insertBefore(line, grid.firstChild);
    var wide = window.matchMedia('(min-width: 1101px)'), travel = 0, head = document.querySelector('.gt-header');
    function layout() {
      var on = wide.matches && !reduce;
      sec.classList.toggle('gt-svs--pin', on);
      sec.style.height = '';
      grid.style.transform = '';
      travel = 0;
      if (on) {
        travel = Math.max(0, grid.scrollWidth - view.clientWidth);
        if (travel) sec.style.height = (sec.offsetHeight + travel) + 'px';
      }
      draw();
    }
    function draw() {
      var p;
      if (travel) {
        var hh = head ? head.offsetHeight : 0;
        var padTop = parseFloat(getComputedStyle(sec).paddingTop) || 0;
        p = Math.min(1, Math.max(0, (hh - sec.getBoundingClientRect().top - padTop + 20) / travel));
        grid.style.transform = 'translate3d(' + (-p * travel).toFixed(1) + 'px,0,0)';
      } else {
        var r = grid.getBoundingClientRect(), vh = window.innerHeight;
        p = reduce ? 1 : Math.min(1, Math.max(0, (vh * 0.85 - r.top) / (r.height * 0.5 + vh * 0.5)));
      }
      grid.style.setProperty('--p', p.toFixed(3));
      steps.forEach(function (s, i) { s.classList.toggle('is-lit', p >= i / steps.length + 0.02 || p === 1); });
    }
    var q = false;
    window.addEventListener('scroll', function () {
      if (q) return;
      q = true;
      requestAnimationFrame(function () { q = false; draw(); });
    }, { passive: true });
    window.addEventListener('resize', layout);
    window.addEventListener('load', layout);
    if (wide.addEventListener) wide.addEventListener('change', layout);
    layout();
  });

  function gtTabs(items, before, label, nameOf, idBase) {
    var bar = document.createElement('div');
    bar.className = 'gt-ftabs';
    bar.setAttribute('role', 'tablist');
    if (label) bar.setAttribute('aria-label', label);
    var btns = items.map(function (it, i) {
      var b = document.createElement('button');
      b.type = 'button';
      b.id = idBase + '-' + i + '-tab';
      it.id = it.id || idBase + '-' + i;
      b.setAttribute('role', 'tab');
      b.setAttribute('aria-controls', it.id);
      it.setAttribute('role', 'tabpanel');
      it.setAttribute('aria-labelledby', b.id);
      b.innerHTML = '<span>' + pad(i + 1) + '</span>';
      b.appendChild(document.createTextNode(nameOf(it, i)));
      bar.appendChild(b);
      return b;
    });
    function show(n, focus) {
      items.forEach(function (it, i) {
        it.hidden = i !== n;
        btns[i].setAttribute('aria-selected', i === n ? 'true' : 'false');
        btns[i].tabIndex = i === n ? 0 : -1;
      });
      if (focus) btns[n].focus();
    }
    btns.forEach(function (b, i) {
      b.addEventListener('click', function () { show(i); });
      b.addEventListener('keydown', function (e) {
        var n = null, L = btns.length;
        if (e.key === 'ArrowRight') n = (i + 1) % L;
        else if (e.key === 'ArrowLeft') n = (i - 1 + L) % L;
        else if (e.key === 'Home') n = 0;
        else if (e.key === 'End') n = L - 1;
        if (n !== null) { e.preventDefault(); show(n, true); }
      });
    });
    before.parentNode.insertBefore(bar, before);
    show(0);
    return bar;
  }

  $all('.lp--service .lp-cards').forEach(function (cards, ci) {
    var kids = $all(':scope > .lp-card', cards);
    if (kids.length < 2 || kids.length > 6 || !kids.every(function (c) { return c.querySelector('.lp-card__icon') && c.querySelector('.lp-checks'); })) return;
    cards.classList.add('gt-ptabs');
    var head = cards.parentElement.querySelector('.lp-title');
    gtTabs(kids, cards, head && head.textContent.trim(), function (c) {
      var h = c.querySelector('h3');
      return h ? h.textContent.trim() : '';
    }, 'gt-pt-' + ci);
  });

  $all('.lp--service .lp-feature__visual .lp-raw').forEach(function (raw) {
    var q = raw.querySelector('.x-icon-list-text');
    var boxes = $all('.w-icon-box', raw);
    if (!q || !/Map results/i.test(q.textContent) || boxes.length < 2 || raw.previousElementSibling && raw.previousElementSibling.classList.contains('gt-maps')) return;
    var card = document.createElement('div');
    card.className = 'gt-maps gt-maps--lp';
    var s = document.createElement('div');
    s.className = 'gt-maps__q';
    s.textContent = q.textContent.trim();
    card.appendChild(s);
    var map = document.createElement('div');
    map.className = 'gt-maps__map';
    map.setAttribute('aria-hidden', 'true');
    map.innerHTML = '<i class="gt-maps__pin gt-maps__pin--1"></i><i class="gt-maps__pin gt-maps__pin--2">B</i><i class="gt-maps__pin gt-maps__pin--3">C</i>';
    card.appendChild(map);
    boxes.forEach(function (bx, i) {
      var t = bx.querySelector('.x-icon-box-title'), d = bx.querySelector('.x-icon-box-description');
      var row = document.createElement('div');
      row.className = 'gt-maps__row' + (i === 0 ? ' is-top' : '');
      row.innerHTML = '<span class="gt-maps__ic"></span><div><b></b><span class="hl"></span> <small></small></div>';
      row.querySelector('.gt-maps__ic').textContent = i === 0 ? '\u2605' : String.fromCharCode(65 + i);
      row.querySelector('b').textContent = t ? t.textContent.trim() : '';
      var m = (d ? d.textContent.trim() : '').match(/^([\u2605\u2606]+)\s*(.*)$/);
      row.querySelector('.hl').textContent = m ? m[1] : '';
      row.querySelector('small').textContent = m ? m[2] : (d ? d.textContent.trim() : '');
      if (i === 0) {
        var p = document.createElement('em');
        p.className = 'gt-maps__pos';
        p.setAttribute('aria-hidden', 'true');
        p.textContent = 'POSITION 1';
        row.appendChild(p);
      }
      card.appendChild(row);
    });
    raw.parentNode.insertBefore(card, raw);
    raw.hidden = true;
    raw.classList.add('gt-mx__src');
    raw.closest('.lp-feature__visual').classList.add('gt-vis-maps');
  });

  $all('.lp--service .lp-features').forEach(function (wrap, wi) {
    var rows = $all(':scope > .lp-feature', wrap);
    if (rows.length < 2 || wrap.classList.contains('gt-ftabs-on')) return;
    var bar = document.createElement('div');
    bar.className = 'gt-ftabs';
    bar.setAttribute('role', 'tablist');
    var head = wrap.parentElement.querySelector('.lp-title');
    if (head) bar.setAttribute('aria-label', head.textContent.trim());
    var btns = rows.map(function (row, i) {
      var h = row.querySelector('h3');
      var name = h ? h.textContent.trim().split(/\s+[—–-]\s+/)[0] : 'Part ' + (i + 1);
      var pid = 'gt-ft-' + wi + '-' + i;
      row.id = row.id || pid;
      row.setAttribute('role', 'tabpanel');
      var b = document.createElement('button');
      b.type = 'button';
      b.id = pid + '-tab';
      b.setAttribute('role', 'tab');
      b.setAttribute('aria-controls', row.id);
      row.setAttribute('aria-labelledby', b.id);
      b.innerHTML = '<span>' + pad(i + 1) + '</span>';
      b.appendChild(document.createTextNode(name));
      bar.appendChild(b);
      return b;
    });
    function show(n, focus) {
      rows.forEach(function (row, i) {
        var on = i === n;
        row.hidden = !on;
        btns[i].setAttribute('aria-selected', on ? 'true' : 'false');
        btns[i].tabIndex = on ? 0 : -1;
      });
      if (focus) btns[n].focus();
    }
    btns.forEach(function (b, i) {
      b.addEventListener('click', function () { show(i); });
      b.addEventListener('keydown', function (e) {
        var k = e.key, n = null;
        if (k === 'ArrowRight') n = (i + 1) % btns.length;
        else if (k === 'ArrowLeft') n = (i - 1 + btns.length) % btns.length;
        else if (k === 'Home') n = 0;
        else if (k === 'End') n = btns.length - 1;
        if (n !== null) { e.preventDefault(); show(n, true); }
      });
    });
    wrap.parentNode.insertBefore(bar, wrap);
    wrap.classList.add('gt-ftabs-on');
    show(0);
  });

  // ----- Inner pages: their shared section types get the home page's treatments (classes only; the blocks below and
  // theme.css do the rest). FAQ -> heading left, numbered questions right; closing dark band -> the home call to action
  // (drifting words, leaning buttons); a grid of four or more icon cards -> numbered feature cards. -----
  if (!document.querySelector('.gt-sec--hero[data-slideshow]')) {
    $all('#content .gt-sec').forEach(function (sec) {
      if (sec.matches('.gt-sec--hero, .gt-sec--faq, .gt-sec--cta, .gt-sec--feat')) return;
      if (sec.querySelector('.x-accordion, .c-n-accordion') && sec.querySelector('.gt-h2')) {
        sec.classList.add('gt-faq2');
      } else if (sec.matches('.gt-sec--ink') && sec.querySelector('.gt-actions .gt-btn') && !sec.querySelector('.gt-grid, .x-tabs, table')) {
        sec.classList.add('gt-sec--cta');
      } else {
        var grid = sec.querySelector('.gt-grid--cards');
        if (grid && $all(':scope > .gt-cell > .gt-ibox:not(a)', grid).length >= 4) sec.classList.add('gt-sec--feat');
      }
    });
  }

  // ----- Home hero: the faded photos behind the whole hero move into one arch frame beside the audit card,
  // with a slide counter, a turning badge and a hand-drawn line under the highlighted words. -----
  (function () {
    var sec = document.querySelector('.gt-sec--hero[data-slideshow]');
    var stage = sec && sec.querySelector('.gh-stage');
    if (!stage || sec.classList.contains('gt-hero2')) return;
    var show = sec.querySelector(':scope > .slideshow');
    if (!show) return;
    sec.classList.add('gt-hero2');

    var arch = document.createElement('div');
    arch.className = 'gt-hero2__arch';
    arch.setAttribute('aria-hidden', 'true');
    arch.appendChild(show);
    var slides = $all('.slideshow__slide', show);
    var dots = document.createElement('span');
    dots.className = 'gt-hero2__dots';
    slides.forEach(function () { dots.appendChild(document.createElement('i')); });
    arch.appendChild(dots);
    var sync = function () {
      slides.forEach(function (s, i) { dots.children[i].classList.toggle('is-on', s.classList.contains('is-on')); });
    };
    sync();
    if (window.MutationObserver) new MutationObserver(sync).observe(show, { subtree: true, attributes: true, attributeFilter: ['class'] });

    // A badge whose words turn around a centre star (decorative: the same words are in the card)
    var badge = document.createElement('span');
    badge.className = 'gt-hero2__badge';
    badge.setAttribute('aria-hidden', 'true');
    badge.innerHTML = '<svg viewBox="0 0 120 120"><defs><path id="gt-hero2-ring" d="M60 60m-46 0a46 46 0 1 1 92 0a46 46 0 1 1-92 0"/></defs>' +
      '<text><textPath href="#gt-hero2-ring" textLength="287" lengthAdjust="spacing">Free growth audit \u2022 Results in 48 hrs \u2022 </textPath></text></svg>' +
      '<b><svg viewBox="0 0 24 24"><path d="M12 2l2.4 7.6L22 12l-7.6 2.4L12 22l-2.4-7.6L2 12l7.6-2.4z"/></svg></b>';
    stage.insertBefore(arch, stage.firstChild);
    stage.appendChild(badge);

    var hl = sec.querySelector('.gt-h1 .hl');
    if (hl && !hl.querySelector('.gt-hero2__swoosh')) {
      hl.insertAdjacentHTML('beforeend', '<svg class="gt-hero2__swoosh" viewBox="0 0 300 20" preserveAspectRatio="none" aria-hidden="true">' +
        '<path pathLength="1" d="M4 14C60 5 150 3 296 9"/><path pathLength="1" d="M40 18C110 12 190 11 262 14"/></svg>');
    }
    requestAnimationFrame(function () { sec.classList.add('is-ready'); });
  })();

  // ----- Home hero as a slider: the hero's own words are slide 1, then one slide per service story further down the
  // page (its kicker, title, opening sentences and button), each with its photo in the arch. The H1 stays slide 1's;
  // the other titles are plain paragraphs. It moves on by itself, stops when the visitor takes over, and the
  // three trust facts and the audit card stay put. -----
  (function () {
    var sec = document.querySelector('#bg.gt-hero2');
    var col = sec && sec.querySelector('.gh-hero > .gt-stack');
    if (!col || col.querySelector('.gh-sl')) return;
    var h1 = col.querySelector(':scope > .gt-h1');
    if (!h1) return;
    var services = [
      ['Service 01', '/seo-for-beauty-salons-clinics/'],
      ['Service 02', '/google-ads-for-beauty/'],
      ['Service 03', '/ai-appointment-booking-bot/']
    ];
    var stories = [];
    $all('.gt-sec--chapter .gt-cell').forEach(function (cell) {
      var k = cell.querySelector(':scope > .gt-kicker'), t = cell.querySelector(':scope > .gt-h3');
      var p = cell.querySelector(':scope > .gt-text p'), b = cell.querySelector(':scope > .gt-actions .gt-btn--primary');
      if (!k || !t || !p) return;
      var hit = services.filter(function (sv) { return k.textContent.trim().indexOf(sv[0]) === 0; })[0];
      if (hit) stories.push({ kicker: k.textContent.trim(), title: t.textContent.trim(), text: p.textContent.trim(), btn: b, href: hit[1] });
    });
    if (stories.length < 2) return;

    // the opening sentences, about two lines' worth
    function lead(text) {
      var parts = text.match(/[^.!?]+[.!?]+(\s|$)/g) || [text], out = '';
      for (var i = 0; i < parts.length && out.length < 120; i++) out += parts[i];
      return out.trim();
    }
    var pill = col.querySelector(':scope > .gt-list:first-child');
    var inline = col.querySelector(':scope > .gt-list--inline');

    var box = document.createElement('div');
    box.className = 'gh-sl';
    box.setAttribute('aria-roledescription', 'carousel');
    box.setAttribute('aria-label', h1.textContent.trim());
    var track = document.createElement('div');
    track.className = 'gh-sl__track';
    box.appendChild(track);
    col.insertBefore(box, inline || null);

    var first = document.createElement('div');
    first.className = 'gh-sl__slide';
    [pill, h1, col.querySelector(':scope > .gt-text'), col.querySelector(':scope > .gt-actions')].forEach(function (el) {
      if (el) first.appendChild(el);
    });
    track.appendChild(first);
    var names = [pill ? pill.textContent.trim() : h1.textContent.trim()];

    stories.forEach(function (st) {
      var sl = document.createElement('div');
      sl.className = 'gh-sl__slide';
      sl.innerHTML = '<p class="gh-sl__kicker"></p><p class="gt-h1 gh-sl__title"></p><div class="gt-text"><p></p></div>' +
        '<div class="gt-actions"><a class="gt-btn gt-btn--primary" href="/get-a-free-audit/"><span></span></a>' +
        '<a class="gt-btn gt-btn--ghost"><span>View More</span></a></div>';
      sl.querySelector('.gh-sl__kicker').textContent = st.kicker;
      sl.querySelector('.gh-sl__title').textContent = st.title;
      sl.querySelector('.gt-text p').textContent = lead(st.text);
      var pri = sl.querySelector('.gt-btn--primary');
      if (st.btn) { pri.href = st.btn.getAttribute('href'); pri.querySelector('span').textContent = st.btn.textContent.trim(); }
      else pri.parentNode.removeChild(pri);
      var ghost = sl.querySelector('.gt-btn--ghost');
      ghost.href = st.href;
      // the link names the service it opens ("View More" alone tells search engines nothing)
      var SERVICE_NAMES = { '/seo-for-beauty-salons-clinics/': 'SEO Services', '/google-ads-for-beauty/': 'Google Ads Services', '/ai-appointment-booking-bot/': 'AI Booking Bot' };
      if (SERVICE_NAMES[st.href]) ghost.querySelector('span').textContent = 'Explore ' + SERVICE_NAMES[st.href];
      track.appendChild(sl);
      names.push(st.kicker);
    });
    var slides = $all(':scope > .gh-sl__slide', track);
    slides.forEach(function (sl, i) {
      sl.setAttribute('role', 'group');
      sl.setAttribute('aria-roledescription', 'slide');
      sl.setAttribute('aria-label', (i + 1) + ' of ' + slides.length);
    });

    // controls: previous, one numbered tab per slide with its own progress line, next
    var nav = document.createElement('div');
    nav.className = 'gh-sl__nav';
    var arrow = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>';
    nav.innerHTML = '<button type="button" class="gh-sl__arrow" aria-label="Previous slide">' + arrow + '</button>' +
      '<div class="gh-sl__tabs"></div>' +
      '<button type="button" class="gh-sl__arrow gh-sl__arrow--next" aria-label="Next slide">' + arrow + '</button>';
    var tabs = nav.querySelector('.gh-sl__tabs');
    var dots = slides.map(function (sl, i) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'gh-sl__tab';
      b.setAttribute('aria-label', 'Slide ' + (i + 1) + ': ' + names[i]);
      b.innerHTML = '<b>' + pad(i + 1) + '</b><i></i>';
      tabs.appendChild(b);
      return b;
    });
    box.appendChild(nav);

    // the photos leave the arch and fill the whole hero behind a white fade, one photo per slide; a fresh copy of
    // the photo strip leaves the old timer nothing to move
    var oldShow = sec.querySelector('.gt-hero2__arch .slideshow');
    var photos = [], archDots = [];
    if (oldShow) {
      var show = oldShow.cloneNode(true);
      oldShow.parentNode.removeChild(oldShow);
      show.classList.add('gh-bg');
      sec.insertBefore(show, sec.firstChild);
      // the first photo the server put in the page (App\Support\PageSpeed::earlyHeroPhoto) has done its job
      $all(':scope > .gh-bg--early', sec).forEach(function (el) { el.parentNode.removeChild(el); });
      sec.classList.add('gh-bgmode');
      photos = $all('.slideshow__slide', show);
    }

    var cur = -1, timer = null, stopped = false, MS = 6500;
    function go(n, user) {
      n = (n + slides.length) % slides.length;
      if (n === cur) return;
      cur = n;
      slides.forEach(function (sl, i) {
        var on = i === n;
        sl.classList.toggle('is-on', on);
        sl.setAttribute('aria-hidden', on ? 'false' : 'true');
        if ('inert' in sl) sl.inert = !on;
      });
      dots.forEach(function (d, i) {
        d.classList.toggle('is-on', i === n);
        d.setAttribute('aria-current', i === n ? 'true' : 'false');
      });
      photos.forEach(function (ph, i) { ph.classList.toggle('is-on', i === n % photos.length); });
      archDots.forEach(function (d, i) { d.classList.toggle('is-on', i === n % archDots.length); });
      // restart this tab's progress line
      var bar = dots[n].querySelector('i');
      bar.style.animation = 'none';
      void bar.offsetWidth;
      bar.style.animation = '';
      if (user) stop();
    }
    function play() {
      if (timer || stopped || reduce) return;
      box.classList.add('is-playing');
      timer = setInterval(function () { go(cur + 1); }, MS);
    }
    function pause() {
      if (timer) { clearInterval(timer); timer = null; }
      box.classList.remove('is-playing');
    }
    function stop() { stopped = true; pause(); box.classList.add('is-stopped'); }

    nav.querySelector('.gh-sl__arrow').addEventListener('click', function () { go(cur - 1, true); });
    nav.querySelector('.gh-sl__arrow--next').addEventListener('click', function () { go(cur + 1, true); });
    dots.forEach(function (d, i) { d.addEventListener('click', function () { go(i, true); }); });
    box.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight') { e.preventDefault(); go(cur + 1, true); }
      else if (e.key === 'ArrowLeft') { e.preventDefault(); go(cur - 1, true); }
    });
    box.addEventListener('mouseenter', pause);
    box.addEventListener('mouseleave', play);
    box.addEventListener('focusin', pause);
    box.addEventListener('focusout', function (e) { if (!box.contains(e.relatedTarget)) play(); });
    // a sideways swipe on touch screens
    var x0 = null, y0 = 0;
    track.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; }, { passive: true });
    track.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0;
      x0 = null;
      if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) go(cur + (dx < 0 ? 1 : -1), true);
    }, { passive: true });

    go(0);
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (es) {
        es.forEach(function (en) { if (en.isIntersecting) play(); else pause(); });
      }, { threshold: 0.3 }).observe(box);
    } else play();
    document.addEventListener('visibilitychange', function () { if (document.hidden) pause(); else play(); });
  })();

  // ----- Services: every card open, in a slider of whole cards (1 on phones up to 4 on wide screens; never one cut
  // in half at the edge). It swipes, has arrows and dots, and moves on by itself while it is on screen, except under
  // the pointer, with keyboard focus inside, for a while after the visitor used it, or when paused. -----
  $all('.gt-sec--services').forEach(function (sec) {
    var grid = sec.querySelector('.gt-grid--cards');
    if (!grid || grid.parentNode.classList.contains('gt-mq')) return;
    var cells = $all(':scope > .gt-cell', grid);
    if (cells.length < 3) return;
    cells.forEach(function (cell, i) {
      cell.classList.remove('gt-reveal');
      cell.style.removeProperty('--gt-d');
      var n = document.createElement('span');
      n.className = 'gt-mq__n';
      n.setAttribute('aria-hidden', 'true');
      n.textContent = pad(i + 1) + ' / ' + pad(cells.length);
      cell.insertBefore(n, cell.firstChild);
    });
    var view = document.createElement('div');
    view.className = 'gt-mq';
    grid.parentNode.insertBefore(view, grid);
    view.appendChild(grid);
    sec.classList.add('gt-mq--on');

    var arrow = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>';
    var nav = document.createElement('div');
    nav.className = 'gt-mq__nav';
    nav.innerHTML = '<button type="button" class="gt-mq__arrow" aria-label="Previous services">' + arrow + '</button>' +
      '<div class="gt-mq__dots"></div>' +
      '<button type="button" class="gt-mq__arrow gt-mq__arrow--next" aria-label="Next services">' + arrow + '</button>' +
      (reduce ? '' : '<button type="button" class="gt-mq__toggle" aria-pressed="false" aria-label="Pause the services slider"><span class="gt-mq__ic" aria-hidden="true"></span></button>');
    view.parentNode.insertBefore(nav, view.nextSibling);
    var dotsBox = nav.querySelector('.gt-mq__dots');
    var dots = [], step = 1, at = 0;
    var paused = false, over = false, inView = false, heldUntil = 0;

    function measure() {
      var gap = parseFloat(getComputedStyle(grid).columnGap) || 0;
      step = cells[0].getBoundingClientRect().width + gap;
      var per = Math.max(1, Math.round((view.clientWidth + gap) / step));
      var pages = cells.length - per + 1;
      if (dots.length !== pages) {
        dotsBox.innerHTML = '';
        dots = [];
        for (var i = 0; i < pages; i++) {
          var d = document.createElement('button');
          d.type = 'button';
          d.className = 'gt-mq__dot';
          d.setAttribute('aria-label', 'Show service ' + (i + 1));
          d.addEventListener('click', go.bind(null, i, true));
          dotsBox.appendChild(d);
          dots.push(d);
        }
      }
      sync();
    }
    function sync() {
      at = Math.max(0, Math.min(dots.length - 1, Math.round(view.scrollLeft / step)));
      dots.forEach(function (d, i) {
        d.classList.toggle('is-on', i === at);
        d.setAttribute('aria-current', i === at ? 'true' : 'false');
      });
    }
    function hold() { heldUntil = Date.now() + 9000; }
    function go(i, byVisitor) {
      var pages = dots.length;
      i = ((i % pages) + pages) % pages;
      at = i; // a second quick click counts from here, not from where the scroll still is
      view.scrollTo({ left: i * step, behavior: reduce ? 'auto' : 'smooth' });
      if (byVisitor) hold();
    }
    var arrows = $all('.gt-mq__arrow', nav);
    arrows[0].addEventListener('click', function () { go(at - 1, true); });
    arrows[1].addEventListener('click', function () { go(at + 1, true); });

    var queued = false;
    view.addEventListener('scroll', function () {
      if (queued) return;
      queued = true;
      requestAnimationFrame(function () { queued = false; sync(); });
    }, { passive: true });
    ['pointerdown', 'wheel', 'touchstart'].forEach(function (t) { view.addEventListener(t, hold, { passive: true }); });
    view.addEventListener('mouseenter', function () { over = true; });
    view.addEventListener('mouseleave', function () { over = false; });
    var resizeQueued = false;
    window.addEventListener('resize', function () {
      if (resizeQueued) return;
      resizeQueued = true;
      requestAnimationFrame(function () { resizeQueued = false; measure(); });
    });
    measure();

    if (reduce) return; // nothing moves by itself; swipe, arrows and dots still work
    var btn = nav.querySelector('.gt-mq__toggle');
    btn.addEventListener('click', function () {
      paused = !paused;
      sec.classList.toggle('gt-mq--paused', paused);
      btn.setAttribute('aria-pressed', paused ? 'true' : 'false');
      btn.setAttribute('aria-label', (paused ? 'Play' : 'Pause') + ' the services slider');
    });
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (es) { inView = es[0].isIntersecting; }, { threshold: 0.4 }).observe(view);
    } else inView = true;
    setInterval(function () {
      if (paused || over || !inView || document.hidden || Date.now() < heldUntil) return;
      if (view.contains(document.activeElement) || nav.contains(document.activeElement)) return;
      go(at + 1, false);
    }, 4500);
  });

  // ----- Find your fix: the five problems become a file of coloured index cards; a tab lifts its card out of the
  // file and sets it in front. The tabs themselves stay as pages/home.js made them (role=tab, arrows, Home/End). -----
  (function () {
    var root = document.getElementById('find-your-fix');
    if (!root) return;
    var tabs = $all('[role="tab"]', root);
    var panels = tabs.map(function (t) { return document.getElementById(t.getAttribute('aria-controls')); });
    if (tabs.length < 2 || panels.some(function (p) { return !p; })) return;
    root.classList.add('gl-file--on');
    panels.forEach(function (p, i) { p.setAttribute('data-n', (i < 9 ? '0' : '') + (i + 1)); });
    tabs.forEach(function (t, i) { t.setAttribute('data-n', (i < 9 ? '0' : '') + (i + 1)); });
    var front = 0;
    tabs.forEach(function (t, i) { if (t.getAttribute('aria-selected') === 'true') front = i; });
    var order = [front].concat(panels.map(function (p, i) { return i; }).filter(function (i) { return i !== front; }));
    var STEP = 14;
    function place() {
      order.forEach(function (pi, k) {
        var p = panels[pi];
        p.style.setProperty('--k', k);
        p.style.zIndex = String(40 - k * 2);
        p.classList.toggle('is-front', k === 0);
        // only the front card is read and reached by keyboard
        if (k === 0) { p.removeAttribute('inert'); p.removeAttribute('aria-hidden'); }
        else { p.setAttribute('inert', ''); p.setAttribute('aria-hidden', 'true'); }
      });
    }
    place();
    function go(i) {
      if (order[0] === i) return;
      // keep the chosen tab in view when the tab row scrolls sideways (phones)
      var row = tabs[i].parentElement;
      if (row.scrollWidth > row.clientWidth) {
        var tr = tabs[i].getBoundingClientRect(), rr = row.getBoundingClientRect();
        var t = row.scrollLeft + (tr.left - rr.left) - (row.clientWidth - tr.width) / 2;
        row.scrollTo({ left: Math.max(0, t), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      }
      panels.forEach(function (p) { if (p.getAnimations) p.getAnimations().forEach(function (a) { a.cancel(); }); });
      var oldK = order.indexOf(i);
      order = [i].concat(order.filter(function (x) { return x !== i; }));
      place();
      var p = panels[i];
      if (reduce || !p.animate) return;
      // the chosen card comes up out of the pile and settles in front
      p.animate([
        { transform: 'translateY(' + (Math.min(oldK, 3) * STEP + 26) + 'px) scale(' + (1 - Math.min(oldK, 3) * 0.04) + ')', opacity: 0.35 },
        { transform: 'none', opacity: 1 }
      ], { duration: 620, easing: 'cubic-bezier(.2,1.25,.35,1)' });
    }
    var mo = new MutationObserver(function () {
      tabs.forEach(function (t, i) { if (t.getAttribute('aria-selected') === 'true') go(i); });
    });
    tabs.forEach(function (t) { mo.observe(t, { attributes: true, attributeFilter: ['aria-selected'] }); });
  })();

  // ----- SEO / Paid Ads / AI Booking: a showcase on wide screens. The three texts scroll on the left; on the right one
  // stage stays put and shows the matching picture (search result, ad numbers, chat), changing as each text arrives.
  // Narrow screens and reduced motion keep the three sections as they are. -----
  (function () {
    var ch = $all('.gt-sec--chapter');
    if (ch.length < 2) return;
    var wide = window.matchMedia('(min-width: 1101px)').matches;
    for (var i = 1; i < ch.length; i++) if (ch[i - 1].nextElementSibling !== ch[i]) return;
    var parts = ch.map(function (s) {
      var split = s.querySelector('.gt-grid--split');
      var cells = split ? $all(':scope > .gt-cell', split) : [];
      var text = cells.filter(function (c) { return c.querySelector('.gt-h3'); })[0];
      var pic = cells.filter(function (c) { return c !== text; })[0];
      var k = text ? $all('.gt-kicker', text).filter(function (p) { return /Service 0\d/.test(p.textContent); })[0] : null;
      return { sec: s, text: text, pic: pic, label: k ? k.textContent.split('·').pop().trim() : '' };
    });
    if (parts.some(function (p) { return !p.text || !p.pic; })) return;

    var show = document.createElement('div');
    show.className = 'gt-show ' + (wide ? 'gt-show--wide' : 'gt-show--narrow');
    ch[0].parentNode.insertBefore(show, ch[0]);
    var head = document.createElement('div');
    head.className = 'gt-wrap gt-show__head';
    $all(':scope > .gt-wrap > :is(.gt-kicker, .gt-h2)', ch[0]).forEach(function (n) { head.appendChild(n); });
    show.appendChild(head);
    var grid = document.createElement('div');
    grid.className = 'gt-wrap gt-show__grid';
    var texts = document.createElement('div');
    texts.className = 'gt-show__texts';
    var rail = document.createElement('span');
    rail.className = 'gt-show__rail';
    rail.setAttribute('aria-hidden', 'true');
    rail.innerHTML = '<i></i>';
    texts.appendChild(rail);
    var stage = document.createElement('div');
    stage.className = 'gt-show__stage';
    var bar = document.createElement('nav');
    bar.className = 'gt-show__bar';
    bar.setAttribute('aria-label', 'Our three core services');
    var frame = document.createElement('div');
    frame.className = 'gt-show__frame';
    var num = document.createElement('span');
    num.className = 'gt-show__num';
    num.setAttribute('aria-hidden', 'true');
    if (wide) {
      stage.appendChild(bar);
      stage.appendChild(frame);
      frame.appendChild(num);
    } else {
      texts.insertBefore(bar, texts.firstChild);
    }
    grid.appendChild(texts);
    if (wide) grid.appendChild(stage);
    show.appendChild(grid);

    var links = parts.map(function (p, i) {
      p.sec.classList.add('gt-show__ch');
      if (!p.sec.id) p.sec.id = 'service-' + pad(i + 1);
      texts.appendChild(p.sec);
      var slide = document.createElement('div');
      slide.className = 'gt-show__slide gt-sec--ink' + (p.sec.classList.contains('gt-sec--ads') ? ' gt-sec--ads' : '');
      var inner = document.createElement('div');
      inner.className = 'gt-grid--split';
      inner.appendChild(p.pic);
      slide.appendChild(inner);
      if (wide) {
        frame.appendChild(slide);
      } else {
        // narrow screens: each service gets its own framed picture, right under its heading
        var own = document.createElement('div');
        own.className = 'gt-show__frame gt-show__pic';
        var n = document.createElement('span');
        n.className = 'gt-show__num';
        n.setAttribute('aria-hidden', 'true');
        n.textContent = pad(i + 1);
        own.appendChild(n);
        own.appendChild(slide);
        var h = p.text.querySelector('.gt-h3');
        h.parentNode.insertBefore(own, h.nextSibling);
      }
      p.slide = slide;
      var a = document.createElement('a');
      a.href = '#' + p.sec.id;
      a.innerHTML = '<b>' + pad(i + 1) + '</b><span></span>';
      a.querySelector('span').textContent = p.label;
      a.addEventListener('click', function (e) {
        e.preventDefault();
        var off = wide ? window.innerHeight * 0.3 : (document.querySelector('.gt-header') || { offsetHeight: 0 }).offsetHeight + bar.offsetHeight + 24;
        var y = p.text.getBoundingClientRect().top + window.pageYOffset - off;
        window.scrollTo({ top: y, behavior: reduce ? 'auto' : 'smooth' });
      });
      bar.appendChild(a);
      return a;
    });
    show.classList.add('gt-show--on');

    var current = -1;
    function set(i) {
      if (i === current) return;
      current = i;
      parts.forEach(function (p, j) {
        p.slide.classList.toggle('is-on', j === i);
        p.slide.classList.toggle('is-past', j < i);
        p.sec.classList.toggle('is-on', j === i);
        if (j === i) links[j].setAttribute('aria-current', 'true'); else links[j].removeAttribute('aria-current');
        links[j].classList.toggle('is-active', j === i);
      });
      num.textContent = pad(i + 1);
      if (!wide && bar.scrollWidth > bar.clientWidth) {
        var l = links[i];
        bar.scrollTo({ left: Math.max(0, l.offsetLeft - (bar.clientWidth - l.offsetWidth) / 2), behavior: reduce ? 'auto' : 'smooth' });
      }
    }
    var ticking = false;
    function measure() {
      ticking = false;
      var mid = window.innerHeight * (wide ? 0.55 : 0.45), active = 0;
      parts.forEach(function (p, j) { if (p.text.getBoundingClientRect().top < mid) active = j; });
      set(active);
      var r = texts.getBoundingClientRect();
      var prog = Math.max(0, Math.min(1, (mid - r.top) / Math.max(1, r.height)));
      texts.style.setProperty('--p', prog.toFixed(3));
    }
    function onScroll() { if (!ticking) { ticking = true; requestAnimationFrame(measure); } }
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    measure();
  })();

  // ----- SEO / Paid Ads / AI Booking: chapter rail -----
  var chapters = $all('.gt-sec--chapter');
  if (chapters.length > 1 && 'IntersectionObserver' in window && !document.querySelector('.gt-show--on')) {
    var rail = document.createElement('nav');
    rail.className = 'gt-chrail';
    rail.setAttribute('aria-label', 'Our three core services');
    var links = chapters.map(function (sec, i) {
      var k = $all('.gt-kicker', sec).filter(function (p) { return /Service 0\d/.test(p.textContent); })[0];
      var label = k ? k.textContent.split('·').pop().trim() : 'Part ' + (i + 1);
      if (!sec.id) sec.id = 'service-' + pad(i + 1);
      var a = document.createElement('a');
      a.href = '#' + sec.id;
      a.innerHTML = '<b>' + pad(i + 1) + '</b><span></span>';
      a.querySelector('span').textContent = label;
      a.addEventListener('click', function (e) {
        e.preventDefault();
        sec.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
      });
      rail.appendChild(a);
      return a;
    });
    document.body.appendChild(rail);
    var seen = chapters.map(function () { return 0; });
    var cio = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { seen[chapters.indexOf(e.target)] = e.isIntersecting ? e.intersectionRatio : 0; });
      var best = -1, max = 0;
      seen.forEach(function (r, i) { if (r > max) { max = r; best = i; } });
      rail.classList.toggle('is-on', best > -1);
      links.forEach(function (a, i) {
        a.classList.toggle('is-active', i === best);
        if (i === best) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
      });
    }, { threshold: [0, 0.15, 0.3, 0.5, 0.7, 0.9] });
    chapters.forEach(function (s) { cio.observe(s); });
  }

  // ----- Revenue calculator: sliders get value cards and min/max marks; the result gets a "now vs with Glowth" bar pair
  // worked out from the same sliders (bookings x price today, plus the extra the page already calculates). -----
  (function () {
    var calc = document.querySelector('.calculator');
    if (!calc) return;
    var price = calc.querySelector('#price'), bookings = calc.querySelector('#bookings'), growth = calc.querySelector('#growth');
    var result = calc.querySelector('.result');
    if (!price || !bookings || !growth || !result) return;
    var sec = calc.closest('section') || calc.parentNode;
    sec.classList.add('gt-calc');
    calc.classList.add('gt-calc__card');
    var fmt = function (n) { return Math.round(n).toLocaleString('en-US'); };
    [price, bookings, growth].forEach(function (r) {
      var marks = document.createElement('div');
      marks.className = 'gt-calc__marks';
      marks.setAttribute('aria-hidden', 'true');
      var pre = r === price ? 'AED ' : '', post = r === growth ? '%' : '';
      marks.innerHTML = '<span>' + pre + fmt(r.min) + post + '</span><span>' + pre + fmt(r.max) + post + '</span>';
      r.parentNode.insertBefore(marks, r.nextSibling);
    });
    // now vs with Glowth, after the "per month" line
    var bars = document.createElement('div');
    bars.className = 'gt-calc__bars';
    bars.innerHTML =
      '<div class="gt-calc__bar"><div class="gt-calc__bar-top"><span>Now</span><b data-k="now"></b></div><i><em data-k="nowbar"></em></i></div>' +
      '<div class="gt-calc__bar is-up"><div class="gt-calc__bar-top"><span>With Glowth</span><b data-k="with"></b></div><i><em data-k="withbar"></em></i></div>';
    var per = result.querySelector('.per');
    if (per) per.parentNode.insertBefore(bars, per.nextSibling); else result.appendChild(bars);
    var tiles = document.createElement('div');
    tiles.className = 'gt-calc__tiles';
    $all(':scope > .row', result).forEach(function (row) { tiles.appendChild(row); });
    bars.parentNode.insertBefore(tiles, bars.nextSibling);
    var big = result.querySelector('.big');
    function paint() {
      [price, bookings, growth].forEach(function (r) {
        r.style.setProperty('--fill', ((r.value - r.min) / (r.max - r.min) * 100) + '%');
      });
      var now = price.value * bookings.value;
      var extra = Math.round(bookings.value * (growth.value / 100)) * price.value;
      var withG = now + extra;
      bars.querySelector('[data-k="now"]').textContent = 'AED ' + fmt(now) + ' / mo';
      bars.querySelector('[data-k="with"]').textContent = 'AED ' + fmt(withG) + ' / mo';
      bars.querySelector('[data-k="nowbar"]').style.width = (withG ? now / withG * 100 : 0) + '%';
      bars.querySelector('[data-k="withbar"]').style.width = '100%';
      if (big && !reduce && big.animate) big.animate([{ transform: 'scale(1.04)' }, { transform: 'none' }], { duration: 260, easing: 'ease-out' });
    }
    [price, bookings, growth].forEach(function (r) { r.addEventListener('input', paint); });
    paint();
  })();

  // ----- How it works: on wide screens the section pins and the five steps travel sideways with the scroll;
  // a line fills and each card lights up as it passes (no step numbers). Narrow screens: a column with the same line. -----
  $all('.gt-sec--steps').forEach(function (sec) {
    var grid = sec.querySelector('.gt-grid--cards');
    if (!grid) return;
    var steps = $all(':scope > .gt-cell', grid);
    var line = document.createElement('span');
    line.className = 'gt-steps__line';
    line.setAttribute('aria-hidden', 'true');
    line.innerHTML = '<i></i>';
    grid.insertBefore(line, grid.firstChild);
    sec.classList.add('gt-steps--on');
    var wide = window.matchMedia('(min-width: 1101px)'), travel = 0, head = document.querySelector('.gt-header');
    function layout() {
      var on = wide.matches && !reduce;
      sec.classList.toggle('gt-hs--on', on);
      sec.style.height = '';
      grid.style.transform = '';
      travel = 0;
      if (on) {
        travel = Math.max(0, grid.scrollWidth - grid.parentNode.clientWidth);
        sec.style.height = (sec.offsetHeight + travel) + 'px';
      }
      draw();
    }
    function draw() {
      var p;
      if (travel) {
        var hh = head ? head.offsetHeight : 0;
        var padTop = parseFloat(getComputedStyle(sec).paddingTop) || 0;
        p = Math.min(1, Math.max(0, (hh - sec.getBoundingClientRect().top - padTop) / travel));
        grid.style.transform = 'translate3d(' + (-p * travel).toFixed(1) + 'px,0,0)';
      } else {
        var r = grid.getBoundingClientRect(), vh = window.innerHeight;
        p = reduce ? 1 : Math.min(1, Math.max(0, (vh * 0.85 - r.top) / (r.height * 0.5 + vh * 0.5)));
      }
      grid.style.setProperty('--p', p.toFixed(3));
      steps.forEach(function (s, i) { s.classList.toggle('is-lit', p >= i / steps.length + 0.02 || p === 1); });
    }
    var q = false;
    window.addEventListener('scroll', function () {
      if (q) return;
      q = true;
      requestAnimationFrame(function () { q = false; draw(); });
    }, { passive: true });
    window.addEventListener('resize', layout);
    window.addEventListener('load', layout);
    if (wide.addEventListener) wide.addEventListener('change', layout);
    layout();
  });

  // ----- Comparison (home): the table becomes two cards face to face, "Typical Agency" and "Glowth.", with a VS badge
  // between them. Pointing at a point lights the same point on both cards. Phones: a switch shows one card at a time.
  // The cards carry the same words as the table, which is kept in the page (hidden) for anything that reads tables. -----
  // Inner pages use the same cards: any three-column "Glowth vs. someone" table, or the same thing drawn as rows of
  // grid divs (1.4fr 1fr 1fr), is picked up.
  var vsClean = function (t) { return t.replace(/^\s*[\u2713\u2714\u2717\u2718]\s*/, '').replace(/\s+/g, ' ').trim(); };
  var vsData = function (sec) {
    var table = sec.querySelector('table');
    if (table) {
      var th = $all('tr:first-child th', table);
      if (th.length !== 3 || !/gl?owth|growth/i.test(th[1].textContent)) return null;
      return {
        src: table.closest('.table-wrapper') || table,
        heads: th.map(function (x) { return x.textContent.trim(); }),
        rows: $all('tr', table).filter(function (tr) { return tr.querySelectorAll('td').length === 3; })
          .map(function (tr) { return $all('td', tr).map(function (td) { return vsClean(td.textContent); }); })
      };
    }
    var lines = $all('.gt-text > div[style*="1.4fr 1fr 1fr"]', sec);
    if (lines.length < 3 || !/gl?owth|growth/i.test(lines[0].children[1] ? lines[0].children[1].textContent : '')) return null;
    var host = lines[0].parentNode;
    if ($all(':scope > div', host).length !== lines.length) return null;
    return {
      src: host,
      heads: [].map.call(lines[0].children, function (c) { return c.textContent.trim(); }),
      rows: lines.slice(1).filter(function (l) { return l.children.length === 3; })
        .map(function (l) { return [].map.call(l.children, function (c) { return vsClean(c.textContent); }); })
    };
  };
  $all('#content .gt-sec, #content .lp-section').forEach(function (sec) {
    if (sec.querySelector('.gt-vs')) return;
    var data = vsData(sec);
    if (!data) return;
    var heads = data.heads, rows = data.rows;
    if (rows.length < 2 || heads.length < 3) return;
    var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
    var card = function (side, col, title) {
      var h = '<div class="gt-vs__card gt-vs__card--' + side + '" id="gt-vs-' + side + '" role="group" aria-label="' + esc(title) + '">' +
        '<p class="gt-vs__title">' + (side === 'us' ? 'Glowth<span>.</span>' : esc(title)) + '</p><ul class="gt-vs__list">';
      rows.forEach(function (r, i) {
        h += '<li data-i="' + i + '"><span class="gt-vs__ic" aria-hidden="true"></span><span class="gt-vs__txt"><small>' + esc(r[0]) + '</small><b>' + esc(r[col]) + '</b></span></li>';
      });
      return h + '</ul></div>';
    };
    var box = document.createElement('div');
    box.className = 'gt-vs';
    box.innerHTML =
      '<div class="gt-vs__switch" role="group" aria-label="Compare">' +
        '<button type="button" aria-pressed="true" aria-controls="gt-vs-us" data-side="us">Glowth<span>.</span></button>' +
        '<button type="button" aria-pressed="false" aria-controls="gt-vs-them" data-side="them">' + esc(heads[2]) + '</button></div>' +
      '<div class="gt-vs__board" data-show="us">' + card('them', 2, heads[2]) +
        '<span class="gt-vs__badge" aria-hidden="true">VS</span>' + card('us', 1, 'Glowth') + '</div>';
    var wrap = data.src;
    wrap.parentNode.insertBefore(box, wrap);
    wrap.classList.add('gt-vs__src');
    sec.classList.add('gt-vs-on');

    var board = box.querySelector('.gt-vs__board');
    var btns = $all('.gt-vs__switch button', box);
    btns.forEach(function (b) {
      b.addEventListener('click', function () {
        board.setAttribute('data-show', b.getAttribute('data-side'));
        btns.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      });
    });
    var items = $all('.gt-vs__list li', box);
    var hot = function (i) { items.forEach(function (li) { li.classList.toggle('is-hot', li.getAttribute('data-i') === i); }); };
    items.forEach(function (li) {
      li.addEventListener('pointerenter', function () { hot(li.getAttribute('data-i')); });
    });
    board.addEventListener('pointerleave', function () { hot(null); });
    if ('IntersectionObserver' in window && !reduce) {
      var io = new IntersectionObserver(function (es) {
        es.forEach(function (e) { if (e.isIntersecting) { box.classList.add('is-in'); io.disconnect(); } });
      }, { threshold: 0.25 });
      io.observe(box);
    } else box.classList.add('is-in');
  });

  // ----- Cities: an editorial index. The three cities with pages are large numbered rows (name, areas, link);
  // the other emirates follow as one quiet line of names. Same links and words as before. -----
  $all('.gt-sec--cities').forEach(function (sec) {
    var grid = sec.querySelector('.gt-grid--cards');
    if (!grid || grid.classList.contains('gt-cidx')) return;
    var n = 0;
    $all(':scope > .gt-cell', grid).forEach(function (c) {
      if (c.querySelector('a.gt-city')) {
        c.classList.add('gt-cidx__big');
        var body = c.querySelector('.gt-ibox__body');
        if (body) body.setAttribute('data-n', pad(++n));
      } else {
        c.classList.add('gt-cidx__small');
      }
    });
    grid.classList.add('gt-cidx');
    sec.classList.add('gt-cidx-on');
  });

  // ----- Industries: a row of photo panels; the open one widens and shows its title, line and arrow.
  // Phones: a row of photo cards that swipes sideways. -----
  var INDUSTRY_PHOTOS = {
    '/arabic-beauty-salon/': '/images/2026/08/beauty-salons-marketing.jpg',
    '/russian-beauty-salon/': '/images/2026/08/Beauty-Studio-Marketing.jpg',
    '/korean-beauty-salon/': '/images/2026/08/Aesthetic-Skin-Clinics-Marketing.jpg',
    '/hair-salons/': '/images/2026/08/salon-stylist-hair-color-service.jpg',
    '/ladies-salon-marketing/': '/images/2026/08/Spa-Wellness-Marketing.jpg'
  };
  var INDUSTRY_ORDER = Object.keys(INDUSTRY_PHOTOS).map(function (k) { return INDUSTRY_PHOTOS[k]; });
  $all('.gt-sec--industries').forEach(function (sec) {
    var grid = sec.querySelector('.gt-grid--cards');
    if (!grid) return;
    var rows = $all(':scope > .gt-cell', grid);
    rows.forEach(function (row, i) {
      var a = row.querySelector('a.gt-ibox');
      if (!a) return;
      var n = document.createElement('span');
      n.className = 'gt-ind__n';
      n.setAttribute('aria-hidden', 'true');
      n.textContent = pad(i + 1);
      a.insertBefore(n, a.firstChild);
      // by the card's link, or by its place in the row when the cards link elsewhere (e.g. all to the free audit)
      var src = INDUSTRY_PHOTOS[a.getAttribute('href')] || INDUSTRY_ORDER[i % INDUSTRY_ORDER.length];
      if (src) {
        row.setAttribute('data-photo', src);
        var img = document.createElement('img');
        img.className = 'gt-ind__thumb';
        img.src = src;
        var t = a.querySelector('.gt-ibox__t');
        img.alt = t ? t.textContent.trim() + ' marketing' : '';
        img.loading = 'lazy';
        img.decoding = 'async';
        a.insertBefore(img, n.nextSibling);
      }
    });
    // expanding photo panels: the open one shows its title, line and arrow; hover, focus or a tap opens another
    sec.classList.add('gt-ind--panels');
    rows.forEach(function (row, i) {
      row.classList.toggle('is-open', i === 0);
      function open() { rows.forEach(function (r) { r.classList.toggle('is-open', r === row); }); }
      row.addEventListener('pointerenter', open);
      row.addEventListener('focusin', open);
    });
  });

  // ----- Why niche wins: each number rolls into place digit by digit, like an odometer -----
  if (!reduce && 'IntersectionObserver' in window) {
    var odos = $all('.gt-sec--niche .gt-list b').filter(function (b) { return /\d/.test(b.textContent); });
    var oio = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (!e.isIntersecting) return;
        oio.unobserve(e.target);
        $all('.gt-odo__reel', e.target).forEach(function (r, i) {
          r.style.transitionDelay = (i * 0.12) + 's';
          r.style.transform = 'translateY(' + (-r.getAttribute('data-d')) + 'em)';
        });
      });
    }, { threshold: 0.5 });
    odos.forEach(function (b) {
      var txt = b.textContent.trim(), html = '<span class="gt-odo__sr">' + txt + '</span><span aria-hidden="true" class="gt-odo">';
      txt.split('').forEach(function (ch) {
        if (/\d/.test(ch)) {
          html += '<span class="gt-odo__d"><span class="gt-odo__reel" data-d="' + ch + '"><span>0</span><span>1</span><span>2</span><span>3</span><span>4</span><span>5</span><span>6</span><span>7</span><span>8</span><span>9</span></span></span>';
        } else {
          html += ch === ' ' ? '&nbsp;' : ch.replace(/[<>&]/g, '');
        }
      });
      b.innerHTML = html + '</span>';
      // each reel sized by a hidden copy of its own digit, so "100" never opens up, whatever font is loaded
      $all('.gt-odo__d', b).forEach(function (d) {
        var ph = document.createElement('span');
        ph.className = 'gt-odo__ph';
        ph.textContent = d.firstChild.getAttribute('data-d');
        d.insertBefore(ph, d.firstChild);
      });
      oio.observe(b);
    });
  }

  // ----- Industries, cities, guides: a light follows the pointer -----
  if (window.matchMedia('(hover: hover)').matches) {
    $all('.gt-sec--cities .gt-grid--cards > .gt-cell, .gt-sec--posts .gt-grid--cards > .gt-cell').forEach(function (cell) {
      cell.classList.add('gt-glow');
      cell.addEventListener('pointermove', function (e) {
        var r = cell.getBoundingClientRect();
        cell.style.setProperty('--mx', (e.clientX - r.left) + 'px');
        cell.style.setProperty('--my', (e.clientY - r.top) + 'px');
      });
    });
  }

  // ----- Closing call to action: very large words drift behind it -----
  $all('.gt-sec--cta').forEach(function (sec) {
    var m = document.createElement('div');
    m.className = 'gt-cta-mq';
    m.setAttribute('aria-hidden', 'true');
    var run = '<span>More bookings</span><i>✦</i><span>Fuller calendars</span><i>✦</i><span>Glowth</span><i>✦</i>';
    m.innerHTML = '<div>' + run + run + '</div>';
    sec.insertBefore(m, sec.firstChild);
  });

  // ----- Closing call to action: buttons lean towards the pointer -----
  if (!reduce && window.matchMedia('(hover: hover)').matches) {
    $all('.gt-sec--cta .gt-btn').forEach(function (btn) {
      btn.classList.add('gt-magnet');
      btn.addEventListener('pointermove', function (e) {
        var r = btn.getBoundingClientRect();
        var x = (e.clientX - r.left - r.width / 2) * 0.25, y = (e.clientY - r.top - r.height / 2) * 0.35;
        btn.style.transform = 'translate(' + x.toFixed(1) + 'px,' + y.toFixed(1) + 'px)';
      });
      btn.addEventListener('pointerleave', function () { btn.style.transform = ''; });
    });
  }
})();
