<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Criterion extends Model
{
    protected $table = 'criteria';
    public $timestamps = false;
    protected $fillable = ['code', 'label', 'series_code', 'operator', 'threshold', 'sort'];
    protected $casts = ['threshold' => 'float'];

    public function respected(?float $value): ?bool
    {
        if ($value === null) {
            return null;
        }
        return $this->operator === '>=' ? $value >= $this->threshold - 1e-12 : $value <= $this->threshold + 1e-12;
    }
}
