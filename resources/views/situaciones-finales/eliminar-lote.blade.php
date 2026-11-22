@extends('layouts.app')

@section('title', 'Eliminar importación')

@section('content')
<div class="container-fluid">
    <div class="card"><div class="card-body">
        <h4>Eliminar importación</h4>
        @if($errors->any())
            <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif
        <p>Archivo ZIP: <strong>{{ $lote->archivo_zip }}</strong></p>
        <p>Fecha: {{ $lote->created_at->format('d/m/Y H:i:s') }}</p>
        <div class="alert alert-warning">
            Se eliminarán permanentemente <strong>{{ $lote->situaciones_count }}</strong> registros que actualmente pertenecen a este lote, incluidos los que se hayan editado.
            No se restaurarán datos que este ZIP haya reemplazado. Los registros reasignados a otro lote no se eliminarán.
        </div>
        <form method="POST" action="{{ route('admin.situaciones-finales.lotes.eliminar', $lote) }}">
            @csrf @method('DELETE')
            <input type="hidden" name="cantidad" value="{{ $lote->situaciones_count }}">
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="confirmar" value="1" id="confirmar" required>
                <label class="form-check-label" for="confirmar">Confirmo que deseo eliminar este lote y sus registros actuales.</label>
            </div>
            <button type="submit" class="btn btn-danger">Eliminar definitivamente</button>
            <a href="{{ route('admin.situaciones-finales.index') }}" class="btn btn-secondary">Cancelar</a>
        </form>
    </div></div>
</div>
@endsection
