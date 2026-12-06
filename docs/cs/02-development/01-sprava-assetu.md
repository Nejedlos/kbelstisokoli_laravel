# Správa Assetů (Vite, CSS, JS)

Tento dokument popisuje, jak správně spravovat a nasazovat CSS a JavaScriptové assety v projektu Kbelští sokoli.

## Požadavky runtime

Pro opakovatelný build používejte aktuální LTS Node.js; ověřený build proběhl na Node.js 26.14.0 a npm 11.21.3. Minimální verze je daná Vite: Node.js `20.19+` nebo `22.12+` (viz `engines` v `package.json`). Před buildem na čistém prostředí instalujte přes `npm ci`.

Projekt používá soukromý balíček Font Awesome. Token se nepíše do repozitáře; CI či lokální prostředí musí při instalaci poskytnout `FONTAWESOME_TOKEN` podle `.npmrc`.

> DŮLEŽITÉ – ZLATÉ PRAVIDLO (PO KAŽDÉ ÚPRAVĚ VZHLEDU)
>
> Po jakékoliv změně souborů CSS/JS (úprava stylů, přidání třídy, změna skriptu, nový import atd.) MUSÍTE spustit:
>
> ```bash
> npm run build
> ```
>
> Jinak se změny v prohlížeči NEPROJEVÍ (Vite manifest nebude aktualizován) a může docházet k chybám typu `ViteException` nebo „stránka vypadá stejně“. Platí to i pro úpravy souboru `resources/css/filament-auth.css` a jakékoliv assety načítané ve Filamentu.

## 1. Vite Konfigurace
Všechny hlavní vstupní body pro CSS a JS musí být definovány v souboru `vite.config.js`. Pokud přidáte nový samostatný soubor, který chcete vkládat přes `@vite`, musíte ho přidat do pole `input`:

```javascript
// vite.config.js
laravel({
    input: [
        'resources/css/app.css',
        'resources/js/app.js',
        'resources/css/filament-auth.css', // Nový CSS soubor
        'resources/js/filament-error-handler.js' // Nový JS soubor
    ],
    refresh: true,
}),
```

## 2. Použití v šablonách (Blade)
Assety vkládáme standardně pomocí direktivy `@vite`:

```blade
@vite(['resources/css/app.css', 'resources/js/app.js'])
```

## 3. Assety v Administraci (Filament)
Pro robustní vložení vlastních assetů do Filament panelu (např. pro login nebo globální úpravy) používáme v `AdminPanelProvider.php` metodu `renderHook`. 

Vkládáme je do `panels::head.end`, aby byly dostupné v hlavičce HTML:

```php
// AdminPanelProvider.php
->renderHook(
    'panels::head.end',
    fn (): string => \Illuminate\Support\Facades\Blade::render(<<<'HTML'
        @isset($__vite_main) @else
            @vite(['resources/css/filament-auth.css', 'resources/js/filament-error-handler.js'])
            @php $__vite_main = true; @endphp
        @endisset
    HTML),
)
```
*Poznámka: Podmínka `@isset($__vite_main)` zabraňuje vícenásobnému vložení stejných assetů, pokud je hook volán vícekrát.*

## 4. Generování Manifestu (Kritické)
Když přidáte nový soubor do `vite.config.js`, **vždy** musíte spustit build, aby se aktualizoval `public/build/manifest.json`. Bez toho Laravel (Vite) vyhodí `ViteException: Unable to locate file in Vite manifest`.

```bash
npm run build
```

> **Kritické pro produkci (Webglobe):** Pokud `npm run build` na serveru selže (např. kvůli verzi Node.js), můžete assety sestavit lokálně ve svém počítači a nahrát složku `public/build/` přes SSH (SCP) nebo FTP.
> - **Doporučeno (SSH):** `php artisan assets:deploy` (automatizuje build, promazání starých assetů, nahrání přes SCP a pročištění cache).
> - **Alternativa (FTP):** `php artisan app:deploy:local-assets`.
> Viz [Deployment v dokumentaci](../06-ops/01-nasazeni.md).

### 4.1 Rychlý checklist po změně vzhledu
- [ ] Uložil/a jsem změny v CSS/JS (včetně `filament-auth.css`)?
- [ ] Spustil/a jsem `npm run build`?
- [ ] Provedl/a jsem „tvrdý refresh“ v prohlížeči (Cmd/Ctrl + Shift + R)?
- [ ] V případě přetrvávajících potíží: `php artisan view:clear` a `php artisan filament:clear-cached-components`.

## 5. Časté problémy
- **ViteException (Manifest):** Znamená, že soubor v manifestu chybí. Spusťte `npm run build`.
- **Nefunkční styly/skripty v Adminu:** Zkontrolujte, zda není aktivní agresivní HTML minifikace, která může rozbít dynamické prvky (např. odstraňováním uvozovek). V administraci by měla být minifikace vypnutá.
- **Pořadí načítání:** Pokud váš skript závisí na jiných knihovnách (např. Font Awesome), ujistěte se, že jsou buď importovány v CSS/JS, nebo načteny dříve.

## 6. Globální loader (KS)
- CSS loaderu je součástí `resources/css/filament-admin.css`, který se vkládá přes `AdminPanelProvider` do hooku `panels::head.end` pomocí `@vite`.
- Komponenta loaderu je `resources/views/components/loader/basketball.blade.php` a je připravena pro okamžité použití na libovolné Livewire/Filament stránce.
- Po každé změně vzhledu loaderu proveďte `npm run build` a tvrdý refresh (Cmd/Ctrl + Shift + R).
