<?php
declare(strict_types=1);

/**
 * Gera now-playing.svg com a música que você está ouvindo no Spotify.
 * Roda no GitHub Actions (grátis em repositório público).
 *
 * Variáveis de ambiente: SPOTIFY_CLIENT_ID, SPOTIFY_CLIENT_SECRET, SPOTIFY_REFRESH_TOKEN
 */

const SAIDA = __DIR__ . '/now-playing.svg';

function requisicao(string $url, array $opcoes = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true,
    ] + $opcoes);
    $corpo = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [$codigo, is_string($corpo) ? $corpo : ''];
}

function obterAccessToken(string $id, string $secret, string $refresh): string
{
    [$codigo, $corpo] = requisicao('https://accounts.spotify.com/api/token', [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
        ]),
        CURLOPT_HTTPHEADER => [
            'Authorization: Basic ' . base64_encode("$id:$secret"),
            'Content-Type: application/x-www-form-urlencoded',
        ],
    ]);

    $json = json_decode($corpo, true);
    if ($codigo !== 200 || empty($json['access_token'])) {
        fwrite(STDERR, "Falha ao renovar token ($codigo): $corpo\n");
        exit(1);
    }

    return $json['access_token'];
}

function apiSpotify(string $caminho, string $token): array
{
    return requisicao('https://api.spotify.com/v1' . $caminho, [
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $token"],
    ]);
}

/** Normaliza faixa ou episódio de podcast num formato único. */
function normalizar(array $item): array
{
    if (($item['type'] ?? '') === 'episode') {
        return [
            'titulo' => $item['name'] ?? 'Sem título',
            'artista' => $item['show']['name'] ?? 'Podcast',
            'capa' => $item['images'][1]['url'] ?? $item['images'][0]['url'] ?? null,
            'url' => $item['external_urls']['spotify'] ?? '',
        ];
    }

    $artistas = array_map(static fn($a) => $a['name'], $item['artists'] ?? []);

    return [
        'titulo' => $item['name'] ?? 'Sem título',
        'artista' => implode(', ', $artistas) ?: 'Artista desconhecido',
        'capa' => $item['album']['images'][1]['url'] ?? $item['album']['images'][0]['url'] ?? null,
        'url' => $item['external_urls']['spotify'] ?? '',
    ];
}

function capaBase64(?string $url): string
{
    if ($url) {
        [$codigo, $corpo] = requisicao($url);
        if ($codigo === 200 && $corpo !== '') {
            return 'data:image/jpeg;base64,' . base64_encode($corpo);
        }
    }

    // Quadrado cinza como reserva
    return 'data:image/svg+xml;base64,' . base64_encode(
        '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><rect width="64" height="64" fill="#333"/></svg>'
    );
}

function esc(string $texto): string
{
    return htmlspecialchars($texto, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function cortar(string $texto, int $max): string
{
    return mb_strimwidth($texto, 0, $max, '…', 'UTF-8');
}

function gerarSvg(?array $faixa, bool $tocando): string
{
    if ($faixa === null) {
        $rotulo = 'Spotify';
        $titulo = 'Nada por enquanto';
        $artista = 'Volte mais tarde';
        $capa = capaBase64(null);
    } else {
        $rotulo = $tocando ? 'Ouvindo agora' : 'Última música ouvida';
        $titulo = cortar($faixa['titulo'], 34);
        $artista = cortar($faixa['artista'], 40);
        $capa = capaBase64($faixa['capa']);
    }

    $rotulo = esc($rotulo);
    $titulo = esc($titulo);
    $artista = esc($artista);

    $barras = '';
    if ($tocando) {
        foreach ([0, 1, 2, 3] as $i) {
            $x = 420 + $i * 12;
            $atraso = number_format($i * 0.18, 2);
            $barras .= "<rect class=\"b\" x=\"$x\" y=\"26\" width=\"7\" height=\"28\" rx=\"2\" style=\"animation-delay:{$atraso}s\"/>";
        }
    }

    return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="495" height="120" viewBox="0 0 495 120" role="img" aria-label="$rotulo: $titulo - $artista">
  <style>
    .fundo { fill: #121212; }
    .rotulo { font: 600 11px 'Segoe UI', Helvetica, Arial, sans-serif; fill: #1DB954; letter-spacing: 1px; text-transform: uppercase; }
    .titulo { font: 700 18px 'Segoe UI', Helvetica, Arial, sans-serif; fill: #ffffff; }
    .artista { font: 400 14px 'Segoe UI', Helvetica, Arial, sans-serif; fill: #b3b3b3; }
    .b { fill: #1DB954; transform-box: fill-box; transform-origin: bottom; animation: eq 0.9s ease-in-out infinite; }
    @keyframes eq { 0%,100% { transform: scaleY(0.25); } 50% { transform: scaleY(1); } }
  </style>
  <rect class="fundo" width="495" height="120" rx="12"/>
  <image x="16" y="16" width="88" height="88" xlink:href="$capa" href="$capa"/>
  <text class="rotulo" x="122" y="36">$rotulo</text>
  <text class="titulo" x="122" y="64">$titulo</text>
  <text class="artista" x="122" y="88">$artista</text>
  $barras
</svg>
SVG;
}

// ---------- Execução ----------

$id = getenv('SPOTIFY_CLIENT_ID');
$secret = getenv('SPOTIFY_CLIENT_SECRET');
$refresh = getenv('SPOTIFY_REFRESH_TOKEN');

if (!$id || !$secret || !$refresh) {
    fwrite(STDERR, "Defina SPOTIFY_CLIENT_ID, SPOTIFY_CLIENT_SECRET e SPOTIFY_REFRESH_TOKEN.\n");
    exit(1);
}

$token = obterAccessToken($id, $secret, $refresh);

$faixa = null;
$tocando = false;

// 1) Tocando agora
[$codigo, $corpo] = apiSpotify('/me/player/currently-playing?additional_types=track,episode', $token);
if ($codigo === 200) {
    $json = json_decode($corpo, true);
    if (!empty($json['item'])) {
        $faixa = normalizar($json['item']);
        $tocando = (bool) ($json['is_playing'] ?? false);
    }
}

// 2) Reserva: última música ouvida
if ($faixa === null || !$tocando) {
    if ($faixa === null) {
        [$codigo, $corpo] = apiSpotify('/me/player/recently-played?limit=1', $token);
        if ($codigo === 200) {
            $json = json_decode($corpo, true);
            if (!empty($json['items'][0]['track'])) {
                $faixa = normalizar($json['items'][0]['track']);
            }
        }
    }
}

file_put_contents(SAIDA, gerarSvg($faixa, $tocando));
echo $faixa
    ? ($tocando ? 'Tocando: ' : 'Última: ') . $faixa['titulo'] . ' - ' . $faixa['artista'] . "\n"
    : "Nenhuma faixa encontrada.\n";
