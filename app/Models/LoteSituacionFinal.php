<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoteSituacionFinal extends Model
{
    protected $table = 'lotes_situaciones_finales';

    protected $fillable = ['archivo_zip'];

    public function situaciones(): HasMany
    {
        return $this->hasMany(SituacionFinal::class, 'lote_id');
    }
}
