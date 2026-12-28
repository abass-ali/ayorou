<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'code';
    protected $keyType = 'string';
    protected $fillable = ['code', 'name', 'description', 'sort'];

    public function series(): HasMany
    {
        return $this->hasMany(Series::class, 'module_code', 'code')->orderBy('sort');
    }
}
