<?php
declare(strict_types=1);

/**
 * Pega o REFRESH TOKEN do Spotify (rodar só uma vez, no seu PC).
 *
 *   SPOTIFY_CLIENT_ID=xxx SPOTIFY_CLIENT_SECRET=yyy php -S 127.0.0.1:8888 get-token.php
 *
 * Depois abra http://127.0.0.1:8888 no navegador.
 * No painel do Spotify, adicione o Redirect URI: http://127.0.0.1:8888/callback
 */

$id = getenv('SPOTIFY_CLIENT_ID') ?: '';
$secret = getenv('SPOTIFY_CLIENT_SECRET') ?: '';
$redirect = 'http://127.0.0.1:8888/callback';
$escopos = 'user-read-currently-playing user-read-recently-played';

$caminho = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

function pagina(string $html): void
{
    echo '<!doctype html><meta charset="utf-8"><title>Token Spotify</title>'
        . '<body style="font-family:sans-serif;max-width:640px;margin:40px auto;padding:0 16px">'
        . $html . '</body>';
}

if ($id === '' || $secret === '') {
    pagina('<h2>Faltam variáveis</h2><p>Inicie o servidor com <code>SPOTIFY_CLIENT_ID</code> e <code>SPOTIFY_CLIENT_SECRET</code>.</p>');
    return;
}

if ($caminho === '/callback') {
    if (isset($_GET['error'])) {
        pagina('<h2>Autorização negada</h2><p>' . htmlspecialchars((string) $_GET['error']) . '</p>');
        return;
    }

    $ch = curl_init('https://accounts.spotify.com/api/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'authorization_code',
            'code' => $_GET['code'] ?? '',
            'redirect_uri' => $redirect,
        ]),
        CURLOPT_HTTPHEADER => [
            'Authorization: Basic ' . base64_encode("$id:$secret"),
            'Content-Type: application/x-www-form-urlencoded',
        ],
    ]);
    $json = json_decode((string) curl_exec($ch), true);
    curl_close($ch);

    if (empty($json['refresh_token'])) {
        pagina('<h2>Erro</h2><pre>' . htmlspecialchars(json_encode($json, JSON_PRETTY_PRINT)) . '</pre>');
        return;
    }

    pagina(
        '<h2>Pronto!</h2><p>Copie o <strong>refresh token</strong> abaixo e salve como secret '
        . '<code>SPOTIFY_REFRESH_TOKEN</code> no GitHub:</p>'
        . '<textarea rows="4" style="width:100%" readonly onclick="this.select()">'
        . htmlspecialchars($json['refresh_token']) . '</textarea>'
        . '<p>Não compartilhe esse token com ninguém.</p>'
    );
    return;
}

$url = 'https://accounts.spotify.com/authorize?' . http_build_query([
    'client_id' => $id,
    'response_type' => 'code',
    'redirect_uri' => $redirect,
    'scope' => $escopos,
]);

pagina('<h2>Autorizar Spotify</h2><p><a href="' . htmlspecialchars($url) . '">Clique aqui para autorizar</a></p>');
