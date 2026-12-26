<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SituacionFinal extends Model
{
    protected $table = 'situaciones_finales';

    protected $fillable = ['dni', 'anio', 'situacion', 'cursos', 'archivo', 'lote_id'];

    protected $casts = ['cursos' => 'array', 'anio' => 'integer'];

    public const ESTADOS = [
        'promovido' => 'Promovido de grado',
        'requiere_recuperacion' => 'Requiere Recuperación',
        'repite' => 'Permanece en el Grado',
        'no_registrada' => 'Situación no registrada',
    ];

    public const SITUACIONES_CON_CURSOS = ['requiere_recuperacion', 'repite'];
}
