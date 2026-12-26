<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Importación de situaciones finales

El módulo **Importar situaciones finales** lee libretas PDF con texto seleccionable dentro de un ZIP, incluyendo sus subcarpetas. Identifica el DNI y año de la primera página y la situación de las dos últimas páginas. Antes de guardar se muestran los archivos que no se pudieron leer y los registros que reemplazarán datos existentes; debe confirmarse la importación. Los datos se vinculan por DNI y año académico y pueden editarse desde el módulo. La situación se muestra en las previsualizaciones al seleccionar el cuarto bimestre.

Instalación en el servidor:

1. Instalar Python 3 y ejecutar `python -m pip install -r requirements-libretas.txt` con el mismo intérprete que utilizará PHP.
2. Si el intérprete no se encuentra como `python` en el PATH del servidor, configurar `SITUACIONES_PYTHON` en `.env` con su ruta absoluta y limpiar la caché de configuración con `php artisan config:clear`.
3. Ejecutar `php artisan migrate`. El administrador recibe acceso inicial al módulo; otros roles o usuarios pueden habilitarse mediante los permisos del sistema.
4. Verificar los límites `upload_max_filesize`, `post_max_size` y el tiempo máximo de ejecución de PHP para los ZIP previstos. El módulo admite hasta 50 MB por ZIP, 1000 PDF, 10 MB por PDF y 200 MB descomprimidos.

Los PDF escaneados sin texto, cifrados o con formatos no reconocidos se notifican y no se importan. Revise las situaciones y cursos antes de confirmar. También pueden crearse registros manuales y editar su DNI, año, situación y cursos; cada combinación de DNI y año debe ser única. Los registros manuales se identifican como «Registro manual» en la columna de archivo. La sesión debe usar almacenamiento del lado del servidor (por ejemplo, `database` o `file`) para conservar la revisión pendiente.

La situación «Permanece en el Grado» conserva el código interno `repite`; la importación reconoce tanto el texto nuevo como «Repite» en los PDF existentes.
En esta situación los cursos son opcionales y pueden añadirse o editarse manualmente; se muestran en la libreta del cuarto bimestre. Al confirmar una nueva importación del mismo DNI y año, sus datos pueden reemplazarse.

Cada importación confirmada se agrupa por ZIP y fecha. El módulo permite eliminar un lote previa confirmación: se eliminan únicamente los registros que todavía pertenecen al lote, incluidos los editados; los reasignados a importaciones posteriores no se eliminan. La eliminación no restaura los datos que hubieran sido reemplazados. Los registros anteriores a esta función no tienen un ZIP identificable y permanecen sin agrupar.

## Descargar libretas por aula

En **Exportar Libretas**, seleccione aula y periodo y pulse **Descargar Libretas ZIP**. Se aplican las mismas opciones de pagos que en la previsualización. El ZIP contiene un PDF A4 por alumno, con apellidos, nombres y DNI; si faltan DNI o hay nombres de archivo duplicados, deben corregirse antes de descargar.

El servidor necesita la extensión ZIP de PHP y Google Chrome o Chromium con soporte para ejecución sin interfaz. Configure `LIBRETAS_CHROME` en `.env` con la ruta absoluta del ejecutable; por defecto se usa Chrome en su ubicación habitual de Windows o `chromium` en otros sistemas. Después de cambiar la configuración, ejecute `php artisan config:clear`. El usuario del servidor web debe poder ejecutar el navegador y escribir en `storage/app/private`. La generación puede tardar según el tamaño del aula; ajuste los tiempos límite del servidor web y de PHP si fuera necesario.

En Linux, la exportación proporciona al navegador directorios temporales privados para su entorno y caché. Si el navegador termina inesperadamente, revise su salida en los registros de Laravel; no es necesario ejecutar Chrome como root ni desactivar su sandbox.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
