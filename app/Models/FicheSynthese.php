<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FicheSynthese extends Model
{
    protected $table = 'fiche_syntheses';
    protected $fillable = ['scenario_id', 'title', 'year_from', 'year_to', 'commentary', 'created_by'];

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }
}
