# Signup form guardrails

Resolved via grilling on 2026-07-31. No wayfinder map — fully specified, small enough for one implementation session.

**Status: built 2026-08-02, hardened 2026-08-02.** Capacity cap: new public `GET /wp-json/arrahma/v1/rooster-counts` endpoint (`arrahma_get_rooster_counts()`) + client-side fetch/apply in `index.html` (`fetchRoosterCounts()`/`applyRoosterCounts()`), disabling full radio cards/options with a "Vol" badge. Age guard: `ageFromDutchDate()` wired into single-mode step 2 validation (Kinderen category only) and bulk mode's `validateChildren()` (always). Verified in-browser: capacity disabling + Vol badge render correctly, age boundaries (6/11/12) compute correctly including same-day-birthday edge cases, non-Kinderen categories correctly skip the age check.

**Update:** the capacity cap's "client-side only" scope call was revisited the same day — real usage surfaced the exact race condition the original note flagged ("revisit if bypass turns out to matter in practice"), plus an unrelated bug where the generic card-click handler bypassed the native `disabled` state entirely (any radio card, not just rooster, could be force-selected via click regardless of its disabled attribute — fixed for all radio-card groups). **Capacity is now also server-side enforced**: both `arrahma_handle_submission()` and `arrahma_handle_bulk_submission()` re-check the DB count against `ARRAHMA_ROOSTER_CAP` immediately before insert (bulk mode pre-validates *all* requested slots across every child before inserting any of them, avoiding a half-inserted family). A full slot returns `WP_Error('rooster_full', ..., ['status' => 409, 'rooster' => $value])`, which the frontend detects and reacts to by clearing the stale selection, invalidating and refetching the cached counts, and navigating back to the Lesdagen/Kinderen step with an explanatory alert. The age guard remains client-side only, unchanged, per original scope.

**Not yet tested against a live WordPress instance** — no PHP interpreter available in this environment, so all PHP (including the new server-side capacity checks) was only verified by structural/static checks (brace balance, function cross-references) and by mocking the fetch layer in-browser to simulate the 409 response — not executed against a real WordPress + MySQL stack.

## Het formulier komt sinds 1.24.0 uit de plugin

Tot 1.24.0 stond het formulier als losse HTML in `index.html` en werd het met de hand in een
Elementor-HTML-widget geplakt. Nu is het de shortcode **`[arrahma_inschrijven]`**, net als het
docentenportaal:

| | |
|---|---|
| `arrahma_inschrijven_shortcode()` | zet stijl, opmaak, configuratie en script achter elkaar; zet `DONOTCACHEPAGE` |
| `arrahma_form_css()` · `arrahma_form_html()` · `arrahma_form_js()` | de drie blokken uit `index.html`, letterlijk overgenomen in nowdocs |
| `arrahma_form_config()` | `window.ARRAHMA_FORM` met endpoints, lesgroepen, lesblokken, capaciteiten, prijzen, reglementen en de toegangsparameter |

- **Eén bron van waarheid.** `GROEPEN`, `KINDEREN_ROOSTERS`, `ROOSTER_CAP`, `GROEP_CAP`,
  `TOEGANG_PARAM`, de prijzen en de reglement-URL's stonden in de JS én in PHP. Ze komen nu alleen
  uit PHP; de prijzen en reglementen zijn constanten (`ARRAHMA_PRIJS_*`, `ARRAHMA_REGLEMENT_*`).
- **Endpoints zijn relatief** (`rest_url()`) in plaats van drie hard ingetypte
  `https://www.vereniging-arrahma.nl/...`-adressen. Daardoor werkt het formulier ook op een testsite.
- **Eigen lessen staan er niet in**: `arrahma_form_config()` geeft alleen `arrahma_groepen()` door,
  en de publieke endpoints laten eigen lessen weg.
- **Zetten op de site**: maak van de inschrijfpagina een pagina met alleen `[arrahma_inschrijven]`.
  Zolang de oude HTML-widget er staat, blijft die gelden — de overstap is dus omkeerbaar.
- `index.html` blijft voorlopig in de repo als referentie van de overzetting en gaat eruit zodra de
  live pagina op de shortcode staat.

Gecontroleerd door de gerenderde pagina regel voor regel naast `index.html` te leggen: de CSS is
gelijk, de opmaak verschilt alleen waar WordPress `&` als `&#038;` schrijft (zelfde weergave), en in
de JS alleen de bovenstaande constanten.

## Het rooster komt uit de plugin (1.28.0)

De lesblokken voor kinderen en de drie kinderniveaus stonden tot 1.28.0 letterlijk in de opmaak van
het formulier — en de niveautitels en -toelichtingen voor de lesgroepen nog een tweede keer als
`NIVEAU_TITEL` / `NIVEAU_OMSCHRIJVING` in de JS. Nu komt alles uit het configblok:

| config | bron in PHP | gebruikt voor |
|---|---|---|
| `kinderenBlokken` | `arrahma_kinderen_blokken( false )` | de lesdagenkaarten van stap 4 en de keuzelijst in de gezinsinschrijving |
| `niveausKinderen` | `arrahma_kinderen_niveaus()` | de drie niveaukaarten van stap 3 en de niveaulijst in de gezinsinschrijving |
| `niveaus` | `arrahma_niveau_labels()` + `arrahma_niveau_omschrijvingen()` | titel en toelichting op de lesgroepkaarten |

`renderKinderenBlokken()` en `renderKinderenNiveaus()` tekenen de kaarten, naar het model van
`renderGroepen()` en `renderEigenLessen()`. Ze draaien aan het begin van `initFormMode()`, vóór de
fetch: de gegevens komen uit het configblok, dus een mislukte `/form-mode` laat het formulier niet
zonder keuzes achter.

**Luisteraars zijn gedelegeerd.** De keuzekaarten van stap 3 en 4 worden nu getekend, dus
luisteraars die bij het laden aan de kaarten hingen misten ze. Eén gedelegeerde `change`- en
`click`-handler op `document` vervangt de drie blokken die er stonden; `FOUTMELDING_BIJ_VELD`
koppelt het radioveld aan zijn foutregel.

**Gearchiveerd telt niet mee.** `arrahma_form_config()` vraagt `arrahma_kinderen_blokken( false )`
en `arrahma_groepen( false )`, dus een gearchiveerd blok of een gearchiveerde groep bestaat voor de
bezoeker niet — ook niet als er nog een oude status voor opgeslagen staat.

## Stappen per les (1.25.0)

De stappenreeks volgt nu de keuze in stap 1 in plaats van een vaste 1–5:

| keuze | stappen |
|---|---|
| Kinderen | Voor wie · Niveau · Lesdagen · Gegevens · Akkoord |
| Broeders / Zusters | Voor wie · Niveau & lesmoment · Gegevens · Akkoord |
| Eigen les | Voor wie · Gegevens · Akkoord |

`stappenReeks()` levert die lijst, `volgendeStap()` / `vorigeStap()` lopen hem af en
`tekenVoortgang()` tekent de bolletjes eruit (genummerd 1…n, met de staplabels). De knoppen
verwijzen niet meer naar vaste stapnummers.

**Eigen lessen op het formulier.** Per les stelt het bestuur in: zichtbaar voor iedereen, alleen via
een toegangslink (`?toegang=<code>`, zelfde mechaniek als lesgroep Niveau 5; sinds 1.33.0 een
willekeurige code per les, zie `jongeren-volwassenen-lessen.md`) of helemaal niet.
Dat vertaalt naar de bestaande slotstatussen `open` / `op_uitnodiging` / `verborgen`, dus de
bestaande grendels (`arrahma_slot_accepts_signups()`) gelden onveranderd. Zichtbare lessen komen als
extra kaarten onder de vijf doelgroepen (`renderEigenLessen()`), met waarde `eigen:<sleutel>`.

**Velden volgen de les.** Het veldprofiel uit 1.23.0 bepaalt welke velden in stap 4 staan én welke
verplicht zijn; `lesVraagt()` is de enige bron daarvoor. De server doet hetzelfde:
`arrahma_handle_submission()` negeert velden die de les niet vraagt, laat een e-mailadres weg als de
les er niet om vraagt, en bewaart geen niveau.

**Gratis of betaald.** Een les met een leeg bedrag kent geen prijsblok, geen betaalwijze, geen
bankgegevens en geen incasso-akkoord; privacy en reglement blijven staan. De server slaat
bankgegevens van een gratis les niet op, ook niet als ze toch meegestuurd worden. Een betaalde eigen
les kent alleen een maandbedrag — het jaartarief hoort bij het Arabisch onderwijs. Per les kan een
eigen reglement-URL worden ingesteld; anders geldt het algemene.

**E-mails.** `{incasso}` is leeg bij een gratis les (`arrahma_incasso_voor_rijen()`), en de
ingebouwde bevestigingsteksten zetten die zin tussen `[als incasso]…[/als incasso]` zodat de alinea
wegvalt. `{gegevens}` toont dan ook geen bankregels en het kopje heet alleen "Contact, adres".

**Meegenomen bug**: `dutchDateToISO()` liep stuk op een leeg geboortedatumveld (destructuring van
een mislukte match), waardoor het verzenden stilviel bij een les die niet om een geboortedatum
vraagt. Geeft nu een lege tekst terug.

## Scope

Two independent guardrails on the enrollment form (`index.html` + `arrahma-inschrijvingen.php`):

1. **Capacity cap** — disable a Lesdagen/rooster slot once it has 30 enrollments.
2. **Age guard** — reject signups for children outside the 6–11 age range on the Kinderen category.

Both are **client-side only** (JS). No server-side (PHP) enforcement in this pass — a deliberate scope choice, not an oversight; revisit if bypass turns out to matter in practice.

## 1. Capacity cap

- **Cap:** 30 enrollments per `rooster` value (`za_zo_blok1`, `za_zo_blok2`, `za_zo_blok3`, `ma_wo`, `di_do`).
- **Counting rule:** count *all* rows with that rooster value, regardless of `status` (nieuw/verwerkt/afgewezen all count). No status filtering.
- **Scope:** applies everywhere the rooster field appears — single-mode step 4 "Lesdagen" (already Kinderen-only) and bulk mode's per-child rooster `<select>` (bulk mode is already Kinderen-only).
- **Data source:** needs a new **public GET REST endpoint** (e.g. `GET /wp-json/arrahma/v1/rooster-counts`) returning `{ rooster_value: count }` for all 5 slots. Mirrors the existing POST endpoint's `permission_callback => __return_true` (public, unauthenticated) since it's called from the embedded public form.
- **Fetch timing:** fetch once, when the category "Kinderen" is selected on step 1 (or when bulk mode is entered). Cache for the rest of that form session — no polling, no refetch on step re-entry.
- **UI when full:** the radio card / `<option>` stays **visible**, becomes disabled/unselectable, and gets a **"Vol"** (full) badge/label. Does not disappear from the list.

## 2. Age guard

- **Range:** reject if age < 6 or age > 11 (inclusive bounds: 6–11 allowed).
- **Reference date (updated 2026-08-17):** **calendar-year age**, not exact-date age — `age = currentYear - birthYear`, ignoring whether the birthday has happened yet this year. A child turning 6 anytime this year counts as 6 all year (was previously rejected until their actual birthday, which real families hit). Applied symmetrically to the upper bound too: a child turning 12 this year is excluded from Kinderen from January onward, not just after their birthday — kept for consistency (one rule, not two different age computations in the same check) and to avoid mid-year eligibility flips. Implemented as `ageThisYear()` in `index.html` (previously `ageFromDutchDate()`, which computed exact age).
- **Volgend jaar 6 (1.34.0):** Instellingen → Inschrijfformulier has a checkbox *Kinderen die volgend jaar 6 worden* (option `arrahma_kinderen_volgend_jaar`, default off). When on, the lower bound drops to calendar-year age 5 (a child born in the year that turns 6 next year), the upper bound stays 11. The plugin sends the bounds as `ARRAHMA_FORM.kinderLeeftijd {min, max, volgendJaar}`; the form texts marked `data-kind-leeftijd` then read "6 t/m 11 jaar (of 6 in <volgend jaar>)". The check is client-side only, as before.
- **Open niveaus kinderen (1.34.0):** Instellingen → Inschrijfformulier → *Niveaus kinderen* has a checkbox per children's level (instroom/basis/gevorderd). Unticked levels are stored in option `arrahma_kinderniveaus_dicht` (list of closed levels; missing/empty = all open, so a new level starts open). The form only receives open levels (`ARRAHMA_FORM.niveausKinderen`, used by both the single-signup cards and the bulk per-child select); with none open it shows "Op dit moment kun je je niet inschrijven op een niveau voor kinderen." **Enforced server-side:** a kinderen submission with a closed level gets `niveau_closed` (409), in the single handler and in the bulk handler before any child is inserted. Existing students on a closed level are untouched; admin screens still list all levels.
- **Scope:**
  - Single mode: only enforced when `selectedCategory === 'kinderen'`. Other categories (tieners, zusters 18+, broeders 18+) get no age check, same as today.
  - Bulk mode: always enforced (bulk mode is Kinderen-only by construction already).
- **Where to hook in:** the existing `geboortedatum` validation in step 2 (single mode, already masked `dd-mm-jjjj` text input with `dutchDateToISO()` conversion) and the per-child `geboortedatum` field in bulk mode's child-card validation.

## Not in scope

- No cleanup/flagging of existing over-age enrollments already in the database — prevention only.
- No server-side (PHP) enforcement of either guard in this pass.
- No live/polling refresh of capacity counts.
