# HemFresh TimeRapport

Fristående, mobilanpassad webbapp för anställdas veckoschema och
tidrapportering samt administratörers godkännande av tidrapporterna.
Ersätter det anställd-vända flödet och admin-godkännandet i legacy
`scheduledev` men återanvänder samma databas (`fresh_bokning`) utan
schemaändringar.

- **URL:** http://localhost/time_raportDev/
- **Admin:** http://localhost/time_raportDev/index.php?page=admin
  (konton med `cal_login.is_admin = 1`; adminmeny och Översikt-knapp
  visas automatiskt efter login)
- **Miljö:** PHP 8.1 (XAMPP), MariaDB 10.4, inga beroenden/byggsteg
- **Anställd-flöde:** Login → Dashboard → Veckoschema → Jobbdetalj
  (justera tider) → Tidrapport-preview → Skicka för godkännande → Historik
- **Admin-flöde (FAS 7):** Login → Adminöversikt → Tidrapporter
  (per anställd+vecka, filter/sök) → Detaljvy → Godkänn pass/vecka/
  markerade → Historik. Statusmaskinen (`is_pending`) delas med
  scheduledev, så godkännanden syns omedelbart i båda systemen;
  godkännande går fortfarande att göra även i scheduledevs admin.
  Standardvyerna visar endast **aktiva** anställda, och adminöversiktens
  kö-siffror endast uppdrag från de senaste **30 dagarna** (rullande,
  Europe/Stockholm). Länken "Alla inskickade tidrapporter" på
  adminöversikten öppnar hela godkännandekön utan datumgräns, inkl.
  inaktiva anställda (markerade "Inaktiv") — äldre och inaktivas
  inskickade veckor kan fortfarande godkännas där.

## Kom igång

1. Kopiera `config/config.example.php` → `config/config.php` vid behov
   (defaults matchar lokal XAMPP).
2. Öppna http://localhost/time_raportDev/ och logga in med anställdens
   e-post + lösenord (samma konton som i scheduledev). Admin loggar in
   på samma sida och hamnar på adminöversikten.
3. Rapportmail hamnar i `storage/mail/` tills `mail_mode` sätts till `'mail'`.
4. Audit-logg för godkännanden: `storage/logs/approval-YYYY-MM.log.php`.

## Dokumentation

| Fil | Innehåll |
|---|---|
| `docs/ARCHITECTURE.md` | Lager, routing, roller/adminmodul, navigering, framtida check-in/out-förslag |
| `docs/LEGACY_MAPPING.md` | Exakt mappning legacy-fil:rad → ny kod (inkl. godkännandet), medvetna avvikelser |
| `docs/DATABASE.md` | Tabeller, is_pending-statusmaskin, appens tre tillåtna skrivningar, charset- och hourOffset-bevis |
| `docs/SECURITY.md` | Skyddsmatris (inkl. rollgrind, godkännandeskydd, audit-logg), lösenordsmigreringsförslag |
| `docs/I18N.md` | Språkmodulen (sv/es/ru), nyckelparitet, adminnycklar |
| `docs/IMPLEMENTATION_PLAN.md` | Fasstatus t.o.m. FAS 7, verifieringar, kvarstående användarsteg |

## Verifieringsscript (CLI)

```
C:\xampp\php\php.exe scripts\charset_check.php
C:\xampp\php\php.exe -d zend.assertions=1 scripts\parity_check.php <machid|namn> [2026-W37]
C:\xampp\php\php.exe scripts\lang_check.php
C:\xampp\php\php.exe -d zend.assertions=1 scripts\approval_check.php           (read-only)
C:\xampp\php\php.exe -d zend.assertions=1 scripts\approval_check.php --write   (skrivtest mot EN gammal bokning, återställs byte-exakt)
```
