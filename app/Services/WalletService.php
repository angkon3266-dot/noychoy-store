<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Store credit per mobile number (owner, 2026-11-03).
 *
 * The owner adds (or takes off) money for a number in Admin → Customers →
 * Wallets; whoever checks out on that number may spend it. Her answers when
 * this was built:
 *
 *   - Anyone who types the number can use it, signed in or not. The shop
 *     calls that number to confirm and the courier delivers to it, so credit
 *     spent by someone else reaches the number's owner, not them.
 *   - It is store credit, so it counts like a discount: it is inside the
 *     order's `discount` and lowers the total the rider collects.
 *   - It pays for products only, never the delivery charge.
 *   - No SMS when money is added (the shop sends two automatic texts, no more).
 *   - (2026-12-13) An optional minimum spend, set with each top-up: the credit
 *     is only used when the order's products, after every other discount,
 *     come to at least that much. Blank = any order.
 *   - (2026-12-13) Cashback: for every full ৳1,000 a customer pays for
 *     products, ৳50 lands in the number's wallet once the order is delivered
 *     (taken back if it is then returned). The rate is set on the Wallets page.
 *
 * Every movement writes a ledger row and the balance together, under a lock
 * on the wallet row, so two checkouts on one number cannot both spend it.
 */
class WalletService
{
    /** Balance on a number, 0 for one with no wallet. */
    public function balanceFor(?string $phone): float
    {
        $phone = bd_phone((string) $phone);

        if ($phone === '') {
            return 0.0;
        }

        return (float) (Wallet::where('phone', $phone)->value('balance') ?? 0);
    }

    /**
     * What the wallet on this number would pay towards products worth
     * $productsDue (after every other discount) — never the delivery charge.
     */
    public function usableFor(?string $phone, float $productsDue): float
    {
        return $this->usable($this->walletFor($phone), $productsDue);
    }

    /** The number's wallet, or null. */
    public function walletFor(?string $phone): ?Wallet
    {
        $phone = bd_phone((string) $phone);

        return $phone === '' ? null : Wallet::where('phone', $phone)->first();
    }

    /** What a wallet pays towards products worth $productsDue: nothing below its minimum. */
    public function usable(?Wallet $wallet, float $productsDue): float
    {
        if (! $wallet || (($min = $wallet->minSpend()) !== null && $productsDue + 0.005 < $min)) {
            return 0.0;
        }

        return round(max(0, min((float) $wallet->balance, $productsDue)), 2);
    }

    /**
     * The checkout's view of a number's wallet, or null when it holds nothing.
     * Shared by the checkout page and the lead capture that fires on the phone.
     */
    public function checkoutCard(?string $phone): ?array
    {
        $wallet = $this->walletFor($phone);
        $balance = (float) ($wallet?->balance ?? 0);
        $min = $wallet?->minSpend();

        return $balance > 0 ? [
            'phone' => bd_phone((string) $phone),
            'balance' => $balance,
            'balanceText' => money($balance),
            'minSpend' => $min,
            'minSpendText' => $min !== null ? money($min) : null,
        ] : null;
    }

    /**
     * Add (positive) or take off (negative) money by hand from the admin.
     *
     * Taking off more than the balance is refused rather than clamped: the
     * owner typed a figure, and quietly writing a different one is how a
     * ledger stops matching what she remembers doing.
     */
    public function adjust(string $phone, float $amount, ?string $note = null, ?int $userId = null, ?float $minSpend = null): WalletTransaction
    {
        $amount = round($amount, 2);
        $phone = bd_phone($phone);

        if ($phone === '' || $amount == 0.0) {
            throw new InvalidArgumentException('A number and an amount are needed.');
        }

        return DB::transaction(function () use ($phone, $amount, $note, $userId, $minSpend) {
            $wallet = $this->lockedWallet($phone, create: $amount > 0);

            if (! $wallet || (float) $wallet->balance + $amount < 0) {
                throw new InvalidArgumentException(
                    $phone.' has '.money((float) ($wallet->balance ?? 0)).' in its wallet — '
                    .money(abs($amount)).' cannot be taken off.'
                );
            }

            // Every top-up says the minimum anew; blank clears it. Taking
            // money off leaves it as it was.
            if ($amount > 0) {
                $wallet->min_spend = $minSpend !== null && $minSpend > 0 ? round($minSpend, 2) : null;
            }

            return $this->move($wallet, $amount, $amount > 0 ? 'credit' : 'debit', $note, null, $userId);
        });
    }

    /**
     * Lock a number's wallet and say how much of it an order may take.
     * Called inside PlaceOrder's transaction, before the order exists.
     */
    public function reserve(string $phone, float $productsDue): array
    {
        $wallet = $this->lockedWallet(bd_phone($phone), create: false);
        $use = $this->usable($wallet, $productsDue);

        return [$wallet, $use];
    }

    /** Take what reserve() allowed off the wallet, against the order just written. */
    public function spend(Wallet $wallet, float $amount, Order $order): ?WalletTransaction
    {
        if ($amount <= 0) {
            return null;
        }

        return $this->move($wallet, -$amount, 'spend', 'Used on order '.$order->order_number, $order);
    }

    /**
     * Give back the credit an order spent, when it unwinds (cancelled,
     * returned, partially delivered — Order::NOT_SALES). Once per order:
     * `wallet_refunded_at` is stamped in the same transaction, so a status
     * flip-flop cannot refund twice. An order made live again spends it again
     * (respendForOrder()), which clears the stamp for the next cancellation.
     */
    public function refundForOrder(Order $order, ?string $why = null): ?WalletTransaction
    {
        return DB::transaction(function () use ($order, $why) {
            // withHeld(): a rejected held order stays hidden (Order's
            // "recorded" scope), and the plain query found nothing here — so
            // the credit it had spent was never given back.
            $order = Order::withHeld()->whereKey($order->id)->lockForUpdate()->first();
            $amount = round((float) ($order?->wallet_amount ?? 0), 2);

            if (! $order || $amount <= 0 || $order->wallet_refunded_at !== null) {
                return null;
            }

            $wallet = $this->lockedWallet(bd_phone($order->customer_phone), create: true);
            $tx = $this->move($wallet, $amount, 'refund', 'Order '.$order->order_number.' '.($why ?? $order->status).' — credit returned', $order);
            $order->forceFill(['wallet_refunded_at' => now()])->saveQuietly();

            return $tx;
        });
    }

    /**
     * What respendForOrder() would find missing, without taking anything: the
     * question asked before a cancelled order is booked with the courier again,
     * when a refusal has to come before the parcel is booked.
     *
     * @return float|null How much the wallet is short, or null when all is well.
     */
    public function shortForRespend(Order $order): ?float
    {
        $amount = round((float) $order->wallet_amount, 2);
        if ($amount <= 0 || $order->wallet_refunded_at === null) {
            return null;
        }

        $balance = round($this->balanceFor($order->customer_phone), 2);

        return $balance < $amount ? round($amount - $balance, 2) : null;
    }

    /**
     * Spend an order's credit again when a cancelled or returned order is made
     * live again (TransitionOrderStatus), a rejected one is brought back
     * (restoreRejected) or one comes out of the Trash.
     * Only what refundForOrder()
     * returned, and the refund stamp is cleared so a later cancellation gives
     * it back once more. The minimum spend is not asked again: the order met
     * it when it was placed.
     *
     * @return float|null How much the wallet is short, or null when all is well.
     */
    public function respendForOrder(Order $order): ?float
    {
        $amount = round((float) $order->wallet_amount, 2);
        if ($amount <= 0 || $order->wallet_refunded_at === null) {
            return null;
        }

        return DB::transaction(function () use ($order, $amount) {
            $wallet = $this->lockedWallet(bd_phone($order->customer_phone), create: false);
            $balance = round((float) ($wallet?->balance ?? 0), 2);
            if ($balance < $amount) {
                return round($amount - $balance, 2);
            }

            $this->spend($wallet, $amount, $order);
            $order->forceFill(['wallet_refunded_at' => null])->saveQuietly();

            return null;
        });
    }

    /** Defaults for the cashback rate (owner, 2026-12-13: "For each 1000 taka customer spend, they will get 50 Taka in their wallet"). */
    public const CASHBACK_PER_DEFAULT = 1000;

    public const CASHBACK_AMOUNT_DEFAULT = 50;

    /** [every ৳X spent, ৳Y back], or null when the owner has turned it off. */
    public function cashbackRate(): ?array
    {
        $per = (float) \App\Models\Setting::get('wallet_cashback_per', self::CASHBACK_PER_DEFAULT);
        $amount = (float) \App\Models\Setting::get('wallet_cashback_amount', self::CASHBACK_AMOUNT_DEFAULT);

        return $per > 0 && $amount > 0 ? [$per, $amount] : null;
    }

    /**
     * What the customer paid for the products on an order: the total less the
     * delivery charge. Wallet credit used on it is already off the total, so
     * credit never earns more credit.
     */
    public function cashbackBase(Order $order): float
    {
        return max(0.0, round((float) $order->total - (float) $order->shipping_cost, 2));
    }

    /** The cashback an order earns: the reward for each full step, nothing below the first. */
    public function cashbackFor(Order $order): float
    {
        if (! ($rate = $this->cashbackRate())) {
            return 0.0;
        }
        [$per, $amount] = $rate;

        return round(floor(($this->cashbackBase($order) + 0.005) / $per) * $amount, 2);
    }

    /** Cashback this order holds in its wallet right now (earned less taken back). */
    public function cashbackHeld(Order $order): float
    {
        return round((float) WalletTransaction::where('order_id', $order->id)
            ->whereIn('type', ['cashback', 'cashback_reversed'])->sum('amount'), 2);
    }

    /**
     * Pay an order's cashback into the number's wallet, on delivery. Once:
     * an order that already holds its cashback is skipped, so a repeat of the
     * delivered status pays nothing more. Like the owner's own top-ups it
     * leaves the wallet's minimum spend as it is.
     */
    public function awardCashbackForOrder(Order $order): ?WalletTransaction
    {
        $earned = $this->cashbackFor($order);
        $phone = bd_phone((string) $order->customer_phone);

        if ($earned <= 0 || $phone === '') {
            return null;
        }

        return DB::transaction(function () use ($order, $earned, $phone) {
            $wallet = $this->lockedWallet($phone, create: true);

            if ($this->cashbackHeld($order) > 0) {
                return null;
            }

            return $this->move($wallet, $earned, 'cashback', 'Cashback for order '.$order->order_number.' (delivered)', $order);
        });
    }

    /**
     * A delivered order that is returned or cancelled gives its cashback back.
     * What is left of it, that is: if part was already spent, only the rest
     * comes off, and the balance never goes below zero.
     */
    public function reverseCashbackForOrder(Order $order): ?WalletTransaction
    {
        $phone = bd_phone((string) $order->customer_phone);

        if ($phone === '') {
            return null;
        }

        return DB::transaction(function () use ($order, $phone) {
            $wallet = $this->lockedWallet($phone, create: false);
            $take = $wallet ? min($this->cashbackHeld($order), (float) $wallet->balance) : 0;

            if ($take <= 0) {
                return null;
            }

            return $this->move($wallet, -$take, 'cashback_reversed', 'Order '.$order->order_number.' '.$order->status.' — cashback taken back', $order);
        });
    }

    /**
     * The WhatsApp message offered after credit is added (owner, 2026-11-03:
     * "message the customer via whatsapp about the offer with pre filled
     * message"). Edited on the Wallets page; this is the default.
     */
    public const WHATSAPP_DEFAULT = "Hello {name}! {store} has added {amount} credit to your wallet for {phone}. Your balance is now {balance}.\n\nJust order on {link} with this number — it comes off the price automatically at checkout{minimum}.";

    /**
     * The wallet as a promotional opener (owner, 2026-12-13:
     * "add wallet money offer in the whatsapp template too if they have any
     * available credit … let them know that wallet money will be auto
     * deducted"). Empty when the number holds nothing, so a template with
     * {wallet} still reads right for everyone.
     */
    public function promoLine(?Wallet $wallet, string $lang = 'en'): string
    {
        $balance = (float) ($wallet?->balance ?? 0);
        if ($balance < 1) {
            return '';
        }

        $min = $wallet->minSpend();

        if ($lang === 'bn') {
            // Short and plain, in the owner's words (2026-12-13: "Apni wallet e
            // peyechen *** taka. Meyad 30 din."). The 30 days is wording only —
            // the owner chose not to make credit actually expire.
            return '🎁 আপনি '.store_name().' ওয়ালেটে '.money($balance).' পেয়েছেন। মেয়াদ ৩০ দিন।'
                ."\n".'এই নম্বর দিয়ে অর্ডার করলে টাকাটা নিজে থেকেই কেটে যাবে'
                .($min !== null ? ' ('.money($min).' বা তার বেশি অর্ডারে)' : '').'।';
        }

        return '🎁 A special offer for you: '.money($balance).' is waiting in your '.store_name().' wallet! It comes off automatically when you order with this number'
            .($min !== null ? ' (on orders of '.money($min).' or more)' : '').'.';
    }

    public function whatsappTemplate(): string
    {
        return trim((string) \App\Models\Setting::get('whatsapp_wallet_template')) ?: self::WHATSAPP_DEFAULT;
    }

    /**
     * A wa.me link to the number with the message filled in, or null for a
     * number WhatsApp cannot take. {amount} is the credit being announced,
     * {balance} what the wallet holds now.
     */
    public function whatsappLink(string $phone, float $amount, float $balance, ?string $name = null, ?Wallet $wallet = null): ?string
    {
        $wallet ??= $this->walletFor($phone);   // a list passes its rows in, to save a query each

        $text = strtr($this->whatsappTemplate(), [
            '{name}' => trim((string) $name),
            '{store}' => store_name(),
            '{amount}' => money($amount),
            '{balance}' => money($balance),
            '{phone}' => bd_phone($phone),
            '{link}' => rtrim(url('/'), '/'),
            // " on orders of ৳2,000 or more", or nothing when any order will do.
            '{minimum}' => ($min = $wallet?->minSpend()) !== null ? ' on orders of '.money($min).' or more' : '',
        ]);

        // "Hello {name}!" with no name on file reads "Hello!", not "Hello !".
        $text = preg_replace('/[ \t]+([,!.?])/', '$1', $text);

        return wa_link($phone, $text);
    }

    protected function lockedWallet(string $phone, bool $create): ?Wallet
    {
        if ($phone === '') {
            return null;
        }

        $wallet = Wallet::where('phone', $phone)->lockForUpdate()->first();

        if (! $wallet && $create) {
            // Created then re-read under the lock; the unique phone index
            // settles two first credits racing for the same number.
            Wallet::firstOrCreate(['phone' => $phone], ['balance' => 0]);
            $wallet = Wallet::where('phone', $phone)->lockForUpdate()->first();
        }

        return $wallet;
    }

    protected function move(Wallet $wallet, float $amount, string $type, ?string $note, ?Order $order = null, ?int $userId = null): WalletTransaction
    {
        $balance = round((float) $wallet->balance + $amount, 2);
        $wallet->update(['balance' => $balance]);

        return $wallet->transactions()->create([
            'amount' => $amount,
            'balance_after' => $balance,
            'type' => $type,
            'note' => $note,
            'order_id' => $order?->id,
            'user_id' => $userId,
        ]);
    }
}
