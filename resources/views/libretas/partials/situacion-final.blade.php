<table style="width: 60%; margin: 0 auto 12px; page-break-inside: avoid; break-inside: avoid;">
    <thead><tr><th style="text-align: center;">SITUACIÓN FINAL</th></tr></thead>
    <tbody><tr><td style="text-align: center;">
        <strong>{{ \App\Models\SituacionFinal::ESTADOS[$situacionFinal->situacion ?? 'no_registrada'] ?? 'Situación no registrada' }}</strong>
        @if($situacionFinal && in_array($situacionFinal->situacion, \App\Models\SituacionFinal::SITUACIONES_CON_CURSOS, true) && $situacionFinal->cursos)
            <div style="margin-top: 4px; line-height: 1.4;">{{ implode(' - ', $situacionFinal->cursos) }}</div>
        @endif
    </td></tr></tbody>
</table>
