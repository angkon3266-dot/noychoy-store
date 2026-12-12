<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One promotional message sent by hand from the customer list. */
class OutreachMessage extends Model
{
    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'sms' => 'SMS'];

    protected $fillable = [
        'customer_id', 'outreach_template_id', 'user_id', 'channel', 'phone', 'body', 'links', 'status',
    ];

    protected $casts = ['links' => 'array'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(OutreachTemplate::class, 'outreach_template_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function channelLabel(): string
    {
        return self::CHANNELS[$this->channel] ?? $this->channel;
    }
}
