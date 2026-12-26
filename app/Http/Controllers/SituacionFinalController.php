<?php

namespace App\Http\Controllers;

use App\Models\SituacionFinal;
use App\Models\LoteSituacionFinal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException as ProcessRuntimeException;
use Symfony\Component\Process\Process;

class SituacionFinalController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $registros = SituacionFinal::query()
            ->when($search !== '', fn ($q) => $q->where('dni', 'like', "%{$search}%")
                ->orWhere('archivo', 'like', "%{$search}%"))
            ->orderByDesc('anio')->orderBy('dni')->paginate(20)->withQueryString();

        return view('situaciones-finales.index', [
            'registros' => $registros,
            'search' => $search,
            'pendiente' => $request->session()->get('situaciones_importacion'),
        ]);
    }

    public function listarLotes(Request $request)
    {
        $datos = $request->validate(['buscar' => ['nullable', 'string', 'max:255']]);
        $buscar = trim($datos['buscar'] ?? '');
        $lotes = LoteSituacionFinal::withCount('situaciones')
            ->when($buscar !== '', fn ($q) => $q->where('archivo_zip', 'like', "%{$buscar}%"))
            ->orderByDesc('id')
            ->paginate(10)
            ->appends(['buscar' => $buscar]);

        return view('situaciones-finales.partials.lotes', compact('lotes'));
    }

    public function importar(Request $request)
    {
        $request->validate(['archivo' => ['required', 'file', 'mimes:zip', 'max:51200']]);
        $nombreZip = $request->file('archivo')->getClientOriginalName();
        if (mb_strlen($nombreZip) > 255) {
            throw ValidationException::withMessages(['archivo' => 'El nombre del ZIP no debe superar 255 caracteres.']);
        }
        $request->session()->forget('situaciones_importacion');
        $proceso = new Process([
            config('services.situaciones.python'),
            base_path('scripts/importar_situaciones.py'),
            $request->file('archivo')->getRealPath(),
        ]);
        $proceso->setTimeout(300);
        try {
            $proceso->run();
        } catch (ProcessTimedOutException $e) {
            throw ValidationException::withMessages(['archivo' => 'La lectura del ZIP excedió el tiempo permitido.']);
        } catch (ProcessRuntimeException $e) {
            report($e);
            throw ValidationException::withMessages(['archivo' => 'No se pudo iniciar Python. Compruebe SITUACIONES_PYTHON.']);
        }
        if (!$proceso->isSuccessful()) {
            report(new \RuntimeException('Error al leer ZIP: '.$proceso->getErrorOutput()));
            throw ValidationException::withMessages(['archivo' => 'No se pudo leer el ZIP. Compruebe el archivo y la instalación de Python y pypdf.']);
        }
        $datos = json_decode($proceso->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $vistos = [];
        foreach ($datos['resultados'] as $registro) {
            $clave = $registro['anio'].'-'.$registro['dni'];
            if (isset($vistos[$clave])) {
                throw ValidationException::withMessages(['archivo' => "El ZIP contiene más de un PDF para el DNI {$registro['dni']} y año {$registro['anio']}. No se importó ningún registro."]);
            }
            $vistos[$clave] = true;
        }
        if (!$datos['resultados']) {
            return back()->withErrors(['archivo' => 'No se pudo leer ninguna libreta.'])->with('errores_importacion', $datos['errores']);
        }
        foreach ($datos['resultados'] as &$registro) {
            $existente = SituacionFinal::where('dni', $registro['dni'])->where('anio', $registro['anio'])->first();
            $registro['version'] = $existente ? $this->version($existente) : null;
        }
        unset($registro);
        $datos['archivo_zip'] = $nombreZip;
        $datos['token'] = Str::random(40);
        $request->session()->put('situaciones_importacion', $datos);

        return redirect()->route('admin.situaciones-finales.index');
    }

    public function confirmar(Request $request)
    {
        $datos = $request->session()->get('situaciones_importacion');
        if (!$datos || empty($datos['resultados']) || empty($datos['archivo_zip']) || !hash_equals($datos['token'], (string) $request->input('token'))) {
            throw ValidationException::withMessages(['archivo' => 'La revisión pendiente cambió o ya no está disponible. Revise la importación nuevamente.']);
        }
        DB::transaction(function () use ($datos) {
            $lote = LoteSituacionFinal::create(['archivo_zip' => $datos['archivo_zip']]);
            foreach ($datos['resultados'] as $registro) {
                $existente = SituacionFinal::where('dni', $registro['dni'])->where('anio', $registro['anio'])->lockForUpdate()->first();
                if (($existente ? $this->version($existente) : null) !== $registro['version']) {
                    throw ValidationException::withMessages(['archivo' => 'Los registros cambiaron desde la revisión. Vuelva a importar el ZIP antes de confirmar.']);
                }
                unset($registro['version']);
                $registro['lote_id'] = $lote->id;
                SituacionFinal::updateOrCreate(['dni' => $registro['dni'], 'anio' => $registro['anio']], $registro);
            }
        });
        $request->session()->forget('situaciones_importacion');
        return redirect()->route('admin.situaciones-finales.index')->with('success', count($datos['resultados']).' registros importados.');
    }

    public function cancelar(Request $request)
    {
        $request->session()->forget('situaciones_importacion');
        return redirect()->route('admin.situaciones-finales.index');
    }

    public function confirmarEliminarLote(LoteSituacionFinal $lote)
    {
        $lote->loadCount('situaciones');
        return view('situaciones-finales.eliminar-lote', compact('lote'));
    }

    public function eliminarLote(Request $request, LoteSituacionFinal $lote)
    {
        $datos = $request->validate([
            'confirmar' => ['accepted'],
            'cantidad' => ['required', 'integer', 'min:0'],
        ], ['confirmar.accepted' => 'Debe confirmar la eliminación del lote.']);
        $cantidad = DB::transaction(function () use ($lote, $datos) {
            $lote = LoteSituacionFinal::whereKey($lote->id)->lockForUpdate()->firstOrFail();
            $actual = $lote->situaciones()->lockForUpdate()->get(['id'])->count();
            if ($actual !== (int) $datos['cantidad']) {
                throw ValidationException::withMessages(['cantidad' => 'El número de registros cambió. Revise el lote nuevamente antes de eliminarlo.']);
            }
            $eliminados = $lote->situaciones()->delete();
            $lote->delete();
            return $eliminados;
        });
        return redirect()->route('admin.situaciones-finales.index')->with('success', "Lote eliminado: {$cantidad} registros eliminados.");
    }

    public function store(Request $request)
    {
        $datos = $this->validarRegistro($request);
        $datos['archivo'] = 'Registro manual';
        try {
            SituacionFinal::create($datos);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['dni' => 'Ya existe un registro para este DNI y año.']);
        }

        return redirect()->route('admin.situaciones-finales.index')->with('success', 'Registro manual creado.');
    }

    public function update(Request $request, SituacionFinal $situacionFinal)
    {
        $datos = $this->validarRegistro($request, $situacionFinal);
        try {
            $situacionFinal->update($datos);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['dni' => 'Ya existe un registro para este DNI y año.']);
        }

        return redirect()->route('admin.situaciones-finales.index')->with('success', 'Registro actualizado.');
    }

    private function validarRegistro(Request $request, ?SituacionFinal $registro = null): array
    {
        $anio = $request->input('anio');
        $anioParaBusqueda = (is_string($anio) || is_int($anio)) && preg_match('/^[0-9]{4}$/', (string) $anio)
            ? (int) $anio : -1;
        $reglaUnica = Rule::unique('situaciones_finales')->where('anio', $anioParaBusqueda);
        if ($registro) {
            $reglaUnica->ignore($registro->id);
        }
        $datos = $request->validate([
            'dni' => ['required', 'regex:/^[0-9]{8}$/', $reglaUnica],
            'anio' => ['required', 'integer', 'min:2000', 'max:2100'],
            'situacion' => ['required', Rule::in(array_keys(SituacionFinal::ESTADOS))],
            'cursos' => ['nullable', 'string', 'max:10000'],
        ], ['dni.unique' => 'Ya existe un registro para este DNI y año.']);
        $cursos = array_values(array_filter(array_map('trim', preg_split('/\\r\\n|\\r|\\n/', $datos['cursos'] ?? '')), fn ($v) => $v !== ''));
        if ($datos['situacion'] === 'requiere_recuperacion' && !$cursos) {
            throw ValidationException::withMessages(['cursos' => 'Ingrese al menos un curso para recuperación.']);
        }
        $datos['cursos'] = in_array($datos['situacion'], SituacionFinal::SITUACIONES_CON_CURSOS, true) ? $cursos : [];
        return $datos;
    }

    private function version(SituacionFinal $registro): string
    {
        return hash('sha256', json_encode($registro->only(['id', 'dni', 'anio', 'situacion', 'cursos', 'archivo', 'lote_id', 'updated_at'])));
    }
}
