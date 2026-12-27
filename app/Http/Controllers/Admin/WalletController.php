<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Rules\BdPhone;
use App\Services\WalletService;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Wallet credit per mobile number (owner, 2026-11-03). The owner adds or
 * takes off money for a number here; the checkout offers it to whoever
 * orders on that number. See App\Services\WalletService for the rules.
 */
class WalletController extends Controller
{
    public function index(Request $request)
    {
        $q = $request->query('q');
        $q = is_string($q) ? trim($q) : '';

        $wallets = Wallet::query()
            ->when($q !== '', function ($builder) use ($q) {
                // A name finds the number through the customer it belongs to.
                $phone = bd_phone($q);
                $builder->where(function ($w) use ($q, $phone) {
                    if ($phone !== '') {
                        $w->where('phone', 'like', "%{$phone}%");
                    }
                    $w->orWhereIn('phone', Customer::where('name', 'like', "%{$q}%")->select('phone'));
                });
            })
            ->latest('updated_at')
            ->paginate(50)
            ->withQueryString();

        $phones = $wallets->pluck('phone')->all();
        $customers = $phones === [] ? collect() : Customer::whereIn('phone', $phones)->get(['id', 'phone', 'name'])->keyBy('phone');

        // The credit to announce on each row's WhatsApp button: the last
        // money added to it, or the balance when none was added by hand.
        $lastCredit = $phones === [] ? collect() : WalletTransaction::whereIn('wallet_id', $wallets->pluck('id'))
            ->where('type', 'credit')->selectRaw('wallet_id, MAX(id) as id')->groupBy('wallet_id')->pluck('id', 'wallet_id');
        $lastCredit = $lastCredit->isEmpty() ? collect() : WalletTransaction::whereIn('id', $lastCredit->values())->pluck('amount', 'wallet_id');

        $service = app(WalletService::class);
        $whatsapp = $wallets->getCollection()->mapWithKeys(fn (Wallet $w) => [
            $w->id => $service->whatsappLink(
                $w->phone,
                (float) ($lastCredit[$w->id] ?? $w->balance),
                (float) $w->balance,
                $customers[$w->phone]->name ?? null,
                $w,
            ),
        ]);

        return view('admin.customers.wallets', [
            'wallets' => $wallets,
            'whatsapp' => $whatsapp,
            'template' => $service->whatsappTemplate(),
            'templateDefault' => WalletService::WHATSAPP_DEFAULT,
            'cashback' => [
                'per' => (float) \App\Models\Setting::get('wallet_cashback_per', WalletService::CASHBACK_PER_DEFAULT),
                'amount' => (float) \App\Models\Setting::get('wallet_cashback_amount', WalletService::CASHBACK_AMOUNT_DEFAULT),
                'on' => $service->cashbackRate() !== null,
            ],
            'customers' => $customers,
            'q' => $q,
            // Opened from a customer or an order: the form starts on that number.
            'phone' => bd_phone((string) $request->query('phone', '')),
            'outstanding' => (float) Wallet::sum('balance'),
            'recent' => WalletTransaction::with(['wallet:id,phone', 'order:id,order_number', 'user:id,name'])
                ->latest('id')->limit(15)->get(),
        ]);
    }

    public function store(Request $request, WalletService $wallets)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', new BdPhone],
            'direction' => ['required', 'in:add,take'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:200'],
            // Only read with "add": blank = the credit works on any order.
            'min_spend' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], [
            'phone.regex' => 'Please enter a valid Bangladeshi mobile number (e.g. 01XXXXXXXXX).',
        ]);

        $amount = round((float) $data['amount'], 2) * ($data['direction'] === 'take' ? -1 : 1);

        try {
            $tx = $wallets->adjust($data['phone'], $amount, $data['note'] ?? null, $request->user()?->id,
                isset($data['min_spend']) && $data['min_spend'] !== '' ? (float) $data['min_spend'] : null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        $phone = bd_phone($data['phone']);

        return back()
            ->with('success', ($amount > 0
                ? money($amount).' added to '.$phone
                : money(abs($amount)).' taken off '.$phone)
                .' — balance now '.money($tx->balance_after)
                .($amount > 0 && ($min = $tx->wallet->minSpend()) !== null ? ', used on orders of '.money($min).' or more' : '')
                .'.')
            // Credit added: offer to tell them on WhatsApp, message filled in.
            ->with('wallet_whatsapp', $amount > 0 ? [
                'phone' => $phone,
                'url' => $wallets->whatsappLink($phone, $amount, (float) $tx->balance_after,
                    Customer::where('phone', $phone)->value('name')),
            ] : null);
    }

    /**
     * The same credit for every customer ticked on the customer list (owner,
     * 2026-12-13: "add wallet credit to selected customers in bulk").
     *
     * One credit per wallet number (a number is credited once even if it
     * comes up twice). Customers without a number are left out and counted. All or nothing — a failure part-way through adds
     * nothing — and afterwards the list offers a prefilled WhatsApp to each.
     */
    public function bulkStore(Request $request, WalletService $wallets)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'amount' => ['required', 'numeric', 'min:1', 'max:100000'],
            'min_spend' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $amount = round((float) $data['amount'], 2);
        $min = isset($data['min_spend']) && $data['min_spend'] !== '' ? (float) $data['min_spend'] : null;

        $customers = Customer::whereIn('id', $data['ids'])->orderBy('id')->get(['id', 'name', 'phone']);
        $byPhone = $customers
            ->filter(fn (Customer $c) => bd_phone((string) $c->phone) !== '')
            ->unique(fn (Customer $c) => bd_phone((string) $c->phone));
        $noPhone = $customers->count() - $customers->filter(fn (Customer $c) => bd_phone((string) $c->phone) !== '')->count();

        if ($byPhone->isEmpty()) {
            return back()->withErrors(['amount' => 'None of the selected customers has a phone number, so no wallet was credited.']);
        }

        $credited = \Illuminate\Support\Facades\DB::transaction(fn () => $byPhone->map(function (Customer $c) use ($wallets, $amount, $min, $data, $request) {
            $tx = $wallets->adjust($c->phone, $amount, $data['note'] ?? 'Bulk credit', $request->user()?->id, $min);

            return [
                'name' => $c->name,
                'phone' => bd_phone($c->phone),
                'balance' => money((float) $tx->balance_after),
                'url' => $wallets->whatsappLink($c->phone, $amount, (float) $tx->balance_after, $c->name),
            ];
        })->values()->all());

        $count = count($credited);

        return back()
            ->with('success', money($amount).' added to '.$count.' '.($count === 1 ? 'wallet' : 'wallets')
                .' ('.money($amount * $count).' in all)'
                .($min !== null ? ', used on orders of '.money($min).' or more' : '')
                .($noPhone ? ' — '.$noPhone.' selected without a phone number left out' : '')
                .'.')
            ->with('wallet_whatsapp_bulk', $credited);
    }

    /** The WhatsApp message, edited on the Wallets page. Blank = the default. */
    public function template(Request $request)
    {
        $data = $request->validate(['template' => ['nullable', 'string', 'max:1000']]);

        \App\Models\Setting::put('whatsapp_wallet_template', trim((string) ($data['template'] ?? '')) ?: null);

        return back()->with('success', 'WhatsApp message saved.');
    }

    /** The cashback rate: ৳Y back for every ৳X paid for products. 0 in either = off. */
    public function cashback(Request $request)
    {
        $data = $request->validate([
            'cashback_per' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'cashback_amount' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);

        \App\Models\Setting::put('wallet_cashback_per', (string) round((float) $data['cashback_per'], 2));
        \App\Models\Setting::put('wallet_cashback_amount', (string) round((float) $data['cashback_amount'], 2));

        $on = (float) $data['cashback_per'] > 0 && (float) $data['cashback_amount'] > 0;

        return back()->with('success', $on
            ? 'Cashback saved: '.money((float) $data['cashback_amount']).' for every '.money((float) $data['cashback_per']).' spent, paid when the order is delivered.'
            : 'Cashback turned off.');
    }

    public function show(Wallet $wallet)
    {
        $customer = $wallet->customer();
        $lastCredit = (float) ($wallet->transactions()->where('type', 'credit')->value('amount') ?? $wallet->balance);

        return view('admin.customers.wallet', [
            'wallet' => $wallet,
            'customer' => $customer,
            'whatsapp' => app(WalletService::class)->whatsappLink($wallet->phone, $lastCredit, (float) $wallet->balance, $customer?->name),
            'transactions' => $wallet->transactions()->with(['order:id,order_number', 'user:id,name'])->paginate(50),
        ]);
    }
}
