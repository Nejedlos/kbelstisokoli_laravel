# Modernizace aplikace · 6. 12. 2026

## Rozsah a výchozí stav

Kbelští sokoli jsou jedna Laravel aplikace s veřejným webem v Blade, členskou sekcí v Blade a Livewire a administrací ve Filamentu. Fortify spravuje přihlášení, obnovu hesla a 2FA, Sanctum chrání API a Spatie řídí role a oprávnění. Oprávnění k souborům kontroluje aplikace podle úrovně přístupu. Provoz zahrnuje databázovou frontu, plánovač, Redis pro cache a session, import ČBF a historických dat, evidenci plateb a příspěvků, poštu, média a vyhledávání s lokálním indexem.

Výchozí revize `5240356d` se shodovala s produkčním releasem. Pracovní strom již obsahoval lokální opravy plánovače, zápasů, docházky a statistik z první fáze. Nové ověření vychází z tohoto stavu. Před aktualizací prošlo 439 testů a 3 345 kontrolních tvrzení na PHP 8.4.28 s SQLite v paměti.

## Verze a dostupnost

| Komponenta | Výchozí instalace a lock | Cílový lock nebo runtime |
|---|---|---|
| PHP | Lokální CLI 8.4.28. Produkční CLI 8.4.20 a dostupná binárka 8.5.5 | Lokální CLI 8.5.13. V CI také řada 8.4. |
| Laravel a Illuminate | 13.3.0 | 13.45.0. Illuminate komponenty dodává `laravel/framework`. |
| Filament a Livewire | 5.4.4 a 4.2.4 | 5.12.4 a 4.4.11 |
| Fortify, Sanctum, Socialite | 1.36.2, 4.3.1, 5.x-dev | 1.44.0, 4.5.0, 5.33.0 |
| Folio, Volt, Scout | 1.1.16, 1.10.5, 11.1.0 | 1.4.0, 1.11.2, 11.11.0 |
| Přepínač jazyka Filamentu | 5.0.0-beta.1 | 5.1.0 |
| Horizon a Telescope | 5.45.5 a 5.19.0 | 5.52.0 a 5.29.0 |
| Spatie Permission, Media Library, Backup | 7.2.4, 11.21.0, 10.2.1 | 7.4.2, 11.23.15, 10.5.1 |
| Symfony Mailer, Guzzle, HTML Min | 8.0.8, 7.10.0, 4.5.1 | 8.2.0, 8.6.2, 5.0.0 |
| Validátor telefonu | dev-laravel-13 | 6.1.0 |
| PHPUnit, ParaTest, Pint, Dusk | 11.5.55, 7.8.5, 1.29.0, 8.5.0 | 13.5.1, 7.31.0, 1.32.3, 8.9.0 |
| Composer | Lokální 2.11.2 | Lokální 2.11.2 |
| Node.js a npm | Lokální výchozí 25.6.1 a 11.19.0 | Izolované Node.js 26.14.0 LTS a dodané npm 11.21.3 |
| Vite, Laravel Vite plugin, Tailwind | 7.3.1, 2.1.0, 4.2.0 | 8.4.1, 3.2.1, 4.3.5 |
| Alpine, Alpine Collapse, Axios | 3.15.8, 3.15.8, 1.13.5 | 3.15.8, 3.15.8, 1.22.0 |
| Tiptap a Playwright | 3.20.0 a 1.58.2 | 3.35.1 a 1.65.2 |
| Produkční datové služby | Percona/MySQL 8.0.46-37, Redis, databázová fronta | Beze změny datového enginu a služeb |

Verze PHP 8.6 je stabilní samostatně. Oficiální matice Laravelu 13 ke dni auditu končí u PHP 8.5, proto je 8.5 cílem přejímky. Bezpečnostní podpora PHP 8.4 končí 31. 12. 2028 a PHP 8.5 končí 31. 12. 2029. Laravel 13 má bezpečnostní podporu do 17. 3. 2028. Filament uvádí minimálně dva roky bezpečnostních oprav hlavních řad. Node.js 26 je nejnovější větev LTS. PHPUnit 13 má opravy chyb do 4. 2. 2028. [PHP](https://www.php.net/supported-versions.php) · [Laravel](https://laravel.com/docs/13.x/releases) · [Filament](https://filamentphp.com/docs/5.x/introduction/version-support-policy) · [Node.js](https://nodejs.org/en/about/previous-releases) · [PHPUnit](https://phpunit.de/supported-versions.html)

Composer používá stabilní vydání a skutečnou platformu bez `config.platform.php`. Přesná sestava je v lockfile. PHP CLI a testy potřebují mimo jiné `mbstring`, `dom`, `curl`, `intl`, `zip`, `bcmath`, `openssl`, příslušný PDO ovladač a pro dlouhé CLI workery `pcntl` a `posix`. Pro jednotlivé integrace ověřte také `imap`, `gd` nebo `imagick` a `redis`. Produkční CLI binárky mají kontrolovaná rozšíření. Skutečné PHP webového procesu, patch backporty poskytovatele a produkční běhy fronty pod 8.5 jsou zatím **NEOVĚŘENO**.

| Komponenta | Podpora cílové větve | Potřebná změna a případný blokátor |
|---|---|---|
| PHP 8.5 a 8.4 | Bezpečnostní opravy do 31. 12. 2029 a 31. 12. 2028 | Lokální přejímka obou řad. Webové PHP a skutečné verze procesů ověří poskytovatel před aktivací. |
| Laravel 13 | Bezpečnostní opravy do 17. 3. 2028 | Framework a first-party balíčky se instalují podle lockfile. PHP 8.6 zatím nemá deklarovanou podporu v matici Laravelu 13. |
| Filament 5 a Livewire 4 | Filament deklaruje nejméně dva roky bezpečnostních oprav hlavní řady. Pevný termín pro Livewire 4 zde není ověřený. | Společná instalace PHP balíčků a publikace odpovídajících JS, CSS a fontů. |
| Node.js 26 a Vite 8 | Node.js 26 je LTS. Pevný termín konce podpory pro konkrétní sestavení Vite zde není ověřený. | `.nvmrc`, `npm ci` a privátní registr Font Awesome Pro při sestavení. |
| PHPUnit 13 | Opravy chyb do 4. 2. 2028 | Přímé spouštění PHPUnit a ParaTest, PHP alespoň 8.4.1 pro testovací nástroje. |

Stabilní vydání a kompatibilita byly ověřeny 6. 12. 2026 v release notes vydavatelů, v požadavcích konkrétních verzí na Packagistu a v registrech npm. [Laravel 13.45.0](https://github.com/laravel/framework/releases/tag/v13.45.0) · [Filament 5.12.4](https://github.com/filamentphp/filament/releases/tag/v5.12.4) · [Livewire 4.4.11](https://github.com/livewire/livewire/releases/tag/v4.4.11) · [Tailwind Vite 4.3.5](https://www.npmjs.com/package/@tailwindcss/vite/v/4.3.5) · [ParaTest](https://packagist.org/packages/brianium/paratest)

## Bezpečnost závislostí

Packagist uvedl 130 upozornění ve 26 balíčcích, z toho 125 v produkčním stromu a 5 ve vývojovém. Zasažené byly Laravel, Filament, Livewire, HTTP a e-mailové vrstvy Symfony, Guzzle, zadávání formátovaného obsahu a správa souborů. Aktualizované lockfile prošly auditem bez známých bezpečnostních upozornění pro plný i produkční strom. Tři opuštěné tranzitivní knihovny `dragon-code/contracts`, `dragon-code/support` a `laravel-lang/native-currency-names` dodává systém lokalizací. Aktuální audit pro ně neuvádí bezpečnostní upozornění. Jejich náhrada vyžaduje samostatnou změnu distribuce překladů.

| Oblast závislostí | Význam pro aplikaci | Verze s čistým auditem |
|---|---|---|
| Laravel, Livewire, Filament | Autentizace, routování, HTTP interakce a komponenty administrace | Laravel 13.45.0, Livewire 4.4.11, rodina Filament 5.12.4 |
| Symfony HTTP Kernel, Foundation a Routing | Zpracování vstupu, směrování a generování URL | 8.2.0 |
| Symfony Mailer, Mime a IDN | Odesílání pošty, formátování hlaviček a adres | Mailer a Mime 8.2.0, IDN polyfill 1.43.0 |
| Guzzle a PSR-7 | HTTP klient pro sportovní, poštovní a další integrace | Guzzle 8.6.2, PSR-7 3.6.1 |
| Media Library a Flysystem | Uložení a poskytování souborů | 11.23.15 a 3.36.0 |
| CommonMark, Tiptap PHP a Symfony sanitizace | Zpracování textu a HTML | 2.10.11, 2.2.1 a 8.2.0 |
| CSV, YAML, phpseclib | Import, parsování konfiguračního formátu a kryptografické knihovny závislostí | 9.30.1, 8.2.0 a 4.0.4 |

Frontendová vrstva přešla na vzájemně kompatibilní Vite 8, Laravel Vite plugin 3 a Tailwind 4.3. Tiptap je v opravené řadě 3.35. Tailwind Typography stále pevně požaduje starou verzi `postcss-selector-parser`, proto je v manifestu cílený override na opravenou 6.1.5. Výsledek `npm audit` i `npm audit --omit=dev` je 0 upozornění.

**Produkční nález.** Čtecí porovnání potvrdilo shodu aktivního tokenu HTTP plánovače s hodnotou z historie repozitáře. V aktuálním pracovním stromu je tato hodnota odstraněná. Volitelná proxy načítá token z prostředí, vyžaduje při volání z webu vlastní autentizaci a ověřuje TLS. Produkční rotace čeká na schválenou údržbu.

## Přechod a ověření

Pro cílený test použijte `php vendor/bin/phpunit --filter=JmenoTestu`, pro celou sadu `composer test` a pro variantu CI `composer test:parallel`. Nové Symfony nepředává neznámé parametry příkazu `artisan test` do Collision stejně jako výchozí kombinace. Nativní vstupy PHPUnit a ParaTest zachovávají všechny testy a podporují filtrování.

Při prvních bězích přejímky se objevily chyby staré testovací konfigurace, chybějící publikované zdroje Filamentu a dvě upozornění PHPUnit na mocky bez očekávání. Opravy zahrnují nativní spuštění testů, novou publikaci assetů a použití stubů. Časový limit skutečného webového plánovače se v CLI testech neuplatňuje na celý proces PHPUnit.

## Změny v aplikaci

| Problém | Implementace | Ověření |
|---|---|---|
| Webový import mohl držet HTTP proces a příkaz s nenulovým kódem skončil v přehledu jako úspěch | Lokální opravy první fáze umožňují provoz scheduleru přes CLI. Nyní se chybný návratový kód eviduje s výstupem, Laravel 13 `#[FailOnTimeout]` označí přerušenou úlohu a databázová rezervace je nejméně 660 s k desetiminutovým importům. | Stav úloh, příkaz s nenulovým kódem, nastavení timeoutů a obsah payloadu ověřují regresní testy. CLI režim se aktivuje při samostatně schválené změně hostingu. |
| Sdílený index mohl obsahovat osobní profil, platby nebo údaje ze správy | Členský index používá přeložené odkazy na navigační cíle. Přístup do kontextů a typ výsledku se filtrují už v databázi, před limitem a sestavením úryvku. Filament vyhledává vlastní záznamy podle oprávnění resource. | Izolované testy pokrývají staré položky, změnu kontextu, členská oprávnění, indexaci a vstup do AI se simulovaným HTTP transportem. |
| MySQL odmítalo ukládat prostý text do JSON sloupců indexu a porovnávalo je jako binární text | Název, obsah a shrnutí se kódují jako JSON. Aplikace čte i dříve uložený prostý text a lokalizované objekty. Vyhledávání porovnává text s normalizovanou velikostí písmen. | SQLite regresní test ověřuje formát zápisu a kompatibilitu při čtení. MySQL 8.0.44 ověřuje skutečné uložení, částečné shody s diakritikou a opětovnou indexaci. |
| Změny avataru a stažení souboru měly příliš široké hranice | Avatar vlastního účtu je dostupný členovi, pro cizí účet rozhoduje `UserPolicy::update`. Oříznutá data procházejí validací formátu, rozměrů i velikosti. Originál vybraný z galerie zůstává na místě. Neznámá úroveň souboru se zamítá. | Regresní testy vlastníka, správce a omezených rolí, velikosti a formátu obrázku, přístupu k médiu a zachování originálu. |
| Přepínání identity mělo vedlejší účinky na GET a autorizační hodnoty se zapisovaly do logů | Impersonace používá POST s CSRF. Identifikátory relace a resetovací odkazy byly z diagnostiky odstraněny. Výkonnostní log používá šablony tras bez parametrů. | Testy potvrzují oprávněný POST, návrat původní identity, kontrolu CSRF a doručení resetovacího odkazu bez jeho zapsání do logu. |
| PHP a publikované soubory Filamentu měly různé verze | JS, CSS a fonty byly znovu publikovány z Filamentu 5.12.4. Composer post-autoload a sestavení releasu publikaci obsahují. | V izolovaném prohlížeči reprodukován chybějící font a chyby Alpine. Po publikaci prošla administrace s 2FA bez chyb JavaScriptu a HTTP. |

Veřejné databázové hledání dál podporuje částečné shody pomocí `LIKE`. Filtry oprávnění oddělují veřejný web, členskou navigaci a administrativní dokumentaci.

## Hlavní dotčené soubory

| Oblast | Soubory a dopad |
|---|---|
| Závislosti a sestavení | `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `.nvmrc`, `.github/workflows/lint.yml`, `phpunit.xml` a publikované soubory `public/{css,js,fonts}/filament`. |
| Přístup, vyhledávání a soubory | `app/Models/AiDocument.php`, `app/Services/{AiIndexService,AiSearchService,BackendSearchService,SearchService}.php`, `app/Filament/GlobalSearch/AiGlobalSearchProvider.php`, `app/Livewire/Member/AvatarModal.php`, `app/Http/Controllers/MediaDownloadController.php` a `app/Http/Controllers/Admin/ImpersonateController.php`. |
| Provoz a import | `app/Jobs/RunCronTaskJob.php`, `app/Http/Controllers/Public/RunSchedulerController.php`, `cron-proxy.php`, `database/seeders/AttendanceMigrationSeeder.php`, `config/{database,queue}.php` a `.env.example`. Regresní testy jsou v `tests/Feature` a test veřejné stránky v `tests/Browser`. |

Modernizace nepřidává migraci. Opětovné vytvoření sdíleného hledání po aktualizaci mění odvozený index. Původní uživatelské, finanční a sportovní záznamy zůstávají jeho zdrojem.

## Databáze a měření

Na izolovaném MySQL 8.0.44 s prefixem `new_` prošlo všech 136 migrací do prázdné databáze. Na samostatném syntetickém vzorku prošel upgrade z revize `ec221556` se 134 migracemi. Obě nové historické migrace doplnily workflow zájemců, původní syntetický uživatel a zájemce zůstali zachovaní. Tato modernizace sama nepřidává migraci. Kontrola databázového ovladače potvrdila přísný režim MySQL 8 s verzí zjištěnou přímo ze serveru.

Na MySQL 8.0.44 prošlo 11 samostatných kontrol hledání a nové indexace. Vzorek obsahoval 105 starších dokumentů s údaji o syntetických účtech. Členské hledání vrátilo povolený výsledek i s limitem jednoho výsledku. Kontrola porovnala tři přístupové kontexty, částečnou českou shodu, změnu velikosti písmen a výsledek obnovy členského a administrativního indexu.

Import skutečné docházky čte historické řádky v dávkách po 1 000 podle primárního klíče a v dávce znovu používá načtenou docházku události. Query log je vypnutý na zdrojovém připojení. `EXPLAIN` potvrdil přístup `range` přes `PRIMARY`. U 1 001 řádků integrační test potvrdil dva omezené dotazy.

| Syntetický vzorek | SELECTy | Čas, medián tří běhů | Nárůst špičkové paměti PHP |
|---|---:|---:|---:|
| Původní `get()` | 1 | 27,0 ms | 17,98 MiB |
| `chunkById(1000)` | 21 | 26,7 ms | 0,90 MiB |

Měření porovnává čtení stejných 20 000 řádků s payloadem 200 bajtů a stejným kontrolním součtem. Běželo na PHP 8.5.13 a izolovaném MySQL 8.0.44, po zahřátí připojení. Časy ukazují variabilitu krátkého lokálního čtení. Nezahrnují zápisy, mapování členů ani celkový čas produkčního importu.

## Příprava nasazení a návrat

1. Potvrďte aktualizovanou sestavu PHP 8.5 u hostingu, potřebná rozšíření a podporovaný PHP runtime zvlášť pro web a CLI. Před zachováním řady 8.4 ověřte, že hosting dodává aktuální bezpečnostní opravy. Instalované CLI binárky na hostingu mají starší čísla oprav než vydání použitá lokálně. [Přehled vydání PHP](https://www.php.net/ChangeLog-8.php)
2. Na schválené revizi znovu spusťte CI. Balíčky se instalují podle obou lockfile. Build používá ověřené Node.js 26, registry pro Font Awesome Pro a publikaci assetů Filamentu. Při schváleném přepnutí CLI lze v produkčním prostředí GitHub nastavit `PRODUCTION_PHP_BINARY=php8.5`. Výchozí volba workflow zůstává kompatibilní se stávajícím PHP 8.4.
3. Použijte standardní atomické nasazení. Před povýšením releasu ověřte zálohu, dostupná rozšíření, migrace a cache pro nový release. MySQL nechte číst verzi ze serveru, případně nastavte přesný override pro každý server zvlášť. Po přepnutí zkontrolujte, že hosting obnovil výchozí krátké workery na novém releasu. Případné samostatně spravované dlouhé workery nechte korektně ukončit a obnovit prostřednictvím správce procesů. [Provozní postup](01-nasazeni.md)
4. Vyměňte produkční token plánovače, který se nacházel v historii repozitáře. Pokud zachováte HTTP režim, změňte hodnotu společně s konfigurací všech legitimních volajících. Při přechodu na CLI odpojte původní volání URL a vypněte obě HTTP spouštěcí trasy. Ověřte heartbeat, novou rezervaci fronty a dokončení jedné synchronizace. Starý token nepoužívejte ani při návratu k dřívějšímu releasu. [Postup plánovače](04-planovane-ulohy.md)
5. Zkontrolujte `/up` a release SHA. Projděte veřejný web, přihlášení a 2FA, členskou nástěnku, administraci, oprávněné stažení, příslušné role a konzoli. V samostatně schváleném kroku obnovte odvozený členský index a odstraňte starý administrativní index bez externího AI obohacení. [Postup indexace](../03-administration/search.md)
6. Při chybě přepněte aktivní release na předchozí ověřený SHA a znovu ověřte web, worker a scheduler. Při změně PHP nebo způsobu spouštění plánovače vraťte související konfiguraci koordinovaně. Samotné závislosti a tyto opravy nemění schéma. Pokud release zároveň obsahuje další schématové změny, před návratem ověřte kompatibilitu starého kódu s již provedenými migracemi a zachovejte nově vzniklá data.

Aktualizace je implementovaná a ověřená lokálně. CI pro výsledný SHA čeká na zveřejnění revize. Produkční nasazení, přepnutí PHP, změna cronu a úklid produkčního indexu jsou připravené kroky pro samostatné schválení. Povinné provozní podmínky tvoří ověření oprav PHP na hostingu a koordinovaná výměna dříve zveřejněného tokenu.

## Přejímací matice

| Oblast | Kontrola | Výsledek a meze |
|---|---|---|
| Přejímka PHP | `composer test:parallel`, SQLite v paměti, oddělené úložiště, pošta a cache v paměti, synchronní fronta | **PASS.** PHP 8.5.13 a PHP 8.4.28 shodně 469 testů a 3 497 kontrolních tvrzení, bez přeskočených testů a upozornění PHPUnit. |
| Závislosti a reprodukovatelnost | Composer instalace z lockfile, ověření platformy PHP 8.4 i 8.5, čisté `npm ci` | **PASS.** Instalace a audity prošly bez vypnutí kontrol platformy či ignorování bezpečnostních advisories. |
| Build a Filament assets | Node.js 26.14.0, Vite 8.4.1, publikace Filamentu 5.12.4 | **PASS.** Ověřená čistá instalace a vytváření manifestu. |
| Bootstrap, cache, routy | PHP 8.5, samostatný klíč, SQLite soubor a úložiště, `artisan optimize`, `route:list`, `schedule:list` | **PASS.** Cache konfigurace, eventů, rout, Blade, ikon a Filamentu. |
| Prázdná DB a upgrade | Syntetické SQLite i MySQL 8.0.44 | **PASS.** U MySQL také upgrade staršího schématu a zachování dat. Produkční data se nepoužívala. |
| Veřejný web a hledání | Playwright, Dusk, SQLite a MySQL 8.0.44 | **PASS.** Homepage, vyhledávací výsledky, šířka 390 px, bez chyb JavaScriptu a HTTP po publikaci assetů. Dusk ověřil homepage v samostatném běhu (1 test, 2 kontrolní tvrzení). MySQL ověřil oprávnění, shody a novou indexaci (11 kontrol). |
| Přihlášení, 2FA a oprávnění | Syntetické účty, Playwright a PHP testy | **PASS.** TOTP, nástěnky člena a superadmina, zamítnutí nepovolených akcí, změna a návrat identity. |
| Členové, CMS a administrace | Funkční testy, smoke v prohlížeči | **PASS v ověřených scénářích.** Profil, avatar, galerie, oprávněné stažení, vstup do administrace, vybrané tabulky a formuláře. Interakce všech Filament resources nebyly ručně procházeny. |
| Soupisky, docházka a import výsledků | Syntetický MySQL, PHP testy a fixture ČBF | **PASS ve fixture scénářích.** Ochrana historie, dávky docházky, shoda s tabulkou a zachování existujících zápasů. Síťový import ČBF se nespouštěl. |
| Přehledy plateb, pošta a DMARC | PHP testy s lokálními hodnotami, testovacím transportem a IMAP fixture | **PASS ve fixture scénářích.** Ostré odesílání, produkční IMAP a navázané bankovní procesy jsou **NOT TESTED**. |
| Plánovač, fronty, timeout | Lokální HTTP testy a bezpečná simulace fronty | **PASS.** Testy návratových kódů, timeout atributu, rezervace a režimu CLI. Běh produkčních workerů pod novým runtime je **NOT TESTED**. |
| Externí AI, Google, API a reálné integrace | Oprávnění a AI kontext s falešným klientem, kontrola tras | **PASS pro ověřené lokální kontrakty.** Reálná externí volání a účty jsou **NOT TESTED**. |
| Statická analýza | Pint, syntax workflow a nasazovacích skriptů | **PASS pro existující kontroly.** Repozitář nemá samostatně konfigurovaný PHPStan ani izolovanou sadu JavaScript unit testů. |

Pro Dusk lze zajistit místní ChromeDriver odpovídající verzi Chrome a nastavit `DUSK_CHROMEDRIVER_BINARY`. Nad izolovaným běžícím webem s vlastní databází, úložištěm a testovacím transportem se spouští `php vendor/bin/phpunit tests/Browser/ExampleTest.php`. Dusk je v projektu vyloučený z autodiscovery, proto se smoke test spouští přes PHPUnit.
