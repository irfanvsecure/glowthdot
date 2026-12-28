<?php

namespace Tests\Feature;

use Tests\TestCase;

class PageSpeedTest extends TestCase
{
    private function pageHead(string $uri): string
    {
        return explode('</head>', $this->get($uri)->assertOk()->getContent())[0];
    }

    public function test_head_loads_one_local_stylesheet_and_no_google_fonts(): void
    {
        $head = $this->pageHead('/');

        preg_match_all("#<link rel='stylesheet'[^>]*href='([^']+)'#", $head, $sheets);
        $this->assertCount(1, $sheets[1]);
        $this->assertMatchesRegularExpression('#^/css/bundle/[0-9a-f]{16}\.css$#', $sheets[1][0]);
        $this->assertFileExists(public_path($sheets[1][0]));
        $this->assertStringNotContainsString('fonts.googleapis.com', $head);
        $this->assertStringNotContainsString('<style', $head);
    }

    public function test_bundle_keeps_the_cascade_order_and_the_mobile_media_query(): void
    {
        preg_match("#href='(/css/bundle/[^']+)'#", $this->pageHead('/'), $m);
        $css = file_get_contents(public_path($m[1]));

        // The page's own stylesheet first, then the site-wide files from the layout
        $order = array_map(fn ($needle) => strpos($css, $needle), [
            '/* /css/pages/home.css */',
            '/* /css/site.css */',
            '/* /css/site-align.css */',
            '/* /css/home-polish.css */',
            '/* /css/home-v2.css */',
            '/* /css/v2.css */',
        ]);
        $this->assertNotContains(false, $order);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);

        $this->assertStringContainsString("@font-face{font-family: 'Inter'", $css);
        // minified: no indentation or line breaks inside rules, no other comments
        $this->assertStringNotContainsString("{\n", $css);
        $this->assertDoesNotMatchRegularExpression('#/\*(?! /[^*\s]+\.css \*/)#', $css);
        // The phone-only base styles keep their media query
        $this->assertStringContainsString('@media (max-width:767px){', $css);
    }

    public function test_css_minifier_keeps_strings_urls_and_selector_spaces(): void
    {
        $css = (new \App\Support\PageSpeed)->minifyCss("/* note */\na :hover , b > c {\n  content: \"a  ;  b\";\n  background: url( 'x y.png' );\n  width: calc(100% - 2px);\n}\n");
        $this->assertSame("a :hover,b>c{content: \"a  ;  b\";background: url( 'x y.png' );width: calc(100% - 2px)}\n", $css);
    }

    public function test_grid_counts_and_the_icon_sprite_have_no_inline_style(): void
    {
        $html = $this->get('/')->getContent();
        $this->assertStringNotContainsString('style="--n:', $html);
        $this->assertStringNotContainsString('style="position:absolute"', $html);
        $out = (new \App\Support\PageSpeed)->optimize('<html><head></head><body><div class="gt-grid gt-grid--cards" style="--n:5"><p style="color:red">x</p></div><ul style="--n:3;"></ul></body></html>');
        $this->assertStringContainsString('<div class="gt-grid gt-grid--cards gt-n-5">', $out);
        $this->assertStringContainsString('<ul class="gt-n-3">', $out);
        // other inline styles are left alone
        $this->assertStringContainsString('<p style="color:red">', $out);
    }

    public function test_https_responses_send_hsts(): void
    {
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->assertFalse($this->get('http://localhost/')->headers->has('Strict-Transport-Security'));
    }

    public function test_google_tag_manager_follows_the_gtm_id_setting(): void
    {
        \App\Support\Settings::set('gtm_id', 'GTM-TEST123');
        \App\Support\ContentVersion::bump();
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString("'gtm.start'", $html);
        $this->assertStringContainsString("'dataLayer','GTM-TEST123')", $html);
        $this->assertStringContainsString("w.addEventListener('load'", $html); // its script waits for the page to load
        $this->assertStringContainsString('ns.html?id=GTM-TEST123', $html);

        \App\Support\Settings::set('gtm_id', '"><script>bad');
        \App\Support\ContentVersion::bump();
        $this->assertStringNotContainsString('googletagmanager', $this->get('/')->getContent());
    }

    public function test_free_audit_links_have_no_query_strings(): void
    {
        \App\Support\SiteFixes::friendlyAuditLinks();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('#href="/get-a-free-audit/\?#', $html);
        $this->assertStringContainsString('href="/get-a-free-audit/#more-bookings"', $html);
        $this->assertStringContainsString('href="/get-a-free-audit/#no-website"', $html);
    }

    public function test_footer_email_and_tag_manager_frame_are_not_plain(): void
    {
        \App\Support\Settings::set('gtm_id', 'GTM-TEST123');
        \App\Support\ContentVersion::bump();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString(strtolower((string) setting('email')), $html);
        $this->assertStringContainsString('&#109;&#97;&#105;&#108;&#116;&#111;&#58;', $html);
        $this->assertStringNotContainsString('style="display:none', $html);
    }

    public function test_hero_image_and_fonts_are_requested_early(): void
    {
        $head = $this->pageHead('/');
        $bundle = strpos($head, 'glowth-bundle-css');

        $hero = strpos($head, '<link rel="preload" href="/images/2026/07/photo-1522337660859-02fbefca4702.jpg" as="image" fetchpriority="high">');
        $font = strpos($head, '<link rel="preload" href="/fonts/playfair-latin-core.woff2" as="font" type="font/woff2" crossorigin>');
        $this->assertNotFalse($hero);
        $this->assertNotFalse($font);
        $this->assertLessThan($bundle, $hero);
        $this->assertLessThan($bundle, $font);
        $this->assertFileExists(public_path('/fonts/playfair-latin-core.woff2'));
    }

    public function test_home_hero_photo_is_in_the_page_before_scripts_run(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#id="bg"[^>]*>\s*<div class="gh-bg gh-bg--early" aria-hidden="true"><div class="slideshow__slide is-on"><img src="/images/2026/07/photo-1522337660859-02fbefca4702.jpg" alt="" fetchpriority="high"></div></div>#', $html);
        $this->assertStringNotContainsString('gh-bg--early', $this->get('/about-us/')->getContent());
    }

    public function test_logo_offers_only_1x_and_2x_files(): void
    {
        $html = $this->get('/')->getContent();

        preg_match('#class="gt-logo"[^>]*><img[^>]*srcset="([^"]+)"#', $html, $m);
        $this->assertSame(
            '/images/2026/07/cropped-glowth-logo-transparent-205x48.png 205w, /images/2026/07/cropped-glowth-logo-transparent-410x95.png 410w',
            $m[1]
        );
        $this->assertFileExists(public_path('/images/2026/07/cropped-glowth-logo-transparent-410x95.png'));
    }
}
