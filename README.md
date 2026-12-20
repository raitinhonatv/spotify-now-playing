# Ouvindo agora no Spotify

![Ouvindo agora](now-playing.svg)

Card em SVG que mostra a música que você está ouvindo, gerado por PHP e atualizado a cada 5 minutos pelo GitHub Actions (grátis em repositório público).

## Configuração

### 1. App no Spotify
1. Acesse https://developer.spotify.com/dashboard e crie um app.
2. Em **Redirect URIs**, adicione `http://127.0.0.1:8888/callback`.
3. Anote o **Client ID** e o **Client Secret**.

### 2. Pegar o refresh token (uma vez, no seu PC)
```bash
SPOTIFY_CLIENT_ID=seu_id SPOTIFY_CLIENT_SECRET=seu_secret php -S 127.0.0.1:8888 get-token.php
```
Abra http://127.0.0.1:8888, autorize e copie o refresh token.

### 3. Secrets no GitHub
Em **Settings → Secrets and variables → Actions**, crie:
- `SPOTIFY_CLIENT_ID`
- `SPOTIFY_CLIENT_SECRET`
- `SPOTIFY_REFRESH_TOKEN`

### 4. Rodar
Vá em **Actions → Atualizar Spotify → Run workflow**. Depois disso roda sozinho.

## Usar no seu perfil
Cole no README do seu perfil (troque `USUARIO` e `REPO`):

```md
![Ouvindo agora](https://raw.githubusercontent.com/USUARIO/REPO/main/now-playing.svg)
```

## Observações
- O cron do GitHub pode atrasar alguns minutos; 5 min é o intervalo mínimo.
- O Spotify só informa "tocando agora" enquanto você está ouvindo; fora disso o card mostra a última música.
