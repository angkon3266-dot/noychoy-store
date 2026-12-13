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
        '{wallet}' => 'Their wallet credit as a promotional opener — how much, that it comes off automatically at checkout, and any minimum spend. It always goes first in the message, wherever you type it, and is left out when they have none',
        '{wallet_bn}' => 'The wallet opener in simple Bangla — "আপনি … ওয়ালেটে ৳500 পেয়েছেন। মেয়াদ ৩০ দিন।" and that it comes off automatically (a Bangla template gets it anyway)',
        '{wallet_balance}' => 'Just the wallet amount, e.g. ৳500 (empty when none)',
    ];

    public static function ordered()
    {
        return static::query()->orderBy('position')->orderBy('id')->get();
    }
}
