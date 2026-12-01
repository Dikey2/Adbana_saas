<?php

namespace App\Observers;

use App\Models\Cliente;
use App\Models\Dispositivo;
use App\Models\Pedido;
use App\Models\User;
use App\Support\NotificadorPush;
use App\Support\TiempoReal;

use function Illuminate\Support\defer;

/** Notificaciones push de pedidos: nuevo pedido al vendedor y cambios de estado al cliente. */
class PedidoObserver
{
    /** Solo después de confirmar la transacción: un pedido revertido no notifica. */
    public bool $afterCommit = true;

    private const ESTADOS = [
        'confirmado' => 'fue confirmado por el restaurante',
        'preparando' => 'se está preparando',
        'listo' => 'está listo',
        'entregado' => 'fue entregado. ¡Buen provecho!',
        'cancelado' => 'fue cancelado',
    ];

    public function created(Pedido $pedido): void
    {
        $id = $pedido->id;
        $restauranteId = $pedido->restaurante_id;
        $total = $pedido->total;
        $clienteId = $pedido->cliente_id;
        $estado = $pedido->estado;
        defer(function () use ($id, $restauranteId, $clienteId, $estado) {
            $evento = ['tipo' => 'nuevo_pedido', 'pedido_id' => $id, 'estado' => $estado];
            $tiempoReal = app(TiempoReal::class);
            $tiempoReal->publicar(TiempoReal::canalRestaurante($restauranteId), $evento);
            if ($clienteId) {
                $tiempoReal->publicar(TiempoReal::canalCliente($clienteId), $evento);
            }
        });
        defer(function () use ($id, $restauranteId, $total) {
            $personal = User::where('restaurante_id', $restauranteId)->where('activo', true)->pluck('id');
            $dispositivos = Dispositivo::where('propietario_type', (new User)->getMorphClass())->whereIn('propietario_id', $personal)->get();
            app(NotificadorPush::class)->enviar($dispositivos, 'Nuevo pedido #'.$id, 'Total S/ '.$total, ['pedido_id' => $id, 'tipo' => 'nuevo_pedido']);
        });
    }

    public function updated(Pedido $pedido): void
    {
        if (! $pedido->wasChanged('estado')) {
            return;
        }
        $id = $pedido->id;
        $evento = ['tipo' => 'estado_pedido', 'pedido_id' => $id, 'estado' => $pedido->estado];
        $canales = [TiempoReal::canalRestaurante($pedido->restaurante_id)];
        if ($pedido->cliente_id) {
            $canales[] = TiempoReal::canalCliente($pedido->cliente_id);
        }
        defer(function () use ($canales, $evento) {
            foreach ($canales as $canal) {
                app(TiempoReal::class)->publicar($canal, $evento);
            }
        });
        if (! $pedido->cliente_id || ! isset(self::ESTADOS[$pedido->estado])) {
            return;
        }
        $clienteId = $pedido->cliente_id;
        $estado = $pedido->estado;
        defer(function () use ($id, $clienteId, $estado) {
            $dispositivos = Dispositivo::where('propietario_type', (new Cliente)->getMorphClass())->where('propietario_id', $clienteId)->get();
            app(NotificadorPush::class)->enviar($dispositivos, 'Pedido #'.$id, 'Tu pedido '.self::ESTADOS[$estado].'.', ['pedido_id' => $id, 'estado' => $estado, 'tipo' => 'estado_pedido']);
        });
    }
}
