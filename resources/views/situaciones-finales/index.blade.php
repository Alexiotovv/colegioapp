@extends('layouts.app')

@section('title', 'Situaciones finales')

@section('content')
<div class="container-fluid">
    <h4 class="mb-4"><i class="fas fa-file-import me-2"></i> Importar situaciones finales</h4>
    @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    @if(session('errores_importacion'))
        <div class="alert alert-warning">
            @foreach(session('errores_importacion') as $error)<div>{{ $error['archivo'] }}: {{ $error['error'] }}</div>@endforeach
        </div>
    @endif
    <div class="card mb-4"><div class="card-body">
        <form action="{{ route('admin.situaciones-finales.importar') }}" method="POST" enctype="multipart/form-data" class="row g-3">
            @csrf
            <div class="col-md-8">
                <label for="archivo" class="form-label">Archivo ZIP de libretas PDF</label>
                <input type="file" name="archivo" id="archivo" class="form-control" accept=".zip" required>
            </div>
            <div class="col-md-4 d-flex align-items-end"><button class="btn btn-primary">Revisar importación</button></div>
        </form>
        <small>Se buscan PDF en todas las carpetas del ZIP. Se reconoce el año de cada libreta y se solicita confirmación antes de guardar o reemplazar registros.</small>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#registro-manual" aria-controls="registro-manual" aria-expanded="{{ old('_formulario') === 'manual' ? 'true' : 'false' }}">
            Registrar situación manualmente
        </button>
        <div class="collapse {{ old('_formulario') === 'manual' ? 'show' : '' }}" id="registro-manual">
            <form method="POST" action="{{ route('admin.situaciones-finales.store') }}" class="row g-2 mt-2">
                @csrf
                <input type="hidden" name="_formulario" value="manual">
                <div class="col-md-2"><label for="manual-dni" class="form-label">DNI</label><input id="manual-dni" class="form-control" name="dni" value="{{ old('_formulario') === 'manual' ? old('dni') : '' }}" pattern="[0-9]{8}" maxlength="8" required></div>
                <div class="col-md-2"><label for="manual-anio" class="form-label">Año</label><input id="manual-anio" class="form-control" type="number" name="anio" min="2000" max="2100" value="{{ old('_formulario') === 'manual' ? old('anio') : date('Y') }}" required></div>
                <div class="col-md-3"><label for="manual-situacion" class="form-label">Situación</label><select id="manual-situacion" class="form-select" name="situacion" required>
                    <option value="">Seleccione una situación</option>
                    @foreach(\App\Models\SituacionFinal::ESTADOS as $valor => $nombre)<option value="{{ $valor }}" @selected(old('_formulario') === 'manual' && old('situacion') === $valor)>{{ $nombre }}</option>@endforeach
                </select></div>
                <div class="col-md-3"><label for="manual-cursos" class="form-label">Cursos (uno por línea)</label><textarea id="manual-cursos" class="form-control" name="cursos" rows="3">{{ old('_formulario') === 'manual' ? old('cursos') : '' }}</textarea></div>
                <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary">Guardar registro</button></div>
            </form>
        </div>
    </div></div>

    @if($pendiente)
        <div class="card mb-4"><div class="card-body">
            <h5>Confirmar importación</h5>
            <p>Se guardarán {{ count($pendiente['resultados']) }} registros. Los registros señalados como reemplazo actualizarán el DNI y año existentes.</p>
            @if(count($pendiente['errores']))
                <div class="alert alert-warning">No se importarán los siguientes archivos:
                    @foreach($pendiente['errores'] as $error)<div>{{ $error['archivo'] }}: {{ $error['error'] }}</div>@endforeach
                </div>
            @endif
            <div class="table-responsive"><table class="table table-sm table-bordered">
                <thead><tr><th>DNI</th><th>Año</th><th>Situación</th><th>Cursos</th><th>PDF</th><th>Acción</th></tr></thead>
                <tbody>@foreach($pendiente['resultados'] as $item)
                    <tr><td>{{ $item['dni'] }}</td><td>{{ $item['anio'] }}</td><td>{{ \App\Models\SituacionFinal::ESTADOS[$item['situacion']] }}</td><td>{{ implode(' - ', $item['cursos']) }}</td><td>{{ $item['archivo'] }}</td><td>{{ $item['version'] ? 'Reemplazar' : 'Nuevo' }}</td></tr>
                @endforeach</tbody>
            </table></div>
            <div class="d-flex gap-2">
                <form method="POST" action="{{ route('admin.situaciones-finales.confirmar') }}">@csrf<input type="hidden" name="token" value="{{ $pendiente['token'] }}"><button class="btn btn-primary">Confirmar y guardar</button></form>
                <form method="POST" action="{{ route('admin.situaciones-finales.cancelar') }}">@csrf<button class="btn btn-secondary">Cancelar</button></form>
            </div>
        </div></div>
    @endif

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-6"><input name="search" class="form-control" value="{{ $search }}" placeholder="Buscar por DNI o archivo"></div>
        <div class="col-auto"><button class="btn btn-info">Buscar</button></div>
    </form>
    <div class="card"><div class="card-body table-responsive">
        <table class="table table-bordered table-sm">
            <thead><tr><th>DNI</th><th>Año</th><th>Situación</th><th>Cursos</th><th>Origen</th><th>Editar</th></tr></thead>
            <tbody>
            @forelse($registros as $registro)
                <tr>
                    <td>{{ $registro->dni }}</td><td>{{ $registro->anio }}</td>
                    <td>{{ \App\Models\SituacionFinal::ESTADOS[$registro->situacion] ?? 'Situación no registrada' }}</td>
                    <td>{{ implode(' - ', $registro->cursos) }}</td><td>{{ $registro->archivo }}</td>
                    <td><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#editar-{{ $registro->id }}">Editar</button></td>
                </tr>
                @php $editando = old('_formulario') === 'editar-'.$registro->id; @endphp
                <tr class="collapse {{ $editando ? 'show' : '' }}" id="editar-{{ $registro->id }}"><td colspan="6">
                    <form method="POST" action="{{ route('admin.situaciones-finales.update', $registro) }}" class="row g-2">
                        @csrf @method('PUT')
                        <input type="hidden" name="_formulario" value="editar-{{ $registro->id }}">
                        <div class="col-md-2"><label for="dni-{{ $registro->id }}" class="form-label">DNI</label><input id="dni-{{ $registro->id }}" class="form-control" name="dni" value="{{ $editando ? old('dni') : $registro->dni }}" pattern="[0-9]{8}" maxlength="8" required></div>
                        <div class="col-md-2"><label for="anio-{{ $registro->id }}" class="form-label">Año</label><input id="anio-{{ $registro->id }}" class="form-control" type="number" name="anio" min="2000" max="2100" value="{{ $editando ? old('anio') : $registro->anio }}" required></div>
                        <div class="col-md-3"><label class="form-label">Situación</label><select class="form-select" name="situacion">
                            @foreach(\App\Models\SituacionFinal::ESTADOS as $valor => $nombre)<option value="{{ $valor }}" @selected(($editando ? old('situacion') : $registro->situacion) === $valor)>{{ $nombre }}</option>@endforeach
                        </select></div>
                        <div class="col-md-3"><label class="form-label">Cursos (uno por línea)</label><textarea class="form-control" name="cursos" rows="3">{{ $editando ? old('cursos') : implode("\n", $registro->cursos) }}</textarea></div>
                        <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary">Guardar</button></div>
                    </form>
                </td></tr>
            @empty
                <tr><td colspan="6" class="text-center">No hay registros importados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div><div class="card-footer">{{ $registros->links() }}</div></div>
</div>
@endsection
