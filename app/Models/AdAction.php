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
        'before', 'after', 'source', 'note', 'ok', 'error',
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
            'rename' => 'Renamed',
            'copy' => 'Copied (the copy is paused)',
            default => ucfirst($this->action),
        };
    }

    /**
     * What would put this change back, or null when there is nothing to put
     * back (a refused change, a rename, a copy).
     *
     * @return array{kind: string, status?: string, amount?: float}|null
     */
    public function reverse(): ?array
    {
        if (! $this->ok) {
            return null;
        }

        return match ($this->action) {
            'pause' => ['kind' => 'status', 'status' => 'ACTIVE'],
            'resume' => ['kind' => 'status', 'status' => 'PAUSED'],
            'budget' => (float) $this->before > 0 ? ['kind' => 'budget', 'amount' => (float) $this->before] : null,
            default => null,
        };
    }

    /** Who or what asked for it, in words. */
    public function sourceLabel(): ?string
    {
        return match ($this->source) {
            'bulk' => 'several at once',
            'undo' => 'an undo',
            'guard' => 'a guard',
            'ai' => 'AI',
            'claude' => 'Claude',
            'suggestion' => 'a suggestion',
            default => null,
        };
    }
}
