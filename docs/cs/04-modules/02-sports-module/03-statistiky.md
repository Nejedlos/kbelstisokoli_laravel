# Statistiky a soutěže

Účel: Správa a zobrazení sportovních statistik a interních klubových soutěží.

## 1. Datový model
- **StatisticSet:** Definice tabulky (např. "Ligová tabulka"). Obsahuje `column_config` (JSON) pro dynamické sloupce.
- **StatisticRow:** Jednotlivé řádky dat. Hodnoty jsou uloženy v JSON poli `values`. Vazba na `player`, `team`, `match` nebo `season`.
- **ExternalStatSource:** Konfigurace pro budoucí automatizované importy z externích URL.
- **ClubCompetition:** Interní soutěže (např. Lumír Trophy).
- **ClubCompetitionEntry:** Jednotlivé zápisy do soutěže (body, asistence).

## 2. AI Ingest Pipeline
Architektura je připravena na automatizovanou extrakci dat pomocí AI:
1. **Fetcher:** Stáhne HTML obsah z URL externí asociace.
2. **Extractor:** Vyhledá relevantní tabulku v HTML.
3. **Normalizer (AI):** LLM transformuje surová HTML data do standardizovaného DTO formátu.
4. **Importer:** Uloží data do příslušného `StatisticSet`.

Všechny tyto části mají definované rozhraní (Interfaces) v `app/Services/Stats/Contracts`.

## 3. Administrace (Filament)
- **Dynamické formuláře:** `RowsRelationManager` automaticky generuje vstupní pole podle toho, jaké sloupce admin v sadě statistik definoval.
- **Leaderboardy:** Soutěže zobrazují automaticky seřazené pořadí účastníků.
- **Oprávnění:** `manage_stats` (oficiální data), `manage_competitions` (klubové soutěže).

## 4. Zobrazení (Frontend)
- **Blok `stats_table`:** Umožňuje vložit libovolnou tabulku statistik do CMS stránky.
- **Komponenta `<x-leaderboard />`:** Pro vizuální zobrazení pořadí v klubových soutěžích.

## 5. Docházka v členské sekci

V **[Statistikách docházky](/clenska-sekce/statistiky)** si člen vybere sezónu a případně kterýkoli klubový tým. Členská sekce zobrazuje týmové srovnání, rozložení účasti podle druhu akce, nejaktivnější hráče klubu i jednotlivých týmů a vlastní měsíční graf a historii.

Žebříčky zobrazují jméno hráče a počet potvrzených účastí. Účast z importu je uvedená zvlášť. Při shodném součtu mají hráči stejné pořadí. U klubového žebříčku je uveden tým, za který hráč nasbíral nejvíc účastí, případně všechny týmy se stejným nejvyšším počtem. Společná akce se do klubového součtu započítá za hráče jednou. Individuální absence, poznámky a podrobnosti o jednotlivých akcích zůstávají v osobní historii přihlášeného uživatele.

- Sledují se minulé tréninky, zápasy a klubové akce v období od 1. září do 31. srpna. U jedné týmové akce se počítá její skutečná docházka. U společné akce se účast přiřazuje podle doloženého členství v den konání nebo podle týmu uvedeného v importu. Veřejná klubová akce bez týmu se započítá jen do klubového přehledu.
- Klubová evidence používá `attendances.actual_status`. Procento je podíl přítomností ze všech zapsaných skutečných stavů včetně omluvených absencí. Příslib účasti a událost bez zápisu do výpočtu nevstupují.
- U odehraného zápasu bez klubového zápisu se může zobrazit účast potvrzená importem PBasket/ČBF v databázi. Používají se identifikované řádky boxscore vlastního týmu nebo doložené herní minuty v přiřazeném zápase. U importu evidujeme pouze potvrzenou účast a čísla vykazujeme zvlášť. Jakýkoli skutečný zápis či uzavření docházky vylučuje import pro celý zápas.
