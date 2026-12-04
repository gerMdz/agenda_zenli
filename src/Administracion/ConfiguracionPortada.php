<?php

declare(strict_types=1);

namespace App\Administracion;

use App\Repository\ConfiguracionPortadaRepository;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class ConfiguracionPortada
{
    public const TELEFONO_INICIAL = '+5492616356192';
    public const DIRECCION_INICIAL = 'Espejo 167, Ciudad de Mendoza';
    public const HORARIOS_INICIALES = "Lun, mié y vie · 10:00 a 20:00\nMar, jue y sáb · 11:00 a 19:00";
    public const SECCIONES = ['hero', 'metodo', 'servicios', 'promociones', 'equipo', 'nosotras', 'preguntas', 'ubicacion', 'horarios', 'consultas'];
    public const SECCIONES_CON_IMAGEN_PROPIA = ['metodo', 'nosotras', 'solo_imagen'];
    public const SECCIONES_CON_IMAGEN = ['hero', 'metodo', 'nosotras', 'solo_imagen'];

    /**
     * Definición de textos editables por sección: [campo => [valorPorDefecto, limiteCaracteres]].
     * Los valores por defecto son los textos vigentes confirmados del sitio; los subtítulos opcionales arrancan vacíos.
     *
     * @var array<string, array<string, array{0: string, 1: int}>>
     */
    public const ESQUEMA_SECCIONES = [
        'hero' => [
            'ceja' => ['Método Zenli', 80],
            'titulo' => ["Bienestar, equilibrio\ny energía", 160],
            'subtitulo' => ['Masajes que combinan técnicas tradicionales y orientales para tu bienestar integral.', 300],
            'boton' => ['Conocé nuestros masajes', 80],
        ],
        'metodo' => [
            'pilar_1_titulo' => ['Cuerpo', 60],
            'pilar_1_texto' => ['Alivio y bienestar', 160],
            'pilar_2_titulo' => ['Mente', 60],
            'pilar_2_texto' => ['Pausa y claridad', 160],
            'pilar_3_titulo' => ['Energía', 60],
            'pilar_3_texto' => ['Equilibrio y vitalidad', 160],
        ],
        'servicios' => [
            'titulo' => ['Nuestros masajes', 100],
            'subtitulo' => ['', 320],
        ],
        'promociones' => [
            'titulo' => ['Promociones', 100],
            'subtitulo' => ['', 320],
        ],
        'equipo' => [
            'titulo' => ['Nuestro equipo', 100],
            'subtitulo' => ['', 320],
        ],
        'nosotras' => [
            'titulo' => ['Nuestro espacio', 100],
            'texto' => ['Te damos la bienvenida a Zenli, nuestro centro de masajes en Mendoza.', 600],
            'boton' => ['Escribinos', 60],
        ],
        'preguntas' => [
            'titulo' => ['Preguntas frecuentes', 100],
            'subtitulo' => ['', 320],
        ],
        'identidad' => [
            'subtitulo_marca' => ['Centro de masajes', 80],
            'titulo_ubicacion' => ['Ubicación', 80],
            'titulo_horarios' => ['Horarios del centro', 80],
            'titulo_consultas' => ['Consultas', 80],
            'pie' => ['Zenli · Centro de masajes', 160],
        ],
        'solo_imagen' => [
            'alt' => ['Zenli · Centro de masajes en Mendoza', 160],
        ],
    ];

    public function __construct(private ConfiguracionPortadaRepository $repositorio)
    {
    }

    public function consultar(): array
    {
        $fila = $this->repositorio->consultar();
        $imagenesSecciones = $this->repositorio->imagenesSecciones();
        $imagenHero = isset($fila['imagen_version']) ? '/api/portada/imagen/'.trim((string) $fila['imagen_version']) : null;

        return [
            'telefono' => $fila['telefono'] ?? self::TELEFONO_INICIAL,
            'imagen' => $imagenHero,
            'instagram' => $fila['instagram'] ?? null,
            'facebook' => $fila['facebook'] ?? null,
            'direccion' => $fila['direccion'] ?? self::DIRECCION_INICIAL,
            'horarios' => $fila['horarios'] ?? self::HORARIOS_INICIALES,
            'solo_imagen' => (bool) ($fila['solo_imagen'] ?? false),
            'visibilidad' => array_combine(self::SECCIONES, array_map(static fn (string $seccion): bool => (bool) ($fila[$seccion.'_visible'] ?? true), self::SECCIONES)),
            'secciones' => self::resolverSecciones($fila['secciones_contenido'] ?? [], $imagenHero, $imagenesSecciones),
        ];
    }

    /** Solo para administración: incluye último autor y fecha de modificación. */
    public function consultarAdministracion(): array
    {
        return $this->consultar() + ['auditoria' => $this->repositorio->consultarAuditoria()];
    }

    public function cambiarVisibilidad(string $seccion, bool $visible, string $autor): void
    {
        if (!in_array($seccion, self::SECCIONES, true)) {
            throw new InvalidArgumentException('Elegí una sección válida.');
        }
        $this->repositorio->actualizar([$seccion.'Visible' => $visible], $autor);
    }

    public function imagen(string $version): array|false
    {
        return $this->repositorio->imagen($version);
    }

    public function imagenSeccion(string $seccion, string $version): array|false
    {
        if (!in_array($seccion, self::SECCIONES_CON_IMAGEN_PROPIA, true)) {
            return false;
        }

        return $this->repositorio->imagenSeccion($seccion, $version);
    }

    public function cambiarModo(bool $soloImagen, string $autor): void
    {
        $this->repositorio->actualizar(['soloImagen' => $soloImagen], $autor);
    }

    public function guardar(
        string $telefono,
        ?UploadedFile $archivo,
        bool $restaurar,
        string $autor,
        ?string $instagram = null,
        ?string $facebook = null,
        ?string $direccion = null,
        ?string $horarios = null,
    ): void {
        $telefono = preg_replace('/[\s()-]/', '', trim($telefono));
        if (!preg_match('/\A\+[1-9][0-9]{7,14}\z/', $telefono)) {
            throw new InvalidArgumentException('Ingresá el teléfono internacional con + y código de país.');
        }

        $enlaceInstagram = self::validarEnlace($instagram, 'Instagram', ['instagram.com', 'www.instagram.com']);
        $enlaceFacebook = self::validarEnlace($facebook, 'Facebook', ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.com']);
        foreach (['dirección' => [$direccion, 255], 'horarios' => [$horarios, 2000]] as $campo => [$valor, $limite]) {
            $longitud = $valor === null ? 0 : preg_match_all('/./us', $valor);
            if ($longitud === false || $longitud > $limite || ($valor !== null && str_contains($valor, "\0"))) {
                throw new InvalidArgumentException("Revisá el texto de $campo (máximo $limite caracteres).");
            }
        }

        $datosImagen = null;
        if ($archivo !== null) {
            if ($restaurar) {
                throw new InvalidArgumentException('Elegí una sola imagen de hasta 4 MB.');
            }
            $datosImagen = self::validarArchivoImagen($archivo);
        } elseif ($restaurar) {
            $datosImagen = [null, null, null];
        }

        $campos = ['telefono' => $telefono];
        if ($instagram !== null) {
            $campos['instagram'] = $enlaceInstagram;
        }
        if ($facebook !== null) {
            $campos['facebook'] = $enlaceFacebook;
        }
        if ($direccion !== null) {
            $campos['direccion'] = trim($direccion);
        }
        if ($horarios !== null) {
            $campos['horarios'] = trim($horarios);
        }
        $this->repositorio->actualizar($campos, $autor, $datosImagen);
    }

    /**
     * @param array<string, mixed> $entrada
     */
    public function guardarSeccion(
        string $seccion,
        array $entrada,
        bool $restaurarTextos,
        ?UploadedFile $archivo,
        bool $eliminarImagen,
        string $autor,
    ): void {
        if (!array_key_exists($seccion, self::ESQUEMA_SECCIONES)) {
            throw new InvalidArgumentException('Elegí una sección válida del sitio.');
        }
        if ($archivo !== null && $eliminarImagen) {
            throw new InvalidArgumentException('Elegí subir una imagen nueva o quitar la actual.');
        }
        if (($archivo !== null || $eliminarImagen) && !in_array($seccion, self::SECCIONES_CON_IMAGEN, true)) {
            throw new InvalidArgumentException('Esta sección no admite imagen propia.');
        }

        $textos = [];
        if (!$restaurarTextos) {
            foreach (self::ESQUEMA_SECCIONES[$seccion] as $campo => [$defecto, $limite]) {
                $bruto = $entrada[$campo] ?? '';
                if (!is_string($bruto)) {
                    throw new InvalidArgumentException('Revisá los textos de la sección.');
                }
                if (str_contains($bruto, "\0")) {
                    throw new InvalidArgumentException('El texto contiene caracteres inválidos.');
                }
                $limpio = trim(str_replace(["\r\n", "\r"], "\n", $bruto));
                $longitud = preg_match_all('/./us', $limpio);
                if ($longitud === false || $longitud > $limite) {
                    throw new InvalidArgumentException("Revisá la extensión de los textos (máximo $limite caracteres en este campo).");
                }
                // Si queda vacío en un campo con texto original o coincide con el original, se omite del override.
                if ($limpio !== '' && $limpio !== $defecto) {
                    $textos[$campo] = $limpio;
                }
            }
        }

        $datosImagen = $archivo !== null ? self::validarArchivoImagen($archivo) : null;
        $this->repositorio->actualizarSeccion($seccion, $textos, $restaurarTextos, $autor, $datosImagen, $eliminarImagen);
    }

    /**
     * @param mixed $guardado
     * @param array<string, string> $imagenesSecciones
     * @return array<string, array<string, ?string>>
     */
    private static function resolverSecciones(mixed $guardado, ?string $imagenHero, array $imagenesSecciones): array
    {
        if (is_string($guardado)) {
            $decodificado = json_decode($guardado, true);
            $guardado = is_array($decodificado) ? $decodificado : [];
        } elseif (!is_array($guardado)) {
            $guardado = [];
        }

        $resultado = [];
        foreach (self::ESQUEMA_SECCIONES as $seccion => $campos) {
            $overrides = is_array($guardado[$seccion] ?? null) ? $guardado[$seccion] : [];
            $bloque = [];
            foreach ($campos as $campo => [$defecto]) {
                $valor = $overrides[$campo] ?? null;
                $bloque[$campo] = is_string($valor) && $valor !== '' ? $valor : $defecto;
            }
            if ($seccion === 'hero') {
                $bloque['imagen'] = $imagenHero;
            } elseif (in_array($seccion, self::SECCIONES_CON_IMAGEN_PROPIA, true)) {
                $version = $imagenesSecciones[$seccion] ?? null;
                $bloque['imagen'] = $version !== null ? "/api/portada/secciones/$seccion/imagen/$version" : null;
            }
            $resultado[$seccion] = $bloque;
        }

        return $resultado;
    }

    /** @return array{0: string, 1: string, 2: string} */
    private static function validarArchivoImagen(UploadedFile $archivo): array
    {
        if (!$archivo->isValid() || $archivo->getSize() > 4 * 1024 * 1024) {
            throw new InvalidArgumentException('Elegí una sola imagen de hasta 4 MB.');
        }
        $datos = @getimagesize($archivo->getPathname());
        if ($datos === false || !in_array($datos['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            || $datos[0] < 1 || $datos[1] < 1 || $datos[0] > 6000 || $datos[1] > 6000) {
            throw new InvalidArgumentException('Subí una imagen JPG, PNG o WebP de hasta 6000 píxeles por lado.');
        }
        $bytes = $archivo->getContent();

        return [base64_encode($bytes), $datos['mime'], hash('sha256', $bytes)];
    }

    /** @param list<string> $dominios */
    private static function validarEnlace(?string $enlace, string $red, array $dominios): ?string
    {
        $enlace = trim($enlace ?? '');
        if ($enlace === '') {
            return null;
        }

        $partes = parse_url($enlace);
        if (strlen($enlace) > 2048 || !filter_var($enlace, FILTER_VALIDATE_URL) || str_contains($enlace, '\\')
            || strtolower($partes['scheme'] ?? '') !== 'https'
            || !in_array(strtolower($partes['host'] ?? ''), $dominios, true)
            || isset($partes['user']) || isset($partes['pass']) || isset($partes['port'])
            || trim($partes['path'] ?? '', '/') === '') {
            throw new InvalidArgumentException("Ingresá un enlace HTTPS válido de $red.");
        }

        return $enlace;
    }
}
