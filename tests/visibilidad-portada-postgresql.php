<?php

declare(strict_types=1);

use App\Administracion\ConfiguracionPortada;
use App\Administracion\NombresAutores;
use App\Administracion\PreguntasFrecuentes;
use App\Administracion\ServiciosPortada;
use App\Controller\SeoController;
use App\Repository\ConfiguracionPortadaRepository;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use DoctrineMigrations\Version20261120000300;
use DoctrineMigrations\Version20261203000300;
use DoctrineMigrations\Version20261203000400;
use DoctrineMigrations\Version20261204000100;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;

require getenv('ZENLI_TEST_AUTOLOAD') ?: __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../src/Administracion/ConfiguracionPortada.php';
require __DIR__.'/../src/Administracion/NombresAutores.php';
require __DIR__.'/../src/Administracion/PreguntasFrecuentes.php';
require __DIR__.'/../src/Administracion/ServiciosPortada.php';
require __DIR__.'/../src/Controller/SeoController.php';
require __DIR__.'/../src/Doctrine/InstanteType.php';
require __DIR__.'/../src/Entity/ConfiguracionPortada.php';
require __DIR__.'/../src/Entity/PreguntaFrecuente.php';
require __DIR__.'/../src/Entity/ServicioPortada.php';
require __DIR__.'/../src/Repository/ConfiguracionPortadaRepository.php';
require __DIR__.'/../migrations/Version20261120000300.php';
require __DIR__.'/../migrations/Version20261203000300.php';
require __DIR__.'/../migrations/Version20261203000400.php';
require __DIR__.'/../migrations/Version20261204000100.php';

$socket = $argv[1] ?? '';
if (!preg_match('~\A/tmp/zenli-agenda-pg\.[A-Za-z0-9]+\z~', $socket) || !is_file($socket.'/datos/PG_VERSION') || !file_exists($socket.'/.s.PGSQL.5432')) {
    throw new RuntimeException('Ejecutá la prueba con tests/visibilidad-portada-postgresql.sh.');
}
$conexion = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => $socket, 'user' => 'zenli_pruebas', 'dbname' => 'postgres']);
$conexion->executeStatement("CREATE TABLE usuarios (id BIGINT PRIMARY KEY, email VARCHAR(180) NOT NULL DEFAULT 'admin@zenli.test')");
$conexion->executeStatement('CREATE TABLE profesionales (id BIGINT PRIMARY KEY, usuario_id BIGINT REFERENCES usuarios(id), nombre VARCHAR(120) NOT NULL)');
$conexion->executeStatement('INSERT INTO usuarios (id, email) VALUES (1, \'uno@zenli.test\'), (2, \'dos@zenli.test\')');
$conexion->executeStatement("CREATE TABLE configuracion_portada (id SMALLINT PRIMARY KEY, telefono VARCHAR(16) NOT NULL, imagen BYTEA, imagen_tipo VARCHAR(20), imagen_version CHAR(64), instagram TEXT, facebook TEXT, direccion TEXT NOT NULL DEFAULT 'Dirección', horarios TEXT NOT NULL DEFAULT 'Horario', solo_imagen BOOLEAN NOT NULL DEFAULT FALSE, actualizado_por BIGINT NOT NULL, actualizado_en TIMESTAMPTZ NOT NULL DEFAULT now())");
$conexion->executeStatement("INSERT INTO configuracion_portada (id, telefono, actualizado_por) VALUES (1, '+5492616356192', 1)");
$conexion->executeStatement("CREATE TABLE servicios_portada (id SERIAL PRIMARY KEY, nombre VARCHAR(100) NOT NULL, titulo_web VARCHAR(120), subtitulo_web VARCHAR(160), descripcion_corta VARCHAR(255) NOT NULL DEFAULT '', detalle TEXT, beneficios TEXT, indicaciones TEXT, duracion_web VARCHAR(80), precio_web VARCHAR(80), imagen BYTEA, imagen_tipo VARCHAR(20), imagen_version CHAR(64), orden INTEGER NOT NULL DEFAULT 0, visible BOOLEAN NOT NULL DEFAULT TRUE, vigente BOOLEAN NOT NULL DEFAULT TRUE, duracion_minima INTEGER, profesionales_requeridos INTEGER, creado_por VARCHAR(100), creado_en TIMESTAMPTZ, actualizado_por VARCHAR(100) NOT NULL DEFAULT '1', actualizado_en TIMESTAMPTZ NOT NULL DEFAULT now())");
foreach ([new Version20261120000300($conexion, new NullLogger()), new Version20261203000300($conexion, new NullLogger()), new Version20261203000400($conexion, new NullLogger()), new Version20261204000100($conexion, new NullLogger())] as $migracion) {
    $migracion->up(new Schema());
    foreach ($migracion->getSql() as $consulta) {
        $conexion->executeStatement($consulta->getStatement(), $consulta->getParameters(), $consulta->getTypes());
    }
}
$verificar = static function (bool $condicion, string $mensaje): void {
    if (!$condicion) throw new RuntimeException($mensaje);
};
App\Doctrine\InstanteType::registrar();
$configuracion = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/../src/Entity'], true);
$configuracion->enableNativeLazyObjects(true);
$entidades = new EntityManager($conexion, $configuracion);
$portada = new ConfiguracionPortada(new ConfiguracionPortadaRepository($entidades));
$inicial = array_fill_keys(ConfiguracionPortada::SECCIONES, true);
$verificar($portada->consultar()['visibilidad'] === $inicial, 'Una fila existente debe comenzar visible.');
foreach (ConfiguracionPortada::SECCIONES as $seccion) {
    $portada->cambiarVisibilidad($seccion, false, '2');
    $inicial[$seccion] = false;
    $verificar($portada->consultar()['visibilidad'] === $inicial, 'Cada cambio debe persistir independientemente.');
}
$portada->guardar('+5492616356192', null, false, '1', null, null, 'Dirección conservada', 'Horario conservado');
$portada->cambiarModo(true, '1');
$portada->cambiarVisibilidad('servicios', true, '2');
$inicial['servicios'] = true;
$datos = $portada->consultar();
$verificar($datos['visibilidad'] === $inicial && $datos['direccion'] === 'Dirección conservada' && $datos['horarios'] === 'Horario conservado' && $datos['solo_imagen'], 'Debe conservar datos y modo al cambiar visibilidad.');
$verificar((string) $conexion->fetchOne('SELECT actualizado_por FROM configuracion_portada WHERE id = 1') === '2', 'Debe registrar el autor.');
$entidades->find(App\Entity\ConfiguracionPortada::class, 1);
$conexion->executeStatement("UPDATE configuracion_portada SET direccion = 'Cambio externo' WHERE id = 1");
$verificar($portada->consultar()['direccion'] === 'Cambio externo', 'La lectura no debe usar una entidad obsoleta.');
$conexion->executeStatement('ALTER TABLE configuracion_portada ADD CONSTRAINT imagen_completa CHECK ((imagen IS NULL AND imagen_tipo IS NULL AND imagen_version IS NULL) OR (imagen IS NOT NULL AND imagen_tipo IS NOT NULL AND imagen_version IS NOT NULL))');
try {
    (new ConfiguracionPortadaRepository($entidades))->actualizar(['telefono' => '+5492611111111'], '2', [base64_encode('imagen'), null, null]);
    throw new RuntimeException('Debe rechazar una imagen incompleta.');
} catch (Doctrine\DBAL\Exception\DriverException) {
}
$verificar($portada->consultar()['telefono'] === '+5492616356192', 'Un error de imagen debe revertir también el texto.');
$rutaImagen = $socket.'/portada.png';
$bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/aXcAAAAASUVORK5CYII=');
file_put_contents($rutaImagen, $bytes);
$archivo = new Symfony\Component\HttpFoundation\File\UploadedFile($rutaImagen, 'portada.png', 'image/png', null, true);
$portada->guardar('+5492616356192', $archivo, false, '1');
$version = hash('sha256', $bytes);
$verificar(base64_decode($portada->imagen($version)['contenido']) === $bytes, 'La imagen debe conservar sus bytes.');
$portada->guardar('+5492616356192', null, false, '1');
$verificar($portada->consultar()['imagen'] === '/api/portada/imagen/'.$version, 'La edición parcial debe conservar la imagen.');
$portada->guardar('+5492616356192', null, true, '1');
$verificar($portada->imagen($version) === false && $portada->consultar()['imagen'] === null, 'Restaurar debe quitar la imagen y la versión.');

// Personalización de textos e imágenes por sección (Etapa 3)
$seccionesIniciales = $portada->consultar()['secciones'];
$verificar($seccionesIniciales['hero']['ceja'] === 'Método Zenli' && $seccionesIniciales['nosotras']['titulo'] === 'Nuestro espacio' && $seccionesIniciales['nosotras']['imagen'] === null, 'Las secciones deben devolver textos originales y sin imagen personalizada.');

$archivoSeccion = new Symfony\Component\HttpFoundation\File\UploadedFile($rutaImagen, 'espacio.png', 'image/png', null, true);
$portada->guardarSeccion('nosotras', [
    'titulo' => 'Nuestro espacio en Mendoza',
    'texto' => "Un lugar pensado para bajar el ritmo.\r\nTe esperamos.",
    'boton' => 'Consultanos',
], false, $archivoSeccion, false, '2');

$consultaSeccion = $portada->consultar();
$verificar($consultaSeccion['secciones']['nosotras']['titulo'] === 'Nuestro espacio en Mendoza', 'Debe persistir el título personalizado de Nuestro espacio.');
$verificar($consultaSeccion['secciones']['nosotras']['texto'] === "Un lugar pensado para bajar el ritmo.\nTe esperamos.", 'Debe conservar saltos de línea en el texto.');
$verificar($consultaSeccion['secciones']['nosotras']['boton'] === 'Consultanos', 'Debe persistir el botón personalizado.');
$verificar($consultaSeccion['secciones']['nosotras']['imagen'] === '/api/portada/secciones/nosotras/imagen/'.$version, 'Debe exponer la URL versionada de la imagen de sección.');
$verificar(base64_decode($portada->imagenSeccion('nosotras', $version)['contenido']) === $bytes, 'Debe servir los bytes exactos de la imagen de sección.');

$portada->guardarSeccion('hero', [
    'ceja' => 'Bienestar en Mendoza',
    'titulo' => "Pausa, calma\ny armonía",
    'subtitulo' => 'Sesiones personalizadas para cada necesidad.',
    'boton' => 'Ver tratamientos',
], false, null, false, '1');
$consultaSeccion = $portada->consultar();
$verificar($consultaSeccion['secciones']['hero']['ceja'] === 'Bienestar en Mendoza' && $consultaSeccion['secciones']['nosotras']['titulo'] === 'Nuestro espacio en Mendoza', 'Editar una sección no debe pisar los cambios de otra.');

$portada->guardarSeccion('nosotras', [], true, null, true, '1');
$consultaSeccion = $portada->consultar();
$verificar($consultaSeccion['secciones']['nosotras']['titulo'] === 'Nuestro espacio' && $consultaSeccion['secciones']['nosotras']['imagen'] === null && $portada->imagenSeccion('nosotras', $version) === false, 'Restaurar textos y quitar imagen debe devolver la sección al estado original.');

try {
    $portada->guardarSeccion('inexistente', [], false, null, false, '1');
    throw new RuntimeException('Debe rechazar secciones desconocidas.');
} catch (InvalidArgumentException) {
}
try {
    $archivoInvalido = new Symfony\Component\HttpFoundation\File\UploadedFile($rutaImagen, 'servicios.png', 'image/png', null, true);
    $portada->guardarSeccion('servicios', ['titulo' => 'Masajes'], false, $archivoInvalido, false, '1');
    throw new RuntimeException('Debe rechazar imagen en secciones que no admiten imagen propia.');
} catch (InvalidArgumentException) {
}
try {
    $portada->guardarSeccion('servicios', ['titulo' => str_repeat('x', 101)], false, null, false, '1');
    throw new RuntimeException('Debe rechazar textos que superan el máximo permitido.');
} catch (InvalidArgumentException) {
}

unlink($rutaImagen);
$otraConexion = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => $socket, 'user' => 'zenli_pruebas', 'dbname' => 'postgres']);
$otraConexion->executeStatement("SET lock_timeout = '100ms'");
$otraPortada = new ConfiguracionPortada(new ConfiguracionPortadaRepository(new EntityManager($otraConexion, $configuracion)));
$conexion->beginTransaction();
$portada->cambiarModo(false, '1');
try {
    $otraPortada->cambiarVisibilidad('horarios', true, '2');
    throw new RuntimeException('La escritura concurrente debe esperar el bloqueo.');
} catch (Doctrine\DBAL\Exception\DriverException $error) {
    $verificar($error->getSQLState() === '55P03', 'Debe fallar por espera de bloqueo.');
} finally {
    $conexion->rollBack();
}
$otraPortada->cambiarVisibilidad('horarios', true, '2');
$verificar($portada->consultar()['solo_imagen'] && $portada->consultar()['visibilidad']['horarios'], 'La escritura posterior debe preservar el modo revertido.');
try {
    $portada->cambiarVisibilidad('profesionales', true, '2');
    throw new RuntimeException('Debe rechazar secciones desconocidas.');
} catch (InvalidArgumentException) {
}
$conexion->executeStatement('DELETE FROM configuracion_portada');
$verificar($portada->consultar()['visibilidad'] === array_fill_keys(ConfiguracionPortada::SECCIONES, true), 'Sin fila, todas son visibles.');
$portada->cambiarVisibilidad('consultas', false, '1');
$verificar(!$portada->consultar()['visibilidad']['consultas'] && $portada->consultar()['visibilidad']['horarios'], 'Crear configuración debe preservar los otros valores predeterminados.');

// Preguntas frecuentes (CRUD, orden, visibilidad, validación)
$faqs = new PreguntasFrecuentes($entidades);
$verificar($faqs->listar(true) === [], 'Sin preguntas cargadas, el listado público debe ser vacío.');
$faqs->guardar(null, ['pregunta' => '¿Cómo reservo un turno?', 'respuesta' => 'Escribinos por WhatsApp para coordinar día y horario.'], '1');
$faqs->guardar(null, ['pregunta' => '¿Dónde están ubicados?', 'respuesta' => "Estamos en Ciudad de Mendoza.\r\nTe esperamos.", 'visible' => false], '2');
$todas = $faqs->listar();
$publicas = $faqs->listar(true);
$verificar(count($todas) === 2 && count($publicas) === 1, 'Debe filtrar preguntas ocultas del listado público.');
$verificar($todas[1]['respuesta'] === "Estamos en Ciudad de Mendoza.\nTe esperamos.", 'Debe normalizar saltos de línea en respuestas.');
$id1 = $todas[0]['id'];
$id2 = $todas[1]['id'];
$faqs->visibilidad($id2, true, '1');
$faqs->mover($id2, -1, '1');
$reordenadas = $faqs->listar(true);
$verificar($reordenadas[0]['id'] === $id2 && $reordenadas[1]['id'] === $id1, 'Debe reordenar preguntas frecuentes correctamente.');
$faqs->guardar($id1, ['pregunta' => '¿Cómo reservo?', 'respuesta' => 'Por WhatsApp en cualquier momento.'], '2');
$verificar($faqs->listar(true)[1]['pregunta'] === '¿Cómo reservo?', 'Debe editar pregunta y respuesta.');
try {
    $faqs->guardar(null, ['pregunta' => 'No', 'respuesta' => 'Respuesta válida'], '1');
    throw new RuntimeException('Debe rechazar preguntas demasiado cortas.');
} catch (InvalidArgumentException) {
}

// SEO local (robots.txt, sitemap.xml, metadatos OG + JSON-LD HealthAndBeautyBusiness y FAQPage)
$portada->cambiarVisibilidad('consultas', true, '1');
$portada->cambiarModo(false, '1');
$seo = new SeoController($portada, new ConfiguracionPortadaRepository($entidades), new ServiciosPortada($entidades), $faqs);
$req = Request::create('https://zenli.ar/', 'GET');
$robots = $seo->robots($req);
$verificar(str_contains((string) $robots->getContent(), 'Disallow: /admin') && str_contains((string) $robots->getContent(), 'Sitemap: https://zenli.ar/sitemap.xml'), 'robots.txt debe bloquear /admin y anunciar sitemap.xml.');
$sitemap = $seo->sitemap($req);
$verificar(str_contains((string) $sitemap->getContent(), '<loc>https://zenli.ar/</loc>'), 'sitemap.xml debe incluir la URL canónica.');
$meta = (string) $seo->metadatos($req)->getContent();
$verificar(str_contains($meta, '"@type":"HealthAndBeautyBusiness"') && str_contains($meta, '"@type":"FAQPage"') && str_contains($meta, '¿Cómo reservo?'), 'metadatos SEO deben incluir JSON-LD de negocio local y preguntas frecuentes visibles.');
$portada->cambiarModo(true, '1');
$metaBajado = (string) $seo->metadatos($req)->getContent();
$verificar(!str_contains($metaBajado, '"@type":"FAQPage"') && !str_contains($metaBajado, '"telephone"'), 'Con el sitio bajado (solo_imagen), SEO no debe exponer FAQ ni teléfono.');
$faqs->eliminar($id1);
$faqs->eliminar($id2);
$verificar($faqs->listar() === [], 'Debe eliminar preguntas frecuentes.');

fwrite(STDOUT, "Visibilidad, secciones, preguntas frecuentes y SEO de portada verificados.\n");