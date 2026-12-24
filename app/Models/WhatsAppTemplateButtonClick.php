<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppTemplateButtonClick extends Model
{
    protected $table = 'whatsapp_template_button_clicks';

    protected $fillable = [
        'meta_whatsapp_template_id',
        'template_name',
        'whatsapp_campaign_id',
        'whatsapp_campaign_recipient_id',
        'outbound_message_id',
        'inbound_message_id',
        'student_id',
        'phone',
        'button_text',
        'button_payload',
        'context_wamid',
        'inbound_wamid',
        'clicked_at',
    ];

    protected function casts(): array
    {
        return [
            'clicked_at' => 'datetime',
        ];
    }

    public function metaTemplate(): BelongsTo
    {
        return $this->belongsTo(MetaWhatsAppTemplate::class, 'meta_whatsapp_template_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(WhatsAppCampaign::class, 'whatsapp_campaign_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function outboundMessage(): BelongsTo
    {
        return $this->belongsTo(MetaWhatsAppMessage::class, 'outbound_message_id');
    }

    public function inboundMessage(): BelongsTo
    {
        return $this->belongsTo(MetaWhatsAppMessage::class, 'inbound_message_id');
    }
}
