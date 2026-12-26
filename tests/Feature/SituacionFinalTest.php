<?php

namespace Tests\Feature;

use App\Models\SituacionFinal;
use App\Models\LoteSituacionFinal;
use App\Models\User;
use App\Models\Role;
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
        Schema::create('lotes_situaciones_finales', function (Blueprint $table) {
            $table->id();
            $table->string('archivo_zip');
            $table->timestamps();
        });
        Schema::create('situaciones_finales', function (Blueprint $table) {
            $table->id();
            $table->string('dni');
            $table->unsignedSmallInteger('anio');
            $table->string('situacion');
            $table->json('cursos');
            $table->string('archivo');
            $table->foreignId('lote_id')->nullable()->constrained('lotes_situaciones_finales')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['dni', 'anio']);
        });
    }

    public function test_las_rutas_estan_protegidas_por_autenticacion_y_modulo(): void
    {
        foreach (['index', 'store', 'importar', 'confirmar', 'cancelar', 'update', 'lotes.index', 'lotes.confirmar-eliminar', 'lotes.eliminar'] as $nombre) {
            $middleware = Route::getRoutes()->getByName('admin.situaciones-finales.'.$nombre)->gatherMiddleware();
            $this->assertContains('auth', $middleware);
            $this->assertContains('modulo:situaciones-finales', $middleware);
        }
        $this->get(route('admin.situaciones-finales.index'))->assertRedirect(route('login'));
    }

    public function test_lotes_se_cargan_paginados_y_filtrados_en_el_modal(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $usuario = \Mockery::mock(User::class)->makePartial();
        $usuario->name = 'Usuario de prueba';
        $usuario->setRelation('role', new Role(['nombre' => 'docente']));
        $usuario->shouldReceive('getModulosPermitidos')->andReturn(collect());
        $this->actingAs($usuario);
        for ($i = 1; $i <= 12; $i++) {
            LoteSituacionFinal::create(['archivo_zip' => sprintf('primaria-%02d.zip', $i)]);
        }
        LoteSituacionFinal::create(['archivo_zip' => 'secundaria.zip']);

        $this->get(route('admin.situaciones-finales.index'))
            ->assertOk()->assertSee('Ver lotes importados')->assertDontSee('primaria-12.zip');
        $ruta = route('admin.situaciones-finales.lotes.index');
        $primera = $this->get($ruta.'?buscar=primaria');
        $primera->assertOk()->assertSee('primaria-12.zip')->assertDontSee('primaria-01.zip')
            ->assertDontSee('secundaria.zip')->assertViewHas('lotes', fn ($lotes) => $lotes->total() === 12 && $lotes->count() === 10);
        $this->get($ruta.'?buscar=primaria&page=2')
            ->assertOk()->assertSee('primaria-01.zip')->assertDontSee('primaria-12.zip')
            ->assertViewHas('lotes', fn ($lotes) => $lotes->total() === 12 && $lotes->count() === 2);
        $this->get($ruta.'?buscar=inexistente')->assertOk()->assertSee('No se encontraron importaciones agrupadas.');
        $this->getJson($ruta.'?buscar[]=invalido')->assertUnprocessable()->assertJsonValidationErrors('buscar');
    }

    public function test_confirmacion_crea_registro_y_no_reemplaza_si_hubo_cambios(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $dato = ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido', 'cursos' => [], 'archivo' => 'a.pdf', 'version' => null];
        $this->withSession(['situaciones_importacion' => ['resultados' => [$dato], 'errores' => [], 'token' => 'test', 'archivo_zip' => 'prueba.zip']])
            ->post(route('admin.situaciones-finales.confirmar'), ['token' => 'test'])->assertSessionHas('success');
        $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido']);
        $dato['situacion'] = 'repite';
        $this->withSession(['situaciones_importacion' => ['resultados' => [$dato], 'errores' => [], 'token' => 'test', 'archivo_zip' => 'prueba.zip']])
            ->post(route('admin.situaciones-finales.confirmar'), ['token' => 'test'])->assertSessionHasErrors('archivo');
        $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123456', 'situacion' => 'promovido']);
        $this->assertDatabaseCount('lotes_situaciones_finales', 1);
    }

    public function test_confirmacion_fallida_no_deja_lote_ni_registros_parciales(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $base = ['anio' => 2025, 'situacion' => 'promovido', 'cursos' => [], 'archivo' => 'a.pdf', 'version' => null];
        SituacionFinal::create(['dni' => '00123457', 'anio' => 2025, 'situacion' => 'repite', 'cursos' => [], 'archivo' => 'otro.pdf']);
        $datos = [
            'resultados' => [$base + ['dni' => '00123456'], $base + ['dni' => '00123457']],
            'errores' => [], 'token' => 'test', 'archivo_zip' => 'prueba.zip',
        ];
        $this->withSession(['situaciones_importacion' => $datos])
            ->post(route('admin.situaciones-finales.confirmar'), ['token' => 'test'])->assertSessionHasErrors('archivo');
        $this->assertDatabaseCount('lotes_situaciones_finales', 0);
        $this->assertDatabaseMissing('situaciones_finales', ['dni' => '00123456']);
        $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123457', 'situacion' => 'repite']);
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

    public function test_permanencia_permite_guardar_editar_y_vaciar_cursos(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $base = ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'repite'];
        $this->post(route('admin.situaciones-finales.store'), $base + ['cursos' => " Matemática \n Inglés "])
            ->assertSessionHas('success');
        $registro = SituacionFinal::where('dni', $base['dni'])->firstOrFail();
        $this->assertSame(['Matemática', 'Inglés'], $registro->cursos);

        $registro->update(['archivo' => 'importado.pdf']);
        $ruta = route('admin.situaciones-finales.update', $registro);
        $this->put($ruta, $base + ['cursos' => "Ciencia\nArte"])->assertSessionHas('success');
        $this->assertSame(['Ciencia', 'Arte'], $registro->fresh()->cursos);
        $this->assertSame('importado.pdf', $registro->fresh()->archivo);
        $this->put($ruta, $base + ['cursos' => ''])->assertSessionHas('success');
        $this->assertSame([], $registro->fresh()->cursos);
        $this->put($ruta, array_merge($base, ['situacion' => 'promovido', 'cursos' => 'Arte']))->assertSessionHas('success');
        $this->assertSame([], $registro->fresh()->cursos);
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
        $this->view('libretas.partials.situacion-final', ['situacionFinal' => new SituacionFinal(['situacion' => 'repite', 'cursos' => []])])
            ->assertSee('Permanece en el Grado')->assertDontSee('>Repite<', false);
        $this->view('libretas.partials.situacion-final', ['situacionFinal' => new SituacionFinal(['situacion' => 'repite', 'cursos' => ['Ciencia', 'Arte']])])
            ->assertSee('Permanece en el Grado')->assertSee('Ciencia - Arte');
        $this->view('libretas.partials.situacion-final', ['situacionFinal' => new SituacionFinal(['situacion' => 'promovido', 'cursos' => ['Ciencia']])])
            ->assertDontSee('Ciencia');
    }

    public function test_situacion_existente_muestra_nuevo_nombre_y_conserva_su_valor(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $usuario = \Mockery::mock(User::class)->makePartial();
        $usuario->name = 'Usuario de prueba';
        $usuario->setRelation('role', new Role(['nombre' => 'docente']));
        $usuario->shouldReceive('getModulosPermitidos')->andReturn(collect());
        $this->actingAs($usuario);
        $registro = SituacionFinal::create(['dni' => '00123456', 'anio' => 2025, 'situacion' => 'repite', 'cursos' => [], 'archivo' => 'a.pdf']);
        $pendiente = ['archivo_zip' => 'prueba.zip', 'errores' => [], 'token' => 'test', 'resultados' => [[
            'dni' => '00123456', 'anio' => 2025, 'situacion' => 'repite', 'cursos' => [], 'archivo' => 'a.pdf', 'version' => null,
        ]]];

        $respuesta = $this->withSession(['situaciones_importacion' => $pendiente])
            ->get(route('admin.situaciones-finales.index'))
            ->assertOk()->assertDontSee('>Repite<', false);
        $this->assertSame(4, substr_count($respuesta->getContent(), 'Permanece en el Grado'));
        $this->put(route('admin.situaciones-finales.update', $registro), [
            'dni' => '00123456', 'anio' => 2025, 'situacion' => 'repite',
        ])->assertSessionHasNoErrors();
        $this->assertSame('repite', $registro->fresh()->situacion);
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
            $this->assertSame('libretas.zip', $pendiente['archivo_zip']);
            $this->assertSame('grado/seccion/libreta.pdf', $pendiente['resultados'][0]['archivo']);
            $this->assertDatabaseCount('situaciones_finales', 0);
            $this->post(route('admin.situaciones-finales.confirmar'), ['token' => $pendiente['token']])->assertSessionHas('success');
            $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123456', 'anio' => 2025, 'situacion' => 'promovido']);
            $primero = SituacionFinal::where('dni', '00123456')->firstOrFail()->lote_id;
            $archivo = new UploadedFile($ruta, 'libretas.zip', 'application/zip', null, true);
            $this->post(route('admin.situaciones-finales.importar'), ['archivo' => $archivo])->assertSessionHasNoErrors();
            $revision = session('situaciones_importacion');
            $this->assertNotNull($revision['resultados'][0]['version']);
            $this->post(route('admin.situaciones-finales.confirmar'), ['token' => 'revision-incorrecta'])->assertSessionHasErrors('archivo');
            $this->post(route('admin.situaciones-finales.confirmar'), ['token' => $revision['token']])->assertSessionHas('success');
            $this->assertDatabaseCount('situaciones_finales', 1);
            $segundo = SituacionFinal::where('dni', '00123456')->firstOrFail()->lote_id;
            $this->assertNotEquals($primero, $segundo);
            $this->assertDatabaseCount('lotes_situaciones_finales', 2);
            $this->delete(route('admin.situaciones-finales.lotes.eliminar', $primero), ['cantidad' => 0, 'confirmar' => 1])->assertSessionHas('success');
            $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123456', 'lote_id' => $segundo]);
        } finally {
            if (is_file($ruta)) {
                unlink($ruta);
            }
        }
    }

    public function test_eliminar_lote_exige_confirmacion_y_protege_otros_registros(): void
    {
        $this->withoutMiddleware([Authenticate::class, ModuloMiddleware::class]);
        $usuario = \Mockery::mock(User::class)->makePartial();
        $usuario->name = 'Usuario de prueba';
        $usuario->setRelation('role', new Role(['nombre' => 'docente']));
        $usuario->shouldReceive('getModulosPermitidos')->andReturn(collect());
        $this->actingAs($usuario);
        $lote = LoteSituacionFinal::create(['archivo_zip' => 'libretas.zip']);
        $otro = LoteSituacionFinal::create(['archivo_zip' => 'libretas.zip']);
        $base = ['anio' => 2025, 'situacion' => 'promovido', 'cursos' => [], 'archivo' => 'libreta.pdf'];
        $registro = SituacionFinal::create($base + ['dni' => '00123456', 'lote_id' => $lote->id]);
        SituacionFinal::create($base + ['dni' => '00123457', 'lote_id' => $otro->id]);
        SituacionFinal::create($base + ['dni' => '00123458']);
        $ruta = route('admin.situaciones-finales.lotes.eliminar', $lote);
        $this->get(route('admin.situaciones-finales.lotes.confirmar-eliminar', $lote))
            ->assertOk()->assertSee('libretas.zip')->assertSee('No se restaurarán datos');
        $this->delete($ruta, ['cantidad' => 1])->assertSessionHasErrors('confirmar');
        $this->delete($ruta, ['cantidad' => 0, 'confirmar' => 1])->assertSessionHasErrors('cantidad');
        $this->assertDatabaseCount('situaciones_finales', 3);
        $registro->update(['situacion' => 'repite']);
        $this->delete($ruta, ['cantidad' => 1, 'confirmar' => 1])->assertSessionHas('success');
        $this->assertDatabaseMissing('situaciones_finales', ['dni' => '00123456']);
        $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123457', 'lote_id' => $otro->id]);
        $this->assertDatabaseHas('situaciones_finales', ['dni' => '00123458', 'lote_id' => null]);
        $this->assertDatabaseMissing('lotes_situaciones_finales', ['id' => $lote->id]);
        $this->assertDatabaseHas('lotes_situaciones_finales', ['id' => $otro->id]);
    }
}
