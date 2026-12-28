<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Series extends Model
{
    protected $table = 'series';
    protected $fillable = ['module_code', 'code', 'label', 'unit', 'parent_id', 'level', 'sort', 'kind', 'formula', 'decimals', 'is_percentage', 'description'];
    protected $casts = ['is_percentage' => 'boolean', 'decimals' => 'integer', 'level' => 'integer'];

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_code', 'code');
    }

    public function isInput(): bool
    {
        return $this->kind === 'input';
    }

    /** Valeur affichée : en % (x100) pour les séries en pourcentage. */
    public function display(?float $value): ?float
    {
        return $value === null ? null : ($this->is_percentage ? $value * 100 : $value);
    }

    public function format(?float $value): string
    {
        if ($value === null) {
            return '–';
        }
        $v = $this->display($value);
        return number_format($v, $this->decimals, ',', ' ') . ($this->is_percentage ? ' %' : '');
    }
}
