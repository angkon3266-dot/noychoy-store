<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change the Ads page sent to Meta — see App\Services\Meta\MetaAdsManager.
 */
class AdAction extends Model
{
    protected $fillable = [
        'user_id', 'object_type', 'object_id', 'object_name', 'action',
        'before', 'after', 'source', 'ok', 'error',
    ];

    protected $casts = ['ok' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "Paused", "Switched on", "Budget ৳1,200 → ৳1,500". */
    public function describe(): string
    {
        return match ($this->action) {
            'pause' => 'Paused',
            'resume' => 'Switched on',
            'budget' => 'Daily budget '.money((float) $this->before).' → '.money((float) $this->after),
            default => ucfirst($this->action),
        };
    }
}
