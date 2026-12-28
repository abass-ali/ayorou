<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    protected $fillable = ['scenario_id', 'user_id', 'filename', 'path', 'status', 'options', 'summary'];
    protected $casts = ['options' => 'array', 'summary' => 'array'];
}
