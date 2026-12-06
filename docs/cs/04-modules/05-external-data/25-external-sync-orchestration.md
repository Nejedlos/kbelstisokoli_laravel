# Orchestrace externí synchronizace (cz.basketball)

Tento dokument popisuje, jak probíhá automatizovaná synchronizace sportovních dat z webu `cz.basketball`.

Zápis ručně i z importu sdílí `MatchWriteService`: kontroluje identitu po získání
seřazených zámků dotčených týmů a uloží zápas s pivoty atomicky. Podrobnosti,
zachování docházky/statistik a nedestruktivní pravidelný audit popisuje
[prevence duplicit zápasů](../../06-ops/02-reseni-duplicit-zapasu.md).

## 1. Architektura

Synchronizace je rozdělena do dvou hlavních fází, aby byla šetrná k externímu serveru a efektivní:

### Omezený import zápasů a statistik

Konfigurace týmové sezóny může při `is_enabled = false` samostatně povolit
`metadata.matches_enabled = true`. Tento režim zahrnují `stats:import` i
`stats:sync-team-season <slug> active` (alias `active` vybere aktivní sezónu).
Přepínač `metadata.standings_enabled` zůstává nezávislý. Pro PBasket ponechte
`source_key = czbasketball` a použijte úplnou týmovou stránku se správným `y=`
jako URL seznamu zápasů; samostatná stránka `/zapasy` může mít omezený filtr.

- Importuje termíny, výsledky a individuální statistiky bez importu soupisky,
  vytváření či párování účtů podle jména, fotografií a finančních předpisů.
  Dříve spárovaní hráči zachovají vazbu; neznámí zůstanou ve statistice pod jménem
  a externím ID bez nového účtu. Součtový řádek se neukládá jako hráč.
- Přijímá pouze zápasy s externím ID, datem v dané sezóně a právě jedním výskytem
  konfigurovaného týmu. Neurčené termíny přeskočí. Nejednoznačná existující ID nebo
  přesná kolize utkání zastaví import k prověření; režim neslučuje zápasy.
- Páruje existující zápasy přes `team_id` i `basketball_match_team`, zachovává jejich
  ID, vlastnictví a druh zápasu. Detail dostává ověřený kontext `sync_team_id`.
  U staršího zápasu bez externího ID lze přijmout jednoznačný alias soupeře pouze
  při přesném termínu a směru utkání. Porovnání odstraňuje diakritiku, běžný
  prefix TJ/SK/BK/BC a slovo Praha; zachovává identitu klubu, věkovou kategorii
  a písmeno týmu. Prázdný název nebo dříve zamítnutý návrh sloučení shodu
  vyloučí. Původní soupeř zůstává zachován, žádné soupeře neslučujeme.
- Detaily plánuje pouze pro zápasy s termínem v minulosti. Čas načtení seznamu
  neblokuje detail: ten má samostatné `metadata.detail_synced_at`.
- Omezení se znovu vyhodnocují při zpracování detailu, včetně ručního volání.
  Plné `is_enabled = true` zachovává původní rozsah včetně soupisky.

Boxscore se nahrazuje pouze při přítomnosti neprázdné hráčské tabulky vlastního
týmu s číselnými body. Chybějící či pouze soupeřova tabulka nesmaže dřívější
statistiky ani nepřidá úspěšný `boxscore_synced_at`. Náhrada je jedna transakce
omezená na daný tým a zápas; zámek sezóny chrání stávající přepočet sezónních
souhrnů před souběhem. Po importu se ruší pouze známé cache statistik dotčeného
týmu a sezóny. `--force` tato omezení neobchází.

Při chybě import nejprve uloží stav `failed` s původní příčinou. Uložení
diagnostického HTML je následné a volitelné; jeho selhání nesmí původní chybu
zakrýt ani ponechat běh ve stavu `running`.

Souhrnná bilance týmu upřednostňuje právě jeden řádek `CompetitionStanding`
se shodnou sezónou, přesnou URL soutěže a přesným `team_name_in_source`
(bez okrajových mezer). Samostatné režimy zápasů/tabulek nepřebírají historické
`metadata.official_standing`: bez jednoznačného aktuálního řádku bilanci spočítají
z místních zápasů. Plný import zachovává kompatibilní fallback na starší metadata.
Každé uložení tabulky zneplatní cache statistik povolených konfigurací pouze pro
danou URL a sezónu, včetně samostatné hodinové synchronizace tabulek.

Kontrola konzistence používá stejný řádek aktuální tabulky jako souhrn týmu.
Řádek musí jednoznačně odpovídat sezóně, URL soutěže a názvu týmu ve zdroji.
Plný import může při chybějícím řádku použít uložený souhrn z konfigurace.
Neshodu eviduje administrace a do logu se zapisuje při prvním výskytu nebo při
změně hodnot.

1.  **Fáze 1: Sezónní přehled (`SyncTeamSeasonJob`)**
    - Stáhne soupisku týmu.
    - Stáhne seznam zápasů (termíny, soupeři, výsledky).
    - Vytvoří/aktualizuje záznamy v tabulkách `users` (ghost profily), `matches` a `opponents`.
    - Naplánuje Fázi 2 pro nové nebo změněné zápasy.

2.  **Fáze 2: Detail zápasu (`SyncMatchDetailJob`)**
    - Stáhne boxscore konkrétního zápasu.
    - Uloží individuální statistiky hráčů do `statistic_rows`.
    - Přepočítá sezónní agregace hráče a týmu.

## 2. Klíčové komponenty

### `App\Services\Stats\Sync\ExternalStatsSyncService`
Hlavní orchestrátor, který volá extraktory a specializované synchronizační služby.

### `App\Jobs\Stats\SyncTeamSeasonJob`
- **Vstup:** `team_id`, `season_id`, `options`.
- **Frekvence:** Doporučeno 1x denně nebo při ručním spuštění.
- **Limit:** Omezuje počet detailních synchronizací zápasů (výchozí 15), aby se předešlo zahlcení.

### `App\Jobs\Stats\SyncMatchDetailJob`
- **Vstup:** `match_id`, `options`.
- **Vlastnosti:** Podporuje retries (3x) a timeout (60s).

## 3. Idempotence a šetrnost

- **Fragment Hashing:** Systém si ukládá SHA256 hash HTML fragmentu (tabulky). Pokud se hash nezměnil oproti poslednímu úspěšnému běhu, parsování se přeskočí.
- **Auditování:** Každý běh je logován v `external_import_runs`.
- **Dávkování:** Detailní statistiky se stahují postupně přes frontu.

## 4. Fallback na AI

Pokud `DOM/XPath` extractor selže (např. při změně HTML struktury webu), systém se automaticky pokusí o parsování pomocí LLM (OpenAI). Informace o použití fallbacku je uložena v metadatech běhu.

## 5. Ruční spuštění a debugování

### Spuštění přes Tinker
```php
// Kompletní sync pro tým ID 1 v sezóně ID 5
app(\App\Services\Stats\Sync\ExternalStatsSyncService::class)->syncTeamSeason(1, 5);

// Vynucení resyncu všech zápasů
app(\App\Services\Stats\Sync\ExternalStatsSyncService::class)->syncTeamSeason(1, 5, ['force' => true, 'limit' => 50]);
```

### Debugování
Chyby a průběh lze sledovat v:
1.  Tabulce `external_import_runs` (pole `status`, `error_summary`, `metadata`).
2.  Logu aplikace (`storage/logs/laravel.log`).
3.  Snapshoty staženého HTML v `storage/app/external/czbasketball/`.

Budoucí zápasy a dnešní utkání se při každém načtení rozpisu znovu porovnají s databází, i když se HTML nezměnilo. Změna data nebo doplnění času aktualizuje původní zápas podle externího ID a zachová jeho vazby. Datum bez zveřejněného času používá stabilní půlnoc; později zveřejněný čas ji nahradí. Detaily statistik se nadále stahují až po termínu utkání.

Pro budoucí zápasy s primárním týmem se samostatně nejvýše jednou denně načítají podklady předpovědi: poslední výsledky obou týmů, vzájemná utkání a dostupné srovnání. Tato fáze ověřuje oba názvy týmů a ukládá metadata a doplňuje místo konání; nemění termín rozpisu, výsledky, hráče ani boxscore. Chybějící statistiky budoucího utkání proto neblokují načtení historie soupeře.

Při ověřování názvu soupeře v preview může starší místní název vynechávat úvodní „Sokol“. Zbytek názvu, včetně písmena týmu a věkové kategorie, se musí přesně shodovat; místní soupeř se tím nepřejmenovává ani neslučuje.

Místo v programu a detailech jednotně upřednostňuje přiřazenou halu, poté ruční či importovaný text místa a nakonec starší zdrojová metadata.
