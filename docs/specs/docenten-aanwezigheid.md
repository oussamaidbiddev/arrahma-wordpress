# Docentenportaal: aanwezigheid en notities

Status: **gebouwd in plugin 1.17.0** (2026-09-21), getest in de Docker-test-WordPress. Nog niet live.

## Doel

Docenten houden per les de aanwezigheid bij en schrijven korte notities over leerlingen, voor **alle
doelgroepen** (kinderen, jongeren, volwassenen). Het bestuur ziet alles. Afwezigen worden handmatig
door de vereniging benaderd; het systeem mailt ouders niet.

## Besluiten (gebruiker, 2026-09-21)

| Vraag | Besluit |
|---|---|
| Waar werken docenten? | Aparte pagina op de website (`/docenten`) achter de WordPress-login. Géén wp-admin. |
| Wat zien docenten? | Persoonsgegevens van leerling en contactpersoon. **Geen** bankgegevens of betaalwijze — tenzij hun account het vinkje *Mag betaalgegevens zien* heeft (sinds 1.22.0); dan staan rekeningnummer, naam rekeninghouder en betaalwijze op de leerlingpagina. Wijzigen en exporteren blijft ook dan aan het bestuur. |
| Wie is het bestuur? | Wie inlogt met een beheerdersaccount (`manage_options`). Geen aparte bestuursrol. |
| Wie maakt klassen? | Beheerders én **coördinatoren**: een docentaccount (mag gedeeld zijn) met de capability `arrahma_klassen_beheren`, aan te zetten per account in wp-admin. Zij regelen de klassen van hun eigen blokken op /docenten zelf. |
| Wie leest notities? | Alle docenten van die leerling en het bestuur. |
| Ouders bij afwezigheid | Handmatig; geen automatische mail. |
| Bewaren | Geen automatische verwijdering; export als CSV. Bewaartermijn bepaalt de vereniging zelf. |
| Klassen | Een blok/groep kan in klassen worden verdeeld; zonder klassen is het hele blok de klas. |
| Lesdata | Geen begin- of einddatum: de kalender loopt het hele jaar door, minus vakanties en uitzonderingen. |
| Oude lessen wijzigen | Mag, onbeperkt; elke wijziging legt vast wie en wanneer. |

## Hoe het werkt

### Toegang
- Rol **Docent** (`arrahma_docent`): alleen `read` + `arrahma_aanwezigheid`. Aangemaakt bij de
  versie-update (`arrahma_registreer_docent_rol()` in `arrahma_create_table()`).
- Na inloggen naar `/docenten` (`login_redirect`); wp-admin stuurt terug naar `/docenten` (`admin_init` en
  `admin_page_access_denied`); geen admin-balk.
- Afscherming op de server: `arrahma_mag_eenheid()` en `arrahma_mag_leerling()` bij elke weergave,
  AJAX-opslag en notitie-actie, plus nonces. Uitgeschreven/afgewezen leerlingen zijn voor docenten onzichtbaar.

### Eenheden en klassen
- **Eenheid** = waar een docent aan hangt: een heel blok/groep (slot-sleutel uit `rooster`) of één klas
  (klas-id). `arrahma_eenheid()`, `arrahma_alle_eenheden()`, `arrahma_docent_eenheden()`.
- Klassen: optie `arrahma_klassen` = `{ klas_id: { slot, naam } }`; indeling in kolom `klas` op de
  inschrijving. Een docent van een klas ziet ook de leerlingen van dat blok die **nog niet in een klas**
  zitten, zodat niemand wordt overgeslagen.
- Verandert een leerling van blok, dan hoort de oude klas-id niet bij het nieuwe blok en staat hij daar
  automatisch bij "Nog niet in een klas".

### Lesdata (`arrahma_lesdag_info()`)
Volgorde: uitzondering voor die groep op die dag → weekdag uit de `dag`-tekst van de groep
("Zaterdag & zondag" = za + zo) → vakantie. Opties `arrahma_vakanties` en `arrahma_les_uitzonderingen`
(per groep: vervalt / extra).

**Vakantie per blok of groep blokken**: elke vakantie heeft `slots` (lijst blok-/groepsleutels); leeg =
alle groepen (zo blijven oude vakanties werken). In het beheer: "Alle groepen" of "Alleen gekozen
groepen", met per doelgroep een vinkje "— alles" om een hele groep blokken in één keer te kiezen.
Opgeslagen wordt de lijst blokken zelf, dus een blok dat later wordt toegevoegd valt er niet vanzelf onder.
`arrahma_vakantie_geldt()` en `arrahma_vakantie_bereik()` (leesbare omschrijving in de tabel).

### Docentenpagina — shortcode `[arrahma_docenten]`
Ontwerp: artifact "Arrahma Docentenportaal" (https://claude.ai/artifact/DoQz1myiiNQUiWGP4Ra99X).
Pagina-layout in WordPress: **Elementor Canvas** (geen header/footer van thema of Elementor).

| Scherm | URL-parameters | Inhoud |
|---|---|---|
| Inloggen | — | websitelogo (`ARRAHMA_LOGO_PAD` in uploads, filter `arrahma_docenten_logo_url`), WordPress-inlogformulier, "Ingelogd blijven" standaard uit |
| Mijn groepen | — | Kop met drie cijfers (lessen vandaag · niet ingevuld · groepen); filters **Alle · Niet ingevuld · Vandaag**; groepen per hoofdgroep (Kinderen, Broeders, Zusters) in inklapbare secties, één regel per groep ("Klas A · za & zo 09:00", volgende les, badge **Vandaag** / **N open** / **✓ bij**). Volgorde: vandaag, dan met open lessen, dan op volgende les. Tik: vandaag → les van vandaag; open → oudste open les; anders de groep. Bij meer dan 8 groepen gaan rustige secties dicht. Bestuur ziet klassen i.p.v. het hele blok (zoals in het maandoverzicht) en een knop naar het maandoverzicht. |
| Presentielijst | `eenheid`, `datum` | Lijst/Kalender-schakelaar, vorige/volgende les, voortgangsbalk en tellingen, per leerling een selectievakje plus vier ronde knoppen met eigen icoon (✓ klok envelop ✕) en de status in woorden, "Nog niet in een klas"-sectie. Opslaan per tik via `wp_ajax_arrahma_aanwezigheid`; nogmaals tikken wist; mislukt → rij rood met reden. |
| Presentielijst · bulk | — | "Alles selecteren" bovenaan; zodra er iets is aangevinkt verschijnt onderaan een balk met het aantal, "Selectie wissen" en de vier statussen + **Leegmaken**. Die zet de status voor alle gekozen leerlingen, één verzoek per leerling, en wist daarna de selectie. (Verving "Rest op aanwezig".) |
| Zoeken | `zoek=<tekst>` | Vanaf elk scherm: op de telefoon een rond loepje (44 px) rechts op de **titelregel**, vanaf 700 px een zoekveld op diezelfde regel (`arrahma_docenten_zoekveld()`). Bewust niet in de bovenste regel: daar staat op het beginscherm *Uitloggen*, en twee kleine knoppen naast elkaar in dezelfde hoek leidt tot ongewild afmelden. Uitloggen vraagt sindsdien ook om bevestiging. Zoekt op voornaam, achternaam of allebei (minstens `ARRAHMA_ZOEK_MIN` = 2 letters, maximaal `ARRAHMA_ZOEK_MAX` = 50 treffers). Per treffer: initialen, naam en waar hij les heeft — zijn klas plus het blok, of het blok als er geen klassen zijn. Resultaten gaan naar de leerlingpagina met `zoek=` erbij, zodat de terugknop daar *Zoeken* heet en naar dezelfde resultaten teruggaat. `arrahma_zoek_leerlingen()` haalt ruim op en filtert daarna met `arrahma_mag_leerling()`: een docent vindt alleen leerlingen uit zijn eigen eenheden en geen uitgeschrevene, het bestuur vindt iedereen. De router laat `leerling` vóór `zoek` gaan, anders zou een zoekresultaat weer het zoekscherm openen. |
| Zoekoverlay | — (JavaScript) | Tikken op het loepje of het zoekveld in de kop opent een overlay over de pagina, zoals Spotlight: invoerveld bovenin, resultaten eronder, donkere achtergrond. Tijdens het typen (220 ms wachttijd, vorig verzoek afgebroken) haalt `wp_ajax_arrahma_zoek` dezelfde regels op als het zoekscherm — beide gebruiken `arrahma_zoek_rijen_html()`, dus ze kunnen niet uit elkaar lopen. Nonce `arrahma_zoek`, `nocache_headers()`, en dezelfde rechtencontrole als de rest. Toetsenbord: ↑/↓ door de resultaten (`aria-activedescendant`), Enter opent de gemarkeerde leerling, Enter zonder markering gaat naar de volledige resultatenpagina, Esc sluit en zet de focus terug. Zonder JavaScript verandert er niets: het veld in de kop blijft een gewoon formulier naar `?zoek=`. |
| Beheer | `beheer=overzicht` | Alleen voor coördinatoren en bestuur (`arrahma_mag_beheer()`). Bovenaan één hoofdactie **Leerling toevoegen** (witte kaart, gouden rondje, pijl). Daaronder de kaart *Groepen*: per doelgroep een tussenkop en per blok dat dit account beheert (`arrahma_beheer_slots()`) één tikbare regel met naam en aantallen die naar de leerlingen gaat, plus rechts de rustige tekstlink **Klassen**. Onderaan de ingeklapte kaart **Exports**. Bereikbaar met de knop *Beheer* in de kop van Mijn groepen. |
| Leerlingen van een blok | `beheer=leerlingen`, `slot` | Alle inschrijvingen van dat blok, ook de uitgeschrevene (doorgestreept). Zoekveld (filtert op naam), vinkjes met "Alles selecteren", en zodra er iets is aangevinkt onderaan een balk met één keuzelijst **Verplaatsen naar…** (de andere blokken van dit account) plus **Verplaatsen** — actie `rooster_bulk`. Een verhuizing laat de klas van het oude blok los en respecteert de capaciteit van het doelblok. De hele regel is de knop naar het bewerkformulier (naam, niveau/klas, pijl; uitgeschreven doorgestreept met een badge) — geen losse knop per leerling. Bovenaan dezelfde hoofdactie **Leerling toevoegen** en een rustige link **Klassen beheren**. |
| Leerling bewerken | `beheer=leerling`, `id` (0 = nieuw, `slot` kiest het blok voor) | Formulier met leerling-, contact- en contactpersoongegevens, doelgroep, niveau, groep (alleen eigen blokken, met bezetting/capaciteit) en status. **Geen bankgegevens** — die blijven in wp-admin. Opslaan via `arrahma_verwerk_beheer_leerling_post()` (nonce per leerling-id) en de gedeelde `arrahma_sla_inschrijving_op()`. Een fout stuurt je terug naar hetzelfde formulier met je ingevulde waarden (transient `arrahma_beheer_form_<user>`). Verder **Uitschrijven** (status `uitgeschreven`, omkeerbaar met *Weer inschrijven*); definitief verwijderen kan alleen het bestuur in wp-admin. Toevoegen verstuurt geen e-mail. Opslaan zit in een meelopende balk onderaan; eronder een regel naar de leerlingpagina (aanwezigheid en notities) en als afsluiter de uitleg met een rode tekstknop *Leerling uitschrijven*. |
| Klassen beheren | `beheer=klassen`, `slot` | Alleen voor wie dat blok mag beheren (`arrahma_mag_klassen()`): klassen aanmaken, hernoemen en verwijderen. Leerlingen indelen gaat met hetzelfde selectiepatroon als de presentielijst: filters (Alle · Nog niet ingedeeld · per klas), vinkjes met "Alles selecteren" (alleen wat het filter toont), en onderaan een balk met één keuzelijst **Verplaatsen naar…** (inclusief "Uit de klas halen") plus de knop **Verplaatsen** — één keuzelijst in plaats van een knop per klas, zodat de balk even groot blijft bij 2 of bij 20 klassen. Actie `indeling_bulk`; alleen leerlingen van dat blok en klassen van dat blok worden geraakt. Zonder JavaScript blijft alles zichtbaar en werkt het formulier gewoon. Knop "Klassen beheren" staat in de kop van de presentielijst en de kalender, en op de beheerpagina (`van=beheer` laat de terugknop naar Beheer wijzen in plaats van naar de groep). Formulieren lopen via `arrahma_verwerk_beheer_post()` (nonce per blok) en hergebruiken `arrahma_klassen_actie()`, dezelfde logica als wp-admin. Een klasnaam mag binnen hetzelfde blok maar één keer voorkomen (`arrahma_klasnaam_bezet()`, hoofdletters en dubbele spaties tellen niet mee); in een ander blok mag dezelfde naam wel. Dat weigert meteen een dubbel verstuurde POST; daarnaast schakelt `arrahma_docenten_formulier_js()` de knop uit zodra een beheerformulier verstuurd is, zodat een dubbele tik op de telefoon geen tweede klas maakt. |
| Kalender | `eenheid`, `weergave=kalender`, `maand=JJJJ-MM` | maandraster; per lesdag compleet / deels / niet ingevuld / nog niet geweest, aantal afwezig; vakanties gearceerd met naam, vervallen les doorgestreept, extra les gelabeld, vandaag goud omrand; tik → presentielijst van die dag. |
| Leerling | `leerling`, `eenheid`, `zoek` | kop met initialen, bel- en mailknop (contactpersoon eerst), direct onder de kop een regel met **de klas van deze leerling** (of zijn blok) die naar die eenheid linkt — zo kom je vanuit een zoekresultaat in één tik bij de klas — daarna aanwezigheid (tellingen, strip laatste 8 lessen in letters, alle lessen), notities (toevoegen; eigen aanpassen/verwijderen, bestuur alles), contact & gegevens. Bankgegevens alleen met het recht *Mag betaalgegevens zien* (`arrahma_mag_betaalgegevens()`), onderaan dezelfde kaart en alleen als ze ingevuld zijn. |
| Maandoverzicht (alleen bestuur) | `bestuur=1`, `maand` | rij per groep/klas × kolom per dag, zelfde tekens als de kalender, vakantieband, vandaag getint; zijbalk: % lessen compleet, % aanwezig of te laat, niet ingevulde lessen, vaak afwezig zonder bericht. |

Lege toestanden zeggen waarom er niets staat en bieden de volgende stap (vakantie → volgende les, nog
niet begonnen, niet gekoppeld, geen leerlingen).

**Open lessen** (`arrahma_open_lessen()`): verstreken lessen van de afgelopen `ARRAHMA_OPEN_DAGEN` dagen die niet
compleet zijn, maar pas vanaf de eerste les waarvoor die groep ooit iets heeft ingevuld (`arrahma_eerste_lesdata()`).
Er is geen startdatum per groep; zo telt een groep die nog niet begonnen is niet als achterstand. Het maandoverzicht
(percentages en "Niet ingevuld") volgt dezelfde regel.

Voltooiing van een les (`arrahma_voltooiing()`): telt de leerlingen die nu op de lijst van die eenheid
staan (inclusief "nog niet in een klas") tegen de registraties van die dag.

Weergave: de pagina vult het hele scherm. Body-klasse `arr-docentenpagina` (via shortcode in de inhoud,
`_elementor_data` of de vastgelegde URL) plus `:has(.arr-doc)` halen padding, marges en maximale breedte
van Elementor-containers weg. Onder de kop staat alles in `.arr-hoofd`, met een breedte per scherm
(`--breedte`: lijst 960, overzicht 1040, kalender/leerling 1120, maandoverzicht 1480 px); de kop lijnt daarop uit.
Vanaf 700 px: statusknoppen met tekst, lijst en voortgang als kaarten. Vanaf 960 px: kop met de titel op een
eigen regel en daaronder schakelaar, lesnavigatie en knoppen in één rij (naast de titel liepen ze bij een lange
groepsnaam door de titel heen); Mijn groepen in twee kolommen; kalender met grotere dagen (incl. "12/20") en een
zijkolom met legenda; leerling in twee kolommen (aanwezigheid + contact links, notities rechts); inloggen als
gecentreerde kaart.

De beheerschermen gebruiken drie bouwstenen die het aantal knoppen laag houden: `.arr-hoofdactie`
(één duidelijke actie per scherm), `.arr-nav` (een hele regel als knop, met pijl) en `.arr-stil`
(tekstknop voor tweede-keus acties). Zelden gebruikte dingen staan in een `<details>`-kaart (`.arr-vouw`).
Lange formulieren krijgen een meelopende balk (`.arr-opslaanbalk`) met de primaire knop.

Huisstijl (`arrahma_docenten_css()`): Open Sans; Roboto Slab alleen voor datums en maandnamen; leisteen
`#263034`/`#323F44` voor koppen; goud `#DB9F30` voor hoofdacties en "vandaag"; statuskleuren groen / goud /
leisteen / rood, altijd samen met een icoon of letter. Lettertypen komen van de site zelf (geen Google-verzoek).
Alles afgeschermd onder `.arr-doc`. De pagina-URL wordt vastgelegd in optie `arrahma_docenten_url`.

### Eén leerling, meerdere lessen (1.30.0, fase 1)

De tabel `arrahma_inschrijvingen` mengde twee dingen: wie iemand is (naam, contact, adres, bank) en
wat iemand volgt (categorie, niveau, rooster, klas, status). Dat tweede was enkelvoudig, dus een
leerling met twee lessen werd een tweede keer ingeschreven — met twee id's, twee
aanwezigheidsgeschiedenissen en twee notitiedraden.

Sinds 1.30.0 staat "wat iemand volgt" in **`{prefix}arrahma_deelnames`**: één rij per
(leerling, rooster), met `niveau`, `klas`, `inschrijving_voor`, `status`, `groep_id` en
`datum_inschrijving`, en `UNIQUE (inschrijving_id, rooster)`. De leerlingrij blijft wie iemand is,
en `id` blijft de leerling-id — daarom hoefden `arrahma_aanwezigheid` en `arrahma_notities` niet
mee: die hingen al aan `inschrijving_id`, en de aanwezigheidstabel droeg zelf al een `rooster`.

- **Migratie**: `arrahma_vul_deelnames_aan()` geeft elke bestaande rij met een rooster één deelname.
  Idempotent (`INSERT IGNORE` op de unieke sleutel) en draait mee op de bestaande
  `plugins_loaded`-versiehaak. De lesvelden blijven op de leerlingrij staan maar worden niet meer
  gelezen of geschreven: dat is het vangnet voor wie de vorige pluginversie terugzet. Ze verdwijnen
  in een latere versie.
- **Lezen** gaat via `arrahma_deelnames_van()`, `arrahma_deelname()`, `arrahma_roosters_van()` en
  `arrahma_volgt_les()`. De lijsten (`arrahma_leerlingen_van_slot()` en de beheerlijst) joinen de
  twee tabellen en zetten de deelnamevelden ná `l.*`, zodat `$rij->rooster`, `->klas`, `->niveau`
  en `->status` blijven werken maar de waarde van díe les dragen.
- **Tellen** gebeurt op deelnames, niet op leerlingen: wie twee lessen volgt bezet in beide een
  plaats. De tellers joinen ook de leerlingtabel, zodat een deelname zonder leerling nergens
  meetelt — dan lopen de aantallen niet uiteen met de lijsten.
- **Eén statusregel.** `arrahma_actief_sql()` is nu de enige bron voor "telt deze deelname mee".
  Daarvóór stonden er vier varianten in de queries die elkaar tegenspraken; de capaciteitscheck bij
  het inschrijven telde afgewezen en uitgeschreven leerlingen zelfs mee. Dat doet hij niet meer.
- **Toegang** (`arrahma_mag_leerling()`, `arrahma_mag_leerling_beheren()`) kijkt langs álle
  deelnames, zodat de docent van de tweede les de leerling ook ziet.
- **De aanwezigheidsfout is dicht.** `arrahma_ajax_aanwezigheid()` nam het rooster van de
  leerlingrij; met twee lessen belandde "aanwezig" op lijst B dus op les A. Het rooster komt nu uit
  de eenheid waar de docent naar kijkt (`data-eenheid` op de presentielijst) en wordt getoetst tegen
  de deelnames. Hetzelfde voor het afmeldformulier, dat nu zijn rooster meestuurt.

### Meerdere lessen in de schermen (1.32.0, fase 3)

- **De les in beeld.** `arrahma_haal_inschrijving( $id, $rooster )` legt de lesvelden van één
  deelname over de leerlingrij: die van `$rooster` als de leerling die les volgt, anders de eerste
  actieve. De lesvelden op de leerlingrij zelf (sinds 1.30.0 stilgezet) worden nergens meer gelezen.
  `arrahma_leerling_les_in_beeld()` kiest op de leerlingpagina welke les: die van `?eenheid=`, anders
  de eerste die de bezoeker zelf geeft.
- **Leerlingpagina**: één regel per les bovenaan; aanwezigheid en afmeldingen gaan over de les in
  beeld, met een wisselaar als er meer zijn. Notities en contactgegevens horen bij de persoon.
- **Lessen beheren**: `arrahma_sla_deelname_op()` (toevoegen of niveau/status bijwerken; de doelgroep
  volgt uit de les via `arrahma_categorie_van_slot()`, capaciteit telt alleen als er een plaats bíj
  komt) en `arrahma_verwijder_deelname()` (weigert zolang er aanwezigheid op de les staat — dan is
  *uitgeschreven* de weg). In wp-admin staat onder het bewerkformulier een sectie *Lessen*; het
  formulier erboven gaat bij een bestaande leerling alleen nog over de persoon, anders zou opslaan
  de niet-getoonde lesvelden wissen. Op /docenten bewerkt het beheerscherm de leerling in de
  context van één les (`?slot=`), met een kaart *Lessen* en "uitschrijven uit deze les".
- **wp-admin-overzicht**: per leerling alle lessen met hun eigen status; snel de status zetten kan
  alleen bij één les. Filter en tellers gaan over les-inschrijvingen.
- **E-mail**: `arrahma_email_recipients()` levert één rij per les (voor `{lesmomenten}`) maar elke
  naam één keer; ook `arrahma_names_from_rows()` ontdubbelt op leerling.
- **Signaallijst**: per leerling én les, zodat absenties uit twee lessen niet worden opgeteld.
- **Exports**: de wp-admin-export geeft één regel per les met de persoonsgegevens herhaald; de
  aanwezigheidsexport haalt klas en doelgroep van de les van die regel; de notitie-export noemt alle
  lessen van de leerling.
- **Zoeken** toont alle lessen van een leerling, en "inactief" alleen als hij nergens meer actief is.

### Dubbele leerlingen samenvoegen (1.31.0, fase 2)

Scherm *Inschrijvingen → Dubbele leerlingen*, alleen voor beheerders. De plugin stelt voor, het
bestuur beslist per paar; er wordt nooit automatisch samengevoegd.

- **Voorstellen** (`arrahma_dubbel_kandidaten()`): dezelfde voor- en achternaam (genormaliseerd met
  `arrahma_klasnaam_sleutel()`, dus los van hoofdletters en dubbele spaties) én dezelfde
  geboortedatum. Ontbreekt de geboortedatum bij één van beide, dan dezelfde naam plus hetzelfde
  e-mailadres of telefoonnummer (`arrahma_telefoon_sleutel()`: alleen cijfers, +31 als 0). Twee
  verschillende geboortedata sluiten een paar altijd uit. Broertjes en zusjes delen het e-mailadres
  van de ouder, maar niet hun voornaam, dus die vallen buiten de voorstellen.
- **Handmatig vergelijken** met twee inschrijvingsnummers vangt paren op die de strenge regel mist,
  bijvoorbeeld door een tikfout in de naam.
- **Vergelijkscherm**: per persoonsveld (`arrahma_persoonsvelden()`) de twee waarden naast elkaar;
  bij verschil kies je welke blijft. Voorstel: de waarde van de blijvende inschrijving, behalve waar
  die leeg is. De oudste inschrijving blijft standaard bestaan; *Andersom* draait dat om.
- **Wat er gebeurt** staat vóór de knop (`arrahma_samenvoeg_overzicht()`): welke lessen meegaan,
  welke les ze allebei volgen (dan blijft die van de blijver en vervalt de andere), hoeveel
  aanwezigheidsregels en notities meegaan, en op welke dagen ze allebei ingevuld stonden — daar
  blijft de aanwezigheid van de blijver staan. Samenvoegen vraagt een vinkje en is onomkeerbaar.
- **Samenvoegen** (`arrahma_samenvoegen()`): in een transactie eerst de gekozen velden, dan
  deelnames, aanwezigheid en notities verhuizen, en pas als laatste de opgeslorpte leerlingrij weg.
  Elke samenvoeging komt in `arrahma_samenvoeg_log` (wie, wanneer, wat er verhuisde).
- **Geen dubbele**: een paar dat twee verschillende personen blijkt, markeer je in
  `arrahma_geen_dubbel`; het wordt dan niet meer voorgesteld.

### Vooraf afmelden (1.29.0)

Een ouder meldt een kind af voor een les die nog moet komen. Dat kan nu op twee plekken, allebei
voor docenten en bestuur (`arrahma_mag_leerling()`, zoals de rest van het portaal):

- **Presentielijst**: stap met de pijl vooruit naar een komende les. De lijst verschijnt in
  afmeldmodus — alleen *Afgemeld* werkt, de andere drie knoppen staan gestreept en uit met de reden
  in hun `title`. De voortgangsregel toont dan "N van M afgemeld" zonder balk, want op een les die
  nog niet geweest is valt niets "in te vullen".
- **Leerlingpagina**, kaart *Afmeldingen*: kies een komende lesdag uit de lijst en meld af; de
  vastgelegde afmeldingen staan eronder met *Ongedaan maken*. De lesdagen komen uit
  `arrahma_lesdata_in_periode()`, dus vakanties en vervallen lessen staan er niet tussen. Opzet als
  de notities: gewone POST, eigen nonce `arrahma_afmelding_<id>`, `template_redirect`, PRG.

**De regel staat op één plek**: `arrahma_aanwezigheid_bezwaar( $slot, $datum, $status )` geeft `null`
als het mag en anders de melding. Vandaag en eerder verandert er niets — alle vier de statussen
blijven werken. Vooruit is alleen `afgemeld` toegestaan (plus leeg, om in te trekken), tot
`ARRAHMA_AFMELD_DAGEN` (120) dagen. Aanwezig of te laat vooruit zetten is verzonnen data, en een
toekomstige *afwezig* zou de signaallijst "vaak afwezig zonder bericht" vervuilen.

**Vooraf herkennen zonder extra kolom**: `arrahma_zet_aanwezigheid()` zet `gewijzigd_op` bij elke
schrijfactie, dus `DATE(gewijzigd_op) < lesdatum` betekent "vooraf vastgelegd". Op de lesdag zelf
zegt de regel dan "Afgemeld — vooraf"; past iemand het die dag aan, dan vervalt de markering vanzelf.

**Vier telplekken filteren nu op vandaag**, anders zouden toekomstige rijen de cijfers verstoren:

| plek | waarom |
|---|---|
| `arrahma_eerste_lesdata()` | nam `MIN(lesdatum)` zonder bovengrens; één afmelding vooruit maakte die datum tot de start van een groep, waarna gemiste lessen uit *Nog in te vullen* en uit het maandoverzicht verdwenen |
| `arrahma_docenten_leerling_aanwezigheid()` | telde de toekomst mee in *Afgemeld* en in "laatste 8 lessen" |
| kalender en maandoverzicht | negeerden `$kaart` op komende dagen; nu tonen ze het aantal afmeldingen en zijn die dagen aanklikbaar |
| `arrahma_export_aanwezigheid_csv()` | "Export alles" had geen bovengrens en zette toekomstige rijen in de CSV alsof ze geweest waren |

Bewust níet aangepast: `arrahma_slot_aantal_aanwezigheid()` telt toekomstige rijen mee bij het
verwijderen van een groep — er hángt dan immers data aan, en de melding noemt het aantal.

### Het lesrooster is data (1.26.0–1.28.0)

De lesblokken voor kinderen en de lesgroepen voor broeders en zusters stonden hard in
`arrahma_kinderen_blokken()` en `arrahma_groepen()`; een lestijd verzetten was een pluginupdate.
Sinds 1.26.0 leest de plugin ze uit optie `arrahma_rooster`
(`[ 'blokken' => [ sleutel => record ], 'groepen' => [ sleutel => record ] ]`), beheerd onder
*Inschrijvingen → Klassen & docenten → **Lessen***.

- **Luie zaaiing.** Ontbreekt de optie, dan gelden `arrahma_standaard_blokken()` /
  `arrahma_standaard_groepen()` en wordt er niets geschreven. De optie wissen is dus de reset naar
  de standaard (knop *Rooster terugzetten*, bevestigen met het woord `HERSTEL`). Geen migratie: de
  plugin wordt bijgewerkt door het bestand te vervangen, waarbij de activatiehook niet loopt.
  Keerzijde: bestaat de optie, dan voegt een nieuwe pluginversie geen groepen meer toe.
- **Aanroepplekken onveranderd.** `arrahma_groepen()` en `arrahma_kinderen_blokken()` houden hun
  vorm en krijgen alleen `$ook_gearchiveerd = true`; de 21 consumenten merken er niets van. Alleen
  het formulier vraagt om `false`.
- **Beheren**: per blok dag, tijd en blokaanduiding; per groep doelgroep, niveau, dag en tijd.
  Capaciteit en status blijven bij *Instellingen*, docenten bij *Docenten* — één plek per ding.
  Niveaus blijven vast in de code; `arrahma_niveaus_voor_categorie()` bepaalt welke bij een
  doelgroep horen, en de niveaulijst in het formulier volgt de gekozen doelgroep. De doelgroep van
  een groep met leerlingen staat vast, anders loopt hun `inschrijving_voor` uit de pas.
- **Verwijderen** kan alleen bij nul inschrijvingen (uitgeschreven leerlingen van eerdere jaren
  tellen mee) en nul aanwezigheid; anders staat de knop uit met de reden erbij en is archiveren de
  weg. Een echte verwijdering ruimt klassen, vakanties, lesuitzonderingen, caps/statussen en
  docentkoppelingen op via `arrahma_slot_opruimen()`. De `rooster`-kolom van bestaande
  inschrijvingen blijft staan: dat is de geschiedenis.
- **Archiveren overstemt de status** uit Instellingen: een gearchiveerde groep neemt niets meer aan.
- **Sleutels** van nieuwe blokken en groepen zijn ondoorzichtig (`blok_` / `groep_` plus tien hex)
  en worden nooit hergebruikt, net als bij klassen en eigen lessen.
- **Dichte randen.** Omdat een sleutel nu kan verdwijnen, faalt onbekend voortaan dicht:
  `arrahma_default_slot_status()` geeft `verborgen`, `arrahma_slot_accepts_signups()` weigert een
  sleutel die niet in `arrahma_roster_labels()` staat (beide inschrijfpaden), en `slotStatusVoor()`
  in het formulier doet hetzelfde. En "staat niet in `arrahma_groepen()`" betekent niet langer
  stilzwijgend *kinderen*: `arrahma_slot_is_kinderblok()` beslist dat, met "Onbekende groep" als
  neutrale uitkomst.

### Eigen lessen (1.23.0)

Lessen die niet in het Arabisch onderwijs passen — bijvoorbeeld Qur'an muraja'a — maakt het bestuur
zelf aan onder *Inschrijvingen → Klassen & docenten → **Lessen***, in de sectie *Eigen lessen*
(tot 1.27.0 een eigen tabblad). Zo'n les is gewoon een roostersleutel, dus aanwezigheid, klassen,
vakanties, capaciteit en de docentkoppeling werken er zonder meer op. Anders dan bij blokken en
groepen kies je per eigen les welke velden je bijhoudt, en staan capaciteit, prijs en zichtbaarheid
bij de les zelf.

- **Opslag**: optie `arrahma_eigen_lessen` = `[ 'eigen_<10 hex>' => [ naam, dag, tijd, velden[],
  cap, actief ] ]`. De sleutel is bewust ondoorzichtig: overal gaat een slot door `sanitize_key()`,
  dus een slug uit "Qur'an muraja'a" zou bij schrijven en lezen verschillen. Hernoemen is daardoor
  gratis. Capaciteit staat in de les zelf, want de instellingenpagina herschrijft `arrahma_slot_caps`
  volledig vanuit zijn eigen tabel (waar eigen lessen niet in staan).
- **Aanhaakpunten**: `arrahma_roster_labels()`, `arrahma_slot_dag_tijd()`, `arrahma_default_cap_for()`,
  `arrahma_default_slot_status()` (standaard `verborgen`), `arrahma_slot_doelgroep()` /
  `arrahma_slot_naam()` (lesnaam) en `arrahma_slot_hoofdgroep()` (de slotsleutel → een eigen kopje in
  Mijn groepen; de secties en hun namen worden daar dynamisch opgebouwd).
- **Lesdagen** komen uit de dagtekst (`arrahma_weekdagen_uit_tekst()`). Een dag zonder herkenbare
  weekdag wordt geweigerd — anders heeft de les nul lesdagen en is de presentielijst onbereikbaar.
- **Veldprofiel**: per les vink je veldgroepen aan (telefoon, e-mail, geboortedatum, adres,
  contactpersoon). Voor- en achternaam, groep, status en categorie staan altijd aan; niveau bestaat
  niet voor eigen lessen. `arrahma_slot_veldprofiel( $slot, $basis )` snijdt `$basis`
  (`arrahma_beheer_velden()` of `arrahma_editable_fields()`) bij, zodat de bankuitsluiting blijft staan.
- **Opslaan is de doorsnede** van het profiel van de getoonde groep (uit de database) en dat van de
  doelgroep. `$velden` is namelijk óók de kolomlijst van de UPDATE en de POST-lus maakt voor elk
  ontbrekend veld een lege waarde: zonder die doorsnede wist een opslag precies de velden die niet op
  het formulier stonden. Een verborgen veld behoudt dus zijn gegevens.
- **E-mail** is alleen verplicht als de les erom vraagt (`arrahma_sla_inschrijving_op()`); wat er
  staat moet wel kloppen. Deelnemers krijgen **geen bulkmail**: `arrahma_email_recipients()` slaat
  eigen lessen over, anders liften ze mee op elke mail die "alle doelgroepen" kiest. Om dezelfde
  reden kiest `arrahma_sample_row()` ze niet als voorbeeld in de e-maileditor.
- **Categorie**: alle deelnemers krijgen `inschrijving_voor = eigen_les`, wel in
  `arrahma_category_labels()` maar niet in `arrahma_active_categories()` — dat houdt ze uit het
  formulier, de doelgroepkiezer, de sjablonen en de startdata. Op de leerlingpagina staat de lesnaam
  als doelgroep.
- **Niet op het inschrijfformulier**: standaardstatus `verborgen`, en de publieke endpoints
  (`rooster-counts`, `form-mode`) en de formulierinstellingen laten eigen lessen weg.
- **Waarborgen** bij beheer: unieke naam (ook tegenover bestaande roosterlabels), maximaal
  `ARRAHMA_EIGEN_MAX` lessen, een bevestigingsvinkje zodra het verzetten van de dag aanwezigheid
  buiten beeld zou duwen of het uitvinken van een veld gegevens zou verbergen, verwijderen alleen
  zonder deelnemers én zonder aanwezigheid (anders **archiveren**), en bij verwijderen worden
  klassen, vakanties, uitzonderingen, caps/statussen en docentkoppelingen van die les opgeruimd.

### Beheer op /docenten (coördinatoren en bestuur)

Sinds 1.19.0 doen coördinatoren hun administratie op de site zelf; wp-admin blijft voor het bestuur.

- **Wie**: `arrahma_mag_beheer()` = bestuur óf een account met `arrahma_klassen_beheren`. Welke blokken:
  `arrahma_beheer_slots()` — bestuur alles, een coördinator de blokken waaraan zijn account gekoppeld is.
  Een gewoon docentaccount ziet de knop niet en krijgt op elk beheerscherm een nette "geen toegang".
- **Velden**: `arrahma_beheer_velden()` = `arrahma_editable_fields()` min `rekeningnummer`,
  `naam_rekeninghouder` en `betaalwijze`. Die kolommen worden hier nooit gelezen of geschreven; bij een
  nieuwe leerling blijven ze leeg (de kolommen zijn NOT NULL zonder standaard, dus ze worden expliciet
  leeg meegegeven).
- **Opslaan**: `arrahma_sla_inschrijving_op( $id, $waarden, $velden )` doet de validatie (categorie, naam,
  e-mail, datumvorm, rooster, niveau, status, capaciteit) en het schrijven. wp-admin gebruikt dezelfde
  functie met de volledige veldenlijst, zodat de regels maar op één plek staan. Verandert het rooster,
  dan wordt `klas` leeggemaakt: een klas hoort bij één blok.
- **Exports** (`arrahma_verwerk_beheer_export()`, POST met nonce `arrahma_export`): inschrijvingen
  (`arrahma_export_inschrijvingen_csv()`, zonder bankgegevens), aanwezigheid over een periode en notities.
  Alle drie beperkt tot `arrahma_beheer_slots()`; de wp-admin-exports zijn ongewijzigd site-breed en
  bevatten wél de bankgegevens.

#### Recht: betaalgegevens inzien (1.22.0)

- Per account een vinkje **Mag betaalgegevens zien** in *Klassen & docenten → Docenten*, naast het
  coördinatorvinkje; opgeslagen in dezelfde actie `docenten_opslaan` met `add_cap()` /
  `remove_cap()` over alle docentaccounts, dus een afwezig vinkje haalt het recht weg.
- Capability `arrahma_betaalgegevens` (`ARRAHMA_BETALING_CAP`), net als het coördinatorrecht **niet**
  aan de rol gekoppeld maar per gebruiker. Lezer: `arrahma_mag_betaalgegevens()` = bestuur of de cap.
- Het recht geeft alleen **inzage op de leerlingpagina**. `arrahma_beheer_velden()` houdt de
  bankvelden uit het bewerkformulier én uit de POST-whitelist, en de export op /docenten blijft
  zonder bankkolommen — ook voor wie het recht heeft.

### Beheer (wp-admin, alleen beheerders)
- **Inschrijvingen → Klassen & docenten**: tabbladen *Klassen* (aanmaken, hernoemen, verwijderen,
  leerlingen indelen), *Docenten* (koppelen aan groepen/klassen én het vinkje **Coördinator**:
  `arrahma_klassen_beheren` op dat account), *Lesrooster & vakanties* (vakanties, uitzonderingen,
  controlelijst eerstvolgende lessen). Klassen kunnen ook op /docenten worden beheerd; beide schermen
  gebruiken dezelfde `arrahma_klassen_actie()`. De formulieren worden op `admin_init` verwerkt
  (`arrahma_klassen_post()`) en sturen daarna door naar dezelfde pagina, met de melding in een
  transient — herladen herhaalt de actie dus niet.
- **Inschrijvingen → Aanwezigheid**: signaallijst (≥ 3× "Afwezig" in 8 weken, met telefoonnummers),
  overzicht per groep (leerlingen × lessen, max. 190 dagen), exports: aanwezigheid (periode of alles) en
  notities.

### Status `uitgeschreven`
Nieuw naast nieuw/verwerkt/afgewezen. Uit klaslijsten en signaallijst, telt niet mee voor capaciteit,
krijgt geen bulkmail; aanwezigheid en notities blijven bewaard. Een inschrijving **verwijderen** verwijdert
ook haar aanwezigheid en notities.

## Opslag

```sql
{prefix}arrahma_aanwezigheid
  id, inschrijving_id, rooster VARCHAR(40), lesdatum DATE, status VARCHAR(12),
  door (WP user id), gewijzigd_op DATETIME
  UNIQUE (inschrijving_id, lesdatum, rooster), KEY (rooster, lesdatum)

{prefix}arrahma_notities
  id, inschrijving_id, tekst TEXT, auteur (WP user id), aangemaakt_op DATETIME, gewijzigd_op DATETIME NULL

{prefix}arrahma_inschrijvingen: nieuwe kolom klas VARCHAR(20) DEFAULT ''
user meta arrahma_docent_eenheden: lijst eenheid-sleutels
```

## Livegang

1. Plugin 1.17.0 uploaden (één bestand vervangen; de versiecheck maakt tabellen, kolom en rol aan).
2. Pagina **Docenten** maken, adres `/docenten`, inhoud alleen `[arrahma_docenten]` (Elementor: shortcode-widget).
   Eén keer bekijken als beheerder.
3. Vakanties invullen onder *Lesrooster & vakanties*; klassen aanmaken waar een blok gesplitst is.
4. Per docent: Gebruikers → Nieuwe gebruiker, rol **Docent**; daarna koppelen onder *Docenten*.
5. Controleren: als docent inloggen op een telefoon en één les invullen.

Staat er een cache-plugin (bijv. LiteSpeed Cache) aan: sluit `/docenten` uit van de cache. Ingelogde
gebruikers worden meestal al niet gecachet en de shortcode zet `DONOTCACHEPAGE`.

## Verificatie (test-WordPress in Docker)

- `php -l` op 8.2 en 7.2 schoon; geen PHP-waarschuwingen in de serverlog.
- 31 functionele checks: weekdagen, vakanties, uitzonderingen, vorige/volgende les, toegang per
  docent/klas/blok, uitgeschreven, zetten/overschrijven/wissen, e-mailontvangers.
- 61 HTTP-checks als docent en beheerder: redirects uit wp-admin, geweigerde URL's naar andere groepen en
  leerlingen (lijst, kalender, maandoverzicht), AJAX (goed, andermans leerling 403, toekomst, geen lesdag,
  onbekende status, foute nonce), notities, to-do "Nog in te vullen", kalender (klikbare lesdagen, toekomst,
  vakantie), maandoverzicht (cellen, zijbalk, vakantieband), inlogscherm, alle beheerpagina's, beide CSV-exports.
- Weergave: telefoon (375 px) zonder horizontale scroll; maandoverzicht op 1280 px past volledig naast de zijbalk.
- **Niet getest**: tikken in een echte browser met ingelogde docent (de AJAX-aanroep zelf is wel via HTTP getest),
  weergave binnen het echte Elementor-thema.

## Open

| # | Punt |
|---|---|
| 1 | Bewaartermijn in de privacyverklaring (vereniging bepaalt zelf). |
| 2 | Vakanties gelden voor alle groepen; per doelgroep kan nu alleen via losse uitzonderingen per groep. |
