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
    ];

    public static function ordered()
    {
        return static::query()->orderBy('position')->orderBy('id')->get();
    }
}
