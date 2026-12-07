# GameJam 2027 – registračný web

Registrácia tímov a jednotlivcov na GameJam 2027 a administrácia pre organizátorov.

## Technológie

| Časť | Technológia |
| --- | --- |
| Frontend (`apps/web`) | Next.js 16 (statický export), React 19, TypeScript, Tailwind CSS 4 |
| Backend (`apps/api`) | Laravel 12, PHP 8.4 |
| Databáza | MariaDB 10.11 |
| Server | Apache s PHP (webhosting UKF) |

Frontend sa zostaví do statických súborov (HTML, CSS, JS), ktoré servíruje Apache. Požiadavky na `/api` a `/admin`
posiela `.htaccess` na Laravel. Na serveri netreba Node.js.

Štruktúra na serveri:

```
~/web/                      verejné súbory (statický web, .htaccess, laravel.php)
~/private/gamejam/.env      nastavenia a heslá
~/private/gamejam/current   aktuálna verzia Laravelu (odkaz do releases/)
~/private/gamejam/releases  posledné 3 nasadené verzie
~/private/gamejam/storage   logy a cache
```

## Prvé nasadenie

Na serveri vytvor `~/private/gamejam/.env` podľa vzoru `deploy/api.env.example`:

```bash
mkdir -p ~/private/gamejam && chmod 700 ~/private/gamejam
nano ~/private/gamejam/.env
chmod 600 ~/private/gamejam/.env
```

| Premenná | Hodnota |
| --- | --- |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | prístup k databáze od správcu hostingu |
| `APP_KEY` | `echo "base64:$(openssl rand -base64 32)"` |
| `IP_HASH_SECRET` | `openssl rand -hex 32` |
| `FORM_TOKEN_SECRET` | `openssl rand -hex 32` |
| `REGISTRATION_OPEN` | `true`, po uzavretí registrácie `false` |

Kľúče vygeneruj raz a nemeň ich. Zmena `APP_KEY` odhlási všetkých organizátorov a zmena `IP_HASH_SECRET` vynuluje
limity pokusov.

Pred prvým nasadením vyplň v `apps/web/src/lib/gamejam.json`:

- `contactEmail` – kontakt na organizátorov (zobrazuje sa na webe a v e-mailoch),
- `dataController` – prevádzkovateľ osobných údajov (názov, adresa, IČO).

## Nasadenie novej verzie

Na svojom počítači (Git Bash, Node.js 22, SSH) v priečinku repozitára:

```bash
bash deploy/deploy.sh
```

Skript zostaví web, zabalí commitnutý stav (necommitnuté zmeny odmietne), nahrá ho na server a tam nainštaluje
balíky, spustí migrácie databázy, prepne na novú verziu a nastaví cron na mazanie starých záznamov. Heslo k SSH
sa zadáva dvakrát. Server a používateľa možno zadať aj cez `DEPLOY_SERVER` a `DEPLOY_USER`.

Ručne (bez skriptu, napr. cez FileZillu):

1. Web: `npm run build` v `apps/web`, na serveri zmazať `~/web/_next` a nahrať obsah `apps/web/out/` (aj `.htaccess`)
   do `~/web/`.
2. Laravel: nahrať z `apps/api` priečinky `app`, `bootstrap`, `config`, `database`, `public`, `resources`, `routes`
   a súbory `artisan`, `composer.json`, `composer.lock` do `~/private/gamejam/current/`. Súbory, ktoré sa
   v repozitári zmazali, treba zmazať aj na serveri.
3. Na serveri:

```bash
cd ~/private/gamejam/current
rm -f bootstrap/cache/*.php
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Kontrola po nasadení:

```bash
curl https://gamejam.sk/api/health
```

Účty organizátorov (na serveri, heslo sa zadáva interaktívne, minimálne 12 znakov):

```bash
cd ~/private/gamejam/current
php artisan admin:create meno@ukf.sk --name="Meno Priezvisko"
php artisan admin:list
php artisan admin:delete meno@ukf.sk
```

Administrácia je na `https://gamejam.sk/admin`.

## Zmena nastavení

Po úprave `~/private/gamejam/.env` (napr. uzavretie registrácie cez `REGISTRATION_OPEN=false`):

```bash
cd ~/private/gamejam/current && php artisan config:cache
```

Návrat na predchádzajúcu verziu (`ls ~/private/gamejam/releases` ukáže dostupné verzie):

```bash
cd ~/private/gamejam
ln -sfn "$PWD/releases/VERZIA/api" current
cp -R releases/VERZIA/web/. ~/web/
```

## Zálohy

Zálohy ukladaj do `~/private`, nikdy nie do `~/web`:

```bash
mkdir -p ~/private/zalohy && chmod 700 ~/private/zalohy
mariadb-dump --single-transaction -u POUZIVATEL -p DATABAZA | gzip > ~/private/zalohy/zaloha-$(date +%F).sql.gz
```

Obnova zo zálohy (nahradí celú databázu obsahom zálohy):

```bash
gunzip -c ~/private/zalohy/zaloha-DATUM.sql.gz | mariadb -u POUZIVATEL -p DATABAZA
```

Zálohy obsahujú osobné údaje a heslá organizátorov v zahashovanej podobe. Po skončení podujatia ich treba zmazať.

## Po skončení podujatia

1. Stiahni potrebné exporty a v administrácii vymaž všetky dáta (sekcia Danger zone), najneskôr v lehote
   uvedenej v administrácii.
2. Zmaž zálohy v `~/private/zalohy`.

## Voliteľné nastavenia

Potvrdzovacie e-maily po registrácii (v `.env`):

```
REGISTRATION_EMAILS=true
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.sk
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=gamejam@ukf.sk
```

Spojenie so SMTP serverom musí byť šifrované (STARTTLS na porte 587 alebo TLS na porte 465).
Ak server šifrovanie nepodporuje, e-mail sa neodošle.

Limity registrácie a prihlásenia sa počítajú podľa IP adresy návštevníka. Po nasadení over, že sa do aplikácie
dostáva skutočná IP: prihlás sa do administrácie z dvoch rôznych sietí. V audite v administrácii musia byť pri
prihláseniach rôzne odtlačky IP. Ak sú rovnaké, pred serverom stojí proxy. Vtedy jej adresu nastav do
`TRUSTED_PROXIES`, alebo nastav `SHARED_CLIENT_RANGES` na rozsah, z ktorého prichádzajú všetci. Pre tieto adresy
platia voľnejšie limity a prihlásenie sa po neúspešných pokusoch iba spomalí.

`SHARED_CLIENT_RANGES` použi aj pre siete, za ktorými je veľa ľudí pod jednou adresou (napr. školská sieť).

## Ochrana osobných údajov

- IP adresy sa ukladajú len ako HMAC a po 30 dňoch sa anonymizujú.
- Po skončení podujatia sa všetky registračné údaje mažú v administrácii (sekcia Danger zone).
- Údaje o podujatí a pravidlá registrácie (dátumy, kontakt, prevádzkovateľ, lehota uchovávania, vek, veľkosť tímu,
  školy, zameranie, dĺžky polí) sú v `apps/web/src/lib/gamejam.json`.
- Texty súhlasov, informácie o spracúvaní údajov a texty o údajoch v potvrdzovacom e-maile sú v
  `apps/web/src/lib/legal.json`. Pri zmene textu súhlasu alebo informácií o spracúvaní treba zvýšiť `version`
  (ukladá sa ku každej registrácii); test `RulesContractTest` na to upozorní.
- Oba súbory používa web aj API, po zmene treba nasadiť novú verziu.

## Lokálny vývoj a testy

Lokálne beží celá aplikácia v Dockeri (Apache so statickým webom, Laravel, MariaDB, Caddy):

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec api php artisan admin:create meno@ukf.sk --name="Meno Priezvisko"
```

Web je na `http://localhost`. Testy:

```bash
docker compose --profile test run --rm api-test
docker compose --profile test rm -sf db-test

cd apps/web
npm ci
npm run typecheck
npm run lint
npm run test:e2e
```

## Licencie

Písmo Silkscreen a Space Mono sú pod licenciou SIL OFL 1.1 (`apps/web/public/fonts/SILKSCREEN-OFL.txt`).
Logá partnerov patria ich vlastníkom.
