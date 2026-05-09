# Trading Conseilleria

Système multi-agents IA pour valider tes setups ICT/SMC avant d'entrer en position.

3 agents IA examinent chaque setup en parallèle :
- **Vision** (Gemini 3.1 Pro) — analyse visuelle des screenshots multi-timeframes
- **Stratège** (GPT-5) — application des règles ICT/SMC
- **Critique** (GPT-5) — avocat du diable, cherche les défauts

Conversation continue avec un copilote IA pendant toute la durée du trade, recommandations contextuelles (entrer / attendre / abandonner / SL au break-even / etc.).

## Stack

- **Laravel 13** (PHP 8.3) + **Livewire 4**
- **Tailwind CSS 4**
- **PostgreSQL** en production · SQLite en dev
- **PWA** installable iOS / Android

## Setup local

```bash
git clone <repo>
cd Trading
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan trading:seed-examples
php artisan trading:generate-pwa-icons
npm run build
php artisan serve
php artisan queue:work   # dans un autre terminal
```

Configure dans `.env` :
- `OPENAI_API_KEY`
- `GEMINI_API_KEY`
- `TWELVE_DATA_API_KEY` (pour XAUUSD / forex / indices)

## Déploiement Railway

1. **Push le repo sur GitHub**
2. **railway.app → New Project → Deploy from GitHub**
3. **Add Service → Database → PostgreSQL**

   Railway injecte automatiquement `DATABASE_URL` que Laravel lit nativement.

4. **Variables d'environnement** sur le service web :

   ```
   APP_KEY=base64:...   # généré avec `php artisan key:generate --show`
   APP_URL=https://your-app.up.railway.app
   APP_ENV=production
   APP_DEBUG=false

   DB_CONNECTION=pgsql

   OPENAI_API_KEY=...
   GEMINI_API_KEY=...
   TWELVE_DATA_API_KEY=...
   ```

5. **Worker queue** : crée un 2ème service Railway depuis le même repo avec :
   - Start command : `php artisan queue:work --tries=2 --timeout=300`

6. **Premier déploiement** : Railway exécute `nixpacks.toml` (composer + npm + migrations).

## Tests

```bash
vendor/bin/phpunit tests/Unit/   # 28 tests
```

## Commandes artisan

```bash
php artisan trading:seed-examples       # importe storage/app/trading/examples/
php artisan trading:fetch-candles BTCUSD --interval=M15
php artisan trading:cleanup-stuck       # débloque les chats coincés > 5 min
php artisan trading:generate-pwa-icons  # régénère les icônes PWA
```

## Stratégie ICT/SMC

8 règles précises (sweep obligatoire, OB/BB, BOS/MSS, entrée 50% au 2ème retour, RR ≥ 2, mèche = OB, top-down H1→M15→M1) avec exemples annotés dans `storage/app/trading/examples/`.

## Coût indicatif

~$0.10–0.20 par analyse complète (3 agents GPT-5/Gemini), ~$0.01 par message de chat.
