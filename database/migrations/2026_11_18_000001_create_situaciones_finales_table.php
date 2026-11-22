<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('situaciones_finales', function (Blueprint $table) {
            $table->id();
            $table->string('dni', 8);
            $table->unsignedSmallInteger('anio');
            $table->string('situacion', 32);
            $table->json('cursos');
            $table->string('archivo', 1024);
            $table->timestamps();
            $table->unique(['dni', 'anio']);
        });

        DB::table('modulos')->insert([
            'codigo' => 'situaciones-finales',
            'nombre' => 'Importar situaciones finales',
            'ruta' => 'admin.situaciones-finales.index',
            'icono' => 'fa-file-import',
            'orden' => 73,
            'padre_id' => null,
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $modulo = DB::table('modulos')->where('codigo', 'situaciones-finales')->value('id');
        $admin = DB::table('roles')->where('nombre', 'admin')->value('id');
        if ($admin) {
            DB::table('rol_modulo')->insert([
                'rol_id' => $admin, 'modulo_id' => $modulo, 'activo' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $modulo = DB::table('modulos')->where('codigo', 'situaciones-finales')->value('id');
        if ($modulo) {
            DB::table('usuario_modulo_extra')->where('modulo_id', $modulo)->delete();
            DB::table('rol_modulo')->where('modulo_id', $modulo)->delete();
            DB::table('modulos')->where('id', $modulo)->delete();
        }
        Schema::dropIfExists('situaciones_finales');
    }
};
