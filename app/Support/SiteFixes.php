<?php

namespace App\Support;

use App\Models\Page;
use App\Models\PageSection;
use App\Models\SchemaBlock;
use App\Models\Setting;
use App\Services\Activity;
use App\Services\OgCards;
use App\Services\Slugs;
use Illuminate\Support\Facades\DB;

/**
 * One-off content fixes that every copy of the site needs (local and live), run by a migration.
 * Each step checks what is there first, so running it twice, or on a database without the page, changes nothing.
 */
class SiteFixes
{
    public const PRIVACY_OLD = '/privacy-policy-2/';

    public const PRIVACY_NEW = '/privacy-policy/';

    /** Round 2 re-test (Dec 2026): the privacy page at /privacy-policy/, and Terms of Service only in the footer */
    public static function round2(): void
    {
        self::renamePrivacyPage();
        self::termsOutOfHeaderMenu();
        Settings::forget();
        ContentVersion::bump();
    }

    /**
     * The home page's sections in the order of the SEO review (Dec 2026): what we do first (services, "find your fix",
     * the three service stories), then how and why, then who and where, then guides, FAQ and the audit.
     * Sections are named by key; any section not listed keeps its place after these.
     */
    public const HOME_ORDER = [
        'section-1',      // hero, H1
        'section-2',      // trust row
        'section-3',      // industries ticker
        'section-6',      // services grid
        'find-your-fix',  // problem → service
        'section-7',      // service 01: SEO
        'section-8',      // service 02: paid ads
        'section-9',      // service 03: AI booking
        'section-10',     // revenue calculator
        'how-it-works',   // 5 steps
        'section-16',     // why niche wins
        'section-12',     // Glowth vs a typical agency
        'section-4',      // who we serve
        'section-5',      // industries
        'section-17',     // where we work
        'section-15',     // insights & guides
        'section-18',     // FAQs
        'free-audit',     // the audit form
        'section-19',     // last call to action
    ];

    public static function homeOrder(): void
    {
        $page = Page::where('path', '/')->first();
        if ($page && self::reorder($page, self::HOME_ORDER)) {
            ContentVersion::bump();
        }
    }

    /**
     * Service pages (Dec 2026): one selling order on every page. The problem first, then the owner's own numbers
     * (the interactive tool), what is included and how it works, the questions owners ask, the process and the
     * timeline, then the comparison and the proof (before → after, case study, reviews) right before the FAQ,
     * and the audit form last so the page ends on the call to action. Sections not listed keep their place after these.
     */
    private const SERVICE_STANDARD = ['hero', 'nav', 's0', 's1', 'band', 's2', 's3', 's7', 's4', 's8', 's5', 's6', 's10', 's11', 'lp-form'];

    public const SERVICE_ORDER = [
        '/seo-for-beauty-salons-clinics/' => [
            'hero', 'nav',
            's0',      // the invisible clinic problem
            's3',      // keyword opportunity explorer (interactive)
            'band',    // free audit
            's2',      // the four pillars
            's4',      // three battlegrounds
            's9',      // questions owners ask
            's5',      // the 5-step method
            's12',     // how SEO work starts (first 30 days)
            's6',      // timeline, month by month
            's1',      // the growth curve
            's10',     // Glowth vs a generic SEO company
            's8',      // before → after
            's7',      // what we work toward
            's13',     // FAQs
            'lp-form', // the audit form
        ],
        '/google-ads-for-beauty/' => [
            'hero', 'nav', 's0', 's1', 'band', 's2', 's3', 's4', 's5', 's9', 's6', 's10', 's7', 's8', 's12', 'lp-form',
        ],
        '/instagram-facebook-ads-for-beauty/' => self::SERVICE_STANDARD,
        '/social-media-management-for-beauty/' => self::SERVICE_STANDARD,
        '/websites-landing-pages-for-beauty/' => self::SERVICE_STANDARD,
        '/reviews-reputation/' => self::SERVICE_STANDARD,
        '/ecommerce-for-beauty/' => [
            'hero', 'nav', 's0', 's1', 'band', 's2', 's3', 's4', 's8', 's5', 's9', 's6', 's7', 's11', 'lp-form',
        ],
        '/ai-appointment-booking-bot/' => [
            'hero', 'nav',
            's0',      // every missed message is a missed booking
            's2',      // 30-second leak check (interactive)
            'band',    // free demo
            's1',      // from "hi" to booked
            's9',      // everything included
            's6',      // every channel
            's7',      // integrations
            's4',      // built for your business
            's8',      // a real 24 hours
            's10',     // how the machine works
            's11',     // why WhatsApp-first wins
            's12',     // questions owners ask
            's3',      // with vs without the bot
            's14',     // vs receptionist vs nothing
            's15',     // before → after
            's13',     // case study
            's18',     // reviews
            's5',      // cost of missed enquiries (calculator, right before the plans)
            's16',     // plans & pricing
            's19',     // FAQs
            'lp-form', // the demo form
        ],
    ];

    public static function serviceOrder(): void
    {
        $changed = false;
        foreach (self::SERVICE_ORDER as $path => $order) {
            $page = Page::where('path', $path)->first();
            if ($page && self::reorder($page, $order)) {
                self::reorderNav($page);
                $changed = true;
            }
            if ($page) {
                $changed = self::alternateBackgrounds($page) || $changed;
            }
        }
        if ($changed) {
            ContentVersion::bump();
        }
    }

    /**
     * Copy-paste slips on the service pages (Dec 2026, owner's OK): another page's button, form title or kicker,
     * the AI bot's before → after intro on other pages, and stray commas. [path, section key or '*', find, replace];
     * a find starting with '#' is a regular expression. Each runs only while the old text is there.
     */
    public const SERVICE_COPY = [
        // ecommerce: its own before → after, demo buttons, knowledge hub kicker
        ['/ecommerce-for-beauty/', 's6', 'What the bot changes, ', 'What the store changes, '],
        ['/ecommerce-for-beauty/', 's6', 'once the AI receptionist goes live.', 'once the store goes live.'],
        ['/ecommerce-for-beauty/', 's8', '<span class="lp-kicker">Who we serve</span>', '<span class="lp-kicker">Owner&apos;s knowledge hub</span>'],
        ['/ecommerce-for-beauty/', 'nav', '<a href="#s8">Who we serve</a>', '<a href="#s8">Owner&apos;s knowledge hub</a>'],
        ['/ecommerce-for-beauty/', 's8', 'questions,e ', 'questions, '],
        ['/ecommerce-for-beauty/', '*', 'Get My SEO Audit — Free', 'Book My Free Demo'],
        ['/ecommerce-for-beauty/', 'hero', 'Explore My Keywords', 'See What My Shelf Could Earn'],
        // Meta ads
        ['/instagram-facebook-ads-for-beauty/', 's5', 'The improvements,, ', 'The improvements, '],
        ['/instagram-facebook-ads-for-beauty/', 's5', 'once the AI receptionist goes live.', 'once the new campaigns go live.'],
        ['/instagram-facebook-ads-for-beauty/', '*', 'Get My SEO Audit — Free', 'Get My Meta Ads Audit — Free'],
        ['/instagram-facebook-ads-for-beauty/', 'hero', 'Explore My Keywords', 'See How It Works'],
        // websites
        ['/websites-landing-pages-for-beauty/', '*', 'Get My SEO Audit — Free', 'Get My Website Audit — Free'],
        ['/websites-landing-pages-for-beauty/', '*', 'Free 48-hour Meta audit', 'Free 48-hour website audit'],
        ['/websites-landing-pages-for-beauty/', 'lp-form', 'Claim your free Meta audit', 'Claim your free website audit'],
        ['/websites-landing-pages-for-beauty/', 's11', '<span class="lp-kicker">From owners with engines running</span>', '<span class="lp-kicker">FAQs</span>'],
        // reviews & reputation
        ['/reviews-reputation/', 's5', 'The improvements,, ', 'The improvements, '],
        ['/reviews-reputation/', 's7', 'owners ask,<span', 'owners ask, <span'],
        ['/reviews-reputation/', '*', 'Get My SEO Audit — Free', 'Get My Reputation Audit — Free'],
        ['/reviews-reputation/', '*', 'Free 48-hour Meta audit', 'Free 48-hour reputation audit'],
        ['/reviews-reputation/', 'lp-form', 'Claim your free Meta audit', 'Claim your free reputation audit'],
        ['/reviews-reputation/', 's11', '<span class="lp-kicker">From owners with engines running</span>', '<span class="lp-kicker">FAQs</span>'],
        // SEO: the audit form, and the knowledge hub kicker
        ['/seo-for-beauty-salons-clinics/', 'lp-form', '#(x-icon-box-title">\s*<span>\s*)Book your live demo#', '${1}Claim your free SEO audit'],
        ['/seo-for-beauty-salons-clinics/', 'lp-form', '#(x-icon-box-description">\s*)15 minutes · free · no obligation#u', '${1}30 seconds — delivered on WhatsApp in 48h.'],
        ['/seo-for-beauty-salons-clinics/', 's9', '<span class="lp-kicker">Who we serve</span>', '<span class="lp-kicker">Owner&apos;s knowledge hub</span>'],
        ['/seo-for-beauty-salons-clinics/', 'nav', '<a href="#s9">Who we serve</a>', '<a href="#s9">Owner&apos;s knowledge hub</a>'],
        // Google Ads: "what's included", not "who we serve", over the four layers
        ['/google-ads-for-beauty/', 's2', '<span class="lp-kicker">Who we serve</span>', '<span class="lp-kicker">What&apos;s included</span>'],
        ['/google-ads-for-beauty/', 'nav', '<a href="#s2">Who we serve</a>', '<a href="#s2">What&apos;s included</a>'],
    ];

    public static function serviceCopy(): void
    {
        $changed = false;
        foreach (self::SERVICE_COPY as [$path, $key, $find, $replace]) {
            $page = Page::where('path', $path)->first();
            if (! $page) {
                continue;
            }
            $query = $page->sections();
            if ($key !== '*') {
                $query->where('key', $key);
            }
            foreach ($query->get() as $section) {
                $html = $section->html();
                $new = str_starts_with($find, '#')
                    ? (preg_replace($find, $replace, $html) ?? $html)
                    : str_replace($find, $replace, $html);
                if ($new !== $html) {
                    $section->saveRevision('before copy fix: '.$find);
                    $section->update(['content' => array_merge($section->content, ['html' => $new])]);
                    Activity::log('section.update', $section, ['text' => $find], ['text' => $replace], ltrim($path, '/').'#'.$section->key);
                    $changed = true;
                }
            }
        }
        if ($changed) {
            ContentVersion::bump();
        }
    }

    /**
     * Free audit links without query strings: /get-a-free-audit/?goal=More%20bookings becomes
     * /get-a-free-audit/#more-bookings and ?site=none becomes #no-website (read by js/pages/get-a-free-audit.js).
     * SEO tools flag parameter URLs as unfriendly, and each one was crawled as a separate page.
     */
    public static function friendlyAuditLinks(): void
    {
        $changed = false;
        foreach (PageSection::where('content', 'like', '%free-audit%')->get() as $section) {
            $html = (string) $section->html();
            $new = preg_replace_callback(
                '#(/get-a-free-audit/)\?(goal=([^"\'&\#\s<>]+)|site=none)(?=["\'])#',
                fn ($m) => $m[1].'#'.($m[2] === 'site=none'
                    ? 'no-website'
                    : trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(rawurldecode($m[3]))), '-')),
                $html
            ) ?? $html;
            if ($new !== $html) {
                $section->saveRevision('before friendly free audit links');
                $section->update(['content' => array_merge($section->content, ['html' => $new])]);
                Activity::log('section.update', $section, ['text' => '/get-a-free-audit/?goal=…'], ['text' => '/get-a-free-audit/#…'], 'free audit links');
                $changed = true;
            }
        }
        if ($changed) {
            ContentVersion::bump();
        }
    }

    /** Sorts a page's sections by key; any key not listed keeps its place after the listed ones. True when it moved something */
    private static function reorder(Page $page, array $order): bool
    {
        $sections = $page->sections()->orderBy('sort_order')->get();
        $before = $sections->pluck('key')->all();
        $rank = array_flip($order);
        $sorted = $sections->sortBy(fn ($s, $i) => [$rank[$s->key] ?? count($rank), $i])->values();
        if ($sorted->pluck('key')->all() === $before) {
            return false;
        }
        foreach ($sorted as $i => $section) {
            $section->update(['sort_order' => ($i + 1) * 10]);
        }
        Activity::log('section.reorder', $page, ['order' => $before], ['order' => $sorted->pluck('key')->all()]);

        return true;
    }

    /**
     * After the move, white and blush sections alternate again: the light sections (not the dark case study, the band
     * or the form) take turns, starting white. Only the lp-section--soft class in each opening tag changes.
     */
    private static function alternateBackgrounds(Page $page): bool
    {
        $changed = false;
        $soft = false;
        foreach ($page->sections()->orderBy('sort_order')->get() as $section) {
            $html = $section->html();
            if (! preg_match('#^(\s*<section class=")(lp-section\b[^"]*)"#', $html, $m) || str_contains($m[2], 'lp-section--dark')) {
                continue;
            }
            $classes = array_values(array_diff(preg_split('/\s+/', $m[2]), ['lp-section--soft']));
            if ($soft) {
                array_splice($classes, 1, 0, 'lp-section--soft');
            }
            $soft = ! $soft;
            $new = $m[1].implode(' ', $classes).'"';
            if ($new !== $m[0]) {
                $section->update(['content' => array_merge($section->content, ['html' => substr_replace($html, $new, 0, strlen($m[0]))])]);
                $changed = true;
            }
        }

        return $changed;
    }

    /** The "On this page" links follow the sections: each <li><a href="#key"> moves with its section */
    private static function reorderNav(Page $page): void
    {
        $nav = $page->sections()->where('key', 'nav')->first();
        if (! $nav) {
            return;
        }
        $html = $nav->html();
        if (! preg_match('#(<ul>\s*)((?:<li><a href="\#[^"]+">.*?</a></li>\s*)+)(</ul>)#s', $html, $m)) {
            return;
        }
        preg_match_all('#<li><a href="\#([^"]+)">.*?</a></li>#s', $m[2], $items, PREG_SET_ORDER);
        $rank = array_flip($page->sections()->orderBy('sort_order')->pluck('key')->all());
        $sorted = collect($items)->sortBy(fn ($it, $i) => [$rank[$it[1]] ?? PHP_INT_MAX, $i])->values();
        preg_match('#\n([ \t]*)<li>#', $m[2], $indent);
        $tail = substr($m[2], strlen(rtrim($m[2])));
        $new = str_replace($m[0], $m[1].$sorted->pluck(0)->implode("\n".($indent[1] ?? '')).$tail.$m[3], $html);
        if ($new !== $html) {
            $nav->update(['content' => array_merge($nav->content, ['html' => $new])]);
        }
    }

    /** Home sections hidden for now (kept, so the MCP toggle_section_visibility tool can bring them back) */
    public const HOME_HIDDEN = [
        'section-4', // "Who we serve": the industry photo cards (Dec 2026, owner's request)
    ];

    public static function hideHomeSections(): void
    {
        $page = Page::where('path', '/')->first();
        if (! $page) {
            return;
        }
        foreach ($page->sections()->whereIn('key', self::HOME_HIDDEN)->where('is_visible', true)->get() as $section) {
            $section->update(['is_visible' => false]);
            Activity::log('section.visibility', $section, null, ['is_visible' => false], 'home#'.$section->key);
        }
        ContentVersion::bump();
    }

    public static function renamePrivacyPage(): void
    {
        $page = Page::where('path', self::PRIVACY_OLD)->first();
        if ($page) {
            $page->slug = trim(self::PRIVACY_NEW, '/');
            $page->path = self::PRIVACY_NEW;
            $page->save();
            // the old address answers with a 301 (an older /privacy-policy/ → -2 redirect is removed by this)
            Slugs::redirectRenamed(self::PRIVACY_OLD, self::PRIVACY_NEW);
            $page->loadMissing('seo');
            if ($page->seo) {
                $page->seo->update(array_filter([
                    'canonical' => $page->seo->canonical === self::PRIVACY_OLD ? self::PRIVACY_NEW : null,
                    'og_url' => $page->seo->og_url === self::PRIVACY_OLD ? self::PRIVACY_NEW : null,
                ]));
            }
            // the page's own address inside its JSON-LD
            foreach (SchemaBlock::where('schemable_type', Page::class)->where('schemable_id', $page->id)->get() as $block) {
                $block->update(['json' => self::relink($block->json)]);
            }
            app(OgCards::class)->refreshIfCard($page);
        }

        // Links in page sections and posts
        foreach (['page_sections' => 'content', 'posts' => 'content'] as $table => $column) {
            foreach (DB::table($table)->where($column, 'like', '%privacy-policy-2%')->get(['id', $column]) as $row) {
                DB::table($table)->where('id', $row->id)->update([$column => self::relink($row->$column)]);
            }
        }
        // Links in the settings (footer columns)
        foreach (Setting::where('value', 'like', '%privacy-policy-2%')->get() as $setting) {
            $setting->value = json_decode(self::relink(json_encode($setting->value)), true);
            $setting->save();
        }
    }

    public static function termsOutOfHeaderMenu(): void
    {
        $menu = Setting::where('key', 'nav_menu')->first();
        if (! $menu || ! is_array($menu->value)) {
            return;
        }
        $kept = array_values(array_filter($menu->value, fn ($item) => ($item['url'] ?? '') !== '/terms-of-service/'));
        if (count($kept) !== count($menu->value)) {
            $before = $menu->value;
            $menu->value = $kept;
            $menu->save();
            Activity::log('settings.update', $menu, ['nav_menu' => $before], ['nav_menu' => $kept], 'nav_menu');
        }
    }

    /** The old privacy address → the new one, written plainly or JSON-escaped */
    public static function relink(string $text): string
    {
        return str_replace([self::PRIVACY_OLD, self::json(self::PRIVACY_OLD)], [self::PRIVACY_NEW, self::json(self::PRIVACY_NEW)], $text);
    }

    private static function json(string $path): string
    {
        return str_replace('/', '\\/', $path);
    }
}
