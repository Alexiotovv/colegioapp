<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigracionSituacionFinalTest extends TestCase
{
    public function test_migracion_de_lotes_conserva_registros_anteriores(): void
    {
        Schema::create('situaciones_finales', function (Blueprint $table) {
            $table->id();
            $table->string('dni');
        });
        DB::table('situaciones_finales')->insert(['dni' => '00123456']);
        $migracion = require database_path('migrations/2026_11_22_000001_add_lotes_situaciones_finales.php');
        $migracion->up();
        $this->assertTrue(Schema::hasTable('lotes_situaciones_finales'));
        $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123456', 'lote_id' => null]);
        $migracion->down();
        $this->assertFalse(Schema::hasTable('lotes_situaciones_finales'));
        $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123456']);
    }

    public function test_crea_tabla_y_modulo_con_acceso_inicial_de_administrador(): void
    {
        Schema::create('modulos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->string('nombre');
            $table->string('ruta')->nullable();
            $table->string('icono')->nullable();
            $table->integer('orden');
            $table->string('padre_id')->nullable();
            $table->boolean('activo');
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
        });
        foreach (['rol_modulo', 'usuario_modulo_extra'] as $tabla) {
            Schema::create($tabla, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('modulo_id');
                $table->unsignedBigInteger('rol_id')->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();
            });
        }
        DB::table('roles')->insert(['nombre' => 'admin']);
        $migracion = require database_path('migrations/2026_11_18_000001_create_situaciones_finales_table.php');
        $migracion->up();
        $this->assertTrue(Schema::hasTable('situaciones_finales'));
        $modulo = DB::table('modulos')->where('codigo', 'situaciones-finales')->first();
        $this->assertNotNull($modulo);
        $this->assertDatabaseHas('rol_modulo', ['rol_id' => 1, 'modulo_id' => $modulo->id, 'activo' => true]);
        $migracion->down();
        $this->assertFalse(Schema::hasTable('situaciones_finales'));
        $this->assertDatabaseMissing('modulos', ['codigo' => 'situaciones-finales']);
    }
}
