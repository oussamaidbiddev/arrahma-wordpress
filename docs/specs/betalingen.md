# Betalingen via het platform — verkenning

Opgeschreven 2026-10-10 naar aanleiding van de vraag "wat kan er met betalen via deze site".
**Nog niets gebouwd.** Dit document legt vast wat er nu is, welke routes er zijn en welke
beslissingen eerst genomen moeten worden.

## Wat er nu al is

| Wat | Waar |
|---|---|
| IBAN en naam rekeninghouder | inschrijfformulier, verplicht; kolommen `rekeningnummer` / `naam_rekeninghouder` |
| Betaalwijze (maandelijks / jaarlijks) | kolom `betaalwijze`, `arrahma_betaalwijze_labels()` |
| Akkoord op automatische incasso | vinkje `akkoord_betaling` op het formulier |
| Bedragen | **hard gecodeerd in de JS van `index.html`**: € 30 eerste kind, € 27,50 ieder volgend kind, € 20 jongeren/volwassenen, € 200 per jaar |
| Zin over de incasso in e-mails | `arrahma_incasso_zin()` → `{incasso}` |

Het systeem **int niets en registreert geen betalingen**. De penningmeester exporteert de
inschrijvingen en doet de incasso in de bankomgeving. Het gat is dus niet "we kunnen niet innen",
maar: *nergens in het systeem staat wie betaald heeft*.

## Routes

| # | Route | Wat het is | Kosten | Werk |
|---|---|---|---|---|
| 1 | **Alleen administratie** | Periodetabel (leerling × periode: bedrag, status, notitie), afvinken of inlezen van het bankafschrift; eventueel een SEPA-incassobestand (pain.008) genereren om in internetbankieren te uploaden | geen | middel |
| 2 | **PSP met doorlopende machtiging (Mollie)** | Eerste betaling/€ 0,01 via iDEAL zet een mandaat; daarna automatische incasso per periode, status via webhook | ± € 0,25–0,35 per incasso (tarieven checken) | groot |
| 3 | **Betaalverzoeken per periode** | Per periode een betaallink of betalingskenmerk per gezin; status via webhook of door het bankafschrift te matchen | PSP: ± € 0,29 per iDEAL-betaling · bankkenmerk: geen | middel-groot |
| 4 | WooCommerce + subscriptions | Tweede systeem met eigen klantadministratie | licenties | groot, afgeraden |

**Route 3 bevat route 1.** Een betaalverzoek heeft een administratie nodig die zegt wie wat over
welke periode verschuldigd is; de link is daar de bovenlaag op. Kiezen voor 3 slaat het werk van 1
dus niet over.

## Hoe route 3 in dit systeem zou passen

- **Periodetabel**: rij per inschrijving per periode — bedrag, vervaldatum, status
  (open / betaald / mislukt / vrijgesteld), kenmerk, tijdstempels. De gezinskorting verhuist van de
  JS in het formulier naar de server.
- **Versturen gaat via de bestaande e-mailmachine.** Teksten, doelgroepfilter, batches en het
  verzendlog bestaan al; een betaalronde is een nieuwe variabele (`{betaallink}` / `{betaalknop}`),
  per ontvanger ingevuld zoals `{ouderavond_link}` dat nu doet. Geen nieuw verzendscherm nodig.
- **Webhook**: de plugin heeft al REST-routes onder `arrahma/v1` (zie `register_rest_route`), dus de
  terugmelding van de PSP is een bekend patroon.
- **Scherm voor de penningmeester**: per periode wie betaald heeft, totalen, en een herinneringsronde
  naar alleen de openstaande.

### Twee smaken

- **Met PSP (Mollie)**: automatisch, maar een rekening op naam van de vereniging (KvK, bankrekening,
  identificatie bestuursleden) en kosten per transactie.
- **Met betalingskenmerk**: ieder gezin een uniek kenmerk, overboeking, en het systeem matcht het
  bankafschrift (CSV/MT940). Geen kosten, geen derde partij met ledengegevens, wel één importactie
  per periode en af en toe handmatig uitzoekwerk.

## Aandachtspunten, ongeacht de route

- **Machtiging.** Een geldige incasso heeft een uniek machtigingskenmerk, ondertekendatum en het
  incassant-ID nodig, plus vooraankondiging (bedrag en datum) en de terugboektermijn van 8 weken.
  Het systeem bewaart vandaag géén machtigingskenmerk.
- **IBAN's staan nu plat in de database** en gaan via `{gegevens}` mee in de bevestigingsmail (al
  bekend als open punt in `bewerkbare-emails.md`). Bij betaalverzoeken is de IBAN niet meer nodig en
  kan het veld van het formulier af — dat lost dit punt in één klap op.
- **Rechten.** Betaalstatus hoort bij een penningmeesterrol, niet bij de coördinatoren: op /docenten
  zijn bankgegevens juist bewust verborgen.
- **Beleid, geen techniek**: instappen halverwege het jaar, tussentijds stoppen, de gezinskorting als
  één kind stopt, en wat er gebeurt na een mislukte inning.
- **Ritme.** Zonder machtiging is iedere periode een herinneringsronde. Per maand betekent twaalf
  rondes per jaar; per termijn (3×) of per jaar is beter vol te houden.

## Nog te beslissen

1. PSP (Mollie) of betalingskenmerk met bankafschrift?
2. Periode: maand, termijn of jaar?
3. Overgang: blijven de huidige incassogezinnen op incasso (twee sporen naast elkaar) of gaat
   iedereen in één keer over op betaalverzoeken?

Daarna is de eerste bouwstap in alle gevallen dezelfde: de periodetabel en het scherm voor de
penningmeester. De linklaag komt daar bovenop.
