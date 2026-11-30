<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/** Cliente de la app móvil. La contraseña se guarda con bcrypt (cast `hashed`), nunca en texto plano. */
class Cliente extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'clientes';

    protected $fillable = ['nombre', 'email', 'telefono', 'password', 'activo'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'activo' => 'boolean'];
    }

    public function pedidos()
    {
        return $this->hasMany(Pedido::class)->withoutGlobalScopes();
    }

    public function dispositivos()
    {
        return $this->morphMany(Dispositivo::class, 'propietario');
    }
}
