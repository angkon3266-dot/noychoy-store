<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Guide;
use App\Models\Setting;
use App\Services\CollectionService;
use App\Support\DeliveryZone;
use App\Support\GuideLinks;
use App\Support\Seo\Meta;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * /llms.txt: the shop in one page of plain text, for AI assistants
 * (llmstxt.org). Google does not read it; it is for the assistants that do.
 *
 * Everything in it comes from settings and the catalogue, so it cannot promise
 * something the shop has stopped doing.
 */
class LlmsController extends Controller
{
    public function __invoke(CollectionService $collections)
    {
        abort_if(config('seo.robots') === 'noindex', 404);

        $text = Cache::remember('seo.llms.v2', 3600, fn () => $this->text($collections));

        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function text(CollectionService $collections): string
    {
        $days = fn (string $min, string $max, int $a, int $b) => theme($min, $a).'–'.theme($max, $b).' days';

        $out = ['# '.store_name(), ''];
        if (filled($about = trim(strip_tags((string) theme('footer_about'))))) {
            array_push($out, '> '.$this->line($about), '');
        }

        array_push($out, '## Ordering', '',
            '- Delivers across Bangladesh; prices are in Bangladeshi taka (BDT).',
            '- Payment: cash on delivery.',
        );
        // One charge for the whole country reads as one fact, not as two zones
        // that happen to cost the same.
        if (DeliveryZone::rate(true) === DeliveryZone::rate(false)) {
            array_push($out,
                '- Delivery charge: '.money(DeliveryZone::rate(true)).' everywhere in Bangladesh.',
                '- Delivery time inside Dhaka: '.$days('delivery_days_inside_min', 'delivery_days_inside_max', 1, 2).'.',
                '- Delivery time outside Dhaka: '.$days('delivery_days_min', 'delivery_days_max', 2, 4).'.',
            );
        } else {
            array_push($out,
                '- Delivery inside Dhaka: '.money(DeliveryZone::rate(true)).', '.$days('delivery_days_inside_min', 'delivery_days_inside_max', 1, 2).'.',
                '- Delivery outside Dhaka: '.money(DeliveryZone::rate(false)).', '.$days('delivery_days_min', 'delivery_days_max', 2, 4).'.',
            );
        }
        if (($return = (int) config('seo.return_days')) > 0) {
            $out[] = '- Returns: within '.$return.' days of delivery, on the terms of the [refund policy]('.route('page.refund').').';
        }

        $this->section($out, 'Categories', Category::active()->orderBy('position')->get()
            ->filter(fn ($c) => $c->shopQuery()->exists())
            ->map(fn ($c) => [$c->name, route('category.show', $c->slug), $c->description]));

        $this->section($out, 'Collections', Collection::active()->orderBy('position')->get()
            ->filter(fn ($c) => $collections->query($c)->exists())
            ->map(fn ($c) => [$c->name, route('collection.show', $c->slug), $c->description]));

        if (GuideLinks::any()) {
            $this->section($out, 'Buying guides', Guide::published()->inOrder()->get()
                ->map(fn ($g) => [$g->title, route('guide.show', $g->slug), $g->summary]));
        }

        $this->section($out, 'About and help', collect([
            ['All jewelry', route('shop'), null],
            ['About us', route('page.about'), Meta::pageDescription('about')],
            ['Contact', route('page.contact'), Meta::pageDescription('contact')],
            ['Refund policy', route('page.refund'), Meta::pageDescription('refund')],
            ['Terms', route('page.terms'), Meta::pageDescription('terms')],
            ['Every page (sitemap)', route('sitemap'), null],
        ]));

        if (filled($email = Setting::get('store_email', config('store.email')))) {
            array_push($out, '', 'Email: '.$email);
        }

        return implode("\n", $out)."\n";
    }

    /** @param  iterable<array{0:string,1:string,2:?string}>  $links */
    private function section(array &$out, string $title, iterable $links): void
    {
        $lines = [];
        foreach ($links as [$name, $url, $about]) {
            $about = $this->line((string) $about);
            $lines[] = '- ['.$name.']('.$url.')'.($about !== '' ? ': '.$about : '');
        }
        if ($lines) {
            array_push($out, '', '## '.$title, '', ...$lines);
        }
    }

    private function line(string $text): string
    {
        return Str::limit(trim(preg_replace('/\s+/u', ' ', plain_copy(strip_tags($text))) ?? ''), 200);
    }
}
