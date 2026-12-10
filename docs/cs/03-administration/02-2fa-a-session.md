# Správa 2FA (Timeout a Zapamatování zařízení)

Tento modul rozšiřuje standardní Laravel Fortify 2FA o bezpečnostní prvky vyžadované pro administraci Kbelští sokoli.

## Účel
Zajištění, aby administrátoři museli periodicky potvrzovat svou identitu pomocí 2FA, i když jsou přihlášeni, a zároveň umožnění "zapamatování" důvěryhodného zařízení.

## Technický popis

### 1. 2FA Timeout
V administraci je zaveden povinný timeout pro 2FA potvrzení. Výchozí hodnota je **30 dní** (dle požadavku).
- Pokud uplyne tento limit od posledního 2FA ověření, bude při pokusu o přístup do administrace znovu vyzván k zadání 2FA kódu.
- Samotná relace (1. faktor) má nastavený timeout na **180 minut** (`SESSION_LIFETIME`).
- Toto chování zajišťuje middleware `CheckTwoFactorTimeout`.

### 2. Zapamatování zařízení (Remember Device)
Na stránce 2FA ověření je k dispozici volba **"Zapamatovat si toto zařízení na 30 dní"**.
- Pokud je zaškrtnuto, systém nastaví podepsanou a šifrovanou cookie `2fa_remember`.
- Dokud je tato cookie platná a odpovídá přihlášenému uživateli, middleware `CheckTwoFactorTimeout` může ověřit novou relaci bez výzvy ke kódu. Platnost cookie se tím neprodlužuje.

### 3. Úplné odhlášení
Při kliknutí na "Odhlásit se" (Logout) dojde k:
- Zneplatnění session.
- Vygenerování nového CSRF tokenu.
- **Ponechání 2FA zapamatování** (cookie `2fa_remember` zůstává v prohlížeči 30 dní).
- Tím je zajištěno, že i po logoutu a příštím přihlášení (pouze heslem) na stejném zařízení už nebude 2FA vyžadováno, dokud je cookie platná.

Nově je také k dispozici globální odhlašovací URL **/admin/logout**, která podporuje i metodu **GET** (pro snadný přístup přímým odkazem) a vyvolává stejnou logiku bezpečného odhlášení.

## Implementované komponenty
- **Middleware:** `CheckTwoFactorTimeout` (registrovaný jako `2fa.timeout`).
    - *Novinka:* Automaticky ukládá zamýšlenou URL (`intended`), aby se uživatel po potvrzení 2FA vrátil přesně tam, kam směřoval.
- **Response:** `TwoFactorLoginResponse` a `LoginResponse` (přetěžují výchozí Fortify/Filament chování).
    - Přednost má uložená cílová adresa, pokud je interní a uživatel má k cíli oprávnění. Výchozím cílem je členský dashboard. Účet s přístupem pouze do administrace pokračuje do `/admin`.
- **View:** Upravený `auth.two-factor-challenge` s checkboxem.
- **Chybové stránky:** Vlastní `419.blade.php` pro elegantní zvládnutí vypršené relace.

## Konfigurace a synchronizace (Seeding)
- `AUTH_2FA_TIMEOUT` (v sekundách, výchozí 2592000).
- `SESSION_LIFETIME` (v minutách, výchozí 180).

### Synchronizace 2FA mezi prostředími
Pro usnadnění přechodu z lokálního vývoje na produkci byl vytvořen seeder `UserSecuritySeeder`.
- **Účel:** Přenáší nastavení 2FA (secret, recovery codes) a hesla pro klíčové uživatele (např. `nejedlymi@gmail.com`).
- **Použití:** `php artisan db:seed --class=UserSecuritySeeder` (nebo automaticky přes `GlobalSeeder`).
- **Pozor:** Seeder obsahuje zašifrovaná citlivá data a měl by být používán s vědomím toho, že přepisuje bezpečnostní nastavení v cílové databázi.

## Veřejné stránky a chráněné požadavky

Veřejný obsah a jeho komponenty Livewire se otevřou i po uplynutí 2FA relace. Členská sekce, správa účtu, chráněná média, administrace a jejich akce nadále vyžadují původní ověření. U Livewire se rozhoduje podle původní trasy ověřené ze signovaného snapshotu. Průběžné načtení widgetu zpětné vazby bez ověřené relace vrátí prázdnou odpověď. Odeslání hlášení i vytvoření snímku vyžadují ověření.

Zapamatované přihlášení obnoví první faktor. Cookie důvěryhodného zařízení slouží k druhému faktoru a má vlastní expiraci. Pokud vyprší jen běžná relace, systém může při návratu do chráněné části využít stále platnou cookie zařízení i po návštěvě veřejné stránky. Změna hesla nebo reset 2FA zneplatní dřívější důkaz zařízení. Pokud druhý faktor chybí, přímý odkaz na členskou akci zůstane uložený a po přihlášení vede na původní detail.

## Diagnostika opakovaných výzev

Zaznamenejte čas, prohlížeč a profil, přesnou posloupnost adres a zda se výzva zobrazila při otevření stránky, po zadání hesla nebo při akci v otevřené záložce. Ověřte, zda byly zvoleny a v daném profilu zachovány volby zapamatovaného přihlášení a důvěryhodného zařízení. Zkontrolujte anonymní okno, mazání cookies a nedávnou změnu hesla či reset 2FA. Pro korelaci použijte čas a identifikátor požadavku, nikdy hodnotu cookies, heslo ani ověřovací kód.
