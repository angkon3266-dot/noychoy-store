<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One WhatsApp message, sent by the shop or received from a customer. */
class WhatsAppMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'direction', 'phone', 'contact_name', 'order_id', 'kind', 'template', 'body',
        'wamid', 'status', 'error', 'pricing_category', 'billable', 'response', 'read_at',
    ];

    protected $casts = [
        'response' => 'array',
        'billable' => 'boolean',
        'read_at' => 'datetime',
    ];

    /** Meta's statuses only ever move forward; a late "sent" must not undo "read". */
    public const STATUS_RANK = ['accepted' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeUnreadReplies($query)
    {
        return $query->where('direction', 'in')->whereNull('read_at');
    }
}
