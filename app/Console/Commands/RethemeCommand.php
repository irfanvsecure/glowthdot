<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Models\SectionRevision;
use App\Support\ContentVersion;
use App\Support\Retheme\Fixups;
use App\Support\Retheme\Retint;
use App\Support\Retheme\SectionConverter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Moves pages to the new theme (public/css/theme.css): every section's page-builder markup is
 * rebuilt as gt-* markup (App\Support\Retheme\SectionConverter) with the same words and links,
 * and the page stops loading its page-builder stylesheet.
 *
 * It reads what is live in the database at the time it runs, so run it on the server itself.
 * Every changed section keeps a revision (note "retheme"), and --restore puts the page back.
 */
class RethemeCommand extends Command
{
    protected $signature = 'site:retheme
        {--page=* : Only these page slugs (default: every page)}
        {--dry-run : Write the converted sections to --out instead of the database}
        {--out= : Folder for --dry-run output}
        {--restore : Put the pages back as they were before the retheme}';

    protected $description = 'Rebuild the pages\' sections in the new theme markup, keeping every word and link';

    private const NOTE = 'retheme';

    public function handle(SectionConverter $converter): int
    {
        $pages = Page::query()->with('sections')->orderBy('id');
        if ($slugs = $this->option('page')) {
            $pages->whereIn('slug', $slugs);
        }
        $pages = $pages->get();

        if ($this->option('restore')) {
            return $this->restore($pages);
        }

        $dry = (bool) $this->option('dry-run');
        $out = $this->option('out');
        if ($dry && ! $out) {
            $this->error('--dry-run needs --out=<folder>');

            return self::FAILURE;
        }

        foreach ($pages as $page) {
            $assets = $page->assets ?? [];
            if (($assets['theme'] ?? null) === 'gt' && ! $dry) {
                $this->line("{$page->slug}: already in the new theme");

                continue;
            }

            $css = public_path('css/pages/'.$page->slug.'.css');
            $cssText = is_file($css) ? file_get_contents($css) : '';
            $converter->withBackgrounds(SectionConverter::backgroundsFrom($cssText), SectionConverter::darkFrom($cssText), SectionConverter::directionsFrom($cssText));

            $sections = $page->sections->sortBy('sort_order')->values();
            $changed = 0;
            $writes = [];
            $keepCss = false;
            foreach ($sections as $i => $section) {
                $html = $section->html();
                $converted = $converter->convert($html, $i);
                $new = Fixups::apply(Retint::html($converted), $page->slug);
                if ($converted === $html) {
                    // Page-builder widgets inside a custom block (the service pages' lp-raw): they still need the page's stylesheet
                    $keepCss = $keepCss || str_contains($html, 'x-element');
                }
                if ($new === $html) {
                    continue;
                }
                $changed++;
                $writes[] = [$section, $new];
                if ($dry) {
                    @mkdir($out.'/'.$page->slug, 0777, true);
                    file_put_contents(sprintf('%s/%s/%02d-%d.html', $out, $page->slug, $i, $section->id), $new);
                }
            }

            if (! $dry) {
                DB::transaction(function () use ($page, $writes, $assets, $keepCss) {
                    foreach ($writes as [$section, $new]) {
                        $section->saveRevision(self::NOTE);
                        $content = $section->content;
                        $content['html'] = $new;
                        $section->content = $content;
                        $section->save();
                    }
                    $page->assets = $this->themedAssets($page->slug, $assets, $keepCss);
                    $page->save();
                });
            }
            $this->line(sprintf('%-40s %2d of %2d sections rebuilt', $page->slug, $changed, $sections->count()));
        }

        if (! $dry) {
            ContentVersion::bump();
        }

        return self::SUCCESS;
    }

    /**
     * The page-builder stylesheet of the page (unless a custom block still holds builder widgets) and the old home layers go (what is left of the builder's
     * markup inside kept widgets is styled by theme.css); the stylesheets of custom
     * blocks (…-widgets.css, location.css, service.css) and every script stay. The old list is kept
     * under "pre_theme" for --restore.
     */
    private function themedAssets(string $slug, array $assets, bool $keepCss = false): array
    {
        $new = $assets;
        $new['pre_theme'] = array_diff_key($assets, ['pre_theme' => 1]);
        $new['styles'] = array_values(array_filter(
            $assets['styles'] ?? [],
            fn ($f) => $keepCss || $f !== '/css/pages/'.$slug.'.css'
        ));
        // The page's own stylesheets in the theme's colours and fonts
        foreach (['styles', 'late_styles'] as $list) {
            if (isset($new[$list])) {
                $new[$list] = array_map([Retint::class, 'copy'], $new[$list]);
            }
        }
        unset($new['theme_styles']);
        $new['theme'] = 'gt';

        return $new;
    }

    private function restore($pages): int
    {
        foreach ($pages as $page) {
            $assets = $page->assets ?? [];
            if (! isset($assets['pre_theme'])) {
                continue;
            }
            DB::transaction(function () use ($page, $assets) {
                foreach ($page->sections as $section) {
                    $rev = SectionRevision::where('page_section_id', $section->id)
                        ->where('note', self::NOTE)->latest('id')->first();
                    if (! $rev) {
                        continue;
                    }
                    $section->saveRevision('retheme undone');
                    $section->content = $rev->content;
                    $section->save();
                }
                $page->assets = $assets['pre_theme'];
                $page->save();
            });
            $this->line("{$page->slug}: restored");
        }
        ContentVersion::bump();

        return self::SUCCESS;
    }
}
