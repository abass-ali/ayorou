<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scenario extends Model
{
    protected $fillable = ['code', 'name', 'description', 'base_scenario_id', 'mod_cal', 'start_year', 'first_projection_year', 'last_year', 'status', 'created_by'];

    protected $casts = ['mod_cal' => 'integer', 'start_year' => 'integer', 'first_projection_year' => 'integer', 'last_year' => 'integer'];

    public function values(): HasMany
    {
        return $this->hasMany(SeriesValue::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ModelRun::class)->latest();
    }

    public function fiches(): HasMany
    {
        return $this->hasMany(FicheSynthese::class);
    }

    public function base(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_scenario_id');
    }

    /** @return int[] */
    public function years(): array
    {
        return range($this->start_year, $this->last_year);
    }

    public function isProjection(int $year): bool
    {
        return $year >= $this->first_projection_year;
    }

    public function isEditable(): bool
    {
        return $this->status !== 'archive';
    }
}
