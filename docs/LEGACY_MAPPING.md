# LEGACY_MAPPING — scheduledev → time_raportDev

Referens: `C:\xampp\htdocs\scheduledev` (identisk kopia av
`C:\Xampp5_3\xampp\htdocs\scheduledev`; endast DB-namnet i config skiljer).
OBS: legacy-koden KRASCHAR på PHP 8.1 (PEAR-era) — den körbara instansen är
den gamla XAMPP 5.3-miljön. All paritet nedan är verifierad mot legacy-KOD
och rå databas, inte sida-vid-sida i browser.

## Funktionsmappning

| Legacy | Fil:rad | Ny motsvarighet |
|---|---|---|
| Login-formulär + `Auth::doLogin` | `index.php:53`, `lib/Auth.class.php:209-237` | `AuthController` + `Core\Auth::attempt` |
| MD5-verifiering `make_password()` | `lib/DBEngine.class.php:778` | `Auth::attempt` (`hash_equals(md5())`) |
| Sessionvariabler `sessionID`, `sessionName`, `hourOffset`, `keys` | `lib/Auth.class.php:209-217` | `$_SESSION['resource_id'/'name'/'hour_offset']` |
| `keys == 2` ⇒ anställd → ctrlpnl_resource | `lib/Auth.class.php:231-234` | `ResourceRepository::findActiveEmployeeByEmail` (`keys=2 AND status='a'`) |
| Veckokalender + bokningslista | `ctrlpnl_resource.php:97-128` | `ScheduleController::week` + `views/week.php` |
| Kanonisk veckofråga | `lib/DBEngine.class.php:444-484` | `BookingRepository::findForResourceBetween` |
| Veckostart måndag, 7 dagar | `lib/MyCalendar.class.php:141-163` | `ScheduleService::weekBounds` (ISO-år) |
| Tidsvisning + hourOffset | `lib/Time.class.php:23-51,145-217` | `Services\TimeFormatter` |
| Timberäkning per rad + veckototal | `templates/cpanel.template.php:572-621` | `ScheduleService::calculateBookingMinutes/-WeekMinutes` |
| Timjustering (changeTimes=1); nya appen skriver starttime/endtime/modified/old_hours — endast på utkastrader (`is_pending=0`), och raden förblir utkast (legacy satte is_pending=1) | `reserve.php` + `lib/db/ResDB.class.php:333-354`, `lib/Reservation.class.php:1215-1227` | `ScheduleController::jobUpdateTimes` + `BookingRepository::updateTimes` |
| Rapportpreview | `lib/Admin.class.php:319-331`, `templates/resources.template.php:261-331` | `ReportController::preview` + `views/report_preview.php` |
| Submit: `is_pending = 1` på valda resids | `lib/Admin.class.php:332-340`, `lib/db/AdminDB.class.php:981-988` | `ReportService::submitReport` + `BookingRepository::markPending` |
| Rapportmail till jobb@hemfresh.se, ämne "\<Namn\> Tid Redovisning!" | `lib/Admin.class.php:745-775`, `config/config.php:31` | `ReportService::buildEmailHtml` + `Core\Mailer` |
| Godkännande (`is_pending = 2`) | `admin.php?tool=approval` → `reserve.php:175` (`fn=approve`) → `Reservation::approve_res:399` → `ResDB::approve_res` (`lib/db/ResDB.class.php:492-510`) | `ApprovalController::approve` + `ApprovalRepository::approveOne` (FAS 7) — samma mutation, härdad med `machid`- och `is_pending=1`-villkor |
| Admin-identifiering (`is_admin`/adminEmail → `sessionAdmin`) | `lib/Auth.class.php:209-211`, `lib/User.class.php:77` | `Auth::attempt` + `ResourceRepository::findAdminByEmail` — ENBART `is_admin = 1` (se nedan) |
| Admin-verktygsgrind | `admin.php:51`, `lib/Admin.class.php:106-123` | Central rollgrind i `index.php` (`'admin'`-routes) |
| Godkännandeöversikt per månad | `lib/Admin.class.php:928-971` (`ToApproveReservations`), `AdminDB::get_resources_list:201` | `ApprovalController::reports` — gruppering per anställd+ISO-vecka med filter/sök/sortering |
| Godkänd-historik | `admin.php?tool=approved` (`Admin.class.php:994-1022`) | `ApprovalController::history` |
| Antal väntande | `AdminDB::get_num_pending_res:444` (`WHERE is_pending = 1`) | `ApprovalRepository::findAllPending` + dashboardens kö-statistik |
| Statusfärger pending/godkänd | `templates/cpanel.template.php:557-567` | Badges Utkast/Inskickad/Godkänd |
| Historik (bakåtbläddring + admin-vyer) | `ctrlpnl_resource.php?date=`, `admin.php?tool=approved` | `ReportController::history` (härledd per ISO-vecka) |

## Beteenden som avsiktligt INTE kopierats

| Legacy-beteende | Varför |
|---|---|
| `?machid=` från URL utan ägarkontroll (`ctrlpnl_resource.php:60`) | IDOR — nya appen tar resource-id enbart från sessionen |
| Klientstyrda timvärden i rapportmailet (hidden inputs `diff_time[]`) | Räknas nu alltid om server-side |
| Cookie-autologin med rå `memberid` (`AuthDB::verifyID`) | Kontoövertagande — borttaget |
| `$_SESSION['resources'] = 1` öppnar admin-verktyg | Privilegie-eskalering — nya appen har inga admin-verktyg |
| Rå echo av `summary`/adresser (stored XSS) | Allt escapas via `View::e()` |
| `eval()` på POST-datum (`reserve.php:94`) | Validerad parsning |
| `'Y'` + `'W'` för vecko-id (årsskiftesbugg) | ISO-år `'o'` + `'W'` — veckor runt nyår får korrekt år (kan avvika från legacys visning 29 dec–3 jan) |
| BCC till anställd som aldrig fungerade (`$usr = isset(...)`-buggen) | Inte återskapad; mottagare är jobbEmail |
| Ingen charset på DB-anslutningen + ad-hoc `utf8_encode` | Explicit latin1-anslutning + `View::text()`-normalisering (se DATABASE.md) |
| adminEmail-fallback ger admin-session på e-postmatch (`Auth.class.php:209`) | `info@hemfresh.se` finns DUBBELT i cal_login, båda kundkonton med `is_admin = 0` — fallbacken vore både tvetydig och en eskalering. Admin = `is_admin = 1`, punkt. |
| `$_SESSION['resources']` öppnar admin-verktygen (`admin.php:51`) | Privilegie-eskalering — rollen kommer enbart från `is_admin` vid login |
| Godkännande utan villkor (`UPDATE … WHERE resid = ?`) | Villkoren `machid = ? AND is_pending = 1` gör att utkast, redan godkända rader och andra anställdas rader matchar 0 rader |
| `mod_recur`-godkännande (`OR parentid = ?` godkänner HELA serien, även framtida/ej inskickade bokningar) | Godkännande sker alltid per explicit listad bokning |
| Godkännandemail till bokningens ägare = KUNDEN (`Reservation::approve_res:417`, `e_app`) | Inte replikerat — godkännandet är en intern administrativ handling; kunden ska inte mejlas från tidrapportflödet |
| Admin-vyer visar råa lagrade tider (adminens `hourOffset = 0`) | Admin-vyerna visar tider med den ANSTÄLLDAS visningsoffset — samma tider som den anställda ser och som står i rapportmailet |

## Nya beteenden utan legacy-motsvarighet

- **Ogiltiga arbetstider** (slut före start) flaggas "Behöver rättas" i
  veckovyn, bidrar med 0 h till veckototalen och **blockerar rapportflödet
  server-side**: preview omdirigeras till veckovyn och
  `ReportService::submitReport` vägrar med reason `invalid` — kan inte
  kringgås via URL/POST. Godkända rader (`is_pending = 2`) flaggas inte
  (de är låsta och kan inte rättas). "Rätta pass" länkar till befintliga
  jobbsidans tidsformulär.
  **OBS: 0 timmar (start == slut) är ett giltigt läge** — det är etablerad
  praxis i legacy-datan för t.ex. avbokade städningar (ofta med
  `old_hours` kvar som ursprungstimmar). Sådana pass visas med 0 timmar,
  behåller sin vanliga rapportstatus och kan skickas in; tidsformuläret
  tillåter start == slut för att nolla ett pass.

## Medvetet bevarade legacy-beteenden

- ~~Omskick av pending-vecka~~ **ÄNDRAT 2026-09-14:** legacy tillät omskick
  av `is_pending = 1`-veckor; nya appen låser inskickade pass helt —
  endast rena utkastveckor (alla rader 0) kan skickas, blandade veckor
  blockeras, och timjustering markerar inte längre raden som inskickad.
- `markPending` rör inte `modified` (legacy-paritet, `AdminDB.class.php:984`).
- `old_hours` sätts vid första justeringen och bevaras vid efterföljande
  (`Reservation.class.php:1218`); rapporten visar "nya (bokade)".
- Rapporten commitas före mailet; mailfel rullar inte tillbaka statusen
  (`Admin.class.php:332-340`) — men loggas och flaggas i UI.
