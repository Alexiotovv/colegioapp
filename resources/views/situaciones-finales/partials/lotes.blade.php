<div class="table-responsive"><table class="table table-bordered table-sm align-middle">
    <thead><tr><th>Archivo ZIP</th><th>Fecha de importación</th><th>Registros actuales</th><th>Acción</th></tr></thead>
    <tbody>
        @forelse($lotes as $lote)
            <tr>
                <td>{{ $lote->archivo_zip }}</td>
                <td>{{ $lote->created_at->format('d/m/Y H:i:s') }}</td>
                <td>{{ $lote->situaciones_count }}</td>
                <td><a class="btn btn-sm btn-outline-danger" href="{{ route('admin.situaciones-finales.lotes.confirmar-eliminar', $lote) }}">Eliminar lote</a></td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center">No se encontraron importaciones agrupadas.</td></tr>
        @endforelse
    </tbody>
</table></div>
<div class="paginacion-lotes">{{ $lotes->links() }}</div>
