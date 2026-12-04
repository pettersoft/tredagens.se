Källkoden till https://tredagens.se/

En enkel statisk hemsida. 

## Utveckling

```sh
docker compose up --build
```

Sidan körs på http://localhost:8090, med `src/` monterad och xdebug på port 9003.
Statistiken finns på http://localhost:8090/admin/ (lösenord `admin` lokalt).

## Besöksstatistik

Varje sidvisning sparas i SQLite (`/var/www/data/stats.db`, Docker-volymen `tredagens-stats`).
Inga cookies och inga IP-adresser sparas: en besökare identifieras med en hash av IP + user agent
och ett slumpat salt som byts varje dygn, så unika besökare kan räknas per dag men inte följas
mellan dagar. Botar filtreras bort på user agent. Statistiken visas på `/admin/`.

Lösenordet till `/admin/` sätts som en hash i `ADMIN_PASSWORD_HASH` i `.env` på servern. Skapa hashen
(lösenordet syns inte i shell-historiken):

```sh
docker run --rm -it php:8.3-cli php -r 'echo password_hash(readline("Lösenord: "), PASSWORD_DEFAULT), "\n";'
```

och lägg in den i `/opt/tredagens/.env` **inom enkla citattecken** (annars tolkar compose `$`-tecknen):

```
ADMIN_PASSWORD_HASH='$2y$10$...'
```

## Kontaktformulär

Formuläret på `/boka.php` sparar meddelanden i `/var/www/data/contact.db` (samma volym). De granskas
på `/admin/meddelanden.php`, där de markeras som äkta, hanterade eller spam. Spam raderas automatiskt
efter 30 dagar och övriga meddelanden efter ett år.

Skydd mot bottar:

- **Honeypot:** ett dolt fält. Är det ifyllt låtsas sidan att allt gick bra, men inget sparas.
- **Signerad formulärtoken:** CSRF-skydd utan cookies. Inskick som kommer snabbare än 3 sekunder
  eller med en token som är äldre än 2 timmar avvisas.
- **Rate limiting:** högst 3 meddelanden per 10 minuter och 10 per dygn från samma klient,
  och högst 50 per dygn totalt.
- **[ALTCHA](https://altcha.org/) proof-of-work:** körs helt på egen server. Widgeten ligger med fast
  version i `src/static/js/` (MIT-licens). Servern delar ut utmaningar via `/altcha-challenge.php`
  och verifierar dem i `src/lib/altcha.php`.
- **Misstänkta meddelanden** sparas med status `misstänkt` så att du kan bedöma dem själv.
  Det gäller till exempel meddelanden med länkar, främmande skrift, samma text som tidigare
  eller som fyllts i mycket snabbt.

Skyddet mot bottar (honeypot, token och ALTCHA) finns i `src/lib/antispam.php` och används
av både kontaktformuläret och gästboken.

## Gästbok

`/gastbok.php` (länkad i huvudmenyn) tar emot inlägg med frivilligt namn (annars visas
"Anonym"), frivillig hemsida och ett meddelande. Inlägg sparas i `/var/www/data/guestbook.db`
och visas först när de godkänts på `/admin/gastbok.php`, med nyaste överst och 10 per sida. Formuläret ligger under inläggen.

- Samma skydd mot bottar som kontaktformuläret. Honeypot-fältet heter `hp_field`, inte `website`,
  så att webbläsarens autofyll inte fyller i det med hemsidan.
- Ett inlägg per IP-adress och kalenderdygn (svensk tid), och högst 30 inlägg per dygn totalt.
  IP-adressen sparas som en HMAC, inte i klartext.
- Hemsidan måste vara en `http(s)`-adress och visas som en länk på namnet med `rel="nofollow ugc"`.
  Länkar i själva meddelandet visas som vanlig text.
- Avvisade inlägg raderas automatiskt efter 30 dagar. Godkända ligger kvar tills de raderas.
- **Automatiskt godkännande** slås på och av med en knapp på `/admin/gastbok.php` (av som standard).
  När det är på publiceras inlägg direkt, utom de som flaggas som misstänkta (länkar, främmande
  skrift, samma text som tidigare, bara versaler eller ifyllt på under 8 sekunder). De väntar ändå
  på granskning. Inställningen sparas i `guestbook.db` och gäller direkt, utan omstart.

## Händelser

Nyheter med rubrik, datum, text och upp till 10 bilder skrivs på `/admin/handelser.php`. De sparas i
`/var/www/data/events.db` och bilderna i `/var/www/data/uploads/handelser/` (samma volym).

- `/handelser/` visar den senaste händelsen och `/handelser/arkiv` alla, grupperade per år. Arkivet är
  länkat från händelsesidorna, inte från huvudmenyn.
- Varje händelse har en kanonisk adress, `/handelser/{id}-{rubrik}`. Ändras rubriken skickas den gamla
  adressen vidare (301) till den nya, så delade länkar fortsätter att fungera.
- En händelse är ett **utkast** tills den publiceras. Utkast syns bara i admin och via
  förhandsvisningslänken, som kan skickas till någon som ska läsa innan du publicerar.
- Texten skrivs som vanlig text: en tom rad ger nytt stycke och `https://`-adresser blir länkar.
- **Bilder** (JPEG, PNG eller WebP, högst 20 MB och 32 megapixel styck) görs om med GD till en stor
  version (1600 px), en miniatyr (600 px) och en delningsbild på 1200×630. All EXIF-data, även
  GPS-position, försvinner. Den första bilden är omslag. Bildmappen serveras av Apache utan PHP och
  bara för filnamn som PHP själv har skapat.
- **Open Graph:** händelsesidorna har `og:type=article`, rubrik, början av texten och omslagets
  delningsbild, så att de ser bra ut när de delas på Facebook. Facebook sparar förhandsvisningen första
  gången en adress delas. Har du ändrat rubrik eller bild efteråt, hämta om den med
  [Sharing Debugger](https://developers.facebook.com/tools/debug/) ("Scrape Again").
- `/sitemap.xml` genereras av `src/sitemap.php` och tar med alla publicerade händelser.

Både kontaktformuläret och gästboken kräver `CONTACT_SECRET` i `.env` på servern. Den ska vara minst 32 tecken och kan skapas med:

```sh
openssl rand -hex 32
```

Backup av databaserna (byt `stats.db` mot `contact.db`, `guestbook.db` eller `events.db`):

```sh
docker exec tredagens-web php -r '$d=new PDO("sqlite:/var/www/data/stats.db"); @unlink("/var/www/data/backup.db"); $d->exec("VACUUM INTO " . $d->quote("/var/www/data/backup.db"));'
docker cp tredagens-web:/var/www/data/backup.db ./stats-backup.db
docker exec tredagens-web rm /var/www/data/backup.db
```

Bilderna till händelserna kopieras som de är:

```sh
docker cp tredagens-web:/var/www/data/uploads ./uploads-backup
```

## Produktion

Pushar till `main` bygger imagen `ghcr.io/pettersoft/tredagens-web`, pushar den till GHCR
och deployar `docker-compose.prod.yml` till servern via SSH (se `.github/workflows/ci-cd.yml`).

Containern `tredagens-web` lyssnar på 8080 i det externa nätverket `proxy` och publicerar
inga portar på hosten. Den delade Caddy-instansen når den som `tredagens-web:8080`.

Servern sätts upp på samma sätt som brfking2 (se `brfking2/DEPLOYMENT.md`).
Repo-secrets som krävs:

| Secret           | Värde                                                 |
|------------------|-------------------------------------------------------|
| `DEPLOY_HOST`    | VPS:ens IP                                            |
| `DEPLOY_USER`    | `administrator`                                       |
| `DEPLOY_SSH_KEY` | privata nyckeln i `~/.ssh/github_deploy` på servern   |
| `DEPLOY_PATH`    | `/opt/tredagens` (ägs av `administrator`)             |

Caddy-blocket i `/opt/caddy/Caddyfile`:

```
tredagens.se {
	encode zstd gzip
	reverse_proxy tredagens-web:8080
}
www.tredagens.se {
	redir https://tredagens.se{uri} permanent
}
```
