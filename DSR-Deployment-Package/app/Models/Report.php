<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $fillable = ['branch', 'date', 'gp', 'grand', 'banked', 'devices', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'devices' => 'array', 'gp' => 'decimal:2', 'grand' => 'decimal:2', 'banked' => 'decimal:2'];
    }
}
