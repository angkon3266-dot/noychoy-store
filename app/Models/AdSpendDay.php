<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One Meta ad's spend on one day, synced by `meta:sync-ad-spend`
 * (App\Services\Meta\MetaAdSpendSync). Read by GrowthInsights::adReturns().
 */
class AdSpendDay extends Model
{
    protected $fillable = [
        'date', 'ad_id', 'ad_name', 'adset_id', 'adset_name', 'campaign_id', 'campaign_name',
        'spend', 'impressions', 'link_clicks', 'meta_purchases', 'meta_value', 'currency',
    ];

    protected $casts = [
        'date' => 'date',
        'spend' => 'decimal:2',
        'impressions' => 'integer',
        'link_clicks' => 'integer',
        'meta_purchases' => 'integer',
        'meta_value' => 'decimal:2',
    ];
}
