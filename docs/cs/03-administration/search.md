# Vyhledávání a AI indexace (Kbelští sokoli)

Vyhledávání odděluje veřejný obsah, navigaci člena a administrativní dokumentaci. Sdílený index nikdy neslouží jako kopie přihlášeného uživatelského účtu.

## Přístup a zdroje

| Kontext | Sdílený index | Oprávnění |
| --- | --- | --- |
| Veřejný web | `frontend.resource`: publikované stránky a aktuality | Veřejné |
| Členská sekce | `member.navigation`: přeložené názvy a URL pevných tras | Aktivní účet s `view_member_section`; týmové přehledy navíc `manage_teams` |
| Administrace | `documentation.resource`: technická dokumentace | Stejná hranice jako stránka Dokumentace (`access_admin` nebo `super_admin`, aktivní účet) |

Filament dál vyhledává skutečné databázové záznamy prostřednictvím `canGloballySearch()` a `getGlobalSearchResults()`, tedy podle oprávnění jednotlivých resources. Jejich obsah se nekopíruje do společného AI indexu. Články nápovědy s různým publikem zůstávají dostupné přes vlastní službu nápovědy s filtrem rolí; společné AI hledání je nepoužívá.

## Bezpečnostní invarianty

- `AiDocument::visibleInSearch` ověřuje kontext, typ, aktivitu i oprávnění před načtením kandidátů a před limitem výsledků.
- Staré `member.resource` a všechny `admin.*` dokumenty se nevrací ve standardním ani AI hledání, Filament dropdownu, úryvcích či kontextu pro AI. Nemohou se ani odeslat k AI obohacení.
- Členská indexace nepřihlašuje administrátora, nevykresluje profil, platby ani oznámení konkrétního účtu. Ukládá pouze názvy navigace jako `member.navigation`; při převodu vyčistí stará shrnutí i klíčová slova.
- Změna parametru kontextu sama nepřiděluje oprávnění. Veřejný a členský kontext nevrací technickou dokumentaci.
- `renderUrl` odmítá autentizované renderování a nikdy nevypíná middleware ani nepřepíná session.

## Indexace a úklid

`ai_documents` obsahuje texty, URL, typ a sekci, jazyk, hash obsahu a aktivitu. `ai_chunks` jsou fragmenty odvozené od dokumentu. Název, obsah a shrnutí se zapisují jako JSON kvůli kompatibilitě se schématem MySQL. Aplikace načítá i dříve uložený prostý text a lokalizované objekty. Nová pravidla přístupu platí ihned, staré záznamy se fyzicky odstraní při nové indexaci.

Pro budoucí schválenou údržbu použijte běžnou indexaci vybraného jazyka a sekce:

```bash
php artisan ai:index --locale=all --section=member --no-ai
php artisan ai:index --locale=all --section=admin --no-ai
```

Členská indexace přepíše navigaci a odstraní zastaralé záznamy. Administrativní indexace nevytvoří žádné kopie records a odstraní staré dokumenty dané sekce. Dokumentace se indexuje odděleně přes `--section=documentation`. `--fresh` není pro tento úklid potřebný. `--enrich` je volitelné externí AI obohacení a není součástí opravy ani testů.

Tato oprava pouze připravuje kód a testy; uvedené příkazy se na produkci nespouštěly. Při budoucím nasazení je nutné úklid explicitně zahrnout do schváleného postupu; aplikace jej automaticky neprovádí při HTTP požadavku ani migraci.

## Ověření

`SharedSearchPrivacyTest` ověřuje formát ukládaného textu, čtení starších záznamů, hranice kontextů, vyřazení starých záznamů před limity, novou indexaci bez přihlašování, úryvky Filamentu a AI kontext a obohacení s falešným HTTP klientem. `SearchServiceTest` pokrývá běžné výsledky. Testy používají syntetické údaje a SQLite v paměti. Přejímka modernizace ověřila hledání a novou indexaci také na izolovaném MySQL 8.0.44.
