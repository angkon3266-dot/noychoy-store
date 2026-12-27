<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What was in a shopper's bag, kept under the visitor cookie so it survives
 * the end of her session. Written and read only by App\Services\CartService.
 */
class SavedCart extends Model
{
    /** A bag older than this is not put back: prices and stock have moved on. */
    public const KEEP_DAYS = 30;

    protected $fillable = ['visitor_token', 'items', 'coupon_code'];

    protected $casts = ['items' => 'array'];
}
