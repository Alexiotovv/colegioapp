<?php

namespace Tests\Feature;

use App\Models\SituacionFinal;
use App\Http\Middleware\ModuloMiddleware;
use App\Http\Controllers\LibretaController;
use App\Models\Alumno;
use App\Models\AnioAcademico;
use App\Models\Aula;
use App\Models\Matricula;
use App\Models\Periodo;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\UploadedFile;
use Dompdf\Dompdf;
use Tests\TestCase;
use ZipArchive;

class SituacionFinalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('situaciones_finales', function (Blueprint $table) {
            $table->id();
            $table->string('dni');
            $table->unsignedSmallInteger('anio');
            $table->string('situacion');
            $table->json('cursos');
            $table->string('archivo');
            $table->timestamps();
            $table->unique(['dni', 'anio']);
        });
    }

    public function test_las_rutas_estan_protegidas_por_autenticacion_y_modulo(): void
    {
        foreach (['index', 'store', 'importar', 'confirmar', 'cancelar', 'update'] as $nombre) {
            $middleware = Route::getRoutes()->getByName('admin.situaciones-finales.'.$nombre)->gatherMiddleware();
            $this->assertContains('auth', $middleware);
            $this->assertContains('modulo:situaciones-finales', $middleware);
        }
        $this->get(route('admin.situaciones-finales.index'))->assertRedirect(route('login'));
    }

    public function test_confirmacion_crea_registro_y_no_reemplaza_si_hubo_cambios(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $dato = ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido', 'cursos' => [], 'archivo' => 'a.pdf', 'version' => null];
        $this->withSession(['situaciones_importacion' => ['resultados' => [$dato], 'errores' => [], 'token' => 'test']])
            ->post(route('admin.situaciones-finales.confirmar'), ['token' => 'test'])->assertSessionHas('success');
        $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido']);
        $dato['situacion'] = 'repite';
        $this->withSession(['situaciones_importacion' => ['resultados' => [$dato], 'errores' => [], 'token' => 'test']])
            ->post(route('admin.situaciones-finales.confirmar'), ['token' => 'test'])->assertSessionHasErrors('archivo');
        $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123456', 'situacion' => 'promovido']);
    }

    public function test_edicion_exige_cursos_y_conserva_el_archivo(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $registro = SituacionFinal::create(['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido', 'cursos' => [], 'archivo' => 'carpeta/a.pdf']);
        $ruta = route('admin.situaciones-finales.update', $registro);
        $this->put($ruta, ['dni' => '00123457', 'anio' => 2026, 'situacion' => 'requiere_recuperacion'])->assertSessionHasErrors('cursos');
        $this->put($ruta, ['dni' => '00123457', 'anio' => 2026, 'situacion' => 'requiere_recuperacion', 'cursos' => "Matemática\nInglés"])->assertSessionHasNoErrors();
        $registro->refresh();
        $this->assertSame(2026, $registro->anio);
        $this->assertSame(['Matemática', 'Inglés'], $registro->cursos);
        $this->assertSame('carpeta/a.pdf', $registro->archivo);
    }

    public function test_registro_manual_valida_cursos_y_unicidad_por_dni_y_anio(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $ruta = route('admin.situaciones-finales.store');
        $datos = ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'requiere_recuperacion'];
        $this->post($ruta, $datos)->assertSessionHasErrors('cursos');
        $this->assertDatabaseCount('situaciones_finales', 0);
        $datos['cursos'] = " Matemática \n Inglés ";
        $this->post($ruta, $datos)->assertSessionHas('success');
        $registro = SituacionFinal::where('dni', '00123456')->firstOrFail();
        $this->assertSame(['Matemática', 'Inglés'], $registro->cursos);
        $this->assertSame('Registro manual', $registro->archivo);
        $this->post($ruta, $datos)->assertSessionHasErrors('dni');
        $datos['anio'] = 2026;
        $datos['situacion'] = 'promovido';
        $this->post($ruta, $datos)->assertSessionHas('success');
        $this->assertDatabaseCount('situaciones_finales', 2);
        $this->assertSame([], SituacionFinal::where('anio', 2026)->firstOrFail()->cursos);
    }

    public function test_editar_no_permite_colision_de_dni_y_anio(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $registro = SituacionFinal::create(['dni' => '00123456', 'anio' => 2024, 'situacion' => 'promovido', 'cursos' => [], 'archivo' => 'a.pdf']);
        SituacionFinal::create(['dni' => '00123456', 'anio' => 2025, 'situacion' => 'repite', 'cursos' => [], 'archivo' => 'b.pdf']);
        $ruta = route('admin.situaciones-finales.update', $registro);
        $this->put($ruta, ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido'])->assertSessionHasErrors('dni');
        $this->assertSame(2024, $registro->fresh()->anio);
        $this->put($ruta, ['dni' => '00123457', 'anio' => 2025, 'situacion' => 'promovido'])->assertSessionHas('success');
        $this->put($ruta, ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido'])->assertSessionHasErrors('dni');
        $this->assertSame('00123457', $registro->fresh()->dni);
        $this->put($ruta, ['dni' => '00123456', 'anio' => 2024, 'situacion' => 'promovido'])->assertSessionHas('success');
        $this->put($ruta, ['dni' => '00123456', 'anio' => 2026, 'situacion' => 'promovido'])->assertSessionHas('success');
        $this->assertSame(2026, $registro->fresh()->anio);
        $this->assertSame('a.pdf', $registro->fresh()->archivo);
    }

    public function test_registro_manual_rechaza_datos_invalidos(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $this->post(route('admin.situaciones-finales.store'), ['dni' => '123', 'anio' => 1999, 'situacion' => 'inventado'])
            ->assertSessionHasErrors(['dni', 'anio', 'situacion']);
        $this->post(route('admin.situaciones-finales.store'), ['dni' => '00123456', 'anio' => [2025, 2026], 'situacion' => 'promovido'])
            ->assertSessionHasErrors('anio');
        $this->assertDatabaseCount('situaciones_finales', 0);
    }

    public function test_cuadro_muestra_situacion_y_cursos_o_sin_registro(): void
    {
        $situacion = new SituacionFinal(['situacion' => 'requiere_recuperacion', 'cursos' => ['Matemática', 'Inglés']]);
        $this->view('libretas.partials.situacion-final', ['situacionFinal' => $situacion])
            ->assertSee('Requiere Recuperación')->assertSee('Matemática - Inglés')
            ->assertDontSee('Pasa a Recuperación')
            ->assertSee('width: 60%; margin: 0 auto 12px;', false)
            ->assertSee('margin-top: 4px; line-height: 1.4;', false)
            ->assertSee('<td style="text-align: center;">', false);
        $this->view('libretas.partials.situacion-final', ['situacionFinal' => null])->assertSee('Situación no registrada');
    }

    public function test_situaciones_se_buscan_por_dni_y_anio_solo_en_cuarto_bimestre(): void
    {
        SituacionFinal::create(['dni' => '00123456', 'anio' => 2024, 'situacion' => 'repite', 'cursos' => [], 'archivo' => 'anterior.pdf']);
        SituacionFinal::create(['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido', 'cursos' => [], 'archivo' => 'actual.pdf']);
        $matricula = new Matricula();
        $alumno = new Alumno(['dni' => '00123456']);
        $aula = new Aula();
        $aula->setRelation('anioAcademico', new AnioAcademico(['anio' => 2025]));
        $matricula->setRelation('alumno', $alumno)->setRelation('aula', $aula);
        $metodo = new \ReflectionMethod(LibretaController::class, 'situacionesParaLibretas');
        $primero = new Periodo(['orden' => 1]);
        $cuarto = new Periodo(['orden' => 4]);
        $this->assertCount(0, $metodo->invoke(new LibretaController(), collect([$matricula]), $primero));
        $resultados = $metodo->invoke(new LibretaController(), collect([$matricula]), $cuarto);
        $this->assertCount(1, $resultados);
        $this->assertSame('promovido', $resultados->get('2025-00123456')->situacion);
    }

    public function test_importacion_zip_revisa_y_confirma_pdf_en_subcarpeta(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $pdf = new Dompdf();
        $pdf->loadHtml('<html><body>INFORME DE PROGRESO DE LAS COMPETENCIAS DEL ESTUDIANTE - 2025<br>DNI: 00123456<br>Situación al finalizar el período lectivo Promovido de Grado</body></html>', 'UTF-8');
        $pdf->render();
        $ruta = tempnam(sys_get_temp_dir(), 'libreta-test-');
        try {
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            $zip->addFromString('grado/seccion/libreta.pdf', $pdf->output());
            $zip->close();
            $archivo = new UploadedFile($ruta, 'libretas.zip', 'application/zip', null, true);
            $this->post(route('admin.situaciones-finales.importar'), ['archivo' => $archivo])->assertSessionHasNoErrors();
            $pendiente = session('situaciones_importacion');
            $this->assertNotNull($pendiente);
            $this->assertSame('grado/seccion/libreta.pdf', $pendiente['resultados'][0]['archivo']);
            $this->assertDatabaseCount('situaciones_finales', 0);
            $this->post(route('admin.situaciones-finales.confirmar'), ['token' => $pendiente['token']])->assertSessionHas('success');
            $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido']);
            $archivo = new UploadedFile($ruta, 'libretas.zip', 'application/zip', null, true);
            $this->post(route('admin.situaciones-finales.importar'), ['archivo' => $archivo])->assertSessionHasNoErrors();
            $revision = session('situaciones_importacion');
            $this->assertNotNull($revision['resultados'][0]['version']);
            $this->post(route('admin.situaciones-finales.confirmar'), ['token' => 'revision-incorrecta'])->assertSessionHasErrors('archivo');
            $this->post(route('admin.situaciones-finales.confirmar'), ['token' => $revision['token']])->assertSessionHas('success');
            $this->assertDatabaseCount('situaciones_finales', 1);
        } finally {
            if (is_file($ruta)) {
                unlink($ruta);
            }
        }
    }
}
