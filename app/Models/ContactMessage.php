<?php

namespace App\Models;

use App\Casts\PhoneNumber;
use App\Enums\ContactMessageStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactMessage extends Model
{
    protected $fillable = ['subject', 'name', 'email', 'phone', 'organization', 'message', 'status', 'handled_by', 'ip_hash', 'locale'];

    protected $casts = ['status' => ContactMessageStatus::class, 'phone' => PhoneNumber::class];

    public const SUBJECTS = [
        'information' => 'Demande d\'information',
        'partnership' => 'Partenariat',
        'press' => 'Presse',
        'visit' => 'Visite de l\'école',
        'support' => 'Soutien / partenariat',
        'other' => 'Autre',
    ];

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
