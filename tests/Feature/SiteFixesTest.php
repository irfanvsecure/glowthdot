<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Redirect;
use App\Support\SiteFixes;
use Tests\TestCase;

class SiteFixesTest extends TestCase
{
    public function test_the_privacy_page_moves_and_terms_leave_the_header_menu(): void
    {
        $this->get('/privacy-policy/')->assertRedirect('http://localhost/privacy-policy-2/');

        SiteFixes::round2();
        SiteFixes::round2(); // a second run changes nothing

        $page = Page::where('path', '/privacy-policy/')->firstOrFail();
        $this->assertSame('privacy-policy', $page->slug);
        $this->assertSame('/privacy-policy/', $page->seo->canonical);
        $this->get('/privacy-policy/')->assertOk()->assertDontSee('privacy-policy-2');
        $this->get('/privacy-policy-2/')->assertStatus(301)->assertRedirect('http://localhost/privacy-policy/');
        $this->assertFalse(Redirect::where('from_path', '/privacy-policy/')->exists());

        $menu = collect(setting('nav_menu'))->pluck('url');
        $this->assertNotContains('/terms-of-service/', $menu);
        $this->assertContains('/faq/', $menu);
        $home = $this->get('/')->assertOk();
        $home->assertDontSee('class="gt-menu__link">Terms of Service', false);
        $home->assertSee('<a href="/terms-of-service/">Terms of Service</a>', false);
        $home->assertSee('<a href="/privacy-policy/">Privacy Policy</a>', false);
    }

    public function test_the_home_sections_follow_the_seo_order(): void
    {
        SiteFixes::homeOrder();
        SiteFixes::homeOrder(); // a second run changes nothing

        $keys = \App\Models\Page::where('path', '/')->first()->sections()->orderBy('sort_order')->pluck('key')->all();
        $this->assertSame(SiteFixes::HOME_ORDER, array_slice($keys, 0, count(SiteFixes::HOME_ORDER)));

        $html = $this->get('/')->assertOk()->getContent();
        $at = fn (string $text) => strpos($html, $text);
        $this->assertLessThan($at('Find your fix'), $at('Digital Marketing Services for Salons and Clinics'));
        $this->assertLessThan($at('FAQs about Beauty salons'), $at('Beauty marketing knowledge, free to steal'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_service_pages_follow_the_selling_order(): void
    {
        SiteFixes::serviceOrder();
        SiteFixes::serviceOrder(); // a second run changes nothing

        foreach (SiteFixes::SERVICE_ORDER as $path => $order) {
            $page = Page::where('path', $path)->first();
            if (! $page) {
                continue;
            }
            $keys = $page->sections()->orderBy('sort_order')->pluck('key')->all();
            $listed = array_values(array_intersect($order, $keys));
            $this->assertSame($listed, array_slice($keys, 0, count($listed)), $path);

            $html = $this->get($path)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, '<h1'), $path);
            // the audit form closes the page, after the FAQ
            $this->assertGreaterThan(strpos($html, 'lp-section--faq'), strpos($html, 'data-lp-final'), $path);
            // no two light sections in a row share a background
            preg_match_all('#<section class="(lp-section\b[^"]*)"#', $html, $m);
            $light = array_values(array_filter($m[1], fn ($c) => ! str_contains($c, 'lp-section--dark')));
            foreach ($light as $i => $c) {
                $this->assertSame($i % 2 === 1, str_contains($c, 'lp-section--soft'), $path.' #'.$i);
            }
        }
    }

    public function test_hidden_home_sections_leave_the_page(): void
    {
        $home = \App\Models\Page::where('path', '/')->first();
        $section = $home->sections()->where('key', 'section-4')->first();
        $text = 'Grow Your Business';
        $this->get('/')->assertSee($text, false);

        SiteFixes::hideHomeSections();

        $this->assertFalse($section->fresh()->is_visible);
        $this->get('/')->assertOk()->assertDontSee($text, false);
    }
}
