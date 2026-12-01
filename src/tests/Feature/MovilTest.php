<?php

namespace Tests\Feature;

use App\Models\AdministradorPlataforma;
use App\Models\Cliente;
use App\Models\Dispositivo;
use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\PreparaDatos;
use Tests\TestCase;

class MovilTest extends TestCase
{
    use PreparaDatos, RefreshDatabase;

    private function registrarCliente(array $extra = []): array
    {
        return $this->postJson('/api/movil/clientes/registro', array_replace([
            'nombre' => 'Ana Cliente', 'email' => 'ana@example.test', 'telefono' => '999111222',
            'password' => 'Clave1234', 'password_confirmation' => 'Clave1234',
        ], $extra))->assertCreated()->json();
    }

    /** Cada petición con otro token debe resolver su propia cuenta (el guard se reutiliza en las pruebas). */
    public function withToken(string $token, string $type = 'Bearer'): static
    {
        $this->app['auth']->forgetGuards();

        return parent::withToken($token, $type);
    }

    private function admin(string $rol = 'superadmin', array $permisos = []): AdministradorPlataforma
    {
        return AdministradorPlataforma::create(['name' => 'Plataforma', 'email' => $rol.'@example.test', 'password' => 'ClavePlataforma123', 'rol' => $rol, 'activo' => true, 'permisos' => $permisos]);
    }

    public function test_cliente_se_registra_con_contrasena_cifrada_e_inicia_sesion(): void
    {
        $sesion = $this->registrarCliente();
        $this->assertSame('cliente', $sesion['usuario']['rol']);
        $cliente = Cliente::firstOrFail();
        $this->assertNotSame('Clave1234', $cliente->password);
        $this->assertTrue(Hash::check('Clave1234', $cliente->password));
        $this->assertStringStartsWith('$2y$', $cliente->password);

        $this->postJson('/api/movil/clientes/registro', ['nombre' => 'X', 'email' => 'ana@example.test', 'password' => 'Clave1234', 'password_confirmation' => 'Clave1234'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/movil/clientes/registro', ['nombre' => 'X', 'email' => 'b@example.test', 'password' => 'corta', 'password_confirmation' => 'corta'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/movil/clientes/login', ['email' => 'ana@example.test', 'password' => 'Incorrecta1'])->assertUnauthorized();
        $token = $this->postJson('/api/movil/clientes/login', ['email' => 'ana@example.test', 'password' => 'Clave1234'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/movil/me')->assertOk()->assertJsonPath('usuario.email', 'ana@example.test');
    }

    public function test_token_de_cliente_no_entra_a_rutas_del_personal_ni_de_la_plataforma(): void
    {
        $token = $this->registrarCliente()['token'];
        $this->withToken($token)->getJson('/api/auth/me')->assertForbidden();
        $this->withToken($token)->getJson('/api/pedidos')->assertForbidden();
        $this->withToken($token)->getJson('/api/movil/plataforma/resumen')->assertForbidden();
    }

    public function test_pedido_con_sesion_de_cliente_queda_en_su_historial_y_notifica_cambios(): void
    {
        $r = $this->crearRestaurante();
        $producto = $this->crearProducto($r);
        $sesion = $this->registrarCliente();
        $datos = ['clave_operacion' => (string) Str::uuid(), 'cliente_nombre' => 'Ana', 'tipo' => 'recojo', 'items' => [['producto_id' => $producto->id, 'cantidad' => 2]]];
        $pedidoId = $this->withToken($sesion['token'])->postJson('/api/carta/'.$r->slug.'/pedidos', $datos)->assertCreated()->json('pedido_id');
        $this->assertSame(Cliente::first()->id, Pedido::withoutGlobalScopes()->find($pedidoId)->cliente_id);
        $this->withToken($sesion['token'])->getJson('/api/movil/clientes/pedidos')->assertOk()
            ->assertJsonPath('data.0.id', $pedidoId)->assertJsonPath('data.0.restaurante', $r->nombre)->assertJsonCount(1, 'data.0.detalles');

        // Un pedido sin sesión sigue funcionando y no se asigna a ningún cliente.
        $this->app['auth']->forgetGuards();
        $anonimo = $this->withHeaders(['Authorization' => ''])->postJson('/api/carta/'.$r->slug.'/pedidos', array_replace($datos, ['clave_operacion' => (string) Str::uuid()]))->assertCreated()->json('pedido_id');
        $this->assertNull(Pedido::withoutGlobalScopes()->find($anonimo)->cliente_id);
    }

    public function test_notificacion_push_al_cambiar_estado_usa_fcm_y_borra_tokens_invalidos(): void
    {
        $cuenta = ['project_id' => 'demo-adbana', 'client_email' => 'fcm@demo.iam.gserviceaccount.com', 'private_key' => openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem) ? $pem : ''];
        config(['services.firebase.credentials_base64' => base64_encode(json_encode($cuenta))]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.prueba']),
            'fcm.googleapis.com/*' => Http::sequence()->push(['name' => 'ok'])->push(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);
        $r = $this->crearRestaurante();
        $dueno = $this->crearUsuario($r);
        $producto = $this->crearProducto($r);
        $sesion = $this->registrarCliente();
        $this->withToken($sesion['token'])->postJson('/api/movil/dispositivos', ['token' => 'token-valido', 'plataforma' => 'android'])->assertCreated();
        $this->withToken($sesion['token'])->postJson('/api/movil/dispositivos', ['token' => 'token-viejo', 'plataforma' => 'ios'])->assertCreated();
        $pedidoId = $this->withToken($sesion['token'])->postJson('/api/carta/'.$r->slug.'/pedidos', ['clave_operacion' => (string) Str::uuid(), 'cliente_nombre' => 'Ana', 'tipo' => 'recojo', 'items' => [['producto_id' => $producto->id, 'cantidad' => 1]]])->assertCreated()->json('pedido_id');

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => '']);
        $this->actuarComo($dueno);
        $this->patchJson('/api/pedidos/'.$pedidoId.'/estado', ['estado' => 'confirmado'])->assertOk();
        $this->app->terminate();

        Http::assertSent(fn ($req) => str_contains($req->url(), 'fcm.googleapis.com/v1/projects/demo-adbana') && $req['message']['notification']['body'] === 'Tu pedido fue confirmado por el restaurante.');
        $this->assertDatabaseMissing('dispositivos', ['token' => 'token-viejo']);
        $this->assertDatabaseHas('dispositivos', ['token' => 'token-valido']);
    }

    public function test_sin_credenciales_de_firebase_no_se_envia_nada(): void
    {
        Http::fake();
        $r = $this->crearRestaurante();
        $producto = $this->crearProducto($r);
        $this->postJson('/api/carta/'.$r->slug.'/pedidos', ['clave_operacion' => (string) Str::uuid(), 'cliente_nombre' => 'Ana', 'tipo' => 'recojo', 'items' => [['producto_id' => $producto->id, 'cantidad' => 1]]])->assertCreated();
        $this->app->terminate();
        Http::assertNothingSent();
    }

    public function test_administrador_y_supervisor_tienen_permisos_distintos(): void
    {
        $r = $this->crearRestaurante();
        $this->registrarCliente();
        $this->admin('superadmin');
        $this->admin('administrador', ['resumen' => true, 'restaurantes' => true, 'gestionar_restaurantes' => true]);

        $admin = $this->postJson('/api/movil/plataforma/login', ['email' => 'superadmin@example.test', 'password' => 'ClavePlataforma123'])->assertOk()->assertJsonPath('usuario.rol', 'administrador')->json('token');
        $supervisor = $this->postJson('/api/movil/plataforma/login', ['email' => 'administrador@example.test', 'password' => 'ClavePlataforma123'])->assertOk()->assertJsonPath('usuario.rol', 'supervisor')->json('token');
        $this->postJson('/api/movil/plataforma/login', ['email' => 'superadmin@example.test', 'password' => 'mala'])->assertUnauthorized();

        $this->withToken($supervisor)->getJson('/api/movil/plataforma/resumen')->assertOk()->assertJsonPath('clientes', 1);
        $this->withToken($supervisor)->patchJson('/api/movil/plataforma/restaurantes/'.$r->id, ['activo' => false])->assertOk()->assertJsonPath('activo', false);
        $this->withToken($supervisor)->getJson('/api/movil/plataforma/clientes')->assertForbidden();
        $this->withToken($supervisor)->getJson('/api/pedidos')->assertForbidden();

        $clienteId = Cliente::first()->id;
        $this->withToken($admin)->getJson('/api/movil/plataforma/clientes')->assertOk()->assertJsonPath('data.0.email', 'ana@example.test');
        $this->withToken($admin)->patchJson('/api/movil/plataforma/clientes/'.$clienteId, ['activo' => false])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->postJson('/api/movil/clientes/login', ['email' => 'ana@example.test', 'password' => 'Clave1234'])->assertForbidden();
    }

    public function test_tiempo_real_publica_eventos_en_canales_secretos(): void
    {
        $cuenta = ['project_id' => 'demo-adbana', 'client_email' => 'fcm@demo.iam.gserviceaccount.com', 'private_key' => openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem) ? $pem : ''];
        config(['services.firebase.credentials_base64' => base64_encode(json_encode($cuenta))]);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.prueba']), '*' => Http::response(['ok' => true])]);
        $r = $this->crearRestaurante();
        $dueno = $this->crearUsuario($r);
        $producto = $this->crearProducto($r);
        $sesion = $this->registrarCliente();

        $canalCliente = $this->withToken($sesion['token'])->getJson('/api/movil/canal')->assertOk()->json('canal');
        $this->assertSame(40, strlen($canalCliente));
        $pedidoId = $this->withToken($sesion['token'])->postJson('/api/carta/'.$r->slug.'/pedidos', ['clave_operacion' => (string) Str::uuid(), 'cliente_nombre' => 'Ana', 'tipo' => 'recojo', 'items' => [['producto_id' => $producto->id, 'cantidad' => 1]]])->assertCreated()->json('pedido_id');
        $this->app->terminate();

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => '']);
        $this->actuarComo($dueno);
        $canalRestaurante = $this->getJson('/api/movil/canal')->assertOk()->json('canal');
        $this->assertNotSame($canalCliente, $canalRestaurante);
        $this->patchJson('/api/pedidos/'.$pedidoId.'/estado', ['estado' => 'confirmado'])->assertOk();
        $this->app->terminate();

        $base = 'https://demo-adbana-default-rtdb.firebaseio.com/vivo/';
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && $req->url() === $base.$canalRestaurante.'.json' && $req['tipo'] === 'nuevo_pedido' && $req['pedido_id'] === $pedidoId);
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && $req->url() === $base.$canalCliente.'.json' && $req['estado'] === 'confirmado');
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'firebaseio.com') && isset($req['cliente_nombre']));
    }

    public function test_plataforma_no_tiene_canal_de_tiempo_real(): void
    {
        $this->admin();
        $token = $this->postJson('/api/movil/plataforma/login', ['email' => 'superadmin@example.test', 'password' => 'ClavePlataforma123'])->json('token');
        $this->withToken($token)->getJson('/api/movil/canal')->assertNotFound();
    }

    public function test_dueno_ubica_su_restaurante_y_aparece_en_el_catalogo(): void
    {
        $r = $this->crearRestaurante();
        $r->forceFill(['publicado' => true, 'configuracion' => ['rubro' => 'pollerias', 'ubicacion_ar' => ['radio_metros' => 50]]])->save();
        $this->actuarComo($this->crearUsuario($r));
        $this->putJson('/api/movil/ubicacion', ['latitud' => 120, 'longitud' => 0])->assertUnprocessable();
        $this->putJson('/api/movil/ubicacion', ['latitud' => -16.3989123, 'longitud' => -71.5350456])->assertOk()->assertJsonPath('latitud', -16.398912);
        $this->getJson('/api/restaurantes')->assertOk()
            ->assertJsonPath('data.0.configuracion.latitud', -16.398912)
            ->assertJsonPath('data.0.configuracion.rubro', 'pollerias')
            ->assertJsonPath('data.0.configuracion.ubicacion_ar.radio_metros', 50);
        $this->actuarComo($this->crearUsuario($r, 'mozo'));
        $this->putJson('/api/movil/ubicacion', ['latitud' => -16.4, 'longitud' => -71.5])->assertForbidden();
    }

    public function test_dispositivo_cambia_de_dueno_al_iniciar_otra_sesion_en_el_mismo_telefono(): void
    {
        $a = $this->registrarCliente()['token'];
        $b = $this->registrarCliente(['email' => 'beto@example.test'])['token'];
        $this->withToken($a)->postJson('/api/movil/dispositivos', ['token' => 'mismo-telefono', 'plataforma' => 'android'])->assertCreated();
        $this->withToken($b)->postJson('/api/movil/dispositivos', ['token' => 'mismo-telefono', 'plataforma' => 'android'])->assertCreated();
        $this->assertSame(1, Dispositivo::count());
        $this->assertSame(Cliente::where('email', 'beto@example.test')->value('id'), Dispositivo::first()->propietario_id);
    }
}
