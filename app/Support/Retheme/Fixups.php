<?php

namespace App\Support\Retheme;

/**
 * Markup fixes made while a section is rebuilt (site:retheme), from the homepage UI audit of Dec 2026.
 * Words, numbers and link targets stay as they are, except where the audit asked for a fix by name.
 *
 * Every page: comparison tables get data-label cells (they stack as cards on phones), a select whose
 * first option only repeats its label gets "Select one", and "View More →" links say which card they open.
 * Home only: see home().
 */
class Fixups
{
    public static function apply(string $html, string $slug): string
    {
        if (in_array($slug, ['home', ''], true)) {
            $html = self::home($html);
        }

        // the privacy page moved to /privacy-policy/ (App\Support\SiteFixes); the original markup still has the old address
        return self::moreLinks(self::selects(self::tables(self::deadLinks(\App\Support\SiteFixes::relink($html), $slug))));
    }

    /** Each body cell of a table with a header row gets its column's header as data-label */
    public static function tables(string $html): string
    {
        return preg_replace_callback('#<table\b.*?</table>#is', function ($m) {
            $table = $m[0];
            if (! preg_match('#<thead\b.*?</thead>#is', $table, $head)) {
                return $table;
            }
            preg_match_all('#<th\b[^>]*>(.*?)</th>#is', $head[0], $th);
            // "Glowth." in the header reads "Glowth: ✓ Yes" on a card
            $labels = array_map(fn ($t) => rtrim(trim(html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5)), '.'), $th[1]);

            return preg_replace_callback('#<tbody\b.*?</tbody>#is', fn ($body) => preg_replace_callback('#<tr\b.*?</tr>#is', function ($tr) use ($labels) {
                $i = 0;

                return preg_replace_callback('#<td\b(?![^>]*data-label)([^>]*)>#i', function ($td) use (&$i, $labels) {
                    $label = $labels[$i++] ?? '';

                    return $label === '' ? $td[0] : '<td data-label="'.e($label).'"'.$td[1].'>';
                }, $tr[0]);
            }, $body[0]), $table);
        }, $html);
    }

    /** A first option that repeats the field's visible label ("Biggest challenge right now?") becomes an empty "Select one" */
    public static function selects(string $html): string
    {
        return preg_replace_callback('#<label\b[^>]*\bfor="([^"]+)"[^>]*>(.*?)</label>(.*?<select\b[^>]*\bid="\1"[^>]*>\s*)<option value="([^"]*)">([^<]*)</option>#is', function ($m) {
            $label = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5));
            $option = trim(html_entity_decode($m[5], ENT_QUOTES | ENT_HTML5));
            // A hidden label (x-screen-only) leaves the first option as the only visible name of the field: it stays
            if ($label === '' || $label !== $option || str_contains(substr($m[0], 0, strpos($m[0], '>')), 'x-screen-only')) {
                return $m[0];
            }

            $old = '<option value="'.$m[4].'">'.$m[5].'</option>';

            return substr($m[0], 0, -strlen($old)).'<option value="" disabled selected>Select one</option>';
        }, $html);
    }

    /** "View More →" links name the card they belong to, for screen readers */
    public static function moreLinks(string $html): string
    {
        $title = null;

        return preg_replace_callback(
            '#<(h[1-6]|p)\b[^>]*class="[^"]*\b(?:gt-ibox__t|gt-h3|gt-tt)\b[^"]*"[^>]*>(.*?)</\1>|<a\b(?![^>]*aria-label)([^>]*)>(\s*<span>\s*View More\s*(?:→|&rarr;)\s*</span>\s*)</a>#is',
            function ($m) use (&$title) {
                if (($m[1] ?? '') !== '') {
                    $title = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5)));

                    return $m[0];
                }
                if (! $title) {
                    return $m[0];
                }

                return '<a'.$m[3].' aria-label="'.e('View more about '.$title).'">'.$m[4].'</a>';
            },
            $html
        );
    }

    /**
     * Links that went nowhere (href="#"), from the round 2 re-test: each gets the page it names. "Read more +"
     * buttons under a card (their text is already all shown) point to the blog guide on the same subject.
     *
     * @var array<string, array<string, string>> page slug ('*' = any page) => [link text => href]
     */
    private const DEAD_LINKS = [
        '*' => [
            'Industries' => '/industries/',
            'Book a Free Consultation' => '/get-a-free-audit/',
            'Get My SEO Audit — Free' => '/get-a-free-audit/',
            'See Our Services' => '/services/',
            'Privacy Policy' => '/privacy-policy/',
            'Terms of Service' => '/terms-of-service/',
        ],
        'day-spas' => [
            'AI Booking Bot' => '/ai-appointment-booking-bot/',
            'SEO for Beauty' => '/seo-for-beauty-salons-clinics/',
            'Google Ads' => '/google-ads-for-beauty/',
            'Day Spas' => '/day-spas/',
            'Medical Spas' => '/medical-spas/',
            'Skin Care Clinics' => '/skin-care-clinics/',
            'About' => '/about-us/',
            'Contact' => '/contact-us/',
        ],
    ];

    /** "Read more +" under a card, by the card's heading => the guide on that subject */
    private const READ_MORE = [
        'Aftercare kits: the easiest ecommerce win in beauty' => '/salon-ecommerce-beauty-products/',
        'Payments, delivery & the UAE checkout reality' => '/salon-ecommerce-beauty-products/',
        'Creative that stops the beauty scroll' => '/salon-instagram-ads-cost-dubai/',
        'From DM to deposit: where campaigns win or die' => '/salon-whatsapp-booking-leak/',
        'Negative reviews: the response is the reputation' => '/salon-bad-review-response-templates/',
        'One shoot day, a month of content' => '/salon-content-ideas-30-days/',
        'Followers don\'t pay rent — bookings do' => '/salon-instagram-ads-cost-dubai/',
        'Your website is your best receptionist — train it like one' => '/salon-website-conversion-fixes/',
        'Landing pages for clinics: one page, one treatment, one job' => '/clinic-website-conversion-dha/',
    ];

    public static function deadLinks(string $html, string $slug): string
    {
        if (! str_contains($html, 'href="#"')) {
            return $html;
        }
        $map = (self::DEAD_LINKS[$slug] ?? []) + self::DEAD_LINKS['*'];

        // Links named by their text
        $html = preg_replace_callback('#<a\b([^>]*?)\bhref="\#"([^>]*)>((?:(?!</a>).)*)</a>#s', function ($m) use ($map) {
            $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5)));
            $href = $map[$text] ?? null;

            return $href ? '<a'.$m[1].'href="'.$href.'"'.$m[2].'>'.$m[3].'</a>' : $m[0];
        }, $html);

        // "Read more +": the guide on the subject of the heading above it
        $out = '';
        $heading = null;
        foreach (preg_split('#(<h[1-6]\b[^>]*>.*?</h[1-6]>|<a\b[^>]*\bhref="\#"[^>]*>(?:(?!</a>).)*Read more \+(?:(?!</a>).)*</a>)#s', $html, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            if (preg_match('#^<h[1-6]\b#', $part)) {
                $heading = trim(html_entity_decode(strip_tags($part), ENT_QUOTES | ENT_HTML5));
            } elseif (str_starts_with($part, '<a') && str_contains($part, 'Read more +') && isset(self::READ_MORE[$heading])) {
                $part = preg_replace('#href="\#"#', 'href="'.self::READ_MORE[$heading].'"', $part, 1);
            }
            $out .= $part;
        }
        $html = $out;

        // Ad mock-up sitelinks and chips: labels, not links
        $html = preg_replace_callback('#(<div class="sl" id="adSl">)(.*?)(</div>)#s', fn ($m) => $m[1].preg_replace('#<a href="\#">(.*?)</a>#s', '<span>$1</span>', $m[2]).$m[3], $html);
        $html = preg_replace('#<a class="(x-button x-button-link[^"]*)" href="\#">(\s*<span class="x-button-content-wrapper">\s*<span class="x-button-text">Cost query = buying query</span>\s*</span>\s*)</a>#s', '<span class="$1">$2</span>', $html);
        // Thank-you screen: the WhatsApp link the script fills in starts as the plain chat link
        $html = str_replace('<a class="wa-btn" href="#" id="waBackup"', '<a class="wa-btn" href="https://wa.me/971588979925" id="waBackup"', $html);

        return $html;
    }

    /** Homepage fixes named in the audit */
    public static function home(string $html): string
    {
        // Comparison table header: the brand, with the logo's pink dot
        $html = str_replace('<th>Growth</th>', '<th>Glowth<span class="gt-dot">.</span></th>', $html);
        // Calculator button went nowhere
        $html = preg_replace('#<a href="\#"(\s+class="button")#', '<a href="/get-a-free-audit/"$1', $html);
        // Paid Ads mini-stats: the "Botox Dubai" chip belongs to the first row only
        $chip = '<div class="gt-actions"><span class="gt-badge">Botox Dubai</span></div>';
        if (substr_count($html, $chip) > 1) {
            $first = strpos($html, $chip) + strlen($chip);
            $html = substr($html, 0, $first).str_replace([$chip."\n", $chip], '', substr($html, $first));
        }
        // Section titles written as paragraphs become h2, the titles of the photo cards (blog guides) h3; same look: class gt-tt
        $html = preg_replace('#(<p class="gt-kicker">(?:(?!</p>).)*</p>\s*)<p class="gt-tt">((?:(?!</p>).)*)</p>#s', '$1<h2 class="gt-tt">$2</h2>', $html);
        $html = preg_replace('#(</figure>\s*<div class="gt-stack">\s*<p class="gt-tt">[^<]*</p>\s*)<p class="gt-tt">((?:(?!</p>).)*)</p>(\s*<div class="gt-text">)#s', '$1<h3 class="gt-tt">$2</h3>$3', $html);

        return self::homeLayout(self::homeHeadings(self::auditIntro($html)));
    }

    /**
     * Homepage headings (SEO review, Dec 2026): one H2 per section, no H2 that repeats the "agency in Dubai, Abu Dhabi
     * and Sharjah" line the cities section already carries, and card titles in the "Why niche wins" section as h3.
     */
    public static function homeHeadings(string $html): string
    {
        return str_replace([
            // Service 01-03 intro: it named the cities a second time; it now says what the three blocks below are
            '<h2 class="gt-h2"><span class="hl">Beauty Marketing Agency in Dubai, Abu Dhabi and Sharjah for </span> Salons, Spas &amp; Aesthetic Clinics</h2>',
            '<h2 class="gt-h2">Beauty industries we specialize in across the UAE. <span class="hl"></span></h2>',
            '<h2 class="gt-h2">FAQs about Beauty salons marketing agency</h2>',
            // the card's title was a second H2 in the section
            '<h2 class="gt-h2">The niche advantage, in numbers</h2>',
            '<p class="gt-tt">Salon marketing services built on real search behaviour</p>',
            '<p class="gt-tt">Aesthetic clinic marketing that respects compliance</p>',
            '<p class="gt-tt">One agency, every channel that books</p>',
        ], [
            '<h2 class="gt-h2">SEO, Ads &amp; AI Booking for <span class="hl">Salons, Spas &amp; Aesthetic Clinics</span></h2>',
            '<h2 class="gt-h2">Beauty industries we specialize in <span class="hl">across the UAE</span></h2>',
            '<h2 class="gt-h2">Beauty salon &amp; clinic marketing <span class="hl">FAQs</span></h2>',
            '<h3 class="gt-h2">The niche advantage, in numbers</h3>',
            '<h3 class="gt-tt">Salon marketing services built on real search behaviour</h3>',
            '<h3 class="gt-tt">Aesthetic clinic marketing that respects compliance</h3>',
            '<h3 class="gt-tt">One agency, every channel that books</h3>',
        ], $html);
    }

    /** City name on the homepage => the city's page; a card links only once its page is published */
    public const CITY_PAGES = [
        'Dubai' => '/dubai/',
        'Abu Dhabi' => '/abu-dhabi/',
        'Sharjah' => '/sharjah/',
        'Ajman' => '/ajman/',
        'Ras Al Khaimah' => '/ras-al-khaimah/',
        'Fujairah' => '/fujairah/',
        'Umm Al Quwain' => '/umm-al-quwain/',
    ];

    private const PIN = '<span class="gt-ibox__ic" aria-hidden="true"><svg aria-hidden="true" viewBox="0 0 384 512" xmlns="http://www.w3.org/2000/svg"><path d="M172.268 501.67C26.97 291.031 0 269.413 0 192 0 85.961 85.961 0 192 0s192 85.961 192 192c0 77.413-26.97 99.031-172.268 309.67-9.535 13.774-29.93 13.773-39.464 0zM192 272c44.183 0 80-35.817 80-80s-35.817-80-80-80-80 35.817-80 80 35.817 80 80 80z"></path></svg></span>';

    /**
     * Homepage sections get a class of their own (gt-sec--cities, --steps, --industries, --posts, --niche, --ads) so
     * theme.css can lay each one out; the city cards get a pin and link to the city's page.
     */
    public static function homeLayout(string $html): string
    {
        $named = [
            'Where we work' => 'gt-sec--cities',
            'How it works' => 'gt-sec--steps',
            'Industries we serve' => 'gt-sec--industries',
            'Insights &amp; guides' => 'gt-sec--posts',
            'Why niche wins' => 'gt-sec--niche',
            'Service 02 · Paid Ads' => 'gt-sec--ads gt-sec--chapter',
            'How we grow your beauty businesses' => 'gt-sec--chapter',
            'Service 03 · AI Appointment Booking' => 'gt-sec--chapter',
            'Our Services' => 'gt-sec--services',
            'The difference, in one table' => 'gt-sec--compare',
            'Ready when you are' => 'gt-sec--cta',
            'FAQs' => 'gt-sec--faq',
        ];
        foreach ($named as $kicker => $classes) {
            if (! str_contains($html, '<p class="gt-kicker">'.$kicker.'</p>')) {
                continue;
            }
            foreach (explode(' ', $classes) as $class) {
                if (! preg_match('#^\s*<section class="[^"]*\b'.preg_quote($class, '#').'\b#', $html)) {
                    $html = preg_replace('#^(\s*<section class="gt-sec\b[^"]*)"#', '$1 '.$class.'"', $html, 1);
                }
            }
        }

        if (str_contains($html, 'gt-sec--cities')) {
            $html = str_replace('<div class="gt-grid gt-grid--cards" style="--n:6">', '<div class="gt-grid gt-grid--cards" style="--n:4">', $html);
            $html = preg_replace_callback('#<div class="gt-ibox"><div class="gt-ibox__body"><p class="gt-ibox__t">([^<]+)</p>(<div class="gt-ibox__d">(?:(?!</div>).)*</div>)</div></div>#s', function ($m) {
                $city = $m[1];
                $path = self::CITY_PAGES[$city] ?? null;
                $live = $path && \App\Models\Page::where('path', $path)->where('status', 'published')->exists();
                if (! $live) {
                    return '<div class="gt-ibox gt-city">'.self::PIN.'<div class="gt-ibox__body"><p class="gt-ibox__t">'.$city.'</p>'.$m[2].'</div></div>';
                }

                return '<a class="gt-ibox gt-ibox--link gt-city" href="'.$path.'">'.self::PIN.'<div class="gt-ibox__body"><p class="gt-ibox__t">'.$city.'</p>'.$m[2]
                    .'<span class="gt-city__go">Salon marketing in '.$city.' <span aria-hidden="true">→</span></span></div></a>';
            }, $html);
        }

        if (str_contains($html, 'gt-sec--posts')) {
            // the guide's subject, above its title, is a label rather than a second title
            $html = preg_replace('#(</figure>\s*<div class="gt-stack">\s*)<p class="gt-tt">([^<]*)</p>#', '$1<p class="gt-cat">$2</p>', $html);
        }

        return $html;
    }

    /**
     * The free-audit section: "Why Beauty Salons Choose Glowth" sat beside the audit card on the old site; with the
     * card full width it fell below the form, under the card's own label ("Free — no strings") and with a second
     * audit button. It becomes the section's opening: its own label, the heading, the six outcomes, then the card.
     */
    public static function auditIntro(string $html): string
    {
        $why = '#\s*<div class="gt-cell">\s*<div class="gt-stack">\s*<p class="gt-kicker">Free — no strings</p>\s*(<h2 class="gt-tt">Why Beauty Salons Choose Glowth</h2>.*?</div>)\s*</div>\s*<div class="gt-actions">(?:(?!</div>).)*</div>\s*</div>#s';
        if (! str_contains($html, '<div class="gt-cell audit') || ! preg_match($why, $html, $m)) {
            return $html;
        }
        $html = str_replace($m[0], '', $html);
        $intro = "\n".'<div class="gt-cell gt-why">'."\n".'<div class="gt-stack">'."\n".'<p class="gt-kicker">Why Glowth</p>'."\n".$m[1]."\n</div>\n</div>";

        return preg_replace('#(<div class="gt-grid gt-grid--split"[^>]*>)(\s*<div class="gt-cell audit)#', '$1'.$intro.'$2', $html, 1);
    }
}
