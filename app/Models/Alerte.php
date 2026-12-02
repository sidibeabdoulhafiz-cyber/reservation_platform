<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Alerte extends Model
{
    protected $fillable = ['user_id', 'titre', 'texte', 'url', 'lu_at'];

    protected function casts(): array
    {
        return ['lu_at' => 'datetime'];
    }
}
