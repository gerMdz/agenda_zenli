<?php

declare(strict_types=1);

namespace App\Controller;

use App\Administracion\ConfiguracionPortada;
use App\Administracion\PreguntasFrecuentes;
use App\Administracion\ServiciosPortada;
use App\Repository\ConfiguracionPortadaRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class SeoController
{
    public function __construct(
        private ConfiguracionPortada $portada,
        private ConfiguracionPortadaRepository $repositorioPortada,
        private ServiciosPortada $servicios,
        private PreguntasFrecuentes $preguntas,
    ) {
    }

    #[Route('/robots.txt', methods: ['GET'])]
    public function robots(Request $peticion): Response
    {
        $base = $this->baseUrl($peticion);
        $contenido = implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /api/',
            '',
            "Sitemap: {$base}/sitemap.xml",
            '',
        ]);

        return new Response($contenido, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    #[Route('/sitemap.xml', methods: ['GET'])]
    public function sitemap(Request $peticion): Response
    {
        $base = $this->baseUrl($peticion);
        $lastmod = null;
        try {
            $auditoria = $this->repositorioPortada->consultarAuditoria();
            if (isset($auditoria['actualizado_en']) && is_string($auditoria['actualizado_en'])) {
                $lastmod = substr($auditoria['actualizado_en'], 0, 10);
            }
        } catch (\Throwable) {
            // Si aún no existe la fila de portada, se omite lastmod.
        }

        $loc = htmlspecialchars($base.'/', ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $nodoFecha = $lastmod !== null && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $lastmod) === 1
            ? "\n    <lastmod>{$lastmod}</lastmod>"
            : '';

        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>{$loc}</loc>{$nodoFecha}
    <changefreq>weekly</changefreq>
    <priority>1.0</priority>
  </url>
</urlset>
XML;

        return new Response($xml."\n", 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    #[Route('/api/seo/metadatos', methods: ['GET'])]
    public function metadatos(Request $peticion): Response
    {
        $base = $this->baseUrl($peticion);
        $urlCanonica = $base.'/';
        $datos = $this->portada->consultar();
        $soloImagen = $datos['solo_imagen'] === true;
        $visibilidad = $datos['visibilidad'];
        $secciones = $datos['secciones'];

        $subtituloMarca = trim((string) ($secciones['identidad']['subtitulo_marca'] ?? 'Centro de masajes'));
        $tituloPagina = 'Zenli · '.($subtituloMarca !== '' ? $subtituloMarca : 'Centro de masajes').' en Mendoza';
        $descripcionDefecto = 'Conocé nuestros masajes, horarios y datos de contacto en Ciudad de Mendoza.';
        $descripcion = $soloImagen
            ? $descripcionDefecto
            : trim((string) ($secciones['hero']['subtitulo'] ?? $descripcionDefecto));
        if ($descripcion === '') {
            $descripcion = $descripcionDefecto;
        }
        $descripcion = mb_substr(preg_replace('/\s+/', ' ', $descripcion), 0, 240);

        $rutaImagenOg = '/og/zenli.jpg';
        if ($soloImagen && !empty($secciones['solo_imagen']['imagen'])) {
            $rutaImagenOg = (string) $secciones['solo_imagen']['imagen'];
        } elseif (!$soloImagen && !empty($datos['imagen'])) {
            $rutaImagenOg = (string) $datos['imagen'];
        }
        $imagenOg = $base.$rutaImagenOg;
        $altOg = $soloImagen
            ? trim((string) ($secciones['solo_imagen']['alt'] ?? $tituloPagina))
            : $tituloPagina;

        $e = static fn (string $valor): string => htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $etiquetas = [
            '<link rel="canonical" href="'.$e($urlCanonica).'">',
            '<meta name="description" content="'.$e($descripcion).'">',
            '<meta name="geo.region" content="AR-M">',
            '<meta name="geo.placename" content="Ciudad de Mendoza">',
            '<meta property="og:type" content="website">',
            '<meta property="og:locale" content="es_AR">',
            '<meta property="og:site_name" content="Zenli">',
            '<meta property="og:title" content="'.$e($tituloPagina).'">',
            '<meta property="og:description" content="'.$e($descripcion).'">',
            '<meta property="og:url" content="'.$e($urlCanonica).'">',
            '<meta property="og:image" content="'.$e($imagenOg).'">',
            '<meta property="og:image:alt" content="'.$e($altOg).'">',
            '<meta name="twitter:card" content="summary_large_image">',
            '<meta name="twitter:title" content="'.$e($tituloPagina).'">',
            '<meta name="twitter:description" content="'.$e($descripcion).'">',
            '<meta name="twitter:image" content="'.$e($imagenOg).'">',
        ];

        $negocio = [
            '@context' => 'https://schema.org',
            '@type' => 'HealthAndBeautyBusiness',
            'name' => 'Zenli',
            'description' => $descripcion,
            'url' => $urlCanonica,
            'image' => $imagenOg,
            'areaServed' => [
                '@type' => 'City',
                'name' => 'Ciudad de Mendoza',
            ],
        ];

        if (!$soloImagen) {
            if (!empty($visibilidad['consultas']) && !empty($datos['telefono'])) {
                $negocio['telephone'] = $datos['telefono'];
            }
            if (!empty($visibilidad['ubicacion']) && !empty($datos['direccion'])) {
                $negocio['address'] = [
                    '@type' => 'PostalAddress',
                    'streetAddress' => trim((string) $datos['direccion']),
                    'addressLocality' => 'Ciudad de Mendoza',
                    'addressRegion' => 'Mendoza',
                    'addressCountry' => 'AR',
                ];
            }
            if (!empty($visibilidad['consultas'])) {
                $redes = array_values(array_filter([$datos['instagram'] ?? null, $datos['facebook'] ?? null]));
                if ($redes !== []) {
                    $negocio['sameAs'] = $redes;
                }
            }
            if (!empty($visibilidad['servicios'])) {
                $serviciosVisibles = $this->servicios->listarVisibles();
                if ($serviciosVisibles !== []) {
                    $negocio['hasOfferCatalog'] = [
                        '@type' => 'OfferCatalog',
                        'name' => (string) ($secciones['servicios']['titulo'] ?? 'Nuestros masajes'),
                        'itemListElement' => array_map(static function (array $svc): array {
                            $nombre = trim((string) ($svc['titulo_web'] ?: $svc['nombre']));
                            $item = [
                                '@type' => 'Offer',
                                'itemOffered' => [
                                    '@type' => 'Service',
                                    'name' => $nombre,
                                ],
                            ];
                            $desc = trim((string) ($svc['descripcion_corta'] ?? ''));
                            if ($desc !== '') {
                                $item['itemOffered']['description'] = $desc;
                            }
                            return $item;
                        }, $serviciosVisibles),
                    ];
                }
            }
        }

        $grafos = [$negocio];

        if (!$soloImagen && !empty($visibilidad['preguntas'])) {
            $listaPreguntas = $this->preguntas->listar(true);
            if ($listaPreguntas !== []) {
                $grafos[] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(static fn (array $item): array => [
                        '@type' => 'Question',
                        'name' => (string) $item['pregunta'],
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => (string) $item['respuesta'],
                        ],
                    ], $listaPreguntas),
                ];
            }
        }

        foreach ($grafos as $bloque) {
            $json = json_encode(
                $bloque,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR,
            );
            $etiquetas[] = '<script type="application/ld+json">'.$json.'</script>';
        }

        return new Response(implode("\n", $etiquetas)."\n", 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function baseUrl(Request $peticion): string
    {
        $host = $peticion->getHost();
        $esLocal = in_array($host, ['localhost', '127.0.0.1'], true);
        $esquema = ($peticion->isSecure() || $peticion->headers->get('X-Forwarded-Proto') === 'https' || !$esLocal)
            ? 'https'
            : 'http';
        $puerto = $peticion->getPort();
        $sufijoPuerto = ($esLocal && $puerto !== null && !in_array($puerto, [80, 443], true))
            ? ':'.$puerto
            : '';

        return $esquema.'://'.$host.$sufijoPuerto;
    }
}
