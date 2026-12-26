<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;
use ZipArchive;

class LibretasZip
{
    public function generar(array $datos): array
    {
        $nombres = [];
        foreach ($datos['matriculas'] as $matricula) {
            $alumno = $matricula->alumno;
            if (!$alumno || !trim((string) $alumno->dni)) {
                throw ValidationException::withMessages(['exportacion' => 'Hay alumnos sin DNI; corríjalo antes de descargar las libretas.']);
            }
            $nombre = $this->nombreSeguro(mb_strtoupper(trim("{$alumno->apellido_paterno} {$alumno->apellido_materno} {$alumno->nombres} - {$alumno->dni}"))).'.pdf';
            $clave = mb_strtolower($nombre);
            if (isset($nombres[$clave])) {
                throw ValidationException::withMessages(['exportacion' => 'Hay alumnos con el mismo nombre de archivo; revise sus nombres y DNI.']);
            }
            $nombres[$clave] = $nombre;
        }
        $nombres = array_values($nombres);

        $aula = $datos['aula'];
        $nombreZip = $this->nombreSeguro(($aula->grado->nivel->nombre ?? '').'-'.($aula->grado->nombre ?? '').($aula->seccion->nombre ?? '')).'.zip';
        $directorio = storage_path('app/private/libretas-'.Str::random(32));
        if (!File::makeDirectory($directorio, 0700, true)) {
            throw new RuntimeException('No se pudo crear el directorio temporal de libretas.');
        }

        $archivoZip = null;
        $completado = false;
        $zip = new ZipArchive();
        $zipAbierto = false;
        try {
            $archivoZip = tempnam(storage_path('app/private'), 'libretas-');
            if ($archivoZip === false || $zip->open($archivoZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo crear el ZIP de libretas.');
            }
            $zipAbierto = true;

            foreach ($datos['matriculas']->values() as $indice => $matricula) {
                $html = view('libretas.previsualizar-aula', array_merge($datos, [
                    'matriculas' => collect([$matricula]),
                ]))->render();
                $html = $this->incrustarImagenes($html, $datos['configLibreta']);
                $html = str_replace('</head>', '<style>@page { size: A4 portrait; margin: 10mm; }</style></head>', $html);
                $htmlPath = $directorio.DIRECTORY_SEPARATOR.'libreta.html';
                $pdfPath = $directorio.DIRECTORY_SEPARATOR.$indice.'.pdf';
                if (file_put_contents($htmlPath, $html) !== strlen($html)) {
                    throw new RuntimeException('No se pudo guardar la libreta temporal.');
                }

                $rutaUrl = str_replace('\\', '/', $htmlPath);
                $rutaUrl = implode('/', array_map('rawurlencode', explode('/', $rutaUrl)));
                $rutaUrl = str_replace('%3A', ':', $rutaUrl);
                $url = 'file://'.(str_starts_with($rutaUrl, '/') ? '' : '/').$rutaUrl;
                $proceso = new Process([
                    config('services.libretas.chrome'),
                    '--headless=new',
                    '--disable-gpu',
                    '--disable-extensions',
                    '--disable-background-networking',
                    '--no-first-run',
                    '--no-pdf-header-footer',
                    '--user-data-dir='.$directorio.DIRECTORY_SEPARATOR.'perfil',
                    '--print-to-pdf='.$pdfPath,
                    $url,
                ]);
                $proceso->setTimeout(120);
                if (PHP_OS_FAMILY !== 'Windows') {
                    $proceso->setEnv([
                        'HOME' => $directorio,
                        'XDG_CACHE_HOME' => $directorio.DIRECTORY_SEPARATOR.'cache',
                        'XDG_CONFIG_HOME' => $directorio.DIRECTORY_SEPARATOR.'config',
                    ]);
                }
                try {
                    $proceso->mustRun();
                } catch (ProcessSignaledException $e) {
                    $error = trim($proceso->getErrorOutput());
                    if ($error !== '') {
                        logger()->error('El navegador de libretas terminó inesperadamente.', ['error_navegador' => $error]);
                    }
                    throw $e;
                }
                if (!is_file($pdfPath) || file_get_contents($pdfPath, false, null, 0, 5) !== '%PDF-' || !$zip->addFile($pdfPath, $nombres[$indice])) {
                    throw new RuntimeException('No se pudo agregar una libreta PDF al ZIP.');
                }
            }

            if (!$zip->close()) {
                $zipAbierto = false;
                throw new RuntimeException('No se pudo finalizar el ZIP de libretas.');
            }
            $zipAbierto = false;
            $completado = true;
            return [$archivoZip, $nombreZip];
        } finally {
            if ($zipAbierto) {
                $zip->close();
            }
            $limpio = File::deleteDirectory($directorio);
            if ((!$completado || !$limpio) && is_string($archivoZip) && is_file($archivoZip)) {
                unlink($archivoZip);
            }
            if (!$limpio) {
                throw new RuntimeException('No se pudo eliminar el directorio temporal de libretas: '.$directorio);
            }
        }
    }

    private function nombreSeguro(string $nombre): string
    {
        $nombre = preg_replace('/[<>:"\/\\\\|?*\x00-\x1F]/u', '_', $nombre);
        $nombre = trim($nombre, " .");
        if ($nombre === '') {
            throw new RuntimeException('No se pudo construir un nombre de archivo válido.');
        }
        return $nombre;
    }

    private function incrustarImagenes(string $html, $config): string
    {
        $disco = Storage::disk('public');
        foreach (['logo_pais', 'logo_institucion', 'firma_director', 'firma_subdirector', 'firma_tutor'] as $campo) {
            $ruta = $config->{$campo};
            if (!$ruta || !$disco->exists($ruta)) {
                continue;
            }
            $contenido = $disco->get($ruta);
            $mime = $disco->mimeType($ruta);
            if ($contenido === null || !$mime || !str_starts_with($mime, 'image/')) {
                throw new RuntimeException('No se pudo leer una imagen de la configuración de libretas.');
            }
            $html = str_replace(e(Storage::url($ruta)), 'data:'.$mime.';base64,'.base64_encode($contenido), $html);
        }
        return $html;
    }
}
