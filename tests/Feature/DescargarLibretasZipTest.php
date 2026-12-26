<?php

namespace Tests\Feature;

use App\Http\Middleware\ModuloMiddleware;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

class DescargarLibretasZipTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('niveles', function (Blueprint $t) { $t->id(); $t->string('nombre'); $t->softDeletes(); });
        Schema::create('grados', function (Blueprint $t) { $t->id(); $t->string('nombre'); $t->integer('nivel_id'); $t->softDeletes(); });
        Schema::create('secciones', function (Blueprint $t) { $t->id(); $t->string('nombre'); });
        Schema::create('anio_academicos', function (Blueprint $t) { $t->id(); $t->integer('anio'); });
        Schema::create('aulas', function (Blueprint $t) {
            $t->id(); $t->string('nombre'); $t->integer('grado_id'); $t->integer('seccion_id');
            $t->integer('anio_academico_id'); $t->integer('docente_id')->nullable(); $t->softDeletes();
        });
        Schema::create('periodos', function (Blueprint $t) {
            $t->id(); $t->integer('anio_academico_id'); $t->string('nombre'); $t->integer('orden');
        });
        Schema::create('alumnos', function (Blueprint $t) {
            $t->id(); $t->string('apellido_paterno'); $t->string('apellido_materno'); $t->string('nombres');
            $t->string('dni')->nullable(); $t->softDeletes();
        });
        Schema::create('matriculas', function (Blueprint $t) {
            $t->id(); $t->integer('alumno_id'); $t->integer('aula_id'); $t->string('estado');
        });
        Schema::create('pagos_importados', function (Blueprint $t) {
            $t->id(); $t->integer('anio_emision'); $t->string('doc_facturacion_dni'); $t->string('dni_est')->nullable(); $t->decimal('marzo')->default(0);
        });
        Schema::create('configuracion_institucion', function (Blueprint $t) { $t->id(); $t->string('nombre'); });
        Schema::create('configuracion_libreta', function (Blueprint $t) { $t->id(); $t->string('dre')->nullable(); $t->string('ugel')->nullable(); });
        Schema::create('configuracion_libreta_cuadros', function (Blueprint $t) { $t->id(); $t->integer('nivel_id'); $t->text('cuadros'); });
        Schema::create('apreciaciones', function (Blueprint $t) { $t->id(); $t->integer('matricula_id'); $t->integer('periodo_id'); $t->text('apreciacion'); });
        foreach (['cursos', 'evaluaciones', 'tipos_inasistencia', 'competencias_transversales', 'tipos_otras_evaluaciones', 'eval_actitudinales'] as $tabla) {
            Schema::create($tabla, function (Blueprint $t) {
                $t->id(); $t->integer('nivel_id'); $t->boolean('activo'); $t->integer('orden'); $t->string('nombre'); $t->softDeletes();
            });
        }
        Schema::create('competencias', function (Blueprint $t) {
            $t->id(); $t->integer('curso_id'); $t->string('nombre'); $t->integer('orden'); $t->boolean('activo');
        });
        Schema::create('curso_aula_exclusiones', function (Blueprint $t) { $t->integer('curso_id'); $t->integer('aula_id'); });
        Schema::create('notas', function (Blueprint $t) {
            $t->id(); $t->integer('matricula_id'); $t->integer('competencia_id'); $t->integer('periodo_id'); $t->string('nota');
        });
        Schema::create('conclusiones_descriptivas', function (Blueprint $t) {
            $t->id(); $t->integer('nota_id'); $t->text('conclusion');
        });
        Schema::create('situaciones_finales', function (Blueprint $t) {
            $t->id(); $t->string('dni'); $t->integer('anio'); $t->string('situacion'); $t->text('cursos');
        });

        DB::table('niveles')->insert(['id' => 1, 'nombre' => 'Primaria']);
        DB::table('grados')->insert(['id' => 1, 'nombre' => '1', 'nivel_id' => 1]);
        DB::table('secciones')->insert(['id' => 1, 'nombre' => 'B']);
        DB::table('anio_academicos')->insert(['id' => 1, 'anio' => 2025]);
        DB::table('aulas')->insert(['id' => 1, 'nombre' => '1B', 'grado_id' => 1, 'seccion_id' => 1, 'anio_academico_id' => 1]);
        DB::table('periodos')->insert(['id' => 1, 'anio_academico_id' => 1, 'nombre' => 'IV Bimestre', 'orden' => 4]);
        DB::table('alumnos')->insert([
            ['id' => 1, 'apellido_paterno' => 'García', 'apellido_materno' => 'Pérez', 'nombres' => 'Ana', 'dni' => '00123456'],
            ['id' => 2, 'apellido_paterno' => 'López', 'apellido_materno' => 'Díaz', 'nombres' => 'Luis', 'dni' => '00123457'],
            ['id' => 3, 'apellido_paterno' => 'Retirado', 'apellido_materno' => 'Uno', 'nombres' => 'Juan', 'dni' => '00123458'],
        ]);
        DB::table('matriculas')->insert([
            ['id' => 1, 'alumno_id' => 1, 'aula_id' => 1, 'estado' => 'activa'],
            ['id' => 2, 'alumno_id' => 2, 'aula_id' => 1, 'estado' => 'activa'],
            ['id' => 3, 'alumno_id' => 3, 'aula_id' => 1, 'estado' => 'retirada'],
        ]);
        DB::table('pagos_importados')->insert([
            ['anio_emision' => 2025, 'doc_facturacion_dni' => '20123456789', 'dni_est' => '00123456', 'marzo' => 20],
            ['anio_emision' => 2024, 'doc_facturacion_dni' => '00123457', 'dni_est' => null, 'marzo' => 20],
        ]);
        DB::table('configuracion_institucion')->insert(['nombre' => 'Colegio de prueba']);
        DB::table('configuracion_libreta')->insert(['dre' => 'DRE prueba', 'ugel' => 'UGEL prueba']);
        DB::table('configuracion_libreta_cuadros')->insert(['nivel_id' => 1, 'cuadros' => '["cursos_competencias","apreciaciones_tutor"]']);
        DB::table('cursos')->insert(['id' => 1, 'nivel_id' => 1, 'activo' => true, 'orden' => 1, 'nombre' => 'Matemática']);
        DB::table('competencias')->insert(['id' => 1, 'curso_id' => 1, 'nombre' => 'Resuelve problemas', 'orden' => 1, 'activo' => true]);
        DB::table('notas')->insert([
            ['id' => 1, 'matricula_id' => 1, 'competencia_id' => 1, 'periodo_id' => 1, 'nota' => '18'],
            ['id' => 2, 'matricula_id' => 2, 'competencia_id' => 1, 'periodo_id' => 1, 'nota' => '12'],
        ]);
        DB::table('conclusiones_descriptivas')->insert([
            ['nota_id' => 1, 'conclusion' => 'Conclusión exclusiva de Ana'],
            ['nota_id' => 2, 'conclusion' => 'Conclusión exclusiva de Luis'],
        ]);
        DB::table('apreciaciones')->insert([
            ['matricula_id' => 1, 'periodo_id' => 1, 'apreciacion' => 'Comentario de Ana'],
            ['matricula_id' => 2, 'periodo_id' => 1, 'apreciacion' => 'Comentario de Luis'],
        ]);
        DB::table('situaciones_finales')->insert([
            ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido', 'cursos' => '[]'],
            ['dni' => '00123457', 'anio' => 2025, 'situacion' => 'repite', 'cursos' => '["Ciencia","Arte"]'],
        ]);
    }

    public function test_previsualizaciones_muestran_situacion_del_alumno_en_cuarto_bimestre(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        DB::table('periodos')->insert(['id' => 2, 'anio_academico_id' => 1, 'nombre' => 'III Bimestre', 'orden' => 3]);

        $this->get(route('admin.libretas.previsualizar', ['matricula_id' => 2, 'periodo_id' => 1]))
            ->assertOk()->assertSee('Permanece en el Grado')->assertSee('Ciencia - Arte')->assertDontSee('>Repite<', false);
        $this->get(route('admin.libretas.previsualizar', ['matricula_id' => 1, 'periodo_id' => 1]))
            ->assertOk()->assertSee('Promovido de grado')->assertDontSee('Permanece en el Grado');
        $this->get(route('admin.libretas.previsualizar-aula', ['aula_id' => 1, 'periodo_id' => 1]))
            ->assertOk()->assertSee('Promovido de grado')->assertSee('Permanece en el Grado')->assertSee('Ciencia - Arte');
        $this->get(route('admin.libretas.previsualizar', ['matricula_id' => 2, 'periodo_id' => 2]))
            ->assertOk()->assertDontSee('Permanece en el Grado');
    }

    public function test_ruta_protegida_y_filtro_validado(): void
    {
        $ruta = Route::getRoutes()->getByName('admin.libretas.descargar-zip');
        $this->assertContains('auth', $ruta->gatherMiddleware());
        $this->assertContains('modulo:libretas', $ruta->gatherMiddleware());
        $this->post(route('admin.libretas.descargar-zip'))->assertRedirect(route('login'));
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $this->post(route('admin.libretas.descargar-zip'), [
            'aula_id' => 1, 'periodo_id' => 1, 'solo_pagos_al_dia' => 1,
        ])->assertSessionHasErrors('mes_limite');
        $this->post(route('admin.libretas.descargar-zip'), [
            'aula_id' => 1, 'periodo_id' => 1, 'solo_pagos_al_dia' => 1, 'mes_limite' => 'enero',
        ])->assertSessionHasErrors('mes_limite');
    }

    public function test_zip_contiene_libretas_individuales_a4_y_respeta_pagos(): void
    {
        $chrome = config('services.libretas.chrome');
        if (!is_file($chrome)) {
            $this->markTestSkipped('Se requiere configurar LIBRETAS_CHROME para esta prueba.');
        }
        $python = new Process(['python', '-c', 'import pypdf']);
        $python->run();
        if (!$python->isSuccessful()) {
            $this->markTestSkipped('Se requiere pypdf para comprobar el contenido de los PDF.');
        }
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);

        foreach ([false, true] as $filtrado) {
            $respuesta = $this->post(route('admin.libretas.descargar-zip'), [
                'aula_id' => 1, 'periodo_id' => 1, 'solo_pagos_al_dia' => (int) $filtrado,
                'mes_limite' => $filtrado ? 'marzo' : '',
            ]);
            $respuesta->assertOk()->assertDownload('Primaria-1B.zip');
            $archivo = $respuesta->baseResponse->getFile()->getPathname();
            try {
                $zip = new ZipArchive();
                $this->assertTrue($zip->open($archivo));
                $this->assertSame($filtrado ? 1 : 2, $zip->numFiles);
                $this->assertNotFalse($zip->locateName('GARCÍA PÉREZ ANA - 00123456.pdf'));
                $this->assertSame(!$filtrado, $zip->locateName('LÓPEZ DÍAZ LUIS - 00123457.pdf') !== false);
                $zip->close();

                $comprobar = new Process(['python', '-c', <<<'PY'
import io, sys, zipfile
from pypdf import PdfReader
with zipfile.ZipFile(sys.argv[1]) as z:
    for name in z.namelist():
        pdf = PdfReader(io.BytesIO(z.read(name)))
        text = " ".join(page.extract_text() for page in pdf.pages)
        expected, forbidden = ("Ana", "Luis") if "ANA" in name else ("Luis", "Ana")
        assert expected in text and forbidden not in text, (name, text)
        assert ("Comentario de " + expected) in text, (name, text)
        assert ("Conclusión exclusiva de " + expected) in text, (name, text)
        assert "Matemática" in text and "Resuelve problemas" in text, text
        if expected == "Ana":
            assert "Promovido" in text, text
            assert "Permanece en el Grado" not in text, text
        else:
            assert "Permanece en el Grado" in text and "Repite" not in text, text
            assert "Ciencia - Arte" in " ".join(text.split()), text
        for page in pdf.pages:
            assert abs(float(page.mediabox.width) - 595.28) < 1
            assert abs(float(page.mediabox.height) - 841.89) < 1
PY, $archivo]);
                $comprobar->mustRun();
                $this->assertTrue($comprobar->isSuccessful());
            } finally {
                if (is_file($archivo)) {
                    unlink($archivo);
                }
            }
        }
    }

    public function test_no_genera_zip_si_falta_dni_o_no_hay_alumnos_filtrados(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        DB::table('alumnos')->where('id', 1)->update(['dni' => null]);
        $this->post(route('admin.libretas.descargar-zip'), ['aula_id' => 1, 'periodo_id' => 1])
            ->assertSessionHasErrors('exportacion');
        DB::table('pagos_importados')->delete();
        $this->post(route('admin.libretas.descargar-zip'), [
            'aula_id' => 1, 'periodo_id' => 1, 'solo_pagos_al_dia' => 1, 'mes_limite' => 'marzo',
        ])->assertSessionHasErrors('exportacion');
    }

    public function test_rechaza_nombres_duplicados_y_notifica_fallos_del_navegador(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        DB::table('alumnos')->where('id', 2)->update([
            'apellido_paterno' => 'García', 'apellido_materno' => 'Pérez', 'nombres' => 'Ana', 'dni' => '00123456',
        ]);
        $datos = ['aula_id' => 1, 'periodo_id' => 1];
        $this->post(route('admin.libretas.descargar-zip'), $datos)
            ->assertSessionHasErrors(['exportacion' => 'Hay alumnos con el mismo nombre de archivo; revise sus nombres y DNI.']);

        DB::table('alumnos')->where('id', 2)->update(['dni' => '00123457']);
        config(['services.libretas.chrome' => 'navegador-inexistente']);
        $this->post(route('admin.libretas.descargar-zip'), $datos)
            ->assertSessionHasErrors(['exportacion' => 'No se pudo generar el ZIP. Revise la configuración del navegador y los registros del servidor.']);
    }
}
