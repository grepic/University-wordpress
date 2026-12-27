# University Site – WordPress (Grepic)

Modulární šablona pro weby amerických univerzit, vysokých škol, fakult a community colleges.
Každá funkce je samostatný plugin a pro každou zakázku se zapne jen to, co zadání chce.
Weby měst a úřadů jsou v samostatném repozitáři Gov-wordpress.

*English version below.*

## Jak to funguje

- **`uni-core`** – jádro: deklarativní model obsahu (typy obsahu, taxonomie, pole), přepínač funkcí, profily, WP-CLI.
- **`uni-*`** – jedna funkce = jeden plugin. Každý plugin si v `uni_core_init` nadeklaruje své typy obsahu a pole; jádro je zaregistruje s jednotnými, přístupnými a REST výchozími hodnotami.
- **`uni-base`** – přístupné blokové téma (barvy WCAG AA, viditelný fokus, skip link). Pro univerzitu se přebarví v `theme.json` podle jejího brand manuálu.
- **Profily** – `wp-content/plugins/uni-core/profiles/*.json`: `university`, `college-or-school`, `community-college`, `online-programs`, `research-center`, `full`.
- **Dokumenty k nabídkám** – `docs/ACCESSIBILITY.md` (WCAG 2.1 AA, Title II, VPAT/ACR), `docs/SECURITY.md` (podklady pro HECVAT), `docs/PERFORMANCE.md`.

## Funkce

| Plugin | Co dělá | Povinný |
|---|---|---|
| uni-accessibility | Kontrola obsahu při uložení (alt texty, nadpisy, odkazy, tabulky, iframe, PDF), report celého webu s týdenním skenem, fokus, skip link, prohlášení o přístupnosti | ano |
| uni-security | XML-RPC vypnuto, bezpečnostní hlavičky, HSTS, ochrana proti výčtu uživatelů, limit přihlášení | ano |
| uni-news | Novinky, tiskové zprávy, příběhy, veřejné vyhlášky | |
| uni-events | Kalendář akcí, kalendáře odborů (`?department=`), iCal, budoucí/minulé akce, Event schema | |
| uni-departments | Kanceláře a oddělení (Admissions, Registrar, Financial Aid) a katalog služeb pro studenty („Apply“, „Register for classes“, „Order a transcript“), dlaždice s ikonami `[uni_quick_links]` | |
| uni-directory | Adresář vyučujících a zaměstnanců | |
| uni-documents | Knihovna dokumentů se stavem přístupnosti | |
| uni-meetings | Zasedání správní rady (Board of Trustees), senátu: programy, podklady, zápisy, záznamy | |
| uni-alerts | Výstražný banner s expirací | |
| uni-bids | Nákup a veřejné zakázky univerzity (procurement), automatické uzavření po termínu | |
| uni-faq, uni-jobs | FAQ a volná místa se structured data | |
| uni-maps | Mapa Leaflet + textový seznam, vložení ArcGIS | |
| uni-forms | Přístupné formuláře místo PDF, přílohy (fotky, PDF, Word do 10 MB, mimo veřejný web), souhrn chyb, antispam bez CAPTCHA, export CSV; žádosti občanů (311) posílá podle odpovědi na správný odbor, referenční číslo a stránka `/request-status` se stavem žádosti a e-mailem při změně, rezervace zařízení bez dvojí rezervace, limit míst pro registrace, návrhy akcí, firem a příběhů od veřejnosti jako koncept ke schválení, JSON API (i multipart se soubory) pro headless | |
| uni-search | Vyhledávání přes všechny typy, synonyma, doporučené výsledky, JSON API pro chatbota, llms.txt se službami, odbory, FAQ a novinkami, přehled hledaných a nenalezených výrazů | |
| uni-seo | Automatic titles, descriptions, canonical links, Open Graph and X cards, a share image made from the title, breadcrumbs and schema.org per content type, clean XML sitemap, a "Search and sharing" box to override; CollegeOrUniversity and EducationalOccupationalProgram schema | |
| uni-media | Alt text, title and caption filled in on upload (photo data, page, file name, optional AI), Media → To check list for alt text and video captions | |
| uni-performance | WebP or AVIF uploads, card and share image sizes, responsive sizes, caching headers, inlined small CSS, deferred scripts, no emoji scripts | |
| uni-analytics | GA4 se souhlasem (Consent Mode v2), odchozí odkazy, stahování | |
| uni-redirects | Přesměrování ze starého webu, import CSV, API pro headless frontend | |
| uni-workflow | Role autor odboru / schvalovatel, e-mail ke schválení, revize obsahu, automatické stažení obsahu k datu | |
| uni-portal | Obsah jen pro členy (portál rady, partneři) včetně jeho souborů: soubory se přesunou do zavřené složky a otevřou se jen po přihlášení, bez nastavení serveru; soubor, který používá i veřejná stránka, zůstane veřejný | |
| uni-newsletter | Odběr novinek s tématy, potvrzením e-mailem, odhlášením jedním klikem, exportem CSV a webhookem do GovDelivery/Mailchimpu; „Notify me“: po zveřejnění novinky, akce, zasedání nebo výstrahy pošle e-mail odběratelům tématu nebo předá zprávu nástroji pro SMS | |
| uni-multilingual | Překlady všech typů obsahu přes Polylang nebo WPML, přepínač jazyků, tlačítko Google Translate pro další jazyky (načte se až po kliknutí) | |
| uni-sso | Přihlášení zaměstnanců: OpenID Connect (Entra ID, Okta, Google) s PKCE, nebo Shibboleth / SAML / CAS přes webový server (mod_shib, mod_auth_mellon, mod_auth_cas); povolené domény, mapování skupin na role | |
| uni-testimonials | Citace studentů a absolventů, zobrazí se jen se souhlasem | |
| uni-facilities | Sály a prostory k pronájmu (konference, svatby, tábory): kapacita, sazby, prohlídka, obsazené termíny, rezervace ke schválení | |
| uni-programs | Neakreditované kurzy, celoživotní vzdělávání, letní tábory: termíny, cena, registrace s limitem míst | |
| uni-boards | Rady a výbory (trustees, faculty senate): členové, termíny, volná místa | |
| uni-donations | Sbírky a dary pro neziskovky: cíl, vybraná částka, odkaz na Classy/Givebutter/PayPal, měsíční dar, sponzoři podle úrovně `[uni_sponsors]` | |
| uni-timeline | Historie a milníky jako přístupná časová osa | |
| uni-slides | Bannery na úvodní stránce, přístupný slideshow bez samovolného pohybu | |
| uni-social | Odkazy na sociální sítě a sdílení stránky bez sledovacích skriptů | |
| uni-gallery | Fotogalerie, videa, audio, orální historie a příběhy s přepisem, sbírky; příběhy od veřejnosti se zveřejní až se souhlasem | |
| uni-stats | „Čísla“ na úvodní stránce `[uni_stats]` (studenti, programy, uplatnění absolventů) | |
| uni-academics | Obory a programy s Apply / Request info / Visit a odkazem do katalogu, vyhledávač programů `[uni_program_finder]` (úroveň, forma, fakulta, zájem, kampus, bez JavaScriptu), katalog předmětů, centra a kliniky, profily vyučujících a „Find an expert“ `[uni_experts]` | |
| uni-audiences | Navigace podle publika: budoucí studenti, transfer, postgraduál, dospělí, vojáci, mezinárodní, současní studenti, rodiče, absolventi, zaměstnanci, návštěvníci `[uni_audience_nav]` | |
| uni-calendar | Akademický kalendář: začátek výuky, zápis, termíny, prázdniny, zkoušky, promoce, po semestrech `[uni_academic_calendar]` + odběr .ics | |
| uni-disclosures | Povinná zveřejnění na jednom místě: consumer information (HEA), Clery report, Title IX, net price calculator, akreditace, state authorization, ABA 509 u práv, FERPA; datum aktualizace a upozornění redakci po termínu revize `[uni_disclosures]` | |
| uni-crm | „Request information“ do CRM (Slate, Salesforce, HubSpot): mapování polí, program, ze kterého uchazeč přišel, UTM kampaně, záznam neúspěšných odeslání | |

Seznam funkcí vychází z aktuálních i starších zakázek amerických univerzit na weby (program finder, request information do CRM, publika, povinná zveřejnění, SSO, přístupnost, HECVAT).

## Zapnutí a vypnutí funkcí

V administraci: **University Site** → zapnout/vypnout funkci nebo „Apply profile“.

Přes WP-CLI:

```bash
wp uni features list
wp uni features enable uni-events uni-meetings
wp uni features disable uni-jobs
wp uni profile list
wp uni profile apply university --dry-run
wp uni profile apply university
wp uni profile apply college-or-school   # fakulta nebo právnická fakulta
wp uni profile apply full                # všechno zapnout, pak vypnout, co web nepotřebuje
```

Nová zakázka = nový JSON v `uni-core/profiles/` (profily pro konkrétní zakázky držíme mimo veřejné repo).

### Ukázkový obsah a převod starého webu

```bash
wp uni demo wp-content/plugins/uni-core/demo/northfield-university.json   # zapne funkce a naplní web ukázkou (smyšlená univerzita)
wp uni demo wp-content/plugins/uni-core/demo/northfield-university.json --remove
wp uni import-site https://www.old-site.example.edu --limit=200 --dry-run   # stránky ze sitemap.xml jako koncepty + přesměrování
```

Formát ukázkového souboru je popsaný v `uni-core/includes/Demo.php` a stejný soubor načte i Drupal (`drush uni:demo`) a Next.js (`UNI_DEMO_FILE`).

## Lokální vývoj

```bash
docker compose up -d                 # http://localhost:8080
docker compose run --rm cli wp core install --url=localhost:8080 --title="University Site" --admin_user=admin --admin_password=change-me --admin_email=you@example.com
docker compose run --rm cli wp plugin activate uni-core
docker compose run --rm cli wp uni profile apply university
```

Nebo `ddev start`.

## Testy

```bash
composer install
composer test:unit                   # bez databáze
composer test:integration            # potřebuje MySQL/MariaDB (viz tests/wp-tests-config.php)
```

CI (GitHub Actions) spouští lint na PHP 8.1–8.3, unit testy, integrační testy s MySQL a WordPress Coding Standards.

---

## Designy

Šablona má 4 designy se stejným HTML. Přepínají se ve WordPressu v Vzhled → Editor → Styly (výchozí je v theme.json, další v styles/). Barvy a písma odpovídají Next.js šabloně a každý design splňuje kontrast WCAG 2.1 AA (tests/unit/DesignsTest.php).

## English

Modular starter for US university, college, school and community college websites. Every capability is its own plugin;
a JSON profile switches on exactly what an RFP asks for. City and government sites live in Gov-wordpress.

University features: program finder, degree pages with Apply / Request information / Visit, course catalog, centers and
clinics, faculty profiles and Find an expert, audience navigation, academic calendar with .ics, a required-disclosures hub
(consumer information, Clery, Title IX, net price, ABA 509) with review reminders, request-information forms sent to Slate,
Salesforce or HubSpot with UTM tracking, and staff SSO through OpenID Connect or Shibboleth / SAML / CAS.

- `uni-core`: declarative content model, feature switchboard, tender profiles, WP-CLI (`wp uni …`).
- `uni-*`: one plugin per feature (table above). `uni-accessibility` and `uni-security` are required.
- `uni-base`: accessible block theme; re-skin per client in `theme.json`.

Switch features in **wp-admin → University Site**, or `wp uni features enable|disable <slug>` and
`wp uni profile apply <id>`. Add a tender by dropping a JSON file into `uni-core/profiles/` (keep tender-specific profiles out of the public repo).

Demo content: `wp uni demo <file.json>` (format in `uni-core/includes/Demo.php`, sample `uni-core/demo/northfield-university.json`). Old site import: `wp uni import-site <url>` reads its sitemap, copies the main text of each page as a draft and adds a redirect from the old address.

Run locally with `docker compose up -d` or `ddev start`. Tests: `composer test:unit` (no database) and
`composer test:integration` (MySQL).
