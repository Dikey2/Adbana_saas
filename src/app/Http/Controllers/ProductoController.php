<?php

namespace App\Http\Controllers;

use App\Models\DetallePedido;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\Receta;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Validation\Rule;

class ProductoController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = $request->integer('per_page', 20);

        $productos = Producto::with(['categoria:id,nombre', 'receta.insumo'])
            ->when($request->boolean('venta'), fn ($q) => $q->where('es_insumo', false))
            ->when($request->filled('categoria_id'), fn ($q) => $q->where('categoria_id', $request->integer('categoria_id')))
            ->when($request->filled('q'), fn ($q) => $q->whereLike('nombre', '%'.$request->input('q').'%'))
            ->orderBy('nombre')
            ->paginate($perPage);

        if (! $request->user()->tienePermiso('productos')) {
            $productos->getCollection()->each->makeHidden(['costo', 'receta']);
        }

        return $productos;
    }

    public function show(Request $request, string $id)
    {
        $producto = Producto::with(['categoria:id,nombre', 'receta.insumo'])->findOrFail($id);
        if (! $request->user()->tienePermiso('productos')) {
            $producto->makeHidden(['costo', 'receta']);
        }

        return $producto;
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $producto = DB::transaction(function () use ($request, $datos) {
            $producto = Producto::create($datos);
            if (($datos['stock'] ?? 0) > 0) {
                MovimientoStock::create([
                    'producto_id' => $producto->id,
                    'user_id'     => $request->user()->id,
                    'tipo'        => 'entrada',
                    'cantidad'    => $datos['stock'],
                    'motivo'      => 'stock_inicial',
                ]);
            }

            return $producto;
        });

        Cache::forget('carta:'.$request->user()->restaurante->slug);

        return response()->json($producto->load('categoria:id,nombre'), 201);
    }

    public function update(Request $request, string $id)
    {
        $producto = Producto::findOrFail($id);
        DB::transaction(function () use ($request, $id) {
            $producto = Producto::lockForUpdate()->findOrFail($id);
            $datos = $this->validar($request, true);
            if (($datos['es_insumo'] ?? false) && $producto->receta()->exists()) {
                abort(422, 'Un producto con receta no puede convertirse en insumo.');
            }
            $producto->update($datos);
        });
        $producto->refresh();
        Cache::forget('carta:'.$request->user()->restaurante->slug);

        return response()->json($producto->load('categoria:id,nombre'));
    }

    public function destroy(string $id)
    {
        $producto = Producto::findOrFail($id);
        if (DB::table('consumos_pedido')->where('producto_id', $producto->id)->exists()
            || Receta::where('insumo_id', $producto->id)->exists()
            || $producto->receta()->exists()
            || DetallePedido::where('producto_id', $producto->id)->exists()) {
            return response()->json(['message' => 'El producto tiene pedidos. Desactívalo en vez de eliminarlo.'], 409);
        }
        $producto->delete();

        return response()->json(['message' => 'Producto eliminado.']);
    }

    public function modelo(string $archivo): StreamedResponse
    {
        $ruta = 'modelos-3d/'.$archivo;
        abort_unless(Storage::disk('public')->exists($ruta), 404);
        $tipo = str_ends_with($archivo, '.usdz') ? 'model/vnd.usdz+zip' : 'model/gltf-binary';

        return Storage::disk('public')->response($ruta, null, [
            'Content-Type' => $tipo,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    /**
     * Guarda el archivo 3D con nombre aleatorio tras comprobar su firma (USDZ es un ZIP, GLB empieza con "glTF").
     * Devuelve el campo del producto que apunta a él: modelo_usdz (iPhone) o modelo_3d (web).
     */
    private function guardarModelo(UploadedFile $archivo): array
    {
        $extension = strtolower($archivo->getClientOriginalExtension());
        $firma = (string) file_get_contents($archivo->getRealPath(), false, null, 0, 4);
        $esperada = $extension === 'usdz' ? "PK\x03\x04" : 'glTF';
        if ($firma !== $esperada) {
            throw ValidationException::withMessages(['modelo' => 'El archivo no es un modelo '.strtoupper($extension).' válido.']);
        }
        $ruta = $archivo->storeAs('modelos-3d', Str::random(40).'.'.$extension, 'public');
        abort_unless(is_string($ruta), 500, 'No se pudo guardar el modelo 3D.');

        return [$extension === 'usdz' ? 'modelo_usdz' : 'modelo_3d' => '/'.$ruta];
    }

    public function foto(string $archivo): StreamedResponse
    {
        $ruta = 'fotos-platos/'.$archivo;
        abort_unless(Storage::disk('public')->exists($ruta), 404);

        return Storage::disk('public')->response($ruta, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    private function validar(Request $request, bool $parcial = false): array
    {
        $obligatorio = $parcial ? 'sometimes' : 'required';
        $reglas = [
            'imagen'          => ['nullable', 'string', 'max:255', 'regex:~^(https://[^\\s]+|/(?!/)[^\\s]*)$~'],
            'modelo_3d'       => ['nullable', 'string', 'max:255', 'regex:~^(https://[^\\s]+|/(?!/)[^\\s]*)\\.glb$~'],
            // App iOS: URL .usdz o un modelo incluido en la app (escaneo:<nombre> / receta:<id>).
            'modelo_usdz'     => ['nullable', 'string', 'max:255', 'regex:~^((https://[^\\s]+|/(?!/)[^\\s]*)\\.usdz|escaneo:[a-z0-9_]{1,60}|receta:[a-z0-9_]{1,60})$~'],
            'requiere_cocina' => ['sometimes', 'boolean'],
            'es_insumo'       => ['sometimes', 'boolean'],
            'unidad'          => ['sometimes', 'string', 'max:20'],
            'categoria_id'    => ['nullable', Rule::exists('categorias', 'id')->where('restaurante_id', $request->user()->restaurante_id)],
            'nombre'          => [$obligatorio, 'string', 'max:150'],
            'descripcion'     => ['nullable', 'string', 'max:1000'],
            'precio'          => [$obligatorio, 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'costo'           => ['sometimes', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'stock_minimo'    => ['sometimes', 'integer', 'min:0'],
            'activo'          => ['sometimes', 'boolean'],
            'stock'           => $parcial ? ['prohibited'] : ['sometimes', 'integer', 'min:0'],
        ];

        $reglas['foto'] = ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'];
        // Archivo 3D: .usdz (app iPhone, RealityKit) o .glb (carta web / Android). Máx. 40 MB, el límite de la app.
        $reglas['modelo'] = ['sometimes', 'required', 'file', 'extensions:usdz,glb', 'max:40960'];
        $datos = $request->validate($reglas, ['stock.prohibited' => 'El stock se cambia desde /api/stock/movimientos.']);
        if ($request->hasFile('foto')) {
            $ruta = $request->file('foto')->store('fotos-platos', 'public');
            abort_unless(is_string($ruta), 500, 'No se pudo guardar la foto.');
            $datos['imagen'] = '/fotos-platos/'.basename($ruta);
        }
        unset($datos['foto']);
        if ($request->hasFile('modelo')) {
            $datos = array_merge($datos, $this->guardarModelo($request->file('modelo')));
        }
        unset($datos['modelo']);

        return $datos;
    }
}
