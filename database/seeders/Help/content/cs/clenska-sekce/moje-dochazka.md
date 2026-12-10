# Moje docházka a omluvy

V členské sekci máte kompletní přehled o svém sportovním programu. Tento článek vám vysvětlí, jak sledovat nadcházející akce a jak se správně omlouvat.

## Jak vidím svůj program?
V sekci **[Můj program](/clenska-sekce/program)** najdete společný přehled tréninků, zápasů a klubových akcí. Tým vyberte v záhlaví a druh akce ve filtrech. Chcete-li po přihlášení rovnou vidět oba týmy, uložte v **Profilu → Nastavení členské sekce** volbu **Všechny týmy**.

Nad názvem každé akce je štítek s názvem týmu. U společné akce uvidíte všechny přiřazené týmy vedle sebe.
- **Nadcházející:** Akce, které teprve proběhnou.
- **Minulé:** Historie vašich účastí.

## Jak se omluvit z tréninku nebo zápasu?
Pokud víte, že na akci nedorazíte, je vaší povinností se co nejdříve omluvit. V systému máte dvě cesty, jak to udělat:

### 1. Přes "Můj program" (Rychlá volba)
Tato cesta je nejrychlejší a umožňuje i hromadné omlouvání.
1. Přejděte do sekce **[Můj program](/clenska-sekce/program)**.
2. U každé nadcházející akce vidíte tlačítko **Omluvit se** (pokud jste se již omluvili, uvidíte **Změnit omluvu**).
3. Kliknutím na tlačítko se otevře okno, kde vyberete důvod a potvrdíte.
4. **Hromadné omlouvání:** Pokud se chcete omluvit z více akcí najednou, můžete v seznamu "Můj program" využít hromadné akce (pokud jsou u vašeho týmu povoleny).

### 2. Detail události
1. V sekci **Můj program** klikněte přímo na název události (např. "Trénink - U15").
2. Otevře se detailní karta akce, kde v pravé části (nebo dole na mobilu) najdete sekci pro potvrzení účasti nebo omluvu.
3. Zadejte důvod a uložte.

## Omluvy ze zápasů
Omluva ze zápasu je ještě kritičtější než z tréninku. U zápasů trenéři pracují s **nominací**.
- Pokud jste nominováni, potvrďte svou účast co nejdříve.
- Pokud se z vážných důvodů nemůžete zúčastnit, použijte stejný postup jako u tréninku.
- V detailu zápasu uvidíte i místo konání, sraz a další pokyny od trenéra.

## Statistiky docházky

Ve **[Statistikách docházky](/clenska-sekce/statistiky)** můžete porovnat všechny týmy klubu a prohlédnout si žebříčky nejaktivnějších hráčů, podíl tréninků, zápasů a klubových akcí i vlastní průběh docházky. Vyberte sezónu a případně tým. Pořadí hráčů určuje počet potvrzených účastí a importované účasti uvidíte zvlášť. Historie jednotlivých akcí uvádí pouze vaši vlastní docházku.

Procento vychází ze zapsané skutečnosti, kterou klub eviduje u tréninku, zápasu nebo klubové akce. Když u celého zápasu zápis chybí, může se účast zobrazit podle importovaných statistik PBasket/ČBF. Import potvrzuje pouze účast a v přehledu má vlastní sloupec.

Po uložení účasti nebo omluvy se aktualizují příslušné karty programu.
Hromadné změny lze používat i v přehledu s více než 20 událostmi.

Karta zápasu v programu upřednostňuje celý název soupeře a dovoluje jeho zalomení na více řádků. Štítek Doma/Venku vychází z uloženého `is_home`, který import určuje z domácí a hostující strany rozpisu ČBF/PBasket; neodhaduje se z názvu haly. Neurčená strana se výslovně označí. Na užších obrazovkách jsou ovládací prvky pod názvem zápasu.

Rozložení se řídí skutečnou šířkou karty (container queries), takže funguje i v úzkém panelu nástěnky. Místo konání se nezkracuje; tlačítka účasti mají text i na mobilu, dotykovou výšku nejméně 56 px a přehled zahrnuje i odpovědi Možná.
