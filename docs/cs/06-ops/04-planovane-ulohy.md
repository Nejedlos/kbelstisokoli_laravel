# Plánované úlohy (Cron)

Tento dokument popisuje konfiguraci a spouštění plánovaných úloh v projektu Kbelští sokoli.

## 1. Konfigurace

Vzhledem k omezením některých hostingových prostředí, kde není možné nastavit standardní Laravel Cron (`* * * * * php /cesta/k/projektu/artisan schedule:run >> /dev/null 2>&1`), je v projektu implementována možnost spouštění přes HTTP endpoint.

### 1.1 Nastavení tokenu

Pro zabezpečení endpointu je nutné v souboru `.env` nastavit unikátní token:

```env
SCHEDULE_TOKEN=vas_tajny_hash_zde
```

Doporučujeme vygenerovat náhodný řetězec, například pomocí:
`openssl rand -hex 16`

## 2. Způsoby spouštění

### 2.1 HTTP Endpoint

Pokud hosting umožňuje nastavit Cron jako volání URL (HTTP GET), nastavte jej na následující adresu:

`https://kbelstisokoli.cz/system/schedule/{SCHEDULE_TOKEN}`

Interval spouštění nastavte na **každou minutu** (`* * * * *`).

HTTP režim je výchozí. Hodí se pro prostředí, která mohou plánovač spouštět pouze přes URL. Požadavek zůstává otevřený, dokud běží naplánované úlohy v daném procesu. Jeho návratový kód popisuje spuštění plánovače. Výsledky jednotlivých úloh jsou v sekci **Logy úloh**. Aplikační log výkonu používá šablonu URL bez tokenu.

Samostatný `cron-proxy.php` je volitelný. Přebírá `SCHEDULE_TOKEN` z prostředí PHP procesu. Při spuštění přes web vyžaduje samostatný `CRON_PROXY_TOKEN` v hlavičce `Authorization: Bearer …`. Proxy ověřuje certifikát cílového serveru a vypisuje pouze návratový stav. Pro nové nastavení preferujte přímý CLI cron.

### 2.2 Standardní CLI Cron

Na produkci používejte při dostupném systémovém cronu přímo PHP CLI. Dlouhé importy a databázová fronta pak nezabírají procesy PHP obsluhující členskou sekci a administraci. Pro nasazení s atomickými releasy odkazujte na `deploy/current`:

```bash
* * * * * /usr/bin/php8.4 /home/html/kbelstisokoli.cz/public_html/secret/deploy/current/artisan schedule:run > /dev/null
```

Ověřte v prostředí cronu dostupnost binárky `php8.4`, přístup k databázi, Redis a zápis do sdíleného úložiště pod účtem, který ji spouští. Při přechodu zastavte původní volání URL a nastavte `SCHEDULE_HTTP_ENABLED=false` v konfiguraci uvolňované verze. Platný HTTP požadavek pak dostane stav 204 bez spuštění úloh. Po přechodu ověřte nový heartbeat a úspěšný běh dynamických úloh.

## 3. Definice úloh

V tomto projektu jsou plánované úlohy spravovány dvěma způsoby:

### 3.1 Dynamické úlohy (Administrace / Batch příkazy)

Většina úloh je definována v databázi v tabulce `cron_tasks`. Tyto úlohy lze spravovat přímo v administraci v sekci **Systém -> Cron Úlohy**.

U každé úlohy lze nastavit:
- **Aktivitu**: Zda se má úloha spouštět.
- **Cron výraz**: Kdy se má úloha spouštět (např. `0 3 * * *`).
- **Příkaz**: Artisan příkaz, který se má provést.

Mezi tyto úlohy patří:
- **Synchronizace statistik**: Globální i pro konkrétní týmy.
- **Docházka Upomínky**: Rozesílání notifikací členům.
- **Finance**: Kontrola splatnosti předpisů.
- **Obnova sezóny**: Hromadná inicializace nové sezóny (každý 31. srpna ve 23:55).
- **Systémový úklid**: Promazávání starých logů a cache.
- **Telescope úklid**: Automatické promazávání starých záznamů (každý den ve 2:00 ráno).

### 3.2 Statické úlohy (Kód)

Některé kritické systémové úlohy jsou definovány přímo v kódu v `bootstrap/app.php` nebo `routes/console.php`:
- **Kontrola opuštěných importů** běží každých pět minut pod názvem `stats:check-stuck-syncs`. Výsledné stavy jsou v Historii importů.
- **Scheduler Heartbeat**: Každou minutu (pro monitoring běhu plánovače a debug panelu).

## 4. Monitoring a Logování

Každý běh úlohy z administrace (Dynamické úlohy) je logován do tabulky `cron_logs`. V administraci je u každé úlohy vidět:
- **Poslední běh**: Čas a výsledek (Success/Failed).
- **Výstup (Output)**: Kompletní výstup z konzole pro diagnostiku.
- **Doba trvání**: Jak dlouho úloha běžela.

Pokud se dynamická úloha ukončí mimo vlastní příkaz (například timeoutem workeru), systém ji označí jako `Failed` a zapíše příčinu do stejného logu. Daná zpráva se z fronty neopakuje; další pokus provede až následující běh podle cron výrazu. Terminální hlášení „attempted too many times“, které pouze uzavírá už zaznamenané selhání této úlohy, se neposílá podruhé e-mailem. Skutečný timeout i chyby jiných úloh zůstávají v e-mailových alertech.

Nenulový návratový kód Artisan příkazu se v administraci zobrazí jako chyba
s výstupem příkazu. Databázová rezervace zprávy má nejméně 660 sekund, aby
se zpráva neuvolnila pro druhý worker během desetiminutového importu.

Před spuštěním databázových queue workerů se ověří dostupnost databáze. Při
krátkém výpadku se worker v dané minutě bezpečně přeskočí a další plánovaný běh
jej zkusí znovu. První chyba spojení zůstane nahlášena, ale další PDO a SQL
projevy stejného výpadku se po dobu 15 minut sloučí do jednoho incidentu.

Chybové reporty maskují token HTTP scheduleru, hesla, cookies a autorizační hlavičky. Provozní URL s tokenem proto nekopírujte do volného textu logů ani do veřejných tiketů.
