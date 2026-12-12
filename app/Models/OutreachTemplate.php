<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A saved promotional message for the customer list's WhatsApp / SMS
 * composer. Placeholders are filled in the composer: see PLACEHOLDERS.
 */
class OutreachTemplate extends Model
{
    protected $fillable = ['name', 'body', 'position'];

    protected $casts = ['position' => 'integer'];

    /** Shown beside the template editor and used by the composer. */
    public const PLACEHOLDERS = [
        '{name}' => "The customer's full name",
        '{first_name}' => 'Just the first name',
        '{link}' => 'The products, collections or links you attach when sending',
        '{store}' => 'The store name',
        '{wallet}' => 'A line about their wallet credit — how much, that it comes off automatically at checkout, and any minimum spend. Left out when they have none',
        '{wallet_bn}' => 'The same wallet line in Bangla',
        '{wallet_balance}' => 'Just the wallet amount, e.g. ৳500 (empty when none)',
    ];

    public static function ordered()
    {
        return static::query()->orderBy('position')->orderBy('id')->get();
    }
}
