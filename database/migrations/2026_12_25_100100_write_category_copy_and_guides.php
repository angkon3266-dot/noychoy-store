<?php

use App\Models\Category;
use App\Models\Collection;
use App\Models\Guide;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/**
 * The words search engines were missing: a title and description for each
 * stocked category, and the first five buying guides (owner, 25 Dec 2026:
 * "do whatever's necessary to rank this site").
 *
 * Only empty boxes are filled, so anything typed in the admin stays. The copy
 * is about this shop's own pieces: it runs only where the moissanite category
 * exists, never on another shop's install. No prices, which would go stale.
 */
return new class extends Migration
{
    /** slug => [SEO title, SEO description (160 at most), description on the page (500 at most)] */
    private const CATEGORIES = [
        'rings' => [
            'Rings for Women in Bangladesh',
            'Shop rings for women in Bangladesh: adjustable cocktail rings, 925 silver, moissanite and gemstone rings. Cash on delivery nationwide.',
            'Rings for every budget, from colourful cubic zirconia cocktail rings to 925 sterling silver set with moissanite, moonstone and moss agate. Each page names the stone, the metal and the sizes in stock, and adjustable rings are marked, so you know what you are buying before you order.',
        ],
        'fashion-ring' => [
            'Fashion & Cocktail Rings for Women',
            'Statement cocktail rings with cubic zirconia, rose quartz and pearl, plated in rhodium, platinum or antique gold. Cash on delivery in Bangladesh.',
            'Statement rings for parties, weddings and gifts. Most are set with cubic zirconia on a brass base, plated in rhodium, platinum tone or antique gold. Keep them dry and away from perfume and the finish will last longer.',
        ],
        '925-silver-ring' => [
            '925 Silver Rings for Women in Bangladesh',
            '925 sterling silver rings set with moissanite, moonstone and moss agate. See the size and price of each ring. Cash on delivery across Bangladesh.',
            'Rings in 925 sterling silver, which is 92.5% pure silver, set with moissanite, moonstone or moss agate. Silver suits everyday wear and can be polished bright again when it darkens. Check the sizes on each page before you order.',
        ],
        'gemstone-rings' => [
            'Gemstone Rings in Bangladesh',
            'Gemstone rings with stones named on every page, so you know exactly what you are buying. Order online with cash on delivery across Bangladesh.',
            'Rings chosen for the stone. Natural stones differ a little from piece to piece in colour and pattern, so yours may not match the photo exactly. That is how a natural stone looks.',
        ],
        'earrings' => [
            'Earrings for Women in Bangladesh',
            'Shop studs, hoops, drops and bridal earrings in cubic zirconia, pearl and moissanite. Cash on delivery all over Bangladesh.',
            'Studs and huggies for every day, long drops for parties, and full pieces for holud, weddings and Eid. Most are cubic zirconia, many with pearl, on a gold or rhodium plated base. For earrings to keep on daily, see the moissanite studs in 925 silver.',
        ],
        'statement-earrings' => [
            'Statement & Party Earrings for Women',
            'Statement earrings for weddings, holud, Eid and parties: cubic zirconia and pearl drops in gold and rhodium finishes. Cash on delivery in Bangladesh.',
            'Earrings meant to be noticed: chandelier and teardrop styles, floral clusters and pearl drops with cubic zirconia. Wear them with a saree, lehenga or salwar kameez and keep the necklace light, or skip it.',
        ],
        'bracelet' => [
            'Bracelets for Women in Bangladesh',
            'Bracelets for women with cubic zirconia: tennis, heart-cut and baguette designs you can wear alone or stacked. Cash on delivery across Bangladesh.',
            'Bracelets with cubic zirconia stones, from a simple tennis line for daily wear to coloured pieces for parties. Wear one alone or stack it with bangles. A soft cloth after wearing keeps the stones bright.',
        ],
        'premium-statement-bracelet' => [
            'Tennis Bracelets in Bangladesh',
            'Tennis bracelets in Bangladesh with round, heart and baguette cut cubic zirconia. See prices and photos, and pay cash on delivery nationwide.',
            'A tennis bracelet is a single flexible line of stones, each set on its own. These are cubic zirconia in round, heart and baguette cuts, clear or coloured. They are a favourite gift, because one suits almost any outfit.',
        ],
        'necklace' => [
            'Necklace & Earring Sets in Bangladesh',
            'Necklace sets for women with matching earrings, in cubic zirconia and pearl. For weddings, receptions and parties. Cash on delivery in Bangladesh.',
            'Necklaces that come with matching earrings, so the whole look is ready. Choose clear stones for a white or gold outfit, or purple, pink and yellow to pick up the colour of your saree. For a fine everyday pendant, see our moissanite necklaces.',
        ],
        'premium-statement-necklace' => [
            'Bridal Necklace Sets in Bangladesh',
            'Bridal necklace and earring sets with cubic zirconia and pearl for akd, wedding and reception. See today\'s prices. Cash on delivery in Bangladesh.',
            'Bridal sets of necklace and earrings for the akd, wedding and reception. The stones are cubic zirconia, some with pearl, in gold or silver tones. Order at least a week before your date, so there is time to try the set with your outfit.',
        ],
        'moissanites' => [
            'Moissanite Jewellery in Bangladesh',
            'Moissanite rings, earrings and necklaces set in 925 sterling silver. See sizes, stone details and prices. Cash on delivery all over Bangladesh.',
            'Moissanite is a lab-grown gemstone, harder than any common jewellery stone except diamond, with more coloured fire than a diamond has. Ours is set in rhodium plated 925 sterling silver, and each page gives the stone\'s size. It is not a diamond, and we never sell it as one.',
        ],
        'moissanite-rings' => [
            'Moissanite Rings in Bangladesh: Price & Sizes',
            'Moissanite rings in 925 sterling silver for engagements and gifts. See today\'s price, stone size and ring sizes. Cash on delivery in Bangladesh.',
            'Moissanite rings in rhodium plated 925 sterling silver, made for engagements, anniversaries and daily wear. The stone is hard enough to wear every day. Each page lists the stone size and the ring sizes in stock or on pre-order.',
        ],
        'moissanite-earrings' => [
            'Moissanite Earrings & Studs in Bangladesh',
            'Moissanite studs and drop earrings, D colour and VVS1, in 925 sterling silver. Compare sizes and prices. Cash on delivery across Bangladesh.',
            'Moissanite studs and drops in rhodium plated 925 sterling silver. The stones are D colour and VVS1 clarity, and each page gives the size of the stone in every earring, so you can choose between a small daily stud and a larger solitaire.',
        ],
        'moissanite-necklaces' => [
            'Moissanite Necklaces & Pendants in Bangladesh',
            'Moissanite pendant necklaces in 925 sterling silver, with stone size and chain length listed. Cash on delivery all over Bangladesh.',
            'Fine moissanite pendants on a 925 sterling silver chain, rhodium plated for a bright white shine. The chain is 41 cm with a 5 cm extension, so it sits at the collarbone or a little lower.',
        ],
        'jewellery-for-her' => [
            'Jewellery Gifts for Her in Bangladesh',
            'Jewellery gifts for her in 925 silver and moissanite: studs, drops and pendants for a birthday or anniversary. Cash on delivery in Bangladesh.',
            'Gifts for a wife, sister, mother or friend: moissanite studs, drops and pendants in 925 sterling silver. Studs, drops and pendants need no ring size, so there is nothing to guess.',
        ],
        'women-jewelry' => [
            'Pearl & Cubic Zirconia Earrings for Women',
            'Pearl drops, floral studs and sparkling hoops for women, set with cubic zirconia. Order online with cash on delivery across Bangladesh.',
            'Pearl drops, floral studs and hoops with cubic zirconia, picked for office days, dawats and family events.',
        ],
    ];

    /** Collections whose SEO boxes were empty: slug => [SEO title, SEO description]. */
    private const COLLECTIONS = [
        'pearl-edit' => ['Pearl Earrings in Bangladesh', 'Pearl earrings for women, from everyday studs to bridal drops. Order online with cash on delivery across Bangladesh.'],
        'the-pearl-edit' => ['Pearl Jewellery for Women', 'Pearl jewellery for women: bridal sets, drop earrings and studs with pearl and cubic zirconia. Cash on delivery in Bangladesh.'],
        'bridal-festive' => ['Bridal & Holud Earrings in Bangladesh', 'Bridal earrings for weddings, holud and Eid, with cubic zirconia and pearl. Order online with cash on delivery across Bangladesh.'],
        'everyday-earrings' => ['Everyday Earrings: Studs, Hoops & Huggies', 'Light studs, huggies and hoops for office, campus and daily wear. Order online with cash on delivery across Bangladesh.'],
        'party-drops' => ['Party Drop Earrings for Women', 'Colourful drop earrings with cubic zirconia for dawat, parties and evenings out. Cash on delivery all over Bangladesh.'],
    ];

    /** slug => [title, SEO title, short answer, category] in the order they are listed. */
    private const GUIDES = [
        'moissanite-vs-diamond' => ['Moissanite vs diamond: what is the difference?', 'Moissanite vs Diamond: The Real Difference', 'Moissanite is a lab-grown gemstone made of silicon carbide, not a diamond. It is almost as hard, shows more rainbow fire, and costs far less.', 'moissanites'],
        'moissanite-price-in-bangladesh' => ['Moissanite price in Bangladesh', 'Moissanite Price in Bangladesh Today', 'The price depends on the size and number of stones, the metal and the setting. This guide lists today\'s price of every moissanite piece we sell in 925 silver.', 'moissanites'],
        'ring-size-guide-bangladesh' => ['How to find your ring size at home', 'Ring Size Guide: Measure at Home in mm', 'Wrap a strip of paper round your finger, mark where it meets, and measure it in millimetres. Then match that number to our size chart.', 'rings'],
        'cubic-zirconia-vs-moissanite' => ['Cubic zirconia vs moissanite: which should you buy?', 'Cubic Zirconia vs Moissanite', 'Choose cubic zirconia for big, colourful party pieces at the lowest price. Choose moissanite for a ring or studs you will wear every day.', 'earrings'],
        '925-silver-meaning-and-care' => ['What is 925 silver, and how do you care for it?', '925 Silver: Meaning, Checks & Care', '925 silver is 92.5% pure silver, mixed with a little copper for strength. It can darken with time, and a wash and a soft cloth bring the shine back.', '925-silver-ring'],
    ];

    public function up(): void
    {
        if (! Category::where('slug', 'moissanites')->exists()) {
            return;
        }

        foreach (self::CATEGORIES as $slug => [$title, $meta, $text]) {
            $this->fill(Category::where('slug', $slug)->first(), ['meta_title' => $title, 'meta_description' => $meta, 'description' => $text]);
        }
        foreach (self::COLLECTIONS as $slug => [$title, $meta]) {
            $this->fill(Collection::where('slug', $slug)->first(), ['meta_title' => $title, 'meta_description' => $meta]);
        }

        $position = 0;
        foreach (self::GUIDES as $slug => [$title, $seoTitle, $summary, $category]) {
            Guide::firstOrCreate(['slug' => $slug], [
                'title' => $title,
                'summary' => $summary,
                'body' => trim(file_get_contents(database_path('content/guides/'.$slug.'.html'))),
                'category_id' => Category::where('slug', $category)->value('id'),
                'is_published' => true,
                'position' => ++$position,
                'meta_title' => $seoTitle,
            ]);
        }

        Cache::forget('sitemap.xml.v4');
    }

    public function down(): void
    {
        // The words now belong to the owner, who may have edited them.
    }

    private function fill(Category|Collection|null $page, array $copy): void
    {
        $empty = array_filter($copy, fn ($column) => blank($page?->{$column}), ARRAY_FILTER_USE_KEY);
        if ($page && $empty) {
            $page->update($empty);
        }
    }
};
