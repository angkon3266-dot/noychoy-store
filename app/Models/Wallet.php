<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Store credit held by one mobile number (owner, 2026-11-03).
 *
 * Keyed on bd_phone() like BlockedPhone, so credit added for
 * "+880 1712-345678" is found by a checkout typed as "01712345678". Only
 * App\Services\WalletService moves the balance — it writes the ledger row
 * and the balance together, under a row lock.
 */
class Wallet extends Model
{
    protected $fillable = ['phone', 'balance', 'min_spend'];

    protected $casts = [
        'balance' => 'decimal:2',
        'min_spend' => 'decimal:2',
    ];

    /** The minimum product spend before the credit is used, or null for any order. */
    public function minSpend(): ?float
    {
        return $this->min_spend !== null && (float) $this->min_spend > 0 ? (float) $this->min_spend : null;
    }

    /** Stored canonically whatever was typed. */
    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = bd_phone((string) $value);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class)->latest('id');
    }

    public function customer(): ?Customer
    {
        return Customer::where('phone', $this->phone)->first();
    }
}
