<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TreColumn extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'code';
    protected $keyType = 'string';
    protected $fillable = ['code', 'label', 'grp', 'sort', 'is_exogenous'];
    protected $casts = ['is_exogenous' => 'boolean'];
}
