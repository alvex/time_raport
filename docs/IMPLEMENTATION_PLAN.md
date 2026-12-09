# IMPLEMENTATION_PLAN — status och verifiering

## FAS 1 — Analys ✅ (2026-09-13)

Reverse engineering av scheduledev (login/session/veckofråga/timberäkning/
rapportflöde/godkännande), full databaskarta, InvoicesDev-impact,
miljöinventering (PHP 8.1.25 / MariaDB 10.4 / levande DB = fresh_bokning i
nya XAMPP). Resultat: docs/DATABASE.md, docs/LEGACY_MAPPING.md.

## FAS 2 — Grund ✅

- [x] Skelett: front controller, `?page=`-routing, whitelist, felhantering
- [x] 404-vy, 403 på `app/`+`config/` direktåtkomst, forcerat fel → svensk felsida + loggrad
- [x] **Charset-grind** (`scripts/charset_check.php`): latin1 = RAW MATCH för
      alla provtyper; `View::text()` normaliserar korrekt. Beslut i DATABASE.md.
- [x] Database/Session/Csrf/Auth/rate-limit + login/logout
- [x] HTTP-verifierat: POST utan CSRF → 403; fel lösenord ×5 → enhetligt fel;
      försök 6 → lockout; oautentiserad `?page=dashboard` → 302 till login
- [x] Datakontroller: 15 aktiva anställda, inga dubblett-e-postadresser,
      timezone-värden är hela timmar (0/1)

## FAS 3 — Schema ✅

- [x] Repositories + Services + TimeFormatter
- [x] `scripts/parity_check.php`: unit-asserts (offsetmatte, midnatts-wrap,
      timformat, ISO-veckor inkl. 2026-W53→2027-W01 och 2026-W01→2025-W52) +
      live-veckolista (verifierad för Katya Gruz 2026-W37: 3 jobb, 11 h,
      korrekt avkodad svenska)
- [x] Dashboard, veckovy, jobbdetalj, timjusteringsformulär
- [x] CLI-smoke-render av samtliga vyer utan fel

## FAS 4 — Tidrapport ✅

- [x] Preview → bekräfta (tvåstegsknapp) → submit → historik (12 veckor)
- [x] Skrivtest mot offerbokning (Alvaro `sc14f38cc5bdc922`, 2012-W40,
      exakt före-tillstånd återställt efteråt) — samtliga PASS:
      fel machid = 0 rader; timjustering skriver tider+`is_pending=1` och
      bevarar `old_hours`; submit ok + mail till `storage/mail/`; **(ändrat
      2026-09-14: omskick av inskickad vecka nekas numera — se
      DATABASE.md:s låsningsregel och locking-testsviten)**; godkänd rad
      kan inte tidjusteras; återställning byte-exakt
- [x] Rapportmail verifierat: ämne "\<Namn\> Tid Redovisning!", tabell med
      datum/kund/adress/tid/timmar "3 (4)"/kommentar/total

## FAS 5 — Härdning + docs ✅

- [x] Säkerhetschecklista (SECURITY.md) genomgången mot koden
- [x] Dokumentation skriven
- [ ] **Användarsteg:** logga in med riktiga anställd-uppgifter och gå igenom
      flödet i browser (särskilt: visade tider = legacys visade tider för en
      anställd med `timezone=1`)
- [ ] **Användarsteg:** aktivera `mail_mode='mail'` först efter SMTP-test

## FAS 6 — Check-in/check-out ⏸ (byggs EJ utan godkännande)

Endast förslag i ARCHITECTURE.md (`resource_time_entries`, SQL märkt
"KÖR INTE UTAN GODKÄNNANDE"). Planerad tid röres aldrig; server-timestamps;
ingen GPS. **Ej aktiverad av FAS 7.**

## FAS 7 — Adminmodul och godkännande av tidrapporter ✅ (2026-12-09)

Administratörer hanterar hela godkännandeflödet direkt i TimeRapport i
stället för `scheduledev admin.php?tool=approval`.

- [x] Legacy-analys av godkännandet: `reserve.php:175` (`fn=approve`) →
      `Reservation::approve_res` → `ResDB::approve_res`
      (lib/db/ResDB.class.php:492-510): `UPDATE … SET is_pending = 2
      WHERE resid = ?` — ENDAST `is_pending` skrivs. Admin-identifiering:
      `cal_login.is_admin = 1` (lib/User.class.php:77) eller
      adminEmail-match (lib/Auth.class.php:209).
- [x] Admin-login: `Auth::attempt` + `ResourceRepository::findAdminByEmail`
      (`is_admin = 1`, dublettskydd). adminEmail-fallbacken och
      `$_SESSION['resources']`-bakdörren är MEDVETET inte replikerade
      (se LEGACY_MAPPING.md). Verifierat i dev-DB: 5 adminkonton,
      `info@hemfresh.se` finns dubbelt med `is_admin = 0`.
- [x] Central rollgrind i `index.php` (`'admin'`-routes); anställd på
      admin-route → 403 + loggrad; admin utan anställd-identitet
      omdirigeras från anställdsidorna.
- [x] `ApprovalRepository::approveOne`: härdad legacy-mutation
      `is_pending = 2 WHERE resid = ? AND machid = ? AND is_pending = 1`
      (atomär per sats på MyISAM; godkända/utkast matchar 0 rader).
- [x] Staleness-fingerprints (rad + grupp) i `ApprovalService`:
      ändringar i NÅGOT av systemen mellan granskning och POST ⇒
      godkännandet nekas med "underlaget har ändrats".
- [x] Admin-dashboard (`?page=admin`): kö-statistik (anställda/veckor/
      pass/timmar som väntar), månadens rapporterade/godkända timmar,
      justerade pass, ej rapporterat förra veckan, äldre väntande veckor.
- [x] Rapportöversikt (`admin_reports`): gruppering per anställd+ISO-vecka,
      sök/filter (anställd, vecka, datumintervall, status, avvikelse),
      sortering, bulkgodkännande av markerade rapporter.
- [x] Detaljvy (`admin_report`): per pass datum/kund/adress/tider/bokade/
      rapporterade/diff/kommentar/status, veckototaler, godkänn enskilt
      pass eller alla inskickade; utkast markerade och aldrig godkännbara.
      Tvåstegsbekräftelse (data-confirm) före alla godkännanden.
- [x] Historik (`admin_history`): godkända veckorapporter med filter.
- [x] Audit-logg `storage/logs/approval-YYYY-MM.log.php`
      (`App\Core\AuditLog`): admin, anställd, resid, gammal→ny status,
      utfall, ip. Inga lösenord/kunddata. Admin-logins loggas också.
- [x] i18n: admin-UI på sv/es/ru med bibehållen nyckelparitet
      (`scripts/lang_check.php` PASS).
- [x] Rollmedveten navigering: adminmeny (Översikt/Rapporter/Historik) i
      bottennavigeringen + Hem/Översikt-knapp i toppfältet bredvid
      logotypen (`.topbar-home`; anställd → dashboard, admin → admin;
      aktiv startsida ifylld; endast ikon < 420 px). Logotypen länkar
      till samma rollberoende startsida.
- [x] **Aktiv/inaktiv-filtrering (2026-12-09):** adminöversikt +
      `admin_reports` visar som standard endast aktiva anställda
      (`cal_resources.status = 'a'`, server-side i repositoryt). Ny vy
      `admin_reports_all` ("Alla inskickade tidrapporter", länkad från
      dashboarden): hela godkännandekön inkl. inaktiva anställda med
      diskret "Inaktiv"-markering, totalsummor (rapporter/pass/timmar)
      och retur till adminöversikten; samma controller/service/vy och
      samma filter/sortering/godkännande (ingen duplicering). Detalj-/
      godkännandevägen filtrerar aldrig på status ⇒ inaktivas inskickade
      veckor kan fortfarande godkännas; historiken inkluderar inaktiva.
      Verifierat mot dev-datan: 618 väntande pass/10 aktiva i
      standardvyn; 1 469 pass/44 anställda (226 inaktiva veckogrupper) i
      alla-vyn; fingerprint kö-vy ↔ detaljvy konsistent; nya routen
      rollgrindad (anställd → 403); 22/22 kontroller PASS +
      lang-/parity-/approval-sviterna gröna.
- [x] **30-dagarsfönster på adminöversikten (2026-12-09):** översiktens
      kö-räknare och "äldre veckor"-listan omfattar endast väntande
      uppdrag med `start_date` inom de senaste 30 dagarna
      (`ApprovalService::QUEUE_WINDOW_DAYS`), rullande gräns från
      midnatt Europe/Stockholm; server-side i
      `ApprovalRepository::findAllPending(..., $minStartTs)`. Diskret
      informationstext på översikten (sv/es/ru). Äldre väntande
      rapporter nås oförändrat via "Alla inskickade tidrapporter" och
      kan fortfarande godkännas; inget raderas/ändras/autogodkänns.
      Verifierat: facit-SQL ↔ repo ↔ dashboardräknare, äldre rader
      exkluderade ur översikten men kvar i alla-vyn (1 454 st i
      dev-datan), weekDetail för gammal vecka fungerar, 11/11
      kontroller PASS + tidigare sviter gröna. Obs: i dev-datan är
      samtliga väntande uppdrag äldre än 30 dagar, så översiktens kö är
      tom där tills nya rapporter skickas in.
- [x] **Veckonavigering (2026-12-09):** "‹ Föregående vecka · Vecka N ·
      intervall · Nästa vecka ›" under adminöversiktens rubrik (länkar
      till rapportvyn för vald vecka) och i rapportvyerna vid aktivt
      veckofilter (bläddring vecka för vecka med bevarade filter +
      "Till denna vecka"-genväg). Ny partial `partials/week_nav.php`,
      `ApprovalService::weekNav()`, CSS `.hf-weeknav` (endast pilar på
      smala skärmar), nycklar sv/es/ru. Verifierat: 16/16 kontroller
      PASS (inkl. årsgräns 2026-W01 → 2025-W53) + tidigare sviter
      gröna.
- [x] Verifiering `scripts/approval_check.php`: logiktester PASS
      (statushärledning, fingerprints, gruppering, timmatematik,
      årsskiftesvecka 2026-W53). Rollgrind verifierad mot riktiga
      `index.php` (anställd → 403 på alla admin-routes; oautentiserad →
      login; postOnly). CLI-smoke-render av alla adminvyer mot riktig
      data (486 äldre väntande veckorapporter i dev-datan).
- [ ] **Användarsteg:** kör skrivtesterna:
      `C:\xampp\php\php.exe -d zend.assertions=1 scripts\approval_check.php --write`
      (testar mot EN gammal utkastbokning och återställer byte-exakt;
      kördes inte automatiskt eftersom skrivning mot delad DB kräver
      ditt godkännande).
- [ ] **Användarsteg:** logga in med riktigt adminkonto (t.ex.
      barbara@hemfresh.se) och godkänn en riktig vecka; kontrollera att
      statusen syns i scheduledev (gamla miljön) och att fakturaunderlaget
      i InvoicesDev är oförändrat.

## Kvarstående verifiering att göra med riktig användare

1. Login med riktigt konto (ingen aktiv anställd har defaultlösenordet, och
   appen får inte skriva i `cal_login` — därför kan lyckad-login bara testas
   med riktiga uppgifter).
2. Visuell mobilkontroll 360–430 px.
3. En riktig veckas submit + godkännande i scheduledev-admin (gamla miljön)
   → historiken visar Godkänd.
4. InvoicesDev-spot-check efter submit (fakturatimmar oförändrade).

## Kommandon

```
C:\xampp\php\php.exe scripts\charset_check.php
C:\xampp\php\php.exe -d zend.assertions=1 scripts\parity_check.php <machid|namn> [2026-W37]
```
