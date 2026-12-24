<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Support\Retheme\Fixups;
use App\Support\Retheme\SectionConverter;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** php artisan site:retheme and App\Support\Retheme\SectionConverter */
class RethemeTest extends TestCase
{
    private function words(string $html): string
    {
        $html = preg_replace('#<svg\b.*?</svg>#s', '', $html);

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** @return string[] */
    private function hrefs(string $html): array
    {
        preg_match_all('#href="([^"]*)"#', $html, $m);
        $links = array_unique($m[1]);
        sort($links);

        return $links;
    }

    public function test_widgets_become_theme_markup_with_the_same_words_and_links(): void
    {
        $html = <<<'HTML'
<div class="x-element k-1111111 c-flex c-con-boxed c-con c-parent" id="services"><div class="c-con-inner">
<div class="x-element k-2222222 w w-heading"><span class="x-heading-title v2-kicker">Our Services</span></div>
<div class="x-element k-3333333 w w-heading"><h2 class="x-heading-title">Marketing <span style="color:#c6f432">that books</span></h2></div>
<div class="x-element k-4444444 w w-text-editor">Short intro.</div>
<div class="x-element k-5555555 c-con-full c-flex c-con c-child">
 <div class="x-element k-6666666 c-con-full c-flex c-con c-child"><div class="x-element k-7777777 w w-icon-box"><div class="x-icon-box-wrapper"><div class="x-icon-box-icon"><span class="x-icon"><svg viewBox="0 0 1 1"><path d="M0"/></svg></span></div><div class="x-icon-box-content"><h3 class="x-icon-box-title"><span>SEO</span></h3><p class="x-icon-box-description">Rank first.</p></div></div></div></div>
 <div class="x-element k-8888888 c-con-full c-flex c-con c-child"><div class="x-element k-9999999 w w-icon-box"><div class="x-icon-box-wrapper"><a class="glowth-card-link" href="/google-ads-for-beauty/"><div class="x-icon-box-content"><p class="x-icon-box-title"><span>Ads</span></p><p class="x-icon-box-description">Pay back.</p></div></a></div></div></div>
 <div class="x-element k-aaaaaaa c-con-full c-flex c-con c-child"><div class="x-element k-abababa w w-heading"><p class="x-heading-title">Audit</p></div><div class="x-element k-bbbbbbb w w-button"><a class="x-button" href="/get-a-free-audit/"><span class="x-button-content-wrapper"><span class="x-button-text">Free audit</span></span></a></div></div>
</div>
<div class="x-element k-ccccccc w w-accordion"><div class="x-accordion"><div class="x-accordion-item"><div class="x-tab-title" data-tab="1"><a class="x-accordion-title">Question?</a></div><div class="x-tab-content" data-tab="1"><p>Answer.</p></div></div></div></div>
</div></div>
HTML;
        $out = (new SectionConverter)->withBackgrounds([], [], ['k-5555555' => 'row'])->convert($html, 1);

        $this->assertSame($this->words($html), $this->words($out));
        $this->assertSame($this->hrefs($html), $this->hrefs($out));
        $this->assertStringNotContainsString('x-element', $out);
        $this->assertStringStartsWith('<section class="gt-sec" id="services">', $out);
        $this->assertStringContainsString('<p class="gt-kicker">Our Services</p>', $out);
        $this->assertStringContainsString('<h2 class="gt-h2">Marketing <span class="hl">that books</span></h2>', $out);
        $this->assertStringContainsString('<div class="gt-grid gt-grid--cards" style="--n:3">', $out);
        $this->assertStringContainsString('<h3 class="gt-ibox__t">SEO</h3>', $out);
        $this->assertStringContainsString('<a class="gt-ibox gt-ibox--link" href="/google-ads-for-beauty/">', $out);
        $this->assertStringContainsString('<a class="gt-btn gt-btn--primary" href="/get-a-free-audit/"><span>Free audit</span></a>', $out);
        // Kept as it was, so public/js/site.js still opens it
        $this->assertStringContainsString('<div class="gt-raw gt-raw--accordion"><div class="x-accordion">', $out);
    }

    public function test_boxes_the_old_layout_stacked_stay_stacked(): void
    {
        $html = '<div class="x-element k-1000000 c-con c-parent"><div class="x-element k-2000000 c-con c-child">'
            .'<div class="x-element k-3000000 c-con c-child"><div class="x-element k-3100000 w w-heading"><p class="x-heading-title">One</p></div></div>'
            .'<div class="x-element k-4000000 c-con c-child"><div class="x-element k-4100000 w w-heading"><p class="x-heading-title">Two</p></div></div>'
            .'</div></div>';

        $stacked = (new SectionConverter)->withBackgrounds([], [], ['k-1000000' => 'column'])->convert($html, 0);
        $side = (new SectionConverter)->withBackgrounds([], [], ['k-2000000' => 'row'])->convert($html, 0);

        $this->assertStringNotContainsString('gt-grid', $stacked);
        $this->assertStringContainsString('gt-grid', $side);
    }

    public function test_the_older_section_markup_is_converted_and_its_columns_sit_side_by_side(): void
    {
        $col = fn ($k, $t) => '<div class="x-column x-col-50 x-element k-'.$k.'"><div class="w-wrap k-populated">'
            .'<div class="x-element k-'.$k.'1 w w-heading"><h3 class="x-heading-title">'.$t.'</h3></div></div></div>';
        $html = '<section class="x-section x-top-section x-element k-5e00001 x-section-boxed"><div class="x-container x-column-gap-default">'
            .$col('5e00002', 'Left').$col('5e00003', 'Right')
            .'</div></section>';
        $widget = '<div class="x-element k-5e00004 w w-html"><section class="mock"><p>Keep</p></section></div>';
        $html = str_replace('</div></section>', '</div>'.$widget.'</section>', $html);

        $out = (new SectionConverter)->withBackgrounds([], [], ['k-5e00004' => 'column'])->convert($html, 2);

        $this->assertStringNotContainsString('x-section', $out);
        $this->assertStringContainsString('<div class="gt-grid', $out);
        $this->assertStringContainsString('<h3 class="gt-h3">Left</h3>', $out);
        // A <section> inside an HTML widget keeps its closing tag
        $this->assertStringContainsString('<section class="mock"><p>Keep</p></section>', $out);
    }

    public function test_old_colours_and_fonts_change_only_in_styles(): void
    {
        $html = "<style>.x{color:#7C3AED;font-family:'Space Grotesk',sans-serif}</style>"
            ."<div class='glx' style='background:linear-gradient(90deg,#FF2E7E,#7c3aed);font-family: Inter, sans-serif'>"
            .'<p style="color:#c6f432">#7c3aed stays in text</p></div>';

        $out = \App\Support\Retheme\Retint::html($html);

        $this->assertSame(
            '<style>.x{color:#c9195f;font-family:Playfair Display,sans-serif}</style>'
            ."<div class='glx' style='background:linear-gradient(90deg,#d81b60,#c9195f);font-family: Lato, sans-serif'>"
            .'<p style="color:#ff8fb8">#7c3aed stays in text</p></div>',
            $out
        );
    }

    public function test_comparison_tables_get_labels_for_the_phone_layout(): void
    {
        $html = '<table><thead><tr><th></th><th>Glowth<span class="gt-dot">.</span></th><th>Typical Agency</th></tr></thead>'
            .'<tbody><tr><td>AI bot</td><td class="green">✓ Included</td><td class="red">✗ Not offered</td></tr></tbody></table>';

        $out = Fixups::tables($html);

        $this->assertStringContainsString('<td>AI bot</td><td data-label="Glowth" class="green">✓ Included</td><td data-label="Typical Agency" class="red">✗ Not offered</td>', $out);
        $this->assertSame($out, Fixups::tables($out));
    }

    public function test_a_select_whose_first_option_repeats_its_label_says_select_one(): void
    {
        $html = '<label for="f1" class="x-field-label"> Biggest challenge right now? </label><div class="x-select-wrapper"><select name="a" id="f1" required>'
            .'<option value="Biggest challenge right now?">Biggest challenge right now?</option><option value="Ads">Ads</option></select></div>'
            .'<label for="f2">Service</label><select id="f2"><option value="Botox">Botox</option></select>'
            .'<label for="f3" class="x-field-label x-screen-only">Budget</label><select id="f3"><option value="Budget">Budget</option></select>';

        $out = Fixups::selects($html);

        $this->assertStringContainsString('<select name="a" id="f1" required><option value="" disabled selected>Select one</option><option value="Ads">Ads</option>', $out);
        $this->assertStringContainsString('<label for="f1" class="x-field-label"> Biggest challenge right now? </label>', $out);
        $this->assertStringContainsString('<select id="f2"><option value="Botox">Botox</option>', $out);
        // With a hidden label the first option is the field's only visible name
        $this->assertStringContainsString('<select id="f3"><option value="Budget">Budget</option>', $out);
    }

    public function test_view_more_links_name_their_card(): void
    {
        $html = '<div class="gt-cell"><h3 class="gt-ibox__t">Google Ads</h3><a class="gt-btn" href="/google-ads-for-beauty/"><span>View More →</span></a></div>'
            .'<div class="gt-cell"><p class="gt-tt">SEO &amp; Maps</p><a class="gt-btn" href="/seo/"><span>View More →</span></a></div>';

        $out = Fixups::moreLinks($html);

        $this->assertStringContainsString('<a class="gt-btn" href="/google-ads-for-beauty/" aria-label="View more about Google Ads"><span>View More →</span></a>', $out);
        $this->assertStringContainsString('aria-label="View more about SEO &amp; Maps"', $out);
        $this->assertSame($out, Fixups::moreLinks($out));
    }

    public function test_widget_text_is_at_least_12px_and_its_colours_pass_aa(): void
    {
        $css = \App\Support\Retheme\Retint::css('.a{font-size:10px}.b{font:600 11.5px/1.2 Inter}.c{font-size:.65rem}.d{font-size:0}.e{font-size:14px}'
            .'.wa{background:#1FAF55}.note{color:#8a8287}.ok{color:#0ba05f}.light{color:#A7A2B6}');

        $this->assertStringContainsString('.a{font-size:12px}', $css);
        $this->assertStringContainsString('font:600 12px/1.2', $css);
        $this->assertStringContainsString('.c{font-size:.75rem}', $css);
        $this->assertStringContainsString('.d{font-size:0}', $css);
        $this->assertStringContainsString('.e{font-size:14px}', $css);
        $this->assertStringContainsString('.wa{background:#0f7a3a}', $css);
        $this->assertStringContainsString('.note{color:#6f686d}', $css);
        $this->assertStringContainsString('.ok{color:#087a48}', $css);
        // the light grey is text on dark mock-ups: it stays
        $this->assertStringContainsString('.light{color:#A7A2B6}', $css);
    }

    public function test_links_that_went_nowhere_get_the_page_they_name(): void
    {
        $html = '<p><a style="color: #c9195f;" href="#">Industries</a> / Day Spas</p>'
            .'<a class="gt-btn gt-btn--primary" href="#"><span>Get My SEO Audit — Free</span></a>'
            .'<p><a href="#">Privacy Policy</a><a href="#">Terms of Service</a></p>'
            .'<h3>Negative reviews: the response is the reputation</h3><p>Text</p>'
            .'<a class="x-button x-button-link x-size-sm" href="#"> <span class="x-button-content-wrapper"> <span class="x-button-text">Read more +</span> </span> </a>'
            .'<h3>Followers don&#039;t pay rent — bookings do</h3><div class="lp-actions"><a href="#" class="lp-btn lp-btn--soft">Read more +<svg></svg></a></div>'
            .'<div class="sl" id="adSl"> <a href="#">Prices &amp; Offers</a> <a href="#">Find Us</a> </div>'
            .'<a class="x-button x-button-link x-size-sm" href="#"> <span class="x-button-content-wrapper"> <span class="x-button-text">Cost query = buying query</span> </span> </a>'
            .'<a class="wa-btn" href="#" id="waBackup" target="_blank">Chat</a>'
            .'<a href="#">About</a><a href="#">Something unknown</a>';

        $out = Fixups::deadLinks($html, 'day-spas');

        $this->assertStringContainsString('<a style="color: #c9195f;" href="/industries/">Industries</a>', $out);
        $this->assertStringContainsString('href="/get-a-free-audit/"><span>Get My SEO Audit — Free</span>', $out);
        $this->assertStringContainsString('<a href="/privacy-policy/">Privacy Policy</a><a href="/terms-of-service/">Terms of Service</a>', $out);
        $this->assertStringContainsString('<a class="x-button x-button-link x-size-sm" href="/salon-bad-review-response-templates/">', $out);
        $this->assertStringContainsString('<a href="/salon-instagram-ads-cost-dubai/" class="lp-btn lp-btn--soft">Read more +', $out);
        $this->assertStringContainsString('<div class="sl" id="adSl"> <span>Prices &amp; Offers</span> <span>Find Us</span> </div>', $out);
        $this->assertStringContainsString('<span class="x-button x-button-link x-size-sm"> <span class="x-button-content-wrapper"> <span class="x-button-text">Cost query = buying query</span> </span> </span>', $out);
        $this->assertStringContainsString('<a class="wa-btn" href="https://wa.me/971588979925" id="waBackup"', $out);
        $this->assertStringContainsString('<a href="/about-us/">About</a>', $out);
        // only on the page it was found on, and an unknown link is left for a person to decide
        $this->assertStringContainsString('<a href="#">About</a>', Fixups::deadLinks('<a href="#">About</a>', 'home'));
        $this->assertStringContainsString('<a href="#">Something unknown</a>', $out);
        $this->assertSame($out, Fixups::deadLinks($out, 'day-spas'));
    }

    public function test_homepage_fixes_from_the_ui_audit(): void
    {
        $chip = '<div class="gt-actions"><span class="gt-badge">Botox Dubai</span></div>';
        $html = '<th>Growth</th><a href="#" class="button">Unlock</a>'
            .'<p class="gt-ibox__t">AED 6.20</p>'.$chip."\n".'<p class="gt-ibox__t">38× ROAS</p>'.$chip."\n".'<p class="gt-ibox__t">+72 bookings</p>'.$chip
            .'<p class="gt-kicker">Where we work</p>'."\n".'<p class="gt-tt">Dubai &amp; <span class="hl">all Emirates</span></p>'
            .'<figure class="gt-media"><img src="/a.jpg" alt=""></figure>'."\n".'<div class="gt-stack">'."\n".'<p class="gt-tt">SEO</p>'."\n"
            .'<p class="gt-tt">The Local SEO Checklist</p>'."\n".'<div class="gt-text"><p>21 steps</p></div>'
            .'<div class="gt-stack"><p class="gt-tt">yourclinic.ae</p><p class="gt-tt">Laser Hair Removal</p><div class="gt-text"><p>4.9</p></div>';

        $out = Fixups::apply($html, 'home');

        $this->assertStringContainsString('<th>Glowth<span class="gt-dot">.</span></th>', $out);
        $this->assertStringContainsString('<a href="/get-a-free-audit/" class="button">Unlock</a>', $out);
        $this->assertSame(1, substr_count($out, 'Botox Dubai'));
        $this->assertStringContainsString('<p class="gt-ibox__t">AED 6.20</p>'.$chip, $out);
        $this->assertStringContainsString('<h2 class="gt-tt">Dubai &amp; <span class="hl">all Emirates</span></h2>', $out);
        $this->assertStringContainsString('<p class="gt-tt">SEO</p>'."\n".'<h3 class="gt-tt">The Local SEO Checklist</h3>', $out);
        // A search-results mock-up is not a list of titles
        $this->assertStringContainsString('<p class="gt-tt">Laser Hair Removal</p>', $out);
        // Other pages keep their own markup
        $this->assertStringContainsString('<th>Growth</th>', Fixups::apply($html, 'dubai'));
    }

    public function test_link_less_buttons_are_chat_bubbles_and_dark_sections_stay_dark(): void
    {
        $btn = fn ($t) => '<div class="x-element k-'.substr(md5($t), 0, 7).' w w-button"><a class="x-button"><span class="x-button-text">'.$t.'</span></a></div>';
        $html = '<div class="x-element k-dddddd1 c-con c-parent">'.$btn('Hi!').$btn('Hello, when?').'</div>';

        $out = (new SectionConverter)->withBackgrounds([], ['k-dddddd1' => true])->convert($html, 3);

        $this->assertStringContainsString('gt-sec--ink', $out);
        $this->assertStringContainsString('<div class="gt-chat"><p class="gt-bubble">Hi!</p><p class="gt-bubble">Hello, when?</p></div>', $out);
    }

    public function test_legal_pages_become_a_title_and_a_column_of_text(): void
    {
        $converter = new SectionConverter;

        $this->assertSame(
            "<section class=\"gt-sec gt-sec--hero gt-sec--title\">\n<div class=\"gt-wrap\">\n<h1 class=\"gt-h1\">Terms</h1>\n</div>\n</section>\n",
            $converter->convert('<header class="entry-header h-no-thumbnail"> <h1 class="entry-title">Terms</h1> </header>', 0)
        );
        $body = $converter->convert('<div class="h-blocks-layout entry-content clear"><h2 class="p-block-heading">1. Agreement</h2><p class="p-block-paragraph">Text.</p></div>', 1);
        $this->assertStringContainsString('<div class="gt-text gt-prose"><h2>1. Agreement</h2><p>Text.</p></div>', $body);
    }

    public function test_markup_without_page_builder_widgets_is_left_alone(): void
    {
        $html = '<section class="lp-section"><div class="lp-wrap"><h2>Hi</h2></div></section>';

        $this->assertSame($html, (new SectionConverter)->convert($html, 0));
    }

    public function test_the_command_rethemes_a_page_and_restore_puts_it_back(): void
    {
        $page = Page::where('slug', 'beauty-salons')->with('sections')->firstOrFail();
        $before = $page->sections->mapWithKeys(fn ($s) => [$s->id => $s->html()])->all();
        $assets = $page->assets;
        $words = $this->words(implode(' ', $before));

        Artisan::call('site:retheme', ['--page' => ['beauty-salons']]);

        $page->refresh()->load('sections');
        $this->assertSame('gt', $page->assets['theme']);
        $this->assertNotContains('/css/pages/beauty-salons.css', $page->assets['styles'] ?? []);
        $this->assertSame($words, $this->words($page->sections->map->html()->implode(' ')));
        $html = $this->get('/beauty-salons/')->assertOk()->getContent();
        $this->assertStringContainsString('gt-themed', $html);
        $this->assertSame(1, substr_count($html, '<h1'));

        Artisan::call('site:retheme', ['--page' => ['beauty-salons'], '--restore' => true]);

        $page->refresh()->load('sections');
        $this->assertSame($assets, $page->assets);
        $this->assertSame($before, $page->sections->mapWithKeys(fn ($s) => [$s->id => $s->html()])->all());
    }

    public function test_home_city_cards_link_to_published_city_pages_and_sections_get_their_layout_class(): void
    {
        $cards = '<section class="gt-sec gt-sec--ink">'."\n".'<div class="gt-wrap">'."\n".'<p class="gt-kicker">Where we work</p>'
            .'<div class="gt-grid gt-grid--cards" style="--n:6">'
            .'<div class="gt-cell"><div class="gt-ibox"><div class="gt-ibox__body"><p class="gt-ibox__t">Dubai</p><div class="gt-ibox__d">Marina</div></div></div></div>'
            .'<div class="gt-cell"><div class="gt-ibox"><div class="gt-ibox__body"><p class="gt-ibox__t">Fujairah</p><div class="gt-ibox__d">Corniche</div></div></div></div>'
            .'</div></div></section>';
        $out = Fixups::home($cards);

        $this->assertStringContainsString('<section class="gt-sec gt-sec--ink gt-sec--cities">', $out);
        $this->assertStringContainsString('style="--n:4"', $out);
        $dubai = Page::where('path', '/dubai/')->where('status', 'published')->exists();
        $this->assertSame($dubai, str_contains($out, '<a class="gt-ibox gt-ibox--link gt-city" href="/dubai/">'));
        $this->assertStringNotContainsString('href="/fujairah/"', $out);
        $this->assertSame($out, Fixups::home($out));

        $faq = Fixups::home('<section class="gt-sec"><h2 class="gt-h2">FAQs about Beauty salons marketing agency</h2></section>');
        $this->assertStringContainsString('<h2 class="gt-h2">Beauty salon &amp; clinic marketing <span class="hl">FAQs</span></h2>', $faq);
    }
}
