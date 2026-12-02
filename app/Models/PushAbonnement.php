<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PushAbonnement extends Model
{
    protected $table = 'push_abonnements';

    protected $fillable = ['user_id', 'empreinte', 'endpoint', 'cle_p256dh', 'cle_auth'];

    protected $hidden = ['cle_p256dh', 'cle_auth', 'endpoint'];
}
