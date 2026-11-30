<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Token de Firebase Cloud Messaging de un teléfono, ligado a quien inició sesión en él. */
class Dispositivo extends Model
{
    protected $fillable = ['token', 'plataforma'];

    protected $hidden = ['token'];

    public function propietario()
    {
        return $this->morphTo();
    }
}
