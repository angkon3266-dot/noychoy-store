<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** A named ship-to address to pick on a purchase order (the PO keeps its own copy of the text). */
class ShipToAddress extends Model
{
    protected $fillable = ['name', 'address'];

    /** What the purchase order form's list needs, in name order. */
    public static function forForm(): Collection
    {
        return static::orderBy('name')->get(['id', 'name', 'address']);
    }
}
