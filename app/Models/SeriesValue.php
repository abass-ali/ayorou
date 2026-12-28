<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeriesValue extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;
    protected $fillable = ['scenario_id', 'series_id', 'year', 'value', 'status', 'updated_by', 'updated_at'];
    protected $casts = ['value' => 'float', 'year' => 'integer'];

    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }
}
