<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\OutreachMessage;
use App\Models\OutreachTemplate;
use App\Models\Product;
use App\Services\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Promotional messages sent by hand, one customer at a time (owner,
 * 2026-12-12): "From each customer's list I will be able to send them
 * promotional message from a template … specific collection link, product
 * link."
 *
 * The composer on the customer list and the customer page picks a template,
 * attaches products / collections / categories / any link, and either opens
 * the owner's own WhatsApp with the text filled in or sends an SMS through the
 * gateway. Every send is logged so the list shows who was messaged when.
 */
class OutreachController extends Controller
{
    public function templates()
    {
        return view('admin.customers.outreach-templates', [
            'templates' => OutreachTemplate::ordered(),
            'placeholders' => OutreachTemplate::PLACEHOLDERS,
            'sent' => OutreachMessage::query()
                ->selectRaw('outreach_template_id, count(*) as total')
                ->groupBy('outreach_template_id')
                ->pluck('total', 'outreach_template_id'),
        ]);
    }

    public function storeTemplate(Request $request)
    {
        $data = $this->validateTemplate($request);
        $data['position'] = (int) OutreachTemplate::max('position') + 1;
        OutreachTemplate::create($data);

        return back()->with('success', 'Template saved.');
    }

    public function updateTemplate(Request $request, OutreachTemplate $template)
    {
        $template->update($this->validateTemplate($request));

        return back()->with('success', 'Template updated.');
    }

    public function destroyTemplate(OutreachTemplate $template)
    {
        // The log keeps its copy of the text; only the link to the template goes.
        $template->delete();

        return back()->with('success', 'Template deleted.');
    }

    /** Products to attach, found by name, SKU or product number. */
    public function linkSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if ($q === '' || (mb_strlen($q) < 2 && ! ctype_digit($q))) {
            return response()->json(['results' => []]);
        }

        $products = Product::query()
            ->where('status', 'published')
            ->with('primaryImage')
            ->where(function ($w) use ($q) {
                $w->where('name', 'like', '%'.$q.'%')->orWhere('sku', 'like', '%'.$q.'%');
                if (ctype_digit($q)) {
                    $w->orWhere('serial', (int) $q);
                }
            })
            ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [$q.'%'])
            ->orderBy('name')
            ->limit(12)
            ->get();

        return response()->json([
            'results' => $products->map(fn (Product $p) => [
                'type' => 'product',
                'id' => $p->id,
                'label' => $p->name,
                'sub' => $p->serial ? '#'.$p->serial : null,
                'thumbnail' => $p->thumbnail,
                'url' => route('product.show', $p->slug),
            ])->values(),
        ]);
    }

    /** Opened WhatsApp with the message filled in — logged, the owner presses send. */
    public function logWhatsApp(Request $request, Customer $customer): JsonResponse
    {
        $data = $this->validateSend($request);

        $message = $this->log($request, $customer, 'whatsapp', 'opened', $data);

        return response()->json(['ok' => true, 'message' => 'Logged.', 'last' => $this->lastLabel($message)]);
    }

    public function sendSms(Request $request, Customer $customer, SmsService $sms): JsonResponse
    {
        $data = $this->validateSend($request);

        $ok = $sms->send($customer->phone, $data['body']);
        $message = $this->log($request, $customer, 'sms', $ok ? 'sent' : 'failed', $data);

        return response()->json([
            'ok' => $ok,
            'message' => $ok ? 'SMS sent.' : 'SMS failed — the gateway did not accept it (check Settings → SMS).',
            'last' => $this->lastLabel($message),
        ], $ok ? 200 : 422);
    }

    /**
     * Everything the composer needs that is the same on every row: the
     * templates and the collections / categories to attach. Products are
     * searched as you type instead — there are too many to send each time.
     */
    public static function composerData(): array
    {
        return [
            'templates' => OutreachTemplate::ordered()->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'body' => $t->body,
            ])->values(),
            'collections' => Collection::active()->orderBy('name')->get(['id', 'name', 'slug'])
                ->map(fn ($c) => ['type' => 'collection', 'id' => $c->id, 'label' => $c->name, 'url' => route('collection.show', $c->slug)])->values(),
            'categories' => Category::active()->orderBy('name')->get(['id', 'name', 'slug'])
                ->map(fn ($c) => ['type' => 'category', 'id' => $c->id, 'label' => $c->name, 'url' => route('category.show', $c->slug)])->values(),
            'store' => store_name(),
            'home' => url('/'),
            'searchUrl' => route('admin.customers.outreach.links'),
            'templatesUrl' => route('admin.customers.outreach.templates'),
        ];
    }

    protected function validateTemplate(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        // A browser textarea sends \r\n; keep plain \n line breaks.
        $data['body'] = str_replace(["\r\n", "\r"], "\n", $data['body']);

        return $data;
    }

    protected function validateSend(Request $request): array
    {
        abort_if(blank($request->route('customer')?->phone), 422, 'This customer has no phone number.');

        return $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'template_id' => ['nullable', 'integer', 'exists:outreach_templates,id'],
            'links' => ['nullable', 'array', 'max:20'],
            'links.*.type' => ['required', 'in:product,collection,category,custom'],
            'links.*.id' => ['nullable', 'integer'],
            'links.*.label' => ['nullable', 'string', 'max:200'],
            'links.*.url' => ['required', 'string', 'max:500'],
        ]);
    }

    protected function log(Request $request, Customer $customer, string $channel, string $status, array $data): OutreachMessage
    {
        return $customer->outreachMessages()->create([
            'outreach_template_id' => $data['template_id'] ?? null,
            'user_id' => $request->user()?->id,
            'channel' => $channel,
            'phone' => $customer->phone,
            'body' => $data['body'],
            'links' => array_values(array_map(fn ($l) => array_intersect_key($l, array_flip(['type', 'id', 'label', 'url'])), $data['links'] ?? [])) ?: null,
            'status' => $status,
        ]);
    }

    /** "WhatsApp · 3 days ago", or "SMS failed · …" — what a row shows. */
    public static function lastLabel(?OutreachMessage $m): ?string
    {
        if (! $m) {
            return null;
        }

        $when = $m->created_at && $m->created_at->gt(now()->subMinute()) ? 'just now' : $m->created_at?->diffForHumans();

        return $m->channelLabel().($m->status === 'failed' ? ' failed' : '').' · '.$when;
    }

    /** What a row or the customer page hands the composer when it opens. */
    public static function customerDetail(Customer $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'phone' => $c->phone,
            'wa' => wa_phone($c->phone),
            'whatsappUrl' => route('admin.customers.outreach.whatsapp', $c),
            'smsUrl' => route('admin.customers.outreach.sms', $c),
            'last' => static::lastLabel($c->lastOutreach),
            // Messaged (not a failed SMS) within the week — the send queue
            // holds these back unless asked, as the list's filter does.
            'recent' => static::isRecent($c->lastOutreach),
            // Store credit on the number, for {wallet} / {wallet_bn} /
            // {wallet_balance} — empty when there is none (owner, 2026-12-13).
            'wallet' => app(\App\Services\WalletService::class)->promoLine($c->wallet),
            'walletBn' => app(\App\Services\WalletService::class)->promoLine($c->wallet, 'bn'),
            'walletBalance' => (float) ($c->wallet?->balance ?? 0) >= 1 ? money((float) $c->wallet->balance) : '',
        ];
    }

    public const RECENT_DAYS = 7;

    public static function isRecent(?OutreachMessage $m): bool
    {
        return $m !== null && $m->status !== 'failed'
            && $m->created_at?->gte(now()->subDays(self::RECENT_DAYS));
    }
}
