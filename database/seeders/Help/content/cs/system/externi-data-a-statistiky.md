# Externí data a párování hráčů

Systém KS není izolovaný ostrov. Pro automatizaci výsledků, tabulek a statistik se pravidelně spojuje s externími servery (zejména s portálem ČBF). Aby tato synchronizace fungovala, je nutné správně nastavit "Párování".

### Párování entit (Mappings)
Párování je technický most mezi naším systémem a cizím systémem.
- **Týmy:** Musíte propojit náš tým (např. U15) s jeho ID v systému ČBF.
- **Hráči:** Každý hráč, který má mít na webu statistiky, musí mít v sekci "Párování" nastaveno své `external_id` (např. ID z portálu cz.basketball).
- **Zápasy:** Systém automaticky páruje zápasy podle unikátních kódů federace.

### Zdroje statistik (Stat Sources)
V této sekci definujete, odkud systém data stahuje.
- **API URL:** Adresa, na které se data nacházejí.
- **API Key:** Přístupové heslo pro bezpečné stahování dat.
- **Synchronizační intervaly:** Určuje, jak často se mají data aktualizovat (např. každou hodinu v sezóně, jednou denně v létě).

Pražské soutěže na `pbasket.cz.basketball` jsou součástí stejné platformy CZ.BASKETBALL. U týmové sezóny ponechte zdroj `czbasketball` a vyplňte konkrétní týmovou URL, URL seznamu zápasů a URL tabulky soutěže z PBasket.

Pokud chcete zveřejnit a pravidelně aktualizovat pouze tabulku soutěže, ponechte **Aktivní pro synchronizaci** vypnuté a zapněte **Synchronizovat pouze tabulku soutěže**. Tabulka se pak zahrne do ruční i hodinové synchronizace, ale soupisky, hráči a zápasy se z této konfigurace nenačtou. Homepage používá pro tabulky pouze konfigurace povolené jedním z těchto dvou přepínačů v aktivní sezóně.

Pro rozpis, výsledky a statistiky bez zásahů do členství ponechte **Aktivní pro synchronizaci** vypnuté a zapněte **Synchronizovat pouze zápasy a statistiky**. Tento režim nemění soupisku, nezakládá účty, nestahuje fotografie a nevytváří finanční předpisy. Již spárované hráče použije, ostatní zobrazí ve statistice pod jejich jménem. Přepínač tabulky soutěže lze zapnout současně a funguje nezávisle.

U PBasket použijte jako **URL seznamu zápasů** úplnou týmovou stránku pro správnou sezónu, například `https://pbasket.cz.basketball/tym/7761?y=2026`. Samostatný přehled `/zapasy` může zobrazovat jen omezený výběr. Neurčený termín se do rozpisu zatím neimportuje. Podrobné statistiky se stahují až po termínu zápasu; pokud zdroj boxscore ještě nezveřejnil, dřívější statistiky zůstanou zachované. Případné nejednoznačné párování uvidíte v logu importu a režim zápasy automaticky neslučuje.

U staršího ručně založeného zápasu může systém při přesném termínu a shodném směru utkání rozpoznat i běžnou variantu názvu soupeře (například „TJ ČSA Praha“ a „TJ ČSA“). Zachová původní zápas i soupeře. Rozdílné písmeno týmu, věkovou kategorii nebo zamítnutý návrh sloučení tímto způsobem nepřekoná.

Souhrnná bilance týmu vychází z aktuální tabulky zvolené soutěže. Pole **Název týmu ve zdroji** proto musí přesně odpovídat názvu v této tabulce. Pokud jednoznačný řádek chybí, samostatný režim zápasů či tabulek vypočítá bilanci z uložených výsledků. Soutěžní bilance může nezahrnovat pohárové zápasy, které vidíte v celkovém přehledu utkání. Aktualizace tabulky automaticky obnoví i souhrnné statistiky.

Kontrola konzistence porovnává výsledky klubu s aktuálním řádkem tabulky pro zvolenou sezónu a soutěž. Každou neshodu najdete v administraci. Do logu se zapíše při prvním výskytu nebo při změně porovnávaných hodnot.

### Řešení mismatchů (Neshody)
Někdy synchronizace narazí na problém:
- **Jméno nesouhlasí:** Hráč je u nás veden jinak než v ČBF (např. diakritika). Systém nahlásí "Mismatch" a vy musíte ručně potvrdit, že jde o stejnou osobu.
- **Duplicitní ID:** Dva hráči mají stejné externí ID. To je kritická chyba, kterou je nutné opravit v detailu uživatele.

Pokud historie importu hlásí neplatné nebo nejednoznačné párování hráče v boxscore, jeho statistika zůstane v zápase pod jménem ze zdroje. Správný účet přiřaďte v sekci **Párování**. Do té doby se řádek nepoužije pro osobní statistiky ani automatické pokuty.

### Manuální vynucení synchronizace
Pokud potřebujete data hned (např. po skončení důležitého zápasu):
1. Přejděte do sekce **Externí zdroje**.
2. Použijte akci **Spustit synchronizaci nyní**.
3. Sledujte průběh v sekci **Logy importů**.

### Časté dotazy
- **Proč se hráči nenačetly body?** Zkontrolujte, zda má hráč nastavené správné `external_id` a zda je jeho tým v dané soutěži spárován.
- **Kde najdu ID hráče v ČBF?** Obvykle v URL adrese profilu hráče na webu cz.basketball.

### Zápas bez zveřejněných statistik
Pokud zdroj ještě nemá tabulku hráčských statistik, zůstane boxscore prázdný a import obsahuje upozornění. Prázdná tabulka sama o sobě neznamená pád synchronizace; údaje lze doplnit při dalším importu.

Budoucí zápasy a dnešní utkání se při každém načtení rozpisu znovu porovnají s databází, i když se HTML nezměnilo. Změna data nebo doplnění času aktualizuje původní zápas podle externího ID a zachová jeho vazby. Datum bez zveřejněného času používá stabilní půlnoc; později zveřejněný čas ji nahradí. Detaily statistik se nadále stahují až po termínu utkání.

Pro budoucí zápasy s primárním týmem se samostatně nejvýše jednou denně načítají podklady předpovědi: poslední výsledky obou týmů, vzájemná utkání a dostupné srovnání. Tato fáze ověřuje oba názvy týmů a ukládá podklady do metadat; nemění termín, výsledky, hráče ani boxscore. Zveřejněné místo doplní do prázdného pole zápasu a později aktualizuje, pokud se od posledního importu ručně nezměnilo. Ručně zadané místo ani přiřazenou halu nepřepisuje; prázdný údaj ve zdroji dosavadní místo nemaže. Chybějící statistiky budoucího utkání proto neblokují načtení historie soupeře.

Při ověřování názvu soupeře v preview může starší místní název vynechávat úvodní „Sokol“. Zbytek názvu, včetně písmena týmu a věkové kategorie, se musí přesně shodovat; místní soupeř se tím nepřejmenovává ani neslučuje.

### Bezpečná obnova hráčské historie
Vynucená synchronizace hráče aktualizuje uložené zápasy na místě. Před stažením nemaže historii; při nedostupnosti zdroje nebo prázdném boxscoru zůstanou dřívější údaje zachované. Změna termínu či názvu soupeře sama nevytvoří nový zápas hráče, pokud jej externí ID jednoznačně identifikuje.

Starší duplicitní řádky se automaticky nemažou ani neslučují. Pokud nelze jednoznačně určit správný řádek, import zapíše upozornění a ponechá původní údaje. Stejně přeskočí párování na neexistující účet, jiný typ entity nebo více různých účtů. Zkontrolujte párování v administraci; opakované vynucení synchronizace tuto nejednoznačnost samo nevyřeší.

### Průběh a historie importů

V administraci otevřete **Statistiky a data → Externí statistiky → Historie importů**. S oprávněním ke správě statistik zde uvidíte aktuální položku, průběh a poslední aktivitu. Běžící import můžete zrušit. U podporovaných detailů lze položku přeskočit. Opuštěný běh se po kontrole plánovače zobrazí ve stavu **Opuštěný běh**. Další dávku hráčů spusťte po ukončení té právě probíhající.

Při opuštění hráčské dávky plánovač automaticky zařadí náhradní běh se zbývajícími hráči. V historii najdete původní záznam i nový pokus. Systém takto zkusí navázat nejvýše dvakrát. Pokud dávku ručně zrušíte, systém ji sám neobnoví.
