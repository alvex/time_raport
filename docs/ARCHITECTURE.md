# ARCHITECTURE — HemFresh TimeRapport

Fristående webbapp för anställdas (resources) schema och veckotidrapportering
samt administratörers godkännande av tidrapporterna (FAS 7).
Ersätter det anställd-vända flödet och admin-godkännandet i legacy
`scheduledev` (phpScheduleIt 1.2-fork) men delar databas med `scheduledev`
och `InvoicesDev` — **utan schemaändringar**.

## Miljö

| | |
|---|---|
| URL | `http://localhost/time_raportDev/` |
| PHP | 8.1.25 (`C:\xampp\php`), inga Composer-beroenden |
| DB | MariaDB 10.4.32, `fresh_bokning` (prod: `hemfresh_bokning`) |
| Tidszon | `Europe/Stockholm` sätts i `app/bootstrap.php` (php.ini säger Europe/Berlin) |

## Lager

```
index.php (front controller, ?page=-routing, central CSRF, try/catch)
   └─ app/Controllers/*      HTTP-logik, ingen SQL
        └─ app/Services/*    Affärslogik: veckomatematik, timberäkning, rapportflöde
             └─ app/Repositories/*   All SQL (PDO prepared statements)
                  └─ app/Core/Database (PDO-singleton, charset=latin1)
   └─ app/Views/* renderas via app/Core/View (allt escapas med View::e)
```

Routing är query-string (`index.php?page=week&week=2026-W37`) — medvetet, eftersom
appen ligger i en XAMPP-underkatalog där mod_rewrite/AllowOverride inte kan
förutsättas. Alla icke-entry-PHP-filer inleds med en `TIMERAPPORT`-guard och
`.htaccess` blockerar `app/`, `config/`, `storage/`, `scripts/`, `docs/` som
extra lager.

## Nyckelbegrepp

- **Språk (i18n):** UI:t finns på svenska (standard/fallback), spanska och
  ryska via `App\Core\Translator` + `app/Lang/*.php`. Valet lagras i
  session + cookien `TIMERAPPORT_LANG`; byte sker via POST `set_lang` med
  CSRF och säker intern retur. Rapportmailet är alltid svenskt.
  Detaljer: docs/I18N.md.

- **Resource-identitet:** `authenticated_resource_id` = `cal_login.memberid`
  = `cal_resources.machid` (legacy-konvention). Lagras ENBART i sessionen
  (`App\Core\Auth::id()`); läses aldrig från URL. Alla SQL-frågor bär
  `machid = ?`.
- **hourOffset:** legacy visar tider förskjutna med
  `cal_login.timezone − 0` timmar (visning, inte lagring). Replikeras i
  `App\Services\TimeFormatter`; inversen används när justerade tider sparas.
- **Vecka:** ISO-8601 med ISO-år (`date('o')-Wdate('W')`), måndag–söndag.
  Veckointervallet i SQL är måndag 00:00 → söndag 00:00 — exakt samma som
  legacy `MyCalendar`/`DBEngine::get_resource_reservations`.
- **Timmar:** `(endtime − starttime)/60` från råa minutkolumner; veckototal =
  summan. Alltid beräknat server-side.
- **Tidrapporten** är ingen egen tabell: submit = `is_pending = 1` på veckans
  bokningar + HTML-e-post (se LEGACY_MAPPING.md). Historik härleds per vecka
  ur bokningarnas `is_pending`.

- **Roller:** sätts ENBART vid login från databasen och lagras i sessionen.
  Anställd = `cal_login.keys = 2` + aktiv `cal_resources`-rad
  (`$_SESSION['resource_id']`); administratör = `cal_login.is_admin = 1`
  (`$_SESSION['admin_id']`). Ett konto kan ha båda. Routes deklarerar sin
  roll i `app/routes.php` (false | true | 'admin' | 'any') och grinden
  ligger centralt i `index.php` — en anställd på en admin-route får 403.

- **Adminmodulen** (`app/Controllers/Admin/*`, `app/Services/ApprovalService`,
  `app/Repositories/ApprovalRepository`, `app/Views/admin/*`): dashboard,
  rapportöversikt grupperad per anställd+ISO-vecka, detaljvy och historik.
  Godkännande = samma mutation som legacy (`is_pending = 2`) men härdad
  med villkoren `machid = ? AND is_pending = 1` och staleness-fingerprints
  (se SECURITY.md). Delad statusmaskin ⇒ godkännanden syns omedelbart i
  båda systemen utan synkronisering. Admin-sidorna använder bredare layout
  (`hf-page--wide`) med horisontellt skrollbara tabeller på mobil.
  Audit-trail: `App\Core\AuditLog` → `storage/logs/approval-YYYY-MM.log.php`.

  **Aktiv/inaktiv-filtrering:** adminöversikten och `admin_reports` visar
  som standard ENDAST aktiva anställda (`cal_resources.status = 'a'`);
  filtret ligger server-side i `ApprovalRepository` (`$activeOnly`).

  **30-dagarsfönster på adminöversikten:** översiktens kö-räknare
  (väntande rapporter/pass/timmar/anställda) och "äldre veckor"-listan
  omfattar endast uppdrag vars `cal_reservations.start_date` ligger inom
  de senaste `ApprovalService::QUEUE_WINDOW_DAYS` (30) dagarna — rullande
  gräns från midnatt Europe/Stockholm (tidszonen sätts i bootstrap),
  server-side i `ApprovalRepository::findAllPending(..., $minStartTs)`.
  Översikten visar en diskret informationstext om fönstret. Äldre
  väntande rapporter finns alltid kvar i "Alla inskickade tidrapporter"
  (ingen datumgräns) och kan granskas/godkännas där — inget raderas,
  ändras eller godkänns automatiskt.

  **Veckonavigering:** partialen `partials/week_nav.php` ("‹ Föregående
  vecka · Vecka N · intervall · Nästa vecka ›", data från
  `ApprovalService::weekNav()`) visas under adminöversiktens rubrik
  (centrerad på innevarande vecka; länkar till `admin_reports?week=…`)
  och i rapportvyerna när ett veckofilter är valt (bläddrar vidare,
  övriga filter bevaras; "Till denna vecka"-genväg när annan vecka
  visas). Responsiv: på smala skärmar visas endast pilknapparna.
  `admin_reports_all` ("Alla inskickade tidrapporter", länkad från
  dashboarden) återanvänder samma controller/service/vy men inkluderar
  inaktiva anställda (diskret "Inaktiv"-markering) och listar utan
  explicit period HELA godkännandekön (kö-läge: `findAllPending`,
  oavsett ålder) med totalsummor. Detalj-/godkännandevägen
  (`weekDetail`/`approveWeek`) filtrerar ALDRIG på status — en inaktiv
  anställds redan inskickade veckor kan fortfarande granskas och
  godkännas. Historiken inkluderar inaktiva (tidigare anställdas
  godkända veckor ska gå att slå upp).

- **Navigering (rollmedveten):** layouten (`app/Views/layout.php`) väljer
  meny efter sessionens roll. Anställd: Idag/Vecka/Tidrapport/Historik;
  admin: Översikt/Rapporter/Historik i bottennavigeringen (+ "Idag" för
  konton med båda rollerna). Toppfältet har en Hem-knapp
  (`.topbar-home`) bredvid logotypen: "Hem" → `?page=dashboard` för
  anställda, "Översikt" → `?page=admin` för administratörer; aktiv
  startsida visas ifylld, och på skärmar < 420 px visas enbart husikonen
  (texten behålls för skärmläsare). Logotypen länkar till samma
  rollberoende startsida.

## Planerad tid vs faktisk tid (framtida check-in/check-out)

Principen är förberedd men INTE implementerad:

- **Planerad tid** = bokningens `starttime`/`endtime` (röres aldrig av en
  framtida check-in/out-funktion).
- **Faktisk tid** skulle lagras separat. Befintlig databas saknar helt stöd
  (verifierat: inga kolumner för actual/check_in/worked/attendance), så en ny
  **isolerad** tabell krävs den dagen funktionen byggs:

```sql
-- FÖRSLAG, KÖR INTE UTAN GODKÄNNANDE
CREATE TABLE resource_time_entries (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  resource_id     CHAR(16)  NOT NULL,   -- cal_resources.machid
  booking_id      CHAR(16)  NOT NULL,   -- cal_reservations.resid
  check_in_at     DATETIME  NOT NULL,   -- server-timestamp, aldrig klientens
  check_out_at    DATETIME  NULL,
  worked_minutes  INT       NULL,
  status          TINYINT   NOT NULL DEFAULT 0,
  created_at      DATETIME  NOT NULL,
  updated_at      DATETIME  NOT NULL,
  UNIQUE KEY uq_booking_open (booking_id, resource_id, check_in_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Ny tabell = ingen påverkan på scheduledev/InvoicesDev (de känner inte till
den). Dubbel check-in förhindras i applikationslogik + constraint. GPS-kolumner
är medvetet utelämnade (ej aktuellt). Innan detta byggs krävs separat
impact-assessment och godkännande.

## Varför inget ramverk

~30 filer, en tydlig domän, delad legacy-databas och en XAMPP-miljö utan
Composer. Ett ramverk hade gett routing/ORM vi ändå inte kan använda fullt ut
(latin1-blandad data, legacy-konventioner) till priset av deploy-komplexitet.
Strukturen (Controllers/Services/Repositories) gör en senare migrering enkel.
