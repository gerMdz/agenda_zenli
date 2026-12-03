<?php

declare(strict_types=1);

use App\Administracion\PromocionesPortada;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use DoctrineMigrations\Version20261120000100;
use DoctrineMigrations\Version20261120000500;
use DoctrineMigrations\Version20261121000200;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\File\UploadedFile;

require getenv('ZENLI_TEST_AUTOLOAD') ?: __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../src/Doctrine/InstanteType.php';
require __DIR__.'/../src/Entity/PromocionPortada.php';
require __DIR__.'/../src/Administracion/PromocionesPortada.php';
require __DIR__.'/../migrations/Version20261120000100.php';
require __DIR__.'/../migrations/Version20261120000500.php';
require __DIR__.'/../migrations/Version20261121000200.php';

$socket = $argv[1] ?? '';
if (!preg_match('~\A/tmp/zenli-agenda-pg\.[A-Za-z0-9]+\z~', $socket) || !is_file($socket.'/datos/PG_VERSION') || !file_exists($socket.'/.s.PGSQL.5432')) {
    throw new RuntimeException('Ejecutá la prueba con tests/promociones-portada-postgresql.sh.');
}
$conexion = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => $socket, 'user' => 'zenli_pruebas', 'dbname' => 'postgres']);
$migracion = new Version20261120000100($conexion, new NullLogger());
$migracion->up(new Schema());
foreach ($migracion->getSql() as $consulta) {
    $conexion->executeStatement($consulta->getStatement(), $consulta->getParameters(), $consulta->getTypes());
}
$migracion = new Version20261120000500($conexion, new NullLogger());
$migracion->up(new Schema());
foreach ($migracion->getSql() as $consulta) {
    $conexion->executeStatement($consulta->getStatement(), $consulta->getParameters(), $consulta->getTypes());
}
$conexion->executeStatement("INSERT INTO promociones_portada (nombre, descripcion, actualizado_por, visible, eliminado) VALUES ('Antigua', 'Descripción', 'inicial', true, false), ('Oculta', 'Descripción', 'inicial', false, false), ('Eliminada', 'Descripción', 'inicial', false, true)");
$migracion = new Version20261121000200($conexion, new NullLogger());
$migracion->up(new Schema());
foreach ($migracion->getSql() as $consulta) {
    $conexion->executeStatement($consulta->getStatement(), $consulta->getParameters(), $consulta->getTypes());
}
$ordenInicial = $conexion->fetchFirstColumn('SELECT nombre FROM promociones_portada ORDER BY orden, id');
if ($ordenInicial !== ['Eliminada', 'Oculta', 'Antigua']) throw new RuntimeException('La migración debe preservar el orden previo.');
$conexion->executeStatement('ALTER TABLE promociones_portada ADD creado_por VARCHAR(100), ADD creado_en TIMESTAMPTZ, ADD vigente BOOLEAN NOT NULL DEFAULT TRUE, ADD titulo_web VARCHAR(120), ADD etiqueta_web VARCHAR(60), ADD vigencia_texto VARCHAR(120), ADD detalle TEXT, ADD condiciones TEXT');
App\Doctrine\InstanteType::registrar();
$configuracion = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/../src/Entity'], true);
$configuracion->enableNativeLazyObjects(true);
$promociones = new PromocionesPortada(new EntityManager($conexion, $configuracion));
$verificar = static function (bool $condicion, string $mensaje): void {
    if (!$condicion) throw new RuntimeException($mensaje);
};
// Regresión: DEFAULT now() guarda microsegundos y el listado de administración devolvía 500.
$verificar(preg_match('/\.\d{1,6}[+-]/', (string) $conexion->fetchOne('SELECT actualizado_en FROM promociones_portada LIMIT 1')) === 1, 'La prueba requiere un instante con microsegundos.');
$verificar(count($promociones->listar()) === 2, 'Debe listar promociones con instantes con microsegundos.');
$conexion->executeStatement('DELETE FROM promociones_portada');
$promociones->guardar(null, ['nombre' => 'Promoción', 'descripcion' => 'Descripción de prueba'], 'admin');
$lista = $promociones->listar();
$id = (int) $lista[0]['id'];
$verificar(count($lista) === 1 && !$lista[0]['visible'] && $promociones->listar(true) === [], 'Las promociones nuevas deben estar ocultas.');
$rutaImagen = $socket.'/imagen.png';
$bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/aXcAAAAASUVORK5CYII=');
file_put_contents($rutaImagen, $bytes);
$archivo = new UploadedFile($rutaImagen, 'imagen.png', 'image/png', null, true);
$datos = ['nombre' => 'Promoción', 'descripcion' => 'Descripción de prueba'];
$promociones->guardar(null, ['nombre' => 'Con imagen', 'descripcion' => 'Descripción de prueba'], 'admin', $archivo);
$idConImagen = (int) $promociones->listar()[1]['id'];
$verificar(base64_decode($promociones->imagen($idConImagen, hash('sha256', $bytes))['contenido']) === $bytes, 'Debe crear promociones con imagen y conservar sus bytes.');
$promociones->eliminar($idConImagen, 'admin');
$promociones->guardar($id, $datos, 'admin', $archivo);
$version = hash('sha256', $bytes);
$verificar($promociones->listar()[0]['imagen_version'] === $version && $promociones->imagen($id, $version, true) === false, 'La imagen oculta solo debe estar disponible en administración.');
$verificar(base64_decode($promociones->imagen($id, $version)['contenido']) === $bytes, 'Debe conservar los bytes de la imagen.');
$promociones->guardar($id, $datos, 'admin');
$verificar($promociones->listar()[0]['imagen_version'] === $version, 'Editar texto debe conservar la imagen.');
file_put_contents($rutaImagen, 'archivo inválido');
clearstatcache(true, $rutaImagen);
try {
    $promociones->guardar($id, ['nombre' => 'No guardar', 'descripcion' => 'Descripción de prueba'], 'admin', $archivo);
    throw new RuntimeException('Debe rechazar imágenes inválidas.');
} catch (InvalidArgumentException) {
}
$verificar($promociones->listar()[0]['nombre'] === 'Promoción' && $promociones->listar()[0]['imagen_version'] === $version, 'Una imagen inválida no debe modificar la promoción.');
file_put_contents($rutaImagen, $bytes.str_repeat('x', 4 * 1024 * 1024));
clearstatcache(true, $rutaImagen);
try {
    $promociones->guardar($id, $datos, 'admin', $archivo);
    throw new RuntimeException('Debe rechazar archivos mayores a 4 MB.');
} catch (InvalidArgumentException) {
}
file_put_contents($rutaImagen, $bytes.'nueva');
clearstatcache(true, $rutaImagen);
$promociones->guardar($id, $datos, 'otra', $archivo);
$nuevaVersion = hash('sha256', $bytes.'nueva');
$verificar($promociones->imagen($id, $version) === false && $promociones->listar()[0]['imagen_version'] === $nuevaVersion && $promociones->listar()[0]['actualizado_por'] === 'otra', 'Debe reemplazar la imagen y registrar el autor.');
$version = $nuevaVersion;
$promociones->visibilidad($id, true, 'admin');
$verificar(count($promociones->listar(true)) === 1, 'Debe publicar la promoción visible.');
$verificar($promociones->imagen($id, $version, true) !== false, 'Debe servir la imagen visible.');
$promociones->guardar($id, ['nombre' => 'Actualizada', 'descripcion' => 'Texto actualizado'], 'otra');
$verificar($promociones->listar(true)[0]['nombre'] === 'Actualizada' && $promociones->listar()[0]['actualizado_por'] === 'otra', 'Debe editar y registrar autor.');
foreach ([['nombre' => '', 'descripcion' => 'Texto válido'], ['nombre' => 'Nombre', 'descripcion' => "Texto\0inválido"]] as $datos) {
    try {
        $promociones->guardar($id, $datos, 'admin');
        throw new RuntimeException('Debe rechazar datos inválidos.');
    } catch (InvalidArgumentException) {
    }
}
$verificar($promociones->listar(true)[0]['nombre'] === 'Actualizada', 'Un error no debe modificar datos.');
$promociones->guardar($id, ['nombre' => 'Actualizada', 'descripcion' => 'Texto actualizado'], 'admin', null, true);
$verificar($promociones->listar()[0]['imagen_version'] === null && $promociones->imagen($id, $version, true) === false, 'Debe eliminar la imagen y su versión.');
$promociones->visibilidad($id, false, 'admin');
$verificar($promociones->listar(true) === [], 'Debe ocultar la promoción.');
$promociones->eliminar($id, 'admin');
$verificar($promociones->listar() === [] && (int) $conexion->fetchOne('SELECT count(*) FROM promociones_portada WHERE eliminado AND NOT visible') === 2, 'Debe conservar el registro eliminado sin publicarlo.');
try {
    $promociones->visibilidad($id, true, 'admin');
    throw new RuntimeException('No debe publicar una promoción eliminada.');
} catch (InvalidArgumentException) {
}
$promociones->guardar(null, ['nombre' => 'Primera', 'descripcion' => 'Descripción'], 'admin');
$promociones->guardar(null, ['nombre' => 'Segunda', 'descripcion' => 'Descripción'], 'admin');
$promociones->guardar(null, ['nombre' => 'Tercera', 'descripcion' => 'Descripción'], 'admin');
$lista = $promociones->listar();
$ids = array_map('intval', array_column($lista, 'id'));
$promociones->visibilidad($ids[0], true, 'admin');
$promociones->visibilidad($ids[2], true, 'admin');
$resultado = $promociones->mover($ids[2], -1, 'otra');
$verificar(array_column($resultado, 'nombre') === ['Primera', 'Tercera', 'Segunda'], 'Debe subir entre promociones ocultas y visibles.');
$verificar(array_column($promociones->listar(true), 'nombre') === ['Primera', 'Tercera'], 'El orden público debe omitir las ocultas.');
$verificar($resultado[1]['actualizado_por'] === 'otra' && $resultado[2]['actualizado_por'] === 'otra', 'Debe registrar el autor del movimiento.');
$promociones->mover($ids[0], 1, 'admin');
$verificar(array_column($promociones->listar(true), 'nombre') === ['Tercera', 'Primera'], 'Debe persistir el movimiento hacia abajo.');
foreach ([[$ids[2], -1], [$ids[1], 1], [$ids[0], 0], [999999, 1]] as [$invalido, $direccion]) {
    try {
        $promociones->mover($invalido, $direccion, 'admin');
        throw new RuntimeException('Debe rechazar el movimiento.');
    } catch (InvalidArgumentException) {
    }
}
$verificar(array_column($promociones->listar(), 'nombre') === ['Tercera', 'Primera', 'Segunda'], 'Los errores no deben cambiar el orden.');
$promociones->eliminar($ids[0], 'admin');
$promociones->guardar(null, ['nombre' => 'Cuarta', 'descripcion' => 'Descripción'], 'admin');
$verificar(array_column($promociones->listar(), 'nombre') === ['Tercera', 'Segunda', 'Cuarta'], 'Una promoción nueva debe agregarse al final y excluir eliminadas.');

$conexion->executeStatement("CREATE TABLE usuarios (id BIGINT PRIMARY KEY, email TEXT)");
$conexion->executeStatement("CREATE TABLE profesionales (id BIGINT PRIMARY KEY, usuario_id BIGINT, nombre TEXT)");
$conexion->executeStatement("INSERT INTO usuarios VALUES (1, 'admin@example.test')");
require __DIR__.'/soporte-seguridad.php';
$controller = new App\Controller\PromocionesController($promociones, sesionDePrueba(administradoraDePrueba()));
$sesion = new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());
$peticion = static function (string $contenido, $sesion) use ($ids) {
    $request = Symfony\Component\HttpFoundation\Request::create('/api/admin/promociones/'.$ids[1].'/orden', 'PATCH', server: ['CONTENT_TYPE' => 'application/json'], content: $contenido);
    $request->setSession($sesion);
    return $request;
};
foreach (['{' => 400, '{}' => 422, '{"direccion":"-1"}' => 422, '{"direccion":0}' => 422] as $contenido => $estado) {
    $verificar($controller->orden($peticion($contenido, $sesion), $ids[1])->getStatusCode() === $estado, 'Debe rechazar JSON o dirección inválida.');
}
$verificar($controller->orden($peticion('{"direccion":-1}', $sesion), $ids[1])->getStatusCode() === 200, 'Debe permitir el movimiento autenticado.');
$otraConexion = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => $socket, 'user' => 'zenli_pruebas', 'dbname' => 'postgres']);
$otraConexion->executeStatement("SET lock_timeout = '100ms'");
$conexion->beginTransaction();
$conexion->executeStatement('LOCK TABLE promociones_portada IN SHARE ROW EXCLUSIVE MODE');
try {
    (new PromocionesPortada(new EntityManager($otraConexion, $configuracion)))->mover($ids[1], 1, 'otra');
    throw new RuntimeException('Un movimiento concurrente debe esperar el bloqueo.');
} catch (Doctrine\DBAL\Exception\DriverException $error) {
    $verificar($error->getSQLState() === '55P03', 'Debe fallar por espera de bloqueo.');
} finally {
    $conexion->rollBack();
}
$verificar(array_column($promociones->listar(), 'nombre') === ['Segunda', 'Tercera', 'Cuarta'], 'Un movimiento bloqueado no debe dejar cambios parciales.');
(new PromocionesPortada(new EntityManager($otraConexion, $configuracion)))->mover($ids[1], 1, 'otra');
$verificar(array_column($promociones->listar(), 'nombre') === ['Tercera', 'Segunda', 'Cuarta'], 'Debe poder mover tras liberarse el bloqueo.');

// Vigencia de promociones y su implicancia sobre la visibilidad en web
$idTercera = $ids[2];
$promociones->guardar($idTercera, ['nombre' => 'Tercera', 'descripcion' => 'Descripción'], 'admin', $archivo);
$verTercera = $promociones->listar()[0]['imagen_version'];
$verificar($promociones->listar()[0]['vigente'] === true && $promociones->listar()[0]['visible'] === true, 'Tercera debe estar vigente y visible.');
$verificar($promociones->imagen($idTercera, $verTercera, true) !== false, 'Imagen pública disponible mientras está visible y vigente.');
$petVig = static function (string $contenido, $sesion) use ($idTercera) {
    $request = Symfony\Component\HttpFoundation\Request::create('/api/admin/promociones/'.$idTercera.'/vigencia', 'PATCH', server: ['CONTENT_TYPE' => 'application/json'], content: $contenido);
    $request->setSession($sesion);
    return $request;
};
foreach (['{' => 422, '{}' => 422, '{"vigente":"false"}' => 422] as $contenido => $estado) {
    $verificar($controller->vigencia($petVig($contenido, $sesion), $idTercera)->getStatusCode() === $estado, 'Debe rechazar JSON o vigencia inválida.');
}
$verificar($controller->vigencia($petVig('{"vigente":false}', $sesion), $idTercera)->getStatusCode() === 200, 'Debe marcar promoción como no vigente.');
$terceraNoVig = $promociones->listar()[0];
$verificar($terceraNoVig['vigente'] === false && $terceraNoVig['visible'] === false, 'Marcar no vigente debe ocultar automáticamente en la web.');
$verificar($promociones->listar(true) === [], 'Una promoción no vigente no debe aparecer en el listado público.');
$verificar($promociones->imagen($idTercera, $verTercera, true) === false, 'Una promoción no vigente no debe exponer su imagen en público.');
$petVis = Symfony\Component\HttpFoundation\Request::create('/api/admin/promociones/'.$idTercera.'/visibilidad', 'PATCH', server: ['CONTENT_TYPE' => 'application/json'], content: '{"visible":true}');
$petVis->setSession($sesion);
$verificar($controller->visibilidad($petVis, $idTercera)->getStatusCode() === 422, 'No debe permitir publicar en la web una promoción no vigente.');
$verificar($controller->vigencia($petVig('{"vigente":true}', $sesion), $idTercera)->getStatusCode() === 200, 'Debe permitir reactivar la vigencia.');
$verificar($promociones->listar()[0]['vigente'] === true && $promociones->listar()[0]['visible'] === false, 'Al reactivar vigencia debe quedar oculta hasta mostrarla.');
$verificar($controller->visibilidad($petVis, $idTercera)->getStatusCode() === 200 && count($promociones->listar(true)) === 1, 'Una vez vigente puede volver a mostrarse en la web.');

// Ampliación web de promociones (Etapa 2): campos comerciales separados del nombre de agenda
$petPromoWeb = Symfony\Component\HttpFoundation\Request::create('/api/admin/promociones/'.$idTercera, 'POST', [
    'nombre' => '10% Sábados',
    'titulo_web' => '10% OFF todos los sábados',
    'etiqueta_web' => '10% OFF',
    'vigencia_texto' => 'Válido todos los sábados',
    'descripcion' => 'Descuento especial para sesiones reservadas los sábados.',
    'detalle' => 'Aplica sobre masajes individuales de 50 y 80 minutos.',
    'condiciones' => 'No acumulable con otras promociones.',
], server: ['CONTENT_TYPE' => 'multipart/form-data']);
$petPromoWeb->setSession($sesion);
$verificar($controller->guardar($petPromoWeb, $idTercera)->getStatusCode() === 200, 'Debe guardar los campos web ampliados de la promoción.');
$promoPublica = $promociones->listar(true)[0];
$verificar(
    $promoPublica['nombre'] === '10% Sábados'
    && $promoPublica['titulo_web'] === '10% OFF todos los sábados'
    && $promoPublica['etiqueta_web'] === '10% OFF'
    && $promoPublica['vigencia_texto'] === 'Válido todos los sábados'
    && $promoPublica['detalle'] === 'Aplica sobre masajes individuales de 50 y 80 minutos.'
    && $promoPublica['condiciones'] === 'No acumulable con otras promociones.',
    'La promoción pública debe exponer los campos web ampliados manteniendo el nombre interno.',
);
// Si se edita solo nombre y descripción sin enviar los campos web, se preservan
$promociones->guardar($idTercera, ['nombre' => '10% Sábados', 'descripcion' => 'Descripción breve'], 'admin');
$verificar($promociones->listar(true)[0]['titulo_web'] === '10% OFF todos los sábados' && $promociones->listar(true)[0]['condiciones'] === 'No acumulable con otras promociones.', 'Omitir campos web al actualizar debe conservarlos.');
// Limpiar campos opcionales con cadena vacía
$promociones->guardar($idTercera, ['nombre' => '10% Sábados', 'descripcion' => 'Descripción breve', 'titulo_web' => '  ', 'etiqueta_web' => ''], 'admin');
$verificar($promociones->listar(true)[0]['titulo_web'] === null && $promociones->listar(true)[0]['etiqueta_web'] === null && $promociones->listar(true)[0]['condiciones'] === 'No acumulable con otras promociones.', 'Campos vacíos deben guardarse como null sin tocar los omitidos.');
// Validaciones de longitud y bytes nulos
foreach ([
    ['nombre' => '10% Sábados', 'descripcion' => 'Descripción válida', 'titulo_web' => 'X'],
    ['nombre' => '10% Sábados', 'descripcion' => 'Descripción válida', 'etiqueta_web' => str_repeat('a', 61)],
    ['nombre' => '10% Sábados', 'descripcion' => 'Descripción válida', 'condiciones' => "Texto\0nulo"],
] as $promoInvalida) {
    try {
        $promociones->guardar($idTercera, $promoInvalida, 'admin');
        throw new RuntimeException('Debe rechazar campos web inválidos en promoción.');
    } catch (InvalidArgumentException) {
    }
}
fwrite(STDOUT, "Promociones de portada, vigencia y ficha web ampliada verificadas.\n");