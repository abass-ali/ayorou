<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;
    protected $fillable = ['user_id', 'scenario_id', 'action', 'series_code', 'year', 'old_value', 'new_value', 'context'];
    protected $casts = ['context' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
