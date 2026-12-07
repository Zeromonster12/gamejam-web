# GameJam 2027 – registračný web

Registrácia tímov a jednotlivcov na GameJam 2027 a administrácia pre organizátorov.

## Technológie

| Časť | Technológia |
| --- | --- |
| Frontend (`apps/web`) | Next.js 16, React 19, TypeScript, Tailwind CSS 4 |
| Backend (`apps/api`) | Laravel 12, PHP 8.4 (FrankenPHP), Laravel Sanctum |
| Databáza | PostgreSQL 17 |
| Reverse proxy | Caddy 2 (HTTPS cez Let's Encrypt) |
| Prevádzka | Docker Compose |

Všetko beží na jednej doméne. Caddy posiela `/api/*` a `/sanctum/*` na Laravel, ostatné požiadavky na Next.js.
Databáza ani backend nie sú dostupné zvonka.

Služby v `docker-compose.yml`:

- `caddy` – reverse proxy, jediná služba s otvorenými portami (80, 443)
- `web` – Next.js
- `api` – Laravel API
- `api-migrate` – databázové migrácie pri každom spustení
- `scheduler` – pravidelné mazanie starých záznamov (každých 10 minút)
- `db` – PostgreSQL

## Požiadavky na server

- Linux s Docker Engine 24+ a Docker Compose 2.17+
- 2 vCPU, 2 GB RAM, 10 GB disku (Docker obrazy zaberú približne 2 GB, cache buildov rastie s každou
  aktualizáciou a dá sa vyčistiť príkazom `docker builder prune`)
- doména s DNS záznamom na server
- otvorené porty 80 a 443 (TCP) a voliteľne 443 (UDP) pre HTTP/3
- server musí mať prístup na internet (sťahovanie Docker obrazov a balíkov, certifikát Let's Encrypt)

## Nasadenie

```bash
git clone https://github.com/Zeromonster12/gamejam-web.git
cd gamejam-web
cp .env.example .env
chmod 600 .env
```

Vyplň `.env`:

| Premenná | Hodnota |
| --- | --- |
| `SITE_ADDRESS` | doména, napr. `gamejam.ukf.sk` |
| `SITE_URL` | `https://gamejam.ukf.sk` |
| `POSTGRES_PASSWORD` | `openssl rand -hex 24` |
| `APP_DB_PASSWORD` | `openssl rand -hex 24` (iné ako predchádzajúce) |
| `API_APP_KEY` | `echo "base64:$(openssl rand -base64 32)"` |
| `IP_HASH_SECRET` | `openssl rand -base64 48` |
| `FORM_TOKEN_SECRET` | `openssl rand -base64 48` |
| `SESSION_SECURE_COOKIE` | `true` |
| `REGISTRATION_OPEN` | `true`, po uzavretí registrácie `false` |

Heslá a kľúče vygeneruj raz a nemeň ich. `POSTGRES_PASSWORD` a `APP_DB_PASSWORD` sa do databázy zapíšu len pri
prvom spustení, neskoršia zmena v `.env` by API odpojila od databázy. Zmena `API_APP_KEY` odhlási všetkých
organizátorov a zmena `IP_HASH_SECRET` vynuluje limity pokusov.

Pred prvým spustením vyplň v `apps/web/src/lib/gamejam.json`:

- `contactEmail` – kontakt na organizátorov (zobrazuje sa na webe a v e-mailoch),
- `dataController` – prevádzkovateľ osobných údajov (názov, adresa, IČO).

Zmeny v `gamejam.json` a `legal.json` commitni do repozitára, nie iba na serveri, inak `git pull` pri aktualizácii
skončí konfliktom.

Spustenie:

```bash
docker compose up -d --build
docker compose ps
curl https://gamejam.ukf.sk/api/health
```

Prvý build trvá niekoľko minút. Služba `api-migrate` po vytvorení tabuliek skončí so stavom `exited (0)`, to je
v poriadku. Ostatné služby majú byť `running` (`healthy`). Pri probléme pomôže `docker compose logs -f api web caddy`.

Vytvorenie účtu organizátora (heslo sa zadáva interaktívne, minimálne 12 znakov):

```bash
docker compose exec api php artisan admin:create meno@ukf.sk --name="Meno Priezvisko"
docker compose exec api php artisan admin:list
docker compose exec api php artisan admin:delete meno@ukf.sk
```

Administrácia je na `https://<doména>/admin`.

## Aktualizácia a zmeny nastavení

Nová verzia kódu (migrácie databázy sa spustia automaticky):

```bash
git pull
docker compose up -d --build
```

Zmena v `.env` (napr. uzavretie registrácie cez `REGISTRATION_OPEN=false`) sa prejaví po:

```bash
docker compose up -d
```

Príkaz `docker compose down -v` nepoužívaj, pokiaľ nechceš nenávratne zmazať databázu.

## Zálohy

Zálohy ukladaj mimo priečinka s repozitárom (príkazy spúšťaj v priečinku s `docker-compose.yml`):

```bash
mkdir -p ~/gamejam-zalohy && chmod 700 ~/gamejam-zalohy
docker compose exec -T db pg_dump -U gamejam gamejam | gzip > ~/gamejam-zalohy/zaloha-$(date +%F).sql.gz
```

Obnova zo zálohy (nahradí celú databázu obsahom zálohy):

```bash
docker compose stop api scheduler
docker compose exec -T db psql -U gamejam -d postgres -c "DROP DATABASE gamejam WITH (FORCE)" -c "CREATE DATABASE gamejam OWNER gamejam"
gunzip -c ~/gamejam-zalohy/zaloha-DATUM.sql.gz | docker compose exec -T db psql -q -U gamejam -d gamejam -v ON_ERROR_STOP=1
docker compose exec -T db sh /docker-entrypoint-initdb.d/01-app-role.sh
docker compose up -d
```

Zálohy obsahujú osobné údaje a heslá organizátorov v zahashovanej podobe. Po skončení podujatia ich treba zmazať.

## Po skončení podujatia

1. Stiahni potrebné exporty a v administrácii vymaž všetky dáta (sekcia Danger zone), najneskôr v lehote
   uvedenej v administrácii.
2. Zmaž zálohy v `~/gamejam-zalohy`.
3. Ak sa web už nebude používať, zastav ho a zmaž aj databázu: `docker compose down -v`.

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

Ak pred serverom stojí ďalší reverse proxy, nastav jeho adresu do `CADDY_TRUSTED_PROXIES` (napr. `10.1.2.3/32`).
Ak TLS ukončuje tento proxy, nastav `SITE_ADDRESS=:80`.

Limity registrácie a prihlásenia sa počítajú podľa IP adresy návštevníka. Po nasadení over, že sa do aplikácie
dostáva skutočná IP: prihlás sa do administrácie z dvoch rôznych sietí cez IPv4 a z dvoch cez IPv6 (ak má doména
AAAA záznam). V audite v administrácii musia byť pri prihláseniach rôzne odtlačky IP. Ak sú rovnaké, server vidí
namiesto návštevníkov adresu proxy alebo Dockeru. Pri IPv6 sa to stáva, keď Docker preposiela IPv6 spojenia
cez svoju IPv4 sieť. Vtedy:

- ak je pred serverom fakultná proxy, nastav jej adresu do `CADDY_TRUSTED_PROXIES`,
- ak ide o IPv6, odstráň AAAA záznam domény, alebo zapni IPv6 v Dockeri (`"ipv6": true` a `"ip6tables": true`
  v `/etc/docker/daemon.json` a `enable_ipv6: true` pre sieť v `docker-compose.yml`),
- ak sa to inak vyriešiť nedá, nastav `SHARED_CLIENT_RANGES` na rozsah, z ktorého prichádzajú všetci
  (napr. `172.16.0.0/12`). Pre tieto adresy platia voľnejšie limity a prihlásenie sa po neúspešných pokusoch
  iba spomalí.

`SHARED_CLIENT_RANGES` použi aj pre siete, za ktorými je veľa ľudí pod jednou adresou (napr. školská sieť).

## Ochrana osobných údajov

- IP adresy sa ukladajú len ako HMAC a po 30 dňoch sa anonymizujú.
- Po skončení podujatia sa všetky registračné údaje mažú v administrácii (sekcia Danger zone).
- Údaje o podujatí a pravidlá registrácie (dátumy, kontakt, prevádzkovateľ, lehota uchovávania, vek, veľkosť tímu,
  školy, zameranie, dĺžky polí) sú v `apps/web/src/lib/gamejam.json`.
- Texty súhlasov, informácie o spracúvaní údajov a texty o údajoch v potvrdzovacom e-maile sú v
  `apps/web/src/lib/legal.json`. Pri zmene textu súhlasu alebo informácií o spracúvaní treba zvýšiť `version`
  (ukladá sa ku každej registrácii); test `RulesContractTest` na to upozorní.
- Oba súbory používa web aj API, po zmene stačí `docker compose up -d --build`.

## Testy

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
