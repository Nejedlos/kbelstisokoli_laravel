# Audit importů a Idempotence

Tento dokument popisuje mechanismus auditování běhů externích importů a zajištění idempotence pomocí hashování HTML fragmentů.

## 1. Audit běhů (`ExternalImportRun`)

Každý pokus o import (z team page, seznamu zápasů, detailu zápasu nebo hráče) je zaznamenán v tabulce `external_import_runs`. To umožňuje:
- **Sledování historie:** Kdy a s jakým výsledkem import proběhl.
- **Ladění (Debugging):** Ukládání chybových hlášení (`error_summary`) a metadat o průběhu.
- **Statistiky:** Počty extrahovaných, importovaných a přeskočených záznamů.

### Stavy importu (`status`):
- `queued`: Import je naplánován.
- `running`: Import právě probíhá.
- `success`: Import proběhl v pořádku a data byla změněna.
- `partial_failed`: Část dat byla importována, ale došlo k chybám.
- `failed`: Import selhal jako celek.
- `skipped`: Import byl přeskočen, protože se zdrojová data nezměnila (shodný hash).

## 2. Idempotence a Fragment Hashing

Abychom předešli zbytečnému přepisování dat v databázi a šetřili prostředky (zejména při použití AI normalizace), používáme mechanismus hashování obsahu.

### Jak to funguje:
1. **Extrakce fragmentu:** `StatExtractor` nevyseparuje pouze data (pole), ale vrátí i surový HTML fragment (`fragment_html`), který tato data reprezentuje (např. konkrétní `<table>` nebo `<div>`).
2. **Výpočet hashe:** Ze staženého fragmentu se vypočítá SHA256 hash (`content_hash`).
3. **Kontrola změny:** Před spuštěním samotného procesu importu/normalizace se systém podívá na poslední **úspěšný** (`success`) nebo **přeskočený** (`skipped`) záznam v `external_import_runs` pro:
    - stejný `source_key` (např. "czbasketball")
    - stejný `run_type` (např. "match_detail")
    - stejný `target_external_id` (např. ID zápasu "519196")
4. **Rozhodnutí:**
    - Pokud se nový hash shoduje s posledním uloženým hashem, import se označí jako `skipped` a dále nepokračuje.
    - Pokud se hash liší (nebo neexistuje předchozí záznam), spustí se plný import a po úspěšném dokončení se uloží nový hash.

## 3. Debugování a Metadata

V poli `metadata` modelu `ExternalImportRun` se ukládají doplňkové informace, které pomáhají při analýze problémů:
- Použité CSS selektory.
- URL, ze které se stahovalo.
- Varování, která nezpůsobila selhání, ale jsou relevantní.
- Informace o verzi parseru.

Při selhání (`failed`) se do `error_summary` ukládá text výjimky nebo popis chyby.

Pokud párování hráče v boxscore ukazuje na chybějící účet, jiný typ entity nebo více účtů, import zapíše upozornění a uloží řádek pod jménem ze zdroje bez vazby na účet. Takový řádek nevstupuje do osobních souhrnů ani do automatických pokut. Správnou vazbu lze doplnit v párování hráčů.

## 4. Průběh a opuštěné běhy

Průběh, poslední změnu i původní záznamy najdete v administraci v **Statistiky a data → Externí statistiky → Historie importů** (`/admin/external-import-runs`). Seznam a detail vyžadují `manage_stats`. Seznam se obnovuje po pěti sekundách. Běžící položku lze zrušit a u podporovaného typu přeskočit. Běžící proces ukončí práci při další kontrole stavu.

Scheduler volá `stats:check-stuck-syncs` každých pět minut. Výchozí hranice je 30 minut bez zápisu do `updated_at`. Příkaz mění stav na `stuck` pouze u stále běžícího kandidáta se stejnou poslední aktivitou. Dokončení, chyba ani pozdní zápis průběhu nepřepíšou dříve ukončený stav.

CLI dávka hráčů posílá průběh před každým hráčem a v etapách detailu, historie navíc u sezón a detailů zápasů. CLI používá alarm 180 sekund na hráče, pokud PHP podporuje PCNTL. Fronta má limit 600 s na celou dávku hráčů, 300 s na sezónu týmu a 180 s na detail zápasu. Zápisy u kratších importů mohou být jen při zahájení, metadatech a dokončení. Výchozí HTTP timeout ČBF je 90 s na pokus a používá se až trojice pokusů. CLI dávky týmů a importu zapisují před týmem a mezi fázemi. Při změně timeoutů nebo objemu importu znovu posuďte hranici neaktivity.

CLI a fronta sdílejí krátký databázový zámek při zahájení hráčské dávky. Po založení záznamu blokuje další dávku samotný běžící záznam. Platí i pro týmové nebo hráčské výběry, které se mohou překrývat. Pokud se druhý požadavek přeskočí, lze ho spustit po ukončení prvního.

Po nasazení uvolněte starou celostránkovou cache a v Historii importů vyhledejte původní ID z provozních záznamů. Zkontrolujte typ, čas startu, poslední aktivitu, stav a dostupná metadata. Pomocí `php artisan schedule:list` ověřte naplánování kontroly a po nejbližším průchodu ověřte v historii, že neaktivní běhy přešly na `stuck` a nové aktivní běhy pokračují. Z veřejného webu a členské sekce ověřte zmizení panelu i jeho požadavků Livewire.

### Automatické navázání synchronizace hráčů

Nová dávka hráčů ukládá seznam zbývajících hráčů a volby importu. Po každém úspěšně zpracovaném nebo řádně přeskočeném hráči uloží aktuální seznam. Pokud pravidelná kontrola označí opuštěnou dávku, ve stejné databázové transakci uloží do databázové fronty její náhradní běh. Ten naváže se zbývajícími hráči a zachová tým i režim importu. Když mezitím běží jiná dávka, náhradní úloha ve frontě počká.

Povolené jsou nejvýše dva automatické pokusy o obnovu. Přerušený běh, náhradní běh i vazba mezi nimi zůstávají v historii. Ruční zrušení a historické záznamy bez uloženého rozsahu žádnou náhradu nezaloží. Plánovaná synchronizace hráčů má limit 600 sekund, stejně jako hráčská úloha ve frontě. Příkaz spuštěný z fronty používá časovač workeru. Při samostatném spuštění z konzole platí alarm na jednotlivého hráče. Ostatním plánovaným příkazům zůstává standardní limit 240 sekund.
