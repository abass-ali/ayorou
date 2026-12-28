<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelRun extends Model
{
    protected $fillable = ['scenario_id', 'user_id', 'status', 'mod_cal', 'iterations', 'max_error', 'started_at', 'finished_at', 'log'];
    protected $casts = ['log' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'max_error' => 'float'];

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
