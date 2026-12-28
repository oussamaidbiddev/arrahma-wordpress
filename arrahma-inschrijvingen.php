<?php
/**
 * Plugin Name: Arrahma Inschrijvingen
 * Description: Slaat lesaanmeldingen op in de database en toont ze in een overzichtspagina met CSV-export.
 * Version:     1.34.0
 * Author:      Vereniging Arrahma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'ARRAHMA_TABLE',       'arrahma_inschrijvingen' );

// Welke lessen een leerling volgt: één rij per (leerling, rooster). De leerlingrij zegt wie
// iemand is, deze tabel wat iemand volgt — zodat één persoon meerdere lessen kan hebben.
define( 'ARRAHMA_DEELNAME_TABLE', 'arrahma_deelnames' );

// Verzendlog: wie welke e-mail wanneer kreeg. Maakt hervatten na een onderbroken verzending
// mogelijk en voorkomt dubbele e-mails.
define( 'ARRAHMA_LOG_TABLE',   'arrahma_email_log' );

// Aantal e-mails per HTTP-verzoek tijdens het verzenden. Klein genoeg om ruim binnen een
// krappe max_execution_time (30s) te blijven, ook als een SMTP-verbinding traag is.
define( 'ARRAHMA_BATCH_SIZE',  10 );
define( 'ARRAHMA_VERSION',     '1.34.0' );

// Standaardcapaciteit. De capaciteit is per lesblok/lesgroep in te stellen via
// Inschrijvingen → Instellingen; deze waarden gelden zolang daar niets is opgeslagen.
// Het formulier krijgt ze mee via arrahma_form_config(), dus er is niets handmatig gelijk te houden.
define( 'ARRAHMA_ROOSTER_CAP', 30 ); // kinderen — per lesdagen-tijdslot
define( 'ARRAHMA_GROEP_CAP',   20 ); // jongeren & volwassenen — per lesgroep

// Grenzen waarbinnen een ingestelde capaciteit moet vallen.
const ARRAHMA_CAP_MIN = 1;
const ARRAHMA_CAP_MAX = 999;

// Staan inschrijvingen open? 'open' toont het formulier, 'gesloten' toont een bericht.
define( 'ARRAHMA_FORM_MODE_OPTION',      'arrahma_form_mode' );
define( 'ARRAHMA_CLOSED_MESSAGE_OPTION', 'arrahma_closed_message' );
// Aan: ook kinderen die pas volgend kalenderjaar 6 worden, kunnen zich inschrijven.
define( 'ARRAHMA_KINDEREN_VOLGEND_JAAR_OPTION', 'arrahma_kinderen_volgend_jaar' );
define( 'ARRAHMA_KINDEREN_MIN_LEEFTIJD', 6 );
define( 'ARRAHMA_KINDEREN_MAX_LEEFTIJD', 11 );
// Kinderniveaus die dicht staan voor nieuwe inschrijvingen; leeg = alle niveaus open.
define( 'ARRAHMA_KINDERNIVEAUS_DICHT_OPTION', 'arrahma_kinderniveaus_dicht' );

// Status per lesblok/lesgroep: 'open' | 'gesloten' (zichtbaar, niet kiesbaar) | 'verborgen'.
define( 'ARRAHMA_SLOT_STATUS_OPTION',    'arrahma_slot_status' );

// Capaciteit per lesblok/lesgroep: [ sleutel => aantal ]. Ontbrekend = standaard hierboven.
define( 'ARRAHMA_SLOT_CAP_OPTION',       'arrahma_slot_caps' );

// Het lesrooster zelf: [ 'blokken' => [ sleutel => record ], 'groepen' => [ sleutel => record ] ].
// Ontbreekt de optie, dan gelden de standaarden uit arrahma_standaard_blokken() en
// arrahma_standaard_groepen(); de optie wissen is dus de reset naar die standaard.
define( 'ARRAHMA_ROOSTER_OPTION',        'arrahma_rooster' );

// Bovengrens per soort, zodat een vastgelopen formulier het rooster niet kan laten vollopen.
const ARRAHMA_ROOSTER_MAX = 40;

// Startdatum van het lesjaar, zoals genoemd in de plaatsingsmail voor kinderen.
// Dit is de terugval; per doelgroep in te stellen onder Inschrijvingen → Instellingen.
define( 'ARRAHMA_START_LESSEN', 'maandag 5 oktober 2026' );

// Startdata per doelgroep: [ 'standaard' => tekst, '<categorie>' => tekst ]. Ontbrekend = 'standaard'.
define( 'ARRAHMA_STARTDATA_OPTION',      'arrahma_startdata' );

// Zo lang mag een startdatum zijn; het is vrije tekst ("maandag 5 oktober 2026", "in de week van 6 oktober").
define( 'ARRAHMA_STARTDATUM_MAX', 80 );

// Lesgroepen met status 'op_uitnodiging' verschijnen alleen als de bezoeker hun toegangscode
// meekrijgt in de URL: ?toegang=k7q2m9x4ra3d (meerdere gescheiden door komma's). Sinds 1.33.0 is
// dat een willekeurige code per groep, niet meer de groepsnaam: die was te raden.
define( 'ARRAHMA_TOEGANG_PARAM',        'toegang' );
define( 'ARRAHMA_TOEGANG_CODES_OPTION', 'arrahma_toegang_codes' );
define( 'ARRAHMA_TOEGANG_CODE_LENGTE',  12 );

// Deelpagina: één geheime, openbare pagina met de toegangslinks die het bestuur erop zet.
// Bereikbaar via ?arrahma_links=<token>; zonder geldig token gebeurt er niets bijzonders.
define( 'ARRAHMA_DEELPAGINA_OPTION',    'arrahma_deelpagina' );
define( 'ARRAHMA_DEELPAGINA_PARAM',     'arrahma_links' );
define( 'ARRAHMA_DEELPAGINA_LENGTE',    32 );

// Ouderavond-uitnodiging: prefill-doelvelden op het Google Form (zie docs/wayfinder/tickets/parent-meeting-emails/01-create-google-form.md)
define( 'ARRAHMA_OUDERAVOND_FORM_ID',     '1FAIpQLSflfMJHypxN8eccuTc5ScD-UWaqzG941QJ2rvTKD-iK5l-q2g' );
define( 'ARRAHMA_OUDERAVOND_ENTRY_EMAIL', '1335557813' ); // "Ouder e-mail"
define( 'ARRAHMA_OUDERAVOND_ENTRY_KIND',  '366086080' );  // "Kind(eren)"

// ─────────────────────────────────────────────────────────────
// ACTIVATIE & DATABASE
// ─────────────────────────────────────────────────────────────
register_activation_hook( __FILE__, 'arrahma_create_table' );

function arrahma_create_table() {
    global $wpdb;
    $table   = $wpdb->prefix . ARRAHMA_TABLE;
    $charset = $wpdb->get_charset_collate();

    // dbDelta handles both CREATE and ALTER safely
    $sql = "CREATE TABLE {$table} (
        id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        inschrijving_voor    VARCHAR(30)  NOT NULL,
        voornaam             VARCHAR(100) NOT NULL,
        achternaam           VARCHAR(100) NOT NULL,
        geboortedatum        DATE         NULL,
        telefoon             VARCHAR(30)  NOT NULL DEFAULT '',
        email                VARCHAR(150) NOT NULL,
        adres                VARCHAR(200) NOT NULL,
        postcode             VARCHAR(10)  NOT NULL,
        woonplaats           VARCHAR(100) NOT NULL,
        niveau               VARCHAR(50)  NOT NULL,
        rooster              VARCHAR(40)  NOT NULL DEFAULT '',
        klas                 VARCHAR(20)  NOT NULL DEFAULT '',
        rekeningnummer       VARCHAR(40)  NOT NULL,
        naam_rekeninghouder  VARCHAR(150) NOT NULL,
        betaalwijze          VARCHAR(20)  NOT NULL DEFAULT 'maandelijks',
        cp_anders            TINYINT(1)   NOT NULL DEFAULT 0,
        cp_voornaam          VARCHAR(100) NULL,
        cp_achternaam        VARCHAR(100) NULL,
        cp_telefoon          VARCHAR(30)  NULL,
        groep_id             VARCHAR(36)  NULL,
        status               VARCHAR(20)  NOT NULL DEFAULT 'nieuw',
        datum_inschrijving   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) {$charset};";

    $log_table = $wpdb->prefix . ARRAHMA_LOG_TABLE;
    $log_sql   = "CREATE TABLE {$log_table} (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        email        VARCHAR(150) NOT NULL,
        email_type   VARCHAR(30)  NOT NULL,
        doelgroep    VARCHAR(30)  NOT NULL DEFAULT '',
        aantal       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        gelukt       TINYINT(1)   NOT NULL DEFAULT 1,
        verzonden_op DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY type_email (email_type, email(100))
    ) {$charset};";

    $aanwezig_table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $aanwezig_sql   = "CREATE TABLE {$aanwezig_table} (
        id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        inschrijving_id  BIGINT UNSIGNED NOT NULL,
        rooster          VARCHAR(40)     NOT NULL,
        lesdatum         DATE            NOT NULL,
        status           VARCHAR(12)     NOT NULL,
        door             BIGINT UNSIGNED NOT NULL DEFAULT 0,
        gewijzigd_op     DATETIME        NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY uniek (inschrijving_id,lesdatum,rooster),
        KEY les (rooster,lesdatum)
    ) {$charset};";

    $notitie_table = $wpdb->prefix . ARRAHMA_NOTITIE_TABLE;
    $notitie_sql   = "CREATE TABLE {$notitie_table} (
        id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        inschrijving_id  BIGINT UNSIGNED NOT NULL,
        tekst            TEXT            NOT NULL,
        auteur           BIGINT UNSIGNED NOT NULL DEFAULT 0,
        aangemaakt_op    DATETIME        NOT NULL,
        gewijzigd_op     DATETIME        NULL,
        PRIMARY KEY  (id),
        KEY inschrijving (inschrijving_id)
    ) {$charset};";

    // Welke lessen een leerling volgt. De leerlingrij blijft "wie iemand is"; hier staat "wat
    // iemand volgt", zodat dezelfde persoon meerdere lessen kan hebben zonder dubbel te staan.
    $deelname_table = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $deelname_sql   = "CREATE TABLE {$deelname_table} (
        id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        inschrijving_id    BIGINT UNSIGNED NOT NULL,
        rooster            VARCHAR(40)  NOT NULL,
        niveau             VARCHAR(50)  NOT NULL DEFAULT '',
        klas               VARCHAR(20)  NOT NULL DEFAULT '',
        inschrijving_voor  VARCHAR(30)  NOT NULL DEFAULT '',
        status             VARCHAR(20)  NOT NULL DEFAULT 'nieuw',
        groep_id           VARCHAR(36)  NULL,
        datum_inschrijving DATETIME     NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY uniek (inschrijving_id,rooster),
        KEY les (rooster,status)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
    dbDelta( $log_sql );
    dbDelta( $aanwezig_sql );
    dbDelta( $notitie_sql );
    dbDelta( $deelname_sql );
    arrahma_vul_deelnames_aan();
    arrahma_registreer_docent_rol();

    update_option( 'arrahma_db_version', ARRAHMA_VERSION );
}

/**
 * Geeft elke bestaande inschrijving met een rooster één deelname, als die er nog niet is.
 *
 * Draait bij elke versiewissel mee via de plugins_loaded-haak hieronder, en is daarom bewust
 * idempotent: INSERT IGNORE op de unieke sleutel (inschrijving_id, rooster). De lesvelden op de
 * leerlingrij blijven staan en worden hierna niet meer gelezen — dat is het vangnet voor wie de
 * vorige pluginversie terugzet.
 */
function arrahma_vul_deelnames_aan(): void {
    global $wpdb;
    $leerlingen = $wpdb->prefix . ARRAHMA_TABLE;
    $deelnames  = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;

    $wpdb->query(
        "INSERT IGNORE INTO {$deelnames}
            (inschrijving_id, rooster, niveau, klas, inschrijving_voor, status, groep_id, datum_inschrijving)
         SELECT id, rooster, niveau, klas, inschrijving_voor, status, groep_id, datum_inschrijving
         FROM {$leerlingen}
         WHERE rooster != ''"
    );
}

// Run table update on every plugin load (catches upgrades from v1.0.0)
add_action( 'plugins_loaded', function () {
    if ( get_option( 'arrahma_db_version' ) !== ARRAHMA_VERSION ) {
        arrahma_create_table();
    }
} );

// ─────────────────────────────────────────────────────────────
// HELPERS
// ─────────────────────────────────────────────────────────────
/**
 * Alle categorieën, inclusief oude waarden zodat bestaande inschrijvingen leesbaar blijven.
 * Alleen de categorieën uit arrahma_active_categories() staan nog op het formulier.
 */
function arrahma_category_labels(): array {
    return [
        'kinderen'             => 'Kinderen (6–11)',
        'broeders_jongeren'    => 'Broeders — jongeren (12–16)',
        'broeders_volwassenen' => 'Broeders — volwassenen (17+)',
        'zusters_jongeren'     => 'Zusters — jongeren (12–16)',
        'zusters_volwassenen'  => 'Zusters — volwassenen (17+)',

        // Deelnemers aan een zelfgemaakte les; welke les het is, staat in hun rooster.
        'eigen_les' => 'Eigen les',

        // ── Oud (niet meer op het formulier, blijven bestaan voor reeds opgeslagen inschrijvingen)
        'tieners_broeders' => 'Tieners — Broeders (12–17)',
        'tieners_zusters'  => 'Tieners — Zusters (12–17)',
        'broeders_18plus'  => 'Broeders 18+',
        'zusters_18plus'   => 'Zusters 18+',
    ];
}

/** Categorieën die het formulier daadwerkelijk aanbiedt. */
/**
 * Korte doelgroepnaam, bedoeld voor onderwerpregels.
 *
 * De volledige labels ("Broeders — volwassenen (17+)") bevatten zelf al een gedachtestreepje en
 * haakjes; die lopen vast in een onderwerp dat zelf ook haakjes gebruikt.
 */
function arrahma_category_short_label( string $categorie ): string {
    $kort = [
        'kinderen'             => 'Kinderen',
        'broeders_jongeren'    => 'Broeders 12–16',
        'broeders_volwassenen' => 'Broeders 17+',
        'zusters_jongeren'     => 'Zusters 12–16',
        'zusters_volwassenen'  => 'Zusters 17+',
        'eigen_les'            => 'Eigen les',
    ];
    return $kort[ $categorie ] ?? ( arrahma_category_labels()[ $categorie ] ?? $categorie );
}

/**
 * Statussen van een inschrijving. "uitgeschreven" = halverwege gestopt: verdwijnt uit de klaslijsten,
 * telt niet mee voor de capaciteit en krijgt geen bulkmail meer, maar de aanwezigheid blijft bewaard.
 */
function arrahma_statussen(): array {
    return [ 'nieuw', 'verwerkt', 'afgewezen', 'uitgeschreven' ];
}

function arrahma_active_categories(): array {
    return [ 'kinderen', 'broeders_jongeren', 'broeders_volwassenen', 'zusters_jongeren', 'zusters_volwassenen' ];
}

function arrahma_niveau_labels(): array {
    return [
        // ── Kinderen (Onderwijsreglement v1.0)
        'instroom'  => 'Instroomniveau',
        'basis'     => 'Basisniveau',
        'gevorderd' => 'Gevorderd niveau',

        // ── Broeders jongeren & volwassenen (briefing 2026–2027)
        'n1' => 'Niveau 1 — Alif Baa | Basis',
        'n2' => 'Niveau 2 — Letters herkennen & leesvaardigheid',
        'n3' => 'Niveau 3 — Lezen & basisgrammatica',
        'n4' => 'Niveau 4 — Grammatica toepassen & tekstverwerking',
        'n5' => 'Niveau 5 — al-Ājurrūmiyyah',

        // ── Zusters jongeren & volwassenen
        'z_basis'     => 'Basis — Alif Baa',
        'z_gevorderd' => 'Gevorderd Arabisch',
    ];
}

/**
 * Lesgroepen voor jongeren & volwassenen. Elke groep koppelt categorie + niveau aan één vast
 * lesmoment, dus de deelnemer kiest niveau en lesmoment in één keer.
 *
 * Optionele velden per groep:
 *   'standaard_status' => een van arrahma_slot_status_labels(); geldt zolang er in Instellingen
 *                         niets is opgeslagen. Zonder dit veld staat een groep standaard open.
 *   'toets' => true     => geen directe inschrijving, eerst een niveautoets aanvragen (mailto-kaart).
 *                         Op dit moment door geen enkele groep gebruikt: Niveau 5 loopt sinds
 *                         2026-08-31 via een toegangslink. Het mechanisme blijft beschikbaar.
 *
 * UITBREIDEN gaat niet meer via deze lijst maar via Inschrijvingen → Klassen & docenten → Lessen.
 * Deze functie is alleen nog de standaard waarmee een verse installatie begint; zodra er in dat
 * scherm iets is opgeslagen, leest arrahma_groepen() uit ARRAHMA_ROOSTER_OPTION.
 */
function arrahma_standaard_groepen(): array {
    return [
        // ── Broeders
        'br_volw_n1_zo' => [ 'categorie' => 'broeders_volwassenen', 'niveau' => 'n1', 'dag' => 'Zondag',   'tijd' => '09:30–11:00' ],
        'br_volw_n2_zo' => [ 'categorie' => 'broeders_volwassenen', 'niveau' => 'n2', 'dag' => 'Zondag',   'tijd' => '11:00–12:30' ],
        'br_volw_n3_za' => [ 'categorie' => 'broeders_volwassenen', 'niveau' => 'n3', 'dag' => 'Zaterdag', 'tijd' => '09:30–11:00' ],
        'br_volw_n4_zo' => [ 'categorie' => 'broeders_volwassenen', 'niveau' => 'n4', 'dag' => 'Zondag',   'tijd' => '09:30–11:00' ],
        'br_jong_n1_zo' => [ 'categorie' => 'broeders_jongeren',    'niveau' => 'n1', 'dag' => 'Zondag',   'tijd' => '11:30–13:30' ],
        'br_jong_n2_za' => [ 'categorie' => 'broeders_jongeren',    'niveau' => 'n2', 'dag' => 'Zaterdag', 'tijd' => '11:30–13:30' ],

        // Niveau 5 (al-Ājurrūmiyyah): alleen voor volwassen broeders (17+), en staat standaard
        // niet publiek op het formulier — de groep verschijnt pas met de toegangslink, die wordt
        // uitgedeeld aan wie de niveautoets heeft gehaald. Zie ARRAHMA_TOEGANG_PARAM.
        'br_volw_n5_zo' => [ 'categorie' => 'broeders_volwassenen', 'niveau' => 'n5', 'dag' => 'Zondag', 'tijd' => '19:00', 'standaard_status' => 'op_uitnodiging' ],

        // ── Zusters
        'zu_volw_basis_ma' => [ 'categorie' => 'zusters_volwassenen', 'niveau' => 'z_basis',     'dag' => 'Maandag',   'tijd' => '19:00–20:30' ],
        'zu_volw_gev_do'   => [ 'categorie' => 'zusters_volwassenen', 'niveau' => 'z_gevorderd', 'dag' => 'Donderdag', 'tijd' => '19:00–20:30' ],
        'zu_jong_basis_wo' => [ 'categorie' => 'zusters_jongeren',    'niveau' => 'z_basis',     'dag' => 'Dinsdag',  'tijd' => '18:00–19:30' ],
        'zu_jong_gev_wo'   => [ 'categorie' => 'zusters_jongeren',    'niveau' => 'z_gevorderd', 'dag' => 'Woensdag',  'tijd' => '18:00–19:30' ],
    ];
}

/**
 * Het hele lesrooster zoals het nu geldt: de standaard, of wat er in het beheerscherm is opgeslagen.
 *
 * Bewust luie zaaiing: zolang de optie niet bestaat, gelden de standaarden en wordt er niets
 * geschreven. De plugin wordt bijgewerkt door het bestand te vervangen, waarbij de activatiehook
 * niet opnieuw loopt — een migratie zou dus nooit afgaan. Keerzijde: bestaat de optie wél, dan
 * voegt een nieuwe pluginversie geen groepen meer toe; het rooster is dan van het bestuur.
 */
function arrahma_rooster_register(): array {
    $opgeslagen = get_option( ARRAHMA_ROOSTER_OPTION, null );
    if ( ! is_array( $opgeslagen ) ) {
        return [ 'blokken' => arrahma_standaard_blokken(), 'groepen' => arrahma_standaard_groepen() ];
    }
    return [
        'blokken' => is_array( $opgeslagen['blokken'] ?? null ) ? $opgeslagen['blokken'] : arrahma_standaard_blokken(),
        'groepen' => is_array( $opgeslagen['groepen'] ?? null ) ? $opgeslagen['groepen'] : arrahma_standaard_groepen(),
    ];
}

/**
 * Lesgroepen voor jongeren & volwassenen, uit het register.
 *
 * $ook_gearchiveerd staat standaard aan, zodat labels, aanwezigheid en klassen van een
 * gearchiveerde groep blijven werken; alleen het inschrijfformulier filtert ze eruit.
 */
function arrahma_groepen( bool $ook_gearchiveerd = true ): array {
    $uit = [];
    foreach ( arrahma_rooster_register()['groepen'] as $sleutel => $groep ) {
        if ( ! is_array( $groep ) ) continue;
        $groep['actief'] = ! isset( $groep['actief'] ) || (bool) $groep['actief'];
        if ( ! $ook_gearchiveerd && ! $groep['actief'] ) continue;
        $uit[ (string) $sleutel ] = $groep;
    }
    return $uit;
}

/** Leesbare omschrijving van één lesgroep, bijv. "Zondag 09:30–11:00 — Niveau 1 — Alif Baa | Basis". */
function arrahma_groep_label( string $key ): string {
    $g = arrahma_groepen()[ $key ] ?? null;
    if ( ! $g ) return '';
    $dag  = trim( (string) ( $g['dag'] ?? '' ) . ' ' . (string) ( $g['tijd'] ?? '' ) );
    $goed = arrahma_niveau_label( (string) ( $g['niveau'] ?? '' ) );
    return $dag !== '' ? $dag . ' — ' . $goed : $goed;
}

/**
 * Toelichting per niveau, zoals het inschrijfformulier die onder de titel toont.
 *
 * Stond tot 1.28.0 als NIVEAU_OMSCHRIJVING/NIVEAU_TITEL in de JS van het formulier, naast
 * arrahma_niveau_labels() in PHP. Nu één bron: de JS krijgt dit via het configblok mee.
 */
function arrahma_niveau_omschrijvingen(): array {
    return [
        'instroom'  => 'Letters herkennen, uitspraak en eerste schrijfoefeningen',
        'basis'     => 'Woorden lezen en schrijven, woordenschat opbouwen',
        'gevorderd' => 'Teksten lezen, gesprekken, schrijven en basisgrammatica',

        'n1' => 'Je start bij de basis van de Arabische taal. Je leert het Arabische alfabet, de letters, klanken en uitspraak en maakt een begin met lezen en schrijven.',
        'n2' => 'Je kent en herkent de Arabische letters en hebt al enige basis, maar leest nog niet zelfstandig en vloeiend. Je werkt verder aan het verbinden van letters, uitspraak en het steeds vlotter lezen van woorden en korte teksten.',
        'n3' => 'Je kunt Arabische teksten lezen en gaat verder met woordenschat, tekstbegrip en de basisprincipes van de Arabische grammatica.',
        'n4' => 'Je beschikt over basiskennis van de Arabische grammatica. Je verdiept deze kennis en leert grammaticale regels praktisch toe te passen bij het lezen, begrijpen en verwerken van Arabische teksten.',
        'n5' => 'Gevorderd niveau voor deelnemers met voldoende basiskennis van de Arabische taal en grammatica. Voor deelname gelden instapvoorwaarden en vindt vooraf een niveautoets plaats.',

        'z_basis'     => 'Je start bij de basis van de Arabische taal. Je leert het Arabische alfabet, de letters, klanken en uitspraak en maakt een begin met lezen en schrijven.',
        'z_gevorderd' => 'Je kent en herkent de Arabische letters en kunt al lezen. Vanuit deze basis ga je verder de diepte in met leesvaardigheid, woordenschat, begrip, schrijven en verdere ontwikkeling van de Arabische taal.',
    ];
}

/** Titel plus toelichting per niveau, in de vorm die het formulier gebruikt. */
function arrahma_niveaus_met_tekst( array $niveaus ): array {
    $teksten = arrahma_niveau_omschrijvingen();
    $uit     = [];
    foreach ( $niveaus as $sleutel => $titel ) {
        $uit[ $sleutel ] = [ 'titel' => $titel, 'tekst' => (string) ( $teksten[ $sleutel ] ?? '' ) ];
    }
    return $uit;
}

/** De drie kinderniveaus met hun toelichting, voor stap 2 van het formulier. */
function arrahma_kinderen_niveaus(): array {
    return arrahma_niveaus_met_tekst( arrahma_niveaus_voor_categorie( 'kinderen' ) );
}

/** Kinderniveaus die dicht staan; alleen bekende niveaus tellen mee. */
function arrahma_kinderniveaus_dicht(): array {
    $dicht = get_option( ARRAHMA_KINDERNIVEAUS_DICHT_OPTION, [] );
    if ( ! is_array( $dicht ) ) return [];
    return array_values( array_intersect( array_map( 'strval', $dicht ), array_keys( arrahma_niveaus_voor_categorie( 'kinderen' ) ) ) );
}

/** Kinderniveaus waarop nu ingeschreven kan worden (met titel en tekst, voor het formulier). */
function arrahma_kinderen_niveaus_open(): array {
    return array_diff_key( arrahma_kinderen_niveaus(), array_flip( arrahma_kinderniveaus_dicht() ) );
}

/** Of een kind op dit niveau ingeschreven mag worden. Een leeg niveau laat de bestaande controles gelden. */
function arrahma_kinderniveau_open( string $niveau ): bool {
    return $niveau === '' || ! in_array( $niveau, arrahma_kinderniveaus_dicht(), true );
}

/** Niveaus die bij een doelgroep horen; de lijst zelf staat vast in arrahma_niveau_labels(). */
function arrahma_niveaus_voor_categorie( string $categorie ): array {
    $per_categorie = [
        'kinderen'             => [ 'instroom', 'basis', 'gevorderd' ],
        'broeders_jongeren'    => [ 'n1', 'n2', 'n3', 'n4', 'n5' ],
        'broeders_volwassenen' => [ 'n1', 'n2', 'n3', 'n4', 'n5' ],
        'zusters_jongeren'     => [ 'z_basis', 'z_gevorderd' ],
        'zusters_volwassenen'  => [ 'z_basis', 'z_gevorderd' ],
    ];
    $labels = arrahma_niveau_labels();
    $uit    = [];
    foreach ( $per_categorie[ $categorie ] ?? [] as $niveau ) {
        if ( isset( $labels[ $niveau ] ) ) $uit[ $niveau ] = $labels[ $niveau ];
    }
    return $uit;
}

/**
 * Lesblokken voor kinderen, met dag en tijd apart.
 *
 * Apart gehouden omdat de plaatsingsmail dag en tijd los van elkaar toont; het label eronder
 * wordt hieruit opgebouwd, zodat er één bron van waarheid blijft.
 *
 * Net als bij de lesgroepen is dit alleen nog de standaard; beheren gaat via
 * Inschrijvingen → Klassen & docenten → Lessen.
 */
function arrahma_standaard_blokken(): array {
    return [
        'za_zo_blok1' => [ 'dag' => 'Zaterdag & zondag',   'tijd' => '09:00–11:00', 'blok' => 'blok 1' ],
        'za_zo_blok2' => [ 'dag' => 'Zaterdag & zondag',   'tijd' => '11:15–13:15', 'blok' => 'blok 2' ],
        'za_zo_blok3' => [ 'dag' => 'Zaterdag & zondag',   'tijd' => '13:30–15:30', 'blok' => 'blok 3' ],
        'ma_wo'       => [ 'dag' => 'Maandag & woensdag',  'tijd' => '15:30–17:30' ],
        'di_do'       => [ 'dag' => 'Dinsdag & donderdag', 'tijd' => '15:30–17:30' ],
    ];
}

/** Lesblokken voor kinderen, uit het register. Zie arrahma_groepen() voor $ook_gearchiveerd. */
function arrahma_kinderen_blokken( bool $ook_gearchiveerd = true ): array {
    $uit = [];
    foreach ( arrahma_rooster_register()['blokken'] as $sleutel => $blok ) {
        if ( ! is_array( $blok ) ) continue;
        $blok['actief'] = ! isset( $blok['actief'] ) || (bool) $blok['actief'];
        if ( ! $ook_gearchiveerd && ! $blok['actief'] ) continue;
        $uit[ (string) $sleutel ] = $blok;
    }
    return $uit;
}

/** Is dit een lesblok voor kinderen? Expliciet, zodat "onbekend" niet stilzwijgend kinderen wordt. */
function arrahma_slot_is_kinderblok( string $slot ): bool {
    return isset( arrahma_kinderen_blokken()[ $slot ] );
}

/** Dag en tijd van één lesblok of lesgroep, los van elkaar. Onbekende sleutel geeft lege waarden. */
function arrahma_slot_dag_tijd( string $key ): array {
    $groep = arrahma_groepen()[ $key ] ?? null;
    if ( $groep ) {
        return [ 'dag' => (string) ( $groep['dag'] ?? '' ), 'tijd' => (string) ( $groep['tijd'] ?? '' ) ];
    }

    $blok = arrahma_kinderen_blokken()[ $key ] ?? null;
    if ( $blok ) {
        return [ 'dag' => (string) ( $blok['dag'] ?? '' ), 'tijd' => (string) ( $blok['tijd'] ?? '' ) ];
    }

    $les = arrahma_eigen_les( $key );
    if ( $les ) {
        return [ 'dag' => (string) ( $les['dag'] ?? '' ), 'tijd' => (string) ( $les['tijd'] ?? '' ) ];
    }

    return [ 'dag' => '', 'tijd' => '' ];
}

/** Vaste lesblokken (kinderen) plus alle lesgroepen (jongeren & volwassenen). */
/**
 * Zelfgemaakte lessen: [ sleutel => [ naam, dag, tijd, velden[], cap, prijs, zichtbaar, actief ] ].
 *
 * Een eigen les is gewoon een roostersleutel, net als een lesblok of een lesgroep. Daardoor werken
 * aanwezigheid, klassen, vakanties en capaciteit er zonder meer op. Ze staan bewust niet op het
 * inschrijfformulier: deelnemers worden met de hand ingevoerd via Beheer op /docenten.
 */
function arrahma_eigen_lessen( bool $ook_gearchiveerd = true ): array {
    $opgeslagen = get_option( ARRAHMA_EIGEN_OPTION, [] );
    if ( ! is_array( $opgeslagen ) ) return [];

    $uit = [];
    foreach ( $opgeslagen as $sleutel => $les ) {
        if ( ! is_array( $les ) || ( $les['naam'] ?? '' ) === '' ) continue;
        $les['actief'] = ! isset( $les['actief'] ) || (bool) $les['actief'];
        if ( ! $ook_gearchiveerd && ! $les['actief'] ) continue;
        $les['velden'] = is_array( $les['velden'] ?? null ) ? array_values( $les['velden'] ) : [];
        $uit[ (string) $sleutel ] = $les;
    }
    return $uit;
}

function arrahma_eigen_les( string $slot ): ?array {
    $les = arrahma_eigen_lessen()[ $slot ] ?? null;
    return is_array( $les ) ? $les : null;
}

function arrahma_is_eigen_les( string $slot ): bool {
    return arrahma_eigen_les( $slot ) !== null;
}

/** Leesbare naam van een eigen les, bijv. "Qur'an muraja'a — Zaterdag 09:00–11:00". */
function arrahma_eigen_les_label( string $slot ): string {
    $les = arrahma_eigen_les( $slot );
    if ( ! $les ) return '';
    $achter = trim( trim( (string) ( $les['dag'] ?? '' ) ) . ' ' . trim( (string) ( $les['tijd'] ?? '' ) ) );
    return $achter !== '' ? $les['naam'] . ' — ' . $achter : (string) $les['naam'];
}

function arrahma_roster_labels(): array {
    $labels = [];

    foreach ( arrahma_kinderen_blokken() as $key => $blok ) {
        $labels[ $key ] = (string) ( $blok['dag'] ?? '' ) . ' — ' . (string) ( $blok['tijd'] ?? '' )
                        . ( ( $blok['blok'] ?? '' ) !== '' ? ' (' . $blok['blok'] . ')' : '' );
    }

    foreach ( array_keys( arrahma_groepen() ) as $key ) {
        $labels[ $key ] = arrahma_groep_label( $key );
    }

    // Eigen lessen achteraan, zodat de volgorde van de vaste groepen niet verschuift.
    foreach ( array_keys( arrahma_eigen_lessen() ) as $key ) {
        $labels[ $key ] = arrahma_eigen_les_label( $key );
    }

    return $labels;
}

/** Houdt een ingestelde capaciteit binnen ARRAHMA_CAP_MIN..ARRAHMA_CAP_MAX. */
function arrahma_clamp_cap( int $cap ): int {
    return max( ARRAHMA_CAP_MIN, min( ARRAHMA_CAP_MAX, $cap ) );
}

/** Standaardcapaciteit zolang er niets is ingesteld: lesgroepen wijken af van kinderen-lesblokken. */
function arrahma_default_cap_for( string $key ): int {
    // De capaciteit van een eigen les staat in de les zelf: de instellingenpagina herschrijft
    // arrahma_slot_caps volledig vanuit zijn eigen tabel, waar eigen lessen niet in staan.
    $les = arrahma_eigen_les( $key );
    if ( $les && (int) ( $les['cap'] ?? 0 ) > 0 ) return arrahma_clamp_cap( (int) $les['cap'] );
    if ( $les ) return ARRAHMA_GROEP_CAP;
    return isset( arrahma_groepen()[ $key ] ) ? ARRAHMA_GROEP_CAP : ARRAHMA_ROOSTER_CAP;
}

/** Capaciteit van alle lesblokken en lesgroepen; ontbrekende sleutels vallen terug op de standaard. */
function arrahma_slot_caps(): array {
    $opgeslagen = get_option( ARRAHMA_SLOT_CAP_OPTION, [] );
    if ( ! is_array( $opgeslagen ) ) $opgeslagen = [];

    $caps = [];
    foreach ( array_keys( arrahma_roster_labels() ) as $key ) {
        $caps[ $key ] = isset( $opgeslagen[ $key ] ) && (int) $opgeslagen[ $key ] > 0
            ? arrahma_clamp_cap( (int) $opgeslagen[ $key ] )
            : arrahma_default_cap_for( $key );
    }
    return $caps;
}

/** Maximum aantal deelnemers voor één lesblok of lesgroep. */
function arrahma_cap_for( string $key ): int {
    return arrahma_slot_caps()[ $key ] ?? arrahma_default_cap_for( $key );
}

/** Human-readable niveau label, with graceful fallback for legacy values. */
function arrahma_niveau_label( string $value ): string {
    return arrahma_niveau_labels()[ $value ] ?? ( $value !== '' ? ucfirst( $value ) : '—' );
}

/** Human-readable roster label, with fallback to the raw stored value. */
function arrahma_roster_label( string $value ): string {
    return arrahma_roster_labels()[ $value ] ?? ( $value !== '' ? $value : '—' );
}

/** Standaardtekst als inschrijvingen gesloten zijn. Aan te passen via Instellingen. */
const ARRAHMA_CLOSED_MESSAGE_DEFAULT = 'De inschrijvingen zijn op dit moment gesloten. Houd onze website en WhatsApp-groepen in de gaten voor het moment waarop de inschrijvingen weer opengaan.';

/** Staan de inschrijvingen open? Standaard ja. */
/** Of kinderen die pas volgend kalenderjaar 6 worden zich al mogen inschrijven. */
function arrahma_kinderen_volgend_jaar(): bool {
    return (bool) get_option( ARRAHMA_KINDEREN_VOLGEND_JAAR_OPTION, false );
}

/**
 * Laagste leeftijd die een kind dit kalenderjaar moet bereiken. Normaal 6; staat de instelling
 * aan, dan 5 — een kind dat dit jaar 5 wordt, wordt volgend jaar 6.
 */
function arrahma_kinderen_min_leeftijd(): int {
    return ARRAHMA_KINDEREN_MIN_LEEFTIJD - ( arrahma_kinderen_volgend_jaar() ? 1 : 0 );
}

function arrahma_form_is_open(): bool {
    return get_option( ARRAHMA_FORM_MODE_OPTION, 'open' ) !== 'gesloten';
}

/** Bericht dat het formulier toont wanneer inschrijvingen gesloten zijn. */
function arrahma_closed_message(): string {
    $msg = trim( (string) get_option( ARRAHMA_CLOSED_MESSAGE_OPTION, '' ) );
    return $msg !== '' ? $msg : ARRAHMA_CLOSED_MESSAGE_DEFAULT;
}

/** Mogelijke statussen per lesblok/lesgroep. */
function arrahma_slot_status_labels(): array {
    return [
        'open'           => 'Open — kan gekozen worden',
        'gesloten'       => 'Gesloten — wel zichtbaar, niet kiesbaar',
        'verborgen'      => 'Verborgen — helemaal niet tonen',
        'op_uitnodiging' => 'Alleen via link — verborgen, behalve voor wie de link heeft',
    ];
}

/** Standaardstatus zolang er in Instellingen niets is opgeslagen; per lesgroep in te stellen. */
function arrahma_default_slot_status( string $key ): string {
    // Een eigen les staat standaard niet op het formulier; het bestuur zet dat per les.
    $les = arrahma_eigen_les( $key );
    if ( $les ) {
        $zichtbaar = (string) ( $les['zichtbaar'] ?? 'nee' );
        if ( $zichtbaar === 'ja' )   return 'open';
        if ( $zichtbaar === 'link' ) return 'op_uitnodiging';
        return 'verborgen';
    }

    $groep = arrahma_groepen()[ $key ] ?? null;
    if ( $groep ) {
        // Een gearchiveerde groep neemt geen aanmeldingen meer aan, wat er ook is ingesteld.
        if ( empty( $groep['actief'] ) ) return 'verborgen';
        return (string) ( $groep['standaard_status'] ?? 'open' );
    }

    $blok = arrahma_kinderen_blokken()[ $key ] ?? null;
    if ( $blok ) return empty( $blok['actief'] ) ? 'verborgen' : 'open';

    // Onbekende sleutel: faal dicht. Sinds het rooster te beheren is, is een sleutel die nergens
    // meer bestaat een gewoon geval (verwijderde groep, oude link) en geen onmogelijkheid.
    return 'verborgen';
}

/** Maandbedrag van een eigen les; 0.0 betekent gratis (geen betaalstap, geen incasso). */
function arrahma_eigen_prijs( string $slot ): float {
    $les = arrahma_eigen_les( $slot );
    return $les ? max( 0, (float) ( $les['prijs'] ?? 0 ) ) : 0.0;
}

/** Eigen lessen die aanmeldingen aannemen, voor het inschrijfformulier. */
function arrahma_eigen_lessen_op_formulier(): array {
    $uit = [];
    foreach ( arrahma_eigen_lessen( false ) as $slot => $les ) {
        if ( ! arrahma_slot_accepts_signups( $slot ) ) continue;
        $uit[ $slot ] = $les;
    }
    return $uit;
}

/** Status van alle lesblokken en lesgroepen; ontbrekende sleutels krijgen hun standaardstatus. */
function arrahma_slot_statuses(): array {
    $opgeslagen = get_option( ARRAHMA_SLOT_STATUS_OPTION, [] );
    if ( ! is_array( $opgeslagen ) ) $opgeslagen = [];

    $statuses = [];
    foreach ( array_keys( arrahma_roster_labels() ) as $key ) {
        $standaard = arrahma_default_slot_status( $key );
        // Archiveren overstemt wat er in Instellingen is opgeslagen: het bestuur zegt daarmee dat
        // de groep uit gebruik is, en een oude opgeslagen 'open' mag dat niet terugdraaien.
        if ( arrahma_slot_is_gearchiveerd( $key ) ) { $statuses[ $key ] = 'verborgen'; continue; }
        $waarde = $opgeslagen[ $key ] ?? $standaard;
        $statuses[ $key ] = isset( arrahma_slot_status_labels()[ $waarde ] ) ? $waarde : $standaard;
    }
    return $statuses;
}

/** Is dit lesblok, deze lesgroep of deze eigen les gearchiveerd? Onbekende sleutels tellen niet mee. */
function arrahma_slot_is_gearchiveerd( string $slot ): bool {
    foreach ( [ arrahma_groepen(), arrahma_kinderen_blokken(), arrahma_eigen_lessen() ] as $register ) {
        if ( isset( $register[ $slot ] ) ) return empty( $register[ $slot ]['actief'] );
    }
    return false;
}

function arrahma_slot_status_for( string $key ): string {
    return arrahma_slot_statuses()[ $key ] ?? arrahma_default_slot_status( $key );
}

/**
 * Mag er op dit lesblok/deze lesgroep ingeschreven worden?
 *
 * 'op_uitnodiging' telt hier mee als open. De link is bewust géén beveiliging — hij zorgt er
 * alleen voor dat de groep niet publiek op het formulier staat. Wie de link heeft, mag inschrijven.
 */
function arrahma_slot_accepts_signups( string $key ): bool {
    // Bestaat de sleutel niet in het rooster, dan neemt hij niets aan. Sinds het rooster te beheren
    // is (1.26.0) is dat een gewoon geval: een verwijderde groep, of een oude link in een mail.
    // Expliciet hier, niet alleen via de standaardstatus, zodat de regel staat waar hij geldt.
    if ( ! isset( arrahma_roster_labels()[ $key ] ) ) return false;
    return in_array( arrahma_slot_status_for( $key ), [ 'open', 'op_uitnodiging' ], true );
}

// ── Toegangscodes ────────────────────────────────────────────

/** Een willekeurige code zonder tekens die op elkaar lijken (geen 0/o, 1/l/i). */
function arrahma_nieuwe_code( int $lengte ): string {
    $tekens = 'abcdefghjkmnpqrstuvwxyz23456789';
    $code   = '';
    for ( $i = 0; $i < $lengte; $i++ ) {
        $code .= $tekens[ random_int( 0, strlen( $tekens ) - 1 ) ];
    }
    return $code;
}

/** Toegangscode per lesmoment: [ sleutel => code ]. */
function arrahma_toegang_codes(): array {
    $codes = get_option( ARRAHMA_TOEGANG_CODES_OPTION, [] );
    return is_array( $codes ) ? $codes : [];
}

/** De code van dit lesmoment; de eerste keer wordt hij aangemaakt. */
function arrahma_toegang_code( string $slot ): string {
    $code = arrahma_toegang_codes()[ $slot ] ?? '';
    return is_string( $code ) && $code !== '' ? $code : arrahma_vernieuw_toegang_code( $slot );
}

/** Nieuwe code voor dit lesmoment. De oude link werkt daarna niet meer. */
function arrahma_vernieuw_toegang_code( string $slot ): string {
    $code = arrahma_nieuwe_code( ARRAHMA_TOEGANG_CODE_LENGTE );
    update_option( ARRAHMA_TOEGANG_CODES_OPTION, [ $slot => $code ] + arrahma_toegang_codes(), false );
    return $code;
}

/** De volledige toegangslink: het adres van de inschrijfpagina met de code erachter. */
function arrahma_toegang_link( string $slot ): string {
    return add_query_arg( ARRAHMA_TOEGANG_PARAM, arrahma_toegang_code( $slot ), arrahma_inschrijfpagina_url() );
}

/** Adres van de pagina met het inschrijfformulier; de homepage als die er (nog) niet is. */
function arrahma_inschrijfpagina_url(): string {
    global $wpdb;
    $id = (int) $wpdb->get_var(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish'
         AND post_content LIKE '%[arrahma\\_inschrijven%' ORDER BY ID LIMIT 1"
    );
    return $id ? (string) get_permalink( $id ) : home_url( '/' );
}

/**
 * Welke lesmomenten ontgrendelt de waarde van ?toegang=?
 *
 * Een groep "alleen via link" gaat alleen open met zijn eigen code. Een open groep mag ook met
 * zijn naam (?toegang=ma_wo): dat zet alleen de rest op slot en ontgrendelt niets, dus oude
 * links van die soort blijven werken.
 */
function arrahma_toegang_slots( string $ruw ): array {
    $codes = arrahma_toegang_codes();
    $slots = [];
    foreach ( array_filter( array_map( 'trim', explode( ',', $ruw ) ) ) as $waarde ) {
        foreach ( $codes as $slot => $code ) {
            if ( is_string( $code ) && $code !== '' && hash_equals( $code, $waarde ) ) $slots[] = (string) $slot;
        }
        if ( isset( arrahma_roster_labels()[ $waarde ] ) && arrahma_slot_status_for( $waarde ) === 'open' ) $slots[] = $waarde;
    }
    return array_values( array_unique( array_filter( $slots, 'arrahma_slot_accepts_signups' ) ) );
}

/** Mag deze aanmelding op dit lesmoment? Een groep "alleen via link" vraagt de juiste code. */
function arrahma_slot_open_voor( string $slot, string $toegang ): bool {
    if ( ! arrahma_slot_accepts_signups( $slot ) ) return false;
    if ( arrahma_slot_status_for( $slot ) !== 'op_uitnodiging' ) return true;
    return in_array( $slot, arrahma_toegang_slots( $toegang ), true );
}

/** De waarde van ?toegang= uit de huidige aanvraag, of uit een meegestuurd veld. */
function arrahma_toegang_waarde( $ruw ): string {
    return is_string( $ruw ) ? sanitize_text_field( wp_unslash( $ruw ) ) : '';
}

function arrahma_betaalwijze_labels(): array {
    return [
        'maandelijks' => 'Maandelijks',
        'jaarlijks'   => 'Jaarlijks (in één keer)',
    ];
}

function arrahma_betaalwijze_label( string $value ): string {
    return arrahma_betaalwijze_labels()[ $value ] ?? 'Maandelijks';
}

/**
 * De incassozin voor deze e-mail, of een lege tekst als er niets te incasseren valt: bij een
 * gratis eigen les hoort geen woord over lesgeld. De sjablonen zetten de zin tussen
 * [als incasso]…[/als incasso], zodat de alinea dan netjes wegvalt.
 */
function arrahma_incasso_voor_rijen( array $rows ): string {
    $betaalt = false;
    foreach ( $rows as $rij ) {
        $r    = arrahma_row_to_array( $rij );
        $slot = (string) ( $r['rooster'] ?? '' );
        if ( ! arrahma_is_eigen_les( $slot ) || arrahma_eigen_prijs( $slot ) > 0 ) { $betaalt = true; break; }
    }
    if ( ! $betaalt ) return '';

    $eerste = arrahma_row_to_array( $rows[0] ?? [] );
    return html_entity_decode( arrahma_incasso_zin( (string) ( $eerste['betaalwijze'] ?? 'maandelijks' ) ), ENT_QUOTES, 'UTF-8' );
}

/** Cadence-aware incasso sentence fragment for confirmation e-mails. */
function arrahma_incasso_zin( string $betaalwijze ): string {
    if ( $betaalwijze === 'jaarlijks' ) {
        return 'het lesgeld in één keer aan het begin van het schooljaar wordt ge&iuml;ncasseerd';
    }
    return 'het lesgeld maandelijks wordt ge&iuml;ncasseerd (niet tijdens de zomervakantie)';
}

function email_to_send_to(string $category): string {
  switch ($category) {
    case 'kinderen':
    case 'tieners_broeders':
    case 'tieners_zusters':
      return 'oudercomite@vereniging-arrahma.nl';
    case 'broeders_18plus':
    case 'broeders_jongeren':
    case 'broeders_volwassenen':
      return 'lessen@vereniging-arrahma.nl';
    case 'zusters_18plus':
    case 'zusters_jongeren':
    case 'zusters_volwassenen':
      return 'zusters@vereniging-arrahma.nl';
    default:
      return 'lessen@vereniging-arrahma.nl';
  }
}

// ─────────────────────────────────────────────────────────────
// REST API  →  POST /wp-json/arrahma/v1/inschrijving
// ─────────────────────────────────────────────────────────────
add_action( 'rest_api_init', function () {
    register_rest_route( 'arrahma/v1', '/inschrijving', [
        'methods'             => 'POST',
        'callback'            => 'arrahma_handle_submission',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( 'arrahma/v1', '/rooster-counts', [
        'methods'             => 'GET',
        'callback'            => 'arrahma_get_rooster_counts',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( 'arrahma/v1', '/form-mode', [
        'methods'             => 'GET',
        'callback'            => 'arrahma_get_form_mode',
        'permission_callback' => '__return_true',
    ] );
} );

/** Of het inschrijfformulier open staat, plus de tekst bij gesloten. Publiek — geen persoonsgegevens. */
function arrahma_get_form_mode() {
    $eigen = arrahma_eigen_lessen();
    return rest_ensure_response( [
        'open'    => arrahma_form_is_open(),
        'message' => arrahma_closed_message(),
        'slots'   => array_diff_key( arrahma_slot_statuses(), $eigen ),
        'caps'    => array_diff_key( arrahma_slot_caps(), $eigen ),
    ] );
}

/** Aantal inschrijvingen per lesdagen-tijdslot, ongeacht status. Publiek — gebruikt door het embedded formulier. */
function arrahma_get_rooster_counts() {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_TABLE;

    // Eigen lessen staan niet op het formulier; hun namen en aantallen horen dus niet in een
    // openbaar antwoord thuis.
    $counts = array_fill_keys( array_keys( array_diff_key( arrahma_roster_labels(), arrahma_eigen_lessen() ) ), 0 );

    $deelnames = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $rows = $wpdb->get_results(
        "SELECT d.rooster, COUNT(*) as cnt FROM {$deelnames} d INNER JOIN {$table} l ON l.id = d.inschrijving_id
         WHERE d.rooster != '' AND " . arrahma_actief_sql( 'd.status' ) . " GROUP BY d.rooster"
    );
    foreach ( $rows as $row ) {
        if ( isset( $counts[ $row->rooster ] ) ) {
            $counts[ $row->rooster ] = (int) $row->cnt;
        }
    }

    return rest_ensure_response( $counts );
}

function arrahma_handle_submission( WP_REST_Request $request ) {
    global $wpdb;

    $data = $request->get_json_params() ?: $request->get_params();

    // ── Inschrijvingen gesloten: ook serverzijde weigeren, zodat een reeds geopend
    //    tabblad (of een directe POST) na sluiting geen inschrijving meer aanmaakt.
    if ( ! arrahma_form_is_open() ) {
        return new WP_Error( 'form_closed', arrahma_closed_message(), [ 'status' => 403 ] );
    }

    // ── Bulk (meerdere kinderen) heeft een andere payload-vorm
    if ( ( $data['mode'] ?? '' ) === 'bulk' || ! empty( $data['children'] ) ) {
        return arrahma_handle_bulk_submission( $data );
    }

    // ── Validatie
    $voor         = sanitize_text_field( $data['inschrijving_voor'] ?? '' );
    $allowed_voor = array_keys( arrahma_category_labels() );

    if ( ! in_array( $voor, $allowed_voor, true ) ) {
        return new WP_Error( 'invalid_type', 'Ongeldig inschrijvingstype.', [ 'status' => 400 ] );
    }

    // ── Eigen les: de les bepaalt welke gegevens gevraagd worden en of er betaald wordt.
    $rooster_in = sanitize_text_field( $data['rooster'] ?? '' );
    $eigen      = arrahma_eigen_les( $rooster_in );
    if ( $voor === ARRAHMA_EIGEN_CATEGORIE && ! $eigen ) {
        return new WP_Error( 'invalid_type', 'Ongeldig inschrijvingstype.', [ 'status' => 400 ] );
    }
    if ( $eigen && $voor !== ARRAHMA_EIGEN_CATEGORIE ) {
        $voor = ARRAHMA_EIGEN_CATEGORIE;
    }
    $eigen_kolommen = $eigen ? arrahma_eigen_kolommen( $eigen ) : [];
    $vraagt         = function ( string $veld ) use ( $eigen, $eigen_kolommen ) {
        return ! $eigen || in_array( $veld, $eigen_kolommen, true );
    };

    $voornaam   = sanitize_text_field( $data['voornaam']   ?? '' );
    $achternaam = sanitize_text_field( $data['achternaam'] ?? '' );
    $email      = sanitize_email( $data['email'] ?? '' );

    // Een eigen les die geen e-mailadres vraagt, mag er ook zonder verstuurd worden.
    $email_ok = $vraagt( 'email' ) ? is_email( $email ) : ( $email === '' || is_email( $email ) );
    if ( ! $voornaam || ! $achternaam || ! $email_ok ) {
        return new WP_Error( 'missing_fields', 'Verplichte velden ontbreken.', [ 'status' => 400 ] );
    }

    $geboortedatum = $vraagt( 'geboortedatum' ) ? sanitize_text_field( $data['geboortedatum'] ?? '' ) : '';
    if ( $geboortedatum && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $geboortedatum ) ) {
        $geboortedatum = '';
    }

    $cp_anders    = ! empty( $data['cp_anders'] ) && $vraagt( 'cp_anders' );
    $cp_voornaam  = $cp_anders ? sanitize_text_field( $data['cp_voornaam']  ?? '' ) : null;
    $cp_achternaam = $cp_anders ? sanitize_text_field( $data['cp_achternaam'] ?? '' ) : null;
    $cp_telefoon  = $cp_anders ? sanitize_text_field( $data['cp_telefoon']  ?? '' ) : null;

    // Een gratis les heeft geen betaalgegevens; wat er toch meekomt, slaan we niet op.
    $betaalt = ! $eigen || arrahma_eigen_prijs( $rooster_in ) > 0;

    $betaalwijze = sanitize_text_field( $data['betaalwijze'] ?? '' );
    if ( ! in_array( $betaalwijze, [ 'maandelijks', 'jaarlijks' ], true ) ) {
        $betaalwijze = 'maandelijks';
    }

    // ── Opslaan
    $insert = [
        'inschrijving_voor'   => $voor,
        'voornaam'            => $voornaam,
        'achternaam'          => $achternaam,
        'geboortedatum'       => $geboortedatum ?: null,
        'telefoon'            => $vraagt( 'telefoon' )      ? sanitize_text_field( $data['telefoon']   ?? '' ) : '',
        'email'               => $email,
        'adres'               => $vraagt( 'adres' )         ? sanitize_text_field( $data['adres']      ?? '' ) : '',
        'postcode'            => $vraagt( 'postcode' )      ? sanitize_text_field( $data['postcode']   ?? '' ) : '',
        'woonplaats'          => $vraagt( 'woonplaats' )    ? sanitize_text_field( $data['woonplaats'] ?? '' ) : '',
        'niveau'              => $eigen ? '' : sanitize_text_field( $data['niveau'] ?? '' ),
        'rooster'             => $rooster_in,
        'rekeningnummer'      => $betaalt ? sanitize_text_field( $data['rekeningnummer']      ?? '' ) : '',
        'naam_rekeninghouder' => $betaalt ? sanitize_text_field( $data['naam_rekeninghouder'] ?? '' ) : '',
        'betaalwijze'         => $betaalwijze,
        'cp_anders'           => $cp_anders ? 1 : 0,
        'cp_voornaam'         => $cp_voornaam,
        'cp_achternaam'       => $cp_achternaam,
        'cp_telefoon'         => $cp_telefoon,
        'status'              => 'nieuw',
        'datum_inschrijving'  => current_time( 'mysql' ),
    ];

    $formats = [ '%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s','%s','%s','%s' ];

    $table = $wpdb->prefix . ARRAHMA_TABLE;

    // ── Staat het gekozen kinderniveau open? (Een oude pagina kan nog een dicht niveau tonen.)
    if ( $insert['inschrijving_voor'] === 'kinderen' && ! arrahma_kinderniveau_open( (string) $insert['niveau'] ) ) {
        return new WP_Error( 'niveau_closed', 'Voor dit niveau is de inschrijving gesloten. Kies een ander niveau.', [
            'status' => 409,
            'niveau' => $insert['niveau'],
        ] );
    }

    // ── Capaciteitscontrole (race-conditie: iemand anders kan het tijdslot inmiddels hebben volgemaakt)
    // ── Is dit lesblok/lesgroep überhaupt open voor inschrijving?
    if ( $insert['rooster'] !== '' && ! arrahma_slot_open_voor( $insert['rooster'], arrahma_toegang_waarde( $data['toegang'] ?? '' ) ) ) {
        return new WP_Error( 'slot_closed', 'Voor deze groep is de inschrijving gesloten. Kies een andere groep.', [
            'status'  => 409,
            'rooster' => $insert['rooster'],
        ] );
    }

    if ( $insert['rooster'] !== '' ) {
        $huidig = arrahma_rooster_count( $insert['rooster'] );
        if ( $huidig >= arrahma_cap_for( $insert['rooster'] ) ) {
            return new WP_Error( 'rooster_full', 'Dit lesdagen-tijdslot is helaas net vol geraakt. Kies een ander tijdslot.', [
                'status'  => 409,
                'rooster' => $insert['rooster'],
            ] );
        }
    }

    $result = $wpdb->insert( $table, $insert, $formats );

    if ( $result === false ) {
        return new WP_Error( 'db_error', 'Opslaan in database mislukt.', [ 'status' => 500 ] );
    }

    $new_id = $wpdb->insert_id;
    arrahma_deelname_aanmaken( $new_id, $insert );
    arrahma_send_notification( $insert, $new_id );
    arrahma_send_confirmation_email( $insert['email'], [ $insert ] );

    return rest_ensure_response( [ 'success' => true, 'id' => $new_id ] );
}

// ─────────────────────────────────────────────────────────────
// BULK: één gezin, meerdere kinderen → één rij per kind
// ─────────────────────────────────────────────────────────────
function arrahma_handle_bulk_submission( array $data ) {
    global $wpdb;

    $contact  = is_array( $data['contact'] ?? null ) ? $data['contact'] : [];
    $adres    = is_array( $data['adres']   ?? null ) ? $data['adres']   : [];
    $bank     = is_array( $data['bank']    ?? null ) ? $data['bank']    : [];
    $children = is_array( $data['children'] ?? null ) ? $data['children'] : [];

    if ( count( $children ) === 0 ) {
        return new WP_Error( 'no_children', 'Geen kinderen opgegeven.', [ 'status' => 400 ] );
    }

    // ── Gedeelde contactpersoon (ouder/verzorger)
    $cp_voornaam   = sanitize_text_field( $contact['voornaam']   ?? '' );
    $cp_achternaam = sanitize_text_field( $contact['achternaam'] ?? '' );
    $cp_telefoon   = sanitize_text_field( $contact['telefoon']   ?? '' );
    $cp_email      = sanitize_email( $contact['email'] ?? '' );

    if ( ! $cp_voornaam || ! $cp_achternaam || ! is_email( $cp_email ) ) {
        return new WP_Error( 'missing_fields', 'Verplichte contactgegevens ontbreken.', [ 'status' => 400 ] );
    }

    // ── Gedeeld adres & bank
    $adres_str  = sanitize_text_field( $adres['adres']      ?? '' );
    $postcode   = sanitize_text_field( $adres['postcode']   ?? '' );
    $woonplaats = sanitize_text_field( $adres['woonplaats'] ?? '' );

    $rekeningnummer      = sanitize_text_field( $bank['rekeningnummer']      ?? '' );
    $naam_rekeninghouder = sanitize_text_field( $bank['naam_rekeninghouder'] ?? '' );

    $betaalwijze = sanitize_text_field( $data['betaalwijze'] ?? '' );
    if ( ! in_array( $betaalwijze, [ 'maandelijks', 'jaarlijks' ], true ) ) {
        $betaalwijze = 'maandelijks';
    }

    $groep_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'grp_', true );
    $table    = $wpdb->prefix . ARRAHMA_TABLE;
    $formats  = [ '%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s','%s','%s','%s','%s' ];

    // ── Capaciteitscontrole (vóór het invoegen — voorkomt een halve gezinsinschrijving als een tijdslot niet meer past)
    $rooster_gevraagd = [];
    foreach ( $children as $child ) {
        if ( ! is_array( $child ) ) continue;
        $niveau_kind = sanitize_text_field( $child['niveau'] ?? '' );
        if ( ! arrahma_kinderniveau_open( $niveau_kind ) ) {
            return new WP_Error( 'niveau_closed', 'Voor één of meer gekozen niveaus is de inschrijving gesloten. Kies een ander niveau.', [
                'status' => 409,
                'niveau' => $niveau_kind,
            ] );
        }
        $r = sanitize_text_field( $child['rooster'] ?? '' );
        if ( $r !== '' ) {
            $rooster_gevraagd[ $r ] = ( $rooster_gevraagd[ $r ] ?? 0 ) + 1;
        }
    }
    foreach ( $rooster_gevraagd as $rooster_waarde => $aantal_gevraagd ) {
        // Staat dit lesblok überhaupt open? (Dezelfde controle als bij één inschrijving.)
        if ( ! arrahma_slot_open_voor( (string) $rooster_waarde, arrahma_toegang_waarde( $data['toegang'] ?? '' ) ) ) {
            return new WP_Error( 'slot_closed', 'Voor één of meer gekozen lesdagen is de inschrijving gesloten. Kies andere lesdagen.', [
                'status'  => 409,
                'rooster' => $rooster_waarde,
            ] );
        }

        $huidig = arrahma_rooster_count( (string) $rooster_waarde );
        if ( $huidig + $aantal_gevraagd > arrahma_cap_for( $rooster_waarde ) ) {
            return new WP_Error( 'rooster_full', 'Eén of meer gekozen lesdagen-tijdsloten zijn helaas net vol geraakt. Kies een ander tijdslot.', [
                'status'  => 409,
                'rooster' => $rooster_waarde,
            ] );
        }
    }

    $inserted = []; // rijen voor de gegroepeerde e-mails
    foreach ( $children as $child ) {
        if ( ! is_array( $child ) ) continue;

        $voornaam   = sanitize_text_field( $child['voornaam']   ?? '' );
        $achternaam = sanitize_text_field( $child['achternaam'] ?? '' );
        if ( ! $voornaam || ! $achternaam ) continue; // onvolledige rij overslaan

        $geboortedatum = sanitize_text_field( $child['geboortedatum'] ?? '' );
        if ( $geboortedatum && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $geboortedatum ) ) {
            $geboortedatum = '';
        }

        $row = [
            'inschrijving_voor'   => 'kinderen',
            'voornaam'            => $voornaam,
            'achternaam'          => $achternaam,
            'geboortedatum'       => $geboortedatum ?: null,
            'telefoon'            => '',
            'email'               => $cp_email,
            'adres'               => $adres_str,
            'postcode'            => $postcode,
            'woonplaats'          => $woonplaats,
            'niveau'              => sanitize_text_field( $child['niveau']  ?? '' ),
            'rooster'             => sanitize_text_field( $child['rooster'] ?? '' ),
            'rekeningnummer'      => $rekeningnummer,
            'naam_rekeninghouder' => $naam_rekeninghouder,
            'betaalwijze'         => $betaalwijze,
            'cp_anders'           => 1,
            'cp_voornaam'         => $cp_voornaam,
            'cp_achternaam'       => $cp_achternaam,
            'cp_telefoon'         => $cp_telefoon,
            'groep_id'            => $groep_id,
            'status'              => 'nieuw',
            'datum_inschrijving'  => current_time( 'mysql' ),
        ];

        if ( $wpdb->insert( $table, $row, $formats ) !== false ) {
            arrahma_deelname_aanmaken( (int) $wpdb->insert_id, $row );
            $inserted[] = $row;
        }
    }

    if ( count( $inserted ) === 0 ) {
        return new WP_Error( 'db_error', 'Opslaan in database mislukt.', [ 'status' => 500 ] );
    }

    arrahma_send_group_notification( $inserted, $groep_id );
    arrahma_send_confirmation_email( $cp_email, $inserted );

    return rest_ensure_response( [
        'success'  => true,
        'groep_id' => $groep_id,
        'aantal'   => count( $inserted ),
    ] );
}

// ─────────────────────────────────────────────────────────────
// E-MAIL HELPERS
// ─────────────────────────────────────────────────────────────

/**
 * Returns the site's logo URL from the WordPress Customizer,
 * or an empty string if none is set.
 */
function arrahma_email_logo_url(): string {
    $logo_id = get_theme_mod( 'custom_logo' );
    if ( $logo_id ) {
        $src = wp_get_attachment_image_url( $logo_id, 'medium' );
        return $src ?: '';
    }
    return '';
}

/**
 * Wraps $inner_html in the shared branded email shell.
 * All CSS is inlined — required for broad email client support.
 */
function arrahma_email_wrap( string $inner_html ): string {
    $logo_url  = arrahma_email_logo_url();
    $logo_html = $logo_url
        ? '<img src="' . esc_url( $logo_url ) . '" alt="Vereniging Arrahma" width="120" style="display:block;margin:0 auto 12px;height:auto;max-width:120px;">'
        : '';
    $site_url  = get_site_url();
    $year      = date( 'Y' );

    return '<!DOCTYPE html>
<html lang="nl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Vereniging Arrahma</title>
</head>
<body style="margin:0;padding:0;background:#f0f2f5;font-family:Arial,Helvetica,sans-serif;color:#333;">

  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f2f5;padding:32px 16px;">
    <tr><td align="center">
      <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;">

        <!-- Header -->
        <tr>
          <td style="background:#2d3a4a;border-radius:10px 10px 0 0;padding:32px 40px;text-align:center;">
            ' . $logo_html . '
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style="background:#ffffff;padding:36px 40px;">
            ' . $inner_html . '
          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style="background:#f8f9fb;border-radius:0 0 10px 10px;padding:20px 40px;text-align:center;border-top:1px solid #e8eaed;">
            <p style="margin:0 0 6px;font-size:12px;color:#888;">
              <a href="' . esc_url( $site_url ) . '" style="color:#2d3a4a;text-decoration:none;font-weight:600;">vereniging-arrahma.nl</a>
            </p>
            <p style="margin:0;font-size:11px;color:#aaa;">&copy; ' . $year . ' Vereniging Arrahma. Alle rechten voorbehouden.</p>
          </td>
        </tr>

      </table>
    </td></tr>
  </table>

</body>
</html>';
}

/** Renders a single data row for the notification table. */
function arrahma_email_row( string $label, string $value, bool $shade = false ): string {
    $bg = $shade ? '#f8f9fb' : '#ffffff';
    return '<tr>
      <td style="background:' . $bg . ';padding:10px 14px;font-size:13px;color:#888;width:38%;border-bottom:1px solid #f0f0f0;vertical-align:top;">' . esc_html( $label ) . '</td>
      <td style="background:' . $bg . ';padding:10px 14px;font-size:13px;color:#1a1a1a;border-bottom:1px solid #f0f0f0;vertical-align:top;">' . esc_html( $value ) . '</td>
    </tr>';
}

// ─────────────────────────────────────────────────────────────
// E-MAIL: MELDING NAAR BESTUUR
// ─────────────────────────────────────────────────────────────
function arrahma_send_notification( array $d, int $id ) {
    $to     = email_to_send_to( $d['inschrijving_voor'] );
    $naam   = $d['voornaam'] . ' ' . $d['achternaam'];
    $labels = arrahma_category_labels();

    $rows  = arrahma_email_row( 'Categorie',           $labels[ $d['inschrijving_voor'] ] ?? $d['inschrijving_voor'], false );
    $rows .= arrahma_email_row( 'Naam ingeschrevene',  $naam,                                                          true );
    $rows .= arrahma_email_row( 'Geboortedatum',       $d['geboortedatum'] ?? '—',                                    false );
    $rows .= arrahma_email_row( 'E-mailadres',         $d['email'],                                                    true );
    $rows .= arrahma_email_row( 'Telefoonnummer',      $d['telefoon'] ?: '—',                                         false );
    $rows .= arrahma_email_row( 'Adres',               $d['adres'] . ', ' . $d['postcode'] . ' ' . $d['woonplaats'],  true );
    $rows .= arrahma_email_row( 'Niveau',              arrahma_niveau_label( $d['niveau'] ),                          false );
    $rows .= arrahma_email_row( 'Lesdagen (voorkeur)', arrahma_roster_label( $d['rooster'] ?? '' ),                    true );
    $rows .= arrahma_email_row( 'Rekeningnummer',      $d['rekeningnummer'],                                           false );
    $rows .= arrahma_email_row( 'Naam rekeninghouder', $d['naam_rekeninghouder'],                                      true );
    $rows .= arrahma_email_row( 'Betaalwijze',         arrahma_betaalwijze_label( $d['betaalwijze'] ?? '' ),          false );

    $cp_section = '';
    if ( $d['cp_anders'] ) {
        $cp_rows  = arrahma_email_row( 'Naam contactpersoon',     $d['cp_voornaam'] . ' ' . $d['cp_achternaam'], false );
        $cp_rows .= arrahma_email_row( 'Telefoon contactpersoon', $d['cp_telefoon'] ?? '—',                       true );

        $cp_section = '
        <p style="margin:24px 0 8px;font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#2d3a4a;">Contactpersoon</p>
        <table width="100%" cellpadding="0" cellspacing="0" style="border-radius:6px;overflow:hidden;border:1px solid #e8eaed;">
          ' . $cp_rows . '
        </table>';
    }

    $admin_url  = admin_url( 'admin.php?page=arrahma-inschrijvingen' );
    $inner_html = '
      <h2 style="margin:0 0 4px;font-size:20px;font-weight:700;color:#1a1a1a;">Nieuwe aanmelding' . $id . '</h2>
      <p style="margin:0 0 24px;font-size:14px;color:#888;">Er is een nieuwe inschrijving ontvangen via het formulier.</p>

      <p style="margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#2d3a4a;">Gegevens ingeschrevene</p>
      <table width="100%" cellpadding="0" cellspacing="0" style="border-radius:6px;overflow:hidden;border:1px solid #e8eaed;">
        ' . $rows . '
      </table>

      ' . $cp_section . '

      <div style="margin-top:28px;text-align:center;">
        <a href="' . esc_url( $admin_url ) . '" style="display:inline-block;background:#2d3a4a;color:#ffffff;text-decoration:none;font-size:13px;font-weight:700;letter-spacing:0.05em;text-transform:uppercase;padding:12px 28px;border-radius:50px;">
          Bekijk alle inschrijvingen &rarr;
        </a>
      </div>';

    $headers = [
        'Content-Type: text/html; charset=UTF-8',
        'From: Vereniging Arrahma <oudercomite@vereniging-arrahma.nl>',
    ];

    wp_mail( $to, 'Aanmelding nieuw lid van Vereniging Arrahma', arrahma_email_wrap( $inner_html ), $headers );
}

// ─────────────────────────────────────────────────────────────
// E-MAIL: BEVESTIGING NAAR OUDER / INGESCHREVENE
// ─────────────────────────────────────────────────────────────

/** Normaliseert een inschrijvingsrij (DB-object of insert-array) naar een array. */
function arrahma_row_to_array( $row ): array {
    return is_object( $row ) ? get_object_vars( $row ) : (array) $row;
}

/** Formatteert een yyyy-mm-dd datum als d-m-Y; lege waarde wordt een streepje. */
function arrahma_format_date( ?string $date ): string {
    if ( ! $date ) return '—';
    $ts = strtotime( $date );
    return $ts ? date_i18n( 'd-m-Y', $ts ) : $date;
}

/**
 * Bouwt het gegevensoverzicht voor de bevestigingsmail: één blok per ingeschrevene,
 * gevolgd door één gedeeld blok met contact-, adres- en betaalgegevens.
 */
/**
 * Startdata van de lessen per doelgroep: [ 'standaard' => tekst, '<categorie>' => tekst ].
 * Vrije tekst, want soms is het "in de week van 6 oktober" in plaats van één datum.
 */
function arrahma_startdata(): array {
    $opgeslagen = get_option( ARRAHMA_STARTDATA_OPTION, [] );
    if ( ! is_array( $opgeslagen ) ) $opgeslagen = [];

    $uit = [ 'standaard' => ARRAHMA_START_LESSEN ];
    if ( isset( $opgeslagen['standaard'] ) && trim( (string) $opgeslagen['standaard'] ) !== '' ) {
        $uit['standaard'] = trim( (string) $opgeslagen['standaard'] );
    }
    foreach ( arrahma_category_labels() as $cat => $label ) {
        $waarde = trim( (string) ( $opgeslagen[ $cat ] ?? '' ) );
        if ( $waarde !== '' ) $uit[ $cat ] = $waarde;
    }
    return $uit;
}

/** Startdatum voor één doelgroep; zonder eigen datum geldt de algemene. */
function arrahma_startdatum( string $categorie = '' ): string {
    $data = arrahma_startdata();
    return $data[ $categorie ] ?? $data['standaard'];
}

/**
 * Startdatum voor een hele e-mail: de datum van de doelgroepen in die e-mail als die allemaal
 * hetzelfde is, anders de algemene. Zo klopt {startdatum} ook bij een adres met twee doelgroepen.
 */
function arrahma_startdatum_voor_rijen( array $rows ): string {
    $gevonden = [];
    foreach ( $rows as $row ) {
        $r = arrahma_row_to_array( $row );
        $gevonden[ arrahma_startdatum( (string) ( $r['inschrijving_voor'] ?? '' ) ) ] = true;
    }
    $sleutels = array_keys( $gevonden );   // array_key_first() bestaat pas vanaf PHP 7.3
    return count( $sleutels ) === 1 ? (string) $sleutels[0] : arrahma_startdatum();
}

/**
 * Wie leest deze e-mail? Bepaalt de aanspreekvorm.
 *
 *   'ouder'   — alle rijen zijn kinderen; de lezer is de ouder/verzorger, niet de ingeschrevene
 *   'zelf'    — niemand is een kind; de lezer heeft zichzelf ingeschreven
 *   'gemengd' — allebei op één e-mailadres, bijv. een vader die ook zichzelf inschreef
 */
function arrahma_email_doelgroep_soort( array $rows ): string {
    $rows     = array_values( $rows );
    $kinderen = 0;
    foreach ( $rows as $row ) {
        $r = arrahma_row_to_array( $row );
        if ( ( $r['inschrijving_voor'] ?? '' ) === 'kinderen' ) $kinderen++;
    }
    if ( $kinderen === 0 ) return 'zelf';
    return $kinderen === count( $rows ) ? 'ouder' : 'gemengd';
}

/**
 * Voornaam om mee te groeten, of '' als we niemand met zekerheid kunnen aanspreken.
 *
 * Bij een kind staat in 'voornaam' de naam van het kínd terwijl de ouder de e-mail leest, en
 * de contactpersoon-vinkje is optioneel. Staat die niet aan, dan groeten we liever neutraal
 * ("As-salāmu ʿalaykum,") dan dat we de ouder met de naam van zijn kind aanspreken.
 */
function arrahma_email_aanhef( array $rows ): string {
    if ( empty( $rows ) ) return '';
    $first = arrahma_row_to_array( array_values( $rows )[0] );

    if ( ! empty( $first['cp_anders'] ) ) {
        return trim( (string) ( $first['cp_voornaam'] ?? '' ) );
    }
    return arrahma_email_doelgroep_soort( $rows ) === 'zelf'
        ? trim( (string) ( $first['voornaam'] ?? '' ) )
        : '';
}

function arrahma_confirmation_details_html( array $rows, string $soort = 'zelf' ): string {
    $labels = arrahma_category_labels();
    $first  = arrahma_row_to_array( $rows[0] );
    $meer   = count( $rows ) > 1;

    $html = '';
    $i    = 0;
    foreach ( $rows as $row ) {
        $r = arrahma_row_to_array( $row );
        $i++;

        $krows  = arrahma_email_row( 'Naam',          trim( ( $r['voornaam'] ?? '' ) . ' ' . ( $r['achternaam'] ?? '' ) ) ?: '—', false );
        $krows .= arrahma_email_row( 'Geboortedatum', arrahma_format_date( $r['geboortedatum'] ?? '' ),                          true );
        $krows .= arrahma_email_row( 'Categorie',     $labels[ $r['inschrijving_voor'] ?? '' ] ?? ( ( $r['inschrijving_voor'] ?? '' ) ?: '—' ), false );
        $krows .= arrahma_email_row( 'Niveau',        arrahma_niveau_label( $r['niveau'] ?? '' ),                                true );
        if ( ! empty( $r['rooster'] ) ) {
            $krows .= arrahma_email_row( 'Lesdagen', arrahma_roster_label( $r['rooster'] ), false );
        }

        // Bij een ouder die alleen kinderen inschrijft leest "Kind 1" natuurlijker dan "Ingeschrevene 1".
        $titel = $soort === 'ouder'
            ? ( $meer ? 'Kind ' . $i : 'Gegevens kind' )
            : ( $meer ? 'Ingeschrevene ' . $i : 'Gegevens ingeschrevene' );
        $html .= '
        <p style="margin:22px 0 8px;font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#2d3a4a;">' . esc_html( $titel ) . '</p>
        <table width="100%" cellpadding="0" cellspacing="0" style="border-radius:6px;overflow:hidden;border:1px solid #e8eaed;">
          ' . $krows . '
        </table>';
    }

    // ── Gedeelde gegevens (contact, adres, betaling)
    $telefoon = ! empty( $first['cp_anders'] ) ? ( $first['cp_telefoon'] ?? '' ) : ( $first['telefoon'] ?? '' );
    $adres    = trim( ( $first['adres'] ?? '' ) . ', ' . ( $first['postcode'] ?? '' ) . ' ' . ( $first['woonplaats'] ?? '' ), ', ' );

    $srows  = arrahma_email_row( 'E-mailadres',    ( $first['email'] ?? '' ) ?: '—',  false );
    $srows .= arrahma_email_row( 'Telefoonnummer', $telefoon ?: '—',        true );
    if ( ! empty( $first['cp_anders'] ) ) {
        $srows .= arrahma_email_row( 'Contactpersoon', trim( ( $first['cp_voornaam'] ?? '' ) . ' ' . ( $first['cp_achternaam'] ?? '' ) ) ?: '—', false );
    }
    $srows .= arrahma_email_row( 'Adres',               $adres ?: '—',                                          true );

    // Bij een gratis eigen les valt er niets te incasseren; dan ook geen bankregels tonen.
    $betaalt = arrahma_incasso_voor_rijen( $rows ) !== '';
    if ( $betaalt ) {
        $srows .= arrahma_email_row( 'Rekeningnummer',      ( $first['rekeningnummer'] ?? '' ) ?: '—',              false );
        $srows .= arrahma_email_row( 'Naam rekeninghouder', ( $first['naam_rekeninghouder'] ?? '' ) ?: '—',         true );
        $srows .= arrahma_email_row( 'Betaalwijze',         arrahma_betaalwijze_label( $first['betaalwijze'] ?? '' ), false );
    }

    $html .= '
    <p style="margin:22px 0 8px;font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#2d3a4a;">Contact, adres' . ( $betaalt ? ' &amp; betaling' : '' ) . '</p>
    <table width="100%" cellpadding="0" cellspacing="0" style="border-radius:6px;overflow:hidden;border:1px solid #e8eaed;">
      ' . $srows . '
    </table>';

    return $html;
}

// ─────────────────────────────────────────────────────────────
// BEWERKBARE E-MAILTEKSTEN
// ─────────────────────────────────────────────────────────────
// Alle e-mails aan ouders en deelnemers worden opgebouwd uit teksten die in wp-admin te bewerken zijn
// (Inschrijvingen → E-mailteksten). Standaardteksten staan in arrahma_builtin_email_templates();
// aanpassingen en eigen e-mails staan in de optie ARRAHMA_TEMPLATES_OPTION. De huisstijl (letters,
// kleuren, infokader) wordt pas bij het versturen toegepast, zodat elke e-mail er hetzelfde uitziet.
//
// Syntax in een tekst:
//   {naam}                                   variabele (zie arrahma_email_variabelen())
//   [bij één]…[/bij één]                     alleen bij één inschrijving; [bij meerdere]…[/bij meerdere] bij twee of meer
//   [als aanhef]…[/als aanhef]               alleen als die variabele niet leeg is
//   [per inschrijving]…[/per inschrijving]   wordt voor elke ingeschrevene herhaald

define( 'ARRAHMA_TEMPLATES_OPTION', 'arrahma_email_templates' );

/**
 * Bevestiging van de inschrijving — automatisch bij aanmelden én handmatig via "E-mails versturen".
 * Dunne wrapper, zodat de aanmeldcode niets van templates hoeft te weten.
 */
function arrahma_send_confirmation_email( string $email, array $rows, string $subject_prefix = '' ): bool {
    return arrahma_send_template_email( 'bevestiging', $email, $rows, $subject_prefix );
}

// ── Bijlagen bij bulkmail: alleen Word, Excel, PowerPoint en PDF uit de mediabibliotheek.
define( 'ARRAHMA_BIJLAGE_EXT',    [ 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'pptx' ] );
define( 'ARRAHMA_BIJLAGE_MAX',    5 );   // bestanden per e-mail
define( 'ARRAHMA_BIJLAGE_MAX_MB', 10 );  // samen; veel mailservers weigeren grotere berichten

/**
 * Leest gekozen bijlagen (media-ids in $_POST['bijlagen']) en controleert ze.
 * [ 'paden' => string[], 'namen' => string[], 'fout' => string ]. Een fout blokkeert het versturen.
 */
function arrahma_bijlagen_uit_request(): array {
    $ids   = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['bijlagen'] ?? [] ) ) ) ) );
    $uit   = [ 'paden' => [], 'namen' => [], 'fout' => '' ];
    if ( ! $ids ) return $uit;
    if ( count( $ids ) > ARRAHMA_BIJLAGE_MAX ) {
        $uit['fout'] = 'Maximaal ' . ARRAHMA_BIJLAGE_MAX . ' bijlagen per e-mail.';
        return $uit;
    }
    $totaal = 0;
    foreach ( $ids as $id ) {
        $pad = get_post_type( $id ) === 'attachment' ? (string) get_attached_file( $id ) : '';
        $ext = strtolower( pathinfo( $pad, PATHINFO_EXTENSION ) );
        if ( $pad === '' || ! is_readable( $pad ) ) {
            $uit['fout'] = 'Een gekozen bijlage bestaat niet meer in de mediabibliotheek.';
            return $uit;
        }
        if ( ! in_array( $ext, ARRAHMA_BIJLAGE_EXT, true ) ) {
            $uit['fout'] = basename( $pad ) . ' is geen Word-, Excel-, PowerPoint- of PDF-bestand.';
            return $uit;
        }
        $totaal          += (int) filesize( $pad );
        $uit['paden'][]  = $pad;
        $uit['namen'][]  = basename( $pad );
    }
    if ( $totaal > ARRAHMA_BIJLAGE_MAX_MB * 1024 * 1024 ) {
        $uit['fout'] = 'De bijlagen zijn samen groter dan ' . ARRAHMA_BIJLAGE_MAX_MB . ' MB. Veel mailservers weigeren dat.';
    }
    return $uit;
}

/** Verstuurt een HTML-e-mail met de vaste afzender, optioneel met bijlagen (bestandspaden). */
function arrahma_wp_mail( string $to, string $subject, string $html, array $bijlagen = [] ): bool {
    $headers = [
        'Content-Type: text/html; charset=UTF-8',
        'From: Vereniging Arrahma <oudercomite@vereniging-arrahma.nl>',
    ];
    // WordPress zet emoji in e-mails om naar afbeeldingen op s.w.org; veel mailprogramma's blokkeren
    // die, waardoor 📅 en 🕐 verdwijnen. Voor onze e-mails laten we de tekens gewoon staan.
    $had_filter = remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
    $ok         = wp_mail( $to, $subject, $html, $headers, $bijlagen );
    if ( $had_filter ) add_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
    return (bool) $ok;
}

/** preg_replace dat bij een regex-fout (bijv. ongeldige UTF-8) de invoer teruggeeft in plaats van null. */
function arrahma_re( string $pattern, string $replacement, string $subject ): string {
    $uit = preg_replace( $pattern, $replacement, $subject );
    return $uit === null ? $subject : $uit;
}

function arrahma_re_cb( string $pattern, callable $callback, string $subject ): string {
    $uit = preg_replace_callback( $pattern, $callback, $subject );
    return $uit === null ? $subject : $uit;
}

/** "A", "A en B", "A, B en C" — lege en dubbele waarden vallen weg. */
function arrahma_join_nl( array $items ): string {
    $items = array_values( array_unique( array_filter( array_map( 'strval', $items ), 'strlen' ) ) );
    if ( count( $items ) <= 1 ) return $items[0] ?? '';
    $laatste = array_pop( $items );
    return implode( ', ', $items ) . ' en ' . $laatste;
}

function arrahma_template_variant_labels(): array {
    return [
        'standaard' => 'Tekst',
        'kinderen'  => 'Kinderen (aan ouders)',
        '12plus'    => 'Jongeren & volwassenen (12+)',
    ];
}

function arrahma_template_doelgroep_tekst( ?array $cats ): string {
    if ( ! $cats ) return 'Alle doelgroepen';
    return implode( ', ', array_map( function ( $c ) { return arrahma_category_labels()[ $c ] ?? $c; }, $cats ) );
}

/**
 * Standaardteksten van de ingebouwde e-mails. Een aanpassing in wp-admin overschrijft ze per variant;
 * "Standaardtekst herstellen" gaat hierop terug. 'kinderen' is voor e-mails aan ouders (ook als er naast
 * kinderen een volwassene op het adres staat), '12plus' voor jongeren & volwassenen die zichzelf inschrijven.
 */
function arrahma_builtin_email_templates(): array {
    $ouderavond = <<<'TXT'
<h2>As-salāmu ʿalaykum,</h2>
Dit bericht is voor de ouder/verzorger van <strong>{namen}</strong>.

Voorafgaand aan het nieuwe schooljaar organiseren wij twee ouderavonden. Het is verplicht dat minimaal één ouder/verzorger één van de twee ouderavonden bijwoont. Aanwezigheid is een voorwaarde voor toelating van [bij één]je kind[/bij één][bij meerdere]je kinderen[/bij meerdere] tot de lessen.

Geef via onderstaande knop aan welke avond je kunt bijwonen.

{ouderavond_knop}

<blockquote>Heb je vragen? Neem dan contact op via <a href="mailto:lessen@vereniging-arrahma.nl">lessen@vereniging-arrahma.nl</a>.</blockquote>

{ondertekening_vereniging}
TXT;

    $bev_kinderen = <<<'TXT'
<h2>As-salāmu ʿalaykum[als aanhef] {aanhef}[/als aanhef],</h2>
Bedankt voor de aanmelding. Hieronder vind je de bevestiging van de inschrijving van <strong>{namen}</strong>.

Afhankelijk van de beschikbaarheid wordt er contact met je opgenomen.[als incasso] Nadat [bij één]je kind definitief is ingedeeld[/bij één][bij meerdere]de kinderen definitief zijn ingedeeld[/bij meerdere] in een klas zal {incasso}.[/als incasso]

{gegevens}

<blockquote><strong>Controleer de gegevens hierboven.</strong>
Klopt er iets niet of wil je iets wijzigen? Laat het ons weten via <a href="mailto:lessen@vereniging-arrahma.nl">lessen@vereniging-arrahma.nl</a>.</blockquote>

{ondertekening_vereniging}
TXT;

    $bev_12plus = <<<'TXT'
<h2>As-salāmu ʿalaykum[als aanhef] {aanhef}[/als aanhef],</h2>
Bedankt voor je aanmelding. Hieronder vind je de bevestiging van [bij één]je inschrijving[/bij één][bij meerdere]de inschrijvingen op dit e-mailadres: <strong>{namen}</strong>[/bij meerdere].

Afhankelijk van de beschikbaarheid wordt er contact met je opgenomen.[als incasso] Nadat [bij één]je definitief bent ingedeeld[/bij één][bij meerdere]iedereen definitief is ingedeeld[/bij meerdere] in een klas zal {incasso}.[/als incasso]

{gegevens}

<blockquote><strong>Controleer de gegevens hierboven.</strong>
Klopt er iets niet of wil je iets wijzigen? Laat het ons weten via <a href="mailto:lessen@vereniging-arrahma.nl">lessen@vereniging-arrahma.nl</a>.</blockquote>

{ondertekening_vereniging}
TXT;

    $ind_kinderen = <<<'TXT'
<h2>Assalam alaykoum wa rahmatullahi wa barakatuh,</h2>
BarakAllahu feekum voor de inschrijving van jullie [bij één]kind[/bij één][bij meerdere]kinderen[/bij meerdere]. Mocht je nog geen eerdere bevestiging hebben ontvangen, dan bevestigen wij hierbij alsnog de inschrijving.

Via deze e-mail laten wij weten dat jullie [bij één]kind definitief is geplaatst op het volgende lesmoment[/bij één][bij meerdere]kinderen definitief zijn geplaatst op de volgende lesmomenten[/bij meerdere]:

{lesmomenten}

<blockquote><strong>De lessen starten op {startdatum}.</strong>
Vanaf die week [bij één]wordt jullie kind op het hierboven genoemde lesmoment verwacht.[/bij één][bij meerdere]worden jullie kinderen op de hierboven genoemde lesmomenten verwacht.[/bij meerdere]</blockquote>

Bij de inschrijving hebben jullie zelf een inschatting gemaakt van het niveau van jullie [bij één]kind[/bij één][bij meerdere]kinderen[/bij meerdere]. Tijdens de eerste lessen zal de docent het niveau verder beoordelen. Mocht blijken dat een ander niveau beter aansluit, dan [bij één]kan jullie kind[/bij één][bij meerdere]kunnen zij[/bij meerdere] worden overgeplaatst naar een andere groep.

We proberen op hetzelfde lesmoment de verschillende niveaus aan te bieden. Dit kunnen we echter niet in alle gevallen garanderen. Mocht voor een passende niveau-indeling een andere dag en/of tijdstip nodig zijn, dan nemen wij hierover eerst contact met jullie op.

<h3>Verplichte ouderbijeenkomst</h3>
Binnenkort ontvangen jullie een aparte e-mail met een uitnodiging voor de verplichte ouderbijeenkomst. Aanwezigheid van minimaal één ouder/verzorger van ieder ingeschreven kind is een voorwaarde voor deelname aan het onderwijs.

We zullen de aanmeldingen hiervoor monitoren en tijdens de ouderbijeenkomst wordt de aanwezigheid geregistreerd.

Tijdens de bijeenkomst staan we onder andere stil bij de nieuwe onderwijsopzet, lesmethode, doelstellingen en afspraken voor het komende schooljaar. Uiteraard is er ook ruimte voor vragen.

<blockquote>📌 Houd je inbox en voor de zekerheid ook je spamfolder in de gaten voor de uitnodiging.</blockquote>

<blockquote>Heb je vragen of is iets niet duidelijk? Neem dan contact met ons op via <a href="mailto:lessen@vereniging-arrahma.nl">lessen@vereniging-arrahma.nl</a>.</blockquote>

Tot de ouderbijeenkomst, in shaa Allah.

JazakumAllahu khayran.

{ondertekening}
TXT;

    $ind_12plus = <<<'TXT'
<h2>Assalam alaykoum wa rahmatullahi wa barakatuh,</h2>
BarakAllahu feek voor je inschrijving voor het Arabisch onderwijs. Mocht je nog geen eerdere bevestiging hebben ontvangen, dan bevestigen wij hierbij alsnog je inschrijving.

Je bent definitief geplaatst op het volgende lesmoment:

{lesmomenten}

Bij de inschrijving heb je zelf een inschatting gemaakt van je niveau. Tijdens de eerste lessen zal de docent dit verder beoordelen. Mocht blijken dat een ander niveau beter bij je aansluit, dan kan het nodig zijn om je in een andere groep te plaatsen. Als hierdoor ook je lesdag of tijdstip verandert, nemen we hierover contact met je op.

<h3>WhatsApp-groep</h3>
Je bent inmiddels toegevoegd, of ontvangt binnenkort een uitnodiging, voor de WhatsApp-groep van jouw lesgroep. Houd deze groep goed in de gaten. Hier delen we de praktische informatie over de lessen, waaronder de exacte startdatum.

<blockquote>Controleer daarom of je bent toegevoegd of een uitnodiging hebt ontvangen. Heb je niets ontvangen? Laat het ons dan weten via <a href="mailto:lessen@vereniging-arrahma.nl">lessen@vereniging-arrahma.nl</a>.</blockquote>

We verwachten je op het hierboven genoemde vaste lesmoment vanaf de startdatum die in de WhatsApp-groep wordt gecommuniceerd, in shaa Allah.

JazakAllahu khayran en tot de eerste les!

{ondertekening}
TXT;

    return [
        'ouderavond' => [
            'label'        => 'Ouderavond-uitnodiging',
            'omschrijving' => 'link naar het ouderavond-formulier, vooraf ingevuld met e-mailadres en kindnamen.',
            'categorieen'  => [ 'kinderen' ],
            'varianten'    => [
                'standaard' => [ 'onderwerp' => 'Ouderavond Vereniging Arrahma — kies je moment', 'inhoud' => $ouderavond ],
            ],
        ],
        'bevestiging' => [
            'label'        => 'Bevestiging inschrijving',
            'omschrijving' => 'volledig overzicht van de ingevulde gegevens, zodat ze gecontroleerd kunnen worden. Gaat ook automatisch uit bij aanmelden.',
            'categorieen'  => null,
            'varianten'    => [
                'kinderen' => [ 'onderwerp' => 'Bevestiging inschrijving — Vereniging Arrahma', 'inhoud' => $bev_kinderen ],
                '12plus'   => [ 'onderwerp' => 'Bevestiging inschrijving — Vereniging Arrahma', 'inhoud' => $bev_12plus ],
            ],
        ],
        'indeling' => [
            'label'        => 'Definitieve plaatsing',
            'omschrijving' => 'lesdag en lestijd van het toegewezen lesmoment — te versturen zodra de indeling rond is.',
            'categorieen'  => null,
            'varianten'    => [
                'kinderen' => [
                    'onderwerp' => 'Definitieve plaatsing[als gekozen_doelgroep] ({gekozen_doelgroep})[/als gekozen_doelgroep] — Vereniging Arrahma',
                    'inhoud'    => $ind_kinderen,
                ],
                '12plus'   => [
                    'onderwerp' => 'Bevestiging plaatsing Arabisch onderwijs[als leeftijdsgroep] – ({leeftijdsgroep})[/als leeftijdsgroep] | Vereniging Arrahma',
                    'inhoud'    => $ind_12plus,
                ],
            ],
        ],
    ];
}

/** Alle e-mails: ingebouwde (met eventuele aanpassingen) plus eigen e-mails uit wp-admin. */
function arrahma_email_templates(): array {
    $opgeslagen = get_option( ARRAHMA_TEMPLATES_OPTION, [] );
    if ( ! is_array( $opgeslagen ) ) $opgeslagen = [];

    $templates = [];
    foreach ( arrahma_builtin_email_templates() as $key => $t ) {
        $t['builtin']   = true;
        $t['aangepast'] = false;
        $t['standaard'] = $t['varianten'];
        foreach ( $t['varianten'] as $v => $std ) {
            $eigen = $opgeslagen[ $key ]['varianten'][ $v ] ?? null;
            if ( is_array( $eigen ) ) {
                $t['varianten'][ $v ] = [
                    'onderwerp' => (string) ( $eigen['onderwerp'] ?? $std['onderwerp'] ),
                    'inhoud'    => (string) ( $eigen['inhoud'] ?? $std['inhoud'] ),
                ];
                $t['aangepast'] = true;
            }
        }
        $templates[ $key ] = $t;
    }
    foreach ( $opgeslagen as $key => $rec ) {
        if ( isset( $templates[ $key ] ) || empty( $rec['custom'] ) ) continue;
        $templates[ $key ] = arrahma_custom_record_naar_template( $rec );
    }
    return $templates;
}

/**
 * De e-mails die vanaf "E-mails versturen" verstuurd kunnen worden — afgeleid van de e-mailteksten,
 * zodat een nieuwe e-mail uit wp-admin daar vanzelf verschijnt. 'categorieen' => null = alle doelgroepen.
 */
function arrahma_email_types(): array {
    $types = [];
    foreach ( arrahma_email_templates() as $key => $t ) {
        $types[ $key ] = [ 'label' => $t['label'], 'omschrijving' => $t['omschrijving'], 'categorieen' => $t['categorieen'] ];
    }
    return $types;
}

function arrahma_custom_record_naar_template( array $rec ): array {
    $cats = ( ! empty( $rec['categorieen'] ) && is_array( $rec['categorieen'] ) ) ? array_values( $rec['categorieen'] ) : null;
    return [
        'label'        => (string) ( $rec['label'] ?? '' ),
        'omschrijving' => (string) ( $rec['omschrijving'] ?? '' ),
        'categorieen'  => $cats,
        'varianten'    => [ 'standaard' => [
            'onderwerp' => (string) ( $rec['varianten']['standaard']['onderwerp'] ?? '' ),
            'inhoud'    => (string) ( $rec['varianten']['standaard']['inhoud'] ?? '' ),
        ] ],
        'builtin'      => false,
    ];
}

function arrahma_sanitize_variant( $in ): array {
    $in = (array) $in;
    return [
        'onderwerp' => sanitize_text_field( wp_unslash( (string) ( $in['onderwerp'] ?? '' ) ) ),
        'inhoud'    => wp_kses_post( wp_unslash( (string) ( $in['inhoud'] ?? '' ) ) ),
    ];
}

/** Eigen e-mail uit het formulier (label, omschrijving, doelgroepen, tekst). */
function arrahma_custom_template_uit_post(): array {
    $in   = (array) ( $_POST['varianten'] ?? [] );
    $cats = array_values( array_intersect(
        arrahma_active_categories(),
        array_map( 'sanitize_key', (array) wp_unslash( $_POST['categorieen'] ?? [] ) )
    ) );
    return [
        'custom'       => true,
        'label'        => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
        'omschrijving' => sanitize_text_field( wp_unslash( $_POST['omschrijving'] ?? '' ) ),
        'categorieen'  => $cats ?: null,
        'varianten'    => [ 'standaard' => arrahma_sanitize_variant( $in['standaard'] ?? [] ) ],
    ];
}

/** Stabiele sleutel voor een nieuwe e-mail. Max. 30 tekens: email_type in het verzendlog is VARCHAR(30). */
function arrahma_nieuwe_template_sleutel( string $label, array $opgeslagen ): string {
    $basis = rtrim( substr( 'e_' . str_replace( '-', '_', sanitize_title( $label ) ), 0, 26 ), '_' );
    if ( $basis === 'e' || $basis === '' ) $basis = 'e_email';
    $key = $basis;
    $i   = 2;
    while ( isset( $opgeslagen[ $key ] ) || isset( arrahma_builtin_email_templates()[ $key ] ) ) {
        $key = $basis . '_' . $i++;
    }
    return $key;
}

/** Alle variabelen, met uitleg voor de editor. */
function arrahma_email_variabelen(): array {
    return [
        'tekst' => [
            'aanhef'            => 'Voornaam om mee te groeten: de contactpersoon of de ingeschrevene zelf. Leeg als dat de naam van een kind zou zijn — gebruik dus [als aanhef] {aanhef}[/als aanhef].',
            'namen'             => 'Alle namen in deze e-mail, bijv. "Aisha Yildiz en Yusuf Yildiz".',
            'aantal'            => 'Aantal inschrijvingen in deze e-mail.',
            'email'             => 'E-mailadres van de ontvanger.',
            'gekozen_doelgroep' => 'De doelgroep die je bij het versturen kiest (kort, bijv. "Kinderen"); leeg bij "Alle doelgroepen".',
            'leeftijdsgroep'    => '"jongeren" of "volwassenen" als iedereen in de e-mail in die groep valt, anders leeg.',
            'startdatum'        => 'Startdatum van de lessen van de doelgroep(en) in deze e-mail (nu: ' . arrahma_startdatum() . '). Per doelgroep in te stellen onder Inschrijvingen → Instellingen.',
            'incasso'           => 'Zin over de incasso, volgens de gekozen betaalwijze.',
            'ouderavond_link'   => 'Persoonlijke, vooraf ingevulde link naar het ouderavond-formulier.',
        ],
        'inschrijving' => [
            'voornaam'      => 'Voornaam.',
            'achternaam'    => 'Achternaam.',
            'naam'          => 'Voor- en achternaam.',
            'doelgroep'     => 'Doelgroep, bijv. "Kinderen (6–11)".',
            'niveau'        => 'Niveau.',
            'dag'           => 'Lesdag(en), bijv. "Maandag & woensdag".',
            'tijd'          => 'Lestijd, bijv. "15:30–17:30".',
            'lesmoment'     => 'Lesmoment zoals in het overzicht (dag, tijd en eventueel niveau).',
            'geboortedatum' => 'Geboortedatum (dd-mm-jjjj).',
            'woonplaats'    => 'Woonplaats.',
            'startdatum'    => 'Startdatum van de lessen van díe doelgroep; handig in [per inschrijving].',
        ],
        'blok' => [
            'lesmomenten'              => 'Tabel met per ingeschrevene naam, dag en tijd.',
            'gegevens'                 => 'Volledig overzicht van de ingevulde gegevens, inclusief rekeningnummer — zoals in de bevestigingsmail.',
            'ouderavond_knop'          => 'Knop naar het vooraf ingevulde ouderavond-formulier.',
            'ondertekening'            => 'Religieuze Commissie / Afdeling Arabisch Onderwijs / Vereniging Arrahma.',
            'ondertekening_vereniging' => 'Wassalāmu ʿalaykum wa raḥmatullāhi wa barakātuh, / Vereniging Arrahma.',
        ],
    ];
}

/** Alles wat een tekst nodig heeft om ingevuld te worden. Rijen mogen objecten of arrays zijn. */
function arrahma_email_context( string $email, array $rows, array $extra = [] ): array {
    $rows  = array_map( 'arrahma_row_to_array', array_values( $rows ) );
    $namen = arrahma_names_from_rows( $rows );
    $cats  = arrahma_category_labels();

    $inschrijvingen = [];
    foreach ( $rows as $r ) {
        $dt = arrahma_slot_dag_tijd( (string) ( $r['rooster'] ?? '' ) );
        $inschrijvingen[] = [
            'voornaam'      => trim( (string) ( $r['voornaam'] ?? '' ) ),
            'achternaam'    => trim( (string) ( $r['achternaam'] ?? '' ) ),
            'naam'          => trim( ( $r['voornaam'] ?? '' ) . ' ' . ( $r['achternaam'] ?? '' ) ),
            'doelgroep'     => $cats[ $r['inschrijving_voor'] ?? '' ] ?? (string) ( $r['inschrijving_voor'] ?? '' ),
            'niveau'        => ( (string) ( $r['niveau'] ?? '' ) ) !== '' ? arrahma_niveau_label( (string) $r['niveau'] ) : '',
            'dag'           => $dt['dag'],
            'tijd'          => $dt['tijd'],
            'lesmoment'     => ! empty( $r['rooster'] ) ? arrahma_roster_label( (string) $r['rooster'] ) : '',
            'geboortedatum' => ! empty( $r['geboortedatum'] ) ? arrahma_format_date( (string) $r['geboortedatum'] ) : '',
            'woonplaats'    => trim( (string) ( $r['woonplaats'] ?? '' ) ),
            'startdatum'    => arrahma_startdatum( (string) ( $r['inschrijving_voor'] ?? '' ) ),
        ];
    }

    $groepen = array_values( array_unique( array_map( function ( $r ) {
        return preg_match( '/_(jongeren|volwassenen)$/', (string) ( $r['inschrijving_voor'] ?? '' ), $m ) ? $m[1] : '';
    }, $rows ) ) );
    $dg = (string) ( $extra['doelgroep'] ?? '' );

    return [
        'aantal'         => count( $rows ),
        'soort'          => arrahma_email_doelgroep_soort( $rows ),
        'rows'           => $rows,
        'inschrijvingen' => $inschrijvingen,
        'tekst'          => [
            'aanhef'            => arrahma_email_aanhef( $rows ),
            'namen'             => arrahma_join_nl( $namen ),
            'aantal'            => (string) count( $rows ),
            'email'             => $email,
            'gekozen_doelgroep' => ( $dg !== '' && isset( $cats[ $dg ] ) ) ? arrahma_category_short_label( $dg ) : '',
            'leeftijdsgroep'    => ( count( $groepen ) === 1 && $groepen[0] !== '' ) ? $groepen[0] : '',
            'startdatum'        => arrahma_startdatum_voor_rijen( $rows ),
            'incasso'           => arrahma_incasso_voor_rijen( $rows ),
            'ouderavond_link'   => arrahma_ouderavond_prefill_url( $email, $namen ),
        ],
    ];
}

/** Tabel per ingeschrevene met naam, dag en tijd (de {lesmomenten}-blok). */
function arrahma_lesmomenten_html( array $rows ): string {
    $rows = array_values( $rows );
    $meer = count( $rows ) > 1;
    $html = '';
    $i    = 0;
    foreach ( $rows as $row ) {
        $r    = arrahma_row_to_array( $row );
        $naam = trim( ( $r['voornaam'] ?? '' ) . ' ' . ( $r['achternaam'] ?? '' ) );
        $dt   = arrahma_slot_dag_tijd( (string) ( $r['rooster'] ?? '' ) );
        $i++;

        $rijen  = arrahma_email_row( 'Naam', $naam !== '' ? $naam : '—', false );
        $rijen .= ( $dt['dag'] !== '' || $dt['tijd'] !== '' )
            ? arrahma_email_row( '📅 Dag', $dt['dag'] ?: '—', true ) . arrahma_email_row( '🕐 Tijd', $dt['tijd'] ?: '—', false )
            : arrahma_email_row( 'Lesmoment', 'Nog niet ingedeeld', true );

        $html .= '
        <p style="margin:22px 0 8px;font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#2d3a4a;">' . esc_html( $meer ? 'Lesmoment ' . $i : 'Lesmoment' ) . '</p>
        <table width="100%" cellpadding="0" cellspacing="0" style="border-radius:6px;overflow:hidden;border:1px solid #e8eaed;">
          ' . $rijen . '
        </table>';
    }
    return $html;
}

/** HTML van een blok ({lesmomenten}, {gegevens}, …). */
function arrahma_email_blok( string $naam, array $ctx ): string {
    switch ( $naam ) {
        case 'lesmomenten':
            return arrahma_lesmomenten_html( $ctx['rows'] );
        case 'gegevens':
            return arrahma_confirmation_details_html( $ctx['rows'], $ctx['soort'] );
        case 'ouderavond_knop':
            return '<div style="text-align:center;margin-bottom:28px;"><a href="' . esc_url( $ctx['tekst']['ouderavond_link'] ) . '" style="display:inline-block;background:#2d3a4a;color:#ffffff;text-decoration:none;font-size:13px;font-weight:700;letter-spacing:0.05em;text-transform:uppercase;padding:12px 28px;border-radius:50px;">Kies je ouderavond &rarr;</a></div>';
        case 'ondertekening':
            return '<p style="margin:0;font-size:14px;color:#666;line-height:1.7;"><strong style="color:#1a1a1a;">Religieuze Commissie</strong><br>Afdeling Arabisch Onderwijs<br>Vereniging Arrahma</p>';
        case 'ondertekening_vereniging':
            return '<p style="margin:0;font-size:14px;color:#666;">Wassalāmu ʿalaykum wa raḥmatullāhi wa barakātuh,<br><strong style="color:#1a1a1a;">Vereniging Arrahma</strong></p>';
    }
    return '';
}

/** Huisstijl: kaal HTML uit de editor krijgt dezelfde inline-opmaak als de andere e-mails. */
function arrahma_email_apply_style( string $html ): string {
    $s = [
        'h2'   => 'margin:0 0 20px;font-size:22px;font-weight:700;color:#1a1a1a;',
        'h3'   => 'margin:28px 0 8px;font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#2d3a4a;',
        'p'    => 'margin:0 0 16px;font-size:15px;line-height:1.7;color:#444;',
        'list' => 'margin:0 0 16px;padding-left:22px;font-size:15px;line-height:1.7;color:#444;',
        'a'    => 'color:#2d3a4a;font-weight:600;text-decoration:none;',
    ];
    // Citaatblok = grijs infokader, met de kleinere tekst van de andere e-mails.
    $html = arrahma_re_cb( '#<blockquote[^>]*>(.*?)</blockquote>#su', function ( $m ) {
        $binnen = arrahma_re( '#<p(?![^>]*\bstyle=)(\s[^>]*)?>#u', '<p style="margin:0;font-size:13px;color:#555;line-height:1.6;"$1>', $m[1] );
        $binnen = arrahma_re( '#<strong(?![^>]*\bstyle=)(\s[^>]*)?>#u', '<strong style="color:#1a1a1a;"$1>', $binnen );
        return '<div style="border-left:3px solid #2d3a4a;padding:14px 18px;background:#f4f6f8;border-radius:0 6px 6px 0;margin:28px 0;">' . $binnen . '</div>';
    }, $html );
    foreach ( [ 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h3', 'p' => 'p', 'ul' => 'list', 'ol' => 'list', 'a' => 'a' ] as $tag => $stijl ) {
        $html = arrahma_re( '#<' . $tag . '(?![^>]*\bstyle=)(\s[^>]*)?>#u', '<' . $tag . ' style="' . $s[ $stijl ] . '"$1>', $html );
    }
    return $html;
}

/** Vult {variabelen} in; onbekende blijven staan (die vangt de controle af). */
function arrahma_template_vars( string $tpl, array $waarden, bool $html ): string {
    return arrahma_re_cb( '#\{([a-z_]+)\}#', function ( $m ) use ( $waarden, $html ) {
        if ( ! array_key_exists( $m[1], $waarden ) ) return $m[0];
        $w = (string) $waarden[ $m[1] ];
        return $html ? esc_html( $w ) : $w;
    }, $tpl );
}

/** Zet een tekst om naar de uiteindelijke e-mail (HTML) of het onderwerp (platte tekst). */
function arrahma_render_template( string $tpl, array $ctx, bool $html ): string {
    $vars    = arrahma_email_variabelen();
    $blokken = implode( '|', array_keys( $vars['blok'] ) );
    $tags    = '(?:per inschrijving|bij één|bij een|bij meerdere|als [a-z_]+)';

    if ( $html ) {
        $tpl = wpautop( $tpl );
        // Opdrachten die de editor in een eigen alinea zette, uit die alinea halen.
        $tpl = arrahma_re( '#<p[^>]*>\s*(\[/?' . $tags . '\])\s*</p>#u', '$1', $tpl );
    }

    // Voorwaarden: aantal inschrijvingen, en "is deze variabele gevuld?".
    $tpl = arrahma_re_cb( '#\[bij (één|een|meerdere)\](.*?)\[/bij \1\]#su', function ( $m ) use ( $ctx ) {
        return ( $m[1] === 'meerdere' ) === ( $ctx['aantal'] > 1 ) ? $m[2] : '';
    }, $tpl );
    $tpl = arrahma_re_cb( '#\[als ([a-z_]+)\](.*?)\[/als \1\]#su', function ( $m ) use ( $ctx ) {
        return trim( (string) ( $ctx['tekst'][ $m[1] ] ?? '' ) ) !== '' ? $m[2] : '';
    }, $tpl );

    // Herhaling per inschrijving: binnenin gelden de waarden van die ene ingeschrevene.
    $tpl = arrahma_re_cb( '#\[per inschrijving\](.*?)\[/per inschrijving\]#su', function ( $m ) use ( $ctx, $html ) {
        $uit = '';
        foreach ( $ctx['inschrijvingen'] as $ins ) {
            $uit .= arrahma_template_vars( $m[1], $ins, $html );
        }
        return $uit;
    }, $tpl );

    if ( $html ) {
        $tpl = arrahma_re( '#<p[^>]*>\s*</p>#u', '', $tpl );
        $tpl = arrahma_re( '#<p[^>]*>\s*(\{(?:' . $blokken . ')\})\s*</p>#u', '$1', $tpl );
        $tpl = arrahma_email_apply_style( $tpl );
    }

    // Inschrijvingsvariabelen buiten een herhaling tonen alle waarden samen ("Aisha en Yusuf").
    $samen = [];
    foreach ( array_keys( $vars['inschrijving'] ) as $v ) {
        $samen[ $v ] = arrahma_join_nl( array_column( $ctx['inschrijvingen'], $v ) );
    }
    $tpl = arrahma_template_vars( $tpl, $ctx['tekst'] + $samen, $html );

    if ( $html ) {
        // Blokken als laatste, zodat hun HTML niet nog eens door de variabelen gaat.
        $tpl = arrahma_re_cb( '#\{(' . $blokken . ')\}#', function ( $m ) use ( $ctx ) {
            return arrahma_email_blok( $m[1], $ctx );
        }, $tpl );
    }
    return $tpl;
}

/** Fouten in één tekst: onbekende variabelen, niet-gesloten opdrachten, blokken in een onderwerp. */
function arrahma_template_problemen( string $tpl, bool $html ): array {
    $vars      = arrahma_email_variabelen();
    $tekstvars = array_merge( array_keys( $vars['tekst'] ), array_keys( $vars['inschrijving'] ) );
    $problemen = [];

    foreach ( [ 'per inschrijving', 'bij één', 'bij een', 'bij meerdere' ] as $tag ) {
        $open  = substr_count( $tpl, '[' . $tag . ']' );
        $dicht = substr_count( $tpl, '[/' . $tag . ']' );
        if ( $open !== $dicht ) {
            $problemen[] = sprintf( '[%1$s] wordt %2$d× geopend en %3$d× gesloten met [/%1$s].', $tag, $open, $dicht );
        }
    }

    preg_match_all( '#\[(/?)als ([a-z_]+)\]#u', $tpl, $m, PREG_SET_ORDER );
    $als = [];
    foreach ( $m as $x ) {
        $kant = $x[1] === '/' ? 1 : 0;
        $als[ $x[2] ][ $kant ] = ( $als[ $x[2] ][ $kant ] ?? 0 ) + 1;
    }
    foreach ( $als as $naam => $n ) {
        if ( ! isset( $vars['tekst'][ $naam ] ) ) $problemen[] = sprintf( '[als %s] verwijst naar een onbekende variabele.', $naam );
        if ( ( $n[0] ?? 0 ) !== ( $n[1] ?? 0 ) ) {
            $problemen[] = sprintf( '[als %1$s] wordt %2$d× geopend en %3$d× gesloten.', $naam, $n[0] ?? 0, $n[1] ?? 0 );
        }
    }

    // Opdrachten die op de onze lijken maar niet kloppen, zoals [per inschrijvng] of [bij twee].
    preg_match_all( '#\[/?(?:per|bij|als)\b[^\]]*\]#u', $tpl, $m );
    foreach ( array_unique( $m[0] ) as $tag ) {
        if ( ! preg_match( '#^\[/?(?:per inschrijving|bij één|bij een|bij meerdere|als [a-z_]+)\]$#u', $tag ) ) {
            $problemen[] = sprintf( 'Onbekende opdracht %s.', $tag );
        }
    }

    preg_match_all( '#\{([A-Za-z_]+)\}#', $tpl, $m );
    foreach ( array_unique( $m[1] ) as $naam ) {
        if ( isset( $vars['blok'][ $naam ] ) ) {
            if ( ! $html ) $problemen[] = sprintf( '{%s} is een blok en kan niet in het onderwerp.', $naam );
        } elseif ( ! in_array( $naam, $tekstvars, true ) ) {
            $problemen[] = sprintf( 'Onbekende variabele {%s}.', $naam );
        }
    }
    return $problemen;
}

/** Fouten in een hele e-mail (alle varianten, onderwerp én tekst). Leeg = klaar om te versturen. */
function arrahma_email_template_problemen( array $t ): array {
    $labels = arrahma_template_variant_labels();
    $uit    = [];
    foreach ( $t['varianten'] as $v => $inhoud ) {
        $pre = count( $t['varianten'] ) > 1 ? ( $labels[ $v ] ?? $v ) . ' — ' : '';
        if ( trim( (string) $inhoud['onderwerp'] ) === '' ) $uit[] = $pre . 'het onderwerp is leeg.';
        if ( trim( wp_strip_all_tags( (string) $inhoud['inhoud'] ) ) === '' ) $uit[] = $pre . 'de tekst is leeg.';
        foreach ( arrahma_template_problemen( (string) $inhoud['onderwerp'], false ) as $p ) $uit[] = $pre . 'onderwerp: ' . $p;
        foreach ( arrahma_template_problemen( (string) $inhoud['inhoud'], true ) as $p ) $uit[] = $pre . 'tekst: ' . $p;
    }
    return $uit;
}

/** Welke tekstvariant hoort bij deze rijen: '12plus' als niemand een kind is, anders 'kinderen'. */
function arrahma_template_variant_for( array $t, array $rows ): string {
    $v = $t['varianten'];
    if ( isset( $v['12plus'] ) && arrahma_email_doelgroep_soort( $rows ) === 'zelf' ) return '12plus';
    if ( isset( $v['kinderen'] ) ) return 'kinderen';
    return (string) array_keys( $v )[0];
}

function arrahma_render_email_from_template( array $t, string $email, array $rows, array $extra = [], bool $standaard = false ): array {
    $variant = arrahma_template_variant_for( $t, $rows );
    $v       = ( $standaard && isset( $t['standaard'][ $variant ] ) ) ? $t['standaard'][ $variant ] : $t['varianten'][ $variant ];
    $ctx     = arrahma_email_context( $email, $rows, $extra );

    $onderwerp = arrahma_render_template( (string) $v['onderwerp'], $ctx, false );
    $onderwerp = trim( arrahma_re( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( $onderwerp, ENT_QUOTES, 'UTF-8' ) ) ) );

    return [
        'variant'   => $variant,
        'onderwerp' => $onderwerp,
        'html'      => arrahma_render_template( (string) $v['inhoud'], $ctx, true ),
        'problemen' => array_merge(
            arrahma_template_problemen( (string) $v['onderwerp'], false ),
            arrahma_template_problemen( (string) $v['inhoud'], true )
        ),
    ];
}

function arrahma_render_email( string $key, string $email, array $rows, array $extra = [], bool $standaard = false ): ?array {
    $templates = arrahma_email_templates();
    if ( ! isset( $templates[ $key ] ) || empty( $rows ) ) return null;
    return arrahma_render_email_from_template( $templates[ $key ], $email, $rows, $extra, $standaard );
}

/** Verstuurt een e-mail op basis van de tekst met deze sleutel. */
function arrahma_send_template_email( string $key, string $email, array $rows, string $subject_prefix = '', array $extra = [], array $bijlagen = [] ): bool {
    if ( empty( $rows ) || ! $email ) return false;
    $r = arrahma_render_email( $key, $email, $rows, $extra );
    if ( ! $r ) return false;

    // Bevat een ingebouwde e-mail een fout, dan gaat de standaardtekst mee: de automatische
    // bevestiging bij aanmelden mag nooit stilletjes uitblijven door een typefout in wp-admin.
    // (Handmatig versturen van een e-mail met fouten wordt op de verzendpagina al tegengehouden.)
    if ( $r['problemen'] ) {
        if ( empty( arrahma_email_templates()[ $key ]['builtin'] ) ) return false;
        $r = arrahma_render_email( $key, $email, $rows, $extra, true );
    }
    return arrahma_wp_mail( $email, $subject_prefix . $r['onderwerp'], arrahma_email_wrap( $r['html'] ), $bijlagen );
}

/** Eenmalig: de correctiemail voor de zusters, voorheen in de code, als eigen e-mail opslaan. */
add_action( 'admin_init', 'arrahma_seed_email_templates' );

function arrahma_seed_email_templates(): void {
    if ( get_option( 'arrahma_email_templates_seed' ) ) return;
    $opgeslagen = get_option( ARRAHMA_TEMPLATES_OPTION, [] );
    if ( ! is_array( $opgeslagen ) ) $opgeslagen = [];

    $inhoud = <<<'TXT'
<h2>Assalam alaykoum wa rahmatullahi wa barakatuh,</h2>
Onlangs heb je van ons een e-mail ontvangen met de bevestiging van je plaatsing voor het Arabisch onderwijs. Die e-mail is helaas per vergissing verstuurd. Onze excuses voor de verwarring.

De lesdag en het tijdstip die in die e-mail stonden, zijn nog niet definitief. Je hoeft daar dus nog geen rekening mee te houden. Dat geldt ook voor de WhatsApp-groep die in die e-mail werd genoemd: daarover hoor je later meer.

<blockquote><strong>Binnenkort ontvang je van ons meer informatie over je plaatsing.</strong>
Heb je in de tussentijd vragen? Neem dan contact met ons op via <a href="mailto:lessen@vereniging-arrahma.nl">lessen@vereniging-arrahma.nl</a>.</blockquote>

JazakAllahu khayran voor je begrip.

{ondertekening}
TXT;

    // Zelfde sleutel als voorheen, zodat "al gemaild" in het verzendlog blijft kloppen.
    if ( ! isset( $opgeslagen['correctie_zusters'] ) ) {
        $opgeslagen['correctie_zusters'] = [
            'custom'       => true,
            'label'        => 'Correctie plaatsing zusters (eenmalig)',
            'omschrijving' => 'excuses voor de per vergissing verstuurde plaatsingsmail; meer informatie volgt. Mag weg zodra de echte plaatsing voor de zusters verstuurd is.',
            'categorieen'  => [ 'zusters_jongeren', 'zusters_volwassenen' ],
            'varianten'    => [ 'standaard' => [ 'onderwerp' => 'Correctie: plaatsing Arabisch onderwijs | Vereniging Arrahma', 'inhoud' => $inhoud ] ],
        ];
        update_option( ARRAHMA_TEMPLATES_OPTION, $opgeslagen, false );
    }
    update_option( 'arrahma_email_templates_seed', 1, false );
}

/** Voorbeeld in de editor: rendert de (nog niet opgeslagen) tekst voor een echte ontvanger. */
add_action( 'wp_ajax_arrahma_tpl_preview', 'arrahma_ajax_tpl_preview' );

function arrahma_ajax_tpl_preview(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'Geen rechten.' ], 403 );
    }
    check_ajax_referer( 'arrahma_tpl_preview' );

    $key       = sanitize_key( wp_unslash( $_POST['sleutel'] ?? '' ) );
    $templates = arrahma_email_templates();
    $in        = (array) ( $_POST['varianten'] ?? [] );
    if ( isset( $templates[ $key ] ) && ! empty( $templates[ $key ]['builtin'] ) ) {
        $t = $templates[ $key ];
        foreach ( array_keys( $t['varianten'] ) as $v ) {
            if ( isset( $in[ $v ] ) ) $t['varianten'][ $v ] = arrahma_sanitize_variant( $in[ $v ] );
        }
    } else {
        $t = arrahma_custom_record_naar_template( arrahma_custom_template_uit_post() );
    }

    $doelgroep = sanitize_key( wp_unslash( $_POST['doelgroep'] ?? '' ) );
    if ( ! in_array( $doelgroep, arrahma_active_categories(), true ) ) $doelgroep = '';

    $gekozen    = strtolower( sanitize_text_field( wp_unslash( $_POST['ontvanger'] ?? '' ) ) );
    $recipients = arrahma_email_recipients();
    if ( $gekozen !== '' && isset( $recipients[ $gekozen ] ) ) {
        $email = $recipients[ $gekozen ]['email'];
        $rows  = $recipients[ $gekozen ]['rows'];
    } else {
        $sample = arrahma_sample_row();
        $email  = $sample->email ?: 'voorbeeld@example.nl';
        $rows   = [ $sample ];
    }
    $rows = arrahma_filter_rows_by_categories( $rows, $t['categorieen'], $doelgroep );
    if ( empty( $rows ) ) {
        wp_send_json_error( [ 'message' => 'Deze ontvanger heeft geen inschrijving in de doelgroep van deze e-mail.' ], 400 );
    }

    $r         = arrahma_render_email_from_template( $t, $email, $rows, [ 'doelgroep' => $doelgroep ] );
    $verstuurd = '';
    if ( ! empty( $_POST['stuur'] ) ) {
        if ( $r['problemen'] ) wp_send_json_error( [ 'message' => 'Los eerst de fouten op.' ], 400 );
        $mij = wp_get_current_user()->user_email;
        if ( ! arrahma_wp_mail( $mij, '[VOORBEELD] ' . $r['onderwerp'], arrahma_email_wrap( $r['html'] ) ) ) {
            wp_send_json_error( [ 'message' => 'Versturen is mislukt.' ], 500 );
        }
        $verstuurd = $mij;
    }

    // Overgebleven {…} zijn onbekende variabelen: in het voorbeeld rood, zodat je ze ziet staan.
    $html   = arrahma_re( '#\{([A-Za-z_]+)\}#', '<span style="background:#fdeaea;color:#d32f2f;font-weight:700">{$1}</span>', arrahma_email_wrap( $r['html'] ) );
    $labels = arrahma_template_variant_labels();
    wp_send_json_success( [
        'onderwerp' => $r['onderwerp'],
        'html'      => $html,
        'problemen' => $r['problemen'],
        'variant'   => count( $t['varianten'] ) > 1 ? ( $labels[ $r['variant'] ] ?? $r['variant'] ) : '',
        'ontvanger' => $email,
        'verstuurd' => $verstuurd,
    ] );
}

// ─────────────────────────────────────────────────────────────
// ADMIN PAGINA: E-MAILTEKSTEN
// ─────────────────────────────────────────────────────────────
function arrahma_templates_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $opgeslagen = get_option( ARRAHMA_TEMPLATES_OPTION, [] );
    if ( ! is_array( $opgeslagen ) ) $opgeslagen = [];
    $builtin  = arrahma_builtin_email_templates();
    $notice   = '';
    $fout     = '';
    $bewerk   = isset( $_GET['bewerk'] ) ? sanitize_key( wp_unslash( $_GET['bewerk'] ) ) : '';
    $nieuw    = isset( $_GET['nieuw'] );
    $post_tpl = null;

    if ( isset( $_POST['arrahma_tpl_actie'], $_POST['_wpnonce'] ) && wp_verify_nonce( $_POST['_wpnonce'], 'arrahma_tpl' ) ) {
        $actie = sanitize_key( wp_unslash( $_POST['arrahma_tpl_actie'] ) );
        $key   = sanitize_key( wp_unslash( $_POST['sleutel'] ?? '' ) );

        if ( $actie === 'verwijder' && ! empty( $opgeslagen[ $key ]['custom'] ) ) {
            unset( $opgeslagen[ $key ] );
            update_option( ARRAHMA_TEMPLATES_OPTION, $opgeslagen, false );
            $notice = 'E-mail verwijderd.';
            $bewerk = '';
            $nieuw  = false;
        } elseif ( $actie === 'herstel' && isset( $builtin[ $key ] ) ) {
            unset( $opgeslagen[ $key ] );
            update_option( ARRAHMA_TEMPLATES_OPTION, $opgeslagen, false );
            $notice = 'Standaardtekst hersteld.';
            $bewerk = $key;
        } elseif ( $actie === 'opslaan' ) {
            $in = (array) ( $_POST['varianten'] ?? [] );
            if ( isset( $builtin[ $key ] ) ) {
                $rec = [ 'varianten' => [] ];
                foreach ( array_keys( $builtin[ $key ]['varianten'] ) as $v ) {
                    $rec['varianten'][ $v ] = arrahma_sanitize_variant( $in[ $v ] ?? [] );
                }
                $opgeslagen[ $key ] = $rec;
            } else {
                $rec = arrahma_custom_template_uit_post();
                if ( $rec['label'] === '' ) {
                    $fout     = 'Geef de e-mail een naam.';
                    $post_tpl = arrahma_custom_record_naar_template( $rec );
                } else {
                    if ( $key === '' || empty( $opgeslagen[ $key ]['custom'] ) ) {
                        $key = arrahma_nieuwe_template_sleutel( $rec['label'], $opgeslagen );
                    }
                    $opgeslagen[ $key ] = $rec;
                }
            }
            if ( $fout === '' ) {
                update_option( ARRAHMA_TEMPLATES_OPTION, $opgeslagen, false );
                $notice = 'Opgeslagen.';
                $bewerk = $key;
                $nieuw  = false;
            }
        }
    }

    $templates = arrahma_email_templates();
    if ( $nieuw || ( $bewerk !== '' && isset( $templates[ $bewerk ] ) ) ) {
        $t = $post_tpl ?: ( $nieuw ? arrahma_custom_record_naar_template( [] ) : $templates[ $bewerk ] );
        arrahma_render_template_editor( $nieuw ? '' : $bewerk, $t, $notice, $fout );
        return;
    }
    arrahma_render_template_lijst( $templates, $notice );
}

function arrahma_render_template_lijst( array $templates, string $notice ): void {
    $basis = admin_url( 'admin.php?page=arrahma-emailteksten' );
    ?>
    <div class="wrap">
      <h1 style="display:flex;align-items:center;gap:.5rem">
        <span class="dashicons dashicons-edit" style="font-size:1.5rem;margin-top:3px"></span>
        E-mailteksten
        <a href="<?= esc_url( $basis . '&nieuw=1' ) ?>" class="page-title-action">Nieuwe e-mail</a>
      </h1>
      <?php if ( $notice ) : ?><div class="notice notice-success is-dismissible"><p><?= esc_html( $notice ) ?></p></div><?php endif; ?>
      <p style="color:#555;max-width:760px">
        Pas hier de tekst van de e-mails aan of maak een nieuwe e-mail met gegevens van de ingeschrevenen.
        Opslaan is direct actief — er hoeft geen nieuwe pluginversie meer voor geüpload te worden.
        Versturen gaat zoals altijd via <a href="<?= esc_url( admin_url( 'admin.php?page=arrahma-emails' ) ) ?>">E-mails</a>.
      </p>
      <table class="wp-list-table widefat striped" style="max-width:980px;border-radius:8px;overflow:hidden">
        <thead><tr><th>E-mail</th><th>Voor wie</th><th style="width:170px">Soort</th><th style="width:150px">Status</th></tr></thead>
        <tbody>
        <?php foreach ( $templates as $key => $t ) :
            $problemen = arrahma_email_template_problemen( $t );
            $soort     = ! empty( $t['builtin'] ) ? ( ! empty( $t['aangepast'] ) ? 'Standaard (aangepast)' : 'Standaard' ) : 'Eigen e-mail';
        ?>
          <tr>
            <td><a href="<?= esc_url( $basis . '&bewerk=' . rawurlencode( $key ) ) ?>"><strong><?= esc_html( $t['label'] ) ?></strong></a>
              <?php if ( $t['omschrijving'] ) : ?><br><span style="color:#888;font-size:.85em"><?= esc_html( $t['omschrijving'] ) ?></span><?php endif; ?></td>
            <td><?= esc_html( arrahma_template_doelgroep_tekst( $t['categorieen'] ) ) ?></td>
            <td><?= esc_html( $soort ) ?></td>
            <td><?= $problemen
                ? '<span style="color:#d32f2f;font-weight:600">' . count( $problemen ) . ' fout' . ( count( $problemen ) > 1 ? 'en' : '' ) . '</span>'
                : '<span style="color:#2e7d32">Klaar om te versturen</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php
}

function arrahma_render_template_editor( string $key, array $t, string $notice, string $fout ): void {
    $labels     = arrahma_template_variant_labels();
    $vars       = arrahma_email_variabelen();
    $problemen  = arrahma_email_template_problemen( $t );
    $terug      = admin_url( 'admin.php?page=arrahma-emailteksten' );
    $ontvangers = arrahma_email_recipients();
    $kaart      = 'background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.25rem;margin-bottom:1rem';
    $editor_ids = [];
    foreach ( array_keys( $t['varianten'] ) as $v ) {
        // TinyMCE-id's mogen alleen kleine letters en underscores bevatten.
        $editor_ids[ $v ] = 'arrahma_tpl_' . ( $v === '12plus' ? 'twaalfplus' : $v );
    }
    $opdrachten = [
        '[bij één]…[/bij één]'           => '[bij één][/bij één]',
        '[bij meerdere]…[/bij meerdere]' => '[bij meerdere][/bij meerdere]',
        '[als aanhef] {aanhef}'          => '[als aanhef] {aanhef}[/als aanhef]',
        '[per inschrijving]…'            => '[per inschrijving]{voornaam}: {dag} om {tijd}[/per inschrijving]',
    ];
    ?>
    <div class="wrap">
      <h1 style="display:flex;align-items:center;gap:.5rem">
        <span class="dashicons dashicons-email" style="font-size:1.5rem;margin-top:3px"></span>
        <?= $key === '' ? 'Nieuwe e-mail' : esc_html( $t['label'] ) ?>
      </h1>
      <?php if ( $notice ) : ?><div class="notice notice-success is-dismissible"><p><?= esc_html( $notice ) ?></p></div><?php endif; ?>
      <?php if ( $fout ) : ?><div class="notice notice-error"><p><?= esc_html( $fout ) ?></p></div><?php endif; ?>
      <p><a href="<?= esc_url( $terug ) ?>" class="button">&larr; Alle e-mails</a></p>

      <?php if ( $problemen && $key !== '' ) : ?>
        <div class="notice notice-warning" style="max-width:980px">
          <p><strong>Deze e-mail kan pas verstuurd worden als dit is opgelost:</strong></p>
          <ul style="list-style:disc;margin:0 0 .75rem 1.5rem">
            <?php foreach ( $problemen as $p ) : ?><li><?= esc_html( $p ) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <div style="display:flex;gap:1.5rem;align-items:flex-start;flex-wrap:wrap">
        <form method="post" id="arrahma-tpl-form" style="flex:1 1 620px;min-width:0;max-width:900px">
          <?php wp_nonce_field( 'arrahma_tpl' ); ?>
          <input type="hidden" name="sleutel" value="<?= esc_attr( $key ) ?>">

          <?php if ( empty( $t['builtin'] ) ) : ?>
            <table class="form-table" role="presentation">
              <tr><th><label for="arrahma-tpl-label">Naam</label></th>
                <td><input type="text" id="arrahma-tpl-label" name="label" class="regular-text" value="<?= esc_attr( $t['label'] ) ?>">
                  <p class="description">Zo heet de e-mail op de verzendpagina.</p></td></tr>
              <tr><th><label for="arrahma-tpl-oms">Omschrijving</label></th>
                <td><input type="text" id="arrahma-tpl-oms" name="omschrijving" class="large-text" value="<?= esc_attr( $t['omschrijving'] ) ?>"></td></tr>
              <tr><th>Voor wie</th><td>
                <?php foreach ( arrahma_active_categories() as $c ) : ?>
                  <label style="display:block"><input type="checkbox" name="categorieen[]" value="<?= esc_attr( $c ) ?>" <?= checked( is_array( $t['categorieen'] ) && in_array( $c, $t['categorieen'], true ), true, false ) ?>> <?= esc_html( arrahma_category_labels()[ $c ] ?? $c ) ?></label>
                <?php endforeach; ?>
                <p class="description">Niets aangevinkt = alle doelgroepen. Wie er niet onder valt, is op de verzendpagina grijs.</p>
              </td></tr>
            </table>
          <?php else : ?>
            <p style="color:#555">Voor wie: <strong><?= esc_html( arrahma_template_doelgroep_tekst( $t['categorieen'] ) ) ?></strong> (vast bij deze e-mail).
              Schrijf gewoon tekst — de huisstijl wordt bij het versturen toegepast.</p>
          <?php endif; ?>

          <?php foreach ( $t['varianten'] as $v => $inhoud ) : ?>
            <?php if ( count( $t['varianten'] ) > 1 ) : ?>
              <h2 style="margin:2rem 0 .25rem"><?= esc_html( $labels[ $v ] ?? $v ) ?></h2>
              <p class="description" style="margin:0 0 .75rem"><?= $v === '12plus'
                  ? 'Voor e-mails waarin alleen jongeren en volwassenen staan (die zichzelf hebben ingeschreven).'
                  : 'Voor e-mails aan ouders — ook als er naast kinderen een volwassene op hetzelfde adres staat.' ?></p>
            <?php endif; ?>
            <p><label><strong>Onderwerp</strong><br>
              <input type="text" class="large-text arrahma-tpl-invoer" name="varianten[<?= esc_attr( $v ) ?>][onderwerp]" value="<?= esc_attr( $inhoud['onderwerp'] ) ?>"></label></p>
            <?php wp_editor( $inhoud['inhoud'], $editor_ids[ $v ], [
                'textarea_name' => 'varianten[' . $v . '][inhoud]',
                'textarea_rows' => 20,
                'media_buttons' => false,
                'tinymce'       => [
                    'block_formats' => 'Alinea=p;Begroeting=h2;Tussenkop=h3',
                    'toolbar1'      => 'formatselect,bold,italic,link,unlink,blockquote,bullist,numlist,undo,redo',
                    'toolbar2'      => '',
                ],
            ] ); ?>
          <?php endforeach; ?>

          <p class="submit" style="display:flex;gap:.5rem;flex-wrap:wrap">
            <button type="submit" name="arrahma_tpl_actie" value="opslaan" class="button button-primary">Opslaan</button>
            <?php if ( ! empty( $t['builtin'] ) && ! empty( $t['aangepast'] ) ) : ?>
              <button type="submit" name="arrahma_tpl_actie" value="herstel" class="button" onclick="return confirm('De aangepaste tekst vervangen door de standaardtekst?')">Standaardtekst herstellen</button>
            <?php endif; ?>
            <?php if ( empty( $t['builtin'] ) && $key !== '' ) : ?>
              <button type="submit" name="arrahma_tpl_actie" value="verwijder" class="button button-link-delete" onclick="return confirm('Deze e-mail verwijderen?')">Verwijderen</button>
            <?php endif; ?>
          </p>
        </form>

        <div style="flex:0 1 340px;min-width:280px">
          <div style="<?= esc_attr( $kaart ) ?>">
            <h2 style="margin-top:0;font-size:1rem">Voorbeeld</h2>
            <p style="margin:0 0 .5rem"><label>Ontvanger<br>
              <select id="arrahma-tpl-ontvanger" style="width:100%">
                <option value="">Voorbeeldgegevens (laatste inschrijving)</option>
                <?php foreach ( $ontvangers as $okey => $o ) : ?>
                  <option value="<?= esc_attr( $okey ) ?>"><?= esc_html( $o['email'] . ' — ' . implode( ', ', $o['names'] ) ) ?></option>
                <?php endforeach; ?>
              </select></label></p>
            <p style="margin:0 0 .75rem"><label>Doelgroep bij versturen<br>
              <select id="arrahma-tpl-doelgroep" style="width:100%">
                <option value="">Alle doelgroepen</option>
                <?php foreach ( arrahma_active_categories() as $c ) : ?>
                  <option value="<?= esc_attr( $c ) ?>"><?= esc_html( arrahma_category_labels()[ $c ] ?? $c ) ?></option>
                <?php endforeach; ?>
              </select></label></p>
            <button type="button" id="arrahma-tpl-toon" class="button button-secondary">Voorbeeld tonen</button>
            <button type="button" id="arrahma-tpl-stuur" class="button">Stuur naar mij</button>
            <p class="description" style="margin-top:.5rem">Gebruikt de tekst zoals die nu in de editor staat, ook als je nog niet hebt opgeslagen.</p>
          </div>

          <div style="<?= esc_attr( $kaart ) ?>">
            <h2 style="margin-top:0;font-size:1rem">Variabelen</h2>
            <p class="description" style="margin-top:0">Klik om in te voegen waar de cursor staat — ook in het onderwerp. Houd de muis erboven voor uitleg.</p>
            <?php foreach ( [ 'tekst' => 'Over de ontvanger', 'inschrijving' => 'Per inschrijving', 'blok' => 'Blokken (alleen in de tekst)' ] as $groep => $titel ) : ?>
              <p style="margin:.75rem 0 .25rem;font-weight:600"><?= esc_html( $titel ) ?></p>
              <?php foreach ( $vars[ $groep ] as $naam => $uitleg ) : ?>
                <button type="button" class="button button-small" style="margin:0 .25rem .3rem 0" data-invoegen="<?= esc_attr( '{' . $naam . '}' ) ?>" title="<?= esc_attr( $uitleg ) ?>">{<?= esc_html( $naam ) ?>}</button>
              <?php endforeach; ?>
            <?php endforeach; ?>
            <p class="description">"Per inschrijving"-variabelen buiten een herhaling tonen alle waarden samen, bijv. "Aisha en Yusuf".</p>
            <p style="margin:.75rem 0 .25rem;font-weight:600">Voorwaarden &amp; herhaling</p>
            <?php foreach ( $opdrachten as $knop => $tekst ) : ?>
              <button type="button" class="button button-small" style="margin:0 .25rem .3rem 0" data-invoegen="<?= esc_attr( $tekst ) ?>"><?= esc_html( $knop ) ?></button>
            <?php endforeach; ?>
            <p class="description">Opmaak: kies "Begroeting" of "Tussenkop" in het opmaakmenu; de citaatknop maakt een grijs infokader.</p>
          </div>
        </div>
      </div>

      <div id="arrahma-tpl-voorbeeld" hidden style="margin-top:1rem;max-width:900px">
        <div style="<?= esc_attr( $kaart ) ?>">
          <p style="margin:0 0 .25rem"><strong>Onderwerp:</strong> <span id="arrahma-tpl-onderwerp"></span></p>
          <p id="arrahma-tpl-info" style="margin:0;color:#666;font-size:.85rem"></p>
          <ul id="arrahma-tpl-problemen" style="list-style:disc;margin:.5rem 0 0 1.5rem;color:#d32f2f"></ul>
        </div>
        <iframe id="arrahma-tpl-frame" title="Voorbeeld van de e-mail" style="width:100%;height:900px;border:1px solid #e0e0e0;border-radius:10px;background:#f0f2f5"></iframe>
      </div>
    </div>

    <script>
    (function () {
      var form = document.getElementById('arrahma-tpl-form');
      if (!form) return;
      var AJAX   = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
      var NONCE  = <?php echo wp_json_encode( wp_create_nonce( 'arrahma_tpl_preview' ) ); ?>;
      var actief = <?php echo wp_json_encode( reset( $editor_ids ) ); ?>;
      var actiefInvoer = null;

      // Onthoud waar de cursor laatst stond: in een editor of in een onderwerpveld.
      if (window.jQuery) {
        jQuery(document).on('tinymce-editor-init', function (e, ed) {
          if (ed.id.indexOf('arrahma_tpl_') === 0) ed.on('focus', function () { actief = ed.id; actiefInvoer = null; });
        });
      }
      form.addEventListener('focusin', function (e) {
        var el = e.target;
        if (el.classList && el.classList.contains('arrahma-tpl-invoer')) { actiefInvoer = el; }
        else if (el.tagName === 'TEXTAREA' && el.id.indexOf('arrahma_tpl_') === 0) { actief = el.id; actiefInvoer = null; }
      });

      function inVeld(el, tekst) {
        var s = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length;
        var e = typeof el.selectionEnd === 'number' ? el.selectionEnd : s;
        el.value = el.value.slice(0, s) + tekst + el.value.slice(e);
        el.focus();
        el.selectionStart = el.selectionEnd = s + tekst.length;
      }
      function voegIn(tekst) {
        if (actiefInvoer) { inVeld(actiefInvoer, tekst); return; }
        var ed = window.tinymce ? window.tinymce.get(actief) : null;
        if (ed && !ed.isHidden()) { ed.focus(); ed.execCommand('mceInsertContent', false, tekst); return; }
        var ta = document.getElementById(actief);
        if (ta) inVeld(ta, tekst);
      }
      Array.prototype.forEach.call(document.querySelectorAll('[data-invoegen]'), function (b) {
        b.addEventListener('mousedown', function (e) { e.preventDefault(); }); // focus in de editor laten
        b.addEventListener('click', function () { voegIn(b.getAttribute('data-invoegen')); });
      });

      function vraag(stuur) {
        if (window.tinymce) window.tinymce.triggerSave();
        var fd = new FormData(form);
        fd.delete('_wpnonce');
        fd.delete('arrahma_tpl_actie');
        fd.append('action', 'arrahma_tpl_preview');
        fd.append('_ajax_nonce', NONCE);
        fd.append('ontvanger', document.getElementById('arrahma-tpl-ontvanger').value);
        fd.append('doelgroep', document.getElementById('arrahma-tpl-doelgroep').value);
        if (stuur) fd.append('stuur', '1');

        document.getElementById('arrahma-tpl-voorbeeld').hidden = false;
        var info = document.getElementById('arrahma-tpl-info');
        info.textContent = 'Bezig…';
        return fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fd })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j || !j.success) throw new Error((j && j.data && j.data.message) || 'Onbekende fout');
            var d = j.data;
            document.getElementById('arrahma-tpl-onderwerp').textContent = d.onderwerp;
            info.textContent = 'Aan: ' + d.ontvanger + (d.variant ? ' · tekst: ' + d.variant : '') +
                               (d.verstuurd ? ' · voorbeeld verstuurd naar ' + d.verstuurd : '');
            var ul = document.getElementById('arrahma-tpl-problemen');
            ul.innerHTML = '';
            (d.problemen || []).forEach(function (p) { var li = document.createElement('li'); li.textContent = p; ul.appendChild(li); });
            document.getElementById('arrahma-tpl-frame').srcdoc = d.html;
          })
          .catch(function (err) { info.textContent = 'Fout: ' + err.message; });
      }
      document.getElementById('arrahma-tpl-toon').addEventListener('click', function () { vraag(false); });
      document.getElementById('arrahma-tpl-stuur').addEventListener('click', function () {
        if (confirm('Dit voorbeeld naar je eigen e-mailadres sturen?')) vraag(true);
      });
    })();
    </script>
    <?php
}

// ─────────────────────────────────────────────────────────────
// OUDERAVOND: GEGROEPEERDE INSCHRIJVINGEN + PREFILL-LINK + E-MAIL
// ─────────────────────────────────────────────────────────────

/**
 * Groepeert alle inschrijvingen op e-mailadres (hoofdletterongevoelig).
 * Retourneert [ 'email@voorbeeld.nl' => [ 'email' => string, 'names' => string[], 'rows' => object[] ], ... ]
 * 'rows' bevat de volledige inschrijvingsrijen — nodig voor de bevestigingsmail met ingevulde gegevens.
 */
function arrahma_email_recipients(): array {
    global $wpdb;
    // Eén rij per les: een leerling met twee lessen krijgt in {lesmomenten} beide lessen, maar
    // staat in de namen maar één keer.
    $rows  = $wpdb->get_results( arrahma_les_rijen_sql() . " WHERE l.email != '' ORDER BY l.email, l.id, d.datum_inschrijving" );

    $recipients = [];
    foreach ( $rows as $row ) {
        if ( (string) $row->status === 'uitgeschreven' ) continue;
        // Deelnemers aan een eigen les krijgen geen bulkmail: die e-mails gaan over het Arabisch
        // onderwijs, en "alle doelgroepen" zou ze er anders stilzwijgend bij pakken.
        if ( arrahma_is_eigen_les( (string) $row->rooster ) ) continue;
        $key = strtolower( trim( $row->email ) );
        if ( ! isset( $recipients[ $key ] ) ) {
            $recipients[ $key ] = [ 'email' => $row->email, 'names' => [], 'rows' => [], 'ids' => [] ];
        }
        if ( ! isset( $recipients[ $key ]['ids'][ (int) $row->id ] ) ) {
            $recipients[ $key ]['ids'][ (int) $row->id ] = true;
            $recipients[ $key ]['names'][]               = trim( $row->voornaam . ' ' . $row->achternaam );
        }
        $recipients[ $key ]['rows'][] = $row;
    }

    return $recipients;
}

/**
 * Namen van een set inschrijvingsrijen (objecten óf arrays), in dezelfde volgorde. Eén keer per
 * leerling: sinds 1.30.0 kan één leerling met meerdere lessen in de rijen staan.
 */
function arrahma_names_from_rows( array $rows ): array {
    $uit  = [];
    $gezien = [];
    foreach ( array_values( $rows ) as $row ) {
        $r     = arrahma_row_to_array( $row );
        $naam  = trim( ( $r['voornaam'] ?? '' ) . ' ' . ( $r['achternaam'] ?? '' ) );
        $sleutel = ! empty( $r['id'] ) ? 'id:' . (int) $r['id'] : 'naam:' . $naam;
        if ( isset( $gezien[ $sleutel ] ) ) continue;
        $gezien[ $sleutel ] = true;
        $uit[] = $naam;
    }
    return $uit;
}

/** Doelgroepen waarvoor dit e-mailtype bedoeld is, of null als het voor alle doelgroepen geldt. */
function arrahma_email_type_categories( string $type ): ?array {
    return arrahma_email_types()[ $type ]['categorieen'] ?? null;
}

/**
 * De inschrijvingsrijen van één ontvanger die bij dit e-mailtype horen. Eén adres kan gemengd zijn
 * (een vader met kinderen die zichzelf ook inschreef), daarom per rij en niet per ontvanger.
 */
function arrahma_rows_for_email_type( array $rows, string $type, string $doelgroep = '' ): array {
    return arrahma_filter_rows_by_categories( $rows, arrahma_email_type_categories( $type ), $doelgroep );
}

/** Rijen binnen deze doelgroepen (null = alle), eventueel verder versmald tot één gekozen doelgroep. */
function arrahma_filter_rows_by_categories( array $rows, ?array $categorieen, string $doelgroep = '' ): array {
    if ( $doelgroep !== '' ) {
        $categorieen = $categorieen === null ? [ $doelgroep ] : array_values( array_intersect( $categorieen, [ $doelgroep ] ) );
    }
    if ( $categorieen === null ) return array_values( $rows );
    return array_values( array_filter( $rows, function ( $row ) use ( $categorieen ) {
        return in_array( arrahma_row_to_array( $row )['inschrijving_voor'] ?? '', $categorieen, true );
    } ) );
}

// ─────────────────────────────────────────────────────────────
// VERZENDLOG + BATCHGEWIJS VERSTUREN
// ─────────────────────────────────────────────────────────────

function arrahma_log_table(): string {
    global $wpdb;
    return $wpdb->prefix . ARRAHMA_LOG_TABLE;
}

/** Legt één verzendpoging vast — ook een mislukte, zodat je die gericht kunt herhalen. */
function arrahma_log_email( string $email, string $type, string $doelgroep, int $aantal, bool $gelukt ): void {
    global $wpdb;
    $wpdb->insert(
        arrahma_log_table(),
        [
            'email'      => $email,
            'email_type' => $type,
            'doelgroep'  => $doelgroep,
            'aantal'     => $aantal,
            'gelukt'     => $gelukt ? 1 : 0,
        ],
        [ '%s', '%s', '%s', '%d', '%d' ]
    );

    // Cache van arrahma_sent_log() ongeldig maken: er is zojuist iets bijgekomen.
    arrahma_sent_log( '', true );
}

/**
 * Wanneer kreeg elk adres dit e-mailtype voor het laatst met succes?
 * Retourneert [ 'ouder@voorbeeld.nl' => '2026-09-07 14:21:03', ... ].
 */
function arrahma_sent_log( string $type, bool $leeg_cache = false ): array {
    global $wpdb;

    // Per request cachen: de verzendlus vraagt dit voor elke ontvanger op. De cache wordt geleegd
    // zodra er iets in het log wordt geschreven, zodat lezen na versturen nooit verouderd is.
    static $cache = [];
    if ( $leeg_cache ) { $cache = []; return []; }
    if ( isset( $cache[ $type ] ) ) return $cache[ $type ];

    $rows = $wpdb->get_results( $wpdb->prepare(
        'SELECT email, MAX(verzonden_op) AS laatst FROM ' . arrahma_log_table()
        . ' WHERE email_type = %s AND gelukt = 1 GROUP BY email',
        $type
    ) );

    $log = [];
    foreach ( (array) $rows as $row ) {
        $log[ strtolower( $row->email ) ] = $row->laatst;
    }

    $cache[ $type ] = $log;
    return $log;
}

/**
 * Verstuurt één e-mail aan één ontvanger en legt het resultaat vast.
 *
 * Gedeeld door het batchgewijze (AJAX) pad en het gewone formulier-pad, zodat beide precies
 * dezelfde regels volgen. Retourneert 'verstuurd', 'overgeslagen' of 'mislukt'.
 */
function arrahma_send_to_recipient( array $recipient, string $type, string $doelgroep, bool $skip_sent, array $bijlagen = [] ): string {
    $rows = arrahma_rows_for_email_type( $recipient['rows'], $type, $doelgroep );
    if ( empty( $rows ) ) return 'overgeslagen';

    if ( $skip_sent && isset( arrahma_sent_log( $type )[ strtolower( $recipient['email'] ) ] ) ) {
        return 'overgeslagen';
    }

    $ok = arrahma_send_template_email( $type, $recipient['email'], $rows, '', [ 'doelgroep' => $doelgroep ], $bijlagen );

    arrahma_log_email( $recipient['email'], $type, $doelgroep, count( $rows ), $ok );
    return $ok ? 'verstuurd' : 'mislukt';
}

/**
 * Verstuurt één batch. De browser roept dit herhaald aan, telkens met de volgende ARRAHMA_BATCH_SIZE
 * ontvangers, zodat er nooit één verzoek is dat langer duurt dan een krappe max_execution_time.
 */
add_action( 'wp_ajax_arrahma_send_batch', 'arrahma_ajax_send_batch' );

// De bijlagenkiezer gebruikt de WordPress-mediabibliotheek; alleen laden op de verzendpagina.
add_action( 'admin_enqueue_scripts', function () {
    if ( ( $_GET['page'] ?? '' ) === 'arrahma-emails' && current_user_can( 'manage_options' ) ) {
        wp_enqueue_media();
    }
} );

function arrahma_ajax_send_batch(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'Geen rechten.' ], 403 );
    }
    check_ajax_referer( 'arrahma_send_emails' );

    $type      = sanitize_text_field( wp_unslash( $_POST['email_type'] ?? '' ) );
    $doelgroep = sanitize_text_field( wp_unslash( $_POST['doelgroep'] ?? '' ) );
    $skip_sent = ! empty( $_POST['skip_sent'] );
    $keys      = array_map( 'sanitize_text_field', (array) ( $_POST['recipients'] ?? [] ) );

    if ( ! isset( arrahma_email_types()[ $type ] ) ) {
        wp_send_json_error( [ 'message' => 'Onbekend e-mailtype.' ], 400 );
    }
    if ( arrahma_email_template_problemen( arrahma_email_templates()[ $type ] ) ) {
        wp_send_json_error( [ 'message' => 'De tekst van deze e-mail bevat fouten. Los die eerst op onder Inschrijvingen → E-mailteksten.' ], 400 );
    }
    if ( $doelgroep !== '' && ! in_array( $doelgroep, arrahma_active_categories(), true ) ) {
        $doelgroep = '';
    }
    if ( count( $keys ) > ARRAHMA_BATCH_SIZE ) {
        wp_send_json_error( [ 'message' => 'Batch is te groot.' ], 400 );
    }
    $bijlagen = arrahma_bijlagen_uit_request();
    if ( $bijlagen['fout'] !== '' ) {
        wp_send_json_error( [ 'message' => $bijlagen['fout'] ], 400 );
    }

    $recipients = arrahma_email_recipients();
    $resultaat  = [ 'verstuurd' => 0, 'overgeslagen' => 0, 'mislukt' => [] ];

    foreach ( $keys as $key ) {
        $key = strtolower( $key );
        if ( ! isset( $recipients[ $key ] ) ) { $resultaat['overgeslagen']++; continue; }

        $status = arrahma_send_to_recipient( $recipients[ $key ], $type, $doelgroep, $skip_sent, $bijlagen['paden'] );
        if ( $status === 'mislukt' ) {
            $resultaat['mislukt'][] = $recipients[ $key ]['email'];
        } else {
            $resultaat[ $status ]++;
        }
    }

    wp_send_json_success( $resultaat );
}

/** Aantal inschrijvingen per doelgroep voor één ontvanger, bijv. [ 'kinderen' => 2 ]. */
function arrahma_category_counts_for_recipient( array $recipient ): array {
    $counts = [];
    foreach ( $recipient['rows'] as $row ) {
        $cat = $row->inschrijving_voor;
        $counts[ $cat ] = ( $counts[ $cat ] ?? 0 ) + 1;
    }
    return $counts;
}

/** Bouwt een vooraf ingevulde Google Form-link voor één ouder. */
function arrahma_ouderavond_prefill_url( string $email, array $names ): string {
    return 'https://docs.google.com/forms/d/e/' . ARRAHMA_OUDERAVOND_FORM_ID . '/viewform'
        . '?usp=pp_url'
        . '&entry.' . ARRAHMA_OUDERAVOND_ENTRY_EMAIL . '=' . rawurlencode( $email )
        . '&entry.' . ARRAHMA_OUDERAVOND_ENTRY_KIND  . '=' . rawurlencode( implode( ', ', $names ) );
}

// ─────────────────────────────────────────────────────────────
// E-MAIL: GEGROEPEERDE MELDING NAAR BESTUUR (gezin)
// ─────────────────────────────────────────────────────────────
function arrahma_send_group_notification( array $rows, string $groep_id ) {
    $first = $rows[0];
    $to    = email_to_send_to( 'kinderen' );
    $count = count( $rows );

    // Gedeelde contact-, adres- en bankgegevens
    $shared  = arrahma_email_row( 'Contactpersoon',      $first['cp_voornaam'] . ' ' . $first['cp_achternaam'],                     false );
    $shared .= arrahma_email_row( 'Telefoon (WhatsApp)', $first['cp_telefoon'] ?: '—',                                             true );
    $shared .= arrahma_email_row( 'E-mailadres',         $first['email'],                                                          false );
    $shared .= arrahma_email_row( 'Adres',               $first['adres'] . ', ' . $first['postcode'] . ' ' . $first['woonplaats'], true );
    $shared .= arrahma_email_row( 'Rekeningnummer',      $first['rekeningnummer'],                                                 false );
    $shared .= arrahma_email_row( 'Naam rekeninghouder', $first['naam_rekeninghouder'],                                           true );
    $shared .= arrahma_email_row( 'Betaalwijze',         arrahma_betaalwijze_label( $first['betaalwijze'] ?? '' ),                 false );

    // Blok per kind
    $kinderen_html = '';
    $i = 0;
    foreach ( $rows as $r ) {
        $i++;
        $krows  = arrahma_email_row( 'Naam',                $r['voornaam'] . ' ' . $r['achternaam'], false );
        $krows .= arrahma_email_row( 'Geboortedatum',       $r['geboortedatum'] ?: '—',              true );
        $krows .= arrahma_email_row( 'Niveau',              arrahma_niveau_label( $r['niveau'] ),    false );
        $krows .= arrahma_email_row( 'Lesdagen (voorkeur)', arrahma_roster_label( $r['rooster'] ),   true );
        $kinderen_html .= '
        <p style="margin:22px 0 8px;font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#2d3a4a;">Kind ' . $i . '</p>
        <table width="100%" cellpadding="0" cellspacing="0" style="border-radius:6px;overflow:hidden;border:1px solid #e8eaed;">
          ' . $krows . '
        </table>';
    }

    $admin_url  = admin_url( 'admin.php?page=arrahma-inschrijvingen' );
    $inner_html = '
      <h2 style="margin:0 0 4px;font-size:20px;font-weight:700;color:#1a1a1a;">Nieuwe gezinsinschrijving — ' . $count . ' ' . ( $count === 1 ? 'kind' : 'kinderen' ) . '</h2>
      <p style="margin:0 0 24px;font-size:14px;color:#888;">Er is een gezinsinschrijving ontvangen via het formulier.</p>

      <p style="margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#2d3a4a;">Contact, adres &amp; bank</p>
      <table width="100%" cellpadding="0" cellspacing="0" style="border-radius:6px;overflow:hidden;border:1px solid #e8eaed;">
        ' . $shared . '
      </table>

      ' . $kinderen_html . '

      <div style="margin-top:28px;text-align:center;">
        <a href="' . esc_url( $admin_url ) . '" style="display:inline-block;background:#2d3a4a;color:#ffffff;text-decoration:none;font-size:13px;font-weight:700;letter-spacing:0.05em;text-transform:uppercase;padding:12px 28px;border-radius:50px;">
          Bekijk alle inschrijvingen &rarr;
        </a>
      </div>';

    $headers = [
        'Content-Type: text/html; charset=UTF-8',
        'From: Vereniging Arrahma <oudercomite@vereniging-arrahma.nl>',
    ];

    wp_mail( $to, 'Nieuwe gezinsinschrijving (' . $count . ' kinderen) — Vereniging Arrahma', arrahma_email_wrap( $inner_html ), $headers );
}

// ─────────────────────────────────────────────────────────────
// CSV EXPORT + DELETE — fire on admin_init, before any HTML output
// ─────────────────────────────────────────────────────────────
add_action( 'admin_init', function () {
    if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'arrahma-inschrijvingen' ) return;
    if ( ! current_user_can( 'manage_options' ) ) return;

    // CSV export
    if (
        isset( $_GET['export_csv'], $_GET['_wpnonce'] ) &&
        wp_verify_nonce( $_GET['_wpnonce'], 'arrahma_export_csv' )
    ) {
        arrahma_export_csv();
        exit;
    }

    // Delete single entry
    if (
        isset( $_GET['delete_entry'], $_GET['_wpnonce'] )
    ) {
        $id = intval( $_GET['delete_entry'] );
        if ( $id > 0 && wp_verify_nonce( $_GET['_wpnonce'], 'arrahma_delete_' . $id ) ) {
            global $wpdb;
            $wpdb->delete( $wpdb->prefix . ARRAHMA_TABLE, [ 'id' => $id ], [ '%d' ] );
            // Aanwezigheid en notities horen bij de persoon: bij verwijderen gaan ze mee.
            $wpdb->delete( $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE, [ 'inschrijving_id' => $id ], [ '%d' ] );
            $wpdb->delete( $wpdb->prefix . ARRAHMA_NOTITIE_TABLE, [ 'inschrijving_id' => $id ], [ '%d' ] );
            $wpdb->delete( $wpdb->prefix . ARRAHMA_DEELNAME_TABLE, [ 'inschrijving_id' => $id ], [ '%d' ] );
            wp_redirect( admin_url( 'admin.php?page=arrahma-inschrijvingen&arrahma_deleted=1' ) );
            exit;
        }
    }
} );

// ─────────────────────────────────────────────────────────────
// ADMIN MENU
// ─────────────────────────────────────────────────────────────
add_action( 'admin_menu', function () {
    add_menu_page(
        'Inschrijvingen',
        'Inschrijvingen',
        'manage_options',
        'arrahma-inschrijvingen',
        'arrahma_admin_page',
        'dashicons-groups',
        30
    );

    add_submenu_page(
        'arrahma-inschrijvingen',
        'E-mails versturen',
        'E-mails',
        'manage_options',
        'arrahma-emails',
        'arrahma_emails_page'
    );

    add_submenu_page(
        'arrahma-inschrijvingen',
        'E-mailteksten',
        'E-mailteksten',
        'manage_options',
        'arrahma-emailteksten',
        'arrahma_templates_page'
    );

    add_submenu_page(
        'arrahma-inschrijvingen',
        'Overzicht',
        'Overzicht',
        'manage_options',
        'arrahma-dashboard',
        'arrahma_dashboard_page'
    );

    add_submenu_page(
        'arrahma-inschrijvingen',
        'Instellingen',
        'Instellingen',
        'manage_options',
        'arrahma-instellingen',
        'arrahma_settings_page'
    );
} );

// ─────────────────────────────────────────────────────────────
// ADMIN PAGINA
// ─────────────────────────────────────────────────────────────
/**
 * Veldgroepen die je per eigen les kunt aanvinken: [ sleutel => [ label, kolommen ] ].
 * Naam, groep, status en categorie staan altijd aan — zonder die vier is een rij niet te plaatsen.
 * Niveau ontbreekt bewust: die lijst is de Arabische lesladder en zegt niets bij een eigen les.
 */
function arrahma_eigen_veld_groepen(): array {
    return [
        'telefoon'       => [ 'label' => 'Telefoonnummer',  'kolommen' => [ 'telefoon' ] ],
        'email'          => [ 'label' => 'E-mailadres',     'kolommen' => [ 'email' ] ],
        'geboortedatum'  => [ 'label' => 'Geboortedatum',   'kolommen' => [ 'geboortedatum' ] ],
        'adres'          => [ 'label' => 'Adres',           'kolommen' => [ 'adres', 'postcode', 'woonplaats' ] ],
        'contactpersoon' => [ 'label' => 'Contactpersoon',  'kolommen' => [ 'cp_anders', 'cp_voornaam', 'cp_achternaam', 'cp_telefoon' ] ],
    ];
}

/** Kolommen die bij een eigen les horen: de vaste vier plus wat is aangevinkt. */
function arrahma_eigen_kolommen( array $les ): array {
    $kolommen = [ 'voornaam', 'achternaam', 'rooster', 'status', 'inschrijving_voor' ];
    $groepen  = arrahma_eigen_veld_groepen();
    foreach ( (array) ( $les['velden'] ?? [] ) as $groep ) {
        if ( isset( $groepen[ $groep ] ) ) {
            $kolommen = array_merge( $kolommen, $groepen[ $groep ]['kolommen'] );
        }
    }
    return array_values( array_unique( $kolommen ) );
}

/**
 * Welke velden horen bij dit lesmoment? Voor een gewone groep alles uit $basis, voor een eigen les
 * alleen wat die les vraagt. $basis blijft leidend, zodat de bankuitsluiting van /docenten staat.
 */
function arrahma_slot_veldprofiel( string $slot, array $basis ): array {
    $les = arrahma_eigen_les( $slot );
    if ( ! $les ) return $basis;
    return array_values( array_intersect( $basis, arrahma_eigen_kolommen( $les ) ) );
}

/** Velden die handmatig bewerkt mogen worden — systeemvelden (id, groep_id, datum) blijven buiten bereik. */
function arrahma_editable_fields(): array {
    return [
        'inschrijving_voor', 'voornaam', 'achternaam', 'geboortedatum',
        'telefoon', 'email', 'adres', 'postcode', 'woonplaats',
        'niveau', 'rooster', 'rekeningnummer', 'naam_rekeninghouder',
        'betaalwijze', 'cp_anders', 'cp_voornaam', 'cp_achternaam', 'cp_telefoon',
        'status',
    ];
}

/**
 * Aantal inschrijvingen in een lesdagen-tijdslot, optioneel met uitzondering van één rij.
 * Bij bewerken mag de rij zelf niet tegen zijn eigen tijdslot meetellen.
 */
function arrahma_rooster_count( string $rooster, int $exclude_id = 0 ): int {
    global $wpdb;
    if ( $rooster === '' ) return 0;
    $d = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $l = $wpdb->prefix . ARRAHMA_TABLE;
    // Deelnames tellen, niet leerlingen: wie twee lessen volgt bezet in beide een plaats. De join
    // op de leerlingtabel houdt een deelname zonder leerling buiten de telling, zodat de aantallen
    // niet uiteenlopen met de lijsten (die ook alleen bestaande leerlingen tonen).
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$d} d INNER JOIN {$l} l ON l.id = d.inschrijving_id
         WHERE d.rooster = %s AND d.inschrijving_id != %d AND " . arrahma_actief_sql( 'd.status' ),
        $rooster,
        $exclude_id
    ) );
}

/** Lege beginwaarden voor een handmatig toegevoegde inschrijving. */
function arrahma_blank_entry_values(): array {
    $values = [];
    foreach ( arrahma_editable_fields() as $field ) {
        $values[ $field ] = '';
    }

    return array_merge( $values, [
        'inschrijving_voor'  => 'kinderen',
        'betaalwijze'        => 'maandelijks',
        'status'             => 'nieuw',
        'cp_anders'          => 0,
        'groep_id'           => '',
        'datum_inschrijving' => '',
    ] );
}

/**
 * Valideert en bewaart één inschrijving. Gedeeld door wp-admin en de beheerpagina op /docenten.
 *
 * $velden bepaalt welke kolommen meegaan: de docentenpagina laat de bankgegevens weg, en wat
 * er niet in staat blijft bij bewerken ongemoeid. Bij een nieuwe rij worden de overige kolommen
 * leeg ingevuld, want een paar daarvan zijn NOT NULL zonder standaardwaarde.
 *
 * Geeft [ 'id' => int, 'fouten' => string[] ]; $id is bij een nieuwe rij het nieuwe id.
 */
function arrahma_sla_inschrijving_op( int $id, array $values, array $velden, string $les = '' ): array {
    global $wpdb;
    $table  = $wpdb->prefix . ARRAHMA_TABLE;
    $nieuw  = ( $id === 0 );
    $fouten = [];
    $heeft  = function ( string $veld ) use ( $velden ) { return in_array( $veld, $velden, true ); };

    if ( $heeft( 'inschrijving_voor' ) && ! isset( arrahma_category_labels()[ $values['inschrijving_voor'] ?? '' ] ) ) {
        $fouten[] = 'Ongeldige categorie.';
    }
    if ( $heeft( 'voornaam' ) && trim( (string) ( $values['voornaam'] ?? '' ) ) === '' ) {
        $fouten[] = 'Voornaam en achternaam zijn verplicht.';
    } elseif ( $heeft( 'achternaam' ) && trim( (string) ( $values['achternaam'] ?? '' ) ) === '' ) {
        $fouten[] = 'Voornaam en achternaam zijn verplicht.';
    }
    // Een eigen les hoeft geen e-mailadres te vragen; dan mag het leeg blijven, maar wat er staat
    // moet wel kloppen. Het rooster uit $values, anders de les die bewerkt wordt, anders de eerste
    // les van de leerling. (Niet de roosterkolom op de leerlingrij: die staat sinds 1.30.0 stil.)
    if ( $heeft( 'rooster' ) ) {
        $rooster_nu = (string) ( $values['rooster'] ?? '' );
    } elseif ( $les !== '' ) {
        $rooster_nu = $les;
    } else {
        $rooster_nu = (string) ( arrahma_roosters_van( $id )[0] ?? '' );
    }
    $email_mag_leeg = arrahma_is_eigen_les( $rooster_nu )
        && ! in_array( 'email', arrahma_eigen_kolommen( arrahma_eigen_les( $rooster_nu ) ), true );

    if ( $heeft( 'email' ) ) {
        $adres = (string) ( $values['email'] ?? '' );
        if ( $adres === '' ? ! $email_mag_leeg : ! is_email( $adres ) ) {
            $fouten[] = 'Vul een geldig e-mailadres in.';
        }
    }
    if ( $heeft( 'geboortedatum' ) && (string) ( $values['geboortedatum'] ?? '' ) !== ''
        && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $values['geboortedatum'] ) ) {
        $fouten[] = 'Geboortedatum moet de vorm jjjj-mm-dd hebben.';
    }
    if ( $heeft( 'rooster' ) && (string) ( $values['rooster'] ?? '' ) !== ''
        && ! isset( arrahma_roster_labels()[ $values['rooster'] ] ) ) {
        $fouten[] = 'Ongeldig lesdagen-tijdslot.';
    }
    if ( $heeft( 'niveau' ) && (string) ( $values['niveau'] ?? '' ) !== ''
        && ! isset( arrahma_niveau_labels()[ $values['niveau'] ] ) ) {
        $fouten[] = 'Ongeldig niveau.';
    }
    if ( $heeft( 'status' ) && ! in_array( $values['status'] ?? '', arrahma_statussen(), true ) ) {
        $fouten[] = 'Ongeldige status.';
    }
    // Verhuizen naar een les die de leerling al volgt zou op (leerling, rooster) botsen.
    if ( ! $nieuw && $les !== '' && $heeft( 'rooster' ) ) {
        $naar = (string) ( $values['rooster'] ?? '' );
        if ( $naar !== '' && $naar !== $les && arrahma_volgt_les( $id, $naar ) ) {
            $fouten[] = 'Deze leerling volgt ' . arrahma_roster_label( $naar ) . ' al.';
        }
    }

    // Capaciteitscontrole: de rij zelf telt niet mee tegen zijn eigen tijdslot.
    $rooster = (string) ( $values['rooster'] ?? '' );
    $actief  = ! $heeft( 'status' ) || ( $values['status'] ?? '' ) !== 'uitgeschreven';
    if ( ! $fouten && $heeft( 'rooster' ) && $rooster !== '' && $actief ) {
        $bezet = arrahma_rooster_count( $rooster, $id );
        $cap   = arrahma_cap_for( $rooster );
        if ( $bezet >= $cap ) {
            $fouten[] = sprintf( 'Dit tijdslot zit vol (%d/%d) — %s. Kies een ander tijdslot.',
                $bezet, $cap, arrahma_roster_label( $rooster ) );
        }
    }
    if ( $fouten ) return [ 'id' => $id, 'fouten' => $fouten ];

    $kolommen = $nieuw ? arrahma_editable_fields() : $velden;
    $data     = [];
    $formats  = [];
    $leeg     = arrahma_blank_entry_values();

    // Het rooster van vóór deze bewerking; daarmee weet arrahma_deelname_bijwerken() welke
    // deelname het betreft. De klas-kolom op de leerlingrij wordt niet meer gebruikt.
    $oud_rooster = '';
    if ( ! $nieuw ) {
        $huidige     = arrahma_roosters_van( $id );
        $oud_rooster = $les !== '' && in_array( $les, $huidige, true )
            ? $les
            : ( count( $huidige ) === 1 ? (string) $huidige[0] : '' );
    }
    foreach ( $kolommen as $f ) {
        $waarde      = array_key_exists( $f, $values ) && $heeft( $f ) ? $values[ $f ] : ( $leeg[ $f ] ?? '' );
        $data[ $f ]  = ( $f === 'geboortedatum' ) ? ( $waarde ?: null ) : $waarde;
        $formats[]   = ( $f === 'cp_anders' ) ? '%d' : '%s';
    }

    if ( $nieuw ) {
        if ( $wpdb->insert( $table, $data, $formats ) === false ) {
            return [ 'id' => 0, 'fouten' => [ 'Opslaan in de database is mislukt.' ] ];
        }
        $id = (int) $wpdb->insert_id;
        arrahma_deelname_bijwerken( $id, $values, $velden, '' );
        return [ 'id' => $id, 'fouten' => [] ];
    }
    if ( $wpdb->update( $table, $data, [ 'id' => $id ], $formats, [ '%d' ] ) === false ) {
        return [ 'id' => $id, 'fouten' => [ 'Opslaan in de database is mislukt.' ] ];
    }
    arrahma_deelname_bijwerken( $id, $values, $velden, $oud_rooster );
    return [ 'id' => $id, 'fouten' => [] ];
}

/**
 * Schrijft de lesgebonden velden van een bewerking door naar de deelname.
 *
 * De formulieren leveren persoons- én lesvelden in één keer aan; hier gaan de lesvelden naar de
 * juiste deelname. Welke dat is: die van het oude rooster als het rooster wijzigt, anders de enige
 * deelname van de leerling. Heeft de leerling er meer en zegt het formulier niet welke, dan
 * gebeurt er bewust niets — dan is de les niet bepaald.
 *
 * Een rooster wijzigen betekent hier verplaatsen, niet een les erbij; lessen toevoegen gaat
 * straks via een eigen scherm.
 */
function arrahma_deelname_bijwerken( int $leerling, array $values, array $velden, string $oud_rooster ): void {
    global $wpdb;
    $tabel   = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $heeft   = function ( string $veld ) use ( $velden ) { return in_array( $veld, $velden, true ); };
    $rooster = $heeft( 'rooster' ) ? (string) ( $values['rooster'] ?? '' ) : '';

    $bestaand = arrahma_deelnames_van( $leerling );
    $doel     = null;
    if ( $oud_rooster !== '' ) {
        $doel = arrahma_deelname( $leerling, $oud_rooster );
    } elseif ( count( $bestaand ) === 1 ) {
        $doel = $bestaand[0];
    }

    // Rooster leeggemaakt: de leerling volgt deze les niet meer.
    if ( $heeft( 'rooster' ) && $rooster === '' ) {
        if ( $doel ) $wpdb->delete( $tabel, [ 'id' => (int) $doel['id'] ], [ '%d' ] );
        return;
    }

    $kolommen = [];
    if ( $heeft( 'rooster' ) )           $kolommen['rooster']           = $rooster;
    if ( $heeft( 'niveau' ) )            $kolommen['niveau']            = (string) ( $values['niveau'] ?? '' );
    if ( $heeft( 'status' ) )            $kolommen['status']            = (string) ( $values['status'] ?? 'nieuw' );
    if ( $heeft( 'inschrijving_voor' ) ) $kolommen['inschrijving_voor'] = (string) ( $values['inschrijving_voor'] ?? '' );

    if ( ! $doel ) {
        // Nog geen deelname: alleen aanmaken als we weten om welke les het gaat.
        if ( ( $kolommen['rooster'] ?? '' ) === '' ) return;
        $wpdb->insert( $tabel, array_merge( [
            'inschrijving_id'    => $leerling,
            'klas'               => '',
            'datum_inschrijving' => current_time( 'mysql' ),
        ], $kolommen ), null );
        return;
    }

    // Verhuist de leerling naar een ander blok, dan hoort hij niet meer bij zijn oude klas.
    if ( isset( $kolommen['rooster'] ) && $kolommen['rooster'] !== (string) $doel['rooster'] ) {
        if ( arrahma_volgt_les( $leerling, $kolommen['rooster'] ) ) return;   // zou botsen
        $kolommen['klas'] = '';
    }
    if ( $kolommen ) $wpdb->update( $tabel, $kolommen, [ 'id' => (int) $doel['id'] ], null, [ '%d' ] );
}

/**
 * Formulier voor één inschrijving (GET toont, POST slaat op).
 *
 * $id === 0 betekent: nieuwe inschrijving, handmatig toegevoegd vanuit het overzicht.
 * Dat verstuurt bewust géén e-mail — wie hier wordt ingevoerd komt van een papieren formulier
 * of een telefoontje en weet al dat hij is ingeschreven. Mailen kan daarna via "E-mails versturen".
 */
function arrahma_render_edit_form( int $id ) {
    global $wpdb;
    $table  = $wpdb->prefix . ARRAHMA_TABLE;
    $terug  = admin_url( 'admin.php?page=arrahma-inschrijvingen' );
    $nieuw  = ( $id === 0 );
    $entry  = null;

    if ( ! $nieuw ) {
        $entry = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
        if ( ! $entry ) {
            echo '<div class="wrap"><h1>Inschrijving bewerken</h1>'
               . '<div class="notice notice-error"><p>Inschrijving niet gevonden.</p></div>'
               . '<a href="' . esc_url( $terug ) . '" class="button">&larr; Terug naar overzicht</a></div>';
            return;
        }
    }

    $values  = $nieuw ? arrahma_blank_entry_values() : arrahma_row_to_array( $entry );
    $errors  = [];
    $notice  = '';

    // ── Lessen van een bestaande leerling: toevoegen, bijwerken, weghalen
    if ( ! $nieuw && isset( $_POST['arrahma_les_actie'], $_POST['_wpnonce'] ) && wp_verify_nonce( $_POST['_wpnonce'], 'arrahma_les_' . $id ) ) {
        $les_actie = sanitize_key( wp_unslash( $_POST['arrahma_les_actie'] ) );
        $rooster   = sanitize_key( wp_unslash( $_POST['rooster'] ?? '' ) );
        if ( $les_actie === 'verwijderen' ) {
            $bezwaar = arrahma_verwijder_deelname( $id, $rooster );
            $bezwaar === null ? $notice = 'Les weggehaald: ' . arrahma_roster_label( $rooster ) . '.' : $errors[] = $bezwaar;
        } elseif ( $les_actie === 'toevoegen' && arrahma_volgt_les( $id, $rooster ) ) {
            $errors[] = 'Deze leerling volgt die les al.';
        } elseif ( in_array( $les_actie, [ 'toevoegen', 'bijwerken' ], true ) ) {
            $fouten = arrahma_sla_deelname_op( $id, $rooster, [
                'niveau' => sanitize_key( wp_unslash( $_POST['niveau'] ?? '' ) ),
                'status' => sanitize_key( wp_unslash( $_POST['status'] ?? 'nieuw' ) ),
            ] );
            $fouten ? $errors = $fouten : $notice = ( $les_actie === 'toevoegen' ? 'Les toegevoegd: ' : 'Les bijgewerkt: ' ) . arrahma_roster_label( $rooster ) . '.';
        }
    }

    // Bij een bestaande leerling staan de lesvelden per les hieronder; dit formulier gaat dan alleen
    // over de persoon. Zonder die beperking zou opslaan de niet-getoonde lesvelden leeg maken —
    // en een leeg rooster haalt de les weg.
    $velden = $nieuw ? arrahma_editable_fields() : array_values( array_diff( arrahma_editable_fields(), arrahma_lesvelden() ) );

    // ── Opslaan
    if ( isset( $_POST['arrahma_save_entry'], $_POST['_wpnonce'] ) && wp_verify_nonce( $_POST['_wpnonce'], 'arrahma_edit_' . $id ) ) {
        foreach ( $velden as $f ) {
            $values[ $f ] = ( $f === 'cp_anders' )
                ? ( ! empty( $_POST[ $f ] ) ? 1 : 0 )
                : sanitize_text_field( wp_unslash( $_POST[ $f ] ?? '' ) );
        }

        // datum_inschrijving laten we bij een nieuwe rij aan de kolomstandaard (CURRENT_TIMESTAMP) over.
        $uitkomst = arrahma_sla_inschrijving_op( $id, $values, $velden );
        $errors   = $uitkomst['fouten'];

        if ( ! $errors ) {
            // Vanaf hier is het een gewone bewerking van de zojuist aangemaakte rij.
            // Zo levert een herladen pagina geen tweede inschrijving op.
            $notice = $nieuw ? 'Inschrijving toegevoegd. Er is geen e-mail verstuurd.' : 'Inschrijving bijgewerkt.';
            $id     = $uitkomst['id'];
            $nieuw  = false;
            $entry  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
            $values = arrahma_row_to_array( $entry );
        }
    }

    $txt = function ( $key ) use ( $values ) { return esc_attr( $values[ $key ] ?? '' ); };
    ?>
    <div class="wrap">
      <h1 style="display:flex;align-items:center;gap:.5rem">
        <span class="dashicons <?= $nieuw ? 'dashicons-plus-alt' : 'dashicons-edit' ?>" style="font-size:1.5rem;margin-top:3px"></span>
        <?php if ( $nieuw ) : ?>
          Nieuwe inschrijving
        <?php else : ?>
          Inschrijving bewerken <span style="color:#999;font-weight:400">#<?= (int) $id ?></span>
        <?php endif; ?>
      </h1>

      <?php if ( $nieuw ) : ?>
        <p style="color:#555;max-width:680px">
          Handmatig toevoegen, bijvoorbeeld na een papieren formulier of een telefoontje.
          Er wordt <strong>geen e-mail verstuurd</strong> — dat kan daarna via
          <a href="<?= esc_url( admin_url( 'admin.php?page=arrahma-emails' ) ) ?>">E-mails versturen</a>.
        </p>
      <?php endif; ?>

      <?php if ( $notice ) : ?>
        <div class="notice notice-success is-dismissible"><p><?= esc_html( $notice ) ?></p></div>
      <?php endif; ?>

      <?php if ( ! empty( $errors ) ) : ?>
        <div class="notice notice-error"><p><strong>Niet opgeslagen:</strong></p><ul style="margin:0 0 .5rem 1.25rem;list-style:disc">
          <?php foreach ( $errors as $e ) : ?><li><?= esc_html( $e ) ?></li><?php endforeach; ?>
        </ul></div>
      <?php endif; ?>

      <p><a href="<?= esc_url( $terug ) ?>" class="button">&larr; Terug naar overzicht</a></p>

      <?php
        // Na een geslaagde toevoeging wijst het formulier naar de bewerk-URL van de nieuwe rij,
        // zodat opnieuw opslaan bijwerkt in plaats van een tweede inschrijving aan te maken.
        $form_action = $nieuw
            ? admin_url( 'admin.php?page=arrahma-inschrijvingen&new_entry=1' )
            : admin_url( 'admin.php?page=arrahma-inschrijvingen&edit_entry=' . $id );
      ?>
      <form method="post" action="<?= esc_url( $form_action ) ?>">
        <?php wp_nonce_field( 'arrahma_edit_' . $id ); ?>

        <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:1.5rem 0 .5rem">Gegevens ingeschrevene</h2>
        <table class="form-table" role="presentation">
          <?php if ( $nieuw ) : ?>
          <tr>
            <th scope="row"><label for="inschrijving_voor">Categorie</label></th>
            <td>
              <select id="inschrijving_voor" name="inschrijving_voor">
                <?php foreach ( arrahma_category_labels() as $val => $label ) : ?>
                  <option value="<?= esc_attr( $val ) ?>" <?= selected( $values['inschrijving_voor'], $val, false ) ?>><?= esc_html( $label ) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
          </tr>
          <?php endif; ?>
          <tr>
            <th scope="row"><label for="voornaam">Voornaam</label></th>
            <td><input type="text" id="voornaam" name="voornaam" class="regular-text" value="<?= $txt( 'voornaam' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="achternaam">Achternaam</label></th>
            <td><input type="text" id="achternaam" name="achternaam" class="regular-text" value="<?= $txt( 'achternaam' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="geboortedatum">Geboortedatum</label></th>
            <td><input type="date" id="geboortedatum" name="geboortedatum" value="<?= $txt( 'geboortedatum' ) ?>"></td>
          </tr>
          <?php if ( $nieuw ) : ?>
          <tr>
            <th scope="row"><label for="niveau">Niveau</label></th>
            <td>
              <select id="niveau" name="niveau">
                <option value="">— Geen —</option>
                <?php foreach ( arrahma_niveau_labels() as $val => $label ) : ?>
                  <option value="<?= esc_attr( $val ) ?>" <?= selected( $values['niveau'], $val, false ) ?>><?= esc_html( $label ) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="rooster">Lesdagen</label></th>
            <td>
              <select id="rooster" name="rooster">
                <option value="">— Geen —</option>
                <?php
                // Staat de huidige groep niet meer in het rooster (verwijderd of gearchiveerd en
                // opgeruimd), dan hoort hij er alsnog bij te staan: anders wist opslaan de
                // plaatsing van deze leerling zonder dat iemand daarom vroeg.
                $huidig_rooster = (string) $values['rooster'];
                if ( $huidig_rooster !== '' && ! isset( arrahma_roster_labels()[ $huidig_rooster ] ) ) : ?>
                  <option value="<?= esc_attr( $huidig_rooster ) ?>" selected><?= esc_html( arrahma_roster_label( $huidig_rooster ) ) ?> — bestaat niet meer</option>
                <?php endif; ?>
                <?php foreach ( arrahma_roster_labels() as $val => $label ) :
                    $bezet_excl = arrahma_rooster_count( $val, $id );
                    $is_huidig  = ( $values['rooster'] === $val );
                    $bezet_disp = $bezet_excl + ( $is_huidig ? 1 : 0 );
                    $cap_val    = arrahma_cap_for( $val );
                    $vol        = $bezet_excl >= $cap_val;
                ?>
                  <option value="<?= esc_attr( $val ) ?>"
                          <?= selected( $values['rooster'], $val, false ) ?>
                          <?= ( $vol && ! $is_huidig ) ? 'disabled' : '' ?>>
                    <?= esc_html( $label ) ?> — <?= (int) $bezet_disp ?>/<?= (int) $cap_val ?><?= $vol && ! $is_huidig ? ' (vol)' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <p class="description">Volle tijdsloten kunnen niet gekozen worden. De capaciteit per lesblok/lesgroep stel je in bij <a href="<?= esc_url( admin_url( 'admin.php?page=arrahma-instellingen' ) ) ?>">Instellingen</a>.</p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="status">Status</label></th>
            <td>
              <select id="status" name="status">
                <?php foreach ( arrahma_statussen() as $s ) : ?>
                  <option value="<?= esc_attr( $s ) ?>" <?= selected( $values['status'], $s, false ) ?>><?= esc_html( ucfirst( $s ) ) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
          </tr>
          <?php endif; ?>
        </table>
        <?php if ( ! $nieuw ) : ?>
          <p class="description">Lessen, niveau en status staan per les onder dit formulier.</p>
        <?php endif; ?>

        <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:1.5rem 0 .5rem">Contact &amp; adres</h2>
        <table class="form-table" role="presentation">
          <tr>
            <th scope="row"><label for="email">E-mailadres</label></th>
            <td><input type="email" id="email" name="email" class="regular-text" value="<?= $txt( 'email' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="telefoon">Telefoonnummer</label></th>
            <td><input type="text" id="telefoon" name="telefoon" class="regular-text" value="<?= $txt( 'telefoon' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="adres">Adres</label></th>
            <td><input type="text" id="adres" name="adres" class="regular-text" value="<?= $txt( 'adres' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="postcode">Postcode</label></th>
            <td><input type="text" id="postcode" name="postcode" value="<?= $txt( 'postcode' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="woonplaats">Woonplaats</label></th>
            <td><input type="text" id="woonplaats" name="woonplaats" class="regular-text" value="<?= $txt( 'woonplaats' ) ?>"></td>
          </tr>
        </table>

        <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:1.5rem 0 .5rem">Contactpersoon</h2>
        <table class="form-table" role="presentation">
          <tr>
            <th scope="row">Afwijkende contactpersoon</th>
            <td>
              <label>
                <input type="checkbox" name="cp_anders" value="1" <?= checked( ! empty( $values['cp_anders'] ), true, false ) ?>>
                De contactpersoon is iemand anders dan de ingeschrevene
              </label>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="cp_voornaam">Voornaam contactpersoon</label></th>
            <td><input type="text" id="cp_voornaam" name="cp_voornaam" class="regular-text" value="<?= $txt( 'cp_voornaam' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="cp_achternaam">Achternaam contactpersoon</label></th>
            <td><input type="text" id="cp_achternaam" name="cp_achternaam" class="regular-text" value="<?= $txt( 'cp_achternaam' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="cp_telefoon">Telefoon contactpersoon</label></th>
            <td><input type="text" id="cp_telefoon" name="cp_telefoon" class="regular-text" value="<?= $txt( 'cp_telefoon' ) ?>"></td>
          </tr>
        </table>

        <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:1.5rem 0 .5rem">Betaling</h2>
        <table class="form-table" role="presentation">
          <tr>
            <th scope="row"><label for="rekeningnummer">Rekeningnummer (IBAN)</label></th>
            <td><input type="text" id="rekeningnummer" name="rekeningnummer" class="regular-text" value="<?= $txt( 'rekeningnummer' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="naam_rekeninghouder">Naam rekeninghouder</label></th>
            <td><input type="text" id="naam_rekeninghouder" name="naam_rekeninghouder" class="regular-text" value="<?= $txt( 'naam_rekeninghouder' ) ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="betaalwijze">Betaalwijze</label></th>
            <td>
              <select id="betaalwijze" name="betaalwijze">
                <?php foreach ( arrahma_betaalwijze_labels() as $val => $label ) : ?>
                  <option value="<?= esc_attr( $val ) ?>" <?= selected( $values['betaalwijze'], $val, false ) ?>><?= esc_html( $label ) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
          </tr>
        </table>

        <?php if ( ! empty( $values['datum_inschrijving'] ) ) : ?>
        <p style="color:#888;font-size:.85rem">
          Ingeschreven op <?= esc_html( date_i18n( 'd-m-Y H:i', strtotime( $values['datum_inschrijving'] ) ) ) ?><?php if ( ! empty( $values['groep_id'] ) ) : ?> · onderdeel van een gezinsinschrijving<?php endif; ?>
        </p>
        <?php endif; ?>

        <p class="submit">
          <button type="submit" name="arrahma_save_entry" value="1" class="button button-primary">
            <?= $nieuw ? 'Inschrijving toevoegen' : 'Wijzigingen opslaan' ?>
          </button>
          <a href="<?= esc_url( $terug ) ?>" class="button" style="margin-left:.5rem">Annuleren</a>
        </p>
      </form>
      <?php if ( ! $nieuw ) arrahma_render_lessen_sectie( $id ); ?>
    </div>
    <?php
}

/** De lesvelden: die horen sinds 1.30.0 bij een deelname, niet bij de persoon. */
function arrahma_lesvelden(): array {
    return [ 'inschrijving_voor', 'niveau', 'rooster', 'status' ];
}

/**
 * Sectie "Lessen" op het bewerkscherm in wp-admin: per les niveau en status, en een les erbij.
 * Elke regel is een eigen formulier — formulieren in elkaar nesten kan niet.
 */
function arrahma_render_lessen_sectie( int $id ): void {
    $action    = admin_url( 'admin.php?page=arrahma-inschrijvingen&edit_entry=' . $id );
    $nonce     = wp_nonce_field( 'arrahma_les_' . $id, '_wpnonce', true, false );
    $deelnames = arrahma_deelnames_van( $id );
    $niveaus   = function ( string $huidig ) {
        $html = '<option value="">— Geen —</option>';
        foreach ( arrahma_niveau_labels() as $val => $label ) {
            $html .= '<option value="' . esc_attr( $val ) . '"' . selected( $huidig, $val, false ) . '>' . esc_html( $label ) . '</option>';
        }
        return $html;
    };

    echo '<h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:2rem 0 .5rem">Lessen</h2>'
        . '<p style="color:#555;max-width:760px;margin-top:0">Volgt deze leerling meer lessen, dan staan ze hier allemaal — één inschrijving, '
        . 'niet een tweede. Weghalen kan alleen zolang er geen aanwezigheid op de les staat; anders zet je de status op Uitgeschreven.</p>';
    echo '<table class="widefat striped" style="max-width:980px"><thead><tr><th>Les</th><th>Klas</th><th>Niveau</th><th>Status</th><th></th></tr></thead><tbody>';
    if ( ! $deelnames ) echo '<tr><td colspan="5"><em>Nog geen les.</em></td></tr>';
    foreach ( $deelnames as $d ) {
        $r    = (string) $d['rooster'];
        $form = 'arrahma-les-' . md5( $r );
        echo '<tr><td><strong>' . esc_html( arrahma_roster_label( $r ) ) . '</strong><br><span style="color:#777">'
            . esc_html( arrahma_rooster_count( $r ) . '/' . arrahma_cap_for( $r ) . ' bezet' ) . '</span></td>'
            . '<td>' . esc_html( arrahma_klassen_van_slot( $r )[ (string) $d['klas'] ] ?? '—' ) . '</td>'
            . '<td><select name="niveau" form="' . esc_attr( $form ) . '">' . $niveaus( (string) $d['niveau'] ) . '</select></td>'
            . '<td><select name="status" form="' . esc_attr( $form ) . '">';
        foreach ( arrahma_statussen() as $st ) {
            echo '<option value="' . esc_attr( $st ) . '"' . selected( (string) $d['status'], $st, false ) . '>' . esc_html( arrahma_status_label( $st ) ) . '</option>';
        }
        echo '</select></td><td style="white-space:nowrap;text-align:right">'
            . '<form id="' . esc_attr( $form ) . '" method="post" action="' . esc_url( $action ) . '" style="display:inline">' . $nonce
            . '<input type="hidden" name="rooster" value="' . esc_attr( $r ) . '">'
            . '<button class="button" name="arrahma_les_actie" value="bijwerken">Opslaan</button></form> '
            . '<form method="post" action="' . esc_url( $action ) . '" style="display:inline" onsubmit="return confirm(\'Deze les weghalen bij de leerling?\')">' . $nonce
            . '<input type="hidden" name="rooster" value="' . esc_attr( $r ) . '">'
            . '<button class="button-link" style="color:#d32f2f" name="arrahma_les_actie" value="verwijderen">Weghalen</button></form></td></tr>';
    }
    echo '</tbody></table>';

    $gevolgd = array_map( 'strval', array_column( $deelnames, 'rooster' ) );
    echo '<form method="post" action="' . esc_url( $action ) . '" style="margin-top:1rem;display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;max-width:980px">' . $nonce
        . '<select name="rooster" required><option value="">Les toevoegen…</option>';
    foreach ( arrahma_roster_labels() as $val => $label ) {
        if ( in_array( (string) $val, $gevolgd, true ) || arrahma_slot_is_gearchiveerd( (string) $val ) ) continue;
        $vol = arrahma_rooster_count( (string) $val ) >= arrahma_cap_for( (string) $val );
        echo '<option value="' . esc_attr( $val ) . '"' . ( $vol ? ' disabled' : '' ) . '>' . esc_html( arrahma_slot_naam( (string) $val ) . ( $vol ? ' (vol)' : '' ) ) . '</option>';
    }
    echo '</select><select name="niveau">' . $niveaus( '' ) . '</select><select name="status">';
    foreach ( arrahma_statussen() as $st ) {
        echo '<option value="' . esc_attr( $st ) . '"' . selected( 'verwerkt', $st, false ) . '>' . esc_html( arrahma_status_label( $st ) ) . '</option>';
    }
    echo '</select><button class="button button-primary" name="arrahma_les_actie" value="toevoegen">Les toevoegen</button></form>';
}

function arrahma_admin_page() {
    global $wpdb;
    $table  = $wpdb->prefix . ARRAHMA_TABLE;
    $labels = arrahma_category_labels();

    // ── Bewerk- of toevoegformulier in plaats van de tabel
    if ( isset( $_GET['edit_entry'] ) ) {
        arrahma_render_edit_form( intval( $_GET['edit_entry'] ) );
        return;
    }
    if ( isset( $_GET['new_entry'] ) ) {
        arrahma_render_edit_form( 0 );
        return;
    }

    // ── Verwijderd melding
    if ( isset( $_GET['arrahma_deleted'] ) ) {
        echo '<div class="notice notice-success is-dismissible"><p>Inschrijving verwijderd.</p></div>';
    }

    // ── Status bijwerken
    if (
        isset( $_POST['arrahma_update_status'], $_POST['_wpnonce'] ) &&
        wp_verify_nonce( $_POST['_wpnonce'], 'arrahma_update_status' )
    ) {
        $id      = intval( $_POST['entry_id'] );
        $status  = sanitize_text_field( $_POST['new_status'] );
        $rooster = sanitize_key( wp_unslash( $_POST['rooster'] ?? '' ) );
        if ( in_array( $status, arrahma_statussen(), true ) ) {
            // De status hoort bij een les. Alleen een leerling zonder les heeft nog de oude status
            // op de leerlingrij.
            $fouten = $rooster !== ''
                ? arrahma_sla_deelname_op( $id, $rooster, [ 'status' => $status ] )
                : ( false === $wpdb->update( $table, [ 'status' => $status ], [ 'id' => $id ], [ '%s' ], [ '%d' ] ) ? [ 'Opslaan mislukt.' ] : [] );
            echo $fouten
                ? '<div class="notice notice-error is-dismissible"><p>' . esc_html( implode( ' ', $fouten ) ) . '</p></div>'
                : '<div class="notice notice-success is-dismissible"><p>Status bijgewerkt.</p></div>';
        }
    }

    // ── Filter: leerlingen met minstens één les in die status (of, zonder les, die status op de rij)
    $d      = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $filter = isset( $_GET['status_filter'] ) ? sanitize_text_field( $_GET['status_filter'] ) : '';
    $where  = $filter ? $wpdb->prepare(
        "WHERE id IN (SELECT inschrijving_id FROM {$d} WHERE status = %s)
            OR ( id NOT IN (SELECT inschrijving_id FROM {$d}) AND status = %s )",
        $filter, $filter
    ) : '';

    $entries = $wpdb->get_results( "SELECT * FROM {$table} {$where} ORDER BY datum_inschrijving DESC" );

    // Alle lessen in één keer, per leerling gegroepeerd: geen query per regel.
    $lessen_van = [];
    foreach ( $wpdb->get_results( "SELECT * FROM {$d} ORDER BY datum_inschrijving, id", ARRAY_A ) as $les ) {
        $lessen_van[ (int) $les['inschrijving_id'] ][] = $les;
    }

    // Tellingen per les-inschrijving: wie twee lessen volgt, telt twee keer mee.
    $counts = [ 'nieuw' => 0, 'verwerkt' => 0, 'afgewezen' => 0, 'uitgeschreven' => 0, 'totaal' => 0 ];
    $totals = $wpdb->get_results(
        "SELECT status, COUNT(*) AS cnt FROM {$d} GROUP BY status
         UNION ALL
         SELECT status, COUNT(*) AS cnt FROM {$table} WHERE id NOT IN (SELECT inschrijving_id FROM {$d}) GROUP BY status"
    );
    foreach ( $totals as $row ) {
        $counts[ $row->status ] = ( $counts[ $row->status ] ?? 0 ) + (int) $row->cnt;
        $counts['totaal']      += (int) $row->cnt;
    }

    $export_url = wp_nonce_url(
        admin_url( 'admin.php?page=arrahma-inschrijvingen&export_csv=1' ),
        'arrahma_export_csv'
    );

    $stat_colors = [
        'totaal'    => '#2d3a4a',
        'nieuw'     => '#1976d2',
        'verwerkt'  => '#388e3c',
        'afgewezen' => '#d32f2f',
        'uitgeschreven' => '#757575',
    ];
    ?>
    <div class="wrap">
      <h1 style="display:flex;align-items:center;gap:.5rem">
        <span class="dashicons dashicons-groups" style="font-size:1.5rem;margin-top:3px"></span>
        Inschrijvingen
      </h1>

      <!-- Stats -->
      <div style="display:flex;gap:1rem;margin:1.25rem 0 1.5rem;flex-wrap:wrap">
        <?php foreach ( $stat_colors as $label => $color ) : ?>
        <div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.5rem;min-width:90px;text-align:center;box-shadow:0 1px 4px rgba(0,0,0,.06)">
          <div style="font-size:2rem;font-weight:700;color:<?= esc_attr( $color ) ?>;line-height:1"><?= (int) $counts[ $label ] ?></div>
          <div style="font-size:.75rem;color:#888;margin-top:.25rem;text-transform:capitalize"><?= esc_html( $label ) ?></div>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- Filter + Export -->
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.75rem;flex-wrap:wrap;gap:.5rem">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
          <?php foreach ( [ '' => 'Alle', 'nieuw' => 'Nieuw', 'verwerkt' => 'Verwerkt', 'afgewezen' => 'Afgewezen', 'uitgeschreven' => 'Uitgeschreven' ] as $val => $lbl ) :
              $active = $filter === $val ? 'button-primary' : '';
              $url    = admin_url( 'admin.php?page=arrahma-inschrijvingen' . ( $val ? '&status_filter=' . $val : '' ) );
          ?>
          <a href="<?= esc_url( $url ) ?>" class="button <?= $active ?>"><?= esc_html( $lbl ) ?></a>
          <?php endforeach; ?>
        </div>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
          <a href="<?= esc_url( admin_url( 'admin.php?page=arrahma-inschrijvingen&new_entry=1' ) ) ?>" class="button button-primary" style="display:flex;align-items:center;gap:.35rem">
            <span class="dashicons dashicons-plus-alt2" style="margin-top:3px"></span> Nieuwe inschrijving
          </a>
          <a href="<?= esc_url( $export_url ) ?>" class="button button-secondary" style="display:flex;align-items:center;gap:.35rem">
            <span class="dashicons dashicons-download" style="margin-top:3px"></span> Exporteer als CSV
          </a>
        </div>
      </div>

      <!-- Table -->
      <table class="wp-list-table widefat fixed striped" style="border-radius:8px;overflow:hidden">
        <thead>
          <tr>
            <th style="width:36px">#</th>
            <th>Naam</th>
            <th>Categorie</th>
            <th>Contact</th>
            <th style="width:160px">Niveau &amp; lesdagen</th>
            <th style="width:100px">Datum</th>
            <th style="width:90px">Status</th>
            <th style="width:200px">Actie</th>
          </tr>
        </thead>
        <tbody>
        <?php if ( empty( $entries ) ) : ?>
          <tr><td colspan="8" style="text-align:center;padding:2.5rem;color:#999">Geen inschrijvingen gevonden.</td></tr>
        <?php else : foreach ( $entries as $e ) :
          $lessen = $lessen_van[ (int) $e->id ] ?? [];
          $pil    = function ( string $status ) use ( $stat_colors ) {
              $sc = $stat_colors[ $status ] ?? '#888';
              return '<span style="display:inline-block;padding:2px 10px;border-radius:50px;background:' . esc_attr( $sc ) . '1a;color:' . esc_attr( $sc )
                  . ';font-size:.78rem;font-weight:600;text-transform:capitalize">' . esc_html( $status ) . '</span>';
          };
        ?>
          <tr>
            <td><?= (int) $e->id ?></td>
            <td>
              <strong><?= esc_html( $e->voornaam . ' ' . $e->achternaam ) ?></strong>
              <?php if ( $e->geboortedatum ) : ?>
                <br><small style="color:#999"><?= esc_html( date_i18n( 'd M Y', strtotime( $e->geboortedatum ) ) ) ?></small>
              <?php endif; ?>
              <?php if ( ! empty( $e->groep_id ) ) : ?>
                <br><small title="<?= esc_attr( $e->groep_id ) ?>" style="display:inline-block;margin-top:2px;padding:1px 8px;border-radius:50px;background:rgba(45,58,74,.1);color:#2d3a4a;font-size:.7rem;font-weight:600">gezin</small>
              <?php endif; ?>
            </td>
            <td>
              <?php
                $cats = array_unique( array_map( function ( $l ) use ( $labels ) {
                    return $labels[ $l['inschrijving_voor'] ] ?? $l['inschrijving_voor'];
                }, $lessen ) );
                echo esc_html( $cats ? implode( ', ', $cats ) : ( $labels[ $e->inschrijving_voor ] ?? $e->inschrijving_voor ) );
              ?>
              <br><small style="color:#888"><?= esc_html( arrahma_betaalwijze_label( $e->betaalwijze ?? '' ) ) ?></small>
            </td>
            <td>
              <?php if ( $e->cp_anders && $e->cp_voornaam ) : ?>
                <strong><?= esc_html( $e->cp_voornaam . ' ' . $e->cp_achternaam ) ?></strong>
                <br><small style="color:#888"><?= esc_html( $e->cp_telefoon ) ?></small>
                <br><small style="color:#aaa">(contactpersoon)</small>
              <?php else : ?>
                <a href="mailto:<?= esc_attr( $e->email ) ?>"><?= esc_html( $e->email ) ?></a>
                <?php if ( $e->telefoon ) : ?>
                  <br><small style="color:#888"><?= esc_html( $e->telefoon ) ?></small>
                <?php endif; ?>
              <?php endif; ?>
            </td>
            <td>
              <?php if ( ! $lessen ) : ?>
                <small style="color:#888">Nog geen les</small>
              <?php else : foreach ( $lessen as $i => $l ) : ?>
                <?= $i ? '<br>' : '' ?><?= esc_html( $l['niveau'] !== '' ? arrahma_niveau_label( $l['niveau'] ) : '—' ) ?>
                <br><small style="color:#888"><?= esc_html( arrahma_roster_label( (string) $l['rooster'] ) ) ?></small>
              <?php endforeach; endif; ?>
            </td>
            <td><?= esc_html( date_i18n( 'd M Y', strtotime( $e->datum_inschrijving ) ) ) ?></td>
            <td>
              <?php if ( ! $lessen ) : ?>
                <?= $pil( (string) $e->status ) ?>
              <?php else : foreach ( $lessen as $i => $l ) : ?>
                <?= $i ? '<br>' : '' ?><?= $pil( (string) $l['status'] ) ?>
              <?php endforeach; endif; ?>
            </td>
            <td>
              <div style="display:flex;gap:5px;align-items:center;flex-wrap:wrap">
                <?php if ( count( $lessen ) <= 1 ) :
                    // Met één les (of geen) is snel de status zetten eenduidig; met meer lessen
                    // gaat het per les via het bewerkscherm.
                    $huidige = $lessen ? (string) $lessen[0]['status'] : (string) $e->status;
                ?>
                <form method="post" style="display:inline-flex;gap:5px;align-items:center">
                  <?php wp_nonce_field( 'arrahma_update_status' ); ?>
                  <input type="hidden" name="entry_id" value="<?= (int) $e->id ?>">
                  <input type="hidden" name="rooster" value="<?= esc_attr( $lessen ? (string) $lessen[0]['rooster'] : '' ) ?>">
                  <select name="new_status" style="padding:3px 6px;font-size:.8rem;border-radius:4px;border:1px solid #ccc">
                    <?php foreach ( arrahma_statussen() as $s ) : ?>
                    <option value="<?= $s ?>" <?= selected( $huidige, $s, false ) ?>><?= ucfirst( $s ) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" class="button" style="padding:3px 10px;font-size:.8rem">OK</button>
                </form>
                <?php else : ?>
                  <small style="color:#888"><?= count( $lessen ) ?> lessen</small>
                <?php endif; ?>
                <?php
                  $edit_url = admin_url( 'admin.php?page=arrahma-inschrijvingen&edit_entry=' . (int) $e->id );
                ?>
                <a href="<?= esc_url( $edit_url ) ?>"
                   class="button"
                   style="padding:3px 8px;font-size:.8rem;display:inline-flex;align-items:center;gap:3px">
                  <span class="dashicons dashicons-edit" style="font-size:14px;width:14px;height:14px;margin-top:1px"></span>
                </a>
                <?php
                  $delete_url = wp_nonce_url(
                      admin_url( 'admin.php?page=arrahma-inschrijvingen&delete_entry=' . (int) $e->id ),
                      'arrahma_delete_' . (int) $e->id
                  );
                ?>
                <a href="<?= esc_url( $delete_url ) ?>"
                   class="button"
                   style="padding:3px 8px;font-size:.8rem;color:#d32f2f;border-color:#d32f2f;display:inline-flex;align-items:center;gap:3px"
                   onclick="return confirm('Weet je zeker dat je deze inschrijving wilt verwijderen? Dit kan niet ongedaan worden gemaakt.')">
                  <span class="dashicons dashicons-trash" style="font-size:14px;width:14px;height:14px;margin-top:1px"></span>
                </a>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>

      <p style="margin-top:.75rem;color:#aaa;font-size:.8rem">
        <?= count( $entries ) ?> inschrijving<?= count( $entries ) !== 1 ? 'en' : '' ?> weergegeven.
      </p>
    </div>
    <?php
}

// ─────────────────────────────────────────────────────────────
// ADMIN PAGINA: OUDERAVOND UITNODIGEN
// ─────────────────────────────────────────────────────────────
/**
 * Voorbeeldrij voor test-e-mails: de meest recente echte inschrijving zodat de test
 * er realistisch uitziet, of een duidelijk herkenbare placeholder als de tabel leeg is.
 */
function arrahma_sample_row(): object {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_TABLE;
    // Deelnemers aan een eigen les krijgen geen bulkmail; als voorbeeld in de editor zeggen ze
    // dus niets — de voorbeeldweergave zou bij hen altijd "geen ontvangers" tonen.
    $uitsluiten = array_keys( arrahma_eigen_lessen() );
    $waar       = $uitsluiten
        ? $wpdb->prepare( 'WHERE COALESCE(d.rooster, l.rooster) NOT IN (' . implode( ',', array_fill( 0, count( $uitsluiten ), '%s' ) ) . ')', $uitsluiten )
        : '';
    $row   = $wpdb->get_row( arrahma_les_rijen_sql() . " {$waar} ORDER BY l.datum_inschrijving DESC LIMIT 1" );

    if ( $row ) return $row;

    return (object) [
        'voornaam'            => 'Test',
        'achternaam'          => 'Kind',
        'geboortedatum'       => '2018-01-01',
        'inschrijving_voor'   => 'kinderen',
        'niveau'              => 'basis',
        'rooster'             => 'za_zo_blok1',
        'email'               => '',
        'telefoon'            => '0600000000',
        'cp_anders'           => 0,
        'cp_voornaam'         => '',
        'cp_achternaam'       => '',
        'cp_telefoon'         => '',
        'adres'               => 'Teststraat 1',
        'postcode'            => '1234 AB',
        'woonplaats'          => 'Almere',
        'rekeningnummer'      => 'NL00TEST0123456789',
        'naam_rekeninghouder' => 'Test Rekeninghouder',
        'betaalwijze'         => 'maandelijks',
        'groep_id'            => null,
        'datum_inschrijving'  => current_time( 'mysql' ),
    ];
}

function arrahma_emails_page() {
    $recipients = arrahma_email_recipients();
    $result     = null;

    $email_types = arrahma_email_types();
    $types       = wp_list_pluck( $email_types, 'label' );

    // E-mails met een fout in de tekst kunnen niet verstuurd worden (ook niet als test).
    $problemen_per_type = [];
    foreach ( arrahma_email_templates() as $k => $tpl ) {
        $problemen_per_type[ $k ] = arrahma_email_template_problemen( $tpl );
    }

    // ── Versturen (na bevestiging via nonce-form)
    if (
        isset( $_POST['arrahma_send_emails'], $_POST['_wpnonce'] ) &&
        wp_verify_nonce( $_POST['_wpnonce'], 'arrahma_send_emails' )
    ) {
        $type      = sanitize_text_field( wp_unslash( $_POST['email_type'] ?? '' ) );
        $doelgroep = sanitize_text_field( wp_unslash( $_POST['doelgroep'] ?? '' ) );
        $selected  = array_map( 'sanitize_text_field', (array) ( $_POST['recipients'] ?? [] ) );

        if ( $doelgroep !== '' && ! in_array( $doelgroep, arrahma_active_categories(), true ) ) {
            $doelgroep = '';
        }

        if ( ! isset( $types[ $type ] ) ) {
            $result = [ 'error' => 'Kies een geldig e-mailtype.' ];
        } elseif ( ! empty( $problemen_per_type[ $type ] ) ) {
            $result = [ 'error' => 'De tekst van deze e-mail bevat fouten. Los die eerst op onder Inschrijvingen → E-mailteksten.' ];
        } elseif ( empty( $selected ) ) {
            $result = [ 'error' => 'Selecteer minimaal één ontvanger.' ];
        } elseif ( ( $bijlagen = arrahma_bijlagen_uit_request() )['fout'] !== '' ) {
            $result = [ 'error' => $bijlagen['fout'] ];
        } else {
            // Terugvalpad zonder JavaScript. Normaal verstuurt de browser batchgewijs via AJAX;
            // dit pad doet alles in één verzoek en kan dus vastlopen op max_execution_time.
            // Het volgt wel exact dezelfde regels, inclusief overslaan en loggen.
            $skip_sent = ! empty( $_POST['skip_sent'] );
            $sent      = 0;
            $overgesl  = 0;
            $mislukt   = 0;
            foreach ( $selected as $key ) {
                $key = strtolower( $key );
                if ( ! isset( $recipients[ $key ] ) ) continue;

                $status = arrahma_send_to_recipient( $recipients[ $key ], $type, $doelgroep, $skip_sent, $bijlagen['paden'] );
                if ( $status === 'verstuurd' )    $sent++;
                elseif ( $status === 'mislukt' )  $mislukt++;
                else                              $overgesl++;
            }
            $result = [
                'sent'         => $sent,
                'label'        => $types[ $type ],
                'overgeslagen' => $overgesl,
                'mislukt'      => $mislukt,
                'doelgroep'    => $doelgroep !== '' ? ( arrahma_category_labels()[ $doelgroep ] ?? $doelgroep ) : '',
            ];
        }
    }

    // ── Testmail (naar een los, zelf opgegeven adres — telt niet als echte verzending)
    $test_result = null;
    if (
        isset( $_POST['arrahma_send_test'], $_POST['_wpnonce_test'] ) &&
        wp_verify_nonce( $_POST['_wpnonce_test'], 'arrahma_send_test' )
    ) {
        $test_type  = sanitize_text_field( wp_unslash( $_POST['arrahma_send_test'] ) );
        $test_email = sanitize_email( wp_unslash( $_POST['test_email'] ?? '' ) );

        if ( ! isset( $types[ $test_type ] ) ) {
            $test_result = [ 'error' => 'Kies een geldig e-mailtype.' ];
        } elseif ( ! empty( $problemen_per_type[ $test_type ] ) ) {
            $test_result = [ 'error' => 'De tekst van deze e-mail bevat fouten. Los die eerst op onder Inschrijvingen → E-mailteksten.' ];
        } elseif ( ! is_email( $test_email ) ) {
            $test_result = [ 'error' => 'Vul een geldig e-mailadres in.' ];
        } elseif ( ( $test_bijlagen = arrahma_bijlagen_uit_request() )['fout'] !== '' ) {
            $test_result = [ 'error' => $test_bijlagen['fout'] ];
        } else {
            $ok = arrahma_send_template_email( $test_type, $test_email, [ arrahma_sample_row() ], '[TEST] ', [], $test_bijlagen['paden'] );
            $test_result = $ok
                ? [ 'sent_to' => $test_email, 'label' => $types[ $test_type ], 'bijlagen' => $test_bijlagen['namen'] ]
                : [ 'error' => 'De testmail kon niet worden verstuurd. Controleer de mailinstellingen van de site.' ];
        }
    }

    // Verzendlog per e-mailtype, zodat de tabel "al gemaild" kan tonen en de JS kan overslaan.
    // Bewust ná het verzendblok: anders toont de pagina na een verzending nog de oude stand.
    $sent_logs = [];
    foreach ( array_keys( $email_types ) as $t ) {
        $sent_logs[ $t ] = arrahma_sent_log( $t );
    }
    ?>
    <div class="wrap">
      <h1 style="display:flex;align-items:center;gap:.5rem">
        <span class="dashicons dashicons-email-alt" style="font-size:1.5rem;margin-top:3px"></span>
        E-mails versturen
      </h1>

      <?php if ( isset( $result['error'] ) ) : ?>
        <div class="notice notice-error is-dismissible"><p><?= esc_html( $result['error'] ) ?></p></div>
      <?php elseif ( isset( $result['sent'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p>
          <?= esc_html( $result['label'] ) ?><?php if ( ! empty( $result['doelgroep'] ) ) : ?> (alleen <?= esc_html( $result['doelgroep'] ) ?>)<?php endif; ?>
          verstuurd naar <?= (int) $result['sent'] ?> ontvanger<?= $result['sent'] !== 1 ? 's' : '' ?>.
          <?php if ( ! empty( $result['overgeslagen'] ) ) : ?>
            <?= (int) $result['overgeslagen'] ?> overgeslagen (geen inschrijving in de gekozen doelgroep, of al eerder gemaild).
          <?php endif; ?>
          <?php if ( ! empty( $result['mislukt'] ) ) : ?>
            <strong style="color:#d32f2f"><?= (int) $result['mislukt'] ?> mislukt</strong> — die staan als mislukt in het verzendlog en kun je opnieuw proberen.
          <?php endif; ?>
        </p></div>
      <?php endif; ?>

      <?php if ( isset( $test_result['error'] ) ) : ?>
        <div class="notice notice-error is-dismissible"><p><?= esc_html( $test_result['error'] ) ?></p></div>
      <?php elseif ( isset( $test_result['sent_to'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p>
          Testmail "<?= esc_html( $test_result['label'] ) ?>" verstuurd naar <?= esc_html( $test_result['sent_to'] ) ?> (met voorbeeldgegevens van de meest recente inschrijving)<?php if ( ! empty( $test_result['bijlagen'] ) ) : ?>, met bijlage<?= count( $test_result['bijlagen'] ) > 1 ? 'n' : '' ?>: <?= esc_html( implode( ', ', $test_result['bijlagen'] ) ) ?><?php endif; ?>.
        </p></div>
      <?php endif; ?>

      <div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1.25rem 1.5rem;max-width:680px;margin-bottom:1.5rem">
        <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:0 0 .5rem">Testmail versturen</h2>
        <p style="color:#888;font-size:.85rem;margin:0 0 1rem">
          Stuurt één van de twee e-mails naar een adres naar keuze, gevuld met de gegevens van de meest recente inschrijving (onderwerp krijgt een "[TEST]" voorvoegsel). Handig om het uiterlijk te controleren zonder een echte ouder te mailen.
        </p>
        <form method="post" style="display:flex;gap:.6rem;flex-wrap:wrap;align-items:center">
          <?php wp_nonce_field( 'arrahma_send_test', '_wpnonce_test' ); ?>
          <span id="arrahma-test-bijlagen" hidden></span>
          <input type="email" name="test_email" required placeholder="jouw@email.nl" class="regular-text" style="min-width:220px">
          <?php foreach ( $email_types as $val => $meta ) : ?>
            <button type="submit" name="arrahma_send_test" value="<?= esc_attr( $val ) ?>" class="button" <?= ! empty( $problemen_per_type[ $val ] ) ? 'disabled title="Deze e-mail bevat fouten"' : '' ?>>Test: <?= esc_html( $meta['label'] ) ?></button>
          <?php endforeach; ?>
        </form>
      </div>

      <p style="color:#555;max-width:680px">
        Verstuurt één e-mail per geselecteerde ontvanger (gegroepeerd op e-mailadres, dus een gezin krijgt één e-mail voor al hun kinderen).
        De lijst bevat iedereen met een e-mailadres, dus ook jongeren en volwassenen die zichzelf hebben ingeschreven —
        per e-mailtype worden de ontvangers die er niet voor in aanmerking komen grijs en niet aanvinkbaar.
        Versturen gebeurt in blokken van <?= (int) ARRAHMA_BATCH_SIZE ?>, met een voortgangsbalk. Dat voorkomt dat een grote
        verzending vastloopt op de tijdslimiet van de server, en je ziet na elk blok waar je bent. Elke verzending wordt
        gelogd, dus als er iets afbreekt kun je met "Sla over wie deze e-mail al heeft gehad" gewoon de rest oppakken.
      </p>

      <?php if ( empty( $recipients ) ) : ?>
        <p style="color:#999">Geen inschrijvingen met een e-mailadres gevonden.</p>
      <?php else : ?>

        <form method="post" id="arrahma-email-form">
          <?php wp_nonce_field( 'arrahma_send_emails' ); ?>

          <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:1.5rem 0 .5rem">Welke e-mail?</h2>
          <p style="margin:0 0 .5rem;font-size:.85rem"><a href="<?= esc_url( admin_url( 'admin.php?page=arrahma-emailteksten' ) ) ?>">Teksten bewerken of een nieuwe e-mail maken &rarr;</a></p>
          <fieldset style="margin-bottom:1.25rem">
            <?php
              // Type -> toegestane doelgroepen, zodat de JS dezelfde grens kan trekken als de server.
              $type_cats = [];
              foreach ( $email_types as $val => $meta ) { $type_cats[ $val ] = $meta['categorieen']; }
            ?>
            <?php $eerste = true; foreach ( $email_types as $val => $meta ) :
                $cats     = $meta['categorieen'];
                $cat_tekst = $cats === null
                    ? ''
                    : ' Alleen voor ' . implode( ', ', array_map(
                        function ( $c ) { return arrahma_category_labels()[ $c ] ?? $c; },
                        $cats
                      ) ) . '.';
            ?>
              <?php $kapot = ! empty( $problemen_per_type[ $val ] ); ?>
              <label style="display:block;margin-bottom:.4rem<?= $kapot ? ';opacity:.6' : '' ?>">
                <input type="radio" name="email_type" value="<?= esc_attr( $val ) ?>" data-label="<?= esc_attr( $meta['label'] ) ?>" <?= $kapot ? 'disabled' : checked( $eerste, true, false ) ?>>
                <strong><?= esc_html( $meta['label'] ) ?></strong>
                <span style="color:#888">— <?= esc_html( $meta['omschrijving'] ) ?><?= esc_html( $cat_tekst ) ?></span>
                <?php if ( $kapot ) : ?><span style="color:#d32f2f"> — bevat fouten, eerst oplossen onder <a href="<?= esc_url( admin_url( 'admin.php?page=arrahma-emailteksten&bewerk=' . rawurlencode( $val ) ) ) ?>">E-mailteksten</a>.</span><?php endif; ?>
              </label>
            <?php if ( ! $kapot ) $eerste = false; endforeach; ?>
          </fieldset>

          <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:1.5rem 0 .5rem">Welke doelgroep?</h2>
          <p style="color:#888;font-size:.85rem;margin:0 0 .5rem;max-width:680px">
            Beperkt de e-mail tot één doelgroep. Staan er op één e-mailadres bijvoorbeeld twee kinderen én een
            volwassene, dan stuur je met "Kinderen" alleen de plaatsing van de twee kinderen — de volwassene
            staat er dan niet in en krijgt zijn eigen e-mail wanneer jij die verstuurt.
          </p>
          <select name="doelgroep" id="arrahma-doelgroep" style="min-width:280px;margin-bottom:1.25rem">
            <option value="">Alle doelgroepen — alles in één e-mail</option>
            <?php foreach ( arrahma_active_categories() as $cat ) : ?>
              <option value="<?= esc_attr( $cat ) ?>"><?= esc_html( arrahma_category_labels()[ $cat ] ?? $cat ) ?></option>
            <?php endforeach; ?>
          </select>

          <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:1.5rem 0 .5rem">Bijlagen (optioneel)</h2>
          <p style="color:#888;font-size:.85rem;margin:0 0 .5rem;max-width:680px">
            Word, Excel, PowerPoint (.pptx) of PDF uit de mediabibliotheek, maximaal <?= (int) ARRAHMA_BIJLAGE_MAX ?> bestanden en samen <?= (int) ARRAHMA_BIJLAGE_MAX_MB ?> MB.
            Elke ontvanger krijgt dezelfde bijlagen; ze gaan ook mee met de testmail hierboven.
            Let op: bestanden in de mediabibliotheek zijn via hun link openbaar — zet er geen persoonsgegevens in.
          </p>
          <div id="arrahma-bijlagen" style="margin-bottom:1.25rem;max-width:680px">
            <ul id="arrahma-bijlagen-lijst" style="margin:0 0 .5rem;padding:0;list-style:none"></ul>
            <button type="button" class="button" id="arrahma-bijlage-kies"><span class="dashicons dashicons-paperclip" style="margin-top:3px"></span> Bijlage kiezen</button>
          </div>

          <label style="display:block;margin-bottom:1.25rem">
            <input type="checkbox" name="skip_sent" id="arrahma-skip-sent" value="1" checked>
            <strong>Sla over wie deze e-mail al heeft gehad</strong>
            <span style="color:#888">— aan laten staan om dubbele e-mails te voorkomen; uitzetten om bewust opnieuw te versturen.</span>
          </label>

          <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:1.5rem 0 .5rem">Naar wie?</h2>
          <table class="wp-list-table widefat fixed striped" style="max-width:800px;border-radius:8px;overflow:hidden">
            <thead>
              <tr>
                <td class="check-column" style="width:2.5rem;padding:8px 0 8px 10px">
                  <input type="checkbox" id="arrahma-cb-all" title="Alles selecteren">
                </td>
                <th>E-mailadres</th>
                <th>Ingeschreven</th>
                <th style="width:230px">Doelgroep(en)</th>
                <th style="width:70px">Aantal</th>
                <th style="width:150px">Al gemaild</th>
              </tr>
            </thead>
            <tbody>
              <?php
                $cat_labels = arrahma_category_labels();
                foreach ( $recipients as $key => $r ) :
                  $cat_counts = arrahma_category_counts_for_recipient( $r );
                  $cats       = array_map(
                      function ( $cat ) use ( $cat_labels ) { return $cat_labels[ $cat ] ?? $cat; },
                      array_keys( $cat_counts )
                  );
              ?>
                <tr data-key="<?= esc_attr( $key ) ?>" data-counts="<?= esc_attr( wp_json_encode( $cat_counts ) ) ?>">
                  <th scope="row" class="check-column" style="padding:8px 0 8px 10px">
                    <input type="checkbox" name="recipients[]" value="<?= esc_attr( $key ) ?>">
                  </th>
                  <td><?= esc_html( $r['email'] ) ?></td>
                  <td><?= esc_html( implode( ', ', $r['names'] ) ) ?></td>
                  <td style="color:#666;font-size:.85em"><?= esc_html( implode( ', ', $cats ) ) ?></td>
                  <td class="arrahma-aantal"><?= count( $r['names'] ) ?></td>
                  <td class="arrahma-gemaild" style="color:#888;font-size:.85em">—</td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>

          <p class="submit">
            <button type="submit" name="arrahma_send_emails" value="1" class="button button-primary" id="arrahma-send-btn">
              Verstuur naar geselecteerde ontvangers
            </button>
            <span id="arrahma-selected-count" style="margin-left:.75rem;color:#888;font-size:.85rem">0 geselecteerd</span>
          </p>

          <!-- Voortgang tijdens het batchgewijs versturen; JS toont dit zodra er verzonden wordt. -->
          <div id="arrahma-progress" style="display:none;max-width:800px;margin:0 0 1.5rem">
            <div style="background:#e6e9ec;border-radius:50px;height:10px;overflow:hidden">
              <div id="arrahma-progress-bar" style="background:#2d3a4a;height:100%;width:0;transition:width .25s"></div>
            </div>
            <p id="arrahma-progress-text" style="margin:.5rem 0 0;color:#555;font-size:.9rem"></p>
            <ul id="arrahma-progress-fouten" style="margin:.25rem 0 0 1.25rem;color:#d32f2f;font-size:.85rem;list-style:disc"></ul>
          </div>
        </form>

        <script>
        (function () {
          var form = document.getElementById('arrahma-email-form');
          if (!form) return;

          var all       = document.getElementById('arrahma-cb-all');
          var counter   = document.getElementById('arrahma-selected-count');
          var doelgroep = document.getElementById('arrahma-doelgroep');

          // Per e-mailtype de toegestane doelgroepen; null = alle. Zelfde bron als de server.
          var TYPE_CATS  = <?php echo wp_json_encode( $type_cats ); ?>;
          // Per e-mailtype: welk adres kreeg 'm wanneer voor het laatst met succes.
          var SENT_LOG   = <?php echo wp_json_encode( $sent_logs ); ?>;
          var BATCH_SIZE = <?php echo (int) ARRAHMA_BATCH_SIZE; ?>;
          var AJAX_URL   = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
          var NONCE      = <?php echo wp_json_encode( wp_create_nonce( 'arrahma_send_emails' ) ); ?>;

          // ── Bijlagen: kiezen uit de mediabibliotheek (alleen Word, Excel, PowerPoint, PDF)
          var BIJLAGE_MAX = <?php echo (int) ARRAHMA_BIJLAGE_MAX; ?>;
          var BIJLAGE_MIME = [
            'application/pdf', 'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation'
          ];
          var bijlagen = [];   // [{ id, naam, grootte }]
          var kader;

          function toonBijlagen() {
            var lijst = document.getElementById('arrahma-bijlagen-lijst');
            lijst.innerHTML = '';
            bijlagen.forEach(function (b, i) {
              var li = document.createElement('li');
              li.style.cssText = 'display:flex;align-items:center;gap:.5rem;padding:.35rem .6rem;margin-bottom:.35rem;background:#f4f6f8;border-radius:6px';
              li.innerHTML = '<span class="dashicons dashicons-media-document"></span><span style="flex:1"></span><span style="color:#888;font-size:.85em"></span>' +
                             '<button type="button" class="button-link" style="color:#d32f2f">Verwijderen</button>';
              li.children[1].textContent = b.naam;
              li.children[2].textContent = b.grootte || '';
              li.querySelector('button').addEventListener('click', function () { bijlagen.splice(i, 1); toonBijlagen(); });
              lijst.appendChild(li);
            });
            // Verborgen velden in beide formulieren (verzenden en testmail), zodat ook het pad zonder JS ze meestuurt.
            [form.querySelector('#arrahma-bijlagen'), document.getElementById('arrahma-test-bijlagen')].forEach(function (houder) {
              if (!houder) return;
              houder.querySelectorAll('input[name="bijlagen[]"]').forEach(function (el) { el.remove(); });
              bijlagen.forEach(function (b) {
                var inp = document.createElement('input');
                inp.type = 'hidden'; inp.name = 'bijlagen[]'; inp.value = b.id;
                houder.appendChild(inp);
              });
            });
            document.getElementById('arrahma-bijlage-kies').disabled = bijlagen.length >= BIJLAGE_MAX;
          }

          document.getElementById('arrahma-bijlage-kies').addEventListener('click', function () {
            if (!window.wp || !wp.media) { alert('De mediabibliotheek kon niet worden geladen. Herlaad de pagina.'); return; }
            if (!kader) {
              kader = wp.media({
                title: 'Bijlage kiezen (Word, Excel, PowerPoint of PDF)',
                button: { text: 'Toevoegen als bijlage' },
                multiple: 'add',
                library: { type: BIJLAGE_MIME }
              });
              kader.on('select', function () {
                kader.state().get('selection').each(function (m) {
                  var a = m.toJSON();
                  if (BIJLAGE_MIME.indexOf(a.mime) === -1) { alert(a.filename + ' is geen Word-, Excel-, PowerPoint- of PDF-bestand.'); return; }
                  if (bijlagen.some(function (b) { return b.id === a.id; })) return;
                  if (bijlagen.length >= BIJLAGE_MAX) { alert('Maximaal ' + BIJLAGE_MAX + ' bijlagen.'); return; }
                  bijlagen.push({ id: a.id, naam: a.filename, grootte: a.filesizeHumanReadable });
                });
                toonBijlagen();
              });
            }
            kader.open();
          });

          function boxes() { return form.querySelectorAll('input[name="recipients[]"]'); }
          function checkedBoxes() { return form.querySelectorAll('input[name="recipients[]"]:checked'); }
          function enabledBoxes() { return form.querySelectorAll('input[name="recipients[]"]:not(:disabled)'); }
          function huidigType() {
            var t = form.querySelector('input[name="email_type"]:checked');
            return t ? t.value : '';
          }

          /** De doelgroepen die overblijven na het e-mailtype én de handmatige doelgroepkeuze. */
          function actieveCategorieen() {
            var vanType = TYPE_CATS[huidigType()] || null;   // null = alle
            var gekozen = doelgroep && doelgroep.value ? doelgroep.value : '';
            if (!gekozen) return vanType;                     // null of de lijst van het type
            if (!vanType) return [gekozen];
            return vanType.indexOf(gekozen) !== -1 ? [gekozen] : [];
          }

          /** Hoeveel inschrijvingen van deze ontvanger vallen binnen de actieve doelgroepen? */
          function aantalVoorRij(rij, cats) {
            var counts = {};
            try { counts = JSON.parse(rij.dataset.counts || '{}'); } catch (e) { counts = {}; }
            return Object.keys(counts).reduce(function (som, cat) {
              return som + ((cats === null || cats.indexOf(cat) !== -1) ? counts[cat] : 0);
            }, 0);
          }

          // Ontvangers zonder inschrijving in de gekozen doelgroep gaan op slot: wel zichtbaar
          // (je wilt de hele lijst kunnen overzien), maar grijs, uitgevinkt en niet aan te vinken.
          // Het aantal toont wat er daadwerkelijk in de e-mail komt, niet het totaal op dat adres.
          function pasTypeToe() {
            var cats = actieveCategorieen();
            boxes().forEach(function (cb) {
              var rij    = cb.closest('tr');
              var aantal = aantalVoorRij(rij, cats);
              var kan    = aantal > 0;

              cb.disabled = !kan;
              if (!kan) cb.checked = false;
              rij.style.opacity = kan ? '' : '.45';
              rij.title = kan ? '' : 'Geen inschrijving in de gekozen doelgroep.';

              var cel = rij.querySelector('.arrahma-aantal');
              if (cel) cel.textContent = aantal;

              // "Al gemaild" hoort bij het gekozen e-mailtype, dus die kolom volgt de keuze.
              var gemaild = (SENT_LOG[huidigType()] || {})[rij.dataset.key];
              var gcel    = rij.querySelector('.arrahma-gemaild');
              if (gcel) {
                gcel.textContent = gemaild ? gemaild.replace(' ', ' · ').slice(0, 16) : '—';
                gcel.style.color = gemaild ? '#a06800' : '#888';
              }
            });
            updateCount();
          }

          function updateCount() {
            var n = checkedBoxes().length;
            var beschikbaar = enabledBoxes().length;
            counter.textContent = n + ' van ' + beschikbaar + ' geselecteerd';
            all.checked = (n > 0 && n === beschikbaar);
            all.indeterminate = (n > 0 && n < beschikbaar);
          }

          all.addEventListener('change', function () {
            var state = this.checked;
            enabledBoxes().forEach(function (cb) { cb.checked = state; });
            updateCount();
          });

          boxes().forEach(function (cb) { cb.addEventListener('change', updateCount); });
          form.querySelectorAll('input[name="email_type"]').forEach(function (r) {
            r.addEventListener('change', pasTypeToe);
          });
          if (doelgroep) doelgroep.addEventListener('change', pasTypeToe);

          // ── Batchgewijs versturen ──
          // Eén verzoek per BATCH_SIZE ontvangers in plaats van alles in één keer: zo loopt een
          // verzending van tientallen e-mails nooit tegen max_execution_time aan, en zie je na
          // elke batch waar je bent. Breekt er iets af, dan staat in het verzendlog wie al
          // gemaild is — met "Sla over wie deze e-mail al heeft gehad" pak je de rest gewoon op.
          var bezig = false;

          function toonVoortgang(gedaan, totaal, mislukt) {
            var vak = document.getElementById('arrahma-progress');
            vak.style.display = 'block';
            document.getElementById('arrahma-progress-bar').style.width =
              (totaal ? Math.round((gedaan / totaal) * 100) : 0) + '%';
            document.getElementById('arrahma-progress-text').textContent =
              gedaan + ' van ' + totaal + ' verwerkt' + (mislukt.length ? ' — ' + mislukt.length + ' mislukt' : '');
            var lijst = document.getElementById('arrahma-progress-fouten');
            lijst.innerHTML = mislukt.map(function (m) {
              var li = document.createElement('li');
              li.textContent = m;
              return li.outerHTML;
            }).join('');
          }

          function verstuurBatch(keys, type, dg, skip) {
            var body = new URLSearchParams();
            body.append('action', 'arrahma_send_batch');
            body.append('_ajax_nonce', NONCE);
            body.append('email_type', type);
            body.append('doelgroep', dg);
            if (skip) body.append('skip_sent', '1');
            keys.forEach(function (k) { body.append('recipients[]', k); });
            bijlagen.forEach(function (b) { body.append('bijlagen[]', b.id); });

            return fetch(AJAX_URL, { method: 'POST', credentials: 'same-origin', body: body })
              .then(function (res) { return res.json(); })
              .then(function (json) {
                if (!json || !json.success) throw new Error((json && json.data && json.data.message) || 'Onbekende fout');
                return json.data;
              });
          }

          form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (bezig) return;

            var boxenAan = Array.prototype.slice.call(checkedBoxes());
            if (!boxenAan.length) { alert('Selecteer minimaal één ontvanger.'); return; }

            var type  = form.querySelector('input[name="email_type"]:checked');
            var label = type ? type.dataset.label : 'e-mail';
            var dg    = doelgroep && doelgroep.value ? doelgroep.value : '';
            var dgTxt = dg ? ' (alleen ' + doelgroep.options[doelgroep.selectedIndex].text + ')' : '';
            var skip  = document.getElementById('arrahma-skip-sent');
            var skipJa = skip ? skip.checked : false;

            var bijlTxt = bijlagen.length ? ' met ' + bijlagen.length + ' bijlage(n) (' + bijlagen.map(function (b) { return b.naam; }).join(', ') + ')' : ' zonder bijlagen';
            if (!confirm('Verstuur "' + label + '"' + dgTxt + bijlTxt + ' naar ' + boxenAan.length +
                         ' ontvanger(s)? Dit gebeurt in blokken van ' + BATCH_SIZE + '.')) return;

            var keys    = boxenAan.map(function (cb) { return cb.value; });
            var totaal  = keys.length;
            var gedaan  = 0;
            var mislukt = [];
            var knop    = document.getElementById('arrahma-send-btn');

            bezig = true;
            knop.disabled = true;
            knop.textContent = 'Bezig met versturen…';
            toonVoortgang(0, totaal, mislukt);

            (function volgende() {
              if (!keys.length) {
                bezig = false;
                knop.disabled = false;
                knop.textContent = 'Verstuur naar geselecteerde ontvangers';
                document.getElementById('arrahma-progress-text').textContent =
                  'Klaar: ' + (totaal - mislukt.length) + ' van ' + totaal + ' verwerkt' +
                  (mislukt.length ? ' — ' + mislukt.length + ' mislukt (zie hieronder)' : '') +
                  '. Herlaad de pagina om het verzendlog bij te werken.';
                return;
              }

              var batch = keys.splice(0, BATCH_SIZE);
              verstuurBatch(batch, type ? type.value : '', dg, skipJa)
                .then(function (data) {
                  gedaan += batch.length;
                  if (data.mislukt && data.mislukt.length) mislukt = mislukt.concat(data.mislukt);
                  toonVoortgang(gedaan, totaal, mislukt);
                  volgende();
                })
                .catch(function (err) {
                  // Stoppen, niet doorrazen: bij een serverfout weet je anders niet meer waar je bent.
                  bezig = false;
                  knop.disabled = false;
                  knop.textContent = 'Verstuur naar geselecteerde ontvangers';
                  document.getElementById('arrahma-progress-text').textContent =
                    'Gestopt na ' + gedaan + ' van ' + totaal + ' — ' + err.message +
                    '. Wat al verstuurd is staat in het verzendlog; herlaad en verstuur de rest met "Sla over wie deze e-mail al heeft gehad" aan.';
                });
            })();
          });

          pasTypeToe();
        })();
        </script>

      <?php endif; ?>
    </div>
    <?php
}

// ─────────────────────────────────────────────────────────────
// ADMIN PAGINA: INSTELLINGEN (inschrijvingen open/gesloten)
// ─────────────────────────────────────────────────────────────
function arrahma_settings_page() {
    $notice = '';

    if ( isset( $_POST['arrahma_save_settings'], $_POST['_wpnonce'] ) && wp_verify_nonce( $_POST['_wpnonce'], 'arrahma_save_settings' ) ) {
        $mode = sanitize_text_field( wp_unslash( $_POST['form_mode'] ?? '' ) );
        if ( in_array( $mode, [ 'open', 'gesloten' ], true ) ) {
            update_option( ARRAHMA_FORM_MODE_OPTION, $mode );
        }
        update_option(
            ARRAHMA_CLOSED_MESSAGE_OPTION,
            sanitize_textarea_field( wp_unslash( $_POST['closed_message'] ?? '' ) )
        );
        update_option( ARRAHMA_KINDEREN_VOLGEND_JAAR_OPTION, empty( $_POST['kinderen_volgend_jaar'] ) ? 0 : 1 );

        // ── Kinderniveaus: wat niet aangevinkt is, staat dicht.
        $niveaus_open = array_map( 'sanitize_key', (array) wp_unslash( $_POST['kinderniveau_open'] ?? [] ) );
        update_option(
            ARRAHMA_KINDERNIVEAUS_DICHT_OPTION,
            array_values( array_diff( array_keys( arrahma_niveaus_voor_categorie( 'kinderen' ) ), $niveaus_open ) ),
            false
        );

        // ── Status per lesblok/lesgroep; alleen bekende sleutels en statussen worden bewaard.
        $ingestuurd = (array) ( $_POST['slot_status'] ?? [] );
        $nieuw      = [];
        foreach ( array_keys( arrahma_roster_labels() ) as $key ) {
            $standaard = arrahma_default_slot_status( $key );
            $waarde    = sanitize_text_field( wp_unslash( $ingestuurd[ $key ] ?? $standaard ) );
            $nieuw[ $key ] = isset( arrahma_slot_status_labels()[ $waarde ] ) ? $waarde : $standaard;
        }
        update_option( ARRAHMA_SLOT_STATUS_OPTION, $nieuw );

        // ── Capaciteit per lesblok/lesgroep; leeg of 0 laat de standaardwaarde gelden.
        $caps_in  = (array) ( $_POST['slot_cap'] ?? [] );
        $caps_new = [];
        foreach ( array_keys( arrahma_roster_labels() ) as $key ) {
            $waarde = (int) ( $caps_in[ $key ] ?? 0 );
            if ( $waarde > 0 ) {
                $caps_new[ $key ] = arrahma_clamp_cap( $waarde );
            }
        }
        update_option( ARRAHMA_SLOT_CAP_OPTION, $caps_new );

        // ── Startdatum per doelgroep; leeg betekent: de algemene startdatum geldt.
        $start_in  = (array) ( $_POST['startdatum'] ?? [] );
        $start_new = [];
        foreach ( array_merge( [ 'standaard' ], array_keys( arrahma_category_labels() ) ) as $key ) {
            $waarde = trim( sanitize_text_field( wp_unslash( $start_in[ $key ] ?? '' ) ) );
            if ( $waarde !== '' ) {
                $start_new[ $key ] = function_exists( 'mb_substr' )
                    ? mb_substr( $waarde, 0, ARRAHMA_STARTDATUM_MAX )
                    : substr( $waarde, 0, ARRAHMA_STARTDATUM_MAX );
            }
        }
        update_option( ARRAHMA_STARTDATA_OPTION, $start_new, false );

        $notice = 'Instellingen opgeslagen.';
    }

    $is_open       = arrahma_form_is_open();
    $message       = arrahma_closed_message();
    $slot_statuses = arrahma_slot_statuses();
    $slot_caps     = arrahma_slot_caps();
    $startdata     = get_option( ARRAHMA_STARTDATA_OPTION, [] );
    if ( ! is_array( $startdata ) ) $startdata = [];
    $start_alg     = arrahma_startdatum();
    ?>
    <div class="wrap">
      <h1 style="display:flex;align-items:center;gap:.5rem">
        <span class="dashicons dashicons-admin-settings" style="font-size:1.5rem;margin-top:3px"></span>
        Instellingen
      </h1>

      <?php if ( $notice ) : ?>
        <div class="notice notice-success is-dismissible"><p><?= esc_html( $notice ) ?></p></div>
      <?php endif; ?>

      <p style="color:#555;max-width:680px">
        Bepaalt of bezoekers zich kunnen inschrijven. De wijziging is direct actief — het formulier
        haalt deze instelling op zodra de pagina wordt geladen.
      </p>

      <div style="background:<?= $is_open ? '#eef7ee' : '#fff4e0' ?>;border:1px solid <?= $is_open ? '#c6e2c6' : '#f0d9a8' ?>;border-radius:10px;padding:.85rem 1.15rem;max-width:680px;margin:1rem 0;font-size:.9rem;color:#444">
        Huidige status:
        <strong style="color:<?= $is_open ? '#2e7d32' : '#a06800' ?>">
          <?= $is_open ? 'Inschrijvingen staan open' : 'Inschrijvingen zijn gesloten' ?>
        </strong>
      </div>

      <form method="post">
        <?php wp_nonce_field( 'arrahma_save_settings' ); ?>

        <div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1.25rem 1.5rem;max-width:680px;margin-bottom:1.25rem">
          <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:0 0 1rem">Inschrijfformulier</h2>

          <label style="display:block;margin-bottom:.85rem">
            <input type="radio" name="form_mode" value="open" <?= checked( $is_open, true, false ) ?>>
            <strong>Open</strong>
            <span style="color:#888">— bezoekers zien het normale inschrijfformulier.</span>
          </label>

          <label style="display:block">
            <input type="radio" name="form_mode" value="gesloten" <?= checked( $is_open, false, false ) ?>>
            <strong>Gesloten</strong>
            <span style="color:#888">— het formulier wordt verborgen en bezoekers zien onderstaand bericht.</span>
          </label>

          <hr style="border:0;border-top:1px solid #eee;margin:1.1rem 0">

          <label style="display:block">
            <input type="checkbox" name="kinderen_volgend_jaar" value="1" <?= checked( arrahma_kinderen_volgend_jaar(), true, false ) ?>>
            <strong>Kinderen die volgend jaar 6 worden</strong>
            <span style="color:#888">— mogen zich ook inschrijven (geboren in <?= (int) wp_date( 'Y' ) - ARRAHMA_KINDEREN_MIN_LEEFTIJD + 1 ?>).
            Uit: alleen kinderen die dit jaar <?= (int) ARRAHMA_KINDEREN_MIN_LEEFTIJD ?> worden of ouder zijn
            (geboren in <?= (int) wp_date( 'Y' ) - ARRAHMA_KINDEREN_MIN_LEEFTIJD ?> of eerder).</span>
          </label>

          <hr style="border:0;border-top:1px solid #eee;margin:1.1rem 0">

          <?php $niveaus_dicht = arrahma_kinderniveaus_dicht(); ?>
          <p style="margin:0 0 .5rem"><strong>Niveaus kinderen</strong>
            <span style="color:#888">— alleen aangevinkte niveaus zijn te kiezen op het formulier.</span></p>
          <?php foreach ( arrahma_niveaus_voor_categorie( 'kinderen' ) as $niveau => $label ) : ?>
            <label style="display:inline-block;margin:0 1.25rem .35rem 0">
              <input type="checkbox" name="kinderniveau_open[]" value="<?= esc_attr( $niveau ) ?>" <?= checked( ! in_array( $niveau, $niveaus_dicht, true ), true, false ) ?>>
              <?= esc_html( $label ) ?>
            </label>
          <?php endforeach; ?>
          <?php if ( count( $niveaus_dicht ) === count( arrahma_niveaus_voor_categorie( 'kinderen' ) ) ) : ?>
            <p style="color:#a06800;margin:.35rem 0 0">Alle niveaus staan dicht: kinderen kunnen zich nu niet inschrijven.</p>
          <?php endif; ?>
        </div>

        <div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1.25rem 1.5rem;max-width:680px">
          <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:0 0 1rem">Bericht bij gesloten inschrijvingen</h2>
          <textarea name="closed_message" rows="4" class="large-text"><?= esc_textarea( $message ) ?></textarea>
          <p class="description">Laat leeg om de standaardtekst te gebruiken.</p>
        </div>

        <div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1.25rem 1.5rem;max-width:860px;margin-top:1.25rem">
          <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:0 0 .5rem">Lesblokken &amp; lesgroepen</h2>
          <p style="color:#888;font-size:.85rem;margin:0 0 1rem">
            Per groep instelbaar. <strong>Gesloten</strong> laat de groep wél zien (met dag en tijd) maar maakt hem niet kiesbaar —
            handig als één groep gepauzeerd is terwijl de rest gewoon open blijft. <strong>Verborgen</strong> haalt de groep helemaal van het formulier.
            <strong>Alleen via link</strong> verbergt de groep óók, behalve voor bezoekers die de toegangslink hebben —
            handig voor een groep waar je eerst voor toegelaten moet worden. Zodra je die status kiest en opslaat,
            staat de link onder <a href="#toegangslinks">Toegangslinks</a>. Iedereen mét de link kan inschrijven.
            De site-brede schakelaar hierboven gaat vóór deze instellingen.
            <br>
            <strong>Max.</strong> is het aantal plaatsen; is dat bereikt, dan krijgt de groep automatisch het label “Vol”
            en kan er niet meer op ingeschreven worden. Leeg of 0 valt terug op de standaard
            (<?= (int) ARRAHMA_ROOSTER_CAP ?> voor kinderen-lesblokken, <?= (int) ARRAHMA_GROEP_CAP ?> voor lesgroepen).
          </p>

          <table class="wp-list-table widefat striped" style="border-radius:8px;overflow:hidden">
            <thead>
              <tr>
                <th>Lesblok / lesgroep</th>
                <th style="width:110px">Ingeschreven</th>
                <th style="width:90px">Max.</th>
                <th style="width:260px">Status</th>
              </tr>
            </thead>
            <tbody>
            <?php
              $groepen = arrahma_groepen();

              // Eerst per kop bundelen, dan pas tonen. De koppen komen uit een run-length
              // vergelijking hieronder, dus rijen van dezelfde kop moeten aansluitend staan —
              // en sinds het rooster te beheren is, komt een nieuwe groep achteraan het register
              // terecht in plaats van netjes bij haar doelgroep.
              $per_kop = [];
              foreach ( arrahma_roster_labels() as $key => $label ) {
                  // Eigen lessen staan hier niet: ze horen niet op het formulier en hun capaciteit
                  // wordt bij de les zelf geregeld (Klassen & docenten → Lessen).
                  if ( arrahma_is_eigen_les( $key ) ) continue;
                  $kop = isset( $groepen[ $key ] )
                      ? ( arrahma_category_labels()[ $groepen[ $key ]['categorie'] ?? '' ] ?? 'Overig' )
                      : ( arrahma_slot_is_kinderblok( $key ) ? 'Kinderen — lesblokken' : 'Overig' );
                  $per_kop[ $kop ][ $key ] = $label;
              }

              $vorig_ct = null;
              foreach ( $per_kop as $kop => $rijen ) :
                foreach ( $rijen as $key => $label ) :
                  $bezet    = arrahma_rooster_count( $key );
                  $cap      = $slot_caps[ $key ] ?? arrahma_default_cap_for( $key );
                  $vol      = $bezet >= $cap;
                  if ( $kop !== $vorig_ct ) :
                      $vorig_ct = $kop; ?>
                      <tr><th colspan="4" style="background:#f4f6f8;font-size:.78rem;text-transform:uppercase;letter-spacing:.06em;color:#2d3a4a"><?= esc_html( $kop ) ?></th></tr>
                  <?php endif; ?>
                  <tr>
                    <td><?= esc_html( $label ) ?></td>
                    <td>
                      <?= (int) $bezet ?>
                      <?php if ( $vol ) : ?><strong style="color:#a06800">— vol</strong><?php endif; ?>
                    </td>
                    <td>
                      <input type="number" name="slot_cap[<?= esc_attr( $key ) ?>]"
                             value="<?= (int) $cap ?>"
                             min="<?= (int) ARRAHMA_CAP_MIN ?>" max="<?= (int) ARRAHMA_CAP_MAX ?>" step="1"
                             style="width:100%">
                    </td>
                    <td>
                      <select name="slot_status[<?= esc_attr( $key ) ?>]" style="width:100%">
                        <?php foreach ( arrahma_slot_status_labels() as $val => $slabel ) : ?>
                          <option value="<?= esc_attr( $val ) ?>" <?= selected( $slot_statuses[ $key ] ?? arrahma_default_slot_status( $key ), $val, false ) ?>><?= esc_html( $slabel ) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <?php if ( ( $slot_statuses[ $key ] ?? '' ) === 'op_uitnodiging' ) : ?>
                        <p style="margin:.5rem 0 0;font-size:.8rem;color:#666;line-height:1.5">
                          De link staat onder <a href="#toegangslinks">Toegangslinks</a>, onderaan deze pagina.
                        </p>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1.25rem 1.5rem;max-width:860px;margin-top:1.25rem">
          <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:0 0 .5rem">Startdata van de lessen</h2>
          <p style="color:#888;font-size:.85rem;margin:0 0 1rem">
            Wat <code>{startdatum}</code> in de e-mails invult. Vrije tekst, dus ook
            &ldquo;in de week van 6 oktober&rdquo; mag. Laat een doelgroep leeg om de algemene startdatum te gebruiken.
            Krijgt één e-mail doelgroepen met verschillende startdata, dan valt <code>{startdatum}</code> terug op de
            algemene; met <code>[per inschrijving]{startdatum}[/per inschrijving]</code> noem je ze allebei.
          </p>

          <table class="wp-list-table widefat striped" style="border-radius:8px;overflow:hidden">
            <tbody>
              <tr>
                <td style="width:320px"><strong>Algemeen</strong><br><span style="color:#888;font-size:.85rem">geldt voor elke doelgroep zonder eigen datum</span></td>
                <td>
                  <input type="text" name="startdatum[standaard]" class="large-text"
                         value="<?= esc_attr( (string) ( $startdata['standaard'] ?? '' ) ) ?>"
                         maxlength="<?= (int) ARRAHMA_STARTDATUM_MAX ?>"
                         placeholder="<?= esc_attr( ARRAHMA_START_LESSEN ) ?>">
                </td>
              </tr>
              <?php foreach ( arrahma_active_categories() as $cat ) : ?>
                <tr>
                  <td><?= esc_html( arrahma_category_labels()[ $cat ] ?? $cat ) ?></td>
                  <td>
                    <input type="text" name="startdatum[<?= esc_attr( $cat ) ?>]" class="large-text"
                           value="<?= esc_attr( (string) ( $startdata[ $cat ] ?? '' ) ) ?>"
                           maxlength="<?= (int) ARRAHMA_STARTDATUM_MAX ?>"
                           placeholder="<?= esc_attr( $start_alg ) ?>">
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <p class="submit">
          <button type="submit" name="arrahma_save_settings" value="1" class="button button-primary">Instellingen opslaan</button>
        </p>
      </form>

      <?php arrahma_toegang_kaart(); ?>
    </div>
    <?php
}

// ─────────────────────────────────────────────────────────────
// TOEGANGSLINKS & DEELPAGINA
// ─────────────────────────────────────────────────────────────

/** [ 'token' => '' als de pagina uit staat, 'slots' => lesmomenten die erop staan ]. */
function arrahma_deelpagina(): array {
    $opgeslagen = get_option( ARRAHMA_DEELPAGINA_OPTION, [] );
    if ( ! is_array( $opgeslagen ) ) $opgeslagen = [];
    return [
        'token' => is_string( $opgeslagen['token'] ?? null ) ? $opgeslagen['token'] : '',
        'slots' => array_values( array_filter( (array) ( $opgeslagen['slots'] ?? [] ), 'is_string' ) ),
    ];
}

function arrahma_deelpagina_url( string $token ): string {
    return add_query_arg( ARRAHMA_DEELPAGINA_PARAM, $token, home_url( '/' ) );
}

/** Lesmomenten die alleen via een link te kiezen zijn, met hun label. */
function arrahma_uitnodiging_slots(): array {
    $uit = [];
    foreach ( arrahma_roster_labels() as $slot => $label ) {
        if ( arrahma_slot_status_for( (string) $slot ) === 'op_uitnodiging' ) $uit[ (string) $slot ] = $label;
    }
    return $uit;
}

/** Verwerkt de knoppen van de kaart Toegangslinks; geeft de melding terug. */
function arrahma_toegang_post(): string {
    if ( ! isset( $_POST['arrahma_toegang_actie'], $_POST['_wpnonce'] ) ) return '';
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'arrahma_toegang' ) ) return '';
    if ( ! current_user_can( 'manage_options' ) ) return '';

    $actie = sanitize_text_field( wp_unslash( $_POST['arrahma_toegang_actie'] ) );
    $deel  = arrahma_deelpagina();

    // De vinkjes gelden bij elke knop: zo gaat er niets verloren als je eerst iets aanvinkt.
    $aangevinkt    = array_map( 'strval', array_keys( (array) ( $_POST['deel'] ?? [] ) ) );
    $deel['slots'] = array_values( array_intersect( $aangevinkt, array_keys( arrahma_uitnodiging_slots() ) ) );
    $melding       = 'Toegangslinks opgeslagen.';

    if ( strpos( $actie, 'code:' ) === 0 ) {
        $slot = substr( $actie, 5 );
        if ( isset( arrahma_uitnodiging_slots()[ $slot ] ) ) {
            arrahma_vernieuw_toegang_code( $slot );
            $melding = 'Nieuwe link gemaakt voor ' . arrahma_roster_labels()[ $slot ] . '. De oude link werkt niet meer.';
        }
    } elseif ( $actie === 'pagina_nieuw' ) {
        $deel['token'] = arrahma_nieuwe_code( ARRAHMA_DEELPAGINA_LENGTE );
        $melding       = 'De deelpagina heeft een nieuw adres. Het oude adres werkt niet meer.';
    } elseif ( $actie === 'pagina_uit' ) {
        $deel['token'] = '';
        $melding       = 'De deelpagina staat uit.';
    }

    update_option( ARRAHMA_DEELPAGINA_OPTION, $deel, false );
    return $melding;
}

/** Een link om te kopiëren: alleen-lezen veld plus knop. */
function arrahma_kopieer_veld( string $url ): string {
    return '<span style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">'
        . '<input type="text" readonly value="' . esc_attr( $url ) . '" onfocus="this.select()" style="flex:1;min-width:16rem;font-family:monospace;font-size:.8rem">'
        . '<button type="button" class="button arrahma-kopieer" data-url="' . esc_attr( $url ) . '">Kopieer</button></span>';
}

/** Kaart onder Instellingen: elke toegangslink, en de deelpagina die ze verzamelt. */
function arrahma_toegang_kaart(): void {
    $melding = arrahma_toegang_post();
    $slots   = arrahma_uitnodiging_slots();
    $deel    = arrahma_deelpagina();
    $kaart   = 'background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1.25rem 1.5rem;max-width:860px;margin-top:1.25rem';
    ?>
    <form method="post" id="toegangslinks" style="<?= esc_attr( $kaart ) ?>">
      <?php wp_nonce_field( 'arrahma_toegang' ); ?>
      <h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:0 0 .5rem">Toegangslinks</h2>

      <?php if ( $melding ) : ?>
        <div class="notice notice-success inline"><p><?= esc_html( $melding ) ?></p></div>
      <?php endif; ?>

      <p style="color:#888;font-size:.85rem;margin:0 0 1rem">
        Elke groep met <strong>Alleen via link</strong> heeft een eigen link met een willekeurige code. Lekt een link uit,
        maak dan een nieuwe: de oude werkt daarna niet meer. Vink aan welke links op de <strong>deelpagina</strong> staan.
      </p>

      <?php if ( ! $slots ) : ?>
        <p style="margin:0 0 1rem">Er is nu geen groep met de status <em>Alleen via link</em>.</p>
      <?php else : ?>
        <table class="wp-list-table widefat striped" style="border-radius:8px;overflow:hidden;margin-bottom:1rem">
          <thead><tr><th>Groep</th><th>Link</th><th style="width:110px">Op deelpagina</th><th style="width:110px"></th></tr></thead>
          <tbody>
          <?php foreach ( $slots as $slot => $label ) : ?>
            <tr>
              <td><strong><?= esc_html( arrahma_slot_doelgroep( $slot ) ) ?></strong><br><?= esc_html( $label ) ?></td>
              <td><?= arrahma_kopieer_veld( arrahma_toegang_link( $slot ) ) // phpcs:ignore WordPress.Security.EscapeOutput -- al ge-escaped ?></td>
              <td><label><input type="checkbox" name="deel[<?= esc_attr( $slot ) ?>]" value="1" <?= checked( in_array( $slot, $deel['slots'], true ), true, false ) ?>> Ja</label></td>
              <td><button type="submit" name="arrahma_toegang_actie" value="<?= esc_attr( 'code:' . $slot ) ?>" class="button"
                          onclick="return confirm('Nieuwe link maken? Wie de oude link heeft, kan daarmee niet meer inschrijven.')">Nieuwe link</button></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>

      <h3 style="font-size:.95rem;margin:1.25rem 0 .5rem">Deelpagina</h3>
      <?php if ( $deel['token'] !== '' ) : ?>
        <p style="color:#666;font-size:.85rem;margin:0 0 .5rem">
          Openbaar maar geheim: wie dit adres heeft, ziet de aangevinkte links. Zoekmachines nemen de pagina niet op.
        </p>
        <?= arrahma_kopieer_veld( arrahma_deelpagina_url( $deel['token'] ) ) // phpcs:ignore WordPress.Security.EscapeOutput -- al ge-escaped ?>
        <p style="margin:.75rem 0 0;display:flex;gap:.5rem;flex-wrap:wrap">
          <button type="submit" name="arrahma_toegang_actie" value="opslaan" class="button button-primary">Opslaan</button>
          <button type="submit" name="arrahma_toegang_actie" value="pagina_nieuw" class="button"
                  onclick="return confirm('Nieuw adres maken? Het huidige adres van de deelpagina werkt daarna niet meer.')">Nieuw adres</button>
          <button type="submit" name="arrahma_toegang_actie" value="pagina_uit" class="button">Uitzetten</button>
        </p>
      <?php else : ?>
        <p style="color:#666;font-size:.85rem;margin:0 0 .5rem">De deelpagina staat uit.</p>
        <p style="margin:0;display:flex;gap:.5rem;flex-wrap:wrap">
          <button type="submit" name="arrahma_toegang_actie" value="opslaan" class="button">Opslaan</button>
          <button type="submit" name="arrahma_toegang_actie" value="pagina_nieuw" class="button button-primary">Deelpagina aanzetten</button>
        </p>
      <?php endif; ?>
    </form>
    <script>
      document.addEventListener('click', function (e) {
        const knop = e.target.closest('.arrahma-kopieer');
        if (!knop) return;
        const klaar = () => { const t = knop.textContent; knop.textContent = 'Gekopieerd'; setTimeout(() => { knop.textContent = t; }, 1500); };
        if (navigator.clipboard) { navigator.clipboard.writeText(knop.dataset.url).then(klaar); return; }
        const veld = knop.previousElementSibling; veld.select(); document.execCommand('copy'); klaar();
      });
    </script>
    <?php
}

/**
 * De deelpagina zelf: alleen met het juiste token, en dan een kale pagina buiten het thema.
 * Met een verkeerd of leeg token gebeurt er niets, dus het adres verraadt niet dat hij bestaat.
 */
add_action( 'template_redirect', 'arrahma_deelpagina_tonen', 1 );
function arrahma_deelpagina_tonen(): void {
    if ( ! isset( $_GET[ ARRAHMA_DEELPAGINA_PARAM ] ) ) return;
    $gegeven = arrahma_toegang_waarde( $_GET[ ARRAHMA_DEELPAGINA_PARAM ] );
    $deel    = arrahma_deelpagina();
    if ( $deel['token'] === '' || ! hash_equals( $deel['token'], $gegeven ) ) return;

    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    nocache_headers();
    header( 'Content-Type: text/html; charset=utf-8' );
    header( 'X-Robots-Tag: noindex, nofollow' );
    header( 'Referrer-Policy: no-referrer' );

    $links = [];
    foreach ( $deel['slots'] as $slot ) {
        // Een groep die inmiddels open, dicht of weg is, hoort hier niet meer.
        if ( arrahma_slot_status_for( $slot ) !== 'op_uitnodiging' || ! arrahma_slot_accepts_signups( $slot ) ) continue;
        $links[ $slot ] = arrahma_roster_labels()[ $slot ] ?? $slot;
    }

    echo arrahma_deelpagina_html( $links ); // phpcs:ignore WordPress.Security.EscapeOutput -- ge-escaped bij het opbouwen
    exit;
}

function arrahma_deelpagina_html( array $links ): string {
    $items = '';
    foreach ( $links as $slot => $label ) {
        $url    = arrahma_toegang_link( (string) $slot );
        $items .= '<li><p class="kop">' . esc_html( arrahma_slot_doelgroep( (string) $slot ) ) . '</p>'
            . '<p class="groep">' . esc_html( $label ) . '</p>'
            . '<div class="rij"><input type="text" readonly value="' . esc_attr( $url ) . '" aria-label="Link voor ' . esc_attr( $label ) . '">'
            . '<button type="button" data-url="' . esc_attr( $url ) . '">Kopieer link</button></div></li>';
    }
    if ( $items === '' ) $items = '<li class="leeg">Er staan op dit moment geen links klaar.</li>';

    return '<!doctype html><html lang="nl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">'
        . '<title>Inschrijflinks — Vereniging Arrahma</title><style>'
        . ':root{--inkt:#272727;--leisteen:#323F44;--goud:#DB9F30;--achter:#f4f5f2}'
        . '*{box-sizing:border-box}body{margin:0;background:var(--achter);color:var(--inkt);font:16px/1.5 "Open Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;padding:32px 16px}'
        . 'main{max-width:640px;margin:0 auto}h1{color:var(--leisteen);font-size:1.6rem;margin:0 0 .5rem}'
        . '.intro{margin:0 0 1.5rem;color:#555}ul{list-style:none;margin:0;padding:0;display:grid;gap:12px}'
        . 'li{background:#fff;border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(0,0,0,.05),0 8px 24px rgba(50,63,68,.08)}'
        . '.kop{margin:0;font-size:.75rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--goud)}'
        . '.groep{margin:.15rem 0 .75rem;font-weight:600;color:var(--leisteen)}'
        . '.rij{display:flex;gap:8px;flex-wrap:wrap}input{flex:1;min-width:0;width:100%;font:inherit;font-size:.85rem;padding:10px 12px;border:1px solid #d5d9d4;border-radius:999px;color:#555;background:#fafbf9}'
        . 'button{font:inherit;font-weight:600;min-height:44px;padding:0 20px;border:0;border-radius:999px;background:var(--goud);color:#272727;cursor:pointer}'
        . 'button:focus-visible,input:focus-visible{outline:3px solid var(--leisteen);outline-offset:2px}'
        . '.leeg{color:#666}</style></head><body><main>'
        . '<h1>Inschrijflinks</h1><p class="intro">Kopieer de link van de groep en stuur hem naar wie zich mag inschrijven.</p>'
        . '<ul>' . $items . '</ul></main><script>'
        . 'document.addEventListener("click",function(e){var b=e.target.closest("button[data-url]");if(!b)return;'
        . 'var klaar=function(){var t=b.textContent;b.textContent="Gekopieerd";setTimeout(function(){b.textContent=t},1500)};'
        . 'if(navigator.clipboard){navigator.clipboard.writeText(b.dataset.url).then(klaar);return}'
        . 'var v=b.previousElementSibling;v.select();document.execCommand("copy");klaar()});'
        . '</script></body></html>';
}

// ─────────────────────────────────────────────────────────────
// ADMIN PAGINA: OVERZICHT (dashboard)
// ─────────────────────────────────────────────────────────────
function arrahma_dashboard_page() {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_TABLE;
    // Per les: wie twee lessen volgt, staat bij beide lessen.
    $rows  = $wpdb->get_results( "SELECT inschrijving_voor AS categorie, niveau, rooster FROM {$wpdb->prefix}" . ARRAHMA_DEELNAME_TABLE );

    $dataset = array_map( function ( $r ) {
        return [ 'categorie' => $r->categorie, 'niveau' => $r->niveau, 'rooster' => $r->rooster ];
    }, $rows );

    $categorie_labels = arrahma_category_labels();
    $niveau_labels     = arrahma_niveau_labels();
    $rooster_labels    = arrahma_roster_labels();

    // Bij welke doelgroep hoort elk lesblok/lesgroep? Een sleutel die in geen enkel register meer
    // staat (verwijderde groep, oude inschrijving) telt niet stilzwijgend als kinderen mee.
    $rooster_categorie = [];
    foreach ( array_keys( $rooster_labels ) as $rk ) {
        if ( arrahma_is_eigen_les( $rk ) ) {
            $rooster_categorie[ $rk ] = ARRAHMA_EIGEN_CATEGORIE;
        } elseif ( isset( arrahma_groepen()[ $rk ]['categorie'] ) ) {
            $rooster_categorie[ $rk ] = (string) arrahma_groepen()[ $rk ]['categorie'];
        } elseif ( arrahma_slot_is_kinderblok( $rk ) ) {
            $rooster_categorie[ $rk ] = 'kinderen';
        } else {
            $rooster_categorie[ $rk ] = '';
        }
    }
    ?>
    <div class="wrap">
      <h1 style="display:flex;align-items:center;gap:.5rem">
        <span class="dashicons dashicons-chart-bar" style="font-size:1.5rem;margin-top:3px"></span>
        Overzicht
      </h1>
      <p style="color:#888;font-size:.85rem;margin:0 0 1.5rem">Klik op een balk om te filteren en te combineren. Klik nogmaals om uit te zetten.</p>

      <style>
        .arrahma-ov-stat-row { display:flex; gap:1rem; margin-bottom:1.5rem; flex-wrap:wrap; }
        .arrahma-ov-stat-tile { background:#fff; border:1px solid #e0e0e0; border-radius:10px; padding:1rem 1.5rem; min-width:110px; text-align:center; box-shadow:0 1px 4px rgba(0,0,0,.06); }
        .arrahma-ov-stat-tile .n { font-size:2rem; font-weight:700; color:#2d3a4a; line-height:1; }
        .arrahma-ov-stat-tile .l { font-size:.75rem; color:#888; margin-top:.25rem; }

        .arrahma-ov-chips { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; margin-bottom:1.25rem; min-height:28px; }
        .arrahma-ov-chips .hint { font-size:.78rem; color:#aaa; }
        .arrahma-ov-chip { display:inline-flex; align-items:center; gap:.4rem; background:#2d3a4a; color:#fff; border-radius:50px; padding:.3rem .5rem .3rem .85rem; font-size:.78rem; font-weight:600; }
        .arrahma-ov-chip button { background:rgba(255,255,255,.2); border:none; color:#fff; width:18px; height:18px; border-radius:50%; cursor:pointer; font-size:.7rem; line-height:1; display:flex; align-items:center; justify-content:center; }
        .arrahma-ov-chip button:hover { background:rgba(255,255,255,.35); }
        .arrahma-ov-clear { font-size:.78rem; color:#d32f2f; cursor:pointer; text-decoration:underline; background:none; border:none; }

        .arrahma-ov-section { background:#fff; border:1px solid #e0e0e0; border-radius:10px; padding:1.25rem 1.5rem; margin-bottom:1.25rem; box-shadow:0 1px 4px rgba(0,0,0,.06); max-width:800px; }
        .arrahma-ov-section h2 { font-size:.78rem; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:#2d3a4a; margin:0 0 1rem; }
        .arrahma-ov-bar-row { display:flex; align-items:center; gap:.75rem; padding:.4rem 0; cursor:pointer; border-radius:8px; transition:background .15s; }
        .arrahma-ov-bar-row:hover { background:#f7f8f9; }
        .arrahma-ov-bar-row.active { background:#f4f6f8; }
        .arrahma-ov-bar-label { width:220px; flex-shrink:0; font-size:.84rem; color:#333; display:flex; align-items:center; gap:.4rem; }
        .arrahma-ov-bar-row.active .arrahma-ov-bar-label { font-weight:700; color:#2d3a4a; }
        .arrahma-ov-bar-track { flex:1; background:#eef0f2; border-radius:6px; height:20px; overflow:hidden; }
        .arrahma-ov-bar-fill { background:#6b8299; height:100%; border-radius:6px; transition:width .3s; }
        .arrahma-ov-bar-row.active .arrahma-ov-bar-fill { background:#2d3a4a; }
        .arrahma-ov-bar-fill.full { background:#d32f2f; }
        .arrahma-ov-bar-count { width:90px; flex-shrink:0; text-align:right; font-size:.82rem; color:#555; font-variant-numeric:tabular-nums; }
        .arrahma-ov-vol-badge { background:#fdeaea; color:#d32f2f; font-size:.68rem; font-weight:700; padding:1px 7px; border-radius:50px; text-transform:uppercase; letter-spacing:.03em; }
        .arrahma-ov-rooster-hint { font-size:.8rem; color:#aaa; font-style:italic; }
      </style>

      <div class="arrahma-ov-stat-row">
        <div class="arrahma-ov-stat-tile"><div class="n" id="arrahma-ov-total">–</div><div class="l">Totaal (gefilterd)</div></div>
      </div>

      <div class="arrahma-ov-chips" id="arrahma-ov-chips">
        <span class="hint">Geen filters actief — klik op een balk hieronder</span>
      </div>

      <div class="arrahma-ov-section">
        <h2>Categorie</h2>
        <div id="arrahma-ov-bars-categorie"></div>
      </div>

      <div class="arrahma-ov-section">
        <h2>Niveau</h2>
        <div id="arrahma-ov-bars-niveau"></div>
      </div>

      <div class="arrahma-ov-section" id="arrahma-ov-section-rooster" style="display:none">
        <h2>Lesdagen &amp; lesgroepen — bezetting t.o.v. de ingestelde capaciteit</h2>
        <div id="arrahma-ov-bars-rooster"></div>
      </div>
      <p class="arrahma-ov-rooster-hint" id="arrahma-ov-rooster-hint">Klik op een doelgroep bij Categorie om de bezetting per lesmoment te zien.</p>
    </div>

    <script>
    (function () {
      const ROWS             = <?php echo wp_json_encode( $dataset ); ?>;
      const CATEGORIE_LABELS = <?php echo wp_json_encode( $categorie_labels ); ?>;
      const CATEGORIEEN      = <?php echo wp_json_encode( array_keys( $categorie_labels ) ); ?>;
      const NIVEAU_LABELS    = <?php echo wp_json_encode( $niveau_labels ); ?>;
      const NIVEAUS          = <?php echo wp_json_encode( array_keys( $niveau_labels ) ); ?>;
      const ROOSTER_LABELS   = <?php echo wp_json_encode( $rooster_labels ); ?>;
      const ROOSTERS         = <?php echo wp_json_encode( array_keys( $rooster_labels ) ); ?>;
      const ROOSTER_CAT      = <?php echo wp_json_encode( $rooster_categorie ); ?>;
      const CAPS             = <?php echo wp_json_encode( arrahma_slot_caps() ); ?>;

      const activeFilters = {};

      function matchesFilters(row, excludeDim) {
        return Object.entries(activeFilters).every(([dim, val]) => dim === excludeDim || row[dim] === val);
      }

      function toggleFilter(dim, val) {
        if (activeFilters[dim] === val) delete activeFilters[dim];
        else activeFilters[dim] = val;
        render();
      }
      window.arrahmaOvToggleFilter = toggleFilter;

      function clearAll() {
        for (const k in activeFilters) delete activeFilters[k];
        render();
      }
      window.arrahmaOvClearAll = clearAll;

      function renderChips() {
        const el = document.getElementById('arrahma-ov-chips');
        const entries = Object.entries(activeFilters);
        if (entries.length === 0) {
          el.innerHTML = '<span class="hint">Geen filters actief — klik op een balk hieronder</span>';
          return;
        }
        const labels = { categorie: CATEGORIE_LABELS, niveau: NIVEAU_LABELS, rooster: ROOSTER_LABELS };
        el.innerHTML = entries.map(([dim, val]) =>
          '<span class="arrahma-ov-chip">' + labels[dim][val] + ' <button onclick="arrahmaOvToggleFilter(\'' + dim + '\',\'' + val + '\')">✕</button></span>'
        ).join('') + '<button class="arrahma-ov-clear" onclick="arrahmaOvClearAll()">Wis alles</button>';
      }

      function renderSection(dim, values, labels, containerId, capped) {
        const container = document.getElementById(containerId);
        const counted = values.map(v => ({
          value: v,
          count: ROWS.filter(r => r[dim] === v && matchesFilters(r, dim)).length,
        }));
        const max = Math.max(...counted.map(c => c.count), 1);
        container.innerHTML = counted.map(({ value, count }) => {
          // Bij 'capped' is de noemer de capaciteit van dít lesmoment, anders de hoogste balk.
          const cap = capped ? (CAPS[value] || max) : max;
          const pct = Math.round((count / cap) * 100);
          const isActive = activeFilters[dim] === value;
          const isFull = capped && count >= cap;
          return '<div class="arrahma-ov-bar-row ' + (isActive ? 'active' : '') + '" onclick="arrahmaOvToggleFilter(\'' + dim + '\',\'' + value + '\')">'
            + '<div class="arrahma-ov-bar-label">' + labels[value] + (isFull ? ' <span class="arrahma-ov-vol-badge">Vol</span>' : '') + '</div>'
            + '<div class="arrahma-ov-bar-track"><div class="arrahma-ov-bar-fill ' + (isFull ? 'full' : '') + '" style="width:' + Math.min(pct, 100) + '%"></div></div>'
            + '<div class="arrahma-ov-bar-count">' + count + (capped ? ' / ' + cap : '') + '</div>'
            + '</div>';
        }).join('');
      }

      function render() {
        renderChips();
        renderSection('categorie', CATEGORIEEN, CATEGORIE_LABELS, 'arrahma-ov-bars-categorie', false);
        renderSection('niveau', NIVEAUS, NIVEAU_LABELS, 'arrahma-ov-bars-niveau', false);

        // Alleen de lesmomenten van de gekozen doelgroep tonen — anders staan alle andere
        // groepen op 0 in de lijst.
        const cat        = activeFilters.categorie;
        const catRoosters = cat ? ROOSTERS.filter(k => ROOSTER_CAT[k] === cat) : [];
        const toonRooster = catRoosters.length > 0;

        document.getElementById('arrahma-ov-section-rooster').style.display = toonRooster ? 'block' : 'none';
        document.getElementById('arrahma-ov-rooster-hint').style.display    = toonRooster ? 'none' : 'block';
        if (toonRooster) renderSection('rooster', catRoosters, ROOSTER_LABELS, 'arrahma-ov-bars-rooster', true);

        document.getElementById('arrahma-ov-total').textContent = ROWS.filter(r => matchesFilters(r, null)).length;
      }

      render();
    })();
    </script>
    <?php
}

// ─────────────────────────────────────────────────────────────
// CSV EXPORT
// ─────────────────────────────────────────────────────────────
function arrahma_export_csv() {
    global $wpdb;
    $table   = $wpdb->prefix . ARRAHMA_TABLE;
    // Eén regel per les, met de persoonsgegevens herhaald: wie twee lessen volgt, staat er twee keer.
    $entries = $wpdb->get_results( arrahma_les_rijen_sql() . ' ORDER BY l.datum_inschrijving DESC, l.id, d.datum_inschrijving', ARRAY_A );
    $labels  = arrahma_category_labels();

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="inschrijvingen-' . date( 'Y-m-d' ) . '.csv"' );
    header( 'Pragma: no-cache' );

    $out = fopen( 'php://output', 'w' );
    fprintf( $out, chr(0xEF) . chr(0xBB) . chr(0xBF) ); // UTF-8 BOM for Excel

    fputcsv( $out, [
        'ID', 'Categorie',
        'Voornaam', 'Achternaam', 'Geboortedatum',
        'Telefoon', 'E-mailadres',
        'Adres', 'Postcode', 'Woonplaats',
        'Niveau', 'Lesdagen (voorkeur)', 'Rekeningnummer', 'Naam rekeninghouder', 'Betaalwijze',
        'Contactpersoon anders', 'Voornaam CP', 'Achternaam CP', 'Telefoon CP',
        'Groep-ID', 'Status', 'Datum inschrijving',
    ], ';' );

    foreach ( $entries as $e ) {
        fputcsv( $out, [
            $e['id'],
            $labels[ $e['inschrijving_voor'] ] ?? $e['inschrijving_voor'],
            $e['voornaam'],
            $e['achternaam'],
            $e['geboortedatum'] ?? '',
            $e['telefoon'],
            $e['email'],
            $e['adres'],
            $e['postcode'],
            $e['woonplaats'],
            arrahma_niveau_label( $e['niveau'] ),
            arrahma_roster_label( $e['rooster'] ?? '' ),
            $e['rekeningnummer'],
            $e['naam_rekeninghouder'],
            arrahma_betaalwijze_label( $e['betaalwijze'] ?? '' ),
            $e['cp_anders'] ? 'Ja' : 'Nee',
            $e['cp_voornaam']   ?? '',
            $e['cp_achternaam'] ?? '',
            $e['cp_telefoon']   ?? '',
            $e['groep_id']      ?? '',
            $e['status'],
            $e['datum_inschrijving'],
        ], ';' );
    }

    fclose( $out );
}

// ─────────────────────────────────────────────────────────────
// DOCENTENPORTAAL — aanwezigheid, notities, klassen en lesrooster
// Spec: docs/specs/docenten-aanwezigheid.md
//
// Docenten werken op een gewone websitepagina met de shortcode [arrahma_docenten], nooit in
// wp-admin. Beheerders (manage_options) zijn het bestuur en zien alles. De echte afscherming zit in
// arrahma_mag_eenheid() en arrahma_mag_leerling(); de redirects weg van wp-admin zijn alleen gemak.
// ─────────────────────────────────────────────────────────────
define( 'ARRAHMA_AANWEZIG_TABLE',      'arrahma_aanwezigheid' );
define( 'ARRAHMA_NOTITIE_TABLE',       'arrahma_notities' );
define( 'ARRAHMA_DOCENT_ROLE',         'arrahma_docent' );
define( 'ARRAHMA_DOCENT_CAP',          'arrahma_aanwezigheid' );
define( 'ARRAHMA_KLAS_CAP',            'arrahma_klassen_beheren' ); // coördinator: klassen van eigen blokken beheren
define( 'ARRAHMA_BETALING_CAP',        'arrahma_betaalgegevens' );  // mag de bankgegevens van een leerling inzien
define( 'ARRAHMA_DOCENT_META',         'arrahma_docent_eenheden' );
define( 'ARRAHMA_KLASSEN_OPTION',      'arrahma_klassen' );
define( 'ARRAHMA_EIGEN_OPTION',        'arrahma_eigen_lessen' ); // zelfgemaakte lessen, zie arrahma_eigen_lessen()
define( 'ARRAHMA_EIGEN_NAAM_MAX',      60 );
define( 'ARRAHMA_EIGEN_MAX',           30 );   // zoveel eigen lessen mogen er hoogstens zijn
define( 'ARRAHMA_EIGEN_CATEGORIE',     'eigen_les' );
define( 'ARRAHMA_VAKANTIES_OPTION',    'arrahma_vakanties' );
define( 'ARRAHMA_LES_UITZ_OPTION',     'arrahma_les_uitzonderingen' );
define( 'ARRAHMA_DOCENTEN_URL_OPTION', 'arrahma_docenten_url' );
define( 'ARRAHMA_SIGNAAL_DREMPEL',     3 );    // keer "afwezig" (zonder bericht) …
define( 'ARRAHMA_SIGNAAL_WEKEN',       8 );    // … binnen zoveel weken → op de signaallijst
define( 'ARRAHMA_ZOEK_DAGEN',          70 );   // zo ver zoeken we naar een vorige/volgende les
define( 'ARRAHMA_MAX_PERIODE_DAGEN',   190 );  // langste periode in het aanwezigheidsoverzicht
define( 'ARRAHMA_NOTITIE_MAX',         2000 ); // tekens per notitie
define( 'ARRAHMA_KLASNAAM_MAX',        60 );

/** Statussen waarmee een inschrijving niet (meer) in een klas zit. */
function arrahma_inactieve_statussen(): array {
    return [ 'afgewezen', 'uitgeschreven' ];
}

/**
 * SQL-fragment "telt deze deelname mee", met de kolomnaam als voorvoegsel, bijv. "d.status".
 *
 * Tot 1.30.0 stonden er vier verschillende varianten van deze vraag in de queries — geen filter,
 * != 'uitgeschreven', NOT IN ('afgewezen','uitgeschreven') en arrahma_inactieve_statussen() in
 * PHP — die elkaar tegenspraken. Dit is nu de enige bron.
 */
function arrahma_actief_sql( string $kolom = 'status' ): string {
    $lijst = array_map( function ( $s ) {
        return "'" . esc_sql( $s ) . "'";
    }, arrahma_inactieve_statussen() );
    return $kolom . ' NOT IN (' . implode( ',', $lijst ) . ')';
}

// ── Deelnames: welke lessen volgt een leerling? ──────────────

/** Alle deelnames van één leerling, oplopend op inschrijfdatum. [ [ rooster, niveau, klas, … ] ] */
function arrahma_deelnames_van( int $leerling, bool $alleen_actief = false ): array {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $waar  = $alleen_actief ? ' AND ' . arrahma_actief_sql() : '';
    return (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$table} WHERE inschrijving_id = %d{$waar} ORDER BY datum_inschrijving, id",
        $leerling
    ), ARRAY_A );
}

/** Eén deelname, of null als deze leerling die les niet volgt. */
function arrahma_deelname( int $leerling, string $rooster ): ?array {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $rij   = $wpdb->get_row( $wpdb->prepare(
        "SELECT * FROM {$table} WHERE inschrijving_id = %d AND rooster = %s",
        $leerling, $rooster
    ), ARRAY_A );
    return is_array( $rij ) ? $rij : null;
}

/** Volgt deze leerling deze les? Gebruikt om een gepost rooster te toetsen. */
function arrahma_volgt_les( int $leerling, string $rooster ): bool {
    return arrahma_deelname( $leerling, $rooster ) !== null;
}

/** Legt de deelname vast die bij een zojuist ingevoegde inschrijving hoort. */
function arrahma_deelname_aanmaken( int $leerling, array $rij ): void {
    global $wpdb;
    $rooster = (string) ( $rij['rooster'] ?? '' );
    if ( $leerling <= 0 || $rooster === '' ) return;

    $wpdb->insert( $wpdb->prefix . ARRAHMA_DEELNAME_TABLE, [
        'inschrijving_id'    => $leerling,
        'rooster'            => $rooster,
        'niveau'             => (string) ( $rij['niveau'] ?? '' ),
        'klas'               => '',
        'inschrijving_voor'  => (string) ( $rij['inschrijving_voor'] ?? '' ),
        'status'             => (string) ( $rij['status'] ?? 'nieuw' ),
        'groep_id'           => $rij['groep_id'] ?? null,
        'datum_inschrijving' => (string) ( $rij['datum_inschrijving'] ?? current_time( 'mysql' ) ),
    ], null );
}

/** De doelgroep die bij een les hoort: kinderen voor een lesblok, de categorie van een lesgroep, eigen les. */
function arrahma_categorie_van_slot( string $slot ): string {
    if ( arrahma_is_eigen_les( $slot ) ) return ARRAHMA_EIGEN_CATEGORIE;
    $groep = arrahma_groepen()[ $slot ] ?? null;
    if ( $groep ) return (string) ( $groep['categorie'] ?? '' );
    return arrahma_slot_is_kinderblok( $slot ) ? 'kinderen' : '';
}

/**
 * Voegt een les toe aan een leerling, of werkt niveau en status van een bestaande les bij.
 * Geeft een lijst fouten terug (leeg = gelukt). De doelgroep volgt uit de les.
 *
 * De capaciteit telt alleen mee als de leerling er een plaats bíj krijgt — een nieuwe les, of een
 * les die van uitgeschreven weer actief wordt. Het niveau aanpassen in een al te volle groep (omdat
 * de capaciteit later is verlaagd) moet gewoon kunnen.
 */
function arrahma_sla_deelname_op( int $leerling, string $rooster, array $waarden ): array {
    global $wpdb;
    $tabel = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;

    if ( ! (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}" . ARRAHMA_TABLE . " WHERE id = %d", $leerling ) ) ) {
        return [ 'Leerling niet gevonden.' ];
    }
    if ( ! isset( arrahma_roster_labels()[ $rooster ] ) ) return [ 'Kies een bestaande les.' ];

    $bestaand = arrahma_deelname( $leerling, $rooster );
    $niveau   = array_key_exists( 'niveau', $waarden ) ? (string) $waarden['niveau'] : (string) ( $bestaand['niveau'] ?? '' );
    $status   = array_key_exists( 'status', $waarden ) ? (string) $waarden['status'] : (string) ( $bestaand['status'] ?? 'nieuw' );
    if ( arrahma_is_eigen_les( $rooster ) ) $niveau = '';   // de niveauladder hoort bij het Arabisch

    $fouten = [];
    if ( $niveau !== '' && ! isset( arrahma_niveau_labels()[ $niveau ] ) ) $fouten[] = 'Ongeldig niveau.';
    if ( ! in_array( $status, arrahma_statussen(), true ) ) $fouten[] = 'Ongeldige status.';

    $wordt_actief = ! in_array( $status, arrahma_inactieve_statussen(), true );
    $was_actief   = $bestaand && ! in_array( (string) $bestaand['status'], arrahma_inactieve_statussen(), true );
    if ( ! $fouten && $wordt_actief && ! $was_actief ) {
        $bezet = arrahma_rooster_count( $rooster, $leerling );
        $cap   = arrahma_cap_for( $rooster );
        if ( $bezet >= $cap ) {
            $fouten[] = sprintf( '%s zit vol (%d/%d).', arrahma_roster_label( $rooster ), $bezet, $cap );
        }
    }
    if ( $fouten ) return $fouten;

    if ( $bestaand ) {
        $ok = $wpdb->update( $tabel, [ 'niveau' => $niveau, 'status' => $status ], [ 'id' => (int) $bestaand['id'] ], [ '%s', '%s' ], [ '%d' ] );
    } else {
        $ok = $wpdb->insert( $tabel, [
            'inschrijving_id'    => $leerling,
            'rooster'            => $rooster,
            'niveau'             => $niveau,
            'klas'               => '',
            'inschrijving_voor'  => arrahma_categorie_van_slot( $rooster ),
            'status'             => $status,
            'datum_inschrijving' => current_time( 'mysql' ),
        ], [ '%d', '%s', '%s', '%s', '%s', '%s', '%s' ] );
    }
    return $ok === false ? [ 'Opslaan in de database is mislukt.' ] : [];
}

/**
 * Haalt een les weg bij een leerling. Staat er aanwezigheid op, dan niet: dan is "uitgeschreven"
 * de weg, zodat de geschiedenis bewaard en zichtbaar blijft. Geeft null of de reden terug.
 */
function arrahma_verwijder_deelname( int $leerling, string $rooster ): ?string {
    global $wpdb;
    if ( ! arrahma_volgt_les( $leerling, $rooster ) ) return 'Deze leerling volgt die les niet.';
    $aanwezig = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}" . ARRAHMA_AANWEZIG_TABLE . " WHERE inschrijving_id = %d AND rooster = %s",
        $leerling, $rooster
    ) );
    if ( $aanwezig > 0 ) {
        return 'Er staan ' . $aanwezig . ' aanwezigheidsregel(s) op deze les. Zet de status op Uitgeschreven; dan blijft de geschiedenis bewaard.';
    }
    $wpdb->delete( $wpdb->prefix . ARRAHMA_DEELNAME_TABLE, [ 'inschrijving_id' => $leerling, 'rooster' => $rooster ], [ '%d', '%s' ] );
    return null;
}

/**
 * Welke les van deze leerling staat in beeld? De les van de eenheid waar je vandaan komt, als hij
 * die volgt; anders de eerste actieve les die deze gebruiker ook mag zien; anders de eerste.
 */
function arrahma_leerling_les_in_beeld( int $leerling, string $sleutel = '' ): string {
    $roosters = arrahma_roosters_van( $leerling );
    $gevraagd = arrahma_rooster_van_eenheid( $sleutel );
    if ( $gevraagd !== '' && in_array( $gevraagd, $roosters, true ) ) return $gevraagd;

    $eigen = arrahma_is_bestuur() ? null : array_column( arrahma_docent_eenheden( get_current_user_id() ), 'slot' );
    foreach ( arrahma_deelnames_van( $leerling, true ) as $d ) {
        if ( $eigen === null || in_array( $d['rooster'], $eigen, true ) ) return (string) $d['rooster'];
    }
    return (string) ( $roosters[0] ?? '' );
}

/**
 * Alle lessen van een leerling als bestemming: [ [ sleutel, titel, klas, rooster, status ] ].
 * De sleutel is de klas als de leerling is ingedeeld, anders het blok — net als in de lijsten.
 */
function arrahma_leerling_eenheden( int $leerling ): array {
    $uit = [];
    foreach ( arrahma_deelnames_van( $leerling ) as $d ) {
        $les = arrahma_leerling_eenheid( (object) [ 'rooster' => $d['rooster'], 'klas' => $d['klas'] ] );
        $uit[] = $les + [ 'rooster' => (string) $d['rooster'], 'status' => (string) $d['status'] ];
    }
    return $uit;
}

/** Het rooster achter een eenheidsleutel (blok of klas-id), of '' als die niet bestaat. */
function arrahma_rooster_van_eenheid( string $sleutel ): string {
    if ( $sleutel === '' ) return '';
    $eenheid = arrahma_eenheid( $sleutel );
    return $eenheid ? (string) $eenheid['slot'] : '';
}

/**
 * SQL voor "één rij per les": de leerlinggegevens met daaroverheen de lesvelden van de deelname.
 * Een leerling zonder les komt er één keer in, met de (oude) waarden van zijn eigen rij. Gebruik
 * het alias l voor de leerling en d voor de deelname in een WHERE of ORDER BY.
 */
function arrahma_les_rijen_sql(): string {
    global $wpdb;
    $l = $wpdb->prefix . ARRAHMA_TABLE;
    $d = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    return "SELECT l.*,
                COALESCE(d.rooster, l.rooster)                     AS rooster,
                COALESCE(d.niveau, l.niveau)                       AS niveau,
                COALESCE(d.klas, '')                               AS klas,
                COALESCE(d.inschrijving_voor, l.inschrijving_voor) AS inschrijving_voor,
                COALESCE(d.status, l.status)                       AS status,
                COALESCE(d.groep_id, l.groep_id)                   AS groep_id,
                d.id                                               AS deelname_id
            FROM {$l} l LEFT JOIN {$d} d ON d.inschrijving_id = l.id";
}

/** Leerling-id's die deze les volgen; de allowlist bij het indelen en verplaatsen. */
function arrahma_leerling_ids_in_slot( string $slot ): array {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
        "SELECT inschrijving_id FROM {$table} WHERE rooster = %s", $slot
    ) ) );
}

/** De roosters van één leerling, in volgorde. */
function arrahma_roosters_van( int $leerling, bool $alleen_actief = false ): array {
    return array_column( arrahma_deelnames_van( $leerling, $alleen_actief ), 'rooster' );
}

// ── Rol en toegang ───────────────────────────────────────────

/** Rol "Docent": alleen lezen + aanwezigheid. Idempotent, draait bij elke versie-update. */
function arrahma_registreer_docent_rol(): void {
    $rol = get_role( ARRAHMA_DOCENT_ROLE );
    if ( ! $rol ) {
        add_role( ARRAHMA_DOCENT_ROLE, 'Docent', [ 'read' => true, ARRAHMA_DOCENT_CAP => true ] );
        return;
    }
    if ( ! $rol->has_cap( ARRAHMA_DOCENT_CAP ) ) {
        $rol->add_cap( ARRAHMA_DOCENT_CAP );
    }
}

/** Beheerders zijn het bestuur: alle groepen, klassen en notities. */
function arrahma_is_bestuur(): bool {
    return current_user_can( 'manage_options' );
}

/**
 * Mag deze gebruiker de klassen van dit blok beheren?
 * Beheerders altijd; een coördinator (docentaccount met ARRAHMA_KLAS_CAP, vaak een gedeeld account)
 * alleen voor blokken waaraan hij gekoppeld is.
 */
function arrahma_mag_klassen( string $slot ): bool {
    if ( arrahma_is_bestuur() ) return true;
    if ( ! current_user_can( ARRAHMA_KLAS_CAP ) ) return false;
    foreach ( arrahma_docent_eenheden( get_current_user_id() ) as $eenheid ) {
        if ( $eenheid['slot'] === $slot ) return true;
    }
    return false;
}

/** Docent zonder beheerrechten — hoort wp-admin niet te zien. */
function arrahma_is_alleen_docent(): bool {
    return is_user_logged_in() && current_user_can( ARRAHMA_DOCENT_CAP ) && ! arrahma_is_bestuur();
}

/** Adres van de docentenpagina; de shortcode legt het vast zodra de pagina één keer is bekeken. */
function arrahma_docenten_url(): string {
    $url = (string) get_option( ARRAHMA_DOCENTEN_URL_OPTION, '' );
    return $url !== '' ? $url : home_url( '/docenten/' );
}

add_filter( 'login_redirect', function ( $redirect_to, $requested, $user ) {
    if ( $user instanceof WP_User && $user->has_cap( ARRAHMA_DOCENT_CAP ) && ! $user->has_cap( 'manage_options' ) ) {
        return arrahma_docenten_url();
    }
    return $redirect_to;
}, 10, 3 );

function arrahma_stuur_docent_weg_uit_admin(): void {
    if ( wp_doing_ajax() || ! arrahma_is_alleen_docent() ) return;
    wp_safe_redirect( arrahma_docenten_url() );
    exit;
}
add_action( 'admin_init', 'arrahma_stuur_docent_weg_uit_admin' );
// Beheerpagina's waar de docent geen recht op heeft, weigert WordPress al vóór admin_init.
add_action( 'admin_page_access_denied', 'arrahma_stuur_docent_weg_uit_admin' );

add_filter( 'show_admin_bar', function ( $show ) {
    return arrahma_is_alleen_docent() ? false : $show;
} );

// ── Klassen en eenheden ──────────────────────────────────────

/** [ klas_id => [ 'slot' => string, 'naam' => string ] ], in aanmaakvolgorde. */
function arrahma_klassen(): array {
    $klassen = get_option( ARRAHMA_KLASSEN_OPTION, [] );
    return is_array( $klassen ) ? $klassen : [];
}

/** Klassen binnen één lesblok/lesgroep: [ klas_id => naam ]. */
function arrahma_klassen_van_slot( string $slot ): array {
    $uit = [];
    foreach ( arrahma_klassen() as $id => $klas ) {
        if ( ( $klas['slot'] ?? '' ) === $slot ) {
            $uit[ $id ] = (string) $klas['naam'];
        }
    }
    return $uit;
}

/** Vergelijksleutel voor klasnamen: hoofdletters en dubbele spaties tellen niet mee. */
function arrahma_klasnaam_sleutel( string $naam ): string {
    $naam = preg_replace( '/\s+/u', ' ', trim( $naam ) );
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( $naam, 'UTF-8' ) : strtolower( $naam );
}

/** Bestaat er in dit blok al een klas met deze naam? $negeer slaat de klas over die hernoemd wordt. */
function arrahma_klasnaam_bezet( string $slot, string $naam, string $negeer = '' ): bool {
    $sleutel = arrahma_klasnaam_sleutel( $naam );
    foreach ( arrahma_klassen() as $id => $klas ) {
        if ( (string) $id === $negeer || ( $klas['slot'] ?? '' ) !== $slot ) continue;
        if ( arrahma_klasnaam_sleutel( (string) ( $klas['naam'] ?? '' ) ) === $sleutel ) return true;
    }
    return false;
}

/** Leesbare naam van een lesblok/lesgroep inclusief doelgroep, bijv. "Broeders 17+ · Zondag 09:30–11:00 — Niveau 1…". */
function arrahma_slot_naam( string $slot ): string {
    if ( arrahma_is_eigen_les( $slot ) ) return arrahma_roster_label( $slot );
    return arrahma_slot_doelgroep( $slot ) . ' · ' . arrahma_roster_label( $slot );
}

/**
 * Een eenheid is waar een docent aan hangt en waarvoor aanwezigheid wordt bijgehouden:
 * een heel lesblok/lesgroep (sleutel = slot-sleutel) of één klas daarbinnen (sleutel = klas-id).
 * Zonder klassen is het hele blok de klas.
 */
function arrahma_eenheid( string $sleutel ): ?array {
    $slots   = arrahma_roster_labels();
    $klassen = arrahma_klassen();

    if ( isset( $klassen[ $sleutel ] ) ) {
        $slot = (string) $klassen[ $sleutel ]['slot'];
        if ( ! isset( $slots[ $slot ] ) ) return null;
        return [
            'sleutel' => $sleutel,
            'slot'    => $slot,
            'klas'    => $sleutel,
            'label'   => arrahma_slot_naam( $slot ) . ' — ' . $klassen[ $sleutel ]['naam'],
        ];
    }
    if ( isset( $slots[ $sleutel ] ) ) {
        $heeft_klassen = (bool) arrahma_klassen_van_slot( $sleutel );
        return [
            'sleutel' => $sleutel,
            'slot'    => $sleutel,
            'klas'    => '',
            'label'   => arrahma_slot_naam( $sleutel ) . ( $heeft_klassen ? ' — alle klassen' : '' ),
        ];
    }
    return null;
}

/**
 * Mag dit account de bankgegevens van een leerling zien? Bestuur, of een docentaccount met het
 * vinkje in wp-admin. Alleen inzien: wijzigen en exporteren blijft aan het bestuur.
 */
function arrahma_mag_betaalgegevens(): bool {
    return arrahma_is_bestuur() || current_user_can( ARRAHMA_BETALING_CAP );
}

/** Alle eenheden: per blok/groep eerst het geheel, dan de klassen. */
function arrahma_alle_eenheden(): array {
    $uit = [];
    foreach ( array_keys( arrahma_roster_labels() ) as $slot ) {
        $uit[ $slot ] = arrahma_eenheid( $slot );
        foreach ( array_keys( arrahma_klassen_van_slot( $slot ) ) as $klas_id ) {
            $eenheid = arrahma_eenheid( $klas_id );
            if ( $eenheid ) $uit[ $klas_id ] = $eenheid;
        }
    }
    return $uit;
}

/** Eenheden waaraan een docent gekoppeld is; verwijderde klassen vallen er vanzelf uit. */
function arrahma_docent_eenheden( int $user_id ): array {
    $sleutels = get_user_meta( $user_id, ARRAHMA_DOCENT_META, true );
    $uit = [];
    foreach ( is_array( $sleutels ) ? $sleutels : [] as $sleutel ) {
        $eenheid = arrahma_eenheid( (string) $sleutel );
        if ( $eenheid ) $uit[ $eenheid['sleutel'] ] = $eenheid;
    }
    return $uit;
}

function arrahma_eenheden_voor_gebruiker(): array {
    if ( arrahma_is_bestuur() ) return arrahma_alle_eenheden();
    if ( ! current_user_can( ARRAHMA_DOCENT_CAP ) ) return [];
    return arrahma_docent_eenheden( get_current_user_id() );
}

function arrahma_mag_eenheid( string $sleutel ): ?array {
    $eenheden = arrahma_eenheden_voor_gebruiker();
    return $eenheden[ $sleutel ] ?? null;
}

/** Actieve leerlingen van een blok/groep, op naam. */
/**
 * Actieve leerlingen van één les. De leerlinggegevens komen uit de leerlingtabel, de lesgebonden
 * velden (niveau, klas, status) uit de deelname — die horen bij de les, niet bij de persoon.
 */
function arrahma_leerlingen_van_slot( string $slot ): array {
    global $wpdb;
    $l = $wpdb->prefix . ARRAHMA_TABLE;
    $d = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    return $wpdb->get_results( $wpdb->prepare(
        "SELECT l.*, d.rooster, d.niveau, d.klas, d.inschrijving_voor, d.status, d.id AS deelname_id
         FROM {$d} d INNER JOIN {$l} l ON l.id = d.inschrijving_id
         WHERE d.rooster = %s AND " . arrahma_actief_sql( 'd.status' ) . "
         ORDER BY l.voornaam, l.achternaam",
        $slot
    ) );
}

/**
 * Leerlingen van een eenheid in secties [ [ 'titel' => string, 'rijen' => object[] ] ].
 * Wie in een blok met klassen nog niet is ingedeeld, staat onderaan bij elke klas van dat blok,
 * zodat niemand bij het aanwezigheid opnemen tussen wal en schip valt.
 */
function arrahma_eenheid_secties( array $eenheid ): array {
    $rijen   = arrahma_leerlingen_van_slot( $eenheid['slot'] );
    $klassen = arrahma_klassen_van_slot( $eenheid['slot'] );
    if ( ! $klassen ) {
        return [ [ 'titel' => '', 'rijen' => $rijen ] ];
    }

    $per_klas = [];
    $zonder   = [];
    foreach ( $rijen as $rij ) {
        $klas = (string) ( $rij->klas ?? '' );
        if ( isset( $klassen[ $klas ] ) ) {
            $per_klas[ $klas ][] = $rij;
        } else {
            $zonder[] = $rij;
        }
    }

    $secties = [];
    if ( $eenheid['klas'] !== '' ) {
        $secties[] = [ 'titel' => '', 'rijen' => $per_klas[ $eenheid['klas'] ] ?? [] ];
    } else {
        foreach ( $klassen as $id => $naam ) {
            $secties[] = [ 'titel' => $naam, 'rijen' => $per_klas[ $id ] ?? [] ];
        }
    }
    if ( $zonder ) {
        $secties[] = [ 'titel' => 'Nog niet in een klas', 'rijen' => $zonder ];
    }
    return $secties;
}

function arrahma_aantal_in_secties( array $secties ): int {
    $n = 0;
    foreach ( $secties as $sectie ) $n += count( $sectie['rijen'] );
    return $n;
}

/** Mag de huidige gebruiker deze leerling zien en bijwerken? */
function arrahma_mag_leerling( $rij ): bool {
    if ( ! $rij ) return false;
    if ( arrahma_is_bestuur() ) return true;
    if ( ! current_user_can( ARRAHMA_DOCENT_CAP ) ) return false;
    // Een leerling kan meerdere lessen volgen: wie één daarvan geeft, mag de leerling zien.
    // Toegang kijkt naar de actieve deelnames, niet naar de status op de leerlingrij.
    $deelnames = arrahma_deelnames_van( (int) $rij->id, true );
    if ( ! $deelnames ) return false;

    $eenheden = arrahma_docent_eenheden( get_current_user_id() );
    foreach ( $deelnames as $deelname ) {
        $slot    = (string) $deelname['rooster'];
        $klas    = (string) ( $deelname['klas'] ?? '' );
        $klassen = arrahma_klassen_van_slot( $slot );
        foreach ( $eenheden as $eenheid ) {
            if ( $eenheid['slot'] !== $slot ) continue;
            if ( $eenheid['klas'] === '' || $eenheid['klas'] === $klas || ! isset( $klassen[ $klas ] ) ) {
                return true;
            }
        }
    }
    return false;
}

/**
 * De leerlingrij, met daaroverheen de lesvelden (rooster, niveau, klas, categorie, status) van één
 * deelname: die van $rooster als de leerling die les volgt, anders de eerste actieve, anders de
 * eerste. Zo blijven alle plekken die $rij->rooster of $rij->status lezen werken, en dragen ze
 * de waarde van de les die in beeld is in plaats van de stilgezette kolommen op de leerlingrij.
 * Zonder deelnames zijn de lesvelden leeg.
 */
function arrahma_haal_inschrijving( int $id, string $rooster = '' ) {
    global $wpdb;
    if ( $id <= 0 ) return null;
    $table = $wpdb->prefix . ARRAHMA_TABLE;
    $rij   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
    if ( ! $rij ) return null;

    $deelnames = arrahma_deelnames_van( $id );
    $kies      = null;
    foreach ( $deelnames as $d ) {
        if ( $rooster !== '' && $d['rooster'] === $rooster ) { $kies = $d; break; }
    }
    if ( ! $kies ) {
        foreach ( $deelnames as $d ) {
            if ( ! in_array( $d['status'], arrahma_inactieve_statussen(), true ) ) { $kies = $d; break; }
        }
    }
    if ( ! $kies && $deelnames ) $kies = $deelnames[0];

    $rij->deelname_id = $kies ? (int) $kies['id'] : 0;
    $rij->rooster     = $kies ? (string) $kies['rooster'] : '';
    $rij->niveau      = $kies ? (string) $kies['niveau'] : '';
    $rij->klas        = $kies ? (string) $kies['klas'] : '';
    if ( $kies ) {
        $rij->inschrijving_voor = (string) $kies['inschrijving_voor'];
        $rij->status            = (string) $kies['status'];
    }
    return $rij;
}

// ── Lesrooster ───────────────────────────────────────────────

function arrahma_vandaag(): string {
    return current_time( 'Y-m-d' );
}

function arrahma_geldige_datum( string $datum ): bool {
    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $datum, $m ) ) return false;
    return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

function arrahma_verschuif_datum( string $datum, int $dagen ): string {
    return ( new DateTimeImmutable( $datum ) )->modify( sprintf( '%+d days', $dagen ) )->format( 'Y-m-d' );
}

/** "maandag 5 oktober 2026" in de taal van de site. */
function arrahma_datum_lang( string $datum ): string {
    return date_i18n( 'l j F Y', strtotime( $datum . ' 12:00:00' ) );
}

function arrahma_datum_kort( string $datum ): string {
    return date_i18n( 'D j M', strtotime( $datum . ' 12:00:00' ) );
}

/** ISO-weekdagen (1 = maandag) uit de dag-tekst van een blok/groep; "Zaterdag & zondag" geeft [6, 7]. */
function arrahma_slot_weekdagen( string $slot ): array {
    return arrahma_weekdagen_uit_tekst( arrahma_slot_dag_tijd( $slot )['dag'] );
}

/** Weekdagnummers (1 = maandag) die in een stuk tekst genoemd worden, bijv. "Maandag & woensdag". */
function arrahma_weekdagen_uit_tekst( string $tekst ): array {
    $dag   = strtolower( $tekst );
    $namen = [ 'maandag' => 1, 'dinsdag' => 2, 'woensdag' => 3, 'donderdag' => 4, 'vrijdag' => 5, 'zaterdag' => 6, 'zondag' => 7 ];
    $uit   = [];
    foreach ( $namen as $naam => $nummer ) {
        if ( strpos( $dag, $naam ) !== false ) $uit[] = $nummer;
    }
    return $uit;
}

/**
 * [ [ 'naam' => string, 'van' => Y-m-d, 'tot' => Y-m-d, 'slots' => string[] ] ], op begindatum.
 * 'slots' leeg of afwezig = voor alle groepen; anders alleen voor die blokken/lesgroepen.
 */
function arrahma_vakanties(): array {
    $vakanties = get_option( ARRAHMA_VAKANTIES_OPTION, [] );
    $vakanties = is_array( $vakanties ) ? array_values( $vakanties ) : [];
    usort( $vakanties, function ( $a, $b ) { return strcmp( $a['van'], $b['van'] ); } );
    return $vakanties;
}

/** [ [ 'slot' => string, 'datum' => Y-m-d, 'soort' => 'vervalt'|'extra' ] ], op datum. */
function arrahma_les_uitzonderingen(): array {
    $lijst = get_option( ARRAHMA_LES_UITZ_OPTION, [] );
    $lijst = is_array( $lijst ) ? array_values( $lijst ) : [];
    usort( $lijst, function ( $a, $b ) { return strcmp( $a['datum'], $b['datum'] ); } );
    return $lijst;
}

/** Geldt een vakantie voor dit blok? */
function arrahma_vakantie_geldt( array $vakantie, string $slot ): bool {
    return empty( $vakantie['slots'] ) || in_array( $slot, (array) $vakantie['slots'], true );
}

/** Voor wie een vakantie geldt, leesbaar: "Alle groepen", "Kinderen (alle blokken)" of een opsomming. */
function arrahma_vakantie_bereik( array $vakantie ): string {
    if ( empty( $vakantie['slots'] ) ) return 'Alle groepen';
    $per_doelgroep = [];
    foreach ( array_keys( arrahma_roster_labels() ) as $slot ) {
        $per_doelgroep[ arrahma_slot_doelgroep( $slot ) ][] = $slot;
    }
    $delen = [];
    foreach ( $per_doelgroep as $doelgroep => $slots ) {
        $gekozen = array_values( array_intersect( $slots, (array) $vakantie['slots'] ) );
        if ( ! $gekozen ) continue;
        $delen[] = count( $gekozen ) === count( $slots )
            ? $doelgroep . ' (alles)'
            : $doelgroep . ': ' . implode( ', ', array_map( 'arrahma_roster_label', $gekozen ) );
    }
    return implode( ' · ', $delen );
}

/**
 * Is er les? [ 'les' => bool, 'reden' => string ].
 * Volgorde: uitzondering voor dit blok > weekdag > vakantie. Er is geen begin- of einddatum:
 * de kalender loopt het hele jaar door.
 */
function arrahma_lesdag_info( string $slot, string $datum ): array {
    foreach ( arrahma_les_uitzonderingen() as $u ) {
        if ( $u['slot'] === $slot && $u['datum'] === $datum ) {
            return $u['soort'] === 'extra'
                ? [ 'les' => true,  'reden' => 'Extra les' ]
                : [ 'les' => false, 'reden' => 'Deze les vervalt.' ];
        }
    }

    $weekdag = (int) ( new DateTimeImmutable( $datum ) )->format( 'N' );
    if ( ! in_array( $weekdag, arrahma_slot_weekdagen( $slot ), true ) ) {
        return [ 'les' => false, 'reden' => 'Op deze dag heeft deze groep geen les.' ];
    }

    foreach ( arrahma_vakanties() as $vakantie ) {
        if ( $datum >= $vakantie['van'] && $datum <= $vakantie['tot'] && arrahma_vakantie_geldt( $vakantie, $slot ) ) {
            return [ 'les' => false, 'reden' => 'Geen les: ' . $vakantie['naam'] . '.' ];
        }
    }
    return [ 'les' => true, 'reden' => '' ];
}

function arrahma_is_lesdag( string $slot, string $datum ): bool {
    return arrahma_lesdag_info( $slot, $datum )['les'];
}

/** Dichtstbijzijnde les vóór (richting -1) of na (+1) een datum, of null. */
function arrahma_zoek_les( string $slot, string $vanaf, int $richting ): ?string {
    for ( $i = 1; $i <= ARRAHMA_ZOEK_DAGEN; $i++ ) {
        $datum = arrahma_verschuif_datum( $vanaf, $i * $richting );
        if ( arrahma_is_lesdag( $slot, $datum ) ) return $datum;
    }
    return null;
}

/** De les van vandaag, anders de laatst verstreken les. */
function arrahma_standaard_lesdatum( string $slot ): string {
    $vandaag = arrahma_vandaag();
    if ( arrahma_is_lesdag( $slot, $vandaag ) ) return $vandaag;
    return arrahma_zoek_les( $slot, $vandaag, -1 ) ?? $vandaag;
}

function arrahma_lesdata_in_periode( string $slot, string $van, string $tot ): array {
    $uit = [];
    for ( $datum = $van; $datum <= $tot; $datum = arrahma_verschuif_datum( $datum, 1 ) ) {
        if ( arrahma_is_lesdag( $slot, $datum ) ) $uit[] = $datum;
    }
    return $uit;
}

// ── Aanwezigheid ─────────────────────────────────────────────

function arrahma_aanwezig_statussen(): array {
    return [ 'aanwezig' => 'Aanwezig', 'te_laat' => 'Te laat', 'afgemeld' => 'Afgemeld', 'afwezig' => 'Afwezig' ];
}

function arrahma_aanwezig_kleuren(): array {
    return [ 'aanwezig' => '#2e7d32', 'te_laat' => '#9a6a10', 'afgemeld' => '#323f44', 'afwezig' => '#c62828' ];
}

/** Eén letter per status voor het overzicht: A, L, M, X. */
function arrahma_aanwezig_letters(): array {
    return [ 'aanwezig' => 'A', 'te_laat' => 'L', 'afgemeld' => 'M', 'afwezig' => 'X' ];
}

/** [ inschrijving_id => status ] voor één les. */
function arrahma_aanwezigheid_op( string $slot, string $datum ): array {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $rows  = $wpdb->get_results( $wpdb->prepare(
        "SELECT inschrijving_id, status FROM {$table} WHERE rooster = %s AND lesdatum = %s",
        $slot, $datum
    ) );
    $uit = [];
    foreach ( $rows as $row ) $uit[ (int) $row->inschrijving_id ] = $row->status;
    return $uit;
}

/**
 * Ids van leerlingen die vóór deze lesdag al waren afgemeld, zodat de presentielijst dat op de dag
 * zelf kan laten zien. Apart gehouden: arrahma_aanwezigheid_op() geeft bewust [ id => status ].
 */
function arrahma_vooraf_afgemeld_op( string $slot, string $datum ): array {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $rows  = $wpdb->get_results( $wpdb->prepare(
        "SELECT inschrijving_id FROM {$table}
         WHERE rooster = %s AND lesdatum = %s AND status = 'afgemeld' AND DATE(gewijzigd_op) < lesdatum",
        $slot, $datum
    ) );
    $uit = [];
    foreach ( $rows as $row ) $uit[] = (int) $row->inschrijving_id;
    return $uit;
}

/**
 * Mag deze status op deze lesdatum gezet worden? null = ja, anders de reden voor de gebruiker.
 *
 * Eén plek voor de regel, twee aanroepers: de AJAX van de presentielijst en het afmeldformulier op
 * de leerlingpagina. Vooruit is "heeft zich afgemeld" de enige eerlijke uitspraak — aanwezig of te
 * laat op een les die nog niet geweest is, is verzonnen, en een toekomstige 'afwezig' zou de
 * signaallijst "vaak afwezig zonder bericht" vervuilen.
 */
function arrahma_aanwezigheid_bezwaar( string $slot, string $datum, string $status ): ?string {
    if ( ! arrahma_geldige_datum( $datum ) || ! arrahma_is_lesdag( $slot, $datum ) ) {
        return 'Op deze datum is geen les.';
    }
    if ( $status !== '' && ! isset( arrahma_aanwezig_statussen()[ $status ] ) ) {
        return 'Onbekende status.';
    }

    // Vandaag en eerder: alles mag, net als voorheen.
    if ( $datum <= arrahma_vandaag() ) return null;

    if ( $datum > arrahma_verschuif_datum( arrahma_vandaag(), ARRAHMA_AFMELD_DAGEN ) ) {
        return 'Je kunt tot ' . (int) ARRAHMA_AFMELD_DAGEN . ' dagen vooruit afmelden.';
    }
    if ( $status !== '' && $status !== 'afgemeld' ) {
        return 'Deze les is nog niet geweest. Je kunt een leerling wel alvast afmelden.';
    }
    return null;
}

/**
 * Is deze afmelding vóór de lesdag zelf vastgelegd?
 *
 * Af te leiden uit gewijzigd_op, dat bij elke insert én update op de kloktijd wordt gezet. De
 * markering verdwijnt dus vanzelf zodra iemand het op de dag zelf nog aanpast. Geen extra kolom.
 */
function arrahma_is_vooraf_afgemeld( string $status, string $lesdatum, string $gewijzigd_op ): bool {
    if ( $status !== 'afgemeld' || $gewijzigd_op === '' ) return false;
    return substr( $gewijzigd_op, 0, 10 ) < $lesdatum;
}

/**
 * Komende afmeldingen van één leerling, oplopend: [ [ 'lesdatum' => Y-m-d, 'rooster', 'status', 'gewijzigd_op' ] ].
 * Met $rooster alleen die van één les — wie twee lessen volgt, meldt zich per les af.
 */
function arrahma_komende_afmeldingen( int $inschrijving_id, string $rooster = '' ): array {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $les   = $rooster !== '' ? $wpdb->prepare( ' AND rooster = %s', $rooster ) : '';
    return (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT lesdatum, rooster, status, gewijzigd_op FROM {$table}
         WHERE inschrijving_id = %d AND lesdatum > %s{$les} ORDER BY lesdatum ASC",
        $inschrijving_id, arrahma_vandaag()
    ), ARRAY_A );
}

/** Zet of wist (status '') de aanwezigheid van één leerling voor één les. */
function arrahma_zet_aanwezigheid( int $inschrijving_id, string $slot, string $datum, string $status ): bool {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;

    if ( $status === '' ) {
        return false !== $wpdb->delete( $table, [ 'inschrijving_id' => $inschrijving_id, 'lesdatum' => $datum, 'rooster' => $slot ], [ '%d', '%s', '%s' ] );
    }
    return false !== $wpdb->query( $wpdb->prepare(
        "INSERT INTO {$table} (inschrijving_id, rooster, lesdatum, status, door, gewijzigd_op)
         VALUES (%d, %s, %s, %s, %d, %s)
         ON DUPLICATE KEY UPDATE status = VALUES(status), door = VALUES(door), gewijzigd_op = VALUES(gewijzigd_op)",
        $inschrijving_id, $slot, $datum, $status, get_current_user_id(), current_time( 'mysql' )
    ) );
}

add_action( 'wp_ajax_arrahma_aanwezigheid', 'arrahma_ajax_aanwezigheid' );

function arrahma_ajax_aanwezigheid(): void {
    check_ajax_referer( 'arrahma_aanwezigheid', 'nonce' );

    $id      = absint( $_POST['inschrijving_id'] ?? 0 );
    $datum   = sanitize_text_field( wp_unslash( $_POST['datum'] ?? '' ) );
    $status  = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
    $sleutel = sanitize_key( wp_unslash( $_POST['eenheid'] ?? '' ) );
    $rij     = arrahma_haal_inschrijving( $id );

    if ( ! arrahma_mag_leerling( $rij ) ) {
        wp_send_json_error( [ 'bericht' => 'Je hebt geen toegang tot deze leerling.' ], 403 );
    }

    // Het rooster komt van de lijst waar de docent naar kijkt, niet van de leerlingrij: een
    // leerling kan meerdere lessen volgen, en dan zou de aanwezigheid op de verkeerde belanden.
    $rooster = arrahma_rooster_van_eenheid( $sleutel );
    if ( $rooster === '' || ! arrahma_volgt_les( $id, $rooster ) ) {
        wp_send_json_error( [ 'bericht' => 'Deze leerling volgt deze les niet.' ], 400 );
    }

    $bezwaar = arrahma_aanwezigheid_bezwaar( $rooster, $datum, $status );
    if ( $bezwaar !== null ) {
        wp_send_json_error( [ 'bericht' => $bezwaar ], 400 );
    }
    if ( ! arrahma_zet_aanwezigheid( $id, $rooster, $datum, $status ) ) {
        wp_send_json_error( [ 'bericht' => 'Opslaan mislukt, probeer het opnieuw.' ], 500 );
    }
    wp_send_json_success( [ 'status' => $status ] );
}

// ── Notities ─────────────────────────────────────────────────

function arrahma_notities_van( int $inschrijving_id ): array {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_NOTITIE_TABLE;
    return $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$table} WHERE inschrijving_id = %d ORDER BY aangemaakt_op DESC, id DESC",
        $inschrijving_id
    ) );
}

function arrahma_gebruiker_naam( int $user_id ): string {
    $user = $user_id ? get_userdata( $user_id ) : false;
    return $user ? $user->display_name : 'Onbekend';
}

function arrahma_mag_notitie_wijzigen( $notitie ): bool {
    return $notitie && ( arrahma_is_bestuur() || (int) $notitie->auteur === get_current_user_id() );
}

/**
 * Verwerkt notitie-formulieren van de docentenpagina (toevoegen, wijzigen, verwijderen) en stuurt
 * daarna terug naar dezelfde leerling (post/redirect/get, zodat verversen niets dubbel opslaat).
 */
add_action( 'template_redirect', 'arrahma_verwerk_notitie_post' );

/**
 * Vooraf afmelden en weer intrekken vanaf de leerlingpagina. Zelfde opzet als de notities:
 * eigen nonce per leerling, afhandelen op template_redirect, daarna omleiden (PRG).
 */
add_action( 'template_redirect', 'arrahma_verwerk_afmelding_post' );

function arrahma_verwerk_afmelding_post(): void {
    if ( empty( $_POST['arrahma_afmeld_actie'] ) || ! is_user_logged_in() ) return;

    $actie    = sanitize_key( wp_unslash( $_POST['arrahma_afmeld_actie'] ) );
    $leerling = absint( $_POST['leerling'] ?? 0 );
    $eenheid  = sanitize_key( wp_unslash( $_POST['eenheid'] ?? '' ) );
    $datum    = sanitize_text_field( wp_unslash( $_POST['datum'] ?? '' ) );
    $basis    = get_permalink( get_queried_object_id() ) ?: arrahma_docenten_url();
    $terug    = add_query_arg( array_filter( [ 'leerling' => $leerling, 'eenheid' => $eenheid ] ), $basis );
    $klaar    = function ( string $melding ) use ( $terug ) {
        wp_safe_redirect( add_query_arg( 'melding', $melding, $terug ) . '#afmeldingen' );
        exit;
    };

    $nonce = sanitize_text_field( wp_unslash( $_POST['_arrahma_nonce'] ?? '' ) );
    if ( ! wp_verify_nonce( $nonce, 'arrahma_afmelding_' . $leerling ) ) $klaar( 'verlopen' );

    $rij = arrahma_haal_inschrijving( $leerling );
    if ( ! arrahma_mag_leerling( $rij ) ) $klaar( 'geen_toegang' );

    // Het meegestuurde rooster bepaalt de les — een leerling kan er meerdere volgen. Valt dat weg,
    // dan de enige les van de leerling; heeft die er meer, dan is de les niet bepaald.
    $slot = sanitize_key( wp_unslash( $_POST['rooster'] ?? '' ) );
    if ( $slot === '' ) {
        $roosters = arrahma_roosters_van( $leerling );
        $slot     = count( $roosters ) === 1 ? (string) $roosters[0] : '';
    }
    if ( $slot === '' || ! arrahma_volgt_les( $leerling, $slot ) ) $klaar( 'mislukt' );

    $status = ( $actie === 'intrekken' ) ? '' : 'afgemeld';

    // Intrekken mag alleen een afmelding raken die nog niet geweest is; een ingevulde presentie
    // van een verstreken les hoort hier niet weggegooid te kunnen worden.
    if ( $status === '' && $datum <= arrahma_vandaag() ) $klaar( 'mislukt' );

    if ( arrahma_aanwezigheid_bezwaar( $slot, $datum, $status ) !== null ) $klaar( 'mislukt' );
    if ( ! arrahma_zet_aanwezigheid( $leerling, $slot, $datum, $status ) ) $klaar( 'mislukt' );

    $klaar( $status === '' ? 'afmelding_weg' : 'afgemeld' );
}

function arrahma_verwerk_notitie_post(): void {
    if ( empty( $_POST['arrahma_notitie_actie'] ) || ! is_user_logged_in() ) return;
    global $wpdb;

    $actie    = sanitize_key( wp_unslash( $_POST['arrahma_notitie_actie'] ) );
    $leerling = absint( $_POST['leerling'] ?? 0 );
    $eenheid  = sanitize_key( wp_unslash( $_POST['eenheid'] ?? '' ) );
    $basis    = get_permalink( get_queried_object_id() ) ?: arrahma_docenten_url();
    $terug    = add_query_arg( array_filter( [ 'leerling' => $leerling, 'eenheid' => $eenheid ] ), $basis );
    $klaar    = function ( string $melding ) use ( $terug ) {
        wp_safe_redirect( add_query_arg( 'melding', $melding, $terug ) . '#notities' );
        exit;
    };

    $nonce = sanitize_text_field( wp_unslash( $_POST['_arrahma_nonce'] ?? '' ) );
    if ( ! wp_verify_nonce( $nonce, 'arrahma_notitie_' . $leerling ) ) $klaar( 'verlopen' );
    if ( ! arrahma_mag_leerling( arrahma_haal_inschrijving( $leerling ) ) ) $klaar( 'geen_toegang' );

    $table = $wpdb->prefix . ARRAHMA_NOTITIE_TABLE;
    $tekst = trim( sanitize_textarea_field( wp_unslash( $_POST['tekst'] ?? '' ) ) );
    $tekst = function_exists( 'mb_substr' ) ? mb_substr( $tekst, 0, ARRAHMA_NOTITIE_MAX ) : substr( $tekst, 0, ARRAHMA_NOTITIE_MAX );

    if ( $actie === 'toevoegen' ) {
        if ( $tekst === '' ) $klaar( 'leeg' );
        $ok = $wpdb->insert( $table, [
            'inschrijving_id' => $leerling,
            'tekst'           => $tekst,
            'auteur'          => get_current_user_id(),
            'aangemaakt_op'   => current_time( 'mysql' ),
        ], [ '%d', '%s', '%d', '%s' ] );
        $klaar( $ok ? 'toegevoegd' : 'mislukt' );
    }

    $notitie = $wpdb->get_row( $wpdb->prepare(
        "SELECT * FROM {$table} WHERE id = %d AND inschrijving_id = %d",
        absint( $_POST['notitie'] ?? 0 ), $leerling
    ) );
    if ( ! arrahma_mag_notitie_wijzigen( $notitie ) ) $klaar( 'geen_toegang' );

    if ( $actie === 'wijzigen' ) {
        if ( $tekst === '' ) $klaar( 'leeg' );
        $ok = $wpdb->update( $table, [ 'tekst' => $tekst, 'gewijzigd_op' => current_time( 'mysql' ) ], [ 'id' => $notitie->id ], [ '%s', '%s' ], [ '%d' ] );
        $klaar( false !== $ok ? 'gewijzigd' : 'mislukt' );
    }
    if ( $actie === 'verwijderen' ) {
        $ok = $wpdb->delete( $table, [ 'id' => $notitie->id ], [ '%d' ] );
        $klaar( $ok ? 'verwijderd' : 'mislukt' );
    }
    $klaar( 'mislukt' );
}


// ─────────────────────────────────────────────────────────────
// INSCHRIJFFORMULIER (shortcode [arrahma_inschrijven])
// ─────────────────────────────────────────────────────────────
// Het formulier stond tot 1.24.0 als losse HTML in een Elementor-widget (index.html) en werd met
// de hand opnieuw geplakt bij elke wijziging. Nu komt het uit de plugin, net als het
// docentenportaal: stijl, opmaak en script staan hieronder, en alles wat ook in PHP bestaat
// (lesgroepen, lesblokken, capaciteiten, prijzen, reglementen, endpoints) gaat als configuratie
// mee. Daardoor kan het formulier niet meer uit de pas lopen met de plugin.
//
// Zetten: maak een pagina met alleen de shortcode [arrahma_inschrijven].

// Prijzen (Onderwijsreglement v1.0). Jaarbedrag = 10 lesmaanden; de zomervakantie telt niet mee.
define( 'ARRAHMA_PRIJS_EERSTE_KIND',       30 );
define( 'ARRAHMA_PRIJS_VOLGEND_KIND',      27.5 );
define( 'ARRAHMA_PRIJS_JONGEREN_VOLW',     20 );
define( 'ARRAHMA_PRIJS_JAAR_JONGEREN_VOLW', 200 );
define( 'ARRAHMA_REGLEMENT_KINDEREN',      'https://www.vereniging-arrahma.nl/wp-content/uploads/2026/07/Onderwijsreglement-Vereniging-Arrahma-versie-1.0.pdf' );
define( 'ARRAHMA_REGLEMENT_JONGEREN_VOLW', 'https://www.vereniging-arrahma.nl/wp-content/uploads/2026/08/Onderwijsreglement-jongeren-volwassenen-Vereniging-Arrahma-versie-1.0.pdf' );

add_shortcode( 'arrahma_inschrijven', 'arrahma_inschrijven_shortcode' );

function arrahma_inschrijven_shortcode(): string {
    // Het formulier toont per bezoeker andere dingen (open/gesloten, volle groepen): niet cachen.
    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );

    return arrahma_form_css() . arrahma_form_html() . arrahma_form_config() . arrahma_form_js();
}

/**
 * Alles wat het formulier van de server nodig heeft. Eigen lessen zitten er bewust niet in:
 * die staan niet op het formulier (zie arrahma_eigen_lessen()).
 */
function arrahma_form_config(): string {
    // Lesblokken voor kinderen, met dag en tijd apart: het formulier toont ze als losse regels.
    // Gearchiveerde blokken gaan niet mee — die bestaan voor de bezoeker niet.
    $kinderblokken = [];
    foreach ( arrahma_kinderen_blokken( false ) as $sleutel => $blok ) {
        $kinderblokken[ $sleutel ] = [
            'dag'  => (string) ( $blok['dag'] ?? '' ),
            'tijd' => (string) ( $blok['tijd'] ?? '' ),
            'blok' => (string) ( $blok['blok'] ?? '' ),
        ];
    }

    $groepen = [];
    foreach ( arrahma_groepen( false ) as $sleutel => $groep ) {
        $groepen[ $sleutel ] = [
            'categorie' => $groep['categorie'],
            'niveau'    => $groep['niveau'],
            'dag'       => $groep['dag'],
            'tijd'      => $groep['tijd'],
        ];
        if ( isset( $groep['standaard_status'] ) ) {
            $groepen[ $sleutel ]['standaardStatus'] = $groep['standaard_status'];
        }
    }

    // Eigen lessen die aanmeldingen aannemen; een les "alleen via een link" komt wel mee, maar de
    // JS laat hem pas zien met ?toegang=<sleutel> — dezelfde regel als bij lesgroep Niveau 5.
    $eigen = [];
    foreach ( arrahma_eigen_lessen_op_formulier() as $slot => $les ) {
        $eigen[ $slot ] = [
            'naam'      => $les['naam'],
            'dag'       => (string) ( $les['dag'] ?? '' ),
            'tijd'      => (string) ( $les['tijd'] ?? '' ),
            'velden'    => arrahma_eigen_kolommen( $les ),
            'prijs'     => arrahma_eigen_prijs( $slot ),
            'reglement' => (string) ( $les['reglement'] ?? '' ),
            'status'    => arrahma_slot_status_for( $slot ),
        ];
    }

    $config = [
        'endpoints' => [
            'inschrijving'  => rest_url( 'arrahma/v1/inschrijving' ),
            'roosterCounts' => rest_url( 'arrahma/v1/rooster-counts' ),
            'formMode'      => rest_url( 'arrahma/v1/form-mode' ),
        ],
        'roosterCap'       => ARRAHMA_ROOSTER_CAP,
        'groepCap'         => ARRAHMA_GROEP_CAP,
        'kinderLeeftijd'   => [
            'min'          => arrahma_kinderen_min_leeftijd(),
            'max'          => ARRAHMA_KINDEREN_MAX_LEEFTIJD,
            'volgendJaar'  => arrahma_kinderen_volgend_jaar(),
        ],
        'toegangParam'     => ARRAHMA_TOEGANG_PARAM,
        // De server zet de codes uit de link om naar lesmomenten: zo staat geen enkele code in de pagina.
        'toegang'          => arrahma_toegang_slots( arrahma_toegang_waarde( $_GET[ ARRAHMA_TOEGANG_PARAM ] ?? '' ) ),
        'kinderenRoosters' => array_keys( $kinderblokken ),
        'kinderenBlokken'  => $kinderblokken,
        'niveausKinderen'  => arrahma_kinderen_niveaus_open(),
        'niveaus'          => arrahma_niveaus_met_tekst( arrahma_niveau_labels() ),
        'groepen'          => $groepen,
        'eigenLessen'      => $eigen,
        'prijzen'          => [
            'eersteKind'              => ARRAHMA_PRIJS_EERSTE_KIND,
            'volgendKind'             => ARRAHMA_PRIJS_VOLGEND_KIND,
            'jongerenVolwassenen'     => ARRAHMA_PRIJS_JONGEREN_VOLW,
            'jaarJongerenVolwassenen' => ARRAHMA_PRIJS_JAAR_JONGEREN_VOLW,
        ],
        'reglement'        => [
            'kinderen'            => ARRAHMA_REGLEMENT_KINDEREN,
            'jongerenVolwassenen' => ARRAHMA_REGLEMENT_JONGEREN_VOLW,
        ],
    ];

    return '<script>window.ARRAHMA_FORM = ' . wp_json_encode( $config ) . ';</script>';
}

function arrahma_form_css(): string {
    return <<<'ARRAHMA_FORM_CSS'
<style>
  .msf-wrapper {
      
    font-family: inherit;
    color: #333;
    max-width: 720px;
    margin: 0 auto;
    padding: 0 1rem;
    box-sizing: border-box;
  }

  /* ── Progress ── */
  .msf-progress {
    display: flex;
    align-items: flex-start;
    margin-bottom: 2.5rem;
  }
  .msf-step-indicator {
    display: flex;
    flex-direction: column;
    align-items: center;
    flex: 1;
    position: relative;
  }
  .msf-step-indicator:not(:last-child)::after {
    content: '';
    position: absolute;
    top: 17px;
    left: 50%;
    width: 100%;
    height: 2px;
    background: #ddd;
    z-index: 0;
    transition: background 0.4s;
  }
  .msf-step-indicator.completed:not(:last-child)::after { background: #2d3a4a; }
  .msf-bubble {
    width: 34px; height: 34px;
    border-radius: 50%;
    background: #fff;
    border: 2px solid #ddd;
    color: #aaa;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 0.82rem;
    position: relative; z-index: 1;
    transition: all 0.3s;
  }
  .msf-step-indicator.active .msf-bubble  { background: #2d3a4a; border-color: #2d3a4a; color: #fff; }
  .msf-step-indicator.completed .msf-bubble { background: #2d3a4a; border-color: #2d3a4a; color: #fff; opacity: .55; }
  .msf-step-label {
    font-size: 0.68rem; margin-top: 6px;
    color: #aaa; text-align: center; letter-spacing: .02em;
  }
  .msf-step-indicator.active .msf-step-label    { color: #2d3a4a; font-weight: 600; }
  .msf-step-indicator.completed .msf-step-label { color: #2d3a4a; opacity: .6; }

  /* ── Panels ── */
  .msf-step-panel { display: none; }
  .msf-step-panel.active { display: block; }
  .msf-step-title { font-size: 1.25rem; font-weight: 700; margin: 0 0 .3rem; color: #1a1a1a; }
  .msf-step-sub   { font-size: .88rem; color: #888; margin: 0 0 1.75rem; }

  /* ── Radio cards ── */
  .msf-radio-group { display: flex; flex-direction: column; gap: .65rem; }
  .msf-radio-card {
    display: flex; align-items: center; gap: 1rem;
    border: 1.5px solid #d8d8d8; border-radius: 50px;
    padding: .85rem 1.25rem;
    cursor: pointer; user-select: none; background: #fff;
    transition: border-color .2s, background .2s;
  }
  .msf-radio-card:hover { border-color: #2d3a4a; }
  .msf-radio-card.selected { border-color: #2d3a4a; background: #f4f6f8; }
  .msf-radio-card input[type="radio"] { accent-color: #2d3a4a; width: 17px; height: 17px; flex-shrink: 0; cursor: pointer; }
  .msf-radio-card-text strong { display: block; font-size: .92rem; font-weight: 600; color: #1a1a1a; }
  .msf-radio-card-text span   { font-size: .8rem; color: #888; }
  .msf-radio-card:has(input:disabled) { opacity: .5; cursor: not-allowed; background: #f7f7f7; }
  .msf-radio-card:has(input:disabled):hover { border-color: #d8d8d8; }
  /* Vergrendeld door een toegangslink — neutraal grijs, niet het rood van 'Vol'/'Gesloten'. */
  .lock-badge {
    display: inline-block; margin-left: .5rem; padding: 1px 8px;
    background: #ececef; color: #6b7280; font-size: .68rem; font-weight: 700;
    border-radius: 50px; text-transform: uppercase; letter-spacing: .03em; vertical-align: middle;
  }
  .vol-badge {
    display: inline-block; margin-left: .5rem; padding: 1px 8px;
    background: #fdeaea; color: #d32f2f; font-size: .68rem; font-weight: 700;
    border-radius: 50px; text-transform: uppercase; letter-spacing: .03em; vertical-align: middle;
  }

  /* ── Form rows & fields ── */
  .msf-row { display: grid; gap: .85rem; margin-bottom: .85rem; }
  .msf-row.col-2 { grid-template-columns: 1fr 1fr; }
  .msf-row.col-1 { grid-template-columns: 1fr; }
  .msf-field { display: flex; flex-direction: column; gap: .3rem; }
  .msf-field label { font-size: .82rem; font-weight: 600; color: #555; padding-left: .75rem; }
  .msf-field input, .msf-field select {
    padding: .65rem 1.1rem;
    border: 1.5px solid #d8d8d8; border-radius: 50px;
    font-size: .9rem; font-family: inherit; color: #333; background: #fff;
    width: 100%; box-sizing: border-box;
    appearance: none; -webkit-appearance: none; outline: none;
    transition: border-color .2s;
  }
  .msf-field input:focus, .msf-field select:focus { border-color: #2d3a4a; }
  .msf-field input.error { border-color: #d32f2f; }
  /* Date inputs need native appearance to show the picked date and calendar icon */
  .msf-field input[type="date"] {
    appearance: auto;
    -webkit-appearance: auto;
    padding-right: 0.5rem;
  }
  .msf-field-error { font-size: .76rem; color: #d32f2f; padding-left: .75rem; display: none; }
  .msf-field-error.visible { display: block; }

  /* ── Section label ── */
  .msf-section-label {
    font-size: .75rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: .08em;
    color: #aaa; margin: 1.25rem 0 .75rem;
  }

  /* ── Info box ── */
  .msf-info-box {
    background: #f4f6f8; border-left: 3px solid #2d3a4a;
    border-radius: 0 8px 8px 0; padding: .85rem 1rem;
    font-size: .86rem; color: #555; margin-bottom: 1.25rem; line-height: 1.6;
  }

  /* ── Collapsible reference (niveaus & lesdagen) ── */
  .msf-details {
    border: 1px solid #e2e5e9; border-radius: 12px;
    background: #fbfcfd; margin-bottom: 1.25rem; overflow: hidden;
  }
  .msf-details > summary {
    list-style: none; cursor: pointer;
    padding: .8rem 1rem; font-size: .86rem; font-weight: 600; color: #2d3a4a;
    display: flex; align-items: center;
  }
  .msf-details > summary::-webkit-details-marker { display: none; }
  .msf-details > summary::after {
    content: "\002B"; margin-left: auto;
    font-size: 1.1rem; font-weight: 400; color: #888; line-height: 1;
  }
  .msf-details[open] > summary::after { content: "\2212"; }
  .msf-details-body {
    padding: 0 1rem 1rem; font-size: .84rem; color: #555; line-height: 1.55;
  }
  .msf-details-body h4 {
    margin: 1rem 0 .35rem; font-size: .7rem; font-weight: 700;
    letter-spacing: .08em; text-transform: uppercase; color: #2d3a4a;
  }
  .msf-ref-table { width: 100%; border-collapse: collapse; }
  .msf-ref-table td {
    padding: .35rem .5rem; border-bottom: 1px solid #eef0f2; vertical-align: top;
  }
  .msf-ref-table td:first-child {
    font-weight: 600; color: #1a1a1a; width: 40%;
  }
  .msf-ref-table tr:last-child td { border-bottom: none; }

  /* ── Toggle checkbox (contact person) ── */
  .msf-toggle-row {
    display: flex; align-items: flex-start; gap: .75rem;
    padding: .9rem 1.1rem; margin-bottom: 1rem;
    border: 1.5px solid #d8d8d8; border-radius: 14px;
    background: #fff; cursor: pointer;
    transition: border-color .2s, background .2s;
  }
  .msf-toggle-row.active { border-color: #2d3a4a; background: #f4f6f8; }
  .msf-toggle-row input[type="checkbox"] {
    accent-color: #2d3a4a; width: 17px; height: 17px;
    flex-shrink: 0; margin-top: 2px; cursor: pointer;
  }
  .msf-toggle-row label { font-size: .86rem; line-height: 1.5; cursor: pointer; color: #444; }
  .msf-toggle-row label strong { display: block; color: #1a1a1a; margin-bottom: .1rem; }

  /* ── Contact person section (hidden by default) ── */
  .msf-contactpersoon-section {
    display: none;
    border: 1.5px solid #2d3a4a; border-radius: 12px;
    padding: 1rem 1.1rem; margin-bottom: 1rem;
    background: #f9fafb;
  }
  .msf-contactpersoon-section.visible { display: block; }
  .msf-contactpersoon-section .msf-section-label { margin-top: 0; color: #2d3a4a; opacity: .8; }

  /* ── Checkbox rows (step 4) ── */
  .msf-check-row {
    display: flex; align-items: flex-start; gap: .75rem;
    margin-bottom: .85rem; padding: .85rem 1.1rem;
    border: 1.5px solid #d8d8d8; border-radius: 14px;
    background: #fff; transition: border-color .2s;
  }
  .msf-check-row:has(input:checked) { border-color: #2d3a4a; background: #f4f6f8; }
  .msf-check-row input[type="checkbox"] { accent-color: #2d3a4a; width: 17px; height: 17px; flex-shrink: 0; margin-top: 2px; cursor: pointer; }
  .msf-check-row label { font-size: .86rem; line-height: 1.55; cursor: pointer; color: #444; }

  /* ── Nav buttons ── */
  .msf-nav { display: flex; justify-content: space-between; align-items: center; margin-top: 1.75rem; }
  .msf-btn {
    padding: .65rem 2rem; border-radius: 50px;
    font-size: .85rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase;
    cursor: pointer; font-family: inherit; border: 2px solid transparent;
    transition: all .2s;
  }
  .msf-btn-primary { background: #fff; color: #2d3a4a; border-color: #2d3a4a; margin-left: auto; }
  .msf-btn-primary:hover {
    background: #2d3a4a !important; color: #fff !important; border-color: #2d3a4a !important;
  }
  .msf-btn-secondary { background: transparent; color: #aaa; border-color: #ddd; }
  .msf-btn-secondary:hover {
    background: transparent !important; border-color: #aaa !important; color: #555 !important;
  }
  .msf-btn:disabled { opacity: .5; cursor: not-allowed; }

  .msf-step-error { color: #d32f2f; font-size: .83rem; margin-top: .75rem; display: none; }

  /* ── Success ── */
  .msf-success { display: none; text-align: center; padding: 3rem 1rem; }
  .msf-success.visible { display: block; }
  .msf-success-icon { font-size: 2.5rem; margin-bottom: 1rem; }
  .msf-success h2 { font-size: 1.3rem; font-weight: 700; margin-bottom: .5rem; color: #1a1a1a; }
  .msf-success p { color: #777; font-size: .92rem; }
  .msf-success-again {
    margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid #eef0f2;
    display: flex; flex-direction: column; align-items: center; gap: 1rem;
  }
  .msf-keepbank {
    display: flex; align-items: center; gap: .5rem;
    font-size: .85rem; color: #555; cursor: pointer;
  }
  .msf-keepbank input { accent-color: #2d3a4a; width: 16px; height: 16px; cursor: pointer; }

  /* ── Mode toggle (single vs meerdere kinderen) ── */
  .msf-mode-toggle {
    display: flex; gap: .35rem;
    background: #f4f6f8; padding: .3rem;
    border-radius: 50px; margin-bottom: .5rem;
  }
  .msf-mode-btn {
    flex: 1; padding: .6rem 1rem;
    border: none; background: transparent; border-radius: 50px;
    font-family: inherit; font-size: .84rem; font-weight: 600; color: #888;
    cursor: pointer; transition: background .2s, color .2s;
  }
  .msf-mode-btn:hover { background: #e9edf1 !important; color: #2d3a4a !important; }
  .msf-mode-btn:disabled,
  .msf-mode-btn:disabled:hover {
    background: transparent !important; color: #bbb !important; cursor: not-allowed;
  }
  .msf-mode-btn.active,
  .msf-mode-btn.active:hover {
    background: #2d3a4a !important; color: #fff !important;
  }

  /* ── Child cards (bulk) ── */
  .msf-child-card {
    border: 1.5px solid #d8d8d8; border-radius: 14px;
    padding: 1rem 1.1rem; margin-bottom: 1rem; background: #fff;
  }
  .msf-child-card-head {
    display: flex; align-items: center; justify-content: space-between;
    margin-bottom: .85rem;
  }
  .msf-child-card-head strong { font-size: .95rem; color: #1a1a1a; }
  .msf-child-remove {
    background: none; border: none; color: #d32f2f;
    font-size: .78rem; font-family: inherit; cursor: pointer;
    padding: .2rem .35rem; display: inline-flex; align-items: center; gap: .25rem;
  }
  .msf-child-remove:hover { text-decoration: underline; }
  .msf-add-child {
    width: 100%; padding: .8rem;
    border: 1.5px dashed #2d3a4a; background: #f4f6f8; color: #2d3a4a;
    border-radius: 12px; font-family: inherit; font-weight: 600; font-size: .85rem;
    cursor: pointer; transition: background .2s; margin-bottom: .5rem;
  }
  .msf-add-child:hover { background: #e9edf1; }

  @media (max-width: 560px) {
    .msf-row.col-2 { grid-template-columns: 1fr; }
    .msf-step-label { display: none; }
    .msf-btn { padding: .6rem 1.25rem; font-size: .8rem; }
  }
</style>
ARRAHMA_FORM_CSS;
}

function arrahma_form_html(): string {
    return <<<'ARRAHMA_FORM_HTML'
<div class="msf-wrapper">

  <!-- Zichtbaar tot bekend is of de inschrijvingen open staan -->
  <div id="formLoading" style="text-align:center;padding:3rem 1rem;color:#999;font-size:.9rem">
    Formulier laden…
  </div>

  <!-- Getoond wanneer de inschrijvingen gesloten zijn -->
  <div id="formClosed" style="display:none;text-align:center;padding:3rem 1.5rem">
    <div style="font-size:2.5rem;margin-bottom:1rem">🔒</div>
    <h2 style="font-size:1.3rem;font-weight:700;margin-bottom:.75rem;color:#1a1a1a">Inschrijvingen gesloten</h2>
    <!-- Standaardtekst staat in de HTML zodat deze <p> nooit leeg is: sommige thema's verbergen
         lege paragrafen (p:empty { display:none }). JS overschrijft dit met de tekst uit Instellingen. -->
    <p id="formClosedMessage" style="display:block;color:#777;font-size:.95rem;line-height:1.7;max-width:520px;margin:0 auto">De inschrijvingen zijn op dit moment gesloten. Houd onze website en WhatsApp-groepen in de gaten voor het moment waarop de inschrijvingen weer opengaan.</p>
    <div style="border-left:3px solid #2d3a4a;padding:14px 18px;background:#f4f6f8;border-radius:0 6px 6px 0;margin:2rem auto 0;max-width:520px;text-align:left">
      <p style="display:block;margin:0;font-size:.85rem;color:#555;line-height:1.6">
        Vragen? Neem contact op via
        <a href="mailto:lessen@vereniging-arrahma.nl" style="color:#2d3a4a;font-weight:600;text-decoration:none">lessen@vereniging-arrahma.nl</a>.
      </p>
    </div>
  </div>

  <!-- ══════════════ INSCHRIJFFORMULIER ══════════════ -->
  <div id="signupUI" style="display:none">

  <!-- Progress -->
  <div class="msf-progress" id="msfProgress">
    <div class="msf-step-indicator active" data-step="1">
      <div class="msf-bubble">1</div>
      <div class="msf-step-label">Voor wie</div>
    </div>
    <div class="msf-step-indicator" data-step="2">
      <div class="msf-bubble">2</div>
      <div class="msf-step-label">Niveau</div>
    </div>
    <div class="msf-step-indicator" data-step="3">
      <div class="msf-bubble">3</div>
      <div class="msf-step-label">Lesdagen</div>
    </div>
    <div class="msf-step-indicator" data-step="4">
      <div class="msf-bubble">4</div>
      <div class="msf-step-label">Gegevens</div>
    </div>
    <div class="msf-step-indicator" data-step="5">
      <div class="msf-bubble">5</div>
      <div class="msf-step-label">Akkoord</div>
    </div>
  </div>

  <!-- Progress (bulk / meerdere kinderen) -->
  <div class="msf-progress" id="msfProgressBulk" style="display:none">
    <div class="msf-step-indicator active" data-step="1">
      <div class="msf-bubble">1</div>
      <div class="msf-step-label">Start</div>
    </div>
    <div class="msf-step-indicator" data-step="2">
      <div class="msf-bubble">2</div>
      <div class="msf-step-label">Kinderen</div>
    </div>
    <div class="msf-step-indicator" data-step="3">
      <div class="msf-bubble">3</div>
      <div class="msf-step-label">Contact</div>
    </div>
    <div class="msf-step-indicator" data-step="4">
      <div class="msf-bubble">4</div>
      <div class="msf-step-label">Akkoord</div>
    </div>
  </div>

  <!-- ══════════════ STAP 1 ══════════════ -->
  <div class="msf-step-panel active" id="step1">
    <p class="msf-step-title">Inschrijven</p>
    <p class="msf-step-sub">Schrijf één persoon in, of meerdere kinderen tegelijk.</p>

    <div class="msf-mode-toggle">
      <button type="button" class="msf-mode-btn active" data-mode="single" onclick="setMode('single')">Eén inschrijving</button>
      <button type="button" class="msf-mode-btn" data-mode="bulk" onclick="setMode('bulk')">Meerdere kinderen</button>
    </div>

    <!-- Bulk toelichting -->
    <div class="msf-info-box" id="bulkNote" style="display:none;margin-top:1.25rem">
      Je schrijft <strong>meerdere kinderen (<span data-kind-leeftijd>6 t/m 11 jaar</span>)</strong> in met één set contact- en betaalgegevens. In de volgende stap voeg je elk kind afzonderlijk toe.
    </div>

    <!-- Categorie (alleen bij één inschrijving) -->
    <div id="categoryGroup">
      <p class="msf-section-label" style="margin-top:1.5rem">Voor wie wil je je inschrijven?</p>

      <div class="msf-radio-group">

      <label class="msf-radio-card">
        <input type="radio" name="inschrijving_voor" value="kinderen">
        <div class="msf-radio-card-text">
          <strong>Kinderen</strong>
          <span data-kind-leeftijd>6 t/m 11 jaar</span>
        </div>
      </label>

      <label class="msf-radio-card">
        <input type="radio" name="inschrijving_voor" value="broeders_jongeren">
        <div class="msf-radio-card-text">
          <strong>Broeders — jongeren</strong>
          <span>12 t/m 16 jaar</span>
        </div>
      </label>

      <label class="msf-radio-card">
        <input type="radio" name="inschrijving_voor" value="broeders_volwassenen">
        <div class="msf-radio-card-text">
          <strong>Broeders — volwassenen</strong>
          <span>vanaf 17 jaar</span>
        </div>
      </label>

      <label class="msf-radio-card">
        <input type="radio" name="inschrijving_voor" value="zusters_jongeren">
        <div class="msf-radio-card-text">
          <strong>Zusters — jongeren</strong>
          <span>12 t/m 16 jaar</span>
        </div>
      </label>

      <label class="msf-radio-card">
        <input type="radio" name="inschrijving_voor" value="zusters_volwassenen">
        <div class="msf-radio-card-text">
          <strong>Zusters — volwassenen</strong>
          <span>vanaf 17 jaar</span>
        </div>
      </label>

      </div>
      <!-- Eigen lessen komen hier bij, uit de instellingen van de plugin. -->
      </div>
    <p class="msf-step-error" id="error-stap1">Maak een keuze om verder te gaan.</p>

    <div class="msf-nav">
      <button class="msf-btn msf-btn-primary" onclick="step1Next()">Volgende →</button>
    </div>
  </div>

  <!-- ══════════════ STAP 2 ══════════════ -->
  <div class="msf-step-panel" id="step4">
    <p class="msf-step-title">Gegevens</p>
    <p class="msf-step-sub">Vul de gegevens in van de persoon die zich inschrijft.</p>

    <!-- Gegevens ingeschrevene -->
    <div class="msf-section-label">Gegevens ingeschrevene</div>

    <div class="msf-row col-2">
      <div class="msf-field">
        <label for="voornaam">Voornaam <span style="color:#d32f2f">*</span></label>
        <input type="text" id="voornaam" name="voornaam" placeholder="Voornaam">
        <span class="msf-field-error" id="err-voornaam">Vul een voornaam in.</span>
      </div>
      <div class="msf-field">
        <label for="achternaam">Achternaam <span style="color:#d32f2f">*</span></label>
        <input type="text" id="achternaam" name="achternaam" placeholder="Achternaam">
        <span class="msf-field-error" id="err-achternaam">Vul een achternaam in.</span>
      </div>
    </div>

    <div class="msf-row col-2">
      <div class="msf-field">
        <label for="geboortedatum">Geboortedatum <span style="color:#d32f2f">*</span></label>
        <input type="text" id="geboortedatum" name="geboortedatum" placeholder="dd-mm-jjjj" inputmode="numeric" maxlength="10" oninput="maskDateInput(this)">
        <span class="msf-field-error" id="err-geboortedatum">Vul een geboortedatum in.</span>
      </div>
      <div class="msf-field" id="field-telefoon-ingeschrevene">
        <label for="telefoon">Telefoonnummer (WhatsApp) <span style="color:#d32f2f">*</span></label>
        <input type="tel" id="telefoon" name="telefoon" placeholder="06 12345678">
        <span class="msf-field-error" id="err-telefoon">Vul een telefoonnummer in.</span>
      </div>
    </div>

    <div class="msf-row col-1">
      <div class="msf-field">
        <label for="email">E-mailadres <span style="color:#d32f2f">*</span></label>
        <input type="email" id="email" name="email" placeholder="naam@voorbeeld.nl">
        <span class="msf-field-error" id="err-email">Vul een geldig e-mailadres in.</span>
      </div>
    </div>

    <!-- Contact person toggle -->
    <div class="msf-toggle-row" id="cpToggleRow" onclick="toggleContactpersoon()">
      <input type="checkbox" id="cp_anders" name="cp_anders" onclick="event.stopPropagation(); toggleContactpersoon()">
      <label for="cp_anders" onclick="event.preventDefault()">
        <strong>De contactpersoon is iemand anders</strong>
        Vink aan als de ingeschrevene een kind of derde is en jij als ouder, verzorger of begeleider het aanspreekpunt bent. Je kunt dan jouw eigen naam en nummer invullen als contactpersoon.
      </label>
    </div>

    <!-- Contact person fields (hidden by default) -->
    <div class="msf-contactpersoon-section" id="cpSection">
      <div class="msf-section-label">Gegevens contactpersoon</div>
      <div class="msf-row col-2">
        <div class="msf-field">
          <label for="cp_voornaam">Voornaam contactpersoon <span style="color:#d32f2f">*</span></label>
          <input type="text" id="cp_voornaam" name="cp_voornaam" placeholder="Voornaam">
          <span class="msf-field-error" id="err-cp_voornaam">Vul een voornaam in.</span>
        </div>
        <div class="msf-field">
          <label for="cp_achternaam">Achternaam contactpersoon <span style="color:#d32f2f">*</span></label>
          <input type="text" id="cp_achternaam" name="cp_achternaam" placeholder="Achternaam">
          <span class="msf-field-error" id="err-cp_achternaam">Vul een achternaam in.</span>
        </div>
      </div>
      <div class="msf-row col-1">
        <div class="msf-field">
          <label for="cp_telefoon">Telefoonnummer contactpersoon (WhatsApp) <span style="color:#d32f2f">*</span></label>
          <input type="tel" id="cp_telefoon" name="cp_telefoon" placeholder="06 12345678">
          <span class="msf-field-error" id="err-cp_telefoon">Vul een telefoonnummer in.</span>
        </div>
      </div>
    </div>

    <!-- Address -->
    <div class="msf-section-label" id="adresLabel">Adresgegevens</div>

    <div class="msf-row col-1">
      <div class="msf-field">
        <label for="adres">Adres <span style="color:#d32f2f">*</span></label>
        <input type="text" id="adres" name="adres" placeholder="Straat en huisnummer">
        <span class="msf-field-error" id="err-adres">Vul een adres in.</span>
      </div>
    </div>

    <div class="msf-row col-2">
      <div class="msf-field">
        <label for="postcode">Postcode <span style="color:#d32f2f">*</span></label>
        <input type="text" id="postcode" name="postcode" placeholder="1234 AB">
        <span class="msf-field-error" id="err-postcode">Vul een postcode in.</span>
      </div>
      <div class="msf-field">
        <label for="woonplaats">Woonplaats <span style="color:#d32f2f">*</span></label>
        <input type="text" id="woonplaats" name="woonplaats" placeholder="Woonplaats">
        <span class="msf-field-error" id="err-woonplaats">Vul een woonplaats in.</span>
      </div>
    </div>

    <div class="msf-nav">
      <button class="msf-btn msf-btn-secondary" onclick="gegevensBack()">← Terug</button>
      <button class="msf-btn msf-btn-primary" onclick="goToStep(volgendeStap(4))">Volgende →</button>
    </div>
  </div>

  <!-- ══════════════ STAP 3 ══════════════ -->
  <div class="msf-step-panel" id="step2">
    <p class="msf-step-title" id="step3Title">Indicatie niveau</p>
    <p class="msf-step-sub" id="step3Sub">Geef een indicatie van het huidige niveau.</p>

    <!-- Lesgroepen voor jongeren & volwassenen: niveau + vaste lesdag/lestijd in één keuze.
         Wordt door JS gevuld op basis van de gekozen doelgroep. -->
    <div id="niveauGroepen" style="display:none"></div>

    <!-- Niveaukeuze voor de categorie Kinderen (ongewijzigd) -->
    <div id="niveauKinderen">

    <div class="msf-info-box">
      <strong>Let op:</strong> Dit is alleen een indicatie. Na inschrijving zal de vereniging ook een eigen toetsing van het niveau uitvoeren om in de juiste groep in te delen.
    </div>

    <!-- Gevuld door renderKinderenNiveaus() uit CFG.niveausKinderen, zodat de lijst dezelfde
         bron heeft als de rest van de plugin. -->
    <div class="msf-radio-group" id="niveauKinderenLijst"></div>
    </div><!-- /#niveauKinderen -->

    <p class="msf-step-error" id="error-stap3">Kies een niveau om verder te gaan.</p>

    <div class="msf-nav">
      <button class="msf-btn msf-btn-secondary" onclick="goToStep(1)">← Terug</button>
      <button class="msf-btn msf-btn-primary" onclick="niveauNext()">Volgende →</button>
    </div>
  </div>

  <!-- ══════════════ STAP 4 ══════════════ -->
  <div class="msf-step-panel" id="step3">
    <p class="msf-step-title">Lesdagen</p>
    <p class="msf-step-sub">Kies je voorkeur voor de lesdagen.</p>

    <div class="msf-info-box">
      De lessen vinden plaats op <strong>twee vaste lesdagen per week</strong>. Je volgt beide dagen van het gekozen rooster. Dit is een <strong>voorkeur</strong> — de vereniging deelt je definitief in op basis van beschikbaarheid.
    </div>

    <!-- Gevuld door renderKinderenBlokken() uit CFG.kinderenBlokken: het bestuur beheert de
         lesblokken in wp-admin, dus ze mogen hier niet vast in de opmaak staan. -->
    <div class="msf-radio-group" id="kinderenBlokkenLijst"></div>
    <p class="msf-step-error" id="error-stap4">Kies een voorkeur voor de lesdagen om verder te gaan.</p>

    <div class="msf-nav">
      <button class="msf-btn msf-btn-secondary" onclick="goToStep(vorigeStap(3))">← Terug</button>
      <button class="msf-btn msf-btn-primary" onclick="goToStep(volgendeStap(3))">Volgende →</button>
    </div>
  </div>

  <!-- ══════════════ STAP 5 ══════════════ -->
  <div class="msf-step-panel" id="step5">
    <p class="msf-step-title">Akkoord & bevestiging</p>
    <p class="msf-step-sub">Vul je bankgegevens in en geef akkoord op de voorwaarden.</p>

    <!-- Bedragen zijn categorie-afhankelijk (kinderen vs. jongeren & volwassenen) -->
    <div class="msf-info-box" id="prijsBlok">
      <p id="prijs-regel-maandelijks" style="margin:0">
        De kosten voor de lessen zijn <strong>€ <span id="les-prijs-maand"></span> per maand</strong>, via automatische incasso (niet tijdens de zomervakantie).
      </p>
      <p id="prijs-regel-jaarlijks" style="margin:0;display:none">
        De kosten voor de lessen zijn <strong>€ <span id="les-prijs-jaar"></span> per schooljaar</strong>, in één keer geïncasseerd aan het begin van het schooljaar.
      </p>
    </div>

    <div class="msf-toggle-row" id="volgendKindRow" onclick="toggleVolgendKind()">
      <input type="checkbox" id="volgend_kind" onclick="event.stopPropagation(); toggleVolgendKind()">
      <label for="volgend_kind" onclick="event.preventDefault()">
        <strong>Dit is niet het eerste kind dat ik dit schooljaar inschrijf</strong>
        Vink aan als je al een ander kind uit hetzelfde gezin bij Vereniging Arrahma hebt ingeschreven. Voor ieder volgend kind geldt een gezinskorting.
      </label>
    </div>

    <div id="betaalBlok">
    <div class="msf-section-label">Betaalwijze</div>
    <div class="msf-radio-group">
      <label class="msf-radio-card" id="betaalwijzeJaarKaart0">
        <input type="radio" name="betaalwijze" value="maandelijks" onchange="updateSinglePrice()">
        <div class="msf-radio-card-text">
          <strong>Maandelijks</strong>
          <span>Automatische incasso per maand</span>
        </div>
      </label>
      <label class="msf-radio-card" id="betaalwijzeJaarKaart">
        <input type="radio" name="betaalwijze" value="jaarlijks" onchange="updateSinglePrice()">
        <div class="msf-radio-card-text">
          <strong>Jaarlijks</strong>
          <span>Eén automatische incasso aan het begin van het schooljaar</span>
        </div>
      </label>
    </div>
    <p class="msf-step-error" id="error-betaalwijze-single">Kies een betaalwijze om verder te gaan.</p>

    <div class="msf-section-label">Bankgegevens</div>

    <div class="msf-row col-2">
      <div class="msf-field">
        <label for="rekeningnummer">IBAN / Rekeningnummer <span style="color:#d32f2f">*</span></label>
        <input type="text" id="rekeningnummer" name="rekeningnummer" placeholder="NL00 BANK 0000 0000 00">
        <span class="msf-field-error" id="err-rekeningnummer">Vul een rekeningnummer in.</span>
      </div>
      <div class="msf-field">
        <label for="naam_rekeninghouder">Naam rekeninghouder <span style="color:#d32f2f">*</span></label>
        <input type="text" id="naam_rekeninghouder" name="naam_rekeninghouder" placeholder="Volledige naam">
        <span class="msf-field-error" id="err-naam_rekeninghouder">Vul de naam van de rekeninghouder in.</span>
      </div>
    </div>
    </div>

    <div class="msf-section-label">Toestemming</div>

    <div class="msf-check-row" id="akkoordBetalingRij">
      <input type="checkbox" id="akkoord_betaling" name="akkoord_betaling">
      <label for="akkoord_betaling">
        Ik geef toestemming aan Vereniging Arrahma om het aangegeven bedrag via <strong>automatische incasso</strong> af te schrijven, conform de gekozen betaalwijze.
      </label>
    </div>

    <div class="msf-check-row">
      <input type="checkbox" id="akkoord_gegevens" name="akkoord_gegevens">
      <label for="akkoord_gegevens">
        Ik geef toestemming aan Vereniging Arrahma om mijn <strong>persoonsgegevens op te slaan en te verwerken</strong> voor administratieve doeleinden.
      </label>
    </div>

    <div class="msf-check-row">
      <input type="checkbox" id="akkoord_voorwaarden" name="akkoord_voorwaarden">
      <label for="akkoord_voorwaarden">
        Ik ga akkoord met de inhoud van het <a href="#" id="reglementLinkSingle" target="_blank" rel="noopener" style="color:#2d3a4a;font-weight:700;text-decoration:underline;">onderwijsreglement</a> van Vereniging Arrahma.
      </label>
    </div>

    <p class="msf-step-error" id="error-stap5">Vul alle verplichte velden in en geef akkoord op alle punten.</p>

    <div class="msf-nav">
      <button class="msf-btn msf-btn-secondary" onclick="goToStep(vorigeStap(5))">← Terug</button>
      <button class="msf-btn msf-btn-primary" id="submitBtn" onclick="submitForm()">Verstuur inschrijving</button>
    </div>
  </div>

  <!-- ══════════════ BULK STAP 2 — KINDEREN ══════════════ -->
  <div class="msf-step-panel" id="bstep2">
    <p class="msf-step-title">Kinderen</p>
    <p class="msf-step-sub">Voeg elk kind toe dat je wilt inschrijven.</p>

    <details class="msf-details" open>
      <summary>Uitleg over niveaus en lesdagen</summary>
      <div class="msf-details-body">
        <p style="margin:.2rem 0 0;">
          De lessen vinden plaats op <strong>twee vaste lesdagen per week</strong>; elk kind volgt beide dagen van het gekozen rooster. Het niveau is een <strong>indicatie</strong> — de vereniging toetst zelf en deelt definitief in op basis van beschikbaarheid.
        </p>

        <h4>Niveaus</h4>
        <table class="msf-ref-table">
          <tr><td>Instroomniveau</td><td>Letters herkennen, uitspraak en eerste schrijfoefeningen</td></tr>
          <tr><td>Basisniveau</td><td>Woorden lezen en schrijven, woordenschat opbouwen</td></tr>
          <tr><td>Gevorderd niveau</td><td>Teksten lezen, gesprekken, schrijven en basisgrammatica</td></tr>
        </table>

        <h4>Lesdagen &amp; tijden</h4>
        <table class="msf-ref-table">
          <tr><td>Zaterdag &amp; zondag</td><td>Blok 1: 09:00–11:00 &nbsp;·&nbsp; Blok 2: 11:15–13:15 &nbsp;·&nbsp; Blok 3: 13:30–15:30</td></tr>
          <tr><td>Maandag &amp; woensdag</td><td>15:30–17:30</td></tr>
          <tr><td>Dinsdag &amp; donderdag</td><td>15:30–17:30</td></tr>
        </table>
      </div>
    </details>

    <div id="childrenList"></div>

    <button type="button" class="msf-add-child" onclick="addChild()">+ Nog een kind toevoegen</button>
    <p class="msf-step-error" id="error-bulk-kinderen">Vul voor elk kind alle velden correct in (leeftijd <span data-kind-leeftijd>6 t/m 11 jaar</span>).</p>

    <div class="msf-nav">
      <button class="msf-btn msf-btn-secondary" onclick="goBulk(1)">← Terug</button>
      <button class="msf-btn msf-btn-primary" onclick="goBulk(3)">Volgende →</button>
    </div>
  </div>

  <!-- ══════════════ BULK STAP 3 — CONTACT & ADRES ══════════════ -->
  <div class="msf-step-panel" id="bstep3">
    <p class="msf-step-title">Contactpersoon &amp; adres</p>
    <p class="msf-step-sub">Gegevens van de ouder/verzorger. Deze gelden voor alle kinderen.</p>

    <div class="msf-section-label">Contactpersoon (ouder/verzorger)</div>
    <div class="msf-row col-2">
      <div class="msf-field">
        <label for="b_cp_voornaam">Voornaam <span style="color:#d32f2f">*</span></label>
        <input type="text" id="b_cp_voornaam" placeholder="Voornaam">
        <span class="msf-field-error" id="err-b_cp_voornaam">Vul een voornaam in.</span>
      </div>
      <div class="msf-field">
        <label for="b_cp_achternaam">Achternaam <span style="color:#d32f2f">*</span></label>
        <input type="text" id="b_cp_achternaam" placeholder="Achternaam">
        <span class="msf-field-error" id="err-b_cp_achternaam">Vul een achternaam in.</span>
      </div>
    </div>
    <div class="msf-row col-2">
      <div class="msf-field">
        <label for="b_cp_telefoon">Telefoonnummer (WhatsApp) <span style="color:#d32f2f">*</span></label>
        <input type="tel" id="b_cp_telefoon" placeholder="06 12345678">
        <span class="msf-field-error" id="err-b_cp_telefoon">Vul een telefoonnummer in.</span>
      </div>
      <div class="msf-field">
        <label for="b_cp_email">E-mailadres <span style="color:#d32f2f">*</span></label>
        <input type="email" id="b_cp_email" placeholder="naam@voorbeeld.nl">
        <span class="msf-field-error" id="err-b_cp_email">Vul een geldig e-mailadres in.</span>
      </div>
    </div>

    <div class="msf-section-label">Adresgegevens</div>
    <div class="msf-row col-1">
      <div class="msf-field">
        <label for="b_adres">Adres <span style="color:#d32f2f">*</span></label>
        <input type="text" id="b_adres" placeholder="Straat en huisnummer">
        <span class="msf-field-error" id="err-b_adres">Vul een adres in.</span>
      </div>
    </div>
    <div class="msf-row col-2">
      <div class="msf-field">
        <label for="b_postcode">Postcode <span style="color:#d32f2f">*</span></label>
        <input type="text" id="b_postcode" placeholder="1234 AB">
        <span class="msf-field-error" id="err-b_postcode">Vul een postcode in.</span>
      </div>
      <div class="msf-field">
        <label for="b_woonplaats">Woonplaats <span style="color:#d32f2f">*</span></label>
        <input type="text" id="b_woonplaats" placeholder="Woonplaats">
        <span class="msf-field-error" id="err-b_woonplaats">Vul een woonplaats in.</span>
      </div>
    </div>

    <div class="msf-nav">
      <button class="msf-btn msf-btn-secondary" onclick="goBulk(2)">← Terug</button>
      <button class="msf-btn msf-btn-primary" onclick="goBulk(4)">Volgende →</button>
    </div>
  </div>

  <!-- ══════════════ BULK STAP 4 — AKKOORD ══════════════ -->
  <div class="msf-step-panel" id="bstep4">
    <p class="msf-step-title">Akkoord & bevestiging</p>
    <p class="msf-step-sub">Vul je bankgegevens in en geef akkoord op de voorwaarden.</p>

    <div class="msf-info-box">
      <p style="margin:0 0 6px">
        Eerste kind: <strong>€ <span id="bulk-prijs-eerste"></span></strong>. Ieder volgend kind: <strong>€ <span id="bulk-prijs-volgend"></span></strong>.
      </p>
      <p id="bulk-prijs-regel-maandelijks" style="margin:0">
        Voor <strong><span id="bulk-aantal"></span></strong> is dit samen <strong>€ <span id="bulk-prijs-totaal-maand"></span> per maand</strong>, via automatische incasso (niet tijdens de zomervakantie).
      </p>
      <p id="bulk-prijs-regel-jaarlijks" style="margin:0;display:none">
        Voor <strong><span id="bulk-aantal-jaar"></span></strong> is dit samen <strong>€ <span id="bulk-prijs-totaal-jaar"></span> per schooljaar</strong>, in één keer geïncasseerd aan het begin van het schooljaar.
      </p>
    </div>

    <div class="msf-section-label">Betaalwijze</div>
    <div class="msf-radio-group">
      <label class="msf-radio-card">
        <input type="radio" name="b_betaalwijze" value="maandelijks" onchange="updateBulkPrice()">
        <div class="msf-radio-card-text">
          <strong>Maandelijks</strong>
          <span>Automatische incasso per maand</span>
        </div>
      </label>
      <label class="msf-radio-card">
        <input type="radio" name="b_betaalwijze" value="jaarlijks" onchange="updateBulkPrice()">
        <div class="msf-radio-card-text">
          <strong>Jaarlijks</strong>
          <span>Eén automatische incasso aan het begin van het schooljaar</span>
        </div>
      </label>
    </div>
    <p class="msf-step-error" id="error-betaalwijze-bulk">Kies een betaalwijze om verder te gaan.</p>

    <div class="msf-section-label">Bankgegevens</div>
    <div class="msf-row col-2">
      <div class="msf-field">
        <label for="b_rekeningnummer">IBAN / Rekeningnummer <span style="color:#d32f2f">*</span></label>
        <input type="text" id="b_rekeningnummer" placeholder="NL00 BANK 0000 0000 00">
        <span class="msf-field-error" id="err-b_rekeningnummer">Vul een rekeningnummer in.</span>
      </div>
      <div class="msf-field">
        <label for="b_naam_rekeninghouder">Naam rekeninghouder <span style="color:#d32f2f">*</span></label>
        <input type="text" id="b_naam_rekeninghouder" placeholder="Volledige naam">
        <span class="msf-field-error" id="err-b_naam_rekeninghouder">Vul de naam van de rekeninghouder in.</span>
      </div>
    </div>

    <div class="msf-section-label">Toestemming</div>
    <div class="msf-check-row">
      <input type="checkbox" id="b_akkoord_betaling">
      <label for="b_akkoord_betaling">
        Ik geef toestemming aan Vereniging Arrahma om het aangegeven bedrag via <strong>automatische incasso</strong> af te schrijven, conform de gekozen betaalwijze.
      </label>
    </div>
    <div class="msf-check-row">
      <input type="checkbox" id="b_akkoord_gegevens">
      <label for="b_akkoord_gegevens">
        Ik geef toestemming aan Vereniging Arrahma om de <strong>persoonsgegevens op te slaan en te verwerken</strong> voor administratieve doeleinden.
      </label>
    </div>
    <div class="msf-check-row">
      <input type="checkbox" id="b_akkoord_voorwaarden">
      <label for="b_akkoord_voorwaarden">
        Ik ga akkoord met de inhoud van het <a href="#" id="reglementLinkBulk" target="_blank" rel="noopener" style="color:#2d3a4a;font-weight:700;text-decoration:underline;">onderwijsreglement</a> van Vereniging Arrahma.
      </label>
    </div>

    <p class="msf-step-error" id="error-bulk-akkoord">Vul alle verplichte velden in en geef akkoord op alle punten.</p>

    <div class="msf-nav">
      <button class="msf-btn msf-btn-secondary" onclick="goBulk(3)">← Terug</button>
      <button class="msf-btn msf-btn-primary" id="submitBtnBulk" onclick="submitBulk()">Verstuur inschrijving</button>
    </div>
  </div>

  <!-- ══════════════ SUCCESS ══════════════ -->
  <div class="msf-success" id="msfSuccess">
    <div class="msf-success-icon">✅</div>
    <h2>Bedankt voor je inschrijving!</h2>
    <p>We hebben je aanmelding ontvangen en nemen zo snel mogelijk contact met je op.</p>

    <div class="msf-success-again">
      <label class="msf-keepbank">
        <input type="checkbox" id="keepBank" checked>
        Bankgegevens onthouden voor de volgende inschrijving
      </label>
      <button type="button" class="msf-btn msf-btn-primary" onclick="startNewInschrijving()">Nog iemand inschrijven</button>
    </div>
  </div>

  </div><!-- /#signupUI -->

</div>
ARRAHMA_FORM_HTML;
}

function arrahma_form_js(): string {
    return <<<'ARRAHMA_FORM_JS'
<script>
  // Alles wat ook in PHP staat komt uit de plugin mee: lesgroepen, lesblokken, capaciteiten,
  // prijzen, reglementen en de adressen van de endpoints. Zo kan het formulier niet meer uit de
  // pas lopen met de plugin, en werkt het ook op een testsite.
  const CFG = window.ARRAHMA_FORM || {};

  const FORM_ENDPOINT           = CFG.endpoints.inschrijving;
  const ROOSTER_COUNTS_ENDPOINT = CFG.endpoints.roosterCounts;
  const FORM_MODE_ENDPOINT      = CFG.endpoints.formMode;

  const ROOSTER_CAP             = CFG.roosterCap;

  // Leeftijdsgrens kinderen, gemeten als de leeftijd die het kind dit kalenderjaar bereikt.
  // Staat "volgend jaar 6" aan, dan is de ondergrens 5 (dit jaar 5 = volgend jaar 6).
  const KIND_LEEFTIJD = Object.assign({ min: 6, max: 11, volgendJaar: false }, CFG.kinderLeeftijd || {});
  const KIND_LEEFTIJD_TEKST = KIND_LEEFTIJD.volgendJaar
    ? '6 t/m ' + KIND_LEEFTIJD.max + ' jaar (of 6 in ' + (new Date().getFullYear() + 1) + ')'
    : KIND_LEEFTIJD.min + ' t/m ' + KIND_LEEFTIJD.max + ' jaar';
  function kindLeeftijdOk(str) {
    const age = ageThisYear(str);
    return age >= KIND_LEEFTIJD.min && age <= KIND_LEEFTIJD.max;
  }
  document.querySelectorAll('[data-kind-leeftijd]').forEach(el => { el.textContent = KIND_LEEFTIJD_TEKST; });

  let currentStep      = 1;
  let selectedCategory = null;
  let selectedLes      = null;   // sleutel van een gekozen eigen les, anders null

  const EIGEN_LESSEN = CFG.eigenLessen || {};

  function eigenLes()      { return selectedLes ? EIGEN_LESSEN[selectedLes] : null; }
  function lesVraagt(veld) { const l = eigenLes(); return !l || l.velden.indexOf(veld) !== -1; }
  function lesIsGratis()   { const l = eigenLes(); return !!l && !(l.prijs > 0); }

  // Stappen: 1 Voor wie · 2 Niveau/lesmoment · 3 Lesdagen · 4 Gegevens · 5 Akkoord.
  // Welke stappen je krijgt, hangt af van je keuze: bij jongeren & volwassenen zit het lesmoment
  // al in de groepskeuze, en bij een eigen les zit álles al in de les zelf.
  const STAP_LABELS = { 1: 'Voor wie', 2: 'Niveau', 3: 'Lesdagen', 4: 'Gegevens', 5: 'Akkoord' };

  function stappenReeks() {
    if (eigenLes()) return [1, 4, 5];
    if (selectedCategory === 'kinderen') return [1, 2, 3, 4, 5];
    return [1, 2, 4, 5];
  }
  function volgendeStap(nu) { const r = stappenReeks(), i = r.indexOf(nu); return i >= 0 && i < r.length - 1 ? r[i + 1] : null; }
  function vorigeStap(nu)   { const r = stappenReeks(), i = r.indexOf(nu); return i > 0 ? r[i - 1] : null; }

  /** Tekent de voortgangsbolletjes voor de stappen die deze keuze oplevert. */
  function tekenVoortgang() {
    const balk = document.getElementById('msfProgress');
    if (!balk) return;
    const reeks = stappenReeks();
    balk.innerHTML = reeks.map((stap, i) => {
      const klasse = stap === currentStep ? ' active' : (reeks.indexOf(currentStep) > i ? ' completed' : '');
      return '<div class="msf-step-indicator' + klasse + '" data-step="' + stap + '">'
           + '<div class="msf-bubble">' + (i + 1) + '</div>'
           + '<div class="msf-step-label">' + STAP_LABELS[stap] + '</div></div>';
    }).join('');
  }
  let cpAnders         = false; // contactpersoon is anders dan ingeschrevene
  let lastBank         = null;  // onthouden bankgegevens voor een volgende inschrijving

  // ── Capaciteit lesdagen (rooster) — één keer opgehaald en gecached per sessie ──
  let roosterCounts        = null;
  let roosterCountsPromise = null;

  // ── Status en capaciteit per lesblok/lesgroep, ingesteld via Instellingen in de admin ──
  // status: 'open' | 'gesloten' (zichtbaar, niet kiesbaar) | 'verborgen'. Onbekend = 'open'.
  // caps:   aantal plaatsen per sleutel. Onbekend = de standaardwaarde hieronder.
  // Beide komen uit /form-mode, dat wordt opgehaald vóórdat het formulier zichtbaar wordt.
  let slotStatus = {};
  let slotCaps   = {};

  // ── Toegangslink ──
  // Lesgroepen met status 'op_uitnodiging' staan niet publiek op het formulier. Ze verschijnen
  // alleen met hun toegangscode in de URL: ?toegang=k7q2m9x4ra3d (meerdere met komma's ertussen).
  // De server zet de codes om naar lesmomenten (CFG.toegang); de codes zelf gaan bij het
  // verzenden mee terug, want de server laat zo'n groep alleen mét de juiste code toe.
  const TOEGANG_PARAM = CFG.toegangParam;

  const TOEGANG_RUW = (() => {
    try {
      return new URLSearchParams(window.location.search).get(TOEGANG_PARAM) || '';
    } catch (e) {
      return '';
    }
  })();

  const toegangsSlots = Array.isArray(CFG.toegang) ? CFG.toegang : [];

  /** Bestaat deze sleutel überhaupt? Voorkomt dat een verzonnen code als 'open' geldt. */
  function isBekendSlot(key) {
    return KINDEREN_ROOSTERS.includes(key)
        || Object.prototype.hasOwnProperty.call(GROEPEN, key)
        || Object.prototype.hasOwnProperty.call(CFG.eigenLessen || {}, key);
  }

  function categorieVanSlot(key) {
    if (KINDEREN_ROOSTERS.includes(key)) return 'kinderen';
    if (Object.prototype.hasOwnProperty.call(CFG.eigenLessen || {}, key)) return 'eigen:' + key;
    return (GROEPEN[key] || {}).categorie;
  }

  /** Lesmomenten die de toegangslink daadwerkelijk ontgrendelt. */
  function ontgrendeldeSlots() {
    return toegangsSlots.filter(key => isBekendSlot(key) && slotIsSelectable(key));
  }

  /**
   * Zit de bezoeker in toegangslink-modus? Dan gaat alles wat niet in de link staat op slot,
   * zodat meteen zichtbaar is dat deze link voor één specifieke groep bedoeld is.
   */
  function viaToegangslink() { return ontgrendeldeSlots().length > 0; }

  function slotIsToegestaan(key) {
    return !viaToegangslink() || ontgrendeldeSlots().includes(key);
  }

  function categorieIsToegestaan(categorie) {
    return !viaToegangslink() || ontgrendeldeSlots().some(k => categorieVanSlot(k) === categorie);
  }

  /** Effectieve status van een lesblok/lesgroep, met de toegangslink meegewogen. */
  function slotStatusVoor(key) {
    // Een sleutel die het rooster niet kent is verborgen, niet open: het bestuur kan een groep
    // verwijderen, en een oude link of een verouderd tabblad mag die dan niet alsnog aanbieden.
    if (!isBekendSlot(key)) return 'verborgen';
    const status = slotStatus[key] || (GROEPEN[key] || {}).standaardStatus || 'open';
    if (status === 'op_uitnodiging') {
      return toegangsSlots.includes(key) ? 'open' : 'verborgen';
    }
    return status;
  }

  function slotIsHidden(key)     { return slotStatusVoor(key) === 'verborgen'; }
  function slotIsSelectable(key) { return slotStatusVoor(key) === 'open'; }

  // ══════════════════════════════════════════════════════════
  //  LESGROEPEN, LESBLOKKEN EN NIVEAUS
  //  Alles hieronder komt uit het configblok dat arrahma_form_config() meestuurt; het rooster
  //  wordt beheerd in wp-admin, dus hier staat niets vast.
  // ══════════════════════════════════════════════════════════
  const GROEP_CAP         = CFG.groepCap;
  const KINDEREN_ROOSTERS = CFG.kinderenRoosters;
  const KINDEREN_BLOKKEN  = CFG.kinderenBlokken || {};
  const NIVEAUTOETS_EMAIL = 'communicatie@vereniging-arrahma.nl';

  function capForKey(key) {
    const ingesteld = slotCaps[key];
    if (ingesteld > 0) return ingesteld;
    return KINDEREN_ROOSTERS.includes(key) ? ROOSTER_CAP : GROEP_CAP;
  }

  // Titels en toelichtingen komen uit PHP (arrahma_niveau_labels + arrahma_niveau_omschrijvingen),
  // zodat een niveau maar op één plek beschreven staat.
  const NIVEAUS = CFG.niveaus || {};
  function niveauTitel(sleutel) { return (NIVEAUS[sleutel] || {}).titel || sleutel; }
  function niveauTekst(sleutel) { return (NIVEAUS[sleutel] || {}).tekst || ''; }

  // toets: true => geen directe inschrijving, eerst niveautoets aanvragen.
  const GROEPEN = CFG.groepen;

  function getSelectedGroepKey() {
    return document.querySelector('input[name="groep"]:checked')?.value || '';
  }

  /** Bouwt de lesgroep-kaarten voor de gekozen doelgroep (niveau + vaste lesdag/lestijd). */
  function renderGroepen() {
    const wrap = document.getElementById('niveauGroepen');
    // 'verborgen' groepen tonen we helemaal niet.
    const keys = Object.keys(GROEPEN)
      .filter(k => GROEPEN[k].categorie === selectedCategory)
      .filter(k => !slotIsHidden(k));

    if (!keys.length) {
      wrap.innerHTML = '<div class="msf-info-box">Voor deze doelgroep zijn op dit moment geen lesgroepen beschikbaar. '
        + 'Neem contact op via <a href="mailto:' + NIVEAUTOETS_EMAIL + '" style="color:#2d3a4a;font-weight:600">' + NIVEAUTOETS_EMAIL + '</a>.</div>';
      return;
    }

    let html = '<div class="msf-info-box">Kies het niveau dat bij je past. De lesdag en lestijd horen vast bij het gekozen niveau.</div>'
             + '<div class="msf-radio-group">';

    keys.forEach(key => {
      const g       = GROEPEN[key];
      const titel   = niveauTitel(g.niveau);
      const omschr  = niveauTekst(g.niveau);
      const moment  = g.dag + ' ' + g.tijd;
      const bezet   = roosterCounts ? (roosterCounts[key] ?? 0) : 0;
      const vol     = roosterCounts ? bezet >= capForKey(key) : false;

      if (g.toets) {
        // Niveau 5: lesmoment tonen, maar niet direct inschrijven — eerst niveautoets.
        html += '<div class="msf-radio-card" style="cursor:default;align-items:flex-start;flex-direction:column;gap:.5rem">'
              +   '<div class="msf-radio-card-text">'
              +     '<strong>' + titel + '</strong>'
              +     '<span><strong>' + moment + '</strong> — ' + omschr + '</span>'
              +   '</div>'
              +   '<a href="mailto:' + NIVEAUTOETS_EMAIL + '?subject=' + encodeURIComponent('Aanmelding niveautoets — ' + titel) + '" '
              +      'style="display:inline-block;background:#2d3a4a;color:#fff;text-decoration:none;font-size:.75rem;font-weight:700;'
              +      'letter-spacing:.05em;text-transform:uppercase;padding:.55rem 1.1rem;border-radius:50px">Niveautoets aanvragen</a>'
              + '</div>';
        return;
      }

      if (!slotIsSelectable(key)) {
        // Inschrijving voor deze groep is gesloten: wel tonen (met dag en tijd), niet kiesbaar.
        html += '<div class="msf-radio-card" style="cursor:default;opacity:.55">'
              +   '<div class="msf-radio-card-text">'
              +     '<strong>' + titel + ' <span class="vol-badge">Gesloten</span></strong>'
              +     '<span><strong>' + moment + '</strong> — ' + omschr + '</span>'
              +   '</div>'
              + '</div>';
        return;
      }

      if (!slotIsToegestaan(key)) {
        // Deze groep zit niet in de toegangslink: tonen, maar op slot.
        html += '<div class="msf-radio-card" style="cursor:default;opacity:.55">'
              +   '<div class="msf-radio-card-text">'
              +     '<strong>' + titel + ' <span class="lock-badge">Vergrendeld</span></strong>'
              +     '<span><strong>' + moment + '</strong> — ' + omschr + '</span>'
              +   '</div>'
              + '</div>';
        return;
      }

      html += '<label class="msf-radio-card">'
            +   '<input type="radio" name="groep" value="' + key + '"' + (vol ? ' disabled' : '') + '>'
            +   '<div class="msf-radio-card-text">'
            +     '<strong>' + titel + (vol ? ' <span class="vol-badge">Vol</span>' : '') + '</strong>'
            +     '<span><strong>' + moment + '</strong> — ' + omschr + '</span>'
            +   '</div>'
            + '</label>';
    });

    wrap.innerHTML = html + '</div>';

    wrap.querySelectorAll('input[name="groep"]').forEach(radio => {
      radio.addEventListener('change', function () {
        wrap.querySelectorAll('.msf-radio-card').forEach(c => c.classList.remove('selected'));
        this.closest('.msf-radio-card').classList.add('selected');
        document.getElementById('error-stap3').style.display = 'none';
      });
    });
  }

  /** Omschrijving van een lesblok, bijv. "Blok 1 — 09:00 – 11:00" of alleen de tijd. */
  function blokOmschrijving(blok) {
    const tijd = (blok.tijd || '').replace('–', ' – ');
    return blok.blok ? blok.blok.charAt(0).toUpperCase() + blok.blok.slice(1) + ' — ' + tijd : tijd;
  }

  /** Tekent de lesdagen-kaarten van stap 4 uit het rooster dat het bestuur beheert. */
  function renderKinderenBlokken() {
    const wrap = document.getElementById('kinderenBlokkenLijst');
    if (!wrap) return;

    let html = '';
    Object.keys(KINDEREN_BLOKKEN).forEach(key => {
      const blok = KINDEREN_BLOKKEN[key];
      html += '<label class="msf-radio-card">'
            +   '<input type="radio" name="rooster" value="' + key + '">'
            +   '<div class="msf-radio-card-text">'
            +     '<strong>' + blok.dag + '</strong>'
            +     '<span>' + blokOmschrijving(blok) + '</span>'
            +   '</div>'
            + '</label>';
    });
    wrap.innerHTML = html;
  }

  /** Tekent de niveaukaarten van stap 3 voor de kinderen. */
  function renderKinderenNiveaus() {
    const wrap = document.getElementById('niveauKinderenLijst');
    if (!wrap) return;

    const niveaus = CFG.niveausKinderen || {};
    if (!Object.keys(niveaus).length) {
      wrap.innerHTML = '<div class="msf-info-box">Op dit moment kun je je niet inschrijven op een niveau voor kinderen.</div>';
      return;
    }
    let html = '';
    Object.keys(niveaus).forEach(key => {
      html += '<label class="msf-radio-card">'
            +   '<input type="radio" name="niveau" value="' + key + '">'
            +   '<div class="msf-radio-card-text">'
            +     '<strong>' + niveaus[key].titel + '</strong>'
            +     '<span>' + niveaus[key].tekst + '</span>'
            +   '</div>'
            + '</label>';
    });
    wrap.innerHTML = html;
  }

  /** <option>-regels met de lesblokken, voor de gezinsinschrijving. */
  function blokOpties() {
    return Object.keys(KINDEREN_BLOKKEN).map(key => {
      const blok = KINDEREN_BLOKKEN[key];
      return '<option value="' + key + '">' + blok.dag + ' — ' + (blok.tijd || '') + '</option>';
    }).join('');
  }

  /** <option>-regels met de kinderniveaus, voor de gezinsinschrijving. */
  function niveauOpties() {
    const niveaus = CFG.niveausKinderen || {};
    return Object.keys(niveaus).map(key =>
      '<option value="' + key + '">' + niveaus[key].titel + '</option>'
    ).join('');
  }

  // ── Prijzen (beheerd in de plugin, zie ARRAHMA_PRIJS_*) ──
  const PRIJS_EERSTE_KIND  = CFG.prijzen.eersteKind;
  const PRIJS_VOLGEND_KIND = CFG.prijzen.volgendKind;
  const PRIJS_JONGEREN_VOLWASSENEN      = CFG.prijzen.jongerenVolwassenen;
  const PRIJS_JAAR_JONGEREN_VOLWASSENEN = CFG.prijzen.jaarJongerenVolwassenen;
  const REGLEMENT_URL_KINDEREN             = CFG.reglement.kinderen;
  const REGLEMENT_URL_JONGEREN_VOLWASSENEN = CFG.reglement.jongerenVolwassenen;

  function reglementUrlVoor(categorie) {
    const les = eigenLes();
    if (les) return les.reglement || REGLEMENT_URL_JONGEREN_VOLWASSENEN;
    return categorie === 'kinderen' ? REGLEMENT_URL_KINDEREN : REGLEMENT_URL_JONGEREN_VOLWASSENEN;
  }

  // Bulkmodus is uitsluitend voor kinderen, dus die link staat vast.
  (function () {
    const bulkLink = document.getElementById('reglementLinkBulk');
    if (bulkLink) bulkLink.href = REGLEMENT_URL_KINDEREN;
  })();

  // ── Bulk (meerdere kinderen) state ──
  const BULK_PANELS    = ['step1', 'bstep2', 'bstep3', 'bstep4'];
  let   formMode       = 'single';           // 'single' | 'bulk'
  let   bulkStep       = 1;                   // 1..4, index into BULK_PANELS
  let   childSeq       = 0;                   // ever-increasing child counter

  // ── Prijs voor stap 5 (single mode): afhankelijk van 'volgend kind' toggle ──
  function getLessonPrice() {
    // Een eigen les heeft zijn eigen maandbedrag (0 = gratis).
    const les = eigenLes();
    if (les) return les.prijs || 0;
    // Gezinskorting geldt alleen bij kinderen; jongeren & volwassenen hebben één vast tarief.
    if (selectedCategory !== 'kinderen') return PRIJS_JONGEREN_VOLWASSENEN;
    const volgendKind = document.getElementById('volgend_kind')?.checked;
    return volgendKind ? PRIJS_VOLGEND_KIND : PRIJS_EERSTE_KIND;
  }

  function formatPrijs(bedrag) {
    return bedrag.toFixed(2).replace('.', ',').replace(',00', ',-');
  }

  // ── Prijs- en betaalwijze-weergave (single mode, stap 5) ──
  function updateSinglePrice() {
    const isKind = selectedCategory === 'kinderen';

    // Laatste stap is categorie-afhankelijk: eigen bedragen (zie getLessonPrice) én eigen reglement.
    const regLink = document.getElementById('reglementLinkSingle');
    if (regLink) regLink.href = reglementUrlVoor(selectedCategory);

    // De gezinskorting ('volgend kind') geldt alleen voor de categorie 'Kinderen'
    const volgendKindRow = document.getElementById('volgendKindRow');
    const volgendKindCb  = document.getElementById('volgend_kind');
    if (selectedCategory === 'kinderen') {
      volgendKindRow.style.display = '';
    } else {
      volgendKindRow.style.display = 'none';
      if (volgendKindCb.checked) {
        volgendKindCb.checked = false;
        volgendKindRow.classList.remove('active');
      }
    }

    const maand   = getLessonPrice();
    const jaar    = selectedCategory !== 'kinderen'
                      ? PRIJS_JAAR_JONGEREN_VOLWASSENEN
                      : ( maand === PRIJS_VOLGEND_KIND ? 275 : 300 );
    const cadence = document.querySelector('input[name="betaalwijze"]:checked')?.value;

    const maandEl  = document.getElementById('les-prijs-maand');
    const jaarEl   = document.getElementById('les-prijs-jaar');
    const maandRow = document.getElementById('prijs-regel-maandelijks');
    const jaarRow  = document.getElementById('prijs-regel-jaarlijks');

    if (maandEl) maandEl.textContent = formatPrijs(maand);
    if (jaarEl)  jaarEl.textContent  = formatPrijs(jaar);
    if (maandRow) maandRow.style.display = cadence === 'jaarlijks' ? 'none' : 'block';
    if (jaarRow)  jaarRow.style.display  = cadence === 'jaarlijks' ? 'block' : 'none';
  }

  // ══════════════════════════════════════════════════════════
  //  DOELGROEPEN OP STAP 1 VOLGEN DE STATUS VAN HUN LESMOMENTEN
  //  geen zichtbaar lesmoment      => doelgroep helemaal verbergen
  //  wel zichtbaar, niets kiesbaar => doelgroep grijs, met badge "Gesloten"
  // ══════════════════════════════════════════════════════════

  /** De lesblokken (kinderen) of lesgroepen die bij één doelgroep horen. */
  function slotsVoorCategorie(categorie) {
    if (categorie === 'kinderen') return KINDEREN_ROOSTERS.slice();
    return Object.keys(GROEPEN).filter(k => GROEPEN[k].categorie === categorie);
  }

  function categorieStatus(categorie) {
    const zichtbaar = slotsVoorCategorie(categorie).filter(k => !slotIsHidden(k));
    if (zichtbaar.length === 0)            return 'verborgen';
    if (!zichtbaar.some(slotIsSelectable)) return 'gesloten';
    return 'open';
  }

  /** Zet (of verwijdert) het badge op een doelgroepkaart. label: null | 'Gesloten' | 'Vergrendeld'. */
  function zetKaartBadge(kaart, label) {
    const titel = kaart.querySelector('.msf-radio-card-text strong');
    if (!titel) return;
    let badge = titel.querySelector('.vol-badge, .lock-badge');

    if (!label) {
      if (badge) badge.remove();
      return;
    }
    if (!badge) {
      badge = document.createElement('span');
      titel.appendChild(badge);
    }
    badge.className   = label === 'Vergrendeld' ? 'lock-badge' : 'vol-badge';
    badge.textContent = label;
  }

  /** Past de doelgroepkaarten op stap 1 aan, plus de bulk-knop (die is kinderen-only). */
  function applyCategoryStatuses() {
    document.querySelectorAll('input[name="inschrijving_voor"]').forEach(radio => {
      const kaart  = radio.closest('.msf-radio-card');
      const status = categorieStatus(radio.value);
      // Een doelgroep die niet in de toegangslink zit gaat op slot: wél zichtbaar, niet kiesbaar.
      const opSlot = status !== 'verborgen' && !categorieIsToegestaan(radio.value);

      kaart.style.display = status === 'verborgen' ? 'none' : '';
      radio.disabled      = status !== 'open' || opSlot;
      zetKaartBadge(kaart, opSlot ? 'Vergrendeld' : (status === 'gesloten' ? 'Gesloten' : null));

      // Een al gekozen doelgroep die dichtgaat of op slot gaat, weer loslaten.
      if (radio.checked && radio.disabled) {
        radio.checked = false;
        kaart.classList.remove('selected');
        if (selectedCategory === radio.value) selectedCategory = null;
      }
    });

    const bulkBtn = document.querySelector('.msf-mode-btn[data-mode="bulk"]');
    const kStatus = categorieStatus('kinderen');
    if (bulkBtn) {
      // Bulk is kinderen-only, dus volgt de doelgroep Kinderen — inclusief het slot van de link.
      const bulkKan = kStatus === 'open' && categorieIsToegestaan('kinderen');
      bulkBtn.style.display = kStatus === 'verborgen' ? 'none' : '';
      bulkBtn.disabled      = !bulkKan;
      if (!bulkKan && formMode === 'bulk') setMode('single');
    }
  }

  /** Is er nog minstens één doelgroep waarop ingeschreven kan worden? */
  function eenDoelgroepOpen() {
    const doelgroepen = [...document.querySelectorAll('input[name="inschrijving_voor"]')]
      .some(radio => categorieStatus(radio.value) === 'open');
    // Staat alleen een eigen les open, dan is het formulier niet dicht.
    const lessen = Object.keys(EIGEN_LESSEN)
      .some(sleutel => slotIsSelectable(sleutel) && slotIsToegestaan(sleutel));
    return doelgroepen || lessen;
  }

  // ── Stap 1: radio cards ──
  /**
   * Kiest een doelgroep. Gedeeld pad voor een klik van de bezoeker én voor de automatische
   * keuze bij binnenkomst via een toegangslink, zodat beide exact hetzelfde doen.
   * Geeft false terug als de doelgroep niet gekozen kan worden (onbekend of dicht).
   */
  function kiesCategorie(waarde) {
    const radio = document.querySelector('input[name="inschrijving_voor"][value="' + waarde + '"]');
    if (!radio || radio.disabled) return false;

    radio.checked    = true;
    selectedLes      = waarde.indexOf('eigen:') === 0 ? waarde.slice(6) : null;
    selectedCategory = selectedLes ? 'eigen_les' : waarde;

    document.querySelectorAll('.msf-radio-card').forEach(c => {
      if (c.querySelector('input[name="inschrijving_voor"]')) c.classList.remove('selected');
    });
    radio.closest('.msf-radio-card').classList.add('selected');
    document.getElementById('error-stap1').style.display = 'none';

    // Capaciteit is voor alle doelgroepen relevant (lesblokken, lesgroepen én eigen lessen).
    fetchRoosterCounts().then(() => {
      if (!selectedLes && selectedCategory !== 'kinderen') renderGroepen();
    });

    if (!selectedLes) applyCategoryToStep3();
    pasLesToe();
    tekenVoortgang();
    return true;
  }

  document.querySelectorAll('input[name="inschrijving_voor"]').forEach(radio => {
    radio.addEventListener('change', function () { kiesCategorie(this.value); });
  });

  /** De doelgroep waar de meegegeven toegangscodes bij horen, of null als dat er niet precies één is. */
  function doelgroepUitToegangscodes() {
    const uniek = [...new Set(ontgrendeldeSlots().map(categorieVanSlot).filter(Boolean))];
    return uniek.length === 1 ? uniek[0] : null;
  }

  /**
   * Binnenkomen via een toegangslink kiest de doelgroep alvast, zodat meteen duidelijk is waar
   * de link voor geldt. Wijzen de codes naar meerdere doelgroepen, dan blijft de keuze aan de
   * bezoeker — dan is er geen enkele juiste voorselectie.
   */
  /**
   * Zet de eigen lessen onder de vaste doelgroepen in stap 1. Een les "alleen via een link"
   * verschijnt pas als zijn sleutel in ?toegang= staat — zelfde regel als bij lesgroep Niveau 5.
   */
  function renderEigenLessen() {
    const groep = document.querySelector('#categoryGroup .msf-radio-group');
    if (!groep) return;

    Object.keys(EIGEN_LESSEN).forEach(sleutel => {
      const les = EIGEN_LESSEN[sleutel];
      if (!slotIsSelectable(sleutel) || !slotIsToegestaan(sleutel)) return;
      if (document.querySelector('input[name="inschrijving_voor"][value="eigen:' + sleutel + '"]')) return;

      const wanneer = [les.dag, les.tijd].filter(Boolean).join(' ');
      const kosten  = les.prijs > 0 ? '' : ' · gratis';
      const kaart   = document.createElement('label');
      kaart.className = 'msf-radio-card';
      kaart.innerHTML = '<input type="radio" name="inschrijving_voor" value="eigen:' + sleutel + '">'
        + '<div class="msf-radio-card-text"><strong></strong><span></span></div>';
      kaart.querySelector('strong').textContent = les.naam;
      kaart.querySelector('span').textContent   = (wanneer || 'Eigen les') + kosten;
      kaart.querySelector('input').addEventListener('change', function () { kiesCategorie(this.value); });
      groep.appendChild(kaart);
    });
  }

  function pasToegangslinkToe() {
    const doelgroep = doelgroepUitToegangscodes();
    if (doelgroep) kiesCategorie(doelgroep);
  }

  /**
   * Zet stap 4 en 5 klaar voor de gekozen les: alleen de velden die de les bijhoudt, en bij een
   * gratis les geen prijs, geen betaalwijze, geen bankgegevens en geen incasso-akkoord.
   */
  function pasLesToe() {
    const les  = eigenLes();
    const toon = (el, aan) => { if (el) el.style.display = aan ? '' : 'none'; };
    const veld = (id) => { const el = document.getElementById(id); return el ? el.closest('.msf-field') : null; };

    // Stap 4 — gegevens
    toon(veld('geboortedatum'), lesVraagt('geboortedatum'));
    toon(veld('telefoon'),      lesVraagt('telefoon'));
    toon(veld('email'),         lesVraagt('email'));
    toon(veld('adres'),         lesVraagt('adres'));
    toon(veld('postcode'),      lesVraagt('postcode'));
    toon(veld('woonplaats'),    lesVraagt('woonplaats'));
    toon(document.getElementById('cpToggleRow'), lesVraagt('cp_anders'));
    if (les && !lesVraagt('cp_anders') && cpAnders) toggleContactpersoon();   // stond aan, maar hoort hier niet

    toon(document.getElementById('adresLabel'), lesVraagt('adres'));

    // Stap 5 — betalen
    const gratis = lesIsGratis();
    toon(document.getElementById('prijsBlok'),         !gratis);
    toon(document.getElementById('betaalBlok'),        !gratis);
    toon(document.getElementById('akkoordBetalingRij'), !gratis);
    // Een eigen les kent alleen een maandbedrag; het jaartarief hoort bij het Arabisch onderwijs.
    toon(document.getElementById('betaalwijzeJaarKaart'), !les);
    if (les && !gratis) {
      const maand = document.querySelector('input[name="betaalwijze"][value="maandelijks"]');
      if (maand && !maand.checked) { maand.checked = true; maand.closest('.msf-radio-card').classList.add('selected'); }
    }

    const titel = document.querySelector('#step5 .msf-step-sub');
    if (titel) titel.textContent = gratis
      ? 'Controleer je keuze en geef akkoord op de voorwaarden.'
      : 'Vul je bankgegevens in en geef akkoord op de voorwaarden.';

    const link = document.getElementById('reglementLinkSingle');
    if (link) link.href = reglementUrlVoor(selectedCategory);
  }

  /** Stap 2 toont niveaus (kinderen) óf lesgroepen (jongeren & volwassenen). */
  function applyCategoryToStep3() {
    const isKind = selectedCategory === 'kinderen';
    document.getElementById('niveauKinderen').style.display = isKind ? 'block' : 'none';
    document.getElementById('niveauGroepen').style.display  = isKind ? 'none'  : 'block';

    document.getElementById('step3Title').textContent = isKind ? 'Indicatie niveau' : 'Niveau & lesmoment';
    document.getElementById('step3Sub').textContent   = isKind
      ? 'Geef een indicatie van het huidige niveau.'
      : 'Kies het niveau dat bij je past — de lesdag en lestijd horen daar vast bij.';

    document.getElementById('error-stap3').textContent = isKind
      ? 'Kies een niveau om verder te gaan.'
      : 'Kies een lesgroep om verder te gaan.';

    if (!isKind) renderGroepen();
  }

  // ── Keuzekaarten van stap 3 en 4 ──
  // Gedelegeerd op document: de niveaus en lesblokken worden sinds 1.28.0 uit het configblok
  // getekend, dus luisteraars die bij het laden aan de kaarten hangen, missen ze.
  const FOUTMELDING_BIJ_VELD = { niveau: 'error-stap3', rooster: 'error-stap4' };

  document.addEventListener('change', function (e) {
    const radio = e.target;
    if (!radio || radio.type !== 'radio') return;
    const foutId = FOUTMELDING_BIJ_VELD[radio.name];
    if (!foutId) return;

    document.querySelectorAll('.msf-radio-card').forEach(c => {
      if (c.querySelector('input[name="' + radio.name + '"]')) c.classList.remove('selected');
    });
    const kaart = radio.closest('.msf-radio-card');
    if (kaart) kaart.classList.add('selected');
    const fout = document.getElementById(foutId);
    if (fout) fout.style.display = 'none';
  });

  // Klik op de hele kaart kiest het rondje.
  document.addEventListener('click', function (e) {
    const kaart = e.target.closest ? e.target.closest('.msf-radio-card') : null;
    if (!kaart) return;
    const radio = kaart.querySelector('input[type="radio"]');
    if (radio && !radio.disabled && !radio.checked) {
      radio.checked = true;
      radio.dispatchEvent(new Event('change', { bubbles: true }));
    }
  });

  // ── Contactpersoon toggle ──
  function toggleContactpersoon() {
    const cb      = document.getElementById('cp_anders');
    const section = document.getElementById('cpSection');
    const row     = document.getElementById('cpToggleRow');

    // If click came from the row (not the checkbox), toggle it
    if (document.activeElement !== cb) {
      cb.checked = !cb.checked;
    }

    cpAnders = cb.checked;
    section.classList.toggle('visible', cpAnders);
    row.classList.toggle('active', cpAnders);

    // Adjust telefoon label
    const telLabel = document.querySelector('#field-telefoon-ingeschrevene label');
    telLabel.innerHTML = cpAnders
      ? 'Telefoonnummer ingeschrevene'
      : 'Telefoonnummer (WhatsApp) <span style="color:#d32f2f">*</span>';
  }

  function toggleVolgendKind() {
    const cb  = document.getElementById('volgend_kind');
    const row = document.getElementById('volgendKindRow');

    if (document.activeElement !== cb) {
      cb.checked = !cb.checked;
    }

    row.classList.toggle('active', cb.checked);
    updateSinglePrice();
  }

  // ── Validatie helpers ──

  /** Auto-formats a geboortedatum text input as dd-mm-jjjj while typing. */
  function maskDateInput(el) {
    const digits = el.value.replace(/\D/g, '').slice(0, 8);
    let out = digits.slice(0, 2);
    if (digits.length > 2) out += '-' + digits.slice(2, 4);
    if (digits.length > 4) out += '-' + digits.slice(4, 8);
    el.value = out;
  }

  /** Checks dd-mm-jjjj is a real, plausible birthdate (not in the future, not absurdly old). */
  function isValidDutchDate(str) {
    const m = /^(\d{2})-(\d{2})-(\d{4})$/.exec(str.trim());
    if (!m) return false;
    const [, dd, mm, yyyy] = m.map(Number);
    const d = new Date(yyyy, mm - 1, dd);
    if (d.getFullYear() !== yyyy || d.getMonth() !== mm - 1 || d.getDate() !== dd) return false;
    const now = new Date();
    return yyyy >= 1900 && d <= now;
  }

  /** Converts a validated dd-mm-jjjj string to yyyy-mm-dd for the backend. */
  function dutchDateToISO(str) {
    // Een les die niet om een geboortedatum vraagt, stuurt een leeg veld mee: dan niets teruggeven
    // in plaats van struikelen over een mislukte match.
    const m = /^(\d{2})-(\d{2})-(\d{4})$/.exec((str || '').trim());
    if (!m) return '';
    return `${m[3]}-${m[2]}-${m[1]}`;
  }

  /**
   * Leeftijd die het kind dit kalenderjaar bereikt (of al heeft), ongeacht of de verjaardag
   * al is geweest. Een kind dat dit jaar 6 wordt telt dus al mee als 6 — voorkomt dat een
   * kind wordt geweigerd omdat de verjaardag nog moet komen.
   */
  function ageThisYear(str) {
    const [, , , yyyy] = /^(\d{2})-(\d{2})-(\d{4})$/.exec(str.trim());
    return new Date().getFullYear() - Number(yyyy);
  }

  /** Fetches rooster seat counts once per form session and caches the result. */
  function fetchRoosterCounts() {
    if (roosterCountsPromise) return roosterCountsPromise;
    roosterCountsPromise = fetch(ROOSTER_COUNTS_ENDPOINT)
      .then(res => res.ok ? res.json() : null)
      .then(data => { roosterCounts = data; applyRoosterCounts(); return data; })
      .catch(() => null);
    return roosterCountsPromise;
  }

  /** Disables full rooster options (single-mode cards + bulk per-child selects) using the cached counts. */
  function applyRoosterCounts() {
    if (!roosterCounts) return;

    document.querySelectorAll('input[name="rooster"]').forEach(radio => {
      const key    = radio.value;
      const card   = radio.closest('.msf-radio-card');
      const dicht  = !slotIsSelectable(key);              // gesloten of verborgen
      const opSlot = !slotIsToegestaan(key);              // zit niet in de toegangslink
      const full   = (roosterCounts[key] ?? 0) >= capForKey(key);

      // 'verborgen': lesblok helemaal niet tonen.
      card.style.display = slotIsHidden(key) ? 'none' : '';

      radio.disabled = full || dicht || opSlot;
      if (radio.disabled && radio.checked) { radio.checked = false; card.classList.remove('selected'); }
      card.style.opacity = (dicht || opSlot) ? '.55' : '';

      zetKaartBadge(card, dicht ? 'Gesloten' : (opSlot ? 'Vergrendeld' : (full ? 'Vol' : null)));
    });

    document.querySelectorAll('select[data-field="rooster"]').forEach(sel => {
      Array.from(sel.options).forEach(opt => {
        if (!opt.value) return; // placeholder "Kies lesdagen"
        const full   = (roosterCounts[opt.value] ?? 0) >= capForKey(opt.value);
        const opSlot = !slotIsSelectable(opt.value) || !slotIsToegestaan(opt.value);
        opt.disabled = full || opSlot;
        opt.textContent = opt.textContent.replace(/ \((Vol|Gesloten|Vergrendeld)\)$/, '')
                        + (opSlot ? (slotIsSelectable(opt.value) ? ' (Vergrendeld)' : ' (Gesloten)') : (full ? ' (Vol)' : ''));
        if ( opt.disabled && sel.value === opt.value ) sel.value = '';
      });
    });
  }

  function validateDutchPhone(phone) {
    // Accepts 06 12345678, 0612345678, +31 6 12345678, +31612345678, etc.
    const normalized = phone.replace(/[\s\-\.]/g, '');
    return /^(\+31|0)[0-9]{9}$/.test(normalized);
  }

  function validateDutchPostcode(postcode) {
    // Accepts 1234AB or 1234 AB (case-insensitive)
    return /^\d{4}\s?[A-Za-z]{2}$/.test(postcode.trim());
  }

  function validateIBAN(iban) {
    // Strip spaces and uppercase
    iban = iban.replace(/\s/g, '').toUpperCase();
    // Basic structure check
    if (!/^[A-Z]{2}\d{2}[A-Z0-9]{4,}$/.test(iban)) return false;
    // Move first 4 chars to end, then replace letters with numbers (A=10…Z=35)
    const rearranged = iban.slice(4) + iban.slice(0, 4);
    const numStr = rearranged.split('').map(c => {
      const code = c.charCodeAt(0);
      return code >= 65 ? (code - 55).toString() : c;
    }).join('');
    // MOD-97 check
    let remainder = 0;
    for (const digit of numStr) remainder = (remainder * 10 + parseInt(digit)) % 97;
    return remainder === 1;
  }

  // ── Navigatie ──
  function goToStep(target) {
    if (target > currentStep && !validateStep(currentStep)) return;

    document.getElementById('step' + currentStep).classList.remove('active');

    currentStep = target;
    tekenVoortgang();
    document.getElementById('step' + currentStep).classList.add('active');
    if (target === 5) updateSinglePrice();
    document.querySelector('.msf-wrapper').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ══════════════════════════════════════════════════════════
  //  BULK MODE — meerdere kinderen
  // ══════════════════════════════════════════════════════════

  // ── Mode toggle ──
  function setMode(mode) {
    formMode = mode;
    document.querySelectorAll('.msf-mode-btn').forEach(b =>
      b.classList.toggle('active', b.dataset.mode === mode));
    document.getElementById('categoryGroup').style.display = mode === 'single' ? 'block' : 'none';
    document.getElementById('bulkNote').style.display      = mode === 'bulk'   ? 'block' : 'none';
    document.getElementById('msfProgress').style.display     = mode === 'single' ? 'flex' : 'none';
    document.getElementById('msfProgressBulk').style.display  = mode === 'bulk'   ? 'flex' : 'none';
    document.getElementById('error-stap1').style.display = 'none';
    if (mode === 'bulk') fetchRoosterCounts();
    if (mode === 'bulk' && !document.querySelector('.msf-child-card')) addChild();
  }

  // ── Router from step 1 ──
  function step1Next() {
    if (formMode === 'bulk') { goBulk(2); return; }
    goToStep(volgendeStap(1));
  }

  function niveauNext()   { goToStep(volgendeStap(2)); }
  function gegevensBack() { goToStep(vorigeStap(4)); }

  // ── Child card template ──
  function childCardHTML(n) {
    return `
      <div class="msf-child-card">
        <div class="msf-child-card-head">
          <strong class="child-title">Kind ${n}</strong>
          <button type="button" class="msf-child-remove" onclick="removeChildCard(this)">Verwijder</button>
        </div>
        <div class="msf-row col-2">
          <div class="msf-field">
            <label>Voornaam <span style="color:#d32f2f">*</span></label>
            <input type="text" data-field="voornaam" placeholder="Voornaam">
          </div>
          <div class="msf-field">
            <label>Achternaam <span style="color:#d32f2f">*</span></label>
            <input type="text" data-field="achternaam" placeholder="Achternaam">
          </div>
        </div>
        <div class="msf-row col-2">
          <div class="msf-field">
            <label>Geboortedatum <span style="color:#d32f2f">*</span></label>
            <input type="text" data-field="geboortedatum" placeholder="dd-mm-jjjj" inputmode="numeric" maxlength="10" oninput="maskDateInput(this)">
          </div>
          <div class="msf-field">
            <label>Niveau <span style="color:#d32f2f">*</span></label>
            <select data-field="niveau">
              <option value="">Kies niveau</option>
              ${niveauOpties()}
            </select>
          </div>
        </div>
        <div class="msf-row col-1">
          <div class="msf-field">
            <label>Lesdagen (voorkeur) <span style="color:#d32f2f">*</span></label>
            <select data-field="rooster">
              <option value="">Kies lesdagen</option>
              ${blokOpties()}
            </select>
          </div>
        </div>
      </div>`;
  }

  function addChild() {
    childSeq++;
    const wrap = document.createElement('div');
    wrap.innerHTML = childCardHTML(childSeq).trim();
    document.getElementById('childrenList').appendChild(wrap.firstChild);
    renumberChildren();
    applyRoosterCounts();
  }

  function removeChildCard(btn) {
    btn.closest('.msf-child-card').remove();
    if (!document.querySelector('.msf-child-card')) addChild();
    renumberChildren();
  }

  function renumberChildren() {
    const cards = document.querySelectorAll('.msf-child-card');
    cards.forEach((card, i) => {
      card.querySelector('.child-title').textContent = 'Kind ' + (i + 1);
      // Hide the remove button when only one child remains
      card.querySelector('.msf-child-remove').style.visibility = cards.length > 1 ? 'visible' : 'hidden';
    });
  }

  // ── Bulk navigatie ──
  function goBulk(target) {
    if (target > bulkStep && !validateBulk(bulkStep)) return;

    document.getElementById(BULK_PANELS[bulkStep - 1]).classList.remove('active');

    document.querySelectorAll('#msfProgressBulk .msf-step-indicator').forEach(ind => {
      const s = parseInt(ind.dataset.step);
      ind.classList.remove('active', 'completed');
      if (s === target) ind.classList.add('active');
      if (s < target)  ind.classList.add('completed');
    });

    bulkStep = target;
    document.getElementById(BULK_PANELS[bulkStep - 1]).classList.add('active');
    if (bulkStep === 4) updateBulkPrice();
    document.querySelector('.msf-wrapper').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ── Bulk validatie ──
  function validateBulk(step) {
    if (step === 2) return validateChildren();
    if (step === 3) return validateParentAdres();
    return true;
  }

  function validateChildren() {
    const cards = document.querySelectorAll('.msf-child-card');
    let valid = cards.length > 0;

    cards.forEach(card => {
      ['voornaam', 'achternaam', 'geboortedatum', 'niveau', 'rooster'].forEach(f => {
        const el = card.querySelector('[data-field="' + f + '"]');
        const empty = !el.value.trim();
        el.classList.toggle('error', empty);
        if (empty) valid = false;
      });

      const gebEl = card.querySelector('[data-field="geboortedatum"]');
      if (gebEl.value.trim() && !isValidDutchDate(gebEl.value)) {
        gebEl.classList.add('error');
        valid = false;
      } else if (gebEl.value.trim()) {
        if (!kindLeeftijdOk(gebEl.value)) {
          gebEl.classList.add('error');
          valid = false;
        }
      }
    });

    document.getElementById('error-bulk-kinderen').style.display = valid ? 'none' : 'block';
    return valid;
  }

  function validateParentAdres() {
    const required = ['b_cp_voornaam', 'b_cp_achternaam', 'b_cp_telefoon', 'b_cp_email',
                      'b_adres', 'b_postcode', 'b_woonplaats'];
    let valid = true;

    required.forEach(id => {
      const el    = document.getElementById(id);
      const err   = document.getElementById('err-' + id);
      const empty = !el.value.trim();
      el.classList.toggle('error', empty);
      if (err) err.classList.toggle('visible', empty);
      if (empty) valid = false;
    });

    const emailEl = document.getElementById('b_cp_email');
    if (emailEl.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailEl.value)) {
      emailEl.classList.add('error');
      document.getElementById('err-b_cp_email').classList.add('visible');
      valid = false;
    }

    const telEl = document.getElementById('b_cp_telefoon');
    if (telEl.value.trim() && !validateDutchPhone(telEl.value)) {
      telEl.classList.add('error');
      const err = document.getElementById('err-b_cp_telefoon');
      err.textContent = 'Ongeldig telefoonnummer. Gebruik bijv. 06 12345678 of +31 6 12345678.';
      err.classList.add('visible');
      valid = false;
    }

    const pcEl = document.getElementById('b_postcode');
    if (pcEl.value.trim() && !validateDutchPostcode(pcEl.value)) {
      pcEl.classList.add('error');
      const err = document.getElementById('err-b_postcode');
      err.textContent = 'Ongeldige postcode. Gebruik bijv. 1234 AB.';
      err.classList.add('visible');
      valid = false;
    }

    return valid;
  }

  function updateBulkPrice() {
    const count = document.querySelectorAll('.msf-child-card').length;
    const cadence = document.querySelector('input[name="b_betaalwijze"]:checked')?.value;

    // Maandtotaal: eerste kind volle prijs, elk volgend kind de gezinskorting-prijs
    const maandTotaal = count > 0 ? PRIJS_EERSTE_KIND + Math.max(0, count - 1) * PRIJS_VOLGEND_KIND : 0;
    const jaarTotaal  = count > 0 ? 300 + Math.max(0, count - 1) * 275 : 0;
    const aantalTekst = count + (count === 1 ? ' kind' : ' kinderen');

    document.getElementById('bulk-prijs-eerste').textContent      = formatPrijs(PRIJS_EERSTE_KIND);
    document.getElementById('bulk-prijs-volgend').textContent     = formatPrijs(PRIJS_VOLGEND_KIND);
    document.getElementById('bulk-aantal').textContent            = aantalTekst;
    document.getElementById('bulk-aantal-jaar').textContent       = aantalTekst;
    document.getElementById('bulk-prijs-totaal-maand').textContent = formatPrijs(maandTotaal);
    document.getElementById('bulk-prijs-totaal-jaar').textContent  = formatPrijs(jaarTotaal);

    document.getElementById('bulk-prijs-regel-maandelijks').style.display = cadence === 'jaarlijks' ? 'none' : 'block';
    document.getElementById('bulk-prijs-regel-jaarlijks').style.display   = cadence === 'jaarlijks' ? 'block' : 'none';
  }

  // ── Bulk verzenden ──
  async function submitBulk() {
    if (!validateChildren()) { goBulk(2); return; }
    if (!validateParentAdres()) { goBulk(3); return; }

    const rek         = document.getElementById('b_rekeningnummer');
    const naamRek     = document.getElementById('b_naam_rekeninghouder');
    const betaling    = document.getElementById('b_akkoord_betaling');
    const gegevens    = document.getElementById('b_akkoord_gegevens');
    const voorwaarden = document.getElementById('b_akkoord_voorwaarden');

    let valid = true;

    [['b_rekeningnummer', rek], ['b_naam_rekeninghouder', naamRek]].forEach(([id, el]) => {
      const empty = !el.value.trim();
      el.classList.toggle('error', empty);
      document.getElementById('err-' + id).classList.toggle('visible', empty);
      if (empty) valid = false;
    });

    if (rek.value.trim() && !validateIBAN(rek.value)) {
      rek.classList.add('error');
      const err = document.getElementById('err-b_rekeningnummer');
      err.textContent = 'Ongeldig IBAN. Gebruik bijv. NL91 ABNA 0417 1643 00.';
      err.classList.add('visible');
      valid = false;
    }

    const betaalwijze = document.querySelector('input[name="b_betaalwijze"]:checked')?.value;
    document.getElementById('error-betaalwijze-bulk').style.display = betaalwijze ? 'none' : 'block';
    if (!betaalwijze) valid = false;

    if (!betaling.checked || !gegevens.checked || !voorwaarden.checked) valid = false;

    if (!valid) { document.getElementById('error-bulk-akkoord').style.display = 'block'; return; }
    document.getElementById('error-bulk-akkoord').style.display = 'none';

    const children = Array.from(document.querySelectorAll('.msf-child-card')).map(card => ({
      voornaam      : card.querySelector('[data-field="voornaam"]').value,
      achternaam    : card.querySelector('[data-field="achternaam"]').value,
      geboortedatum : dutchDateToISO(card.querySelector('[data-field="geboortedatum"]').value),
      niveau        : card.querySelector('[data-field="niveau"]').value,
      rooster       : card.querySelector('[data-field="rooster"]').value,
    }));

    const data = {
      mode    : 'bulk',
      contact : {
        voornaam   : document.getElementById('b_cp_voornaam').value,
        achternaam : document.getElementById('b_cp_achternaam').value,
        telefoon   : document.getElementById('b_cp_telefoon').value,
        email      : document.getElementById('b_cp_email').value,
      },
      adres : {
        adres      : document.getElementById('b_adres').value,
        postcode   : document.getElementById('b_postcode').value,
        woonplaats : document.getElementById('b_woonplaats').value,
      },
      bank : {
        rekeningnummer      : rek.value,
        naam_rekeninghouder : naamRek.value,
      },
      betaalwijze : betaalwijze,
      akkoord  : { betaling: true, gegevens: true, voorwaarden: true },
      children : children,
      toegang  : TOEGANG_RUW,
    };

    const btn = document.getElementById('submitBtnBulk');
    btn.textContent = 'Verzenden...';
    btn.disabled = true;

    try {
      const res = await fetch(FORM_ENDPOINT, {
        method : 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body   : JSON.stringify(data),
      });

      if (res.ok) {
        lastBank = { rekeningnummer: rek.value, naam_rekeninghouder: naamRek.value };
        document.getElementById('msfProgressBulk').style.display = 'none';
        document.getElementById('bstep4').classList.remove('active');
        document.getElementById('msfSuccess').classList.add('visible');
      } else {
        btn.textContent = 'Verstuur inschrijving';
        btn.disabled = false;

        const body = await res.json().catch(() => null);
        if (body && body.code === 'rooster_full') {
          const fullValue = body.data && body.data.rooster;
          document.querySelectorAll('select[data-field="rooster"]').forEach(sel => {
            if (sel.value === fullValue) sel.value = '';
          });
          roosterCounts = null;
          roosterCountsPromise = null;
          fetchRoosterCounts();
          goBulk(2);
          alert('Eén of meer gekozen lesdagen-tijdsloten zijn helaas net vol geraakt. Kies een ander tijdslot voor het aangegeven kind.');
        } else if (body && body.code === 'niveau_closed') {
          alert(body.message + ' Vernieuw de pagina om de actuele niveaus te zien.');
        } else {
          alert('Er is iets misgegaan. Probeer het opnieuw of neem contact met ons op.');
        }
      }
    } catch {
      btn.textContent = 'Verstuur inschrijving';
      btn.disabled = false;
      alert('Verbindingsfout. Controleer je internetverbinding en probeer opnieuw.');
    }
  }

  // ── Validatie ──
  function validateStep(step) {
    if (step === 1) {
      if (!selectedCategory) {
        document.getElementById('error-stap1').style.display = 'block';
        return false;
      }
      return true;
    }

    // Stap 4 = gegevens ingeschrevene (staat nu ná de niveau-/lesdagenkeuze)
    if (step === 4) {
      // Always required
      // Bij een eigen les vraagt het formulier alleen wat die les bijhoudt; naam blijft altijd nodig.
      const required = ['voornaam', 'achternaam'].concat(
        ['geboortedatum', 'email', 'adres', 'postcode', 'woonplaats'].filter(lesVraagt)
      );

      // Telefoon of ingeschrevene is required when cp_anders is OFF
      if (!cpAnders && lesVraagt('telefoon')) required.push('telefoon');

      // Contact person fields required when cp_anders is ON
      if (cpAnders && lesVraagt('cp_anders')) {
        required.push('cp_voornaam', 'cp_achternaam', 'cp_telefoon');
      }

      let valid = true;

      // ── Empty checks ──
      required.forEach(id => {
        const input = document.getElementById(id);
        const error = document.getElementById('err-' + id);
        const empty = !input || !input.value.trim();
        if (input) input.classList.toggle('error', empty);
        if (error) {
          if (empty) error.textContent = error.dataset.emptyMsg || error.textContent;
          error.classList.toggle('visible', empty);
        }
        if (empty) valid = false;
      });

      // ── E-mail format ──
      const emailEl = document.getElementById('email');
      if (emailEl.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailEl.value)) {
        emailEl.classList.add('error');
        document.getElementById('err-email').textContent = 'Vul een geldig e-mailadres in.';
        document.getElementById('err-email').classList.add('visible');
        valid = false;
      }

      // ── Telefoonnummer format ──
      const telIds = cpAnders ? ['cp_telefoon'] : ['telefoon'];
      if (!cpAnders) telIds.push(); // telefoon already in required list
      // Also check cp_telefoon if cpAnders is on
      const phoneFieldsToCheck = cpAnders ? ['cp_telefoon'] : ['telefoon'];
      phoneFieldsToCheck.forEach(id => {
        const el  = document.getElementById(id);
        const err = document.getElementById('err-' + id);
        if (el && el.value.trim() && !validateDutchPhone(el.value)) {
          el.classList.add('error');
          err.textContent = 'Ongeldig telefoonnummer. Gebruik bijv. 06 12345678 of +31 6 12345678.';
          err.classList.add('visible');
          valid = false;
        }
      });

      // ── Postcode format ──
      const postcodeEl  = document.getElementById('postcode');
      const postcodeErr = document.getElementById('err-postcode');
      if (postcodeEl && postcodeEl.value.trim() && !validateDutchPostcode(postcodeEl.value)) {
        postcodeEl.classList.add('error');
        postcodeErr.textContent = 'Ongeldige postcode. Gebruik bijv. 1234 AB.';
        postcodeErr.classList.add('visible');
        valid = false;
      }

      // ── Geboortedatum format ──
      const gebEl  = document.getElementById('geboortedatum');
      const gebErr = document.getElementById('err-geboortedatum');
      if (gebEl && gebEl.value.trim() && !isValidDutchDate(gebEl.value)) {
        gebEl.classList.add('error');
        gebErr.textContent = 'Vul een geldige geboortedatum in (dd-mm-jjjj).';
        gebErr.classList.add('visible');
        valid = false;
      } else if (gebEl && gebEl.value.trim() && selectedCategory === 'kinderen') {
        if (!kindLeeftijdOk(gebEl.value)) {
          gebEl.classList.add('error');
          gebErr.textContent = 'Voor de categorie Kinderen geldt een leeftijd van ' + KIND_LEEFTIJD_TEKST + '.';
          gebErr.classList.add('visible');
          valid = false;
        }
      }

      return valid;
    }

    // Stap 2 = niveau/lesmoment. (De ids error-stap3/4 zijn historisch en verwijzen naar
    // het niveau- respectievelijk lesdagenpaneel; alleen de stapnummers zijn gewijzigd.)
    if (step === 2) {
      // Kinderen kiezen een niveau; jongeren & volwassenen kiezen een lesgroep (niveau + lesmoment).
      const sel = selectedCategory === 'kinderen'
        ? document.querySelector('input[name="niveau"]:checked')
        : document.querySelector('input[name="groep"]:checked');
      if (!sel) {
        document.getElementById('error-stap3').style.display = 'block';
        return false;
      }
      return true;
    }

    // Stap 3 = lesdagen (alleen kinderen)
    if (step === 3) {
      if (!document.querySelector('input[name="rooster"]:checked')) {
        document.getElementById('error-stap4').style.display = 'block';
        return false;
      }
      return true;
    }

    return true;
  }

  // ── Verzenden ──
  async function submitForm() {
    const rek         = document.getElementById('rekeningnummer');
    const naamRek     = document.getElementById('naam_rekeninghouder');
    const betaling    = document.getElementById('akkoord_betaling');
    const gegevens    = document.getElementById('akkoord_gegevens');
    const voorwaarden = document.getElementById('akkoord_voorwaarden');

    let valid = true;

    // Een gratis eigen les heeft geen bankgegevens, geen betaalwijze en geen incasso-akkoord.
    const gratis = lesIsGratis();

    if (!gratis) {
      [['rekeningnummer', rek], ['naam_rekeninghouder', naamRek]].forEach(([id, el]) => {
        const empty = !el.value.trim();
        el.classList.toggle('error', empty);
        const errEl = document.getElementById('err-' + id);
        if (empty) errEl.textContent = id === 'rekeningnummer' ? 'Vul een IBAN in.' : 'Vul de naam van de rekeninghouder in.';
        errEl.classList.toggle('visible', empty);
        if (empty) valid = false;
      });

      // ── IBAN format check ──
      if (rek.value.trim() && !validateIBAN(rek.value)) {
        rek.classList.add('error');
        document.getElementById('err-rekeningnummer').textContent = 'Ongeldig IBAN. Gebruik bijv. NL91 ABNA 0417 1643 00.';
        document.getElementById('err-rekeningnummer').classList.add('visible');
        valid = false;
      }
    }

    const betaalwijze = gratis ? '' : document.querySelector('input[name="betaalwijze"]:checked')?.value;
    document.getElementById('error-betaalwijze-single').style.display = ( gratis || betaalwijze ) ? 'none' : 'block';
    if (!gratis && !betaalwijze) valid = false;

    if (!gratis && !betaling.checked) valid = false;
    if (!gegevens.checked || !voorwaarden.checked) valid = false;

    if (!valid) {
      document.getElementById('error-stap5').style.display = 'block';
      return;
    }
    document.getElementById('error-stap5').style.display = 'none';

    const btn = document.getElementById('submitBtn');
    btn.textContent = 'Verzenden...';
    btn.disabled = true;

    const data = {
      inschrijving_voor    : selectedCategory,
      voornaam             : document.getElementById('voornaam').value,
      achternaam           : document.getElementById('achternaam').value,
      geboortedatum        : dutchDateToISO(document.getElementById('geboortedatum').value),
      telefoon             : document.getElementById('telefoon').value,
      email                : document.getElementById('email').value,
      adres                : document.getElementById('adres').value,
      postcode             : document.getElementById('postcode').value,
      woonplaats           : document.getElementById('woonplaats').value,
      // Kinderen: losse niveau- en lesdagenkeuze. Overige doelgroepen: één lesgroep levert beide.
      // Een eigen les heeft geen niveau en is zelf het lesmoment.
      niveau               : selectedLes ? '' :
                             selectedCategory === 'kinderen'
                               ? document.querySelector('input[name="niveau"]:checked')?.value
                               : (GROEPEN[getSelectedGroepKey()] || {}).niveau,
      rooster              : selectedLes ? selectedLes :
                             selectedCategory === 'kinderen'
                               ? document.querySelector('input[name="rooster"]:checked')?.value
                               : getSelectedGroepKey(),
      rekeningnummer       : gratis ? '' : rek.value,
      naam_rekeninghouder  : gratis ? '' : naamRek.value,
      betaalwijze          : betaalwijze,
      volgend_kind         : document.getElementById('volgend_kind').checked,
      // Contact person
      cp_anders            : cpAnders,
      cp_voornaam          : cpAnders ? document.getElementById('cp_voornaam').value   : null,
      cp_achternaam        : cpAnders ? document.getElementById('cp_achternaam').value : null,
      cp_telefoon          : cpAnders ? document.getElementById('cp_telefoon').value   : null,
      toegang              : TOEGANG_RUW,
    };

    try {
      const res = await fetch(FORM_ENDPOINT, {
        method : 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body   : JSON.stringify(data),
      });

      if (res.ok) {
        lastBank = { rekeningnummer: rek.value, naam_rekeninghouder: naamRek.value };
        document.getElementById('msfProgress').style.display = 'none';
        document.getElementById('step5').classList.remove('active');
        document.getElementById('msfSuccess').classList.add('visible');
      } else {
        btn.textContent = 'Verstuur inschrijving';
        btn.disabled = false;

        const body = await res.json().catch(() => null);
        if (body && body.code === 'rooster_full') {
          // Kinderen kozen een lesdag (stap 3); overige doelgroepen kozen een lesgroep (stap 2).
          const isKind     = selectedCategory === 'kinderen';
          const staleRadio = document.querySelector('input[name="' + (isKind ? 'rooster' : 'groep') + '"]:checked');
          if (staleRadio) { staleRadio.checked = false; staleRadio.closest('.msf-radio-card').classList.remove('selected'); }

          roosterCounts = null;
          roosterCountsPromise = null;
          fetchRoosterCounts().then(() => { if (!isKind) renderGroepen(); });

          goToStep(isKind ? 3 : 2);
          alert(isKind
            ? 'Dit lesdagen-tijdslot is helaas net vol geraakt. Kies een ander tijdslot.'
            : 'Deze lesgroep is helaas net vol geraakt. Kies een andere groep.');
        } else if (body && body.code === 'niveau_closed') {
          alert(body.message + ' Vernieuw de pagina om de actuele niveaus te zien.');
        } else {
          alert('Er is iets misgegaan. Probeer het opnieuw of neem contact met ons op.');
        }
      }
    } catch {
      btn.textContent = 'Verstuur inschrijving';
      btn.disabled = false;
      alert('Verbindingsfout. Controleer je internetverbinding en probeer opnieuw.');
    }
  }

  // ══════════════════════════════════════════════════════════
  //  NOG IEMAND INSCHRIJVEN — reset naar stap 1
  // ══════════════════════════════════════════════════════════
  function startNewInschrijving() {
    const savedBank = document.getElementById('keepBank').checked ? lastBank : null;
    const wrap = document.querySelector('.msf-wrapper');

    // Verberg successcherm
    document.getElementById('msfSuccess').classList.remove('visible');

    // Leeg alle velden (behalve die op het successcherm zelf)
    wrap.querySelectorAll('input').forEach(el => {
      if (el.closest('#msfSuccess')) return;
      if (el.type === 'checkbox' || el.type === 'radio') el.checked = false;
      else el.value = '';
    });
    wrap.querySelectorAll('select').forEach(el => { el.selectedIndex = 0; });

    // Wis fout- en selectie-statussen
    wrap.querySelectorAll('.error').forEach(el => el.classList.remove('error'));
    wrap.querySelectorAll('.msf-field-error.visible').forEach(el => el.classList.remove('visible'));
    wrap.querySelectorAll('.msf-step-error').forEach(el => el.style.display = 'none');
    wrap.querySelectorAll('.msf-radio-card.selected').forEach(el => el.classList.remove('selected'));

    // Reset contactpersoon-toggle
    cpAnders = false;
    document.getElementById('cpSection').classList.remove('visible');
    document.getElementById('cpToggleRow').classList.remove('active');
    const telLabel = document.querySelector('#field-telefoon-ingeschrevene label');
    if (telLabel) telLabel.innerHTML = 'Telefoonnummer (WhatsApp) <span style="color:#d32f2f">*</span>';

    // Reset kinderenlijst naar één leeg kaartje
    document.getElementById('childrenList').innerHTML = '';
    childSeq = 0;
    addChild();

    // Alle panelen verbergen, stap 1 tonen
    document.querySelectorAll('.msf-step-panel').forEach(p => p.classList.remove('active'));
    document.getElementById('step1').classList.add('active');

    // Reset state + voortgangsbalken naar stap 1
    currentStep = 1;
    bulkStep = 1;
    selectedCategory = null;
    document.querySelectorAll('#msfProgress .msf-step-indicator, #msfProgressBulk .msf-step-indicator').forEach(ind => {
      ind.classList.remove('active', 'completed');
      if (parseInt(ind.dataset.step) === 1) ind.classList.add('active');
    });

    // Terug naar 'één inschrijving' (herstelt categorie/bulk-zichtbaarheid + knoppen)
    setMode('single');

    // De toegangslink geldt nog steeds: doelgroep opnieuw voorselecteren voor een volgende inschrijving.
    pasToegangslinkToe();

    // Verzendknoppen weer inschakelen
    ['submitBtn', 'submitBtnBulk'].forEach(id => {
      const b = document.getElementById(id);
      if (b) { b.disabled = false; b.textContent = 'Verstuur inschrijving'; }
    });

    // Bankgegevens herstellen indien gewenst
    if (savedBank) {
      document.getElementById('rekeningnummer').value        = savedBank.rekeningnummer;
      document.getElementById('naam_rekeninghouder').value   = savedBank.naam_rekeninghouder;
      document.getElementById('b_rekeningnummer').value      = savedBank.rekeningnummer;
      document.getElementById('b_naam_rekeninghouder').value = savedBank.naam_rekeninghouder;
    }

    wrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ══════════════════════════════════════════════════════════
  //  OPEN / GESLOTEN — bepaalt wat de bezoeker te zien krijgt
  // ══════════════════════════════════════════════════════════
  function showSignupForm() {
    document.getElementById('formLoading').style.display = 'none';
    document.getElementById('formClosed').style.display  = 'none';
    document.getElementById('signupUI').style.display    = 'block';
  }

  function showClosedMessage(message) {
    const p = document.getElementById('formClosedMessage');

    // textContent (geen innerHTML): tekst uit de admin kan geen opmaak injecteren.
    // Een lege waarde laat de standaardtekst uit de markup staan.
    const tekst = (message || '').trim();
    if (tekst) p.textContent = tekst;

    // display expliciet zetten: een themaregel als `p:empty { display:none }` liet de
    // paragraaf anders onzichtbaar blijven, ook nadat de tekst was ingevuld.
    p.style.display = 'block';

    document.getElementById('formLoading').style.display = 'none';
    document.getElementById('signupUI').style.display    = 'none';
    document.getElementById('formClosed').style.display  = 'block';
  }

  (function initFormMode() {
    // De kinderblokken en -niveaus komen uit het configblok en hangen niet van de fetch af.
    // Eerst tekenen, zodat applyCategoryStatuses() en applyRoosterCounts() ze kunnen bijwerken
    // en een mislukte fetch het formulier niet zonder keuzes achterlaat.
    renderKinderenBlokken();
    renderKinderenNiveaus();

    fetch(FORM_MODE_ENDPOINT)
      .then(res => res.ok ? res.json() : null)
      .then(data => {
        if (data && data.slots) slotStatus = data.slots;
        if (data && data.caps)  slotCaps   = data.caps;
        applyCategoryStatuses();

        // Staat geen enkele doelgroep meer open, dan is het formulier feitelijk dicht:
        // vijf grijze kaarten zonder uitleg is een doodlopende weg.
        if ((data && data.open === false) || !eenDoelgroepOpen()) {
          showClosedMessage(data && data.message);
        } else {
          showSignupForm();
          renderEigenLessen();
          pasToegangslinkToe();
        }
      })
      // Bij een fout tonen we het formulier: falen naar het huidige gedrag,
      // zodat een tijdelijke storing geen inschrijvingen blokkeert. De standaardstatus uit
      // GROEPEN geldt dan, dus een toegangslink werkt ook zonder /form-mode.
      .catch(() => { showSignupForm(); renderEigenLessen(); pasToegangslinkToe(); });
  })();
</script>
ARRAHMA_FORM_JS;
}

// ── Docentenpagina (shortcode) ───────────────────────────────
// Ontwerp: artifact "Arrahma Docentenportaal" (zie docs/specs/docenten-aanwezigheid.md).
// Schermen: Mijn groepen · Presentielijst · Kalender · Leerling · Maandoverzicht bestuur.
define( 'ARRAHMA_OPEN_DAGEN', 28 );                               // zo ver terug zoekt "Nog in te vullen"
define( 'ARRAHMA_AFMELD_DAGEN', 120 );                            // zo ver vooruit kun je afmelden
define( 'ARRAHMA_LOGO_PAD',   '2024/02/Arrahma-Logo-300x213.png' ); // websitelogo in wp-content/uploads

add_shortcode( 'arrahma_docenten', 'arrahma_docenten_shortcode' );

/** Body-klasse op de docentenpagina, zodat de CSS de paginamarges van thema en Elementor kan weghalen. */
add_filter( 'body_class', function ( array $klassen ): array {
    if ( ! is_singular() ) return $klassen;
    $id   = (int) get_queried_object_id();
    $post = get_post( $id );
    $raak = $post && (
        has_shortcode( (string) $post->post_content, 'arrahma_docenten' )
        || strpos( (string) get_post_meta( $id, '_elementor_data', true ), 'arrahma_docenten' ) !== false
        || get_permalink( $id ) === get_option( ARRAHMA_DOCENTEN_URL_OPTION )
    );
    if ( $raak ) $klassen[] = 'arr-docentenpagina';
    return $klassen;
} );

function arrahma_docenten_shortcode(): string {
    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true ); // persoonlijke inhoud: nooit cachen

    $basis = (string) get_permalink();
    if ( $basis !== '' && $basis !== get_option( ARRAHMA_DOCENTEN_URL_OPTION ) ) {
        update_option( ARRAHMA_DOCENTEN_URL_OPTION, $basis, false );
    }

    $scherm = 'overzicht';
    $GLOBALS['arrahma_hoofd_open'] = false;
    $GLOBALS['arrahma_basis']      = $basis;   // de kop heeft hem nodig voor het zoekveld
    ob_start();
    if ( ! is_user_logged_in() ) {
        $scherm = 'login';
        arrahma_docenten_login( $basis );
    } elseif ( ! current_user_can( ARRAHMA_DOCENT_CAP ) && ! arrahma_is_bestuur() ) {
        arrahma_docenten_kop( [ 'geen_zoek' => true, 'boven' => 'Docenten', 'titel' => 'Geen toegang' ] );
        arrahma_docenten_leeg( 'link', 'Dit is geen docentaccount', 'Neem contact op met het bestuur als je lesgeeft en toegang nodig hebt.',
            wp_logout_url( $basis ), 'Uitloggen' );
    } else {
        $leerling = absint( $_GET['leerling'] ?? 0 );
        $sleutel  = sanitize_key( wp_unslash( $_GET['eenheid'] ?? '' ) );
        $weergave = sanitize_key( wp_unslash( $_GET['weergave'] ?? '' ) );
        $eenheden = arrahma_eenheden_voor_gebruiker();

        if ( ! empty( $_GET['beheer'] ) ) {
            $scherm = 'beheer';
            $onderdeel = sanitize_key( wp_unslash( $_GET['beheer'] ) );
            $slot      = sanitize_key( wp_unslash( $_GET['slot'] ?? '' ) );
            if ( $onderdeel === 'klassen' ) {
                arrahma_docenten_klassen( $basis, $slot );
            } elseif ( $onderdeel === 'leerlingen' ) {
                arrahma_docenten_beheer_leerlingen( $basis, $slot );
            } elseif ( $onderdeel === 'leerling' ) {
                arrahma_docenten_beheer_leerling( $basis, absint( $_GET['id'] ?? 0 ) );
            } else {
                arrahma_docenten_beheer( $basis );
            }
        } elseif ( $leerling ) {
            $scherm = 'leerling';
            arrahma_docenten_leerling( $basis, $leerling, $sleutel );
        } elseif ( isset( $_GET['zoek'] ) ) {
            $scherm = 'zoeken';
            arrahma_docenten_zoeken( $basis, sanitize_text_field( wp_unslash( $_GET['zoek'] ) ) );
        } elseif ( ! empty( $_GET['bestuur'] ) && arrahma_is_bestuur() ) {
            $scherm = 'bestuur';
            arrahma_docenten_bestuur( $basis );
        } elseif ( $sleutel !== '' ) {
            $scherm = $weergave === 'kalender' ? 'kalender' : 'lijst';
            $weergave === 'kalender' ? arrahma_docenten_kalender( $basis, $sleutel ) : arrahma_docenten_presentie( $basis, $sleutel );
        } else {
            arrahma_docenten_overzicht( $basis, $eenheden );
        }
    }
    if ( ! empty( $GLOBALS['arrahma_hoofd_open'] ) ) echo '</div>'; // .arr-hoofd, geopend door de kop
    if ( $scherm !== 'login' && ( current_user_can( ARRAHMA_DOCENT_CAP ) || arrahma_is_bestuur() ) ) {
        arrahma_docenten_zoek_overlay( $basis );
    }
    $inhoud = (string) ob_get_clean();

    return arrahma_docenten_css() . arrahma_docenten_iconen()
        . '<div class="arr-doc scherm-' . esc_attr( $scherm ) . '">' . $inhoud . '</div>';
}

// ── Kleine bouwstenen ────────────────────────────────────────

function arrahma_icoon( string $naam, int $maat = 18 ): string {
    return '<svg class="arr-i" width="' . $maat . '" height="' . $maat . '" aria-hidden="true" focusable="false"><use href="#arr-i-' . esc_attr( $naam ) . '"/></svg>';
}

/**
 * Doelgroep van een blok/groep, bijv. "Kinderen" of "Broeders 17+".
 *
 * Een sleutel die in geen enkel register staat geeft "Onbekende groep": vóór 1.26.0 werd zo'n
 * sleutel stilzwijgend "Kinderen", waardoor leerlingen van een verwijderde lesgroep overal onder
 * de kinderen opdoken.
 */
function arrahma_slot_doelgroep( string $slot ): string {
    $les = arrahma_eigen_les( $slot );
    if ( $les ) return (string) $les['naam'];

    $groep = arrahma_groepen()[ $slot ] ?? null;
    if ( $groep ) return arrahma_category_short_label( (string) ( $groep['categorie'] ?? '' ) );
    if ( arrahma_slot_is_kinderblok( $slot ) ) return 'Kinderen';
    return 'Onbekende groep';
}

/** Begin- en eindtijd uit "15:30–17:30". */
function arrahma_slot_tijden( string $slot ): array {
    $delen = preg_split( '/\s*[–-]\s*/u', arrahma_slot_dag_tijd( $slot )['tijd'] );
    return [ 'start' => trim( $delen[0] ?? '' ), 'eind' => trim( $delen[1] ?? '' ) ];
}

/** Hoe een eenheid heet op het scherm: bovenschrift (doelgroep), titel (klas/niveau/blok) en regel (dag · tijd). */
function arrahma_eenheid_weergave( array $eenheid ): array {
    $slot = $eenheid['slot'];
    $dt   = arrahma_slot_dag_tijd( $slot );
    if ( $eenheid['klas'] !== '' ) {
        $titel = arrahma_klassen_van_slot( $slot )[ $eenheid['klas'] ] ?? '';
    } elseif ( isset( arrahma_groepen()[ $slot ] ) ) {
        $titel = arrahma_niveau_label( (string) ( arrahma_groepen()[ $slot ]['niveau'] ?? '' ) );
    } elseif ( arrahma_is_eigen_les( $slot ) ) {
        $titel = (string) arrahma_eigen_les( $slot )['naam'];
    } elseif ( arrahma_slot_is_kinderblok( $slot ) ) {
        $blok  = arrahma_kinderen_blokken()[ $slot ];
        $titel = ( $blok['blok'] ?? '' ) !== '' ? ucfirst( (string) $blok['blok'] ) : $dt['dag'];
    } else {
        // Sleutel bestaat nergens meer: liever de ruwe sleutel dan een naamloze kaart.
        $titel = $slot;
    }
    if ( $eenheid['klas'] === '' && arrahma_klassen_van_slot( $slot ) ) {
        $titel .= ' · alle klassen';
    }
    return [ 'boven' => arrahma_slot_doelgroep( $slot ), 'titel' => $titel, 'sub' => $dt['dag'] . ' · ' . $dt['tijd'] ];
}

function arrahma_initialen( string $naam ): string {
    $uit = '';
    foreach ( preg_split( '/\s+/u', trim( $naam ) ) as $woord ) {
        if ( $woord === '' ) continue;
        $uit .= function_exists( 'mb_substr' ) ? mb_substr( $woord, 0, 1 ) : substr( $woord, 0, 1 );
        if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $uit ) : strlen( $uit ) ) >= 2 ) break;
    }
    return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $uit ) : strtoupper( $uit );
}

function arrahma_datum_titel( string $datum ): string {
    return ucfirst( date_i18n( 'l j F', strtotime( $datum . ' 12:00:00' ) ) );
}

function arrahma_weekdag_kort( string $datum ): string {
    return ucfirst( date_i18n( 'D', strtotime( $datum . ' 12:00:00' ) ) );
}

/** URL naar een scherm van de docentenpagina. */
function arrahma_docenten_link( string $basis, array $args ): string {
    return add_query_arg( array_filter( $args, function ( $v ) { return $v !== '' && $v !== null; } ), $basis );
}

/**
 * Leisteen kop bovenaan elk scherm, zoals de websiteheader.
 * $k: boven, titel, sub, terug_url, terug_label, rechts (html), avatar, na (html onder de titel).
 */
function arrahma_docenten_kop( array $k ): void {
    echo '<header class="arr-kop"><div class="arr-kop-rij">';
    if ( ! empty( $k['terug_url'] ) ) {
        echo '<a class="arr-terug" href="' . esc_url( $k['terug_url'] ) . '">' . arrahma_icoon( 'links', 16 ) . esc_html( $k['terug_label'] ?? 'Terug' ) . '</a>';
    } else {
        echo '<span class="arr-boven">' . esc_html( $k['boven'] ?? '' ) . '</span>';
    }
    echo ! empty( $k['terug_url'] ) ? '<span class="arr-boven">' . esc_html( $k['boven'] ?? '' ) . '</span>' : ( $k['rechts'] ?? '' );
    echo '</div>';

    echo '<div class="arr-kop-titel">';
    if ( ! empty( $k['avatar'] ) ) {
        echo '<span class="arr-av arr-av-groot" aria-hidden="true">' . esc_html( $k['avatar'] ) . '</span>';
    }
    echo '<div><h2>' . esc_html( $k['titel'] ?? '' ) . '</h2>';
    if ( ! empty( $k['sub'] ) ) echo '<p class="arr-kop-sub">' . esc_html( $k['sub'] ) . '</p>';
    echo '</div>';
    // Zoeken hoort bij de titelregel, niet in de bovenste regel: daar staat op het beginscherm
    // "Uitloggen", en twee kleine knopjes naast elkaar in dezelfde hoek is vragen om misklikken.
    if ( empty( $k['geen_zoek'] ) ) {
        echo arrahma_docenten_zoekveld( $GLOBALS['arrahma_basis'] ?? arrahma_docenten_url() );
    }
    echo '</div>';
    if ( ! empty( $k['na'] ) ) echo '<div class="arr-kop-na">' . $k['na'] . '</div>';
    echo '</header>';
    // Alles onder de kop komt in één gecentreerde kolom (breedte per scherm, zie CSS --breedte).
    if ( empty( $GLOBALS['arrahma_hoofd_open'] ) ) {
        echo '<div class="arr-hoofd">';
        $GLOBALS['arrahma_hoofd_open'] = true;
    }
}

/** Lijst / Kalender-schakelaar voor een eenheid. */
function arrahma_docenten_wissel( string $basis, string $sleutel, string $actief, string $datum ): string {
    $lijst    = arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel, 'datum' => $datum ] );
    $kalender = arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel, 'weergave' => 'kalender', 'maand' => substr( $datum, 0, 7 ) ] );
    return '<nav class="arr-wissel" aria-label="Weergave">'
        . '<a href="' . esc_url( $lijst ) . '"' . ( $actief === 'lijst' ? ' aria-current="page"' : '' ) . '>' . arrahma_icoon( 'lijst', 16 ) . 'Lijst</a>'
        . '<a href="' . esc_url( $kalender ) . '"' . ( $actief === 'kalender' ? ' aria-current="page"' : '' ) . '>' . arrahma_icoon( 'kal', 16 ) . 'Kalender</a></nav>';
}

/** Knop naar het klassenbeheer; alleen zichtbaar voor wie dit blok mag beheren. */
function arrahma_docenten_klasknop( string $basis, array $eenheid ): string {
    if ( ! arrahma_mag_klassen( $eenheid['slot'] ) ) return '';
    $url = arrahma_docenten_link( $basis, [ 'beheer' => 'klassen', 'slot' => $eenheid['slot'] ] );
    return '<a class="arr-knop arr-knop-licht-op-donker arr-knop-klein" href="' . esc_url( $url ) . '">' . arrahma_icoon( 'lijst', 16 ) . 'Klassen beheren</a>';
}

/** Lege toestand: zegt waarom er niets staat en wat de volgende stap is. */
function arrahma_docenten_leeg( string $icoon, string $titel, string $tekst, string $knop_url = '', string $knop_label = '' ): void {
    echo '<div class="arr-leeg"><span class="arr-leeg-icoon' . ( $icoon === 'klok' ? ' is-leisteen' : '' ) . '">' . arrahma_icoon( $icoon, 34 ) . '</span>'
        . '<h3>' . esc_html( $titel ) . '</h3><p>' . esc_html( $tekst ) . '</p>'
        . ( $knop_url ? '<a class="arr-knop arr-knop-rand" href="' . esc_url( $knop_url ) . '">' . esc_html( $knop_label ) . '</a>' : '' )
        . '</div>';
}

function arrahma_docenten_melding(): void {
    $meldingen = [
        'toegevoegd'   => [ true,  'Notitie opgeslagen.' ],
        'gewijzigd'    => [ true,  'Notitie aangepast.' ],
        'verwijderd'   => [ true,  'Notitie verwijderd.' ],
        'leeg'         => [ false, 'Een notitie kan niet leeg zijn.' ],
        'afgemeld'       => [ true,  'Afmelding vastgelegd. De docent ziet hem op de lesdag al ingevuld staan.' ],
        'afmelding_weg'  => [ true,  'Afmelding ingetrokken.' ],
        'verlopen'     => [ false, 'De pagina was verlopen. Probeer het opnieuw.' ],
        'geen_toegang' => [ false, 'Je hebt hier geen toegang toe.' ],
        'mislukt'      => [ false, 'Opslaan is mislukt. Probeer het opnieuw.' ],
    ];
    $code = sanitize_key( wp_unslash( $_GET['melding'] ?? '' ) );
    if ( ! isset( $meldingen[ $code ] ) ) return;
    [ $ok, $tekst ] = $meldingen[ $code ];
    echo '<div class="arr-melding' . ( $ok ? ' is-ok' : '' ) . '" role="status">' . esc_html( $tekst ) . '</div>';
}

// ── Voltooiing: hoe ver is de presentie van een les? ─────────

/** [ slot => [ datum => [ inschrijving_id => status ] ] ] voor een periode, optioneel alleen bepaalde blokken. */
function arrahma_aanwezigheid_kaart( string $van, string $tot, array $slots = [] ): array {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $sql   = "SELECT rooster, lesdatum, inschrijving_id, status FROM {$table} WHERE lesdatum BETWEEN %s AND %s";
    $args  = [ $van, $tot ];
    if ( $slots ) {
        $sql .= ' AND rooster IN (' . implode( ',', array_fill( 0, count( $slots ), '%s' ) ) . ')';
        $args = array_merge( $args, array_values( $slots ) );
    }
    $kaart = [];
    foreach ( $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) as $r ) {
        $kaart[ $r->rooster ][ $r->lesdatum ][ (int) $r->inschrijving_id ] = $r->status;
    }
    return $kaart;
}

/** Ids van de leerlingen die bij een eenheid op de lijst staan (inclusief "nog niet in een klas"). */
function arrahma_eenheid_ids( array $eenheid ): array {
    $ids = [];
    foreach ( arrahma_eenheid_secties( $eenheid ) as $sectie ) {
        foreach ( $sectie['rijen'] as $rij ) $ids[] = (int) $rij->id;
    }
    return $ids;
}

/** Staat van één les: geen (geen leerlingen) | leeg | deels | klaar, met tellingen. */
function arrahma_voltooiing( array $ids, array $gezet ): array {
    $ingevuld = 0;
    $afwezig  = 0;
    $per      = [];
    foreach ( $ids as $id ) {
        if ( ! isset( $gezet[ $id ] ) ) continue;
        $ingevuld++;
        $per[ $gezet[ $id ] ] = ( $per[ $gezet[ $id ] ] ?? 0 ) + 1;
        if ( $gezet[ $id ] === 'afwezig' ) $afwezig++;
    }
    $totaal = count( $ids );
    $staat  = ! $totaal ? 'geen' : ( ! $ingevuld ? 'leeg' : ( $ingevuld < $totaal ? 'deels' : 'klaar' ) );
    return [ 'staat' => $staat, 'ingevuld' => $ingevuld, 'totaal' => $totaal, 'afwezig' => $afwezig, 'per' => $per ];
}

/** Wat een dag is voor een blok: les | vervalt | vakantie | geen, met extra-les en vakantienaam. */
function arrahma_dag_soort( string $slot, string $datum ): array {
    $info = arrahma_lesdag_info( $slot, $datum );
    $extra = $info['les'] && $info['reden'] === 'Extra les';
    $vakantie = '';
    foreach ( arrahma_vakanties() as $v ) {
        if ( $datum >= $v['van'] && $datum <= $v['tot'] && arrahma_vakantie_geldt( $v, $slot ) ) { $vakantie = $v['naam']; break; }
    }
    if ( $info['les'] ) return [ 'soort' => 'les', 'extra' => $extra, 'vakantie' => $vakantie ];
    if ( $info['reden'] === 'Deze les vervalt.' ) return [ 'soort' => 'vervalt', 'extra' => false, 'vakantie' => $vakantie ];
    $weekdag = (int) ( new DateTimeImmutable( $datum ) )->format( 'N' );
    $lesdag  = in_array( $weekdag, arrahma_slot_weekdagen( $slot ), true );
    return [ 'soort' => $vakantie !== '' && $lesdag ? 'vakantie' : 'geen', 'extra' => false, 'vakantie' => $vakantie ];
}

/**
 * Eerste les waarvoor ooit aanwezigheid is ingevuld, per blok: [ slot => Y-m-d ].
 * Er is geen startdatum per groep; zo telt een groep pas "open" lessen vanaf het moment dat hij echt begonnen is.
 */
function arrahma_eerste_lesdata(): array {
    static $cache = null;
    if ( $cache !== null ) return $cache;
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $cache = [];
    // Alleen verstreken lessen tellen mee. Een vooruit vastgelegde afmelding mag niet de "start"
    // van een groep worden: dan zou elke gemiste les ervóór uit "Nog in te vullen" en uit het
    // maandoverzicht verdwijnen.
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT rooster, MIN(lesdatum) AS eerste FROM {$table} WHERE lesdatum <= %s GROUP BY rooster",
        arrahma_vandaag()
    ) );
    foreach ( $rows as $r ) {
        $cache[ $r->rooster ] = $r->eerste;
    }
    return $cache;
}

/** Verstreken lessen (tot en met gisteren) die niet compleet zijn ingevuld, sinds de groep begonnen is. */
function arrahma_open_lessen( array $eenheden ): array {
    $tot = arrahma_verschuif_datum( arrahma_vandaag(), -1 );
    $van = arrahma_verschuif_datum( arrahma_vandaag(), -ARRAHMA_OPEN_DAGEN );
    $slots = array_values( array_unique( array_map( function ( $e ) { return $e['slot']; }, $eenheden ) ) );
    if ( ! $slots ) return [];
    $kaart = arrahma_aanwezigheid_kaart( $van, $tot, $slots );

    $open = [];
    $eerste = arrahma_eerste_lesdata();
    foreach ( $eenheden as $sleutel => $eenheid ) {
        $ids   = arrahma_eenheid_ids( $eenheid );
        $start = $eerste[ $eenheid['slot'] ] ?? '';
        if ( ! $ids || $start === '' ) continue;           // nog nooit iets ingevuld: groep is nog niet begonnen
        foreach ( arrahma_lesdata_in_periode( $eenheid['slot'], max( $van, $start ), $tot ) as $datum ) {
            $v = arrahma_voltooiing( $ids, $kaart[ $eenheid['slot'] ][ $datum ] ?? [] );
            if ( $v['staat'] === 'leeg' || $v['staat'] === 'deels' ) {
                $open[] = [ 'sleutel' => $sleutel, 'eenheid' => $eenheid, 'datum' => $datum, 'v' => $v ];
            }
        }
    }
    usort( $open, function ( $a, $b ) { return strcmp( $b['datum'], $a['datum'] ); } );
    return $open;
}

/** Glyph voor de staat van een les in kalender en maandoverzicht. */
function arrahma_glyph( string $staat ): string {
    $naam = [ 'klaar' => 'klaar', 'deels' => 'deels', 'leeg' => 'leeg', 'geen' => 'leeg', 'toekomst' => 'toekomst', 'vervalt' => 'vervalt' ][ $staat ] ?? 'leeg';
    return '<svg class="arr-glyph" width="20" height="20" aria-hidden="true" focusable="false"><use href="#arr-g-' . $naam . '"/></svg>';
}

function arrahma_staat_label( array $v ): string {
    switch ( $v['staat'] ) {
        case 'klaar': return 'compleet';
        case 'deels': return $v['ingevuld'] . ' van ' . $v['totaal'] . ' ingevuld';
        case 'geen':  return 'geen leerlingen';
        default:      return 'niet ingevuld';
    }
}

// ── Scherm: inloggen ─────────────────────────────────────────

function arrahma_logo_url(): string {
    $uploads = wp_upload_dir();
    $pad     = trailingslashit( $uploads['basedir'] ) . ARRAHMA_LOGO_PAD;
    $url     = file_exists( $pad ) ? trailingslashit( $uploads['baseurl'] ) . ARRAHMA_LOGO_PAD : '';
    return (string) apply_filters( 'arrahma_docenten_logo_url', $url );
}

function arrahma_docenten_login( string $basis ): void {
    $logo = arrahma_logo_url();
    echo '<div class="arr-login"><div class="arr-login-kolom"><div class="arr-login-top">';
    echo $logo !== ''
        ? '<img src="' . esc_url( $logo ) . '" width="150" height="107" alt="Arrahma Almere Poort">'
        : '<strong class="arr-woordmerk">ARRAHMA</strong>';
    echo '<div><div class="arr-boven">Docenten</div><p>Log in om de aanwezigheid van je klas bij te houden.</p></div></div>';
    echo '<div class="arr-login-kaart">';
    wp_login_form( [
        'redirect'       => $basis,
        'label_username' => 'E-mailadres of gebruikersnaam',
        'label_password' => 'Wachtwoord',
        'label_remember' => 'Ingelogd blijven op deze telefoon',
        'label_log_in'   => 'Inloggen',
        'remember'       => true,
        'value_remember' => false,
    ] );
    echo '<a class="arr-linkje" href="' . esc_url( wp_lostpassword_url( $basis ) ) . '">Wachtwoord vergeten of nog geen wachtwoord?</a></div></div></div>';
}

// ── Scherm: mijn groepen ─────────────────────────────────────
// Eén lijst van groepen, per doelgroep in inklapbare secties, met per groep één regel en een badge
// (Vandaag / N open / ✓ bij). Bovenaan drie cijfers en filters (Alle · Niet ingevuld · Vandaag).

/** Hoofdgroep voor de secties: kinderen, broeders of zusters. */
function arrahma_slot_hoofdgroep( string $slot ): string {
    // Een eigen les vormt zijn eigen sectie; de sleutel is meteen de naam van die sectie.
    if ( arrahma_is_eigen_les( $slot ) ) return $slot;

    $groep = arrahma_groepen()[ $slot ] ?? null;
    if ( $groep ) {
        $categorie = (string) ( $groep['categorie'] ?? '' );
        if ( strpos( $categorie, 'broeders' ) === 0 ) return 'broeders';
        if ( strpos( $categorie, 'zusters' ) === 0 )  return 'zusters';
        return 'overig';
    }

    if ( arrahma_slot_is_kinderblok( $slot ) ) return 'kinderen';
    return 'overig';
}

/** "Zaterdag & zondag" → "za & zo". */
function arrahma_dag_kort( string $dag ): string {
    $kort = [ 'maandag' => 'ma', 'dinsdag' => 'di', 'woensdag' => 'wo', 'donderdag' => 'do', 'vrijdag' => 'vr', 'zaterdag' => 'za', 'zondag' => 'zo' ];
    return strtr( strtolower( $dag ), $kort );
}

/** Korte regeltitel binnen een sectie, bijv. "Klas A · ma & wo 15:30" of "17+ · Niveau 1 · zo 09:30". */
function arrahma_eenheid_regel( array $eenheid ): string {
    $slot  = $eenheid['slot'];
    $dt    = arrahma_slot_dag_tijd( $slot );
    $w     = arrahma_eenheid_weergave( $eenheid );
    $titel = explode( ' — ', $w['titel'] )[0];                  // "Niveau 1 — Alif Baa | Basis" → "Niveau 1"
    $wanneer = arrahma_dag_kort( $dt['dag'] ) . ' ' . arrahma_slot_tijden( $slot )['start'];
    $groep = arrahma_groepen()[ $slot ] ?? null;
    $leeftijd = $groep
        ? trim( str_replace( [ 'Broeders', 'Zusters' ], '', arrahma_category_short_label( (string) ( $groep['categorie'] ?? '' ) ) ) )
        : '';
    return implode( ' · ', array_filter( [ $leeftijd, $titel, $wanneer ] ) );
}

function arrahma_docenten_overzicht( string $basis, array $eenheden ): void {
    $user     = wp_get_current_user();
    $voornaam = $user->first_name !== '' ? $user->first_name : $user->display_name;
    $bestuur  = arrahma_is_bestuur();
    $vandaag  = arrahma_vandaag();
    if ( $bestuur ) $eenheden = arrahma_bestuur_eenheden(); // klassen i.p.v. het hele blok, zoals in het maandoverzicht

    // Per eenheid: leerlingen, les vandaag, open lessen en de volgende les.
    $open_per = [];
    foreach ( arrahma_open_lessen( $eenheden ) as $o ) $open_per[ $o['sleutel'] ][] = $o['datum'];
    $items = [];
    foreach ( $eenheden as $sleutel => $eenheid ) {
        $ids = arrahma_eenheid_ids( $eenheid );
        if ( ! $ids && $bestuur ) continue; // bestuur: lege groepen overslaan
        $les_vandaag = arrahma_is_lesdag( $eenheid['slot'], $vandaag );
        $open        = $open_per[ $sleutel ] ?? [];
        sort( $open );
        $items[] = [
            'sleutel'  => $sleutel,
            'eenheid'  => $eenheid,
            'aantal'   => count( $ids ),
            'vandaag'  => $les_vandaag,
            'open'     => $open,
            'volgende' => $les_vandaag ? $vandaag : arrahma_zoek_les( $eenheid['slot'], $vandaag, 1 ),
        ];
    }

    $n_vandaag = count( array_filter( $items, function ( $i ) { return $i['vandaag']; } ) );
    $n_open    = array_sum( array_map( function ( $i ) { return count( $i['open'] ); }, $items ) );
    $g_open    = count( array_filter( $items, function ( $i ) { return (bool) $i['open']; } ) );

    $na = '';
    if ( $items ) {
        $na .= '<div class="arr-samenvatting">'
            . '<div><strong>' . $n_vandaag . '</strong><span>' . ( $n_vandaag === 1 ? 'les' : 'lessen' ) . ' vandaag</span></div>'
            . '<div' . ( $n_open ? ' class="is-rood"' : '' ) . '><strong>' . $n_open . '</strong><span>niet ingevuld</span></div>'
            . '<div><strong>' . count( $items ) . '</strong><span>' . ( count( $items ) === 1 ? 'groep' : 'groepen' ) . '</span></div></div>';
    }
    // Beide knoppen in één groep: naast elkaar op de telefoon, rechts uitgelijnd op een breed scherm.
    $acties = '';
    if ( arrahma_mag_beheer() ) {
        $acties .= '<a class="arr-knop arr-knop-licht-op-donker" href="' . esc_url( arrahma_docenten_link( $basis, [ 'beheer' => 'overzicht' ] ) ) . '">' . arrahma_icoon( 'lijst', 18 ) . 'Beheer</a>';
    }
    if ( $bestuur ) {
        $acties .= '<a class="arr-knop arr-knop-licht-op-donker" href="' . esc_url( arrahma_docenten_link( $basis, [ 'bestuur' => 1 ] ) ) . '">' . arrahma_icoon( 'kal', 18 ) . 'Maandoverzicht</a>';
    }
    if ( $acties !== '' ) $na .= '<div class="arr-kop-acties">' . $acties . '</div>';

    arrahma_docenten_kop( [
        'boven'  => 'Assalamu alaykum, ' . $voornaam,
        'rechts' => '<a class="arr-terug arr-uitloggen" href="' . esc_url( wp_logout_url( $basis ) ) . '"'
            . ' onclick="return confirm(\'Uitloggen?\')">Uitloggen</a>',
        'titel'  => $bestuur ? 'Alle groepen' : 'Mijn groepen',
        'na'     => $na,
    ] );
    arrahma_docenten_melding();

    if ( ! $items ) {
        arrahma_docenten_leeg( 'link', 'Nog niet gekoppeld', 'Je account is klaar, maar het bestuur heeft je nog niet aan een klas gekoppeld.' );
        return;
    }

    // Volgorde binnen een sectie: vandaag, dan met open lessen, dan op volgende les.
    usort( $items, function ( $a, $b ) {
        if ( $a['vandaag'] !== $b['vandaag'] ) return $a['vandaag'] ? -1 : 1;
        if ( (bool) $a['open'] !== (bool) $b['open'] ) return $a['open'] ? -1 : 1;
        return strcmp( (string) $a['volgende'], (string) $b['volgende'] );
    } );
    // Drie vaste secties, en daarna één per eigen les die iets te tonen heeft.
    $secties = [ 'kinderen' => [], 'broeders' => [], 'zusters' => [] ];
    $namen   = [ 'kinderen' => 'Kinderen', 'broeders' => 'Broeders', 'zusters' => 'Zusters' ];
    foreach ( $items as $item ) {
        $slot    = $item['eenheid']['slot'];
        $sleutel = arrahma_slot_hoofdgroep( $slot );
        if ( ! isset( $secties[ $sleutel ] ) ) {
            $secties[ $sleutel ] = [];
            $namen[ $sleutel ]   = arrahma_slot_doelgroep( $slot );
        }
        $secties[ $sleutel ][] = $item;
    }
    $veel    = count( $items ) > 8;

    echo '<div class="arr-filters" role="group" aria-label="Filter groepen" id="arr-filters">'
        . '<button type="button" aria-pressed="true" data-f="alle">Alle</button>'
        . '<button type="button" aria-pressed="false" data-f="open" class="is-rood"' . ( $g_open ? '' : ' disabled' ) . '>Niet ingevuld · ' . $g_open . '</button>'
        . '<button type="button" aria-pressed="false" data-f="vandaag"' . ( $n_vandaag ? '' : ' disabled' ) . '>Vandaag · ' . $n_vandaag . '</button></div>';

    echo '<div class="arr-dg-lijst" id="arr-dg-lijst">';
    foreach ( $secties as $sleutel_sectie => $sectie ) {
        if ( ! $sectie ) continue;
        $s_open  = count( array_filter( $sectie, function ( $i ) { return (bool) $i['open']; } ) );
        $s_nu    = count( array_filter( $sectie, function ( $i ) { return $i['vandaag']; } ) );
        $uitklap = ! $veel || $s_open || $s_nu; // bij veel groepen: rustige secties dicht
        echo '<details class="arr-dg"' . ( $uitklap ? ' open' : '' ) . '><summary><b>' . esc_html( $namen[ $sleutel_sectie ] ?? '' ) . '</b><span>'
            . count( $sectie ) . ' ' . ( count( $sectie ) === 1 ? 'groep' : 'groepen' )
            . ( $s_open ? ' · <span class="arr-open-tel">' . $s_open . ' open</span>' : '' ) . '</span>' . arrahma_icoon( 'rechts', 18 ) . '</summary>';
        foreach ( $sectie as $item ) {
            if ( $item['vandaag'] ) {
                $url   = arrahma_docenten_link( $basis, [ 'eenheid' => $item['sleutel'], 'datum' => $vandaag ] );
                $badge = '<span class="arr-badge is-vandaag">Vandaag</span>';
            } elseif ( $item['open'] ) {
                $url   = arrahma_docenten_link( $basis, [ 'eenheid' => $item['sleutel'], 'datum' => $item['open'][0] ] ); // oudste open les
                $badge = '<span class="arr-badge is-open">' . count( $item['open'] ) . ' open</span>';
            } else {
                $url   = arrahma_docenten_link( $basis, [ 'eenheid' => $item['sleutel'] ] );
                $badge = $item['aantal'] ? '<span class="arr-badge is-ok">✓ bij</span>' : '<span class="arr-badge">leeg</span>';
            }
            $t        = arrahma_slot_tijden( $item['eenheid']['slot'] );
            $wanneer  = $item['vandaag'] ? 'vandaag ' . $t['start'] : ( $item['volgende'] ? date_i18n( 'D j M', strtotime( $item['volgende'] . ' 12:00:00' ) ) : 'geen les gepland' );
            $label    = arrahma_eenheid_regel( $item['eenheid'] ) . ' — ' . ( $item['vandaag'] ? 'les vandaag' : ( $item['open'] ? count( $item['open'] ) . ' les(sen) niet ingevuld' : 'alles ingevuld' ) );
            echo '<a class="arr-rij-g" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '"'
                . ( $item['open'] ? ' data-open="1"' : '' ) . ( $item['vandaag'] ? ' data-vandaag="1"' : '' ) . '>'
                . '<b>' . esc_html( arrahma_eenheid_regel( $item['eenheid'] ) ) . '</b>'
                . '<span class="arr-wanneer">' . esc_html( $wanneer ) . '</span>' . $badge . '</a>';
        }
        echo '</details>';
    }
    echo '</div>';
    ?>
    <script>
    (function () {
      var filters = document.getElementById('arr-filters'), lijst = document.getElementById('arr-dg-lijst');
      if (!filters || !lijst) return;
      filters.addEventListener('click', function (e) {
        var knop = e.target.closest('button');
        if (!knop || knop.disabled) return;
        filters.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b === knop)); });
        var f = knop.getAttribute('data-f');
        lijst.querySelectorAll('.arr-dg').forEach(function (dg) {
          var zicht = 0;
          dg.querySelectorAll('.arr-rij-g').forEach(function (r) {
            var toon = f === 'alle' || (f === 'open' && r.hasAttribute('data-open')) || (f === 'vandaag' && r.hasAttribute('data-vandaag'));
            r.hidden = !toon;
            if (toon) zicht++;
          });
          dg.hidden = !zicht;
          if (f !== 'alle') dg.open = true;
        });
      });
    })();
    </script>
    <?php
}

// ── Scherm: presentielijst ───────────────────────────────────

function arrahma_docenten_presentie( string $basis, string $sleutel ): void {
    $eenheid = arrahma_mag_eenheid( $sleutel );
    if ( ! $eenheid ) {
        arrahma_docenten_kop( [ 'boven' => 'Docenten', 'titel' => 'Groep niet gevonden', 'terug_url' => $basis, 'terug_label' => 'Groepen' ] );
        arrahma_docenten_leeg( 'link', 'Geen toegang tot deze groep', 'Deze groep bestaat niet of je bent er niet aan gekoppeld.', $basis, 'Naar mijn groepen' );
        return;
    }

    $slot    = $eenheid['slot'];
    $vandaag = arrahma_vandaag();
    $datum   = sanitize_text_field( wp_unslash( $_GET['datum'] ?? '' ) );
    if ( ! arrahma_geldige_datum( $datum ) ) $datum = arrahma_standaard_lesdatum( $slot );

    $w        = arrahma_eenheid_weergave( $eenheid );
    $info     = arrahma_lesdag_info( $slot, $datum );
    $vorige   = arrahma_zoek_les( $slot, $datum, -1 );
    $volgende = arrahma_zoek_les( $slot, $datum, 1 );
    $link     = function ( string $d ) use ( $basis, $sleutel ) { return arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel, 'datum' => $d ] ); };

    // Vooruit stappen mag tot de afmeldhorizon: op een komende les kun je leerlingen alvast afmelden.
    $vooruit  = ( $datum > $vandaag );
    $horizon  = arrahma_verschuif_datum( $vandaag, ARRAHMA_AFMELD_DAGEN );

    $nav = '<div class="arr-datumnav">'
        . ( $vorige ? '<a class="arr-rond" href="' . esc_url( $link( $vorige ) ) . '" aria-label="Vorige les: ' . esc_attr( arrahma_datum_lang( $vorige ) ) . '">' . arrahma_icoon( 'links', 20 ) . '</a>' : '<span class="arr-rond is-uit" aria-hidden="true">' . arrahma_icoon( 'links', 20 ) . '</span>' )
        . '<div class="arr-datum"><strong>' . esc_html( arrahma_datum_titel( $datum ) ) . '</strong><small>' . esc_html( substr( $datum, 0, 4 ) )
        . ( $datum === $vandaag ? ' <span class="arr-pill">Vandaag</span>' : '' ) . '</small></div>'
        . ( $volgende && $volgende <= $horizon ? '<a class="arr-rond" href="' . esc_url( $link( $volgende ) ) . '" aria-label="Volgende les: ' . esc_attr( arrahma_datum_lang( $volgende ) ) . '">' . arrahma_icoon( 'rechts', 20 ) . '</a>' : '<span class="arr-rond is-uit" aria-hidden="true">' . arrahma_icoon( 'rechts', 20 ) . '</span>' )
        . '</div>';

    arrahma_docenten_kop( [
        'boven'       => $w['boven'],
        'titel'       => $w['titel'],
        'sub'         => $w['sub'],
        'terug_url'   => $basis,
        'terug_label' => 'Groepen',
        'na'          => arrahma_docenten_wissel( $basis, $sleutel, 'lijst', $datum ) . $nav . arrahma_docenten_klasknop( $basis, $eenheid ),
    ] );

    if ( ! $info['les'] ) {
        $soort = arrahma_dag_soort( $slot, $datum );
        $naar  = $volgende ?: $vorige;
        arrahma_docenten_leeg(
            $soort['soort'] === 'vakantie' ? 'zon' : 'klok',
            $soort['soort'] === 'vakantie' ? $soort['vakantie'] : ( $soort['soort'] === 'vervalt' ? 'Deze les vervalt' : 'Geen les op deze dag' ),
            $info['reden'] . ( $naar ? ' De ' . ( $naar === $volgende ? 'volgende' : 'vorige' ) . ' les is ' . arrahma_datum_lang( $naar ) . '.' : '' ),
            $naar ? $link( $naar ) : '', $naar ? 'Naar ' . date_i18n( 'j F', strtotime( $naar . ' 12:00:00' ) ) : ''
        );
        return;
    }
    if ( $datum > $horizon ) {
        arrahma_docenten_leeg( 'klok', 'Te ver vooruit', arrahma_datum_titel( $datum ) . ' ligt verder dan '
            . (int) ARRAHMA_AFMELD_DAGEN . ' dagen vooruit. Zo ver kun je nog niet afmelden.',
            $link( arrahma_standaard_lesdatum( $slot ) ), 'Naar de laatste les' );
        return;
    }

    $secties = arrahma_eenheid_secties( $eenheid );
    if ( ! arrahma_aantal_in_secties( $secties ) ) {
        arrahma_docenten_leeg( 'link', 'Nog geen leerlingen', 'Er zitten nog geen leerlingen in deze groep. Het bestuur deelt ze in.' );
        return;
    }

    arrahma_docenten_melding();
    $gezet     = arrahma_aanwezigheid_op( $slot, $datum );
    $statussen = arrahma_aanwezig_statussen();
    // Op de lesdag zelf laten zien wie zich van tevoren had afgemeld; vooruit is dat vanzelfsprekend.
    $vooraf    = $vooruit ? [] : arrahma_vooraf_afgemeld_op( $slot, $datum );

    if ( $vooruit ) {
        echo '<div class="arr-melding arr-vooruit" role="status">Deze les is nog niet geweest. Je kunt leerlingen alvast '
            . '<strong>afmelden</strong>; de rest vul je op de lesdag zelf in.</div>';
    }

    echo '<div class="arr-voortgang"><div class="arr-voortgang-rij"><span id="arr-teller"></span><span id="arr-open" class="arr-muted"></span></div>'
        . ( $vooruit ? '' : '<div class="arr-balk"><i id="arr-balk"></i></div>' )
        . '<div class="arr-telling" id="arr-telling"></div></div>';
    echo '<div class="arr-kies-balk"><label class="arr-kies-alles"><input type="checkbox" id="arr-alles"> Alles selecteren</label>'
        . '<span class="arr-sub" id="arr-kies-tel"></span></div>';
    echo '<div class="arr-st-legenda" aria-hidden="true"><span></span><span>Leerling</span><span>Aanw.</span><span>Laat</span><span>Afgem.</span><span>Afw.</span></div>';
    echo '<div id="arr-presentie" class="arr-presentie" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="'
        . esc_attr( wp_create_nonce( 'arrahma_aanwezigheid' ) ) . '" data-datum="' . esc_attr( $datum ) . '"'
        . ' data-eenheid="' . esc_attr( $sleutel ) . '"'
        . ( $vooruit ? ' data-vooruit="1"' : '' ) . '>';

    foreach ( $secties as $sectie ) {
        if ( $sectie['titel'] !== '' ) echo '<h3 class="arr-sectie">' . esc_html( $sectie['titel'] ) . '</h3>';
        if ( ! $sectie['rijen'] ) echo '<p class="arr-sub arr-rij-leeg">Nog geen leerlingen in deze klas.</p>';
        foreach ( $sectie['rijen'] as $rij ) {
            $naam   = trim( $rij->voornaam . ' ' . $rij->achternaam );
            $huidig = $gezet[ (int) $rij->id ] ?? '';
            $detail = arrahma_docenten_link( $basis, [ 'leerling' => (int) $rij->id, 'eenheid' => $sleutel ] );
            echo '<div class="arr-rij" data-id="' . (int) $rij->id . '" data-status="' . esc_attr( $huidig ) . '"'
                . ( in_array( (int) $rij->id, $vooraf, true ) ? ' data-vooraf="1"' : '' ) . '>'
                . '<label class="arr-kies"><input type="checkbox" class="arr-kies-box" aria-label="Selecteer ' . esc_attr( $naam ) . '"></label>'
                . '<div class="arr-naam"><a href="' . esc_url( $detail ) . '">' . esc_html( $naam ) . '</a><small></small></div>'
                . '<div class="arr-st" role="group" aria-label="Aanwezigheid ' . esc_attr( $naam ) . '">';
            foreach ( $statussen as $waarde => $label ) {
                // Vooruit is alleen afmelden eerlijk; de rest staat uit met de reden erbij.
                $uit = $vooruit && $waarde !== 'afgemeld';
                echo '<button type="button" data-s="' . esc_attr( $waarde ) . '" aria-label="' . esc_attr( $label ) . '" aria-pressed="'
                    . ( $huidig === $waarde ? 'true' : 'false' ) . '"'
                    . ( $uit ? ' disabled title="Deze les is nog niet geweest — alleen afmelden kan vooruit"' : '' ) . '>'
                    . arrahma_icoon( $waarde, 18 ) . '<span class="arr-st-tekst">' . esc_html( $label ) . '</span></button>';
            }
            echo '</div></div>';
        }
    }
    echo '</div>';
    echo '<div class="arr-actiebalk" id="arr-actiebalk"><span class="arr-opgeslagen" id="arr-opgeslagen" aria-live="polite">' . arrahma_icoon( 'wolk', 16 ) . '<span>Alles opgeslagen</span></span>'
        . '<div class="arr-bulk" id="arr-bulk" hidden role="region" aria-label="Meerdere leerlingen tegelijk">'
        . '<div class="arr-bulk-kop"><strong id="arr-bulk-tel">0 geselecteerd</strong>'
        . '<button type="button" class="arr-bulk-wis" id="arr-bulk-wis">Selectie wissen</button></div><div class="arr-bulk-knoppen">';
    foreach ( $statussen as $waarde => $label ) {
        if ( $vooruit && $waarde !== 'afgemeld' ) continue;   // zie de knoppen per regel hierboven
        echo '<button type="button" class="arr-bulk-knop" data-s="' . esc_attr( $waarde ) . '">' . arrahma_icoon( $waarde, 16 ) . esc_html( $label ) . '</button>';
    }
    echo '<button type="button" class="arr-bulk-knop is-leeg" data-s="">Leegmaken</button></div></div></div>';
    arrahma_docenten_presentie_js();
}

function arrahma_docenten_presentie_js(): void {
    $labels = wp_json_encode( arrahma_aanwezig_statussen() );
    ?>
    <script>
    (function () {
      var root = document.getElementById('arr-presentie');
      if (!root) return;
      var LABEL = <?= $labels ?>, ORDE = Object.keys(LABEL);
      var url = root.getAttribute('data-ajax'), nonce = root.getAttribute('data-nonce'), datum = root.getAttribute('data-datum');
      // De server leidt het rooster hieruit af, niet uit de leerling: die kan meerdere lessen volgen.
      var eenheid = root.getAttribute('data-eenheid') || '';
      var vooruit = root.getAttribute('data-vooruit') === '1';   // komende les: alleen afmelden
      var rijen = Array.prototype.slice.call(root.querySelectorAll('.arr-rij'));
      var bezig = 0, mislukt = 0;

      function icoon(s) { return '<svg class="arr-i" width="13" height="13" aria-hidden="true"><use href="#arr-i-' + s + '"/></svg>'; }
      function label(rij, fout) {
        var s = rij.getAttribute('data-status'), sm = rij.querySelector('small');
        sm.className = fout ? 'is-fout' : (s ? 't-' + s : 'is-leeg');
        // Was de afmelding vóór de lesdag vastgelegd, dan zegt de regel dat erbij — tot iemand
        // de status vandaag aanpast, want dan klopt "vooraf" niet meer.
        var vooraf = rij.getAttribute('data-vooraf') === '1' && s === 'afgemeld';
        sm.textContent = fout || (s ? (vooraf ? LABEL[s] + ' — vooraf' : LABEL[s]) : 'Nog niet ingevuld');
      }
      function tel() {
        var n = 0, per = {};
        rijen.forEach(function (r) { var s = r.getAttribute('data-status'); if (s) { n++; per[s] = (per[s] || 0) + 1; } });
        if (vooruit) {
          // Een komende les kent geen "ingevuld": er valt niets op te nemen, alleen af te melden.
          var afg = per.afgemeld || 0;
          document.getElementById('arr-teller').innerHTML = '<b>' + afg + '</b> van <b>' + rijen.length + '</b> afgemeld';
          document.getElementById('arr-open').textContent = '';
        } else {
          document.getElementById('arr-teller').innerHTML = '<b>' + n + '</b> van <b>' + rijen.length + '</b> ingevuld';
          document.getElementById('arr-open').textContent = rijen.length - n ? (rijen.length - n) + ' open' : 'compleet';
          document.getElementById('arr-balk').style.width = Math.round(n / Math.max(rijen.length, 1) * 100) + '%';
        }
        document.getElementById('arr-telling').innerHTML = ORDE.filter(function (s) { return per[s]; }).map(function (s) {
          return '<span class="arr-chip c-' + s + '">' + icoon(s) + per[s] + ' ' + LABEL[s].toLowerCase() + '</span>';
        }).join('');
      }
      function melding() {
        var el = document.getElementById('arr-opgeslagen'), tekst = el.querySelector('span');
        el.className = 'arr-opgeslagen' + (mislukt ? ' is-fout' : '');
        tekst.textContent = bezig ? 'Opslaan…' : (mislukt ? 'Niet alles opgeslagen' : 'Alles opgeslagen');
      }
      function toon(rij, status) {
        rij.setAttribute('data-status', status);
        Array.prototype.forEach.call(rij.querySelectorAll('.arr-st button'), function (b) {
          b.setAttribute('aria-pressed', b.getAttribute('data-s') === status ? 'true' : 'false');
        });
        label(rij, ''); tel();
      }
      function fout(bericht) { var e = new Error(bericht); e.eigen = true; return e; }

      function opslaan(rij, status) {
        var vorige = rij.getAttribute('data-status') || '';
        // Wie de status nu aanpast, maakt er een beslissing van vandaag van: "vooraf" vervalt.
        rij.removeAttribute('data-vooraf');
        if (rij.classList.contains('is-fout')) { rij.classList.remove('is-fout'); mislukt = Math.max(0, mislukt - 1); }
        toon(rij, status);
        rij.classList.add('is-bezig'); bezig++; melding();

        var fd = new FormData();
        fd.append('action', 'arrahma_aanwezigheid');
        fd.append('nonce', nonce);
        fd.append('inschrijving_id', rij.getAttribute('data-id'));
        fd.append('datum', datum);
        fd.append('eenheid', eenheid);
        fd.append('status', status);

        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) {
            return r.json().catch(function () {
              throw fout(r.status === 400 || r.status === 403
                ? 'Je sessie is verlopen. Herlaad de pagina.'
                : 'Opslaan mislukt. Tik opnieuw.');
            });
          })
          .then(function (res) {
            if (!res || !res.success) throw fout(res && res.data && res.data.bericht ? res.data.bericht : 'Opslaan mislukt. Tik opnieuw.');
          })
          .catch(function (e) {
            toon(rij, vorige);
            rij.classList.add('is-fout'); mislukt++;
            label(rij, e && e.eigen ? e.message : 'Geen verbinding — niet opgeslagen. Tik opnieuw.');
          })
          .then(function () { rij.classList.remove('is-bezig'); bezig--; melding(); });
      }

      root.addEventListener('click', function (ev) {
        var knop = ev.target.closest('.arr-st button');
        if (!knop || !root.contains(knop)) return;
        var rij = knop.closest('.arr-rij');
        if (rij.classList.contains('is-bezig')) return;
        // Nog eens tikken op de gekozen status wist hem weer.
        opslaan(rij, knop.getAttribute('aria-pressed') === 'true' ? '' : knop.getAttribute('data-s'));
      });

      // ── Selectie: vinkje per leerling, "Alles selecteren" en een bulkbalk onderaan
      var alles = document.getElementById('arr-alles');
      var bulk = document.getElementById('arr-bulk');
      var bulkTel = document.getElementById('arr-bulk-tel');
      var kiesTel = document.getElementById('arr-kies-tel');
      function vakje(rij) { return rij.querySelector('.arr-kies-box'); }
      function gekozen() { return rijen.filter(function (r) { return vakje(r) && vakje(r).checked; }); }

      function toonSelectie() {
        var n = gekozen().length;
        bulk.hidden = n === 0;
        document.getElementById('arr-actiebalk').classList.toggle('is-bulk', n > 0);
        bulkTel.textContent = n + ' geselecteerd';
        kiesTel.textContent = n ? n + ' van ' + rijen.length + ' geselecteerd' : '';
        alles.checked = n > 0 && n === rijen.length;
        alles.indeterminate = n > 0 && n < rijen.length;
      }

      root.addEventListener('change', function (ev) {
        if (ev.target.classList.contains('arr-kies-box')) toonSelectie();
      });
      alles.addEventListener('change', function () {
        rijen.forEach(function (r) { if (vakje(r)) vakje(r).checked = alles.checked; });
        toonSelectie();
      });
      document.getElementById('arr-bulk-wis').addEventListener('click', function () {
        rijen.forEach(function (r) { if (vakje(r)) vakje(r).checked = false; });
        toonSelectie();
      });

      bulk.addEventListener('click', function (ev) {
        var knop = ev.target.closest('.arr-bulk-knop');
        if (!knop) return;
        var keuze = gekozen();
        if (!keuze.length) return;
        var status = knop.getAttribute('data-s');
        var knoppen = bulk.querySelectorAll('button');
        knoppen.forEach(function (k) { k.disabled = true; });
        keuze.reduce(function (p, r) { return p.then(function () { return opslaan(r, status); }); }, Promise.resolve())
          .then(function () {
            knoppen.forEach(function (k) { k.disabled = false; });
            keuze.forEach(function (r) { if (vakje(r)) vakje(r).checked = false; });
            toonSelectie();
          });
      });

      toonSelectie();

      rijen.forEach(function (r) { label(r, ''); });
      tel(); melding();
    })();
    </script>
    <?php
}

// ── Scherm: klassen beheren (coördinator of bestuur, binnen /docenten) ──

add_action( 'template_redirect', 'arrahma_verwerk_beheer_post' );

/** Verwerkt de klasformulieren van /docenten; dezelfde regels als de beheerpagina in wp-admin. */
function arrahma_verwerk_beheer_post(): void {
    if ( empty( $_POST['arrahma_beheer_actie'] ) || ! is_user_logged_in() ) return;

    $actie = sanitize_key( wp_unslash( $_POST['arrahma_beheer_actie'] ) );
    $slot  = sanitize_key( wp_unslash( $_POST['slot'] ?? '' ) );
    $basis = get_permalink( get_queried_object_id() ) ?: arrahma_docenten_url();
    $naar  = sanitize_key( wp_unslash( $_POST['terug'] ?? '' ) ) === 'leerlingen' ? 'leerlingen' : 'klassen';
    $van   = sanitize_key( wp_unslash( $_POST['van'] ?? '' ) ) === 'beheer' ? 'beheer' : '';
    $terug = arrahma_docenten_link( $basis, [ 'beheer' => $naar, 'slot' => $slot, 'van' => $van ] );
    $nonce = sanitize_text_field( wp_unslash( $_POST['_arrahma_nonce'] ?? '' ) );

    if ( ! arrahma_mag_klassen( $slot ) ) {
        $melding = [ false, 'Je mag de klassen van deze groep niet beheren.' ];
    } elseif ( ! wp_verify_nonce( $nonce, 'arrahma_beheer_' . $slot ) ) {
        $melding = [ false, 'De pagina was verlopen. Probeer het opnieuw.' ];
    } elseif ( ! in_array( $actie, [ 'klas_toevoegen', 'klas_hernoemen', 'klas_verwijderen', 'indeling_opslaan', 'indeling_bulk', 'rooster_bulk' ], true ) ) {
        $melding = [ false, 'Onbekende actie.' ];
    } else {
        // Een coördinator mag alleen klassen van zijn eigen blok raken.
        $klas = sanitize_key( wp_unslash( $_POST['klas'] ?? '' ) );
        $melding = ( $klas !== '' && ! isset( arrahma_klassen_van_slot( $slot )[ $klas ] ) )
            ? [ false, 'Deze klas hoort niet bij deze groep.' ]
            : arrahma_klassen_actie( $actie );
    }

    set_transient( 'arrahma_beheer_melding_' . get_current_user_id(), $melding, 60 );
    wp_safe_redirect( $terug );
    exit;
}

function arrahma_docenten_klassen( string $basis, string $slot ): void {
    if ( ! isset( arrahma_roster_labels()[ $slot ] ) || ! arrahma_mag_klassen( $slot ) ) {
        arrahma_docenten_kop( [ 'boven' => 'Klassen', 'titel' => 'Geen toegang', 'terug_url' => $basis, 'terug_label' => 'Groepen' ] );
        arrahma_docenten_leeg( 'link', 'Klassen beheren kan hier niet', 'Deze groep bestaat niet, of je account mag de klassen ervan niet beheren. Vraag het bestuur om coördinatorrechten.', $basis, 'Naar mijn groepen' );
        return;
    }

    $klassen    = arrahma_klassen_van_slot( $slot );
    $leerlingen = arrahma_leerlingen_van_slot( $slot );
    $herkomst   = sanitize_key( wp_unslash( $_GET['van'] ?? '' ) ) === 'beheer' ? 'beheer' : '';
    $velden     = function ( string $actie ) use ( $slot, $herkomst ) {
        return '<input type="hidden" name="arrahma_beheer_actie" value="' . esc_attr( $actie ) . '">'
            . '<input type="hidden" name="slot" value="' . esc_attr( $slot ) . '">'
            . ( $herkomst !== '' ? '<input type="hidden" name="van" value="' . esc_attr( $herkomst ) . '">' : '' )
            . '<input type="hidden" name="_arrahma_nonce" value="' . esc_attr( wp_create_nonce( 'arrahma_beheer_' . $slot ) ) . '">';
    };

    // Het klassenscherm hangt onder de groep én onder Beheer; de terugknop volgt waar je vandaan kwam.
    $van = sanitize_key( wp_unslash( $_GET['van'] ?? '' ) ) === 'beheer' ? 'beheer' : '';
    arrahma_docenten_kop( [
        'boven'       => arrahma_slot_doelgroep( $slot ),
        'titel'       => 'Klassen',
        'sub'         => arrahma_roster_label( $slot ) . ' · ' . count( $leerlingen ) . ' leerlingen',
        'terug_url'   => $van === 'beheer'
            ? arrahma_docenten_link( $basis, [ 'beheer' => 'overzicht' ] )
            : arrahma_docenten_link( $basis, [ 'eenheid' => $slot ] ),
        'terug_label' => $van === 'beheer' ? 'Beheer' : 'Groep',
    ] );

    $sleutel_melding = 'arrahma_beheer_melding_' . get_current_user_id();
    $melding         = get_transient( $sleutel_melding );
    if ( is_array( $melding ) ) {
        delete_transient( $sleutel_melding );
        echo '<div class="arr-melding' . ( $melding[0] ? ' is-ok' : '' ) . '" role="status">' . esc_html( $melding[1] ) . '</div>';
    }

    echo '<div class="arr-inhoud">';
    echo '<section class="arr-kaart"><h3 class="arr-kaart-kop">Klassen in dit blok</h3>';
    if ( ! $klassen ) {
        echo '<p class="arr-sub">Nog geen klassen. Zonder klassen is het hele blok één klas; maak klassen aan zodra meerdere docenten dit blok verdelen.</p>';
    }
    foreach ( $klassen as $id => $naam ) {
        $aantal = count( array_filter( $leerlingen, function ( $r ) use ( $id ) { return (string) $r->klas === $id; } ) );
        echo '<div class="arr-klasrij">'
            . '<form method="post" class="arr-klas-naam">' . $velden( 'klas_hernoemen' )
            . '<input type="hidden" name="klas" value="' . esc_attr( $id ) . '">'
            . '<label class="arr-sr" for="arr-klas-' . esc_attr( $id ) . '">Naam van de klas</label>'
            . '<input id="arr-klas-' . esc_attr( $id ) . '" type="text" name="naam" value="' . esc_attr( $naam ) . '" maxlength="' . ARRAHMA_KLASNAAM_MAX . '" required>'
            . '<button type="submit" class="arr-knop arr-knop-rand arr-knop-klein">Naam opslaan</button></form>'
            . '<span class="arr-badge">' . (int) $aantal . ' lln</span>'
            . '<form method="post" onsubmit="return confirm(\'Klas verwijderen? De leerlingen komen bij Nog niet in een klas te staan; de aanwezigheid blijft bewaard.\')">' . $velden( 'klas_verwijderen' )
            . '<input type="hidden" name="klas" value="' . esc_attr( $id ) . '">'
            . '<button type="submit" class="arr-knop arr-knop-gevaar arr-knop-klein">Verwijderen</button></form></div>';
    }
    echo '<form method="post" class="arr-klas-nieuw">' . $velden( 'klas_toevoegen' )
        . '<label class="arr-sr" for="arr-klas-nieuw">Naam van de nieuwe klas</label>'
        . '<input id="arr-klas-nieuw" type="text" name="naam" placeholder="Bijv. Klas A" maxlength="' . ARRAHMA_KLASNAAM_MAX . '" required>'
        . '<button type="submit" class="arr-knop arr-knop-goud arr-knop-klein">Klas toevoegen</button></form></section>';

    if ( $klassen && $leerlingen ) {
        // Zelfde patroon als de presentielijst: aanvinken en onderaan in één keer in een klas zetten.
        $per_klas = [ '' => 0 ];
        foreach ( $klassen as $id => $naam ) $per_klas[ $id ] = 0;
        foreach ( $leerlingen as $rij ) {
            $k = isset( $klassen[ (string) $rij->klas ] ) ? (string) $rij->klas : '';
            $per_klas[ $k ]++;
        }

        echo '<section class="arr-kaart"><h3 class="arr-kaart-kop">Leerlingen indelen</h3>';
        echo '<div class="arr-filters" role="group" aria-label="Filter leerlingen" id="arr-klas-filters">'
            . '<button type="button" aria-pressed="true" data-f="alle">Alle · ' . count( $leerlingen ) . '</button>'
            . '<button type="button" aria-pressed="false" class="is-rood" data-f="geen"' . ( $per_klas[''] ? '' : ' disabled' ) . '>Nog niet ingedeeld · ' . (int) $per_klas[''] . '</button>';
        foreach ( $klassen as $id => $naam ) {
            echo '<button type="button" aria-pressed="false" data-f="' . esc_attr( $id ) . '">' . esc_html( $naam ) . ' · ' . (int) $per_klas[ $id ] . '</button>';
        }
        echo '</div>';

        echo '<form method="post" id="arr-indeling">' . $velden( 'indeling_bulk' )
            . '<div class="arr-kies-balk"><label class="arr-kies-alles"><input type="checkbox" id="arr-klas-alles"> Alles selecteren</label>'
            . '<span class="arr-sub" id="arr-klas-tel"></span></div><div id="arr-klas-lijst">';
        foreach ( $leerlingen as $rij ) {
            $naam   = trim( $rij->voornaam . ' ' . $rij->achternaam );
            $huidig = isset( $klassen[ (string) $rij->klas ] ) ? (string) $rij->klas : '';
            echo '<label class="arr-lrij" data-klas="' . esc_attr( $huidig !== '' ? $huidig : 'geen' ) . '">'
                . '<span class="arr-kies"><input type="checkbox" name="leerlingen[]" value="' . (int) $rij->id . '" aria-label="Selecteer ' . esc_attr( $naam ) . '"></span>'
                . '<span class="arr-lnaam"><b>' . esc_html( $naam ) . '</b><span>'
                . esc_html( (string) $rij->niveau !== '' ? arrahma_niveau_label( (string) $rij->niveau ) : '' ) . '</span></span>'
                . '<span class="arr-badge' . ( $huidig !== '' ? ' is-ok' : ' is-open' ) . '" title="' . esc_attr( $huidig !== '' ? $klassen[ $huidig ] : 'Geen klas' ) . '">'
                . esc_html( $huidig !== '' ? $klassen[ $huidig ] : 'Geen klas' ) . '</span></label>';
        }
        echo '</div>';

        // Eén keuzelijst in plaats van een knop per klas: zo blijft de balk even groot bij 2 of bij 20 klassen.
        echo '<div class="arr-bulk arr-klas-bulk" id="arr-klas-bulk" role="region" aria-label="Meerdere leerlingen tegelijk">'
            . '<div class="arr-bulk-kop"><strong id="arr-klas-bulk-tel">0 geselecteerd</strong>'
            . '<button type="button" class="arr-bulk-wis" id="arr-klas-wis">Selectie wissen</button></div>'
            . '<div class="arr-bulk-actie"><label class="arr-sr" for="arr-doel">Verplaatsen naar</label>'
            . '<select id="arr-doel" name="doel"><option value="" selected>Verplaatsen naar…</option>';
        foreach ( $klassen as $id => $naam ) {
            echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $naam ) . '</option>';
        }
        echo '<option value="__geen">Uit de klas halen</option></select>'
            . '<button type="submit" class="arr-bulk-knop is-primair" id="arr-klas-doen" disabled>Verplaatsen</button>'
            . '</div></div></form></section>';
        arrahma_docenten_klassen_js();
    }

    echo '<p class="arr-sub">Docenten koppelen aan een klas doet het bestuur in wp-admin, onder <em>Inschrijvingen → Klassen &amp; docenten</em>.</p></div>';
    arrahma_docenten_formulier_js();
}

/** Voorkomt dat een dubbele tik op een knop het formulier twee keer verstuurt (en zo twee klassen maakt). */
function arrahma_docenten_formulier_js(): void {
    ?>
    <script>
    document.addEventListener('submit', function (ev) {
      var f = ev.target;
      if (ev.defaultPrevented || !f.querySelector || !f.querySelector('[name="arrahma_beheer_actie"]')) return;
      if (f.getAttribute('data-bezig')) { ev.preventDefault(); return; }
      f.setAttribute('data-bezig', '1');
      var knop = f.querySelector('button[type=submit], button:not([type])');
      if (knop) setTimeout(function () { knop.disabled = true; }, 0);   // pas uitschakelen nadat de POST vertrokken is
    });
    </script>
    <?php
}

/** Selectie en filters op het klassenscherm; zonder JavaScript blijft alles zichtbaar en werkt het formulier gewoon. */
function arrahma_docenten_klassen_js(): void {
    ?>
    <script>
    (function () {
      var lijst = document.getElementById('arr-klas-lijst');
      var balk = document.getElementById('arr-klas-bulk');
      if (!lijst || !balk) return;
      var alles = document.getElementById('arr-klas-alles');
      var tel = document.getElementById('arr-klas-tel');
      var bulkTel = document.getElementById('arr-klas-bulk-tel');
      var vakjes = Array.prototype.slice.call(lijst.querySelectorAll('input[type=checkbox]'));

      function zichtbaar() { return vakjes.filter(function (v) { return !v.closest('.arr-lrij').hidden; }); }
      function ververs() {
        var zicht = zichtbaar();
        var n = zicht.filter(function (v) { return v.checked; }).length;
        balk.hidden = n === 0;
        bulkTel.textContent = n + ' geselecteerd';
        tel.textContent = n ? n + ' van ' + zicht.length + ' geselecteerd' : zicht.length + ' leerlingen';
        alles.checked = n > 0 && n === zicht.length;
        alles.indeterminate = n > 0 && n < zicht.length;
      }

      var doel = document.getElementById('arr-doel');
      var doen = document.getElementById('arr-klas-doen');
      function knopStand() { doen.disabled = !doel.value; }
      doel.addEventListener('change', knopStand);
      knopStand();

      lijst.addEventListener('change', ververs);
      alles.addEventListener('change', function () {
        zichtbaar().forEach(function (v) { v.checked = alles.checked; });
        ververs();
      });
      document.getElementById('arr-klas-wis').addEventListener('click', function () {
        vakjes.forEach(function (v) { v.checked = false; });
        ververs();
      });

      var filters = document.getElementById('arr-klas-filters');
      if (filters) filters.addEventListener('click', function (ev) {
        var knop = ev.target.closest('button');
        if (!knop || knop.disabled) return;
        filters.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b === knop)); });
        var f = knop.getAttribute('data-f');
        lijst.querySelectorAll('.arr-lrij').forEach(function (rij) {
          var toon = f === 'alle' || rij.getAttribute('data-klas') === f;
          rij.hidden = !toon;
          if (!toon) rij.querySelector('input').checked = false;   // verborgen leerlingen niet stiekem meesturen
        });
        ververs();
      });

      ververs();
    })();
    </script>
    <?php
}


// ── Zoeken op naam ───────────────────────────────────────────
// Vanaf elk scherm bereikbaar: de kop heeft een zoekveld (desktop) of een loepje (telefoon).

define( 'ARRAHMA_ZOEK_MIN',  2 );    // korter zoeken levert de halve ledenlijst op
define( 'ARRAHMA_ZOEK_MAX', 50 );    // meer resultaten dan dit is geen zoeken meer maar bladeren

/**
 * Leerlingen die op naam matchen én die deze gebruiker mag zien.
 * We halen ruim op en filteren daarna met arrahma_mag_leerling(); dat houdt de rechtenregels
 * op één plek en de aantallen zijn klein genoeg om dat te mogen doen.
 */
function arrahma_zoek_leerlingen( string $term ): array {
    global $wpdb;
    $term = trim( $term );
    if ( function_exists( 'mb_strlen' ) ? mb_strlen( $term ) < ARRAHMA_ZOEK_MIN : strlen( $term ) < ARRAHMA_ZOEK_MIN ) {
        return [];
    }

    $table = $wpdb->prefix . ARRAHMA_TABLE;
    $like  = '%' . $wpdb->esc_like( $term ) . '%';
    $rijen = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$table}
          WHERE voornaam LIKE %s OR achternaam LIKE %s OR CONCAT(voornaam, ' ', achternaam) LIKE %s
          ORDER BY voornaam, achternaam
          LIMIT %d",
        $like, $like, $like, ARRAHMA_ZOEK_MAX * 4
    ) );

    $uit = [];
    foreach ( $rijen as $rij ) {
        if ( ! arrahma_mag_leerling( $rij ) ) continue;
        $uit[] = $rij;
        if ( count( $uit ) >= ARRAHMA_ZOEK_MAX ) break;
    }
    return $uit;
}

/** Waar een leerling les heeft: [ sleutel, titel ] — zijn klas, of anders zijn blok. */
function arrahma_leerling_eenheid( $rij ): array {
    $slot    = (string) ( $rij->rooster ?? '' );
    $klas_id = (string) ( $rij->klas ?? '' );
    $klassen = arrahma_klassen_van_slot( $slot );
    if ( $klas_id !== '' && isset( $klassen[ $klas_id ] ) ) {
        return [ 'sleutel' => $klas_id, 'titel' => $klassen[ $klas_id ], 'klas' => true ];
    }
    return [ 'sleutel' => $slot, 'titel' => $slot !== '' ? arrahma_roster_label( $slot ) : 'Nog geen groep', 'klas' => false ];
}

/** Zoekveld in de kop; op de telefoon alleen een loepje dat naar het zoekscherm gaat. */
function arrahma_docenten_zoekveld( string $basis, string $term = '' ): string {
    $verborgen = '';
    $vraag     = wp_parse_url( $basis, PHP_URL_QUERY );
    if ( $vraag ) {
        parse_str( $vraag, $args );
        foreach ( $args as $naam => $waarde ) {
            if ( $naam === 'zoek' || ! is_scalar( $waarde ) ) continue;
            $verborgen .= '<input type="hidden" name="' . esc_attr( $naam ) . '" value="' . esc_attr( (string) $waarde ) . '">';
        }
    }
    $doel = strtok( $basis, '?' );

    return '<a class="arr-zoekknop" href="' . esc_url( arrahma_docenten_link( $basis, [ 'zoek' => ' ' ] ) ) . '" aria-label="Zoek een leerling">'
        . arrahma_icoon( 'zoek', 18 ) . '</a>'
        . '<form class="arr-zoekkop" method="get" action="' . esc_url( $doel ) . '" role="search">' . $verborgen
        . '<label class="arr-sr" for="arr-zoekkop">Zoek een leerling</label>'
        . arrahma_icoon( 'zoek', 16 )
        . '<input type="search" id="arr-zoekkop" name="zoek" value="' . esc_attr( $term ) . '" placeholder="Zoek een leerling…" autocomplete="off">'
        . '</form>';
}

/** De resultaatregels; gedeeld door het zoekscherm en de overlay, zodat ze nooit uit elkaar lopen. */
function arrahma_zoek_rijen_html( array $rijen, string $basis ): string {
    $html = '<section class="arr-kaart arr-zoeklijst" role="listbox" aria-label="Zoekresultaten">';
    foreach ( $rijen as $i => $rij ) {
        $naam    = trim( $rij->voornaam . ' ' . $rij->achternaam );
        // Alle lessen van de leerling; inactief alleen als hij nergens meer actief is.
        $lessen  = arrahma_leerling_eenheden( (int) $rij->id );
        $detail  = $lessen
            ? implode( ' · ', array_map( function ( $les ) {
                return $les['klas'] ? $les['titel'] . ' (' . arrahma_roster_label( $les['rooster'] ) . ')' : $les['titel'];
            }, $lessen ) )
            : 'Nog geen groep';
        $actief  = array_filter( $lessen, function ( $les ) { return ! in_array( $les['status'], arrahma_inactieve_statussen(), true ); } );
        $uit     = $lessen && ! $actief;
        if ( $uit ) $rij->status = (string) $lessen[0]['status'];
        $html   .= '<div class="arr-navrij' . ( $uit ? ' is-uit' : '' ) . '">'
            . '<a class="arr-nav" role="option" aria-selected="false" id="arr-zt-' . (int) $i . '" href="'
            . esc_url( arrahma_docenten_link( $basis, [ 'leerling' => (int) $rij->id, 'zoek' => $GLOBALS['arrahma_zoekterm'] ?? '' ] ) ) . '">'
            . '<span class="arr-av" aria-hidden="true">' . esc_html( arrahma_initialen( $naam ) ) . '</span>'
            . '<span class="arr-nav-tekst"><b>' . esc_html( $naam ) . '</b><span>' . esc_html( $detail ) . '</span></span>'
            . ( $uit ? '<span class="arr-badge">' . esc_html( arrahma_status_label( (string) $rij->status ) ) . '</span>' : '' )
            . arrahma_icoon( 'rechts', 18 ) . '</a></div>';
    }
    return $html . '</section>';
}

// ── Zoekoverlay: live zoeken zonder de pagina te verlaten ────
// Dezelfde regels als het zoekscherm, opgehaald via admin-ajax. Zonder JavaScript verandert er
// niets: het veld in de kop blijft een gewoon formulier naar ?zoek=.

add_action( 'wp_ajax_arrahma_zoek', 'arrahma_ajax_zoek' );

function arrahma_ajax_zoek(): void {
    check_ajax_referer( 'arrahma_zoek', 'nonce' );
    if ( ! current_user_can( ARRAHMA_DOCENT_CAP ) && ! arrahma_is_bestuur() ) {
        wp_send_json_error( [ 'bericht' => 'Geen toegang.' ], 403 );
    }
    nocache_headers();   // zoekresultaten zijn persoonlijk; nooit bewaren onderweg

    $term  = sanitize_text_field( wp_unslash( $_POST['zoek'] ?? '' ) );
    $basis = arrahma_docenten_url();   // nooit een url uit het verzoek vertrouwen
    $lang  = function_exists( 'mb_strlen' ) ? mb_strlen( trim( $term ) ) : strlen( trim( $term ) );

    if ( $lang < ARRAHMA_ZOEK_MIN ) {
        wp_send_json_success( [
            'aantal' => 0,
            'html'   => '<p class="arr-spot-hint">Typ minstens ' . (int) ARRAHMA_ZOEK_MIN . ' letters van de naam.</p>',
        ] );
    }

    $GLOBALS['arrahma_zoekterm'] = $term;
    $rijen = arrahma_zoek_leerlingen( $term );
    if ( ! $rijen ) {
        wp_send_json_success( [
            'aantal' => 0,
            'html'   => '<p class="arr-spot-hint">Niemand gevonden met &ldquo;' . esc_html( $term ) . '&rdquo; in de naam.</p>',
        ] );
    }

    $html = arrahma_zoek_rijen_html( $rijen, $basis );
    if ( count( $rijen ) >= ARRAHMA_ZOEK_MAX ) {
        $html .= '<p class="arr-spot-hint">Alleen de eerste ' . (int) ARRAHMA_ZOEK_MAX . ' resultaten. Typ meer letters om te verfijnen.</p>';
    }
    wp_send_json_success( [ 'aantal' => count( $rijen ), 'html' => $html ] );
}

/** De overlay zelf: één keer per pagina, onderaan. */
function arrahma_docenten_zoek_overlay( string $basis ): void {
    echo '<div class="arr-spot" id="arr-spot" hidden data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '"'
        . ' data-nonce="' . esc_attr( wp_create_nonce( 'arrahma_zoek' ) ) . '">'
        . '<div class="arr-spot-achter" data-sluit></div>'
        . '<div class="arr-spot-kaart" role="dialog" aria-modal="true" aria-label="Zoek een leerling">'
        . '<form class="arr-spot-veld" method="get" action="' . esc_url( strtok( $basis, '?' ) ) . '" role="search">'
        . arrahma_icoon( 'zoek', 18 )
        . '<label class="arr-sr" for="arr-spot-invoer">Zoek een leerling</label>'
        . '<input type="search" id="arr-spot-invoer" name="zoek" placeholder="Zoek een leerling…" autocomplete="off"'
        . ' role="combobox" aria-expanded="false" aria-controls="arr-spot-uit" aria-autocomplete="list">'
        . '<button type="button" class="arr-spot-sluit" data-sluit aria-label="Sluiten">Esc</button>'
        . '</form>'
        . '<div class="arr-spot-uit" id="arr-spot-uit"><p class="arr-spot-hint">Typ minstens ' . (int) ARRAHMA_ZOEK_MIN . ' letters van de naam.</p></div>'
        . '<p class="arr-sr" id="arr-spot-melding" aria-live="polite"></p>'
        . '</div></div>';
    arrahma_docenten_zoek_js();
}

function arrahma_docenten_zoek_js(): void {
    ?>
    <script>
    (function () {
      var spot = document.getElementById('arr-spot');
      if (!spot || !window.fetch) return;                      // zonder fetch blijft het gewone formulier staan
      var kaart = spot.querySelector('.arr-spot-kaart');
      var veld = document.getElementById('arr-spot-invoer');
      var uit = document.getElementById('arr-spot-uit');
      var melding = document.getElementById('arr-spot-melding');
      var url = spot.getAttribute('data-ajax'), nonce = spot.getAttribute('data-nonce');
      var vorigeFocus = null, wacht = null, lopend = null, actief = -1, negeerFocus = false;
      var kopVeld = document.querySelector('.arr-zoekkop input');

      // Met JavaScript is het veld in de kop een knop naar de overlay, geen invoerveld: anders
      // typ je na het sluiten in een veld dat niets doet. Zonder JavaScript blijft het gewoon typen.
      if (kopVeld) {
        kopVeld.readOnly = true;
        kopVeld.addEventListener('keydown', function (ev) {
          if (ev.altKey || ev.ctrlKey || ev.metaKey || ev.key === 'Tab' || ev.key === 'Enter') return;
          if (ev.key.length === 1) { ev.preventDefault(); open(kopVeld.value + ev.key, kopVeld); }
        });
      }

      function regels() { return Array.prototype.slice.call(uit.querySelectorAll('.arr-nav')); }

      function markeer(n) {
        var r = regels();
        if (!r.length) { actief = -1; return; }
        if (n < 0) n = r.length - 1;
        if (n >= r.length) n = 0;
        actief = n;
        r.forEach(function (a, i) {
          var aan = i === n;
          a.classList.toggle('is-actief', aan);
          a.setAttribute('aria-selected', aan ? 'true' : 'false');
          if (aan) { a.scrollIntoView({ block: 'nearest' }); veld.setAttribute('aria-activedescendant', a.id); }
        });
      }

      function toon(html, aantal) {
        uit.innerHTML = html;
        actief = -1;
        veld.removeAttribute('aria-activedescendant');
        veld.setAttribute('aria-expanded', aantal > 0 ? 'true' : 'false');
        melding.textContent = aantal + (aantal === 1 ? ' resultaat' : ' resultaten');
      }

      function zoek() {
        var term = veld.value.trim();
        if (lopend) lopend.abort();
        if (term.length < 2) {
          toon('<p class="arr-spot-hint">Typ minstens 2 letters van de naam.</p>', 0);
          return;
        }
        uit.classList.add('is-bezig');
        var fd = new FormData();
        fd.append('action', 'arrahma_zoek');
        fd.append('nonce', nonce);
        fd.append('zoek', term);
        lopend = (window.AbortController ? new AbortController() : null);
        fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', signal: lopend ? lopend.signal : undefined })
          .then(function (r) { return r.json(); })
          .then(function (a) {
            uit.classList.remove('is-bezig');
            if (a && a.success) toon(a.data.html, a.data.aantal);
            else toon('<p class="arr-spot-hint">Zoeken lukte niet. Ben je nog ingelogd?</p>', 0);
          })
          .catch(function (e) {
            if (e && e.name === 'AbortError') return;           // opgevolgd door een nieuwere toets
            uit.classList.remove('is-bezig');
            toon('<p class="arr-spot-hint">Geen verbinding. Probeer het opnieuw.</p>', 0);
          });
      }

      function open(start, vanaf) {
        vorigeFocus = vanaf || document.activeElement;         // hierheen gaat de focus terug bij sluiten
        spot.hidden = false;
        document.body.classList.add('arr-spot-open');
        veld.value = start || '';
        veld.focus();
        veld.select();
        if (veld.value.trim().length >= 2) zoek();
      }

      function sluit() {
        if (spot.hidden) return;
        spot.hidden = true;
        document.body.classList.remove('arr-spot-open');
        if (lopend) lopend.abort();
        // De focus gaat terug naar waar je vandaan kwam. Is dat het zoekveld in de kop, dan zou
        // focusin de overlay meteen weer openen; daarom slaan we die ene focus over.
        if (kopVeld) kopVeld.value = veld.value;               // het veld toont je laatste zoekopdracht
        negeerFocus = true;
        if (vorigeFocus && vorigeFocus.focus) vorigeFocus.focus();
        negeerFocus = false;
      }

      // De knop en het veld in de kop openen de overlay; zonder JS blijven het een link en een formulier.
      document.addEventListener('click', function (ev) {
        var knop = ev.target.closest('.arr-zoekknop');
        if (knop) { ev.preventDefault(); open('', knop); return; }
        if (ev.target.closest('[data-sluit]')) { ev.preventDefault(); sluit(); }
      });
      document.addEventListener('focusin', function (ev) {
        if (negeerFocus || !spot.hidden) return;
        var inv = ev.target.closest('.arr-zoekkop input');
        if (inv) { inv.blur(); open(inv.value, inv); }
      });
      // Esc werkt ook als de focus buiten de kaart ligt, bijvoorbeeld na het klikken op een resultaat.
      document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && !spot.hidden) { ev.preventDefault(); sluit(); }
      });

      veld.addEventListener('input', function () {
        clearTimeout(wacht);
        wacht = setTimeout(zoek, 220);                          // niet bij elke toetsaanslag het web op
      });

      kaart.addEventListener('keydown', function (ev) {
        if (ev.key === 'ArrowDown') { ev.preventDefault(); markeer(actief + 1); return; }
        if (ev.key === 'ArrowUp') { ev.preventDefault(); markeer(actief - 1); return; }
        if (ev.key === 'Enter') {
          var r = regels();
          if (actief >= 0 && r[actief]) { ev.preventDefault(); window.location.href = r[actief].href; }
          // anders: het formulier gaat gewoon naar de volledige resultatenpagina
        }
      });
    })();
    </script>
    <?php
}

function arrahma_docenten_zoeken( string $basis, string $term ): void {
    $term    = trim( $term );
    $kort    = $term !== '' && ( function_exists( 'mb_strlen' ) ? mb_strlen( $term ) : strlen( $term ) ) < ARRAHMA_ZOEK_MIN;
    $rijen   = $kort ? [] : arrahma_zoek_leerlingen( $term );
    $aantal  = count( $rijen );

    arrahma_docenten_kop( [
        'geen_zoek'   => true,
        'boven'       => 'Zoeken',
        'titel'       => $term === '' ? 'Zoek een leerling' : $aantal . ' ' . ( $aantal === 1 ? 'resultaat' : 'resultaten' ),
        'sub'         => $term === '' ? 'Op voornaam, achternaam of allebei' : 'voor "' . $term . '"',
        'terug_url'   => $basis,
        'terug_label' => 'Groepen',
    ] );

    echo '<div class="arr-inhoud">';
    echo '<form method="get" action="' . esc_url( strtok( $basis, '?' ) ) . '" class="arr-zoekgroot" role="search">'
        . '<label class="arr-sr" for="arr-zoek-groot">Zoek een leerling</label>'
        . '<input type="search" id="arr-zoek-groot" class="arr-zoek" name="zoek" value="' . esc_attr( $term ) . '" placeholder="Zoek op naam…" autocomplete="off" autofocus>'
        . '<button type="submit" class="arr-knop arr-knop-goud">Zoeken</button></form>';

    if ( $term === '' || $kort ) {
        echo '<p class="arr-sub">Typ minstens ' . (int) ARRAHMA_ZOEK_MIN . ' letters van de naam.</p></div>';
        return;
    }
    if ( ! $rijen ) {
        echo '</div>';
        arrahma_docenten_leeg( 'link', 'Niemand gevonden', 'Geen leerling met "' . $term . '" in de naam, in de groepen die jij mag zien.', $basis, 'Naar mijn groepen' );
        return;
    }

    $GLOBALS['arrahma_zoekterm'] = $term;
    echo arrahma_zoek_rijen_html( $rijen, $basis );
    if ( $aantal >= ARRAHMA_ZOEK_MAX ) {
        echo '<p class="arr-sub">Alleen de eerste ' . (int) ARRAHMA_ZOEK_MAX . ' resultaten staan hier. Typ meer letters om te verfijnen.</p>';
    }
    echo '</div>';
}

// ── Beheer: blokken, leerlingen en exports ───────────────────
// Eén plek waar coördinatoren (en het bestuur) hun eigen blokken bijhouden: leerling toevoegen,
// bewerken, verplaatsen of uitschrijven, klassen beheren en exporteren. Bankgegevens blijven hier
// buiten beeld; die staan alleen in wp-admin.

/** Mag dit account de beheerpagina openen? Coördinatoren en bestuur. */
function arrahma_mag_beheer(): bool {
    return arrahma_is_bestuur() || current_user_can( ARRAHMA_KLAS_CAP );
}

/** Blokken en lesgroepen die dit account mag beheren, in roostervolgorde: [ slot => label ]. */
function arrahma_beheer_slots(): array {
    $slots = arrahma_roster_labels();
    if ( arrahma_is_bestuur() ) return $slots;
    if ( ! current_user_can( ARRAHMA_KLAS_CAP ) ) return [];

    $eigen = [];
    foreach ( arrahma_docent_eenheden( get_current_user_id() ) as $eenheid ) {
        $eigen[ $eenheid['slot'] ] = true;
    }
    return array_intersect_key( $slots, $eigen );
}

/** Velden die op /docenten bewerkt mogen worden: alles behalve de bankgegevens. */
function arrahma_beheer_velden(): array {
    return array_values( array_diff(
        arrahma_editable_fields(),
        [ 'rekeningnummer', 'naam_rekeninghouder', 'betaalwijze' ]
    ) );
}

/** Mag dit account deze inschrijving beheren? Het bestuur ook als er nog geen groep gekozen is. */
function arrahma_mag_leerling_beheren( $rij ): bool {
    if ( ! $rij || ! arrahma_mag_beheer() ) return false;
    if ( arrahma_is_bestuur() ) return true;
    $mag = arrahma_beheer_slots();
    foreach ( arrahma_roosters_van( (int) $rij->id ) as $slot ) {
        if ( isset( $mag[ (string) $slot ] ) ) return true;
    }
    return false;
}

/** Alle inschrijvingen van een blok, ook de uitgeschrevene — hier wordt immers de administratie gedaan. */
function arrahma_beheer_leerlingen_van_slot( string $slot ): array {
    global $wpdb;
    $l = $wpdb->prefix . ARRAHMA_TABLE;
    $d = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    return $wpdb->get_results( $wpdb->prepare(
        "SELECT l.*, d.rooster, d.niveau, d.klas, d.inschrijving_voor, d.status
         FROM {$d} d INNER JOIN {$l} l ON l.id = d.inschrijving_id
         WHERE d.rooster = %s ORDER BY l.voornaam, l.achternaam",
        $slot
    ) );
}

/** Nette naam van een status, voor de badges op de beheerpagina. */
function arrahma_status_label( string $status ): string {
    $labels = [ 'nieuw' => 'Nieuw', 'verwerkt' => 'Verwerkt', 'afgewezen' => 'Afgewezen', 'uitgeschreven' => 'Uitgeschreven' ];
    return $labels[ $status ] ?? ucfirst( $status );
}

/** Verborgen velden voor een beheerformulier van één leerling. */
function arrahma_beheer_leerling_velden( int $id, string $actie, string $les = '' ): string {
    return '<input type="hidden" name="arrahma_leerling_actie" value="' . esc_attr( $actie ) . '">'
        . '<input type="hidden" name="leerling" value="' . (int) $id . '">'
        . '<input type="hidden" name="les" value="' . esc_attr( $les ) . '">'
        . '<input type="hidden" name="_arrahma_nonce" value="' . esc_attr( wp_create_nonce( 'arrahma_leerling_' . $id ) ) . '">';
}

/**
 * Welke les van deze leerling bewerk je in het beheerscherm? De gevraagde, als de leerling die
 * volgt en jij hem beheert; anders de eerste les die jij beheert. Het bestuur mag elke les.
 */
function arrahma_beheer_les_in_beeld( int $leerling, string $gevraagd ): string {
    $mag      = arrahma_beheer_slots();
    $bestuur  = arrahma_is_bestuur();
    $roosters = arrahma_roosters_van( $leerling );
    if ( $gevraagd !== '' && in_array( $gevraagd, $roosters, true ) && ( $bestuur || isset( $mag[ $gevraagd ] ) ) ) return $gevraagd;
    foreach ( $roosters as $r ) {
        if ( $bestuur || isset( $mag[ $r ] ) ) return (string) $r;
    }
    return '';
}

// ── Scherm: beheer-overzicht ─────────────────────────────────

function arrahma_docenten_beheer( string $basis ): void {
    if ( ! arrahma_mag_beheer() ) {
        arrahma_docenten_kop( [ 'boven' => 'Beheer', 'titel' => 'Geen toegang', 'terug_url' => $basis, 'terug_label' => 'Groepen' ] );
        arrahma_docenten_leeg( 'link', 'Beheer kan hier niet', 'Je account mag de inschrijvingen niet beheren. Vraag het bestuur om coördinatorrechten.', $basis, 'Naar mijn groepen' );
        return;
    }

    $slots  = arrahma_beheer_slots();
    $aantal = arrahma_actieve_aantallen_per_slot();

    arrahma_docenten_kop( [
        'boven'       => arrahma_is_bestuur() ? 'Bestuur' : 'Coördinator',
        'titel'       => 'Beheer',
        'sub'         => count( $slots ) . ' ' . ( count( $slots ) === 1 ? 'groep' : 'groepen' ) . ' · leerlingen, klassen en exports',
        'terug_url'   => $basis,
        'terug_label' => 'Groepen',
    ] );
    arrahma_docenten_beheer_melding();

    echo '<div class="arr-inhoud">';

    if ( $slots ) {
        // De enige actie die niet bij één blok hoort, en meteen de meest gebruikte: bovenaan, in het goud.
        echo '<a class="arr-hoofdactie" href="' . esc_url( arrahma_docenten_link( $basis, [ 'beheer' => 'leerling', 'id' => 0 ] ) ) . '">'
            . '<span class="arr-hoofdactie-icoon">' . arrahma_icoon( 'plus', 20 ) . '</span>'
            . '<span class="arr-hoofdactie-tekst"><b>Leerling toevoegen</b><span>Handmatig invoeren — er gaat geen e-mail uit</span></span>'
            . arrahma_icoon( 'rechts', 18 ) . '</a>';
    }

    echo '<section class="arr-kaart"><h3 class="arr-kaart-kop">Groepen</h3>';
    if ( ! $slots ) {
        echo '<p class="arr-sub">Je account is nog aan geen enkel blok gekoppeld. Het bestuur doet dat in wp-admin, onder <em>Inschrijvingen → Klassen &amp; docenten</em>.</p>';
    } else {
        echo '<p class="arr-sub">Tik een groep aan voor de leerlingen; met <em>Klassen</em> verdeel je dezelfde groep over klassen.</p>';
    }

    // Per doelgroep een tussenkop: met zestien groepen is één lange lijst niet te overzien.
    $vorige = null;
    foreach ( $slots as $slot => $label ) {
        $doelgroep = arrahma_slot_doelgroep( $slot );
        if ( $doelgroep !== $vorige ) {
            echo '<h4 class="arr-tussenkop">' . esc_html( $doelgroep ) . '</h4>';
            $vorige = $doelgroep;
        }
        $klassen = count( arrahma_klassen_van_slot( $slot ) );
        $lln     = (int) ( $aantal[ $slot ] ?? 0 );
        echo '<div class="arr-navrij">'
            . '<a class="arr-nav" href="' . esc_url( arrahma_docenten_link( $basis, [ 'beheer' => 'leerlingen', 'slot' => $slot ] ) ) . '">'
            . '<span class="arr-nav-tekst"><b>' . esc_html( arrahma_roster_label( $slot ) ) . '</b>'
            . '<span>' . $lln . ' ' . ( $lln === 1 ? 'leerling' : 'leerlingen' )
            . ( $klassen ? ' · ' . $klassen . ' ' . ( $klassen === 1 ? 'klas' : 'klassen' ) : '' ) . '</span></span></a>'
            . '<a class="arr-stil" href="' . esc_url( arrahma_docenten_link( $basis, [ 'beheer' => 'klassen', 'slot' => $slot, 'van' => 'beheer' ] ) ) . '">'
            . 'Klassen<span class="arr-sr"> van ' . esc_attr( arrahma_roster_label( $slot ) ) . '</span></a></div>';
    }
    echo '</section>';

    arrahma_docenten_beheer_exports();
    echo '</div>';
}

/** Exports, ingeklapt: je hebt ze zelden nodig en ze zijn alle drie één tik. */
function arrahma_docenten_beheer_exports(): void {
    $velden  = '<input type="hidden" name="_arrahma_nonce" value="' . esc_attr( wp_create_nonce( 'arrahma_export' ) ) . '">';
    $vandaag = arrahma_vandaag();
    $van     = substr( $vandaag, 0, 4 ) . '-01-01';
    $rij     = function ( string $titel, string $uitleg, string $actie, string $extra = '' ) use ( $velden ) {
        return '<form method="post" class="arr-exportrij">' . $velden
            . '<input type="hidden" name="arrahma_export_actie" value="' . esc_attr( $actie ) . '">'
            . '<div class="arr-nav-tekst"><b>' . esc_html( $titel ) . '</b><span>' . esc_html( $uitleg ) . '</span></div>'
            . $extra
            . '<button type="submit" class="arr-stil">Download</button></form>';
    };

    $periode = '<div class="arr-velden arr-periode">'
        . '<p class="arr-veld"><label for="arr-exp-van">Vanaf</label><input id="arr-exp-van" type="date" name="van" value="' . esc_attr( $van ) . '"></p>'
        . '<p class="arr-veld"><label for="arr-exp-tot">Tot en met</label><input id="arr-exp-tot" type="date" name="tot" value="' . esc_attr( $vandaag ) . '"></p></div>';

    echo '<details class="arr-kaart arr-vouw"><summary><span class="arr-kaart-kop">Exports</span>'
        . '<span class="arr-sub">CSV voor Excel · alleen jouw groepen' . ( arrahma_is_bestuur() ? '' : ', zonder bankgegevens' ) . '</span>'
        . arrahma_icoon( 'rechts', 16 ) . '</summary><div class="arr-vouw-inhoud">';
    echo $rij( 'Inschrijvingen', 'Gegevens van je leerlingen', 'inschrijvingen' );
    echo $rij( 'Aanwezigheid', 'Per les, met wie het invulde', 'aanwezigheid', $periode );
    echo $rij( 'Notities', 'Alle notities bij je leerlingen', 'notities' );
    echo '</div></details>';
}

/** Melding na een beheeractie; dezelfde transient als het klassenscherm. */
function arrahma_docenten_beheer_melding(): void {
    $sleutel = 'arrahma_beheer_melding_' . get_current_user_id();
    $melding = get_transient( $sleutel );
    if ( ! is_array( $melding ) ) return;
    delete_transient( $sleutel );
    echo '<div class="arr-melding' . ( $melding[0] ? ' is-ok' : '' ) . '" role="status">' . esc_html( $melding[1] ) . '</div>';
}

// ── Scherm: leerlingen van één blok ──────────────────────────

function arrahma_docenten_beheer_leerlingen( string $basis, string $slot ): void {
    $slots = arrahma_beheer_slots();
    if ( ! isset( $slots[ $slot ] ) ) {
        arrahma_docenten_kop( [ 'boven' => 'Beheer', 'titel' => 'Geen toegang', 'terug_url' => $basis, 'terug_label' => 'Groepen' ] );
        arrahma_docenten_leeg( 'link', 'Deze groep kun je niet beheren', 'Deze groep bestaat niet, of je account is er niet aan gekoppeld.', arrahma_docenten_link( $basis, [ 'beheer' => 'overzicht' ] ), 'Naar beheer' );
        return;
    }

    $rijen   = arrahma_beheer_leerlingen_van_slot( $slot );
    $klassen = arrahma_klassen_van_slot( $slot );
    $beheer  = arrahma_docenten_link( $basis, [ 'beheer' => 'overzicht' ] );

    arrahma_docenten_kop( [
        'boven'       => arrahma_slot_doelgroep( $slot ),
        'titel'       => 'Leerlingen',
        'sub'         => arrahma_roster_label( $slot ) . ' · ' . count( $rijen ) . ' ingeschreven',
        'terug_url'   => $beheer,
        'terug_label' => 'Beheer',
    ] );
    arrahma_docenten_beheer_melding();

    echo '<div class="arr-inhoud">';
    echo '<a class="arr-hoofdactie" href="' . esc_url( arrahma_docenten_link( $basis, [ 'beheer' => 'leerling', 'id' => 0, 'slot' => $slot ] ) ) . '">'
        . '<span class="arr-hoofdactie-icoon">' . arrahma_icoon( 'plus', 20 ) . '</span>'
        . '<span class="arr-hoofdactie-tekst"><b>Leerling toevoegen</b><span>In ' . esc_html( arrahma_roster_label( $slot ) ) . '</span></span>'
        . arrahma_icoon( 'rechts', 18 ) . '</a>';

    echo '<section class="arr-kaart">';
    if ( ! $rijen ) {
        echo '<p class="arr-sub">Nog geen inschrijvingen in deze groep.</p></section></div>';
        return;
    }

    echo '<div class="arr-kaart-top"><h3 class="arr-kaart-kop">Leerlingen</h3>'
        . '<a class="arr-stil" href="' . esc_url( arrahma_docenten_link( $basis, [ 'beheer' => 'klassen', 'slot' => $slot, 'van' => 'beheer' ] ) ) . '">Klassen beheren</a></div>';
    echo '<label class="arr-sr" for="arr-zoek">Zoek een leerling</label>'
        . '<input type="search" id="arr-zoek" class="arr-zoek" placeholder="Zoeken op naam…" autocomplete="off">';

    $velden = '<input type="hidden" name="arrahma_beheer_actie" value="rooster_bulk">'
        . '<input type="hidden" name="slot" value="' . esc_attr( $slot ) . '">'
        . '<input type="hidden" name="terug" value="leerlingen">'
        . '<input type="hidden" name="_arrahma_nonce" value="' . esc_attr( wp_create_nonce( 'arrahma_beheer_' . $slot ) ) . '">';

    echo '<form method="post" id="arr-verplaats">' . $velden
        . '<div class="arr-kies-balk"><label class="arr-kies-alles"><input type="checkbox" id="arr-lln-alles"> Alles selecteren</label>'
        . '<span class="arr-sub" id="arr-lln-tel"></span></div><div id="arr-lln-lijst">';

    foreach ( $rijen as $rij ) {
        $naam   = trim( $rij->voornaam . ' ' . $rij->achternaam );
        $klas   = $klassen[ (string) $rij->klas ] ?? '';
        $uit    = in_array( (string) $rij->status, arrahma_inactieve_statussen(), true );
        $detail = array_filter( [ (string) $rij->niveau !== '' ? arrahma_niveau_label( (string) $rij->niveau ) : '', $klas ] );
        // De hele regel is de knop "bewerken"; een losse knop per leerling maakt de lijst onrustig.
        echo '<div class="arr-lrij' . ( $uit ? ' is-uit' : '' ) . '" data-naam="' . esc_attr( function_exists( 'mb_strtolower' ) ? mb_strtolower( $naam, 'UTF-8' ) : strtolower( $naam ) ) . '">'
            . '<label class="arr-kies"><input type="checkbox" name="leerlingen[]" value="' . (int) $rij->id . '" aria-label="Selecteer ' . esc_attr( $naam ) . '"></label>'
            . '<a class="arr-nav" href="' . esc_url( arrahma_docenten_link( $basis, [ 'beheer' => 'leerling', 'id' => (int) $rij->id, 'slot' => $slot ] ) ) . '">'
            . '<span class="arr-nav-tekst"><b>' . esc_html( $naam ) . '</b><span>' . esc_html( implode( ' · ', $detail ) ) . '</span></span>'
            . ( $uit ? '<span class="arr-badge">' . esc_html( arrahma_status_label( (string) $rij->status ) ) . '</span>' : '' )
            . arrahma_icoon( 'rechts', 18 ) . '</a></div>';
    }
    echo '</div>';

    $andere = array_diff_key( $slots, [ $slot => true ] );
    echo '<div class="arr-bulk arr-klas-bulk" id="arr-lln-bulk" hidden role="region" aria-label="Meerdere leerlingen tegelijk">'
        . '<div class="arr-bulk-kop"><strong id="arr-lln-bulk-tel">0 geselecteerd</strong>'
        . '<button type="button" class="arr-bulk-wis" id="arr-lln-wis">Selectie wissen</button></div>'
        . '<div class="arr-bulk-actie"><label class="arr-sr" for="arr-doel-slot">Verplaatsen naar</label>'
        . '<select id="arr-doel-slot" name="doel"><option value="" selected>Verplaatsen naar…</option>';
    foreach ( $andere as $sleutel => $label ) {
        echo '<option value="' . esc_attr( $sleutel ) . '">' . esc_html( arrahma_slot_naam( $sleutel ) ) . '</option>';
    }
    echo '</select><button type="submit" class="arr-bulk-knop is-primair" id="arr-lln-doen" disabled>Verplaatsen</button>'
        . '</div></div></form></section></div>';

    arrahma_docenten_beheer_js();
}

/** Zoeken en selecteren in de leerlingenlijst; zonder JavaScript blijft alles zichtbaar en werkt het formulier. */
function arrahma_docenten_beheer_js(): void {
    ?>
    <script>
    (function () {
      var lijst = document.getElementById('arr-lln-lijst');
      var balk = document.getElementById('arr-lln-bulk');
      if (!lijst || !balk) return;
      var alles = document.getElementById('arr-lln-alles');
      var tel = document.getElementById('arr-lln-tel');
      var bulkTel = document.getElementById('arr-lln-bulk-tel');
      var zoek = document.getElementById('arr-zoek');
      var doel = document.getElementById('arr-doel-slot');
      var doen = document.getElementById('arr-lln-doen');
      var vakjes = Array.prototype.slice.call(lijst.querySelectorAll('input[type=checkbox]'));

      function zichtbaar() { return vakjes.filter(function (v) { return !v.closest('.arr-lrij').hidden; }); }
      function ververs() {
        var zicht = zichtbaar();
        var n = zicht.filter(function (v) { return v.checked; }).length;
        balk.hidden = n === 0;
        bulkTel.textContent = n + ' geselecteerd';
        tel.textContent = n ? n + ' van ' + zicht.length + ' geselecteerd' : zicht.length + ' leerlingen';
        alles.checked = n > 0 && n === zicht.length;
        alles.indeterminate = n > 0 && n < zicht.length;
        doen.disabled = !doel.value;
      }

      doel.addEventListener('change', ververs);
      lijst.addEventListener('change', ververs);
      alles.addEventListener('change', function () {
        zichtbaar().forEach(function (v) { v.checked = alles.checked; });
        ververs();
      });
      document.getElementById('arr-lln-wis').addEventListener('click', function () {
        vakjes.forEach(function (v) { v.checked = false; });
        ververs();
      });
      if (zoek) zoek.addEventListener('input', function () {
        var q = zoek.value.trim().toLowerCase();
        lijst.querySelectorAll('.arr-lrij').forEach(function (rij) {
          var toon = q === '' || rij.getAttribute('data-naam').indexOf(q) !== -1;
          rij.hidden = !toon;
          if (!toon) rij.querySelector('input').checked = false;   // verborgen leerlingen niet stiekem meesturen
        });
        ververs();
      });

      ververs();
    })();
    </script>
    <?php
}

// ── Scherm: één leerling toevoegen of bewerken ───────────────

function arrahma_docenten_beheer_leerling( string $basis, int $id ): void {
    $slots  = arrahma_beheer_slots();
    $beheer = arrahma_docenten_link( $basis, [ 'beheer' => 'overzicht' ] );
    $nieuw  = ( $id === 0 );
    $context = $nieuw ? '' : arrahma_beheer_les_in_beeld( $id, sanitize_key( wp_unslash( $_GET['slot'] ?? '' ) ) );
    $rij    = $nieuw ? null : arrahma_haal_inschrijving( $id, $context );

    if ( ! arrahma_mag_beheer() || ( ! $nieuw && ! arrahma_mag_leerling_beheren( $rij ) ) ) {
        arrahma_docenten_kop( [ 'boven' => 'Beheer', 'titel' => 'Geen toegang', 'terug_url' => $basis, 'terug_label' => 'Groepen' ] );
        arrahma_docenten_leeg( 'link', 'Deze leerling kun je niet bewerken', 'De inschrijving bestaat niet, of hij hoort bij een groep die je niet beheert.', $beheer, 'Naar beheer' );
        return;
    }

    // Na een mislukte opslag staan de ingevulde waarden en de fouten klaar in een transient.
    $sleutel = 'arrahma_beheer_form_' . get_current_user_id();
    $vorig   = get_transient( $sleutel );
    if ( is_array( $vorig ) ) delete_transient( $sleutel );

    $waarden = $nieuw ? arrahma_blank_entry_values() : arrahma_row_to_array( $rij );
    if ( $nieuw ) {
        $voorkeur = sanitize_key( wp_unslash( $_GET['slot'] ?? '' ) );
        if ( isset( $slots[ $voorkeur ] ) ) $waarden['rooster'] = $voorkeur;
    }
    if ( is_array( $vorig ) && (int) ( $vorig['id'] ?? -1 ) === $id ) {
        $waarden = array_merge( $waarden, (array) ( $vorig['waarden'] ?? [] ) );
    }
    $fouten = is_array( $vorig ) && (int) ( $vorig['id'] ?? -1 ) === $id ? (array) ( $vorig['fouten'] ?? [] ) : [];

    $naam   = trim( (string) $waarden['voornaam'] . ' ' . (string) $waarden['achternaam'] );
    $terug  = isset( $slots[ (string) $waarden['rooster'] ] )
        ? arrahma_docenten_link( $basis, [ 'beheer' => 'leerlingen', 'slot' => (string) $waarden['rooster'] ] )
        : $beheer;

    arrahma_docenten_kop( [
        'boven'       => 'Beheer',
        'titel'       => $nieuw ? 'Nieuwe leerling' : ( $naam !== '' ? $naam : 'Leerling' ),
        'sub'         => $nieuw ? 'Handmatig toevoegen — er gaat geen e-mail uit' : 'Inschrijving #' . $id,
        'terug_url'   => $terug,
        'terug_label' => isset( $slots[ (string) $waarden['rooster'] ] ) ? 'Leerlingen' : 'Beheer',
    ] );
    arrahma_docenten_beheer_melding();

    if ( $fouten ) {
        echo '<div class="arr-melding" role="alert"><strong>Niet opgeslagen:</strong> ' . esc_html( implode( ' ', $fouten ) ) . '</div>';
    }

    $v = function ( string $veld ) use ( $waarden ) { return esc_attr( (string) ( $waarden[ $veld ] ?? '' ) ); };

    // Bij een eigen les vraagt het formulier alleen wat die les nodig heeft.
    $les     = arrahma_eigen_les( (string) $waarden['rooster'] );
    $profiel = arrahma_slot_veldprofiel( (string) $waarden['rooster'], arrahma_beheer_velden() );
    $toont   = function ( string $veld ) use ( $profiel ) { return in_array( $veld, $profiel, true ); };

    echo '<div class="arr-inhoud"><form method="post" class="arr-form">' . arrahma_beheer_leerling_velden( $id, 'opslaan', $context );

    echo '<section class="arr-kaart"><h3 class="arr-kaart-kop">Leerling</h3><div class="arr-velden">';
    echo '<p class="arr-veld"><label for="arr-f-voornaam">Voornaam</label><input id="arr-f-voornaam" type="text" name="voornaam" value="' . $v( 'voornaam' ) . '" maxlength="100" required></p>';
    echo '<p class="arr-veld"><label for="arr-f-achternaam">Achternaam</label><input id="arr-f-achternaam" type="text" name="achternaam" value="' . $v( 'achternaam' ) . '" maxlength="100" required></p>';
    if ( $toont( 'geboortedatum' ) ) {
        echo '<p class="arr-veld"><label for="arr-f-gebdat">Geboortedatum</label><input id="arr-f-gebdat" type="date" name="geboortedatum" value="' . $v( 'geboortedatum' ) . '"></p>';
    }
    if ( $les ) {
        // De les bepaalt de doelgroep; een keuzelijst zou hier alleen maar verwarren.
        echo '<input type="hidden" name="inschrijving_voor" value="' . esc_attr( ARRAHMA_EIGEN_CATEGORIE ) . '">';
    } else {
        echo '<p class="arr-veld"><label for="arr-f-doelgroep">Doelgroep</label><select id="arr-f-doelgroep" name="inschrijving_voor">';
        foreach ( arrahma_category_labels() as $cat => $label ) {
            $actief = in_array( $cat, arrahma_active_categories(), true );
            if ( ! $actief && (string) $waarden['inschrijving_voor'] !== $cat ) continue;   // oude categorieën alleen tonen als ze gebruikt worden
            echo '<option value="' . esc_attr( $cat ) . '"' . selected( (string) $waarden['inschrijving_voor'], $cat, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></p>';
    }
    if ( $toont( 'niveau' ) ) {
        echo '<p class="arr-veld"><label for="arr-f-niveau">Niveau</label><select id="arr-f-niveau" name="niveau"><option value="">— geen —</option>';
        foreach ( arrahma_niveau_labels() as $sleutel => $label ) {
            echo '<option value="' . esc_attr( $sleutel ) . '"' . selected( (string) $waarden['niveau'], $sleutel, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></p>';
    }
    $huidig = (string) $waarden['rooster'];
    if ( $les ) {
        // Verhuizen gaat via "Verplaatsen naar…" op de leerlingenlijst: een formulier met de velden
        // van déze les mag niemand in een groep zetten die andere velden verwacht.
        echo '<input type="hidden" name="rooster" value="' . esc_attr( $huidig ) . '">'
            . '<p class="arr-veld"><span class="arr-vast-label">Les</span>'
            . '<span class="arr-vast">' . esc_html( arrahma_roster_label( $huidig ) ) . '</span></p>';
    } else {
    echo '<p class="arr-veld"><label for="arr-f-rooster">Groep / lesmoment</label><select id="arr-f-rooster" name="rooster">';
    echo '<option value=""' . selected( $huidig, '', false ) . '>— nog geen groep —</option>';
    foreach ( $slots as $sleutel => $label ) {
        $bezet = arrahma_rooster_count( $sleutel, $id );
        $cap   = arrahma_cap_for( $sleutel );
        echo '<option value="' . esc_attr( $sleutel ) . '"' . selected( $huidig, $sleutel, false ) . '>'
            . esc_html( arrahma_slot_naam( $sleutel ) . ' (' . $bezet . '/' . $cap . ')' ) . '</option>';
    }
    if ( $huidig !== '' && ! isset( $slots[ $huidig ] ) ) {
        echo '<option value="' . esc_attr( $huidig ) . '" selected>' . esc_html( arrahma_roster_label( $huidig ) ) . '</option>';
    }
    echo '</select></p>';
    }

    echo '<p class="arr-veld"><label for="arr-f-status">Status</label><select id="arr-f-status" name="status">';
    foreach ( arrahma_statussen() as $status ) {
        echo '<option value="' . esc_attr( $status ) . '"' . selected( (string) $waarden['status'], $status, false ) . '>' . esc_html( arrahma_status_label( $status ) ) . '</option>';
    }
    echo '</select></p>';
    echo '</div></section>';

    $contact = array_filter( [ 'email', 'telefoon', 'adres', 'postcode', 'woonplaats' ], $toont );
    if ( $contact ) {
        echo '<section class="arr-kaart"><h3 class="arr-kaart-kop">Contact</h3><div class="arr-velden">';
        if ( $toont( 'email' ) ) {
            // Verplicht zolang de les erom vraagt; bij een eigen les zonder e-mail staat het veld er niet.
            echo '<p class="arr-veld"><label for="arr-f-email">E-mailadres</label><input id="arr-f-email" type="email" name="email" value="' . $v( 'email' ) . '" maxlength="150" required></p>';
        }
        if ( $toont( 'telefoon' ) ) {
            echo '<p class="arr-veld"><label for="arr-f-tel">Telefoon</label><input id="arr-f-tel" type="tel" name="telefoon" value="' . $v( 'telefoon' ) . '" maxlength="30"></p>';
        }
        if ( $toont( 'adres' ) ) {
            echo '<p class="arr-veld"><label for="arr-f-adres">Adres</label><input id="arr-f-adres" type="text" name="adres" value="' . $v( 'adres' ) . '" maxlength="200"></p>';
            echo '<p class="arr-veld"><label for="arr-f-postcode">Postcode</label><input id="arr-f-postcode" type="text" name="postcode" value="' . $v( 'postcode' ) . '" maxlength="10"></p>';
            echo '<p class="arr-veld"><label for="arr-f-plaats">Woonplaats</label><input id="arr-f-plaats" type="text" name="woonplaats" value="' . $v( 'woonplaats' ) . '" maxlength="100"></p>';
        }
        echo '</div></section>';
    }

    if ( $toont( 'cp_anders' ) ) {
        echo '<section class="arr-kaart"><h3 class="arr-kaart-kop">Contactpersoon</h3>'
            . '<label class="arr-aan"><input type="checkbox" name="cp_anders" value="1"' . checked( ! empty( $waarden['cp_anders'] ), true, false ) . '> Iemand anders is het aanspreekpunt</label>'
            . '<div class="arr-velden">'
            . '<p class="arr-veld"><label for="arr-f-cpv">Voornaam</label><input id="arr-f-cpv" type="text" name="cp_voornaam" value="' . $v( 'cp_voornaam' ) . '" maxlength="100"></p>'
            . '<p class="arr-veld"><label for="arr-f-cpa">Achternaam</label><input id="arr-f-cpa" type="text" name="cp_achternaam" value="' . $v( 'cp_achternaam' ) . '" maxlength="100"></p>'
            . '<p class="arr-veld"><label for="arr-f-cpt">Telefoon</label><input id="arr-f-cpt" type="tel" name="cp_telefoon" value="' . $v( 'cp_telefoon' ) . '" maxlength="30"></p>'
            . '</div></section>';
    }

    // Vaste balk onderaan: op een telefoon is het formulier langer dan het scherm.
    echo '<div class="arr-opslaanbalk"><span class="arr-sub">' . ( $nieuw ? 'Nieuwe inschrijving' : 'Inschrijving #' . $id ) . '</span>'
        . '<button type="submit" class="arr-knop arr-knop-goud">' . ( $nieuw ? 'Leerling toevoegen' : 'Opslaan' ) . '</button></div>';
    echo '</form>';

    if ( ! $nieuw ) {
        echo '<a class="arr-navrij arr-nav-los" href="' . esc_url( arrahma_docenten_link( $basis, [ 'leerling' => $id, 'eenheid' => $context ] ) ) . '">'
            . '<span class="arr-nav-tekst"><b>Aanwezigheid en notities</b><span>De leerlingpagina van ' . esc_html( $naam !== '' ? $naam : 'deze leerling' ) . '</span></span>'
            . arrahma_icoon( 'rechts', 18 ) . '</a>';

        // Lessen: welke volgt deze leerling, en een les erbij. Wat je hierboven bewerkt, is de les
        // in beeld; de andere open je hier.
        $deelnames = arrahma_deelnames_van( $id );
        echo '<section class="arr-kaart"><h3 class="arr-kaart-kop">Lessen</h3>';
        if ( count( $deelnames ) > 1 ) {
            echo '<p class="arr-sub">Hierboven bewerk je <strong>' . esc_html( arrahma_roster_label( $context ) ) . '</strong>. '
                . 'Naam, contact en adres gelden voor alle lessen; niveau en status per les.</p>';
        }
        echo '<ul class="arr-historie">';
        foreach ( $deelnames as $d ) {
            $r      = (string) $d['rooster'];
            $label  = arrahma_roster_label( $r ) . ' · ' . arrahma_status_label( (string) $d['status'] );
            $kan    = arrahma_is_bestuur() || isset( $slots[ $r ] );
            echo '<li><span>' . ( $r === $context ? '<strong>' . esc_html( $label ) . '</strong>' : esc_html( $label ) ) . '</span>'
                . ( $r !== $context && $kan
                    ? '<a href="' . esc_url( arrahma_docenten_link( $basis, [ 'beheer' => 'leerling', 'id' => $id, 'slot' => $r ] ) ) . '">Bewerken</a>'
                    : ( $r === $context ? '<span class="arr-sub">in beeld</span>' : '' ) )
                . '</li>';
        }
        echo '</ul>';

        $erbij = array_diff_key( $slots, array_flip( array_map( 'strval', array_column( $deelnames, 'rooster' ) ) ) );
        if ( $erbij ) {
            echo '<form method="post" class="arr-afmeld-form">' . arrahma_beheer_leerling_velden( $id, 'les_toevoegen', $context )
                . '<label class="arr-sr" for="arr-les-erbij">Les toevoegen</label><select id="arr-les-erbij" name="doel" required><option value="">Les toevoegen…</option>';
            foreach ( $erbij as $sleutel => $label ) {
                echo '<option value="' . esc_attr( $sleutel ) . '">' . esc_html( arrahma_slot_naam( $sleutel )
                    . ' (' . arrahma_rooster_count( $sleutel ) . '/' . arrahma_cap_for( $sleutel ) . ')' ) . '</option>';
            }
            echo '</select><select name="niveau" aria-label="Niveau in die les"><option value="">Niveau — geen</option>';
            foreach ( arrahma_niveau_labels() as $sleutel => $label ) {
                echo '<option value="' . esc_attr( $sleutel ) . '">' . esc_html( $label ) . '</option>';
            }
            echo '</select><div class="arr-notitie-voet"><span class="arr-sub">Dezelfde leerling, een les erbij — geen tweede inschrijving</span>'
                . '<button type="submit" class="arr-knop arr-knop-goud arr-knop-klein">Toevoegen</button></div></form>';
        }
        echo '</section>';

        $meer = count( $deelnames ) > 1;
        $uit  = (string) $waarden['status'] === 'uitgeschreven';
        $wie  = $meer ? 'uit ' . arrahma_roster_label( $context ) : '';
        echo '<form method="post" class="arr-afsluiter"' . ( $uit ? '' : ' onsubmit="return confirm(\'' . esc_js( $meer ? 'Uitschrijven uit deze les? De andere lessen blijven staan.' : 'Deze leerling uitschrijven? Hij verdwijnt uit de presentielijsten en de e-mails; de gegevens en de aanwezigheid blijven bewaard.' ) . '\')"' ) . '>'
            . arrahma_beheer_leerling_velden( $id, $uit ? 'terugzetten' : 'uitschrijven', $context )
            . '<p class="arr-sub">' . esc_html( $uit
                ? ( $meer ? 'Voor deze les staat de leerling uitgeschreven.' : 'Deze leerling staat uitgeschreven en telt nergens meer mee.' )
                : ( $meer
                    ? 'Uitschrijven ' . $wie . ' haalt de leerling alleen uit deze les; de andere lessen blijven staan. Aanwezigheid blijft bewaard.'
                    : 'Uitschrijven haalt de leerling uit de presentielijsten, de klassen en de e-mails. Gegevens, notities en aanwezigheid blijven bewaard; definitief verwijderen doet het bestuur in wp-admin.' ) ) . '</p>'
            . '<button type="submit" class="arr-stil' . ( $uit ? '' : ' is-gevaar' ) . '">'
            . esc_html( $uit ? 'Weer inschrijven' : ( $meer ? 'Uitschrijven uit deze les' : 'Leerling uitschrijven' ) ) . '</button></form>';
    }
    echo '</div>';
}

// ── Verwerken: één leerling opslaan, uitschrijven of terugzetten ──

add_action( 'template_redirect', 'arrahma_verwerk_beheer_leerling_post' );

function arrahma_verwerk_beheer_leerling_post(): void {
    if ( empty( $_POST['arrahma_leerling_actie'] ) || ! is_user_logged_in() ) return;

    $actie = sanitize_key( wp_unslash( $_POST['arrahma_leerling_actie'] ) );
    $id    = absint( $_POST['leerling'] ?? 0 );
    $basis = get_permalink( get_queried_object_id() ) ?: arrahma_docenten_url();
    $nonce = sanitize_text_field( wp_unslash( $_POST['_arrahma_nonce'] ?? '' ) );
    $slots = arrahma_beheer_slots();
    // De les waarover dit formulier ging. Alleen geldig als de leerling hem volgt en jij hem beheert.
    $les   = $id ? arrahma_beheer_les_in_beeld( $id, sanitize_key( wp_unslash( $_POST['les'] ?? '' ) ) ) : '';
    $rij   = $id ? arrahma_haal_inschrijving( $id, $les ) : null;

    // $naar: het id van het formulier waar we naartoe terugkeren, of -1 voor het beheeroverzicht.
    // Een nieuwe leerling (id 0) hoort bij een fout terug naar zijn eigen, nog lege formulier.
    $klaar = function ( array $melding, int $naar, string $slot = '' ) use ( $basis ) {
        set_transient( 'arrahma_beheer_melding_' . get_current_user_id(), $melding, 60 );
        wp_safe_redirect( arrahma_docenten_link( $basis, $naar >= 0
            ? [ 'beheer' => 'leerling', 'id' => $naar, 'slot' => $slot ]
            : [ 'beheer' => 'overzicht' ] ) );
        exit;
    };

    if ( ! wp_verify_nonce( $nonce, 'arrahma_leerling_' . $id ) ) $klaar( [ false, 'De pagina was verlopen. Probeer het opnieuw.' ], $id );
    if ( ! arrahma_mag_beheer() || ( $id > 0 && ! arrahma_mag_leerling_beheren( $rij ) ) ) {
        $klaar( [ false, 'Je mag deze inschrijving niet beheren.' ], -1 );
    }

    if ( $actie === 'uitschrijven' || $actie === 'terugzetten' ) {
        if ( ! $rij || $les === '' ) $klaar( [ false, 'Inschrijving niet gevonden.' ], -1 );
        // Per les: wie meer lessen volgt, wordt alleen uit déze les uitgeschreven.
        $fouten = arrahma_sla_deelname_op( $id, $les, [ 'status' => $actie === 'uitschrijven' ? 'uitgeschreven' : 'verwerkt' ] );
        $klaar( $fouten
            ? [ false, implode( ' ', $fouten ) ]
            : [ true, $actie === 'uitschrijven' ? 'Uitgeschreven uit ' . arrahma_roster_label( $les ) . '.' : 'Weer ingeschreven voor ' . arrahma_roster_label( $les ) . '.' ], $id, $les );
    }

    if ( $actie === 'les_toevoegen' ) {
        if ( ! $rij ) $klaar( [ false, 'Inschrijving niet gevonden.' ], -1 );
        $doel = sanitize_key( wp_unslash( $_POST['doel'] ?? '' ) );
        if ( ! isset( $slots[ $doel ] ) ) $klaar( [ false, 'Je mag geen leerlingen in die groep zetten.' ], $id, $les );
        if ( arrahma_volgt_les( $id, $doel ) ) $klaar( [ false, 'Deze leerling volgt die les al.' ], $id, $les );
        $fouten = arrahma_sla_deelname_op( $id, $doel, [
            'niveau' => sanitize_key( wp_unslash( $_POST['niveau'] ?? '' ) ),
            'status' => 'verwerkt',
        ] );
        $fouten
            ? $klaar( [ false, implode( ' ', $fouten ) ], $id, $les )
            : $klaar( [ true, arrahma_roster_label( $doel ) . ' toegevoegd.' ], $id, $doel );
    }

    if ( $actie !== 'opslaan' ) $klaar( [ false, 'Onbekende actie.' ], $id );

    // Welke velden stonden er op het getoonde formulier, en welke horen bij de groep waar hij heen
    // gaat? Alleen de doorsnede wordt geschreven. $velden is namelijk óók de kolomlijst van de
    // UPDATE, en de lus hieronder maakt voor elk ontbrekend veld een lege waarde: zonder die
    // doorsnede wist een opslag precies de velden die niet op het formulier stonden.
    $basis    = arrahma_beheer_velden();
    $getoond  = $id > 0 ? $les : (string) sanitize_key( wp_unslash( $_POST['rooster'] ?? '' ) );
    $doel_ruw = (string) sanitize_key( wp_unslash( $_POST['rooster'] ?? '' ) );
    $velden   = array_values( array_intersect(
        arrahma_slot_veldprofiel( $getoond, $basis ),
        arrahma_slot_veldprofiel( $doel_ruw, $basis )
    ) );

    $waarden = [];
    foreach ( $velden as $veld ) {
        $waarden[ $veld ] = ( $veld === 'cp_anders' )
            ? ( ! empty( $_POST[ $veld ] ) ? 1 : 0 )
            : trim( sanitize_text_field( wp_unslash( $_POST[ $veld ] ?? '' ) ) );
    }

    // Een coördinator mag alleen binnen zijn eigen blokken plaatsen; het bestuur mag ook "nog geen groep".
    $doel = (string) ( $waarden['rooster'] ?? '' );
    if ( $doel !== '' && ! isset( $slots[ $doel ] ) ) {
        $klaar( [ false, 'Je mag geen leerlingen in die groep zetten.' ], $id );
    }
    if ( $doel === '' && ! arrahma_is_bestuur() ) {
        $klaar( [ false, 'Kies een groep voor deze leerling.' ], $id );
    }

    $uitkomst = arrahma_sla_inschrijving_op( $id, $waarden, $velden, $les );
    if ( $uitkomst['fouten'] ) {
        set_transient( 'arrahma_beheer_form_' . get_current_user_id(), [
            'id'      => $id,
            'waarden' => $waarden,
            'fouten'  => $uitkomst['fouten'],
        ], 120 );
        $klaar( [ false, 'Niet bewaard.' ], $id, $doel );
    }

    $klaar( [ true, $id === 0 ? 'Leerling toegevoegd. Er is geen e-mail verstuurd.' : 'Wijzigingen opgeslagen.' ], $uitkomst['id'], $doel );
}

// ── Verwerken: exports ───────────────────────────────────────

add_action( 'template_redirect', 'arrahma_verwerk_beheer_export' );

function arrahma_verwerk_beheer_export(): void {
    if ( empty( $_POST['arrahma_export_actie'] ) || ! is_user_logged_in() || ! arrahma_mag_beheer() ) return;
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_arrahma_nonce'] ?? '' ) ), 'arrahma_export' ) ) return;

    $slots = array_keys( arrahma_beheer_slots() );
    if ( ! $slots ) return;

    switch ( sanitize_key( wp_unslash( $_POST['arrahma_export_actie'] ) ) ) {
        case 'inschrijvingen':
            arrahma_export_inschrijvingen_csv( $slots );
            exit;
        case 'aanwezigheid':
            $van = sanitize_text_field( wp_unslash( $_POST['van'] ?? '' ) );
            $tot = sanitize_text_field( wp_unslash( $_POST['tot'] ?? '' ) );
            if ( ! arrahma_geldige_datum( $van ) || ! arrahma_geldige_datum( $tot ) ) { $van = ''; $tot = ''; }
            if ( $van !== '' && $van > $tot ) [ $van, $tot ] = [ $tot, $van ];
            arrahma_export_aanwezigheid_csv( $van, $tot, $slots );
            exit;
        case 'notities':
            arrahma_export_notities_csv( $slots );
            exit;
    }
}

/** Inschrijvingen van de eigen blokken, zonder bankgegevens — die blijven in wp-admin. */
function arrahma_export_inschrijvingen_csv( array $slots ): void {
    global $wpdb;
    $l      = $wpdb->prefix . ARRAHMA_TABLE;
    $d      = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $in     = implode( ',', array_fill( 0, count( $slots ), '%s' ) );
    $rijen  = $wpdb->get_results( $wpdb->prepare(
        "SELECT l.*, d.rooster, d.niveau, d.klas, d.inschrijving_voor, d.status, d.datum_inschrijving
         FROM {$d} d INNER JOIN {$l} l ON l.id = d.inschrijving_id
         WHERE d.rooster IN ({$in}) ORDER BY d.rooster, l.voornaam, l.achternaam", $slots
    ), ARRAY_A );
    $cats   = arrahma_category_labels();

    $out = arrahma_csv_start( 'inschrijvingen' );
    fputcsv( $out, [
        'ID', 'Doelgroep', 'Voornaam', 'Achternaam', 'Geboortedatum', 'Telefoon', 'E-mailadres',
        'Adres', 'Postcode', 'Woonplaats', 'Niveau', 'Groep', 'Klas', 'Status', 'Datum inschrijving',
        'Contactpersoon anders', 'Voornaam CP', 'Achternaam CP', 'Telefoon CP',
    ], ';' );
    foreach ( $rijen as $r ) {
        fputcsv( $out, [
            $r['id'],
            $cats[ $r['inschrijving_voor'] ] ?? $r['inschrijving_voor'],
            $r['voornaam'],
            $r['achternaam'],
            $r['geboortedatum'] ?? '',
            $r['telefoon'],
            $r['email'],
            $r['adres'],
            $r['postcode'],
            $r['woonplaats'],
            arrahma_niveau_label( (string) $r['niveau'] ),
            arrahma_roster_label( (string) $r['rooster'] ),
            arrahma_klassen_van_slot( (string) $r['rooster'] )[ (string) $r['klas'] ] ?? '',
            arrahma_status_label( (string) $r['status'] ),
            $r['datum_inschrijving'],
            $r['cp_anders'] ? 'Ja' : 'Nee',
            $r['cp_voornaam'] ?? '',
            $r['cp_achternaam'] ?? '',
            $r['cp_telefoon'] ?? '',
        ], ';' );
    }
    fclose( $out );
}

// ── Scherm: kalender per groep ───────────────────────────────

/** Maand uit de URL (JJJJ-MM) of de maand van de standaardles. */
function arrahma_maand_uit_request( string $standaard ): string {
    $maand = sanitize_text_field( wp_unslash( $_GET['maand'] ?? '' ) );
    return preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $maand ) ? $maand : substr( $standaard, 0, 7 );
}

function arrahma_maand_verschuif( string $maand, int $stap ): string {
    return ( new DateTimeImmutable( $maand . '-01' ) )->modify( sprintf( '%+d month', $stap ) )->format( 'Y-m' );
}

function arrahma_maand_naam( string $maand ): string {
    return ucfirst( date_i18n( 'F Y', strtotime( $maand . '-15 12:00:00' ) ) );
}

/** Vakanties die in een maand vallen en voor dit blok gelden. */
function arrahma_vakanties_in_maand( string $maand, string $slot ): array {
    $van = $maand . '-01';
    $tot = ( new DateTimeImmutable( $van ) )->format( 'Y-m-t' );
    return array_values( array_filter( arrahma_vakanties(), function ( $v ) use ( $van, $tot, $slot ) {
        return $v['van'] <= $tot && $v['tot'] >= $van && arrahma_vakantie_geldt( $v, $slot );
    } ) );
}

function arrahma_docenten_kalender( string $basis, string $sleutel ): void {
    $eenheid = arrahma_mag_eenheid( $sleutel );
    if ( ! $eenheid ) {
        arrahma_docenten_presentie( $basis, $sleutel ); // toont de nette "geen toegang"-toestand
        return;
    }
    $slot      = $eenheid['slot'];
    $vandaag   = arrahma_vandaag();
    $standaard = arrahma_standaard_lesdatum( $slot );
    $maand     = arrahma_maand_uit_request( $standaard );
    $eerste    = $maand . '-01';
    $laatste   = ( new DateTimeImmutable( $eerste ) )->format( 'Y-m-t' );
    $w         = arrahma_eenheid_weergave( $eenheid );

    arrahma_docenten_kop( [
        'boven'       => $w['boven'],
        'titel'       => $w['titel'],
        'sub'         => $w['sub'],
        'terug_url'   => $basis,
        'terug_label' => 'Groepen',
        'na'          => arrahma_docenten_wissel( $basis, $sleutel, 'kalender', $standaard ) . arrahma_docenten_klasknop( $basis, $eenheid ),
    ] );

    $ids   = arrahma_eenheid_ids( $eenheid );
    $kaart = arrahma_aanwezigheid_kaart( $eerste, $laatste, [ $slot ] )[ $slot ] ?? [];
    $maandlink = function ( string $m ) use ( $basis, $sleutel ) {
        return arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel, 'weergave' => 'kalender', 'maand' => $m ] );
    };

    echo '<div class="arr-kal-layout"><section class="arr-maand" aria-label="' . esc_attr( arrahma_maand_naam( $maand ) ) . '"><div class="arr-maand-kop">'
        . '<a class="arr-klein" href="' . esc_url( $maandlink( arrahma_maand_verschuif( $maand, -1 ) ) ) . '" aria-label="Vorige maand">' . arrahma_icoon( 'links', 18 ) . '</a>'
        . '<strong>' . esc_html( arrahma_maand_naam( $maand ) ) . '</strong>'
        . '<a class="arr-klein" href="' . esc_url( $maandlink( arrahma_maand_verschuif( $maand, 1 ) ) ) . '" aria-label="Volgende maand">' . arrahma_icoon( 'rechts', 18 ) . '</a></div>';

    echo '<div class="arr-raster">';
    foreach ( [ 'Ma', 'Di', 'Wo', 'Do', 'Vr', 'Za', 'Zo' ] as $wd ) echo '<div class="arr-wd">' . $wd . '</div>';
    $leeg = (int) ( new DateTimeImmutable( $eerste ) )->format( 'N' ) - 1;
    echo str_repeat( '<div></div>', $leeg );

    for ( $datum = $eerste; $datum <= $laatste; $datum = arrahma_verschuif_datum( $datum, 1 ) ) {
        $dag   = (int) substr( $datum, 8, 2 );
        $soort = arrahma_dag_soort( $slot, $datum );
        $cls   = 'arr-dag' . ( $datum === $vandaag ? ' is-vandaag' : '' ) . ( $soort['vakantie'] !== '' ? ' is-vak' : '' );
        $num   = '<span class="arr-num">' . $dag . '</span>';

        if ( $soort['soort'] === 'les' && $datum > $vandaag ) {
            // Komende les: er valt niets in te vullen, maar vooruit vastgelegde afmeldingen moeten
            // hier wél te zien zijn — anders is dat precies op de plek onzichtbaar waar je kijkt.
            $afg  = 0;
            foreach ( $kaart[ $datum ] ?? [] as $lid => $st ) {
                if ( $st === 'afgemeld' && in_array( (int) $lid, $ids, true ) ) $afg++;
            }
            $mini = $afg ? '<span class="arr-mini">' . $afg . ' afgem.</span>' : '';
            $url  = arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel, 'datum' => $datum ] );
            echo '<a class="' . $cls . ' is-toekomst' . ( $soort['extra'] ? ' is-extra' : '' ) . '" href="' . esc_url( $url ) . '" aria-label="'
                . esc_attr( arrahma_datum_lang( $datum ) . ': nog niet geweest' . ( $afg ? ', ' . $afg . ' afgemeld' : '' ) ) . '">'
                . $num . arrahma_glyph( 'toekomst' ) . $mini . '</a>';
        } elseif ( $soort['soort'] === 'les' ) {
            $v    = arrahma_voltooiing( $ids, $kaart[ $datum ] ?? [] );
            $mini = ( $v['afwezig'] ? '<span class="arr-mini is-rood">' . (int) $v['afwezig'] . ' afw</span>' : '' )
                  . ( $v['totaal'] ? '<span class="arr-dag-teller">' . (int) $v['ingevuld'] . '/' . (int) $v['totaal'] . '</span>' : '' );
            $url  = arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel, 'datum' => $datum ] );
            echo '<a class="' . $cls . ' is-les' . ( $soort['extra'] ? ' is-extra' : '' ) . '" href="' . esc_url( $url ) . '" aria-label="'
                . esc_attr( arrahma_datum_lang( $datum ) . ': ' . arrahma_staat_label( $v ) ) . '">' . $num . arrahma_glyph( $v['staat'] ) . $mini . '</a>';
        } elseif ( $soort['soort'] === 'vervalt' ) {
            echo '<div class="' . $cls . ' is-vervalt" title="Les vervalt">' . $num . arrahma_glyph( 'vervalt' ) . '<span class="arr-mini">vervalt</span></div>';
        } elseif ( $soort['soort'] === 'vakantie' ) {
            echo '<div class="' . $cls . '" title="' . esc_attr( $soort['vakantie'] ) . '">' . $num . '<span class="arr-mini">vakantie</span></div>';
        } else {
            echo '<div class="' . $cls . '">' . $num . '</div>';
        }
    }
    echo '</div>';
    foreach ( arrahma_vakanties_in_maand( $maand, $slot ) as $v ) {
        echo '<p class="arr-vak-label">' . arrahma_icoon( 'zon', 16 ) . esc_html( $v['naam'] . ' · ' . date_i18n( 'j M', strtotime( $v['van'] . ' 12:00:00' ) )
            . ' t/m ' . date_i18n( 'j M', strtotime( $v['tot'] . ' 12:00:00' ) ) ) . '</p>';
    }
    echo '</section><aside class="arr-kal-zij">';

    echo '<div class="arr-klegenda">'
        . '<span>' . arrahma_glyph( 'klaar' ) . 'Compleet</span><span>' . arrahma_glyph( 'deels' ) . 'Deels ingevuld</span>'
        . '<span>' . arrahma_glyph( 'leeg' ) . 'Niet ingevuld</span><span>' . arrahma_glyph( 'toekomst' ) . 'Nog niet geweest</span>'
        . '<span>' . arrahma_glyph( 'vervalt' ) . 'Les vervalt</span><span><i class="arr-vak-staal"></i>Vakantie</span></div>';

    if ( arrahma_is_lesdag( $slot, $standaard ) && $standaard <= $vandaag ) {
        $v   = arrahma_voltooiing( $ids, arrahma_aanwezigheid_op( $slot, $standaard ) );
        $url = arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel, 'datum' => $standaard ] );
        echo '<div class="arr-volgende"><div><b>' . esc_html( arrahma_weekdag_kort( $standaard ) . ' ' . date_i18n( 'j M', strtotime( $standaard . ' 12:00:00' ) )
            . ( $standaard === $vandaag ? ' · vandaag' : ' · laatste les' ) ) . '</b><span>' . esc_html( ucfirst( arrahma_staat_label( $v ) )
            . ( $v['afwezig'] ? ' · ' . $v['afwezig'] . ' afwezig' : '' ) ) . '</span></div>'
            . '<a class="arr-knop arr-knop-goud arr-knop-klein" href="' . esc_url( $url ) . '">' . ( $v['staat'] === 'klaar' ? 'Openen' : 'Verder' ) . '</a></div>';
    }
    echo '</aside></div>';
}

// ── Scherm: leerling ─────────────────────────────────────────

function arrahma_leeftijd( ?string $geboortedatum ): string {
    if ( ! $geboortedatum || ! arrahma_geldige_datum( $geboortedatum ) ) return '';
    $jaren = ( new DateTimeImmutable( $geboortedatum ) )->diff( new DateTimeImmutable( arrahma_vandaag() ) )->y;
    return $jaren . ' jaar';
}

function arrahma_telefoon_link( string $nummer ): string {
    return 'tel:' . preg_replace( '/[^0-9+]/', '', $nummer );
}

function arrahma_docenten_leerling( string $basis, int $id, string $sleutel ): void {
    // Welke les staat in beeld? Die van de lijst waar je vandaan komt, anders de eerste die je mag
    // zien. De lesvelden van $rij (rooster, klas, niveau, status) zijn daarna die van díe les.
    $rij = arrahma_haal_inschrijving( $id, arrahma_leerling_les_in_beeld( $id, $sleutel ) );
    if ( ! arrahma_mag_leerling( $rij ) ) {
        arrahma_docenten_kop( [ 'boven' => 'Docenten', 'titel' => 'Leerling niet gevonden', 'terug_url' => $basis, 'terug_label' => 'Groepen' ] );
        arrahma_docenten_leeg( 'link', 'Geen toegang', 'Deze leerling bestaat niet of zit niet in jouw groep.', $basis, 'Naar mijn groepen' );
        return;
    }

    $naam      = trim( $rij->voornaam . ' ' . $rij->achternaam );
    $slot      = (string) $rij->rooster;
    $eenheid   = $sleutel !== '' ? arrahma_mag_eenheid( $sleutel ) : null;
    // Kwam je via de zoekresultaten binnen, dan gaat de terugknop daar ook weer heen.
    $gezocht   = isset( $_GET['zoek'] ) ? sanitize_text_field( wp_unslash( $_GET['zoek'] ) ) : '';
    $terug     = $eenheid ? arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel ] ) : $basis;
    if ( $gezocht !== '' ) $terug = arrahma_docenten_link( $basis, [ 'zoek' => $gezocht ] );
    $klas      = arrahma_klassen_van_slot( $slot )[ (string) ( $rij->klas ?? '' ) ] ?? '';
    $leeftijd  = arrahma_leeftijd( $rij->geboortedatum );
    $dt        = arrahma_slot_dag_tijd( $slot );
    $heeft_cp  = ! empty( $rij->cp_anders ) && ( $rij->cp_voornaam || $rij->cp_telefoon );
    $bel_nr    = $heeft_cp && $rij->cp_telefoon ? $rij->cp_telefoon : $rij->telefoon;
    $bel_label = $heeft_cp && $rij->cp_telefoon && $rij->cp_voornaam ? 'Bel ' . $rij->cp_voornaam : 'Bellen';

    $acties = '<div class="arr-acties">'
        . ( $bel_nr ? '<a class="arr-knop arr-knop-wit" href="' . esc_attr( arrahma_telefoon_link( $bel_nr ) ) . '">' . arrahma_icoon( 'tel', 18 ) . esc_html( $bel_label ) . '</a>' : '' )
        . ( $rij->email ? '<a class="arr-knop arr-knop-glas" href="mailto:' . esc_attr( $rij->email ) . '">' . arrahma_icoon( 'mail', 18 ) . 'Mail</a>' : '' )
        . '</div>';

    arrahma_docenten_kop( [
        'boven'       => implode( ' · ', array_filter( [ arrahma_slot_doelgroep( $slot ), (string) $rij->niveau !== '' ? arrahma_niveau_label( (string) $rij->niveau ) : '' ] ) ),
        'titel'       => $naam,
        'sub'         => implode( ' · ', array_filter( [ $leeftijd, $klas, $dt['dag'] . ' ' . arrahma_slot_tijden( $slot )['start'] ] ) ),
        'terug_url'   => $terug,
        'terug_label' => $gezocht !== '' ? 'Zoeken' : ( $eenheid ? arrahma_eenheid_weergave( $eenheid )['titel'] : 'Groepen' ),
        'avatar'      => arrahma_initialen( $naam ),
        'na'          => $acties,
    ] );
    arrahma_docenten_melding();

    // Waar zit deze leerling? Vanuit een zoekresultaat is dat de eerste vraag. Eén regel per les;
    // een les die je niet geeft, staat erbij maar zonder link.
    $lessen = arrahma_leerling_eenheden( $id );
    echo '<div class="arr-inhoud arr-lesregel">';
    foreach ( $lessen as $les ) {
        $r      = (string) $les['rooster'];
        $uit    = in_array( $les['status'], arrahma_inactieve_statussen(), true );
        $heen   = $les['sleutel'] !== '' && arrahma_mag_eenheid( $les['sleutel'] )
            ? arrahma_docenten_link( $basis, [ 'eenheid' => $les['sleutel'] ] )
            : '';
        $regel  = '<span class="arr-nav-tekst"><b>' . esc_html( $les['titel'] ) . '</b><span>'
            . esc_html( ( $les['klas'] ? arrahma_roster_label( $r ) : arrahma_slot_doelgroep( $r ) )
                . ( $uit ? ' · ' . arrahma_status_label( (string) $les['status'] ) : '' ) ) . '</span></span>';
        echo $heen !== ''
            ? '<a class="arr-navrij arr-nav-los' . ( $uit ? ' is-uit' : '' ) . '" href="' . esc_url( $heen ) . '">' . $regel . arrahma_icoon( 'rechts', 18 ) . '</a>'
            : '<div class="arr-navrij arr-nav-los' . ( $uit ? ' is-uit' : '' ) . '">' . $regel . '</div>';
    }
    if ( ! $lessen ) echo '<div class="arr-navrij arr-nav-los"><span class="arr-nav-tekst"><b>Nog geen groep</b></span></div>';
    echo '</div>';

    echo '<div class="arr-inhoud arr-leerling-raster">';
    arrahma_docenten_leerling_aanwezigheid( $rij, $basis, $lessen );
    arrahma_docenten_leerling_afmeldingen( $rij, $sleutel );
    arrahma_docenten_leerling_notities( $rij, $sleutel );

    $gegevens = [];
    if ( $heeft_cp ) {
        $gegevens['Contactpersoon'] = trim( $rij->cp_voornaam . ' ' . $rij->cp_achternaam );
        if ( $rij->cp_telefoon ) $gegevens['Telefoon contactpersoon'] = [ 'tel', $rij->cp_telefoon ];
    }
    if ( $rij->telefoon ) $gegevens['Telefoon'] = [ 'tel', $rij->telefoon ];
    if ( $rij->email )    $gegevens['E-mail']   = [ 'mail', $rij->email ];
    $gegevens['Adres']         = trim( $rij->adres . ', ' . $rij->postcode . ' ' . $rij->woonplaats, ', ' );
    $gegevens['Geboortedatum'] = $rij->geboortedatum ? arrahma_format_date( $rij->geboortedatum ) : '';
    $gegevens['Doelgroep']     = arrahma_is_eigen_les( $slot )
        ? arrahma_slot_doelgroep( $slot )
        : ( arrahma_category_labels()[ $rij->inschrijving_voor ] ?? $rij->inschrijving_voor );
    $gegevens[ count( $lessen ) > 1 ? 'Lessen' : 'Lesmoment' ] = implode( '; ', array_map( function ( $les ) {
        return arrahma_roster_label( (string) $les['rooster'] );
    }, $lessen ) );
    if ( arrahma_mag_betaalgegevens() ) {
        $gegevens['Rekeningnummer']      = (string) $rij->rekeningnummer;
        $gegevens['Naam rekeninghouder'] = (string) $rij->naam_rekeninghouder;
        $gegevens['Betaalwijze']         = (string) $rij->betaalwijze !== '' ? arrahma_betaalwijze_label( (string) $rij->betaalwijze ) : '';
    }

    echo '<section class="arr-kaart arr-kaart-contact"><h3 class="arr-kaart-kop">Contact &amp; gegevens</h3><dl class="arr-dl">';
    foreach ( $gegevens as $label => $waarde ) {
        if ( $waarde === '' || $waarde === null ) continue;
        if ( is_array( $waarde ) ) {
            $href = $waarde[0] === 'tel' ? arrahma_telefoon_link( $waarde[1] ) : 'mailto:' . $waarde[1];
            $html = '<a href="' . esc_attr( $href ) . '">' . esc_html( $waarde[1] ) . '</a>';
        } else {
            $html = esc_html( $waarde );
        }
        echo '<dt>' . esc_html( $label ) . '</dt><dd>' . $html . '</dd>';
    }
    echo '</dl></section></div>';
}

function arrahma_docenten_leerling_aanwezigheid( $rij, string $basis = '', array $lessen = [] ): void {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $slot  = (string) $rij->rooster;
    // Per les: wie twee lessen volgt, heeft twee aparte geschiedenissen. Alleen verstreken lessen
    // tellen; een vooruit vastgelegde afmelding staat bij Afmeldingen hieronder.
    $rows  = $wpdb->get_results( $wpdb->prepare(
        "SELECT lesdatum, status FROM {$table} WHERE inschrijving_id = %d AND rooster = %s AND lesdatum <= %s ORDER BY lesdatum DESC",
        (int) $rij->id, $slot, arrahma_vandaag()
    ) );
    $labels  = arrahma_aanwezig_statussen();
    $letters = arrahma_aanwezig_letters();
    $telling = array_fill_keys( array_keys( $labels ), 0 );
    foreach ( $rows as $row ) {
        if ( isset( $telling[ $row->status ] ) ) $telling[ $row->status ]++;
    }

    echo '<section class="arr-kaart arr-kaart-aanw"><h3 class="arr-kaart-kop">Aanwezigheid</h3>';
    // Volgt de leerling meer lessen, dan kies je hier welke; de link houdt de leerling in beeld.
    if ( count( $lessen ) > 1 && $basis !== '' ) {
        echo '<div class="arr-leswissel" role="group" aria-label="Kies de les">';
        foreach ( $lessen as $les ) {
            $actief = ( (string) $les['rooster'] === $slot );
            $href   = arrahma_docenten_link( $basis, [ 'leerling' => (int) $rij->id, 'eenheid' => $les['sleutel'] ] );
            echo '<a href="' . esc_url( $href ) . '"' . ( $actief ? ' aria-current="true" class="is-actief"' : '' ) . '>'
                . esc_html( arrahma_roster_label( (string) $les['rooster'] ) ) . '</a>';
        }
        echo '</div>';
    }
    if ( ! $rows ) {
        echo '<p class="arr-sub">Nog niets bijgehouden.</p></section>';
        return;
    }
    echo '<div class="arr-telling">';
    foreach ( $telling as $status => $aantal ) {
        echo '<span class="arr-chip c-' . esc_attr( $status ) . '">' . arrahma_icoon( $status, 13 ) . (int) $aantal . ' ' . esc_html( strtolower( $labels[ $status ] ) ) . '</span>';
    }
    echo '</div>';

    $laatste = array_reverse( array_slice( $rows, 0, 8 ) );
    echo '<div class="arr-strip" role="list" aria-label="Laatste ' . count( $laatste ) . ' lessen">';
    foreach ( $laatste as $row ) {
        echo '<i role="listitem" class="c-' . esc_attr( $row->status ) . '" title="' . esc_attr( arrahma_datum_lang( $row->lesdatum ) . ': ' . ( $labels[ $row->status ] ?? $row->status ) ) . '">'
            . esc_html( $letters[ $row->status ] ?? '?' ) . '</i>';
    }
    echo '</div><div class="arr-strip-data"><span>' . esc_html( date_i18n( 'j M', strtotime( $laatste[0]->lesdatum . ' 12:00:00' ) ) ) . '</span><span>laatste '
        . count( $laatste ) . ' lessen</span><span>' . esc_html( date_i18n( 'j M', strtotime( end( $laatste )->lesdatum . ' 12:00:00' ) ) ) . '</span></div>';

    echo '<details class="arr-details"><summary>Alle lessen</summary><ul class="arr-historie">';
    foreach ( $rows as $row ) {
        echo '<li><span>' . esc_html( arrahma_datum_titel( $row->lesdatum ) ) . '</span><span class="arr-chip c-' . esc_attr( $row->status ) . '">'
            . arrahma_icoon( $row->status, 13 ) . esc_html( $labels[ $row->status ] ?? $row->status ) . '</span></li>';
    }
    echo '</ul></details></section>';
}

/**
 * Kaart "Afmeldingen": een leerling vooruit afmelden voor een komende les, en zien wat er al ligt.
 *
 * Opzet als de notities: gewone POST met een eigen nonce per leerling, afgehandeld op
 * template_redirect met een omleiding erna. Geen AJAX — dit is geen tikwerk in een lijst.
 */
function arrahma_docenten_leerling_afmeldingen( $rij, string $sleutel ): void {
    $id   = (int) $rij->id;
    $slot = (string) $rij->rooster;

    echo '<section class="arr-kaart arr-kaart-afmeld" id="afmeldingen"><h3 class="arr-kaart-kop">Afmeldingen</h3>';

    if ( $slot === '' || ! isset( arrahma_roster_labels()[ $slot ] ) ) {
        echo '<p class="arr-sub">Deze leerling zit nog niet in een groep, dus er zijn geen lesdagen om voor af te melden.</p></section>';
        return;
    }

    $komend = arrahma_komende_afmeldingen( $id, $slot );
    $bezet  = [];
    foreach ( $komend as $r ) $bezet[ $r['lesdatum'] ] = $r['status'];

    // Lesdagen tot de horizon; vakanties en vervallen lessen vallen er in arrahma_lesdata_in_periode al uit.
    $vanaf  = arrahma_verschuif_datum( arrahma_vandaag(), 1 );
    $tot    = arrahma_verschuif_datum( arrahma_vandaag(), ARRAHMA_AFMELD_DAGEN );
    $dagen  = array_values( array_diff( arrahma_lesdata_in_periode( $slot, $vanaf, $tot ), array_keys( $bezet ) ) );

    if ( $dagen ) {
        echo '<form method="post" class="arr-afmeld-form">'
            . '<input type="hidden" name="arrahma_afmeld_actie" value="afmelden">'
            . '<input type="hidden" name="leerling" value="' . $id . '">'
            . '<input type="hidden" name="rooster" value="' . esc_attr( $slot ) . '">'
            . '<input type="hidden" name="eenheid" value="' . esc_attr( $sleutel ) . '">'
            . '<input type="hidden" name="_arrahma_nonce" value="' . esc_attr( wp_create_nonce( 'arrahma_afmelding_' . $id ) ) . '">'
            . '<label class="arr-sr" for="arr-afmeld-datum">Lesdag om voor af te melden</label>'
            . '<select id="arr-afmeld-datum" name="datum" required>';
        foreach ( array_slice( $dagen, 0, 40 ) as $d ) {
            echo '<option value="' . esc_attr( $d ) . '">' . esc_html( arrahma_datum_titel( $d ) ) . '</option>';
        }
        echo '</select>'
            . '<div class="arr-notitie-voet"><span class="arr-sub">De docent ziet de afmelding op de dag zelf al ingevuld staan</span>'
            . '<button type="submit" class="arr-knop arr-knop-goud arr-knop-klein">Afmelden</button></div></form>';
    } else {
        echo '<p class="arr-sub">Geen komende lesdagen om voor af te melden.</p>';
    }

    if ( ! $komend ) {
        echo '<p class="arr-sub">Nog geen afmeldingen voor komende lessen.</p></section>';
        return;
    }

    echo '<ul class="arr-historie arr-afmeld-lijst">';
    foreach ( $komend as $r ) {
        $is_afmelding = ( $r['status'] === 'afgemeld' );
        echo '<li><span>' . esc_html( arrahma_datum_titel( $r['lesdatum'] ) ) . '</span>'
            . '<span class="arr-chip c-' . esc_attr( $r['status'] ) . '">' . arrahma_icoon( $r['status'], 13 )
            . esc_html( arrahma_aanwezig_statussen()[ $r['status'] ] ?? $r['status'] ) . '</span>';
        if ( $is_afmelding ) {
            echo '<form method="post" class="arr-afmeld-weg">'
                . '<input type="hidden" name="arrahma_afmeld_actie" value="intrekken">'
                . '<input type="hidden" name="leerling" value="' . $id . '">'
                . '<input type="hidden" name="rooster" value="' . esc_attr( $slot ) . '">'
                . '<input type="hidden" name="eenheid" value="' . esc_attr( $sleutel ) . '">'
                . '<input type="hidden" name="datum" value="' . esc_attr( $r['lesdatum'] ) . '">'
                . '<input type="hidden" name="_arrahma_nonce" value="' . esc_attr( wp_create_nonce( 'arrahma_afmelding_' . $id ) ) . '">'
                . '<button type="submit" class="arr-knop-link">Ongedaan maken</button></form>';
        }
        echo '</li>';
    }
    echo '</ul></section>';
}

function arrahma_docenten_leerling_notities( $rij, string $sleutel ): void {
    $id     = (int) $rij->id;
    $velden = function ( string $actie, int $notitie = 0 ) use ( $id, $sleutel ) {
        return '<input type="hidden" name="arrahma_notitie_actie" value="' . esc_attr( $actie ) . '">'
            . '<input type="hidden" name="leerling" value="' . $id . '">'
            . '<input type="hidden" name="eenheid" value="' . esc_attr( $sleutel ) . '">'
            . ( $notitie ? '<input type="hidden" name="notitie" value="' . $notitie . '">' : '' )
            . '<input type="hidden" name="_arrahma_nonce" value="' . esc_attr( wp_create_nonce( 'arrahma_notitie_' . $id ) ) . '">';
    };

    echo '<section class="arr-kaart arr-kaart-notities" id="notities"><h3 class="arr-kaart-kop">Notities</h3>';
    echo '<form method="post" class="arr-notitie-form">' . $velden( 'toevoegen' )
        . '<label class="arr-sr" for="arr-nieuwe-notitie">Nieuwe notitie</label>'
        . '<textarea id="arr-nieuwe-notitie" name="tekst" rows="3" maxlength="' . ARRAHMA_NOTITIE_MAX . '" placeholder="Schrijf een notitie…" required></textarea>'
        . '<div class="arr-notitie-voet"><span class="arr-sub">Zichtbaar voor alle docenten en het bestuur</span><button type="submit" class="arr-knop arr-knop-goud arr-knop-klein">Opslaan</button></div></form>';

    $notities = arrahma_notities_van( $id );
    if ( ! $notities ) echo '<p class="arr-sub">Nog geen notities.</p>';
    foreach ( $notities as $n ) {
        $meta = arrahma_gebruiker_naam( (int) $n->auteur ) . ' · ' . date_i18n( 'j M, H:i', strtotime( $n->aangemaakt_op ) )
              . ( $n->gewijzigd_op ? ' · aangepast' : '' );
        echo '<article class="arr-notitie"><small>' . esc_html( $meta ) . '</small><p>' . nl2br( esc_html( $n->tekst ) ) . '</p>';
        if ( arrahma_mag_notitie_wijzigen( $n ) ) {
            echo '<details class="arr-details"><summary>Aanpassen</summary>'
                . '<form method="post" class="arr-notitie-form">' . $velden( 'wijzigen', (int) $n->id )
                . '<label class="arr-sr" for="arr-notitie-' . (int) $n->id . '">Notitie aanpassen</label>'
                . '<textarea id="arr-notitie-' . (int) $n->id . '" name="tekst" rows="3" maxlength="' . ARRAHMA_NOTITIE_MAX . '" required>' . esc_textarea( $n->tekst ) . '</textarea>'
                . '<div class="arr-notitie-voet"><button type="submit" class="arr-knop arr-knop-goud arr-knop-klein">Opslaan</button></div></form>'
                . '<form method="post" onsubmit="return confirm(\'Deze notitie verwijderen?\')">' . $velden( 'verwijderen', (int) $n->id )
                . '<button type="submit" class="arr-knop arr-knop-gevaar arr-knop-klein">Verwijderen</button></form></details>';
        }
        echo '</article>';
    }
    echo '</section>';
}

// ── Scherm: maandoverzicht bestuur ───────────────────────────

/** Eenheden in het maandoverzicht: per blok met leerlingen óf zijn klassen. */
function arrahma_bestuur_eenheden(): array {
    $aantallen = arrahma_actieve_aantallen_per_slot();
    $uit = [];
    foreach ( array_keys( arrahma_roster_labels() ) as $slot ) {
        if ( empty( $aantallen[ $slot ] ) ) continue;
        $klassen = arrahma_klassen_van_slot( $slot );
        if ( ! $klassen ) {
            $uit[ $slot ] = arrahma_eenheid( $slot );
            continue;
        }
        foreach ( array_keys( $klassen ) as $klas_id ) {
            $eenheid = arrahma_eenheid( $klas_id );
            if ( $eenheid ) $uit[ $klas_id ] = $eenheid;
        }
    }
    return $uit;
}

function arrahma_docenten_bestuur( string $basis ): void {
    $vandaag  = arrahma_vandaag();
    $maand    = arrahma_maand_uit_request( $vandaag );
    $eerste   = $maand . '-01';
    $laatste  = ( new DateTimeImmutable( $eerste ) )->format( 'Y-m-t' );
    $eenheden = arrahma_bestuur_eenheden();
    $kaart    = arrahma_aanwezigheid_kaart( $eerste, $laatste );
    $gestart  = arrahma_eerste_lesdata();
    $link     = function ( string $m ) use ( $basis ) { return arrahma_docenten_link( $basis, [ 'bestuur' => 1, 'maand' => $m ] ); };

    $nav = '<div class="arr-maandnav"><a class="arr-rond" href="' . esc_url( $link( arrahma_maand_verschuif( $maand, -1 ) ) ) . '" aria-label="Vorige maand">' . arrahma_icoon( 'links', 20 ) . '</a>'
        . '<a class="arr-rond" href="' . esc_url( $link( arrahma_maand_verschuif( $maand, 1 ) ) ) . '" aria-label="Volgende maand">' . arrahma_icoon( 'rechts', 20 ) . '</a></div>';
    arrahma_docenten_kop( [
        'boven'       => 'Bestuur · ' . arrahma_maand_naam( $maand ),
        'titel'       => 'Alle groepen',
        'sub'         => 'Klik op een les om de presentielijst te openen.',
        'terug_url'   => $basis,
        'terug_label' => 'Groepen',
        'na'          => $nav,
    ] );

    // Tellingen voor de zijbalk: alleen verstreken lessen van deze maand.
    $lessen = 0; $compleet = 0; $ingevuld = 0; $aanwezig = 0; $open = [];
    $dagen  = [];
    for ( $d = $eerste; $d <= $laatste; $d = arrahma_verschuif_datum( $d, 1 ) ) $dagen[] = $d;

    echo '<div class="arr-bestuur"><div class="arr-tijdlijn-wrap"><table class="arr-tijdlijn"><thead><tr><th class="arr-gl" scope="col">Groep</th>';
    foreach ( $dagen as $d ) {
        $wd = (int) ( new DateTimeImmutable( $d ) )->format( 'N' );
        echo '<th scope="col" class="' . ( $wd >= 6 ? 'is-we' : '' ) . ( $d === $vandaag ? ' is-vandaag' : '' ) . '">'
            . esc_html( date_i18n( 'D', strtotime( $d . ' 12:00:00' ) ) ) . '<br>' . (int) substr( $d, 8, 2 ) . '</th>';
    }
    echo '</tr></thead><tbody>';

    foreach ( $eenheden as $sleutel => $eenheid ) {
        $w   = arrahma_eenheid_weergave( $eenheid );
        $ids = arrahma_eenheid_ids( $eenheid );
        echo '<tr><th scope="row" class="arr-gn"><b>' . esc_html( $w['boven'] . ' · ' . $w['titel'] ) . '</b><span>' . esc_html( $w['sub'] ) . '</span></th>';
        foreach ( $dagen as $d ) {
            $soort = arrahma_dag_soort( $eenheid['slot'], $d );
            $cls   = ( $soort['vakantie'] !== '' ? 'is-vak' : '' ) . ( $d === $vandaag ? ' is-vandaag' : '' );
            $inh   = '';
            if ( $soort['soort'] === 'les' && $d > $vandaag ) {
                // Telt niet mee in de cijfers hieronder, maar vooruit afgemelde leerlingen zijn hier
                // wel te zien — en de dag is aanklikbaar om er alvast af te melden.
                $afg = 0;
                foreach ( $kaart[ $eenheid['slot'] ][ $d ] ?? [] as $lid => $st ) {
                    if ( $st === 'afgemeld' && in_array( (int) $lid, $ids, true ) ) $afg++;
                }
                $url = arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel, 'datum' => $d ] );
                $inh = '<a href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $w['titel'] . ', ' . arrahma_datum_lang( $d ) . ': nog niet geweest'
                    . ( $afg ? ', ' . $afg . ' afgemeld' : '' ) ) . '">' . arrahma_glyph( 'toekomst' )
                    . ( $afg ? '<span class="arr-mini">' . $afg . '</span>' : '' ) . '</a>';
            } elseif ( $soort['soort'] === 'les' ) {
                $v = arrahma_voltooiing( $ids, $kaart[ $eenheid['slot'] ][ $d ] ?? [] );
                // Tellen pas vanaf de eerste ingevulde les van dit blok (daarvoor was de groep nog niet begonnen).
                if ( $v['totaal'] && isset( $gestart[ $eenheid['slot'] ] ) && $d >= $gestart[ $eenheid['slot'] ] ) {
                    $lessen++;
                    $ingevuld += $v['ingevuld'];
                    $aanwezig += ( $v['per']['aanwezig'] ?? 0 ) + ( $v['per']['te_laat'] ?? 0 );
                    if ( $v['staat'] === 'klaar' ) {
                        $compleet++;
                    } elseif ( $d < $vandaag ) {
                        $open[] = [ 'w' => $w, 'd' => $d, 'v' => $v, 'sleutel' => $sleutel ];
                    }
                }
                $url = arrahma_docenten_link( $basis, [ 'eenheid' => $sleutel, 'datum' => $d ] );
                $inh = '<a href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $w['titel'] . ', ' . arrahma_datum_lang( $d ) . ': ' . arrahma_staat_label( $v ) ) . '">' . arrahma_glyph( $v['staat'] ) . '</a>';
            } elseif ( $soort['soort'] === 'vervalt' ) {
                $inh = '<span title="Les vervalt">' . arrahma_glyph( 'vervalt' ) . '</span>';
            }
            echo '<td class="' . trim( $cls ) . '">' . $inh . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';

    // Zijbalk
    echo '<aside class="arr-zij"><div class="arr-cijfers">'
        . '<div class="arr-cijfer"><strong>' . ( $lessen ? round( $compleet / $lessen * 100 ) . '%' : '–' ) . '</strong><span>lessen compleet ingevuld</span></div>'
        . '<div class="arr-cijfer"><strong>' . ( $ingevuld ? round( $aanwezig / $ingevuld * 100 ) . '%' : '–' ) . '</strong><span>aanwezig of te laat</span></div></div>';

    echo '<div class="arr-zij-blok"><h3>Niet ingevuld</h3>';
    usort( $open, function ( $a, $b ) { return strcmp( $b['d'], $a['d'] ); } );
    if ( ! $open ) echo '<p class="arr-sub">Alle verstreken lessen zijn ingevuld.</p>';
    foreach ( array_slice( $open, 0, 8 ) as $o ) {
        $url = arrahma_docenten_link( $basis, [ 'eenheid' => $o['sleutel'], 'datum' => $o['d'] ] );
        echo '<a class="arr-let' . ( $o['v']['staat'] === 'leeg' ? ' is-rood' : '' ) . '" href="' . esc_url( $url ) . '"><b>' . esc_html( $o['w']['boven'] . ' · ' . $o['w']['titel'] ) . '</b>'
            . '<span>' . esc_html( date_i18n( 'D j M', strtotime( $o['d'] . ' 12:00:00' ) ) . ' · ' . arrahma_staat_label( $o['v'] ) ) . '</span></a>';
    }
    echo '</div><div class="arr-zij-blok"><h3>Vaak afwezig zonder bericht</h3>';
    $signaal = arrahma_signaallijst();
    if ( ! $signaal ) echo '<p class="arr-sub">Niemand ' . (int) ARRAHMA_SIGNAAL_DREMPEL . '× of vaker in ' . (int) ARRAHMA_SIGNAAL_WEKEN . ' weken.</p>';
    foreach ( array_slice( $signaal, 0, 8 ) as $r ) {
        $tel = ! empty( $r->cp_anders ) && $r->cp_telefoon ? $r->cp_telefoon : $r->telefoon;
        echo '<a class="arr-let" href="' . esc_url( arrahma_docenten_link( $basis, [ 'leerling' => (int) $r->id ] ) ) . '"><b>'
            . esc_html( trim( $r->voornaam . ' ' . $r->achternaam ) . ' · ' . (int) $r->aantal . '×' ) . '</b><span>'
            . esc_html( arrahma_slot_doelgroep( (string) $r->rooster ) . ' · laatst ' . date_i18n( 'j M', strtotime( $r->laatste . ' 12:00:00' ) ) . ( $tel ? ' · ' . $tel : '' ) ) . '</span></a>';
    }
    echo '</div><p class="arr-sub"><a href="' . esc_url( admin_url( 'admin.php?page=arrahma-aanwezigheid' ) ) . '">Exports en overzicht per groep in wp-admin</a></p></aside></div>';

    echo '<div class="arr-klegenda arr-klegenda-breed">'
        . '<span>' . arrahma_glyph( 'klaar' ) . 'Compleet</span><span>' . arrahma_glyph( 'deels' ) . 'Deels ingevuld</span>'
        . '<span>' . arrahma_glyph( 'leeg' ) . 'Niet ingevuld</span><span>' . arrahma_glyph( 'toekomst' ) . 'Nog niet geweest</span>'
        . '<span>' . arrahma_glyph( 'vervalt' ) . 'Les vervalt</span><span><i class="arr-vak-staal"></i>Vakantie</span></div>';
}

// ── Iconen en huisstijl ──────────────────────────────────────

/** SVG-sprite; elke status heeft een eigen vorm, zodat kleur nooit de enige aanwijzing is. */
function arrahma_docenten_iconen(): string {
    return '<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><defs>'
        . '<symbol id="arr-i-aanwezig" viewBox="0 0 24 24"><path d="M5 12.5l4.2 4.2L19 7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
        . '<symbol id="arr-i-te_laat" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M12 7.5V12l3 2" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></symbol>'
        . '<symbol id="arr-i-afgemeld" viewBox="0 0 24 24"><rect x="3.8" y="6" width="16.4" height="12" rx="2.2" fill="none" stroke="currentColor" stroke-width="2.1"/><path d="M4.5 7l7.5 6 7.5-6" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linejoin="round"/></symbol>'
        . '<symbol id="arr-i-afwezig" viewBox="0 0 24 24"><path d="M7 7l10 10M17 7L7 17" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></symbol>'
        . '<symbol id="arr-i-links" viewBox="0 0 24 24"><path d="M14.5 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
        . '<symbol id="arr-i-rechts" viewBox="0 0 24 24"><path d="M9.5 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
        . '<symbol id="arr-i-zoek" viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M16 16l4.5 4.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></symbol>'
        . '<symbol id="arr-i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></symbol>'
        . '<symbol id="arr-i-lijst" viewBox="0 0 24 24"><path d="M9 7h11M9 12h11M9 17h11" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><circle cx="4.5" cy="7" r="1.4" fill="currentColor"/><circle cx="4.5" cy="12" r="1.4" fill="currentColor"/><circle cx="4.5" cy="17" r="1.4" fill="currentColor"/></symbol>'
        . '<symbol id="arr-i-kal" viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="15" rx="3" fill="none" stroke="currentColor" stroke-width="2.1"/><path d="M3.5 10h17M8 3v4M16 3v4" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"/></symbol>'
        . '<symbol id="arr-i-tel" viewBox="0 0 24 24"><path d="M6.6 3.8l2.6-.4 1.6 4.2-1.9 1.4a11 11 0 005.5 5.5l1.4-1.9 4.2 1.6-.4 2.6a2 2 0 01-2.1 1.7A15.6 15.6 0 014.9 5.9a2 2 0 011.7-2.1z" fill="currentColor"/></symbol>'
        . '<symbol id="arr-i-mail" viewBox="0 0 24 24"><rect x="3.5" y="6" width="17" height="12" rx="2.2" fill="none" stroke="currentColor" stroke-width="2.1"/><path d="M4.5 7.3l7.5 5.7 7.5-5.7" fill="none" stroke="currentColor" stroke-width="2.1"/></symbol>'
        . '<symbol id="arr-i-wolk" viewBox="0 0 24 24"><path d="M7 18h10a4 4 0 00.6-8A6 6 0 006.2 9.3 4.4 4.4 0 007 18z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M9 13.5l2 2 4-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
        . '<symbol id="arr-i-zon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 2.5v2.4M12 19.1v2.4M2.5 12h2.4M19.1 12h2.4M5.3 5.3L7 7M17 17l1.7 1.7M5.3 18.7L7 17M17 7l1.7-1.7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></symbol>'
        . '<symbol id="arr-i-link" viewBox="0 0 24 24"><path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"/></symbol>'
        . '<symbol id="arr-i-klok" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7.5V12l3 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></symbol>'
        . '<symbol id="arr-g-leeg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8" fill="#fff" stroke="#98a4a9" stroke-width="2"/></symbol>'
        . '<symbol id="arr-g-deels" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8" fill="#fff" stroke="#db9f30" stroke-width="2"/><path d="M12 4a8 8 0 010 16z" fill="#db9f30"/></symbol>'
        . '<symbol id="arr-g-klaar" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="#2e7d32"/><path d="M7.5 12.3l3 3 6-6.3" fill="none" stroke="#fff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
        . '<symbol id="arr-g-toekomst" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8" fill="none" stroke="#b5bfc2" stroke-width="2" stroke-dasharray="2.6 2.6"/></symbol>'
        . '<symbol id="arr-g-vervalt" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8" fill="none" stroke="#b5bfc2" stroke-width="2"/><path d="M6.5 17.5l11-11" stroke="#b5bfc2" stroke-width="2"/></symbol>'
        . '</defs></svg>';
}

function arrahma_docenten_css(): string {
    // Huisstijl van vereniging-arrahma.nl: Open Sans, leisteen #323F44 (header/footer), goud #DB9F30
    // (knoppen), tekst #272727, pilvormige knoppen. Roboto Slab alleen voor datums, zoals de koranteksten op de site.
    // Alles hangt onder .arr-doc, zodat het thema er niet in kan grijpen en andersom.
    // Lettertypen: de site laadt Open Sans en Roboto Slab zelf (Elementor, lokaal); geen Google-verzoek hier.
    return '<style>
.arr-doc{--leisteen:#323f44;--leisteen-diep:#263034;--leisteen-zacht:#e7ebec;--goud:#db9f30;--goud-diep:#a8741a;--goud-zacht:#f8ecd3;
  --inkt:#272727;--muted:#66727a;--lijn:#e2e6e7;--vlak:#fff;--grond:#eef1f1;--groen:#2e7d32;--groen-zacht:#e3f1e4;--rood:#c62828;--rood-zacht:#fbe6e6;
  --sans:"Open Sans",system-ui,-apple-system,"Segoe UI",sans-serif;--slab:"Roboto Slab",Georgia,serif;
  --breedte:640px;width:100%;margin:0;background:var(--grond);color:var(--inkt);font-family:var(--sans);font-size:15px;line-height:1.45;
  min-height:100vh;min-height:100dvh;-webkit-font-smoothing:antialiased}
.arr-doc .arr-hoofd{max-width:var(--breedte);margin:0 auto;padding-bottom:24px}
.arr-doc *{box-sizing:border-box}
.arr-doc a{color:var(--leisteen)}
.arr-doc h2,.arr-doc h3{font-family:var(--sans);letter-spacing:0;text-transform:none}
.arr-doc :focus-visible{outline:3px solid rgba(219,159,48,.6);outline-offset:2px}
.arr-doc .arr-i{flex:none;display:inline-block;vertical-align:middle}
.arr-doc .arr-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.arr-doc .arr-sub{color:var(--muted);font-size:.84rem;margin:0}
.arr-doc .arr-muted{color:var(--muted)}

.arr-doc .arr-kop{background:var(--leisteen-diep);color:#fff;padding:16px max(18px,calc((100% - var(--breedte))/2 + 18px)) 18px;display:grid;gap:12px}
.arr-doc .arr-kop-na{display:grid;gap:12px}
.arr-doc .arr-kop-acties{display:grid;grid-auto-flow:column;grid-auto-columns:1fr;gap:8px}
.arr-doc .arr-kop-acties .arr-knop{width:100%;padding:0 10px}
.arr-doc .arr-kop-rij{display:flex;justify-content:space-between;align-items:center;gap:8px;min-height:24px}
.arr-doc .arr-terug{display:inline-flex;align-items:center;gap:4px;color:#cfd6d8;font-size:.84rem;font-weight:600;text-decoration:none}
.arr-doc .arr-terug:hover{color:#fff}
.arr-doc .arr-boven{font-size:.7rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--goud);text-align:right}
.arr-doc .arr-kop-rij>.arr-boven:first-child{text-align:left}
.arr-doc .arr-kop-titel{display:flex;gap:14px;align-items:center}
.arr-doc .arr-kop-titel>div{flex:1;min-width:0}
.arr-doc .arr-kop h2{margin:0;color:#fff;font-size:1.35rem;font-weight:700;line-height:1.2;text-wrap:balance}
.arr-doc .arr-kop-sub{margin:2px 0 0;color:#b9c3c6;font-size:.85rem}
.arr-doc .arr-wissel{display:grid;grid-template-columns:1fr 1fr;background:rgba(255,255,255,.08);border-radius:50px;padding:4px;gap:4px}
.arr-doc .arr-wissel a{display:flex;justify-content:center;align-items:center;gap:6px;min-height:38px;border-radius:50px;font-weight:600;font-size:.86rem;color:#cfd6d8;text-decoration:none}
.arr-doc .arr-wissel a[aria-current]{background:#fff;color:var(--leisteen-diep)}
.arr-doc .arr-datumnav{display:grid;grid-template-columns:44px 1fr 44px;align-items:center;gap:8px}
.arr-doc .arr-maandnav{display:flex;gap:8px}
.arr-doc .arr-rond{width:44px;height:44px;border-radius:50%;display:grid;place-items:center;background:rgba(255,255,255,.1);color:#fff;text-decoration:none}
.arr-doc a.arr-rond:hover{background:var(--goud);color:var(--inkt)}
.arr-doc .arr-rond.is-uit{opacity:.3}
.arr-doc .arr-datum{text-align:center}
.arr-doc .arr-datum strong{display:block;font-family:var(--slab);font-weight:600;font-size:1.15rem}
.arr-doc .arr-datum small{color:#b9c3c6;font-size:.8rem}
.arr-doc .arr-pill{display:inline-block;background:var(--goud);color:var(--inkt);font-size:.68rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;border-radius:50px;padding:2px 8px;vertical-align:1px}

.arr-doc .arr-knop{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:0 22px;border-radius:50px;font:700 .92rem/1.2 var(--sans);cursor:pointer;text-align:center;text-decoration:none;border:2px solid transparent;transition:background-color .15s,color .15s,border-color .15s}
.arr-doc button.arr-knop{appearance:none;-webkit-appearance:none;box-shadow:none;text-transform:none;letter-spacing:0}
.arr-doc .arr-knop-goud{background:var(--goud);border-color:var(--goud);color:#fff}
.arr-doc .arr-knop-goud:hover{background:var(--goud-diep);border-color:var(--goud-diep);color:#fff}
.arr-doc .arr-knop-leisteen{background:var(--leisteen);border-color:var(--leisteen);color:#fff}
.arr-doc .arr-knop-leisteen:hover{background:var(--leisteen-diep)}
.arr-doc .arr-knop-leisteen:disabled{opacity:.5;cursor:wait}
.arr-doc .arr-knop-rand{background:#fff;border:1.5px solid var(--leisteen);color:var(--leisteen)}
.arr-doc .arr-knop-rand:hover{background:var(--leisteen);color:#fff}
.arr-doc .arr-knop-wit{background:#fff;color:var(--leisteen-diep);min-height:44px}
.arr-doc .arr-knop-glas{background:rgba(255,255,255,.1);color:#fff;min-height:44px}
.arr-doc .arr-knop-licht-op-donker{background:rgba(255,255,255,.1);color:#fff;min-height:42px;justify-self:start}
.arr-doc .arr-knop-licht-op-donker:hover{background:var(--goud);color:var(--inkt)}
.arr-doc .arr-knop-gevaar{background:#fff;border:1.5px solid var(--rood);color:var(--rood)}
.arr-doc .arr-knop-gevaar:hover{background:var(--rood);color:#fff}
.arr-doc .arr-knop-klein{min-height:40px;padding:0 16px;font-size:.84rem}
.arr-doc .arr-linkje{color:var(--leisteen);font-weight:600;font-size:.88rem;text-align:center;text-decoration-color:var(--goud);text-underline-offset:3px}

.arr-doc .arr-melding{margin:12px 16px 0;padding:10px 14px;border-radius:14px;background:#fbf3e3;border:1px solid #efd4a0;font-size:.9rem}
.arr-doc .arr-melding.is-ok{background:var(--groen-zacht);border-color:#b5d9b8}
.arr-doc .arr-inhoud{padding:16px;display:grid;gap:12px}

.arr-doc .arr-chip{display:inline-flex;align-items:center;gap:4px;border-radius:50px;padding:2px 9px 2px 6px;font-size:.74rem;font-weight:700;font-variant-numeric:tabular-nums;white-space:nowrap}
.arr-doc .c-aanwezig{background:var(--groen-zacht);color:var(--groen)}
.arr-doc .c-te_laat{background:var(--goud-zacht);color:#7a5410}
.arr-doc .c-afgemeld{background:var(--leisteen-zacht);color:var(--leisteen)}
.arr-doc .c-afwezig{background:var(--rood-zacht);color:var(--rood)}
.arr-doc .c-neutraal{background:var(--grond);color:var(--leisteen)}
.arr-doc .arr-telling{display:flex;gap:6px;flex-wrap:wrap}

/* Inloggen */
.arr-doc .arr-login{background:var(--leisteen-diep);min-height:100vh;min-height:100dvh;display:flex;justify-content:center}
.arr-doc .arr-login-kolom{width:100%;max-width:480px;display:flex;flex-direction:column}
.arr-doc .arr-login-top{padding:44px 28px 30px;display:grid;justify-items:center;gap:16px;text-align:center;color:#fff}
.arr-doc .arr-login-top img{width:150px;height:auto}
.arr-doc .arr-login-top p{margin:6px 0 0;color:#b9c3c6;max-width:30ch}
.arr-doc .arr-woordmerk{font-size:1.8rem;letter-spacing:.08em}
.arr-doc .arr-login-top .arr-boven{text-align:center}
.arr-doc .arr-login-kaart{flex:1;background:var(--grond);border-radius:28px 28px 0 0;padding:26px 22px 32px;display:grid;gap:14px;align-content:start}
.arr-doc .arr-login-kaart form{display:grid;gap:14px;margin:0}
.arr-doc .arr-login-kaart form p{margin:0;display:grid;gap:6px}
.arr-doc .arr-login-kaart label{font-size:.82rem;font-weight:700;color:#4b565b;padding-left:14px}
.arr-doc .arr-login-kaart input[type=text],.arr-doc .arr-login-kaart input[type=password]{width:100%;font:inherit;min-height:50px;padding:0 18px;border:1.5px solid #d5dadb;border-radius:50px;background:#fff;color:var(--inkt)}
.arr-doc .arr-login-kaart input[type=text]:focus,.arr-doc .arr-login-kaart input[type=password]:focus{outline:none;border-color:var(--leisteen);box-shadow:0 0 0 3px rgba(219,159,48,.35)}
.arr-doc .arr-login-kaart .login-remember label{display:flex;align-items:center;gap:10px;font-weight:400;font-size:.88rem;padding-left:6px;color:var(--inkt)}
.arr-doc .arr-login-kaart input[type=checkbox]{width:20px;height:20px;accent-color:var(--leisteen)}
.arr-doc .arr-login-kaart input[type=submit]{appearance:none;-webkit-appearance:none;width:100%;min-height:50px;border-radius:50px;border:2px solid var(--goud);background:var(--goud);color:#fff;font:700 .95rem var(--sans);cursor:pointer}
.arr-doc .arr-login-kaart input[type=submit]:hover{background:var(--goud-diep);border-color:var(--goud-diep)}

/* Mijn groepen */
.arr-doc .arr-samenvatting{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.arr-doc .arr-samenvatting div{background:rgba(255,255,255,.08);border-radius:14px;padding:10px 12px}
.arr-doc .arr-samenvatting strong{display:block;font-family:var(--slab);font-size:1.3rem;color:#fff;font-variant-numeric:tabular-nums}
.arr-doc .arr-samenvatting span{font-size:.72rem;color:#b9c3c6}
.arr-doc .arr-samenvatting .is-rood strong{color:#ff9e9e}
.arr-doc .arr-filters{display:flex;gap:6px;overflow-x:auto;padding:12px 16px 8px;scrollbar-width:none}
.arr-doc .arr-filters button{appearance:none;-webkit-appearance:none;margin:0;box-shadow:none;flex:none;min-height:38px;padding:0 14px;border-radius:50px;border:1.5px solid var(--lijn);background:#fff;font:700 .8rem var(--sans);color:var(--leisteen);cursor:pointer;text-transform:none;letter-spacing:0}
.arr-doc .arr-filters button[aria-pressed=true]{background:var(--leisteen);border-color:var(--leisteen);color:#fff}
.arr-doc .arr-filters button.is-rood[aria-pressed=true]{background:var(--rood);border-color:var(--rood)}
.arr-doc .arr-filters button:disabled{opacity:.45;cursor:default}
.arr-doc .arr-dg{background:var(--vlak);border-top:1px solid var(--lijn);border-bottom:1px solid var(--lijn);margin-top:-1px}
.arr-doc .arr-dg summary{list-style:none;display:flex;align-items:center;gap:10px;padding:14px 16px;cursor:pointer;min-height:48px}
.arr-doc .arr-dg summary::-webkit-details-marker{display:none}
.arr-doc .arr-dg summary b{font-size:.95rem}
.arr-doc .arr-dg summary span{font-size:.78rem;color:var(--muted)}
.arr-doc .arr-open-tel{color:var(--rood)!important;font-weight:800}
.arr-doc .arr-dg summary .arr-i{margin-left:auto;transition:transform .2s;color:var(--muted)}
.arr-doc .arr-dg[open] summary .arr-i{transform:rotate(90deg)}
.arr-doc .arr-rij-g{display:flex;align-items:center;gap:10px;padding:11px 16px;min-height:48px;border-top:1px solid var(--lijn);text-decoration:none;color:var(--inkt);font-size:.88rem}
.arr-doc .arr-rij-g:hover{background:var(--grond)}
.arr-doc .arr-rij-g b{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:600}
.arr-doc .arr-wanneer{color:var(--muted);font-size:.76rem;white-space:nowrap}
.arr-doc .arr-lrij .arr-badge{min-width:86px}
/* Een lange klasnaam mag de regel niet opeten: één regel, afgekapt, en de naam houdt voorrang.
   De bovengrens is bewust een vaste maat: een percentage telt niet mee als de browser de
   minimumbreedte van de regel uitrekent, en dan duwt zulke tekst alsnog de hele pagina breder. */
.arr-doc .arr-badge{flex:0 1 auto;min-width:62px;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:center;border-radius:50px;padding:3px 8px;font-size:.72rem;font-weight:800;background:var(--grond);color:var(--muted)}
.arr-doc .arr-badge.is-open{background:var(--rood-zacht);color:var(--rood)}
.arr-doc .arr-badge.is-ok{background:var(--groen-zacht);color:var(--groen)}
.arr-doc .arr-badge.is-vandaag{background:var(--goud);color:var(--inkt)}
.arr-doc .arr-rij-g[hidden],.arr-doc .arr-dg[hidden]{display:none}

/* Presentielijst */
.arr-doc .arr-voortgang{background:var(--vlak);padding:12px 18px;border-bottom:1px solid var(--lijn);display:grid;gap:8px}
.arr-doc .arr-voortgang-rij{display:flex;justify-content:space-between;font-size:.85rem;font-variant-numeric:tabular-nums}
.arr-doc .arr-balk{height:6px;border-radius:6px;background:var(--leisteen-zacht);overflow:hidden}
.arr-doc .arr-balk i{display:block;height:100%;width:0;background:var(--goud);border-radius:6px;transition:width .25s}
.arr-doc .arr-st-legenda{display:grid;grid-template-columns:34px 1fr repeat(4,44px);gap:4px;align-items:center;padding:10px 12px 6px 18px;font-size:.62rem;font-weight:700;color:var(--muted);text-align:center;text-transform:uppercase;letter-spacing:.04em}
.arr-doc .arr-st-legenda span:nth-child(2){text-align:left}
.arr-doc .arr-presentie{background:var(--vlak);border-top:1px solid var(--lijn)}
.arr-doc .arr-sectie{margin:0;font-size:.7rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--goud-diep);padding:14px 18px 6px;background:var(--grond);border-bottom:1px solid var(--lijn)}
.arr-doc .arr-rij-leeg{padding:12px 18px}
.arr-doc .arr-rij{display:flex;align-items:center;gap:10px;padding:8px 12px 8px 18px;border-bottom:1px solid var(--lijn);transition:background-color .15s}
.arr-doc .arr-av{flex:none;width:34px;height:34px;border-radius:50%;display:grid;place-items:center;font-size:.72rem;font-weight:800;color:var(--leisteen);background:var(--leisteen-zacht)}
.arr-doc .arr-av-groot{width:52px;height:52px;font-size:1rem;background:var(--goud);color:var(--inkt)}
.arr-doc .arr-naam{flex:1;min-width:0}
.arr-doc .arr-naam a{display:block;font-weight:600;color:var(--inkt);text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.arr-doc .arr-naam a:hover{text-decoration:underline}
.arr-doc .arr-naam small{display:block;font-size:.74rem;font-weight:600;min-height:1.1em}
.arr-doc .arr-naam small.is-leeg{color:var(--muted);font-weight:400}
.arr-doc .arr-naam small.is-fout{color:var(--rood)}
.arr-doc .arr-naam small.t-aanwezig{color:var(--groen)}
.arr-doc .arr-naam small.t-te_laat{color:#7a5410}
.arr-doc .arr-naam small.t-afgemeld{color:var(--leisteen)}
.arr-doc .arr-naam small.t-afwezig{color:var(--rood)}
.arr-doc .arr-st{display:flex;gap:4px}
.arr-doc .arr-st-tekst{display:none}
.arr-doc .arr-st button{appearance:none;-webkit-appearance:none;margin:0;padding:0;box-shadow:none;width:44px;height:44px;border-radius:50px;display:inline-flex;align-items:center;justify-content:center;gap:6px;font:600 .82rem var(--sans);border:1.5px solid var(--lijn);color:#8a969b;background:#fff;cursor:pointer;transition:background-color .15s,color .15s,border-color .15s}
.arr-doc .arr-st button:hover{border-color:var(--leisteen);color:var(--leisteen);background:#fff}
/* Op een komende les kun je alleen afmelden; die knoppen moeten dicht ogen vóór je ze aantikt. */
.arr-doc .arr-st button:disabled{opacity:.4;cursor:not-allowed;border-style:dashed;background:#f7f8f9}
.arr-doc .arr-st button:disabled:hover{border-color:var(--lijn);color:#8a969b;background:#f7f8f9}
.arr-doc .arr-st button[aria-pressed=true][data-s=aanwezig]{background:var(--groen);border-color:var(--groen);color:#fff}
.arr-doc .arr-st button[aria-pressed=true][data-s=te_laat]{background:var(--goud);border-color:var(--goud);color:var(--inkt)}
.arr-doc .arr-st button[aria-pressed=true][data-s=afgemeld]{background:var(--leisteen);border-color:var(--leisteen);color:#fff}
.arr-doc .arr-st button[aria-pressed=true][data-s=afwezig]{background:var(--rood);border-color:var(--rood);color:#fff}
.arr-doc .arr-rij.is-bezig .arr-st{opacity:.6}
.arr-doc .arr-rij.is-fout{background:#fff8f8;box-shadow:inset 3px 0 0 var(--rood)}
.arr-doc .arr-actiebalk{position:sticky;bottom:0;z-index:2;padding:14px 16px calc(14px + env(safe-area-inset-bottom,0px));background:linear-gradient(to top,var(--grond) 72%,rgba(238,241,241,0));display:flex;gap:10px;align-items:center}
.arr-doc .arr-opgeslagen{flex:1;display:flex;align-items:center;gap:6px;font-size:.82rem;color:var(--muted)}
.arr-doc .arr-opgeslagen .arr-i{color:var(--groen)}
.arr-doc .arr-opgeslagen.is-fout{color:var(--rood)}
.arr-doc .arr-opgeslagen.is-fout .arr-i{color:var(--rood)}

/* Selectie en bulkbalk */
.arr-doc .arr-kies-balk{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:14px 16px 4px;font-size:.86rem}
.arr-doc .arr-kies-alles{display:inline-flex;align-items:center;gap:10px;font-weight:600;min-height:44px;cursor:pointer}
.arr-doc .arr-kies{display:grid;place-items:center;width:34px;min-height:44px;margin:-8px 0;cursor:pointer}
.arr-doc .arr-kies input,.arr-doc .arr-kies-alles input{width:22px;height:22px;accent-color:var(--leisteen);cursor:pointer}
.arr-doc .arr-bulk[hidden]{display:none}
.arr-doc .arr-bulk{flex:1;display:grid;gap:8px;background:var(--leisteen-diep);color:#fff;border-radius:18px;padding:12px 14px;box-shadow:0 12px 30px -16px rgba(0,0,0,.6)}
.arr-doc .arr-bulk-kop{display:flex;justify-content:space-between;align-items:center;gap:10px;font-size:.88rem}
.arr-doc .arr-bulk-wis{appearance:none;-webkit-appearance:none;background:none;border:0;padding:6px 2px;color:#cfd6d8;font:600 .82rem var(--sans);text-decoration:underline;cursor:pointer}
.arr-doc .arr-bulk-wis:hover{color:#fff}
.arr-doc .arr-bulk-knoppen{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px}
.arr-doc button.arr-bulk-knop{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:44px;padding:0 8px;border-radius:50px;border:1.5px solid rgba(255,255,255,.25);background:rgba(255,255,255,.06);color:#fff;font:700 .82rem var(--sans);cursor:pointer;text-transform:none;letter-spacing:0;white-space:nowrap}
.arr-doc button.arr-bulk-knop:hover{background:#fff;color:var(--leisteen-diep);border-color:#fff}
.arr-doc button.arr-bulk-knop:disabled{opacity:.5;cursor:wait}
.arr-doc button.arr-bulk-knop.is-leeg{grid-column:1/-1;border-style:dashed}
.arr-doc .arr-actiebalk.is-bulk{flex-direction:column;align-items:stretch;gap:8px}
.arr-doc .arr-actiebalk.is-bulk .arr-opgeslagen{flex:none}

/* Klassen beheren */
.arr-doc .arr-klasrij{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:10px 0;border-top:1px solid var(--lijn)}
.arr-doc .arr-klasrij .arr-knop{white-space:nowrap}
.arr-doc .arr-klasrij:first-of-type{border-top:0}
.arr-doc .arr-klas-naam{display:flex;gap:8px;flex:1;min-width:220px;margin:0}
.arr-doc .arr-klas-nieuw{display:flex;gap:8px;margin:8px 0 0;flex-wrap:wrap}
.arr-doc .arr-klasrij input[type=text],.arr-doc .arr-klas-nieuw input[type=text]{flex:1;min-width:140px;font:inherit;min-height:44px;padding:0 14px;border:1.5px solid #d5dadb;border-radius:50px;background:#fff;color:var(--inkt)}
.arr-doc .arr-klasrij form,.arr-doc .arr-klas-nieuw{align-items:center}
.arr-doc .arr-lrij{display:flex;align-items:center;gap:10px;padding:8px 0;border-top:1px solid var(--lijn);cursor:pointer}
.arr-doc .arr-lrij:first-child{border-top:0}
.arr-doc .arr-lrij:hover{background:var(--grond)}
.arr-doc .arr-lrij[hidden]{display:none}
.arr-doc .arr-lnaam{flex:1;min-width:0;display:grid}
.arr-doc .arr-lnaam b{font-size:.92rem}
.arr-doc .arr-lnaam span{font-size:.76rem;color:var(--muted)}
.arr-doc #arr-indeling{display:grid;gap:0;margin:0}
.arr-doc .arr-klas-bulk{position:sticky;bottom:12px;z-index:2;margin-top:12px}
.arr-doc .arr-bulk-actie{display:flex;gap:8px;align-items:center}
.arr-doc .arr-bulk-actie select{flex:1;min-width:0;font:inherit;min-height:44px;padding:0 14px;border-radius:50px;border:1.5px solid rgba(255,255,255,.3);background:#fff;color:var(--inkt)}
.arr-doc .arr-bulk-actie select:focus-visible{outline:3px solid rgba(219,159,48,.6);outline-offset:2px}
.arr-doc button.arr-bulk-knop.is-primair{flex:none;background:var(--goud);border-color:var(--goud);color:#fff}
.arr-doc button.arr-bulk-knop.is-primair:hover{background:var(--goud-diep);border-color:var(--goud-diep);color:#fff}
.arr-doc button.arr-bulk-knop:disabled{opacity:.45;cursor:default}
.arr-doc button.arr-bulk-knop.is-primair:disabled{background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.2);color:#cfd6d8}
.arr-doc #arr-klas-filters{padding:0 0 8px}

/* Zoekoverlay: ligt over de pagina heen, zoals Spotlight */
.arr-doc .arr-spot{position:fixed;inset:0;z-index:999;display:flex;justify-content:center;padding:12px;overscroll-behavior:contain}
@media (max-width:699px){.arr-doc .arr-spot-kaart{margin-top:3vh;max-height:90vh;max-height:90dvh}}
.arr-doc .arr-spot[hidden]{display:none}
.arr-doc .arr-spot-achter{position:absolute;inset:0;background:rgba(14,20,22,.55);backdrop-filter:blur(3px)}
/* Kolom met een vaste kop en één schuifbaar deel: het zoekveld blijft staan, de lijst scrollt.
   min-height:0 is daarbij het hele punt — zonder dat weigert een flexkind te krimpen en krijgt
   de lijst nooit een eigen hoogte om in te schuiven. dvh houdt rekening met het toetsenbord. */
.arr-doc .arr-spot-kaart{position:relative;width:100%;max-width:560px;margin-top:8vh;align-self:flex-start;background:#fff;border-radius:22px;box-shadow:0 30px 70px -25px rgba(0,0,0,.65);display:flex;flex-direction:column;min-height:0;max-height:84vh;max-height:84dvh;overflow:hidden}
.arr-doc .arr-spot-veld{flex:none;display:flex;align-items:center;gap:10px;margin:0;padding:12px 14px;border-bottom:1px solid var(--lijn);color:var(--muted)}
.arr-doc .arr-spot-veld>svg{flex:none}
.arr-doc .arr-spot-veld input{flex:1;min-width:0;border:0;background:none;font:inherit;font-size:1.05rem;color:var(--inkt);min-height:44px;padding:0}
.arr-doc .arr-spot-veld input:focus{outline:none}
.arr-doc .arr-spot-sluit{flex:none;appearance:none;-webkit-appearance:none;border:1px solid var(--lijn);background:var(--grond);color:var(--muted);font:700 .72rem var(--sans);padding:6px 10px;border-radius:8px;cursor:pointer}
.arr-doc .arr-spot-sluit:hover{background:var(--leisteen);color:#fff;border-color:var(--leisteen)}
.arr-doc .arr-spot-uit{flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:8px 14px 14px;-webkit-overflow-scrolling:touch}
.arr-doc .arr-spot-uit.is-bezig{opacity:.55}
.arr-doc .arr-spot-uit .arr-kaart{background:none;border:0;border-radius:0;padding:0;gap:0}
.arr-doc .arr-spot-hint{margin:10px 2px;color:var(--muted);font-size:.86rem}
.arr-doc .arr-spot-uit .arr-nav.is-actief{background:var(--leisteen-zacht)}
body.arr-spot-open{overflow:hidden}

/* Zoeken: loepje in de kop op de telefoon, een veld zodra er ruimte is */
.arr-doc .arr-zoekknop{flex:none;align-self:center;display:grid;place-items:center;width:44px;height:44px;margin-left:auto;border:1px solid rgba(255,255,255,.18);border-radius:50%;background:rgba(255,255,255,.08);color:#dbe2e4;text-decoration:none}
.arr-doc .arr-zoekknop:hover{background:rgba(255,255,255,.2);color:#fff}
.arr-doc .arr-zoekkop{display:none}
.arr-doc .arr-zoekgroot{display:flex;gap:8px;margin:0}
.arr-doc .arr-zoekgroot .arr-zoek{flex:1;min-width:0}
.arr-doc .arr-zoekgroot .arr-knop{flex:none}
.arr-doc .arr-navrij.is-uit .arr-nav-tekst b{color:var(--muted);text-decoration:line-through}
.arr-doc .arr-nav>.arr-av{flex:none}
.arr-doc .arr-lesregel{padding-bottom:0}

/* Beheer: overzicht, leerlingenlijst en formulier */
.arr-doc .arr-tussenkop{margin:16px 0 2px;font-size:.72rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--goud-diep)}
.arr-doc .arr-tussenkop:first-of-type{margin-top:4px}

/* Eén tikbare regel met een pijl, in plaats van een knop per actie. */
.arr-doc .arr-navrij{display:flex;align-items:center;gap:2px;border-top:1px solid var(--lijn)}
.arr-doc .arr-navrij:first-of-type{border-top:0}
.arr-doc .arr-nav{flex:1;min-width:0;display:flex;align-items:center;gap:10px;min-height:56px;padding:8px 10px;margin:0 -10px;border-radius:16px;text-decoration:none;color:inherit}
.arr-doc .arr-nav:hover{background:var(--grond)}
.arr-doc .arr-nav>svg{flex:none;color:var(--muted)}
.arr-doc .arr-nav-tekst{flex:1;min-width:0;display:grid;gap:1px}
.arr-doc .arr-nav-tekst b{font-size:.94rem;line-height:1.3}
.arr-doc .arr-nav-tekst span{font-size:.78rem;color:var(--muted)}
.arr-doc .arr-nav-los{border:1px solid var(--lijn);border-radius:20px;background:var(--vlak);padding:4px 14px;text-decoration:none;color:inherit}
.arr-doc .arr-nav-los:hover{background:var(--leisteen-zacht)}

/* Rustige tekstknop voor tweede-keus acties; geen tweede pil naast de eerste. */
.arr-doc .arr-stil{flex:none;appearance:none;-webkit-appearance:none;border:0;background:none;font:800 .82rem var(--sans);color:var(--goud-diep);text-decoration:none;cursor:pointer;padding:10px 12px;border-radius:50px;min-height:44px;display:inline-flex;align-items:center;white-space:nowrap}
.arr-doc .arr-stil:hover{background:var(--grond);color:var(--inkt)}
.arr-doc .arr-stil.is-gevaar{color:var(--rood)}
.arr-doc .arr-stil.is-gevaar:hover{background:var(--rood-zacht);color:var(--rood)}

/* Eén duidelijke hoofdactie bovenaan een scherm. */
.arr-doc .arr-hoofdactie{display:flex;align-items:center;gap:12px;background:var(--vlak);border:1px solid var(--lijn);border-radius:20px;padding:14px 16px;text-decoration:none;color:inherit}
.arr-doc .arr-hoofdactie:hover{border-color:var(--goud);background:#fffdf8}
.arr-doc .arr-hoofdactie>svg{flex:none;color:var(--muted)}
.arr-doc .arr-hoofdactie-icoon{flex:none;width:42px;height:42px;border-radius:50%;display:grid;place-items:center;background:var(--goud);color:#fff}
.arr-doc .arr-hoofdactie-tekst{flex:1;min-width:0;display:grid;gap:1px}
.arr-doc .arr-hoofdactie-tekst b{font-size:.96rem}
.arr-doc .arr-hoofdactie-tekst span{font-size:.78rem;color:var(--muted)}

.arr-doc .arr-kaart-top{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:0 -12px 0 0}

/* Exports: ingeklapt, want zelden nodig. */
.arr-doc .arr-vouw{padding:0}
.arr-doc .arr-vouw>summary{display:flex;align-items:center;gap:10px;padding:16px;cursor:pointer;list-style:none;min-height:44px}
.arr-doc .arr-vouw>summary::-webkit-details-marker{display:none}
.arr-doc .arr-vouw>summary .arr-sub{flex:1;min-width:0}
.arr-doc .arr-vouw>summary>svg{flex:none;color:var(--muted);transition:transform .2s}
.arr-doc .arr-vouw[open]>summary>svg{transform:rotate(90deg)}
.arr-doc .arr-vouw-inhoud{padding:0 16px 8px;display:grid}
.arr-doc .arr-exportrij{display:flex;align-items:center;gap:8px 12px;flex-wrap:wrap;margin:0;padding:12px 0;border-top:1px solid var(--lijn)}
.arr-doc .arr-exportrij>.arr-nav-tekst{flex:1 1 150px}
.arr-doc .arr-exportrij>.arr-stil{margin-left:auto}
/* De periode hoort onder de titelregel, niet ernaast: anders duwt hij de titel weg. */
.arr-doc .arr-exportrij .arr-periode{flex:1 1 100%;order:3;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:0}
.arr-doc .arr-exportrij .arr-veld input{border-radius:12px}

/* Opslaanbalk onder het formulier. */
.arr-doc .arr-opslaanbalk{position:sticky;bottom:12px;z-index:2;display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--leisteen-diep);color:#fff;border-radius:18px;padding:10px 12px 10px 16px;box-shadow:0 12px 30px -16px rgba(0,0,0,.6)}
.arr-doc .arr-opslaanbalk .arr-sub{color:#b9c3c6}
.arr-doc .arr-opslaanbalk .arr-knop{min-width:150px}
.arr-doc .arr-afsluiter{display:grid;gap:8px;justify-items:start;margin:4px 0 0;padding:0 2px}

.arr-doc .arr-zoek{width:100%;font:inherit;min-height:44px;padding:0 16px;border:1.5px solid #d5dadb;border-radius:50px;background:#fff;color:var(--inkt)}
.arr-doc .arr-zoek:focus-visible{outline:3px solid rgba(219,159,48,.5);outline-offset:2px}
.arr-doc a.arr-lnaam{text-decoration:none;color:inherit}
.arr-doc .arr-lrij.is-uit .arr-lnaam b{color:var(--muted);text-decoration:line-through}
.arr-doc .arr-velden{display:grid;gap:10px}
.arr-doc .arr-veld{display:grid;gap:4px;margin:0}
.arr-doc .arr-veld label,.arr-doc .arr-vast-label{font-size:.76rem;font-weight:800;letter-spacing:.04em;color:var(--muted);text-transform:uppercase}
.arr-doc .arr-vast{display:block;min-height:44px;padding:10px 0 0;font-weight:600}
.arr-doc .arr-veld input,.arr-doc .arr-veld select{font:inherit;min-height:44px;padding:0 14px;border:1.5px solid #d5dadb;border-radius:14px;background:#fff;color:var(--inkt);width:100%}
.arr-doc .arr-veld input:focus-visible,.arr-doc .arr-veld select:focus-visible{outline:3px solid rgba(219,159,48,.5);outline-offset:2px}
.arr-doc .arr-aan{display:flex;align-items:center;gap:10px;font-size:.9rem;min-height:44px}
.arr-doc .arr-aan input{width:20px;height:20px}
.arr-doc .arr-knoprij{display:flex;gap:10px;flex-wrap:wrap;margin:0}
.arr-doc .arr-knoprij .arr-knop{flex:1;min-width:180px}
.arr-doc .arr-form{display:grid;gap:12px;margin:0}
.arr-doc .arr-klasrij input[type=date]{font:inherit;min-height:44px;padding:0 12px;border:1.5px solid #d5dadb;border-radius:14px;background:#fff;color:var(--inkt)}

/* Kalender */
.arr-doc .arr-maand{background:var(--vlak);margin:14px 12px 0;border-radius:22px;padding:14px 10px 12px;border:1px solid var(--lijn)}
.arr-doc .arr-maand-kop{display:flex;justify-content:space-between;align-items:center;padding:0 4px 10px}
.arr-doc .arr-maand-kop strong{font-family:var(--slab);font-weight:600;font-size:1.1rem;color:var(--leisteen)}
.arr-doc .arr-klein{width:40px;height:40px;border-radius:50%;display:grid;place-items:center;background:var(--grond);color:var(--leisteen);text-decoration:none}
.arr-doc .arr-klein:hover{background:var(--leisteen-zacht)}
.arr-doc .arr-raster{display:grid;grid-template-columns:repeat(7,1fr);gap:3px}
.arr-doc .arr-wd{font-size:.66rem;font-weight:800;color:var(--muted);text-align:center;padding-bottom:4px;letter-spacing:.04em}
.arr-doc .arr-dag{min-height:58px;border-radius:12px;display:flex;flex-direction:column;align-items:center;gap:3px;padding-top:6px;font-size:.8rem;font-weight:600;color:#9aa4a8;font-variant-numeric:tabular-nums;position:relative;text-decoration:none}
.arr-doc .arr-dag.is-les{color:var(--inkt);background:var(--grond)}
.arr-doc .arr-dag.is-les:hover{background:var(--leisteen-zacht)}
.arr-doc .arr-dag.is-vak{background:repeating-linear-gradient(135deg,#f3ead7 0 6px,#f8f1e3 6px 12px);color:#a08450}
.arr-doc .arr-dag.is-vandaag{box-shadow:inset 0 0 0 2px var(--goud)}
.arr-doc .arr-dag.is-toekomst{background:#fff;border:1.5px dashed #cdd4d6;color:var(--muted)}
.arr-doc .arr-dag.is-vervalt .arr-num{text-decoration:line-through}
.arr-doc .arr-dag.is-extra::after{content:"extra";position:absolute;top:-6px;right:-2px;background:var(--goud);color:var(--inkt);font-size:.52rem;font-weight:800;border-radius:50px;padding:1px 5px;text-transform:uppercase}
.arr-doc .arr-mini{font-size:.6rem;font-weight:800;line-height:1}
.arr-doc .arr-mini.is-rood{color:var(--rood)}
.arr-doc .arr-dag-teller{display:none;font-size:.66rem;color:var(--muted);font-weight:700}
.arr-doc .arr-vak-label{display:flex;align-items:center;gap:8px;font-size:.76rem;font-weight:700;color:#8a6a2c;margin:10px 6px 0}
.arr-doc .arr-klegenda{display:grid;grid-template-columns:1fr 1fr;gap:8px 12px;margin:12px 16px 0;font-size:.76rem;color:#4b565b}
.arr-doc .arr-klegenda span{display:flex;align-items:center;gap:8px}
.arr-doc .arr-klegenda-breed{grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin:0 20px 8px}
.arr-doc .arr-vak-staal{display:inline-block;width:18px;height:14px;border-radius:4px;background:repeating-linear-gradient(135deg,#eadcbd 0 4px,#f8f1e3 4px 8px)}
.arr-doc .arr-volgende{margin:14px 12px 0;background:var(--vlak);border-radius:18px;border:1px solid var(--lijn);padding:12px 16px;display:flex;justify-content:space-between;align-items:center;gap:10px}
.arr-doc .arr-volgende div{display:grid}
.arr-doc .arr-volgende span{font-size:.8rem;color:var(--muted)}

/* Leerling */
.arr-doc .arr-acties{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px}
.arr-doc .arr-kaart{background:var(--vlak);border-radius:20px;padding:16px;border:1px solid var(--lijn);display:grid;gap:10px}
.arr-doc .arr-kaart-kop{margin:0;font-size:.7rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--goud-diep)}
.arr-doc .arr-dl{display:grid;grid-template-columns:auto 1fr;gap:6px 14px;margin:0;font-size:.88rem}
.arr-doc .arr-dl dt{color:var(--muted)}
.arr-doc .arr-dl dd{margin:0;font-weight:600;overflow-wrap:anywhere}
.arr-doc .arr-strip{display:flex;gap:4px}
.arr-doc .arr-strip i{flex:1;height:30px;border-radius:8px;display:grid;place-items:center;font-style:normal;font-size:.72rem;font-weight:800}
.arr-doc .arr-strip-data{display:flex;justify-content:space-between;font-size:.66rem;color:var(--muted);margin-top:-4px}
.arr-doc .arr-details summary{cursor:pointer;color:var(--leisteen);font-weight:600;font-size:.86rem}
/* Vooraf afmelden: banner op een komende les, en de afmeldkaart op de leerlingpagina. */
.arr-doc .arr-melding.arr-vooruit{background:#eef4f6;border-color:#cfe0e6}
.arr-doc .arr-afmeld-form{display:flex;flex-direction:column;gap:8px;margin-top:4px}
.arr-doc .arr-afmeld-form select{width:100%;padding:10px 12px;border:1px solid var(--lijn);border-radius:12px;font:inherit;background:#fff}
.arr-doc .arr-afmeld-lijst li{flex-wrap:wrap}
.arr-doc .arr-afmeld-weg{margin-left:auto}
.arr-doc .arr-knop-link{background:none;border:0;padding:0;font:inherit;color:var(--muted);text-decoration:underline;cursor:pointer}
.arr-doc .arr-knop-link:hover{color:var(--rood)}
.arr-doc .arr-dag.is-toekomst .arr-mini{background:#eef4f6;color:#4a6670}
/* Meerdere lessen: kies op de leerlingpagina welke les in beeld is. */
.arr-doc .arr-leswissel{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 12px}
.arr-doc .arr-leswissel a{padding:6px 12px;border-radius:16px;border:1px solid var(--lijn);font-size:.82rem;line-height:1.3;text-decoration:none;color:var(--inkt);background:#fff;max-width:100%;white-space:normal;overflow-wrap:anywhere}
/* Een nowrap-pil maakt de kaart breder dan de kolom: in een grid telt de min-content-breedte,
   en daarbij negeert de browser max-width:100%. Daarom mogen de pillen afbreken. */
.arr-doc .arr-leerling-raster > *{min-width:0}
.arr-doc .arr-leswissel a.is-actief{background:var(--leisteen);border-color:var(--leisteen);color:#fff}
.arr-doc .arr-leswissel a:focus-visible{outline:2px solid var(--goud);outline-offset:2px}
.arr-doc .arr-lesregel .arr-navrij + .arr-navrij{margin-top:8px}
.arr-doc .arr-navrij.is-uit{opacity:.6}
.arr-doc .arr-historie{list-style:none;margin:8px 0 0;padding:0}
.arr-doc .arr-historie li{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:6px 0;border-top:1px solid var(--lijn);font-size:.86rem}
.arr-doc .arr-notitie-form{display:grid;gap:8px;margin:0}
.arr-doc .arr-notitie-form textarea{width:100%;font:inherit;color:var(--inkt);padding:12px 16px;border:1.5px solid #d5dadb;border-radius:18px;min-height:84px;background:#fff;resize:vertical}
.arr-doc .arr-notitie-form textarea:focus{outline:none;border-color:var(--leisteen);box-shadow:0 0 0 3px rgba(219,159,48,.35)}
.arr-doc .arr-notitie-voet{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.arr-doc .arr-notitie{display:grid;gap:4px;padding-top:10px;border-top:1px solid var(--lijn)}
.arr-doc .arr-notitie small{color:var(--muted);font-size:.76rem}
.arr-doc .arr-notitie p{margin:0;font-size:.9rem}
.arr-doc .arr-notitie .arr-details{display:grid;gap:8px}
.arr-doc .arr-notitie form+form{margin-top:8px}

/* Lege toestanden */
.arr-doc .arr-leeg{display:grid;justify-items:center;text-align:center;gap:12px;padding:48px 28px}
.arr-doc .arr-leeg-icoon{width:72px;height:72px;border-radius:50%;background:var(--goud-zacht);display:grid;place-items:center;color:var(--goud-diep)}
.arr-doc .arr-leeg-icoon.is-leisteen{background:var(--leisteen-zacht);color:var(--leisteen)}
.arr-doc .arr-leeg h3{margin:0;font-size:1.15rem;color:var(--inkt)}
.arr-doc .arr-leeg p{margin:0;color:var(--muted);max-width:32ch}

/* Maandoverzicht bestuur */
.arr-doc .arr-bestuur{display:grid;grid-template-columns:minmax(0,1fr) 280px;align-items:start}
.arr-doc .arr-tijdlijn-wrap{overflow-x:auto;padding:18px 16px}
.arr-doc .arr-tijdlijn{border-collapse:separate;border-spacing:0 6px;font-size:.8rem;min-width:100%}
.arr-doc .arr-tijdlijn thead th{font-weight:700;color:var(--muted);font-size:.64rem;text-align:center;padding:0 0 4px;font-variant-numeric:tabular-nums;min-width:24px;text-transform:lowercase;background:none;border:0}
.arr-doc .arr-tijdlijn th.arr-gl{text-align:left;font-size:.68rem;letter-spacing:.1em;text-transform:uppercase}
.arr-doc .arr-tijdlijn th.is-we{color:var(--leisteen)}
.arr-doc .arr-tijdlijn thead th.is-vandaag{color:var(--goud-diep)}
.arr-doc .arr-tijdlijn td,.arr-doc .arr-tijdlijn .arr-gn{background:var(--vlak);height:42px;text-align:center;padding:0;border:0;border-top:1px solid var(--lijn);border-bottom:1px solid var(--lijn)}
.arr-doc .arr-tijdlijn .arr-gn{text-align:left;padding:6px 12px;border-left:1px solid var(--lijn);border-radius:12px 0 0 12px;min-width:170px;max-width:210px;position:sticky;left:0;z-index:1;font-weight:400;line-height:1.25}
.arr-doc .arr-gn b{display:block;font-size:.82rem}
.arr-doc .arr-gn span{color:var(--muted);font-size:.7rem}
.arr-doc .arr-tijdlijn td:last-child{border-right:1px solid var(--lijn);border-radius:0 12px 12px 0}
.arr-doc .arr-tijdlijn td.is-vak{background:repeating-linear-gradient(135deg,#f3ead7 0 5px,#f8f1e3 5px 10px)}
.arr-doc .arr-tijdlijn td.is-vandaag{background:var(--goud-zacht)}
.arr-doc .arr-tijdlijn a{display:grid;place-items:center;height:100%;border-radius:8px}
.arr-doc .arr-tijdlijn a:hover{background:var(--leisteen-zacht)}
.arr-doc .arr-zij{background:var(--vlak);border-left:1px solid var(--lijn);padding:20px;display:grid;gap:18px;align-content:start;min-height:100%}
.arr-doc .arr-zij h3{margin:0 0 8px;font-size:.72rem;letter-spacing:.12em;text-transform:uppercase;color:var(--goud-diep)}
.arr-doc .arr-zij-blok{display:grid;gap:8px}
.arr-doc .arr-let{display:grid;gap:2px;padding:10px 12px;border-radius:12px;background:var(--grond);font-size:.8rem;text-decoration:none;color:var(--inkt)}
.arr-doc .arr-let:hover{background:var(--leisteen-zacht)}
.arr-doc .arr-let b{font-size:.84rem}
.arr-doc .arr-let span{color:var(--muted)}
.arr-doc .arr-let.is-rood{background:var(--rood-zacht)}
.arr-doc .arr-cijfers{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.arr-doc .arr-cijfer{background:var(--grond);border-radius:14px;padding:12px}
.arr-doc .arr-cijfer strong{display:block;font-family:var(--slab);font-size:1.5rem;color:var(--leisteen);font-variant-numeric:tabular-nums}
.arr-doc .arr-cijfer span{font-size:.74rem;color:var(--muted)}

@media (max-width:900px){.arr-doc .arr-bestuur{grid-template-columns:1fr}.arr-doc .arr-zij{border-left:0;border-top:1px solid var(--lijn)}}
@media (max-width:380px){.arr-doc .arr-st{gap:2px}.arr-doc .arr-st button{width:40px;height:40px}.arr-doc .arr-st-legenda{grid-template-columns:30px 1fr repeat(4,40px);gap:2px}.arr-doc .arr-rij{padding-left:10px;gap:6px}.arr-doc .arr-kies{width:30px}}
@media (prefers-reduced-motion:reduce){.arr-doc *{transition:none!important}}
/* Schermbreedtes per scherm */
.arr-doc.scherm-overzicht{--breedte:1040px}
.arr-doc.scherm-lijst{--breedte:960px}
.arr-doc.scherm-kalender,.arr-doc.scherm-leerling{--breedte:1120px}
.arr-doc.scherm-bestuur{--breedte:1480px}

/* Tablet en groter: statusknoppen met tekst */
@media (min-width:700px){
  .arr-doc .arr-badge{max-width:260px}
  .arr-doc .arr-zoekknop{display:none}
  .arr-doc .arr-zoekkop{display:flex;align-items:center;gap:8px;flex:0 1 280px;margin-left:auto;padding:0 14px;min-height:44px;border-radius:50px;background:rgba(255,255,255,.1);color:#cfd6d8}
  .arr-doc .arr-zoekkop:focus-within{background:#fff;color:var(--leisteen-diep)}
  .arr-doc .arr-zoekkop>svg{flex:none}
  .arr-doc .arr-zoekkop input{flex:1;min-width:0;border:0;background:none;font:inherit;font-size:.86rem;color:inherit;padding:0;min-height:40px}
  .arr-doc .arr-zoekkop input::placeholder{color:currentColor;opacity:.75}
  .arr-doc .arr-zoekkop input:focus{outline:none}
  .arr-doc .arr-st{gap:6px}
  .arr-doc .arr-st button{width:auto;min-width:108px;height:42px;padding:0 14px}
  .arr-doc .arr-st-tekst{display:inline}
  .arr-doc .arr-st-legenda{display:none}
  .arr-doc .arr-rij{padding:10px 18px}
  .arr-doc .arr-voortgang{margin:16px 16px 0;border:1px solid var(--lijn);border-radius:18px}
  .arr-doc .arr-presentie{margin:12px 16px 0;border:1px solid var(--lijn);border-radius:18px;overflow:hidden}
  .arr-doc .arr-rij:last-child{border-bottom:0}
  .arr-doc .arr-actiebalk{padding-inline:16px}
  .arr-doc .arr-actiebalk.is-bulk{flex-direction:row;align-items:center}
  .arr-doc .arr-bulk{display:flex;align-items:center;justify-content:space-between;gap:16px}
  .arr-doc .arr-bulk-knoppen{display:flex;flex-wrap:wrap;justify-content:flex-end}
  .arr-doc button.arr-bulk-knop.is-leeg{grid-column:auto}
  .arr-doc .arr-bulk-actie{max-width:460px;margin-left:auto}
}

/* Desktop */
@media (min-width:960px){
  /* Titel op een eigen regel en de knoppen daaronder in één rij: naast elkaar lopen ze bij een lange
     groepsnaam door de titel heen. */
  .arr-doc .arr-kop{padding-top:22px;padding-bottom:24px}
  .arr-doc .arr-kop h2{font-size:1.75rem}
  .arr-doc .arr-kop-na{display:flex;align-items:center;flex-wrap:wrap;gap:12px 16px}
  .arr-doc .arr-kop-na>*{flex:0 0 auto}
  .arr-doc .arr-kop-na .arr-wissel{width:260px}
  .arr-doc .arr-kop-na .arr-datumnav{flex:1 1 300px;min-width:280px;max-width:420px}
  .arr-doc .arr-kop-na .arr-acties{width:340px}
  .arr-doc .arr-kop-acties{grid-auto-columns:auto;margin-left:auto;gap:10px}
  .arr-doc .arr-kop-acties .arr-knop{width:auto;padding:0 18px}
  .arr-doc .arr-inhoud{padding:24px 16px}
  .arr-doc .arr-velden{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 16px}
  .arr-doc .arr-exportrij .arr-periode{max-width:460px}
  .arr-doc .arr-knoprij .arr-knop{flex:none;min-width:220px}

  .arr-doc .arr-kop-na .arr-samenvatting{flex:1 1 380px;max-width:520px;width:auto}
  .arr-doc .arr-filters{padding:20px 16px 12px}
  .arr-doc .arr-dg-lijst{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;padding:0 16px;align-items:start}
  .arr-doc .arr-dg{border:1px solid var(--lijn);border-radius:18px;overflow:hidden;margin:0}

  .arr-doc .arr-kal-layout{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:20px;padding:24px 16px 0;align-items:start}
  .arr-doc .arr-kal-layout .arr-maand{margin:0;padding:18px 16px}
  .arr-doc .arr-kal-zij{display:grid;gap:14px}
  .arr-doc .arr-kal-zij .arr-klegenda{grid-template-columns:1fr;margin:0;background:var(--vlak);border:1px solid var(--lijn);border-radius:18px;padding:16px}
  .arr-doc .arr-kal-zij .arr-volgende{margin:0}
  .arr-doc .arr-raster{gap:6px}
  .arr-doc .arr-dag{min-height:96px;padding:10px 8px;align-items:flex-start;font-size:.95rem;gap:6px}
  .arr-doc .arr-dag .arr-glyph{width:24px;height:24px}
  .arr-doc .arr-dag-teller{display:block}
  .arr-doc .arr-mini{font-size:.7rem}
  .arr-doc .arr-wd{font-size:.72rem;text-align:left;padding-left:8px}

  .arr-doc .arr-leerling-raster{grid-template-columns:minmax(0,1fr) minmax(0,1fr);grid-template-rows:auto 1fr;align-items:start;gap:18px}
  .arr-doc .arr-kaart-aanw{grid-column:1;grid-row:1}
  .arr-doc .arr-kaart-contact{grid-column:1;grid-row:2}
  .arr-doc .arr-kaart-notities{grid-column:2;grid-row:1/span 2}

  .arr-doc .arr-login-kolom{justify-content:center;padding:40px 0}
  .arr-doc .arr-login-kaart{flex:none;border-radius:28px;box-shadow:0 30px 60px -30px rgba(0,0,0,.6)}
}

/* De docentenpagina vult het hele scherm: geen marges of maximale breedte van Elementor eromheen. */
body.arr-docentenpagina{margin:0;background:#eef1f1}
body.arr-docentenpagina :is(.elementor-section,.elementor-container,.elementor-column,.elementor-widget-wrap,.elementor-widget-container,.e-con,.e-con-inner),
:is(.elementor-section,.elementor-container,.elementor-column,.elementor-widget-wrap,.elementor-widget-container,.e-con,.e-con-inner):has(.arr-doc){
  padding:0!important;margin:0!important;max-width:none!important;width:100%!important;gap:0!important;
  --padding-top:0px;--padding-right:0px;--padding-bottom:0px;--padding-left:0px;--gap:0px;--row-gap:0px;--column-gap:0px;--content-width:100%}
body.arr-docentenpagina .elementor-widget:not(:last-child){margin-bottom:0!important}
</style>';
}

// ── Dubbele leerlingen samenvoegen (1.31.0) ──────────────────
//
// Wie een tweede les volgde, werd tot 1.30.0 een tweede keer ingeschreven: dezelfde persoon met
// twee id's, twee aanwezigheidsgeschiedenissen en twee notitiedraden. Dit scherm zoekt die paren en
// voegt ze op verzoek samen. Nooit automatisch: de plugin stelt voor, het bestuur beslist per paar.

const ARRAHMA_GEEN_DUBBEL_OPTION   = 'arrahma_geen_dubbel';    // [ "a-b" => [ door, op ] ]
const ARRAHMA_SAMENVOEG_LOG_OPTION = 'arrahma_samenvoeg_log';  // laatste samenvoegingen
const ARRAHMA_SAMENVOEG_LOG_MAX    = 200;

/** Velden die bij de persoon horen en bij samenvoegen per veld gekozen kunnen worden. */
function arrahma_persoonsvelden(): array {
    return [
        'voornaam'            => 'Voornaam',
        'achternaam'          => 'Achternaam',
        'geboortedatum'       => 'Geboortedatum',
        'telefoon'            => 'Telefoon',
        'email'               => 'E-mailadres',
        'adres'               => 'Adres',
        'postcode'            => 'Postcode',
        'woonplaats'          => 'Woonplaats',
        'cp_anders'           => 'Andere contactpersoon',
        'cp_voornaam'         => 'Voornaam contactpersoon',
        'cp_achternaam'       => 'Achternaam contactpersoon',
        'cp_telefoon'         => 'Telefoon contactpersoon',
        'rekeningnummer'      => 'Rekeningnummer',
        'naam_rekeninghouder' => 'Naam rekeninghouder',
        'betaalwijze'         => 'Betaalwijze',
    ];
}

/** Telefoonnummer als vergelijkingssleutel: alleen cijfers, +31/0031 als 0. Te kort = geen sleutel. */
function arrahma_telefoon_sleutel( string $telefoon ): string {
    $cijfers = (string) preg_replace( '/\D+/', '', $telefoon );
    if ( strpos( $cijfers, '0031' ) === 0 ) {
        $cijfers = '0' . substr( $cijfers, 4 );
    } elseif ( strpos( $cijfers, '31' ) === 0 && strlen( $cijfers ) === 11 ) {
        $cijfers = '0' . substr( $cijfers, 2 );
    }
    return strlen( $cijfers ) >= 9 ? $cijfers : '';
}

function arrahma_paar_sleutel( int $a, int $b ): string {
    return min( $a, $b ) . '-' . max( $a, $b );
}

/** Paren die het bestuur als "geen dubbele" heeft gemarkeerd. */
function arrahma_geen_dubbel(): array {
    $lijst = get_option( ARRAHMA_GEEN_DUBBEL_OPTION, [] );
    return is_array( $lijst ) ? $lijst : [];
}

function arrahma_lege_datum( $datum ): bool {
    $datum = (string) $datum;
    return $datum === '' || $datum === '0000-00-00';
}

/**
 * Waarom twee rijen met dezelfde naam waarschijnlijk dezelfde persoon zijn, of '' als ze dat niet zijn.
 *
 * Bewust streng: liever een gemist paar (dat je via "handmatig vergelijken" alsnog kunt pakken) dan
 * een verkeerd voorstel. Twee verschillende geboortedata sluiten een paar altijd uit. Broertjes en
 * zusjes delen wel het e-mailadres van de ouder, maar niet hun voornaam, dus die vallen er buiten.
 */
function arrahma_dubbel_reden( $x, $y ): string {
    $gx = arrahma_lege_datum( $x->geboortedatum ?? '' ) ? '' : (string) $x->geboortedatum;
    $gy = arrahma_lege_datum( $y->geboortedatum ?? '' ) ? '' : (string) $y->geboortedatum;
    if ( $gx !== '' && $gy !== '' ) {
        return $gx === $gy ? 'Zelfde naam en geboortedatum' : '';
    }

    $ex = strtolower( trim( (string) $x->email ) );
    $ey = strtolower( trim( (string) $y->email ) );
    if ( $ex !== '' && $ex === $ey ) return 'Zelfde naam en e-mailadres (geboortedatum ontbreekt)';

    $tx = array_filter( [ arrahma_telefoon_sleutel( (string) $x->telefoon ), arrahma_telefoon_sleutel( (string) $x->cp_telefoon ) ] );
    $ty = array_filter( [ arrahma_telefoon_sleutel( (string) $y->telefoon ), arrahma_telefoon_sleutel( (string) $y->cp_telefoon ) ] );
    if ( array_intersect( $tx, $ty ) ) return 'Zelfde naam en telefoonnummer (geboortedatum ontbreekt)';

    return '';
}

/** De oudste inschrijving eerst; dat is het voorstel voor de rij die blijft. */
function arrahma_dubbel_volgorde( $x, $y ): array {
    $dx = (string) $x->datum_inschrijving;
    $dy = (string) $y->datum_inschrijving;
    if ( $dx === $dy ) return (int) $x->id < (int) $y->id ? [ $x, $y ] : [ $y, $x ];
    return $dx < $dy ? [ $x, $y ] : [ $y, $x ];
}

/** Voorgestelde paren: [ [ 'a' => oudste id, 'b' => id, 'reden' => tekst ] ]. */
function arrahma_dubbel_kandidaten(): array {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_TABLE;
    $rijen = $wpdb->get_results(
        "SELECT id, voornaam, achternaam, geboortedatum, email, telefoon, cp_telefoon, datum_inschrijving FROM {$table}"
    );

    $per_naam = [];
    foreach ( $rijen as $r ) {
        $voor   = arrahma_klasnaam_sleutel( (string) $r->voornaam );
        $achter = arrahma_klasnaam_sleutel( (string) $r->achternaam );
        if ( $voor === '' || $achter === '' ) continue;
        $per_naam[ $voor . '|' . $achter ][] = $r;
    }

    $genegeerd = arrahma_geen_dubbel();
    $paren     = [];
    foreach ( $per_naam as $groep ) {
        $n = count( $groep );
        for ( $i = 0; $i < $n; $i++ ) {
            for ( $j = $i + 1; $j < $n; $j++ ) {
                $reden = arrahma_dubbel_reden( $groep[ $i ], $groep[ $j ] );
                if ( $reden === '' ) continue;
                [ $a, $b ] = arrahma_dubbel_volgorde( $groep[ $i ], $groep[ $j ] );
                if ( isset( $genegeerd[ arrahma_paar_sleutel( (int) $a->id, (int) $b->id ) ] ) ) continue;
                $paren[] = [ 'a' => (int) $a->id, 'b' => (int) $b->id, 'reden' => $reden ];
            }
        }
    }
    return $paren;
}

/**
 * Wat er bij samenvoegen precies gebeurt, vóórdat het gebeurt. Botsingen worden niet overschreven:
 * de rij van de blijver wint, en de andere vervalt — daarom staan ze hier apart.
 */
function arrahma_samenvoeg_overzicht( int $blijver, int $weg ): array {
    global $wpdb;
    $a = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $n = $wpdb->prefix . ARRAHMA_NOTITIE_TABLE;

    $roosters_blijver = arrahma_roosters_van( $blijver );
    $lessen_mee       = [];
    $lessen_dubbel    = [];
    foreach ( arrahma_deelnames_van( $weg ) as $deelname ) {
        if ( in_array( $deelname['rooster'], $roosters_blijver, true ) ) {
            $lessen_dubbel[] = $deelname;
        } else {
            $lessen_mee[] = $deelname;
        }
    }

    $botsend = $wpdb->get_col( $wpdb->prepare(
        "SELECT CONCAT(w.rooster, '|', w.lesdatum) FROM {$a} w
         INNER JOIN {$a} b ON b.inschrijving_id = %d AND b.rooster = w.rooster AND b.lesdatum = w.lesdatum
         WHERE w.inschrijving_id = %d ORDER BY w.lesdatum",
        $blijver, $weg
    ) );
    $aanwezig = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$a} WHERE inschrijving_id = %d", $weg ) );
    $notities = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$n} WHERE inschrijving_id = %d", $weg ) );

    return [
        'lessen_mee'     => $lessen_mee,
        'lessen_dubbel'  => $lessen_dubbel,
        'aanwezig_mee'   => $aanwezig - count( $botsend ),
        'aanwezig_botst' => $botsend,
        'notities'       => $notities,
    ];
}

/**
 * Voegt leerling $weg samen in leerling $blijver. $overnemen = persoonsvelden waarvan de waarde van
 * $weg moet winnen. Geeft [ ok, melding ] terug.
 *
 * Volgorde met opzet: eerst alles verhuizen, de leerlingrij van $weg pas als laatste weg. Gaat er
 * halverwege iets mis, dan hangt niets aan een rij die niet meer bestaat (en op InnoDB draait het
 * geheel bovendien in een transactie).
 */
function arrahma_samenvoegen( int $blijver, int $weg, array $overnemen ): array {
    global $wpdb;
    if ( $blijver <= 0 || $weg <= 0 || $blijver === $weg ) return [ false, 'Kies twee verschillende leerlingen.' ];

    $l = $wpdb->prefix . ARRAHMA_TABLE;
    $d = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $a = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $n = $wpdb->prefix . ARRAHMA_NOTITIE_TABLE;

    $rij_blijver = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$l} WHERE id = %d", $blijver ), ARRAY_A );
    $rij_weg     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$l} WHERE id = %d", $weg ), ARRAY_A );
    if ( ! $rij_blijver || ! $rij_weg ) {
        return [ false, 'Een van beide leerlingen bestaat niet meer — misschien is dit paar al samengevoegd.' ];
    }

    $overzicht = arrahma_samenvoeg_overzicht( $blijver, $weg );

    $data = [];
    foreach ( array_keys( arrahma_persoonsvelden() ) as $veld ) {
        if ( in_array( $veld, $overnemen, true ) ) $data[ $veld ] = $rij_weg[ $veld ];
    }

    $wpdb->query( 'START TRANSACTION' );
    $ok = true;
    if ( $data ) $ok = false !== $wpdb->update( $l, $data, [ 'id' => $blijver ] );

    // Lessen: volgen ze allebei dezelfde les, dan blijft die van de blijver en vervalt de andere.
    $ok = $ok && false !== $wpdb->query( $wpdb->prepare(
        "DELETE w FROM {$d} w INNER JOIN {$d} b ON b.inschrijving_id = %d AND b.rooster = w.rooster WHERE w.inschrijving_id = %d",
        $blijver, $weg
    ) );
    $ok = $ok && false !== $wpdb->update( $d, [ 'inschrijving_id' => $blijver ], [ 'inschrijving_id' => $weg ], [ '%d' ], [ '%d' ] );

    // Aanwezigheid: dezelfde les op dezelfde dag bij allebei → die van de blijver blijft.
    $ok = $ok && false !== $wpdb->query( $wpdb->prepare(
        "DELETE w FROM {$a} w INNER JOIN {$a} b ON b.inschrijving_id = %d AND b.rooster = w.rooster AND b.lesdatum = w.lesdatum
         WHERE w.inschrijving_id = %d",
        $blijver, $weg
    ) );
    $ok = $ok && false !== $wpdb->update( $a, [ 'inschrijving_id' => $blijver ], [ 'inschrijving_id' => $weg ], [ '%d' ], [ '%d' ] );

    $ok = $ok && false !== $wpdb->update( $n, [ 'inschrijving_id' => $blijver ], [ 'inschrijving_id' => $weg ], [ '%d' ], [ '%d' ] );
    $ok = $ok && false !== $wpdb->delete( $l, [ 'id' => $weg ], [ '%d' ] );

    if ( ! $ok ) {
        $wpdb->query( 'ROLLBACK' );
        return [ false, 'Samenvoegen is mislukt; probeer het opnieuw. Fout: ' . $wpdb->last_error ];
    }
    $wpdb->query( 'COMMIT' );

    // Een onomkeerbare actie hoort een spoor te hebben.
    $naam = trim( $rij_blijver['voornaam'] . ' ' . $rij_blijver['achternaam'] );
    $log  = get_option( ARRAHMA_SAMENVOEG_LOG_OPTION, [] );
    $log  = is_array( $log ) ? $log : [];
    array_unshift( $log, [
        'blijver'  => $blijver,
        'weg'      => $weg,
        'naam'     => $naam,
        'lessen'   => count( $overzicht['lessen_mee'] ),
        'aanwezig' => $overzicht['aanwezig_mee'],
        'botsing'  => count( $overzicht['aanwezig_botst'] ),
        'notities' => $overzicht['notities'],
        'velden'   => array_keys( $data ),
        'door'     => get_current_user_id(),
        'op'       => current_time( 'mysql' ),
    ] );
    update_option( ARRAHMA_SAMENVOEG_LOG_OPTION, array_slice( $log, 0, ARRAHMA_SAMENVOEG_LOG_MAX ), false );

    return [ true, $naam . ' samengevoegd: #' . $weg . ' is opgegaan in #' . $blijver . '.' ];
}

add_action( 'admin_menu', function () {
    add_submenu_page( 'arrahma-inschrijvingen', 'Dubbele leerlingen', 'Dubbele leerlingen', 'manage_options', 'arrahma-dubbel', 'arrahma_dubbel_page' );
}, 21 );

add_action( 'admin_init', 'arrahma_dubbel_post' );

/** POST op het dubbelen-scherm: samenvoegen of "geen dubbele". PRG met een melding. */
function arrahma_dubbel_post(): void {
    if ( ! isset( $_POST['arrahma_dubbel_actie'] ) || ! current_user_can( 'manage_options' ) ) return;
    if ( sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) !== 'arrahma-dubbel' ) return;
    check_admin_referer( 'arrahma_dubbel' );

    $actie   = sanitize_key( wp_unslash( $_POST['arrahma_dubbel_actie'] ) );
    $blijver = absint( $_POST['blijver'] ?? 0 );
    $weg     = absint( $_POST['weg'] ?? 0 );
    $terug   = admin_url( 'admin.php?page=arrahma-dubbel' );

    if ( $actie === 'samenvoegen' ) {
        if ( empty( $_POST['bevestig'] ) ) {
            $melding = [ false, 'Vink eerst aan dat je het overzicht hebt gecontroleerd.' ];
            $terug   = add_query_arg( 'paar', $blijver . '-' . $weg, $terug );
        } else {
            $keuzes    = isset( $_POST['veld'] ) && is_array( $_POST['veld'] ) ? wp_unslash( $_POST['veld'] ) : [];
            $overnemen = [];
            foreach ( array_keys( arrahma_persoonsvelden() ) as $veld ) {
                if ( ( $keuzes[ $veld ] ?? '' ) === 'weg' ) $overnemen[] = $veld;
            }
            $melding = arrahma_samenvoegen( $blijver, $weg, $overnemen );
            if ( ! $melding[0] ) $terug = add_query_arg( 'paar', $blijver . '-' . $weg, $terug );
        }
    } elseif ( $actie === 'geen_dubbel' && $blijver > 0 && $weg > 0 && $blijver !== $weg ) {
        $lijst = arrahma_geen_dubbel();
        $lijst[ arrahma_paar_sleutel( $blijver, $weg ) ] = [ 'door' => get_current_user_id(), 'op' => current_time( 'mysql' ) ];
        update_option( ARRAHMA_GEEN_DUBBEL_OPTION, $lijst, false );
        $melding = [ true, 'Gemarkeerd als twee verschillende leerlingen; dit paar wordt niet meer voorgesteld.' ];
    } else {
        $melding = [ false, 'Onbekende actie.' ];
    }

    set_transient( 'arrahma_dubbel_melding_' . get_current_user_id(), $melding, 60 );
    wp_safe_redirect( $terug );
    exit;
}

/** Korte omschrijving van een leerlingrij voor de lijst: lessen en inschrijfdatum. */
function arrahma_dubbel_samenvatting( int $id ): string {
    global $wpdb;
    $rij = $wpdb->get_row( $wpdb->prepare( "SELECT datum_inschrijving FROM {$wpdb->prefix}" . ARRAHMA_TABLE . " WHERE id = %d", $id ) );
    $lessen = array_map( function ( $d ) {
        return arrahma_roster_label( (string) $d['rooster'] )
            . ( in_array( $d['status'], arrahma_inactieve_statussen(), true ) ? ' (' . arrahma_status_label( (string) $d['status'] ) . ')' : '' );
    }, arrahma_deelnames_van( $id ) );
    return '#' . $id . ' · ingeschreven ' . ( $rij ? arrahma_format_date( substr( (string) $rij->datum_inschrijving, 0, 10 ) ) : '?' )
        . ' · ' . ( $lessen ? implode( '; ', $lessen ) : 'geen les' );
}

/** Een veldwaarde leesbaar voor het vergelijkscherm. */
function arrahma_dubbel_waarde( string $veld, $waarde ): string {
    if ( $veld === 'cp_anders' )     return $waarde ? 'Ja' : 'Nee';
    if ( $veld === 'betaalwijze' )   return (string) $waarde === '' ? '' : arrahma_betaalwijze_label( (string) $waarde );
    if ( $veld === 'geboortedatum' ) return arrahma_lege_datum( $waarde ) ? '' : arrahma_format_date( (string) $waarde );
    return trim( (string) $waarde );
}

function arrahma_dubbel_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $sleutel = 'arrahma_dubbel_melding_' . get_current_user_id();
    $melding = get_transient( $sleutel );
    if ( is_array( $melding ) ) delete_transient( $sleutel );

    echo '<div class="wrap"><h1>Dubbele leerlingen</h1>';
    if ( is_array( $melding ) ) {
        echo '<div class="notice notice-' . ( $melding[0] ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $melding[1] ) . '</p></div>';
    }

    $paar = sanitize_text_field( wp_unslash( $_GET['paar'] ?? '' ) );
    if ( $paar === '' && isset( $_GET['a'], $_GET['b'] ) ) {
        $paar = absint( $_GET['a'] ) . '-' . absint( $_GET['b'] );     // handmatig vergelijken
    }
    if ( preg_match( '/^(\d+)-(\d+)$/', $paar, $m ) && $m[1] !== $m[2] && (int) $m[1] > 0 && (int) $m[2] > 0 ) {
        arrahma_dubbel_paar_scherm( (int) $m[1], (int) $m[2] );
    } else {
        arrahma_dubbel_lijst();
    }
    echo '</div>';
}

function arrahma_dubbel_lijst(): void {
    $kaart  = 'background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.25rem;margin:1rem 0;max-width:980px';
    $paren  = arrahma_dubbel_kandidaten();
    $basis  = admin_url( 'admin.php?page=arrahma-dubbel' );

    echo '<p style="color:#666;max-width:760px">Wie een tweede les volgde, werd vroeger een tweede keer ingeschreven. Hier staan de '
        . 'inschrijvingen die waarschijnlijk dezelfde persoon zijn: <strong>dezelfde voor- en achternaam én dezelfde geboortedatum</strong>, '
        . 'of — als een geboortedatum ontbreekt — dezelfde naam met hetzelfde e-mailadres of telefoonnummer. '
        . 'Samenvoegen gebeurt alleen als jij het per paar bevestigt, en kan niet ongedaan worden gemaakt.</p>';

    echo '<div style="' . $kaart . '">';
    if ( ! $paren ) {
        echo '<p style="margin:0"><strong>Geen dubbele leerlingen gevonden.</strong> Mis je er een, bijvoorbeeld door een tikfout in de naam? '
            . 'Vergelijk ze dan hieronder handmatig.</p>';
    } else {
        echo '<table class="widefat striped" style="border:0"><thead><tr><th>Leerling</th><th>Inschrijvingen</th><th>Waarom</th><th></th></tr></thead><tbody>';
        foreach ( $paren as $p ) {
            global $wpdb;
            $naam = (string) $wpdb->get_var( $wpdb->prepare(
                "SELECT CONCAT(voornaam, ' ', achternaam) FROM {$wpdb->prefix}" . ARRAHMA_TABLE . " WHERE id = %d", $p['a']
            ) );
            echo '<tr><td><strong>' . esc_html( $naam ) . '</strong></td>'
                . '<td>' . esc_html( arrahma_dubbel_samenvatting( $p['a'] ) ) . '<br>' . esc_html( arrahma_dubbel_samenvatting( $p['b'] ) ) . '</td>'
                . '<td style="color:#555">' . esc_html( $p['reden'] ) . '</td>'
                . '<td style="white-space:nowrap;text-align:right">'
                . '<a class="button button-primary" href="' . esc_url( add_query_arg( 'paar', $p['a'] . '-' . $p['b'], $basis ) ) . '">Vergelijken</a></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';

    echo '<div style="' . $kaart . '"><h2 style="margin-top:0;font-size:1.05rem">Handmatig vergelijken</h2>'
        . '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">'
        . '<input type="hidden" name="page" value="arrahma-dubbel">'
        . '<label>Inschrijving # <input type="number" min="1" name="a" required style="width:7rem"></label>'
        . '<label>en # <input type="number" min="1" name="b" required style="width:7rem"></label>'
        . '<button class="button">Vergelijken</button></form>'
        . '<p class="description">Het nummer staat in het overzicht van de inschrijvingen, in de kolom #.</p></div>';

    $log = get_option( ARRAHMA_SAMENVOEG_LOG_OPTION, [] );
    if ( is_array( $log ) && $log ) {
        echo '<div style="' . $kaart . '"><h2 style="margin-top:0;font-size:1.05rem">Eerder samengevoegd</h2><table class="widefat striped" style="border:0"><tbody>';
        foreach ( array_slice( $log, 0, 20 ) as $r ) {
            $door = get_userdata( (int) ( $r['door'] ?? 0 ) );
            echo '<tr><td>' . esc_html( (string) ( $r['op'] ?? '' ) ) . '</td><td><strong>' . esc_html( (string) ( $r['naam'] ?? '' ) ) . '</strong></td>'
                . '<td>#' . (int) ( $r['weg'] ?? 0 ) . ' → #' . (int) ( $r['blijver'] ?? 0 ) . '</td>'
                . '<td style="color:#555">' . (int) ( $r['lessen'] ?? 0 ) . ' les(sen), ' . (int) ( $r['aanwezig'] ?? 0 ) . ' aanwezigheidsregels, '
                . (int) ( $r['notities'] ?? 0 ) . ' notities verhuisd' . ( ! empty( $r['botsing'] ) ? ', ' . (int) $r['botsing'] . ' dubbele regels vervallen' : '' ) . '</td>'
                . '<td>' . esc_html( $door ? $door->display_name : '' ) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}

/** Het vergelijkscherm voor één paar: $blijver blijft bestaan, $weg gaat erin op. */
function arrahma_dubbel_paar_scherm( int $blijver, int $weg ): void {
    global $wpdb;
    $l     = $wpdb->prefix . ARRAHMA_TABLE;
    $basis = admin_url( 'admin.php?page=arrahma-dubbel' );
    $kaart = 'background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.25rem;margin:1rem 0;max-width:980px';

    $rb = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$l} WHERE id = %d", $blijver ), ARRAY_A );
    $rw = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$l} WHERE id = %d", $weg ), ARRAY_A );
    echo '<p><a href="' . esc_url( $basis ) . '">← Terug naar de lijst</a></p>';
    if ( ! $rb || ! $rw ) {
        echo '<div class="notice notice-warning"><p>Een van beide inschrijvingen bestaat niet (meer). Misschien is dit paar al samengevoegd.</p></div>';
        return;
    }

    $ov    = arrahma_samenvoeg_overzicht( $blijver, $weg );
    $wissel = add_query_arg( 'paar', $weg . '-' . $blijver, $basis );

    echo '<h2 style="margin-bottom:.25rem">' . esc_html( trim( $rb['voornaam'] . ' ' . $rb['achternaam'] ) ) . '</h2>'
        . '<p style="margin-top:0;color:#555">#' . $blijver . ' blijft bestaan, #' . $weg . ' gaat erin op. '
        . '<a href="' . esc_url( $wissel ) . '">Andersom: laat #' . $weg . ' blijven</a></p>';

    echo '<form method="post">' . wp_nonce_field( 'arrahma_dubbel', '_wpnonce', true, false )
        . '<input type="hidden" name="arrahma_dubbel_actie" value="samenvoegen">'
        . '<input type="hidden" name="blijver" value="' . $blijver . '"><input type="hidden" name="weg" value="' . $weg . '">';

    echo '<div style="' . $kaart . '"><table class="widefat" style="border:0"><thead><tr><th style="width:190px"></th>'
        . '<th>#' . $blijver . ' <span style="color:#2e7d32;font-weight:400">· blijft</span></th>'
        . '<th>#' . $weg . ' <span style="color:#a06800;font-weight:400">· gaat erin op</span></th></tr></thead><tbody>';

    $verschillen = 0;
    foreach ( arrahma_persoonsvelden() as $veld => $label ) {
        $vb = arrahma_dubbel_waarde( $veld, $rb[ $veld ] ?? '' );
        $vw = arrahma_dubbel_waarde( $veld, $rw[ $veld ] ?? '' );
        if ( $vb === $vw ) {
            if ( $vb === '' ) continue;
            echo '<tr style="color:#777"><th scope="row" style="font-weight:400">' . esc_html( $label ) . '</th>'
                . '<td colspan="2">' . esc_html( $vb ) . '</td></tr>';
            continue;
        }
        $verschillen++;
        // Voorstel: de waarde van de blijver, tenzij die leeg is en de andere niet — dan vul je het gat.
        $kies_weg = ( $vb === '' && $vw !== '' );
        echo '<tr style="background:#fff8e6"><th scope="row">' . esc_html( $label ) . '</th>'
            . '<td><label><input type="radio" name="veld[' . esc_attr( $veld ) . ']" value="blijver"' . checked( ! $kies_weg, true, false ) . '> '
            . ( $vb === '' ? '<em style="color:#999">leeg</em>' : esc_html( $vb ) ) . '</label></td>'
            . '<td><label><input type="radio" name="veld[' . esc_attr( $veld ) . ']" value="weg"' . checked( $kies_weg, true, false ) . '> '
            . ( $vw === '' ? '<em style="color:#999">leeg</em>' : esc_html( $vw ) ) . '</label></td></tr>';
    }

    $lessen = function ( int $id ): string {
        $uit = [];
        foreach ( arrahma_deelnames_van( $id ) as $d ) {
            $klas  = arrahma_klassen_van_slot( (string) $d['rooster'] )[ (string) $d['klas'] ] ?? '';
            $uit[] = esc_html( arrahma_roster_label( (string) $d['rooster'] ) )
                . ' <span style="color:#777">· ' . esc_html( arrahma_status_label( (string) $d['status'] ) )
                . ( $klas !== '' ? ' · ' . esc_html( $klas ) : '' ) . '</span>';
        }
        return $uit ? implode( '<br>', $uit ) : '<em style="color:#999">geen les</em>';
    };
    $tel = function ( string $tabel, int $id ) use ( $wpdb ): int {
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}{$tabel} WHERE inschrijving_id = %d", $id ) );
    };
    echo '<tr><th scope="row">Lessen</th><td>' . $lessen( $blijver ) . '</td><td>' . $lessen( $weg ) . '</td></tr>'
        . '<tr><th scope="row">Aanwezigheidsregels</th><td>' . $tel( ARRAHMA_AANWEZIG_TABLE, $blijver ) . '</td><td>' . $tel( ARRAHMA_AANWEZIG_TABLE, $weg ) . '</td></tr>'
        . '<tr><th scope="row">Notities</th><td>' . $tel( ARRAHMA_NOTITIE_TABLE, $blijver ) . '</td><td>' . $tel( ARRAHMA_NOTITIE_TABLE, $weg ) . '</td></tr>'
        . '<tr><th scope="row">Ingeschreven op</th><td>' . esc_html( (string) $rb['datum_inschrijving'] ) . '</td><td>' . esc_html( (string) $rw['datum_inschrijving'] ) . '</td></tr>';
    echo '</tbody></table>';
    if ( $verschillen ) {
        echo '<p class="description" style="margin:.75rem 0 0">Bij de gele regels kies je welke waarde blijft. '
            . 'Voorgesteld is de waarde van #' . $blijver . ', behalve waar die leeg is.</p>';
    }
    echo '</div>';

    // Wat er precies gebeurt — vóór de knop, niet erna.
    echo '<div style="' . $kaart . ';border-color:#efd4a0;background:#fffbf2"><h3 style="margin-top:0">Wat er gebeurt</h3><ul style="list-style:disc;margin-left:1.25rem">';
    foreach ( $ov['lessen_mee'] as $d ) {
        echo '<li>De les <strong>' . esc_html( arrahma_roster_label( (string) $d['rooster'] ) ) . '</strong> gaat mee naar #' . $blijver . ', met niveau, klas en status.</li>';
    }
    foreach ( $ov['lessen_dubbel'] as $d ) {
        echo '<li>Allebei volgen ze <strong>' . esc_html( arrahma_roster_label( (string) $d['rooster'] ) ) . '</strong>: de inschrijving van #' . $blijver
            . ' voor die les blijft, die van #' . $weg . ' (' . esc_html( arrahma_status_label( (string) $d['status'] ) ) . ') vervalt.</li>';
    }
    echo '<li>' . (int) $ov['aanwezig_mee'] . ' aanwezigheidsregel(s) gaan mee.</li>';
    if ( $ov['aanwezig_botst'] ) {
        $data = array_map( function ( $s ) {
            [ $rooster, $datum ] = explode( '|', $s );
            return arrahma_format_date( $datum ) . ' (' . arrahma_roster_label( $rooster ) . ')';
        }, $ov['aanwezig_botst'] );
        echo '<li><strong>' . count( $ov['aanwezig_botst'] ) . ' les(sen) staan bij allebei ingevuld</strong>; daar blijft de aanwezigheid van #'
            . $blijver . ' staan en vervalt die van #' . $weg . ': ' . esc_html( implode( ', ', $data ) ) . '.</li>';
    }
    echo '<li>' . (int) $ov['notities'] . ' notitie(s) gaan mee.</li>'
        . '<li>Inschrijving #' . $weg . ' wordt daarna verwijderd. <strong>Dit kan niet ongedaan worden gemaakt.</strong></li></ul>';

    echo '<p><label><input type="checkbox" name="bevestig" value="1" required> Ik heb dit gecontroleerd: dit is dezelfde persoon.</label></p>'
        . '<p><button class="button button-primary">Samenvoegen</button></p></div></form>';

    echo '<form method="post" style="max-width:980px">' . wp_nonce_field( 'arrahma_dubbel', '_wpnonce', true, false )
        . '<input type="hidden" name="arrahma_dubbel_actie" value="geen_dubbel">'
        . '<input type="hidden" name="blijver" value="' . $blijver . '"><input type="hidden" name="weg" value="' . $weg . '">'
        . '<p style="color:#555">Toch twee verschillende personen? <button class="button-link">Markeer als geen dubbele</button> — dan wordt dit paar niet meer voorgesteld.</p></form>';
}

// ── Beheer: klassen, lesrooster en docenten ──────────────────

add_action( 'admin_menu', function () {
    add_submenu_page( 'arrahma-inschrijvingen', 'Klassen & docenten', 'Klassen & docenten', 'manage_options', 'arrahma-klassen', 'arrahma_klassen_page' );
    add_submenu_page( 'arrahma-inschrijvingen', 'Aanwezigheid', 'Aanwezigheid', 'manage_options', 'arrahma-aanwezigheid', 'arrahma_aanwezigheid_page' );
}, 20 );

/** Aantal actieve leerlingen per blok/groep. */
function arrahma_actieve_aantallen_per_slot(): array {
    global $wpdb;
    $d    = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $l    = $wpdb->prefix . ARRAHMA_TABLE;
    $rows = $wpdb->get_results(
        "SELECT d.rooster, COUNT(*) AS cnt FROM {$d} d INNER JOIN {$l} l ON l.id = d.inschrijving_id
         WHERE d.rooster != '' AND " . arrahma_actief_sql( 'd.status' ) . " GROUP BY d.rooster"
    );
    $uit   = [];
    foreach ( $rows as $row ) $uit[ $row->rooster ] = (int) $row->cnt;
    return $uit;
}

/** Verwerkt één beheeractie op de Klassen-pagina en geeft een melding terug: [ ok, tekst ]. */
function arrahma_klassen_actie( string $actie ): array {
    global $wpdb;
    $table     = $wpdb->prefix . ARRAHMA_TABLE;
    $deelnames = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    $slots   = arrahma_roster_labels();
    $klassen = arrahma_klassen();
    $post    = function ( string $veld ): string { return trim( sanitize_text_field( wp_unslash( $_POST[ $veld ] ?? '' ) ) ); };
    $naam    = function ( string $veld ) use ( $post ): string {
        $n = $post( $veld );
        return function_exists( 'mb_substr' ) ? mb_substr( $n, 0, ARRAHMA_KLASNAAM_MAX ) : substr( $n, 0, ARRAHMA_KLASNAAM_MAX );
    };

    switch ( $actie ) {
        case 'klas_toevoegen':
            $slot = $post( 'slot' );
            $n    = $naam( 'naam' );
            if ( ! isset( $slots[ $slot ] ) || $n === '' ) return [ false, 'Kies een groep en vul een naam in.' ];
            // Dubbele namen weigeren; dat vangt meteen een dubbele klik of een herhaalde POST op.
            if ( arrahma_klasnaam_bezet( $slot, $n ) ) return [ false, 'Er bestaat al een klas "' . $n . '" in dit blok.' ];
            $id = 'k' . substr( md5( uniqid( '', true ) ), 0, 10 );
            $klassen[ $id ] = [ 'slot' => $slot, 'naam' => $n ];
            update_option( ARRAHMA_KLASSEN_OPTION, $klassen, false );
            return [ true, 'Klas "' . $n . '" toegevoegd. Deel de leerlingen hieronder in.' ];

        case 'klas_hernoemen':
            $id = $post( 'klas' );
            $n  = $naam( 'naam' );
            if ( ! isset( $klassen[ $id ] ) || $n === '' ) return [ false, 'Vul een naam in.' ];
            if ( arrahma_klasnaam_bezet( (string) ( $klassen[ $id ]['slot'] ?? '' ), $n, (string) $id ) ) {
                return [ false, 'Er bestaat al een klas "' . $n . '" in dit blok.' ];
            }
            $klassen[ $id ]['naam'] = $n;
            update_option( ARRAHMA_KLASSEN_OPTION, $klassen, false );
            return [ true, 'Klas hernoemd.' ];

        case 'klas_verwijderen':
            $id = $post( 'klas' );
            if ( ! isset( $klassen[ $id ] ) ) return [ false, 'Klas niet gevonden.' ];
            unset( $klassen[ $id ] );
            update_option( ARRAHMA_KLASSEN_OPTION, $klassen, false );
            $wpdb->update( $deelnames, [ 'klas' => '' ], [ 'klas' => $id ], [ '%s' ], [ '%s' ] );
            return [ true, 'Klas verwijderd. De leerlingen staan weer bij "Nog niet in een klas"; de aanwezigheid blijft bewaard.' ];

        case 'indeling_opslaan':
            $slot      = $post( 'slot' );
            $geldig    = arrahma_klassen_van_slot( $slot );
            $indeling  = isset( $_POST['indeling'] ) && is_array( $_POST['indeling'] ) ? wp_unslash( $_POST['indeling'] ) : [];
            $in_slot   = arrahma_leerling_ids_in_slot( $slot );
            $gewijzigd = 0;
            foreach ( $indeling as $id => $klas ) {
                $id   = (int) $id;
                $klas = sanitize_key( $klas );
                if ( ! in_array( $id, $in_slot, true ) || ( $klas !== '' && ! isset( $geldig[ $klas ] ) ) ) continue;
                // De klas hangt aan de deelname: dezelfde leerling kan in een ander blok een andere klas hebben.
                $gewijzigd += (int) $wpdb->update( $deelnames, [ 'klas' => $klas ], [ 'inschrijving_id' => $id, 'rooster' => $slot ], [ '%s' ], [ '%d', '%s' ] );
            }
            return [ true, 'Indeling opgeslagen (' . $gewijzigd . ' gewijzigd).' ];

        case 'indeling_bulk':
            $slot    = $post( 'slot' );
            $geldig  = arrahma_klassen_van_slot( $slot );
            $doel    = sanitize_key( wp_unslash( $_POST['doel'] ?? '' ) );
            if ( $doel === '' ) return [ false, 'Kies eerst een klas.' ];
            $doel    = $doel === '__geen' ? '' : $doel;      // "Uit de klas halen"
            if ( $doel !== '' && ! isset( $geldig[ $doel ] ) ) return [ false, 'Onbekende klas.' ];
            $ids     = array_filter( array_map( 'absint', (array) ( $_POST['leerlingen'] ?? [] ) ) );
            if ( ! $ids ) return [ false, 'Selecteer eerst leerlingen.' ];
            $in_slot = arrahma_leerling_ids_in_slot( $slot );
            $gedaan  = 0;
            foreach ( $ids as $id ) {
                if ( ! in_array( (int) $id, $in_slot, true ) ) continue;
                $wpdb->update( $deelnames, [ 'klas' => $doel ], [ 'inschrijving_id' => (int) $id, 'rooster' => $slot ], [ '%s' ], [ '%d', '%s' ] );
                $gedaan++;
            }
            return [ true, $gedaan . ' leerling' . ( $gedaan === 1 ? '' : 'en' ) . ( $doel !== '' ? ' in ' . $geldig[ $doel ] . ' gezet.' : ' uit de klas gehaald.' ) ];

        case 'rooster_bulk':
            // Leerlingen in één keer naar een ander blok; alleen tussen blokken die deze gebruiker beheert.
            $slot    = $post( 'slot' );
            $doel    = sanitize_key( wp_unslash( $_POST['doel'] ?? '' ) );
            $mag     = arrahma_beheer_slots();
            if ( ! isset( $mag[ $slot ] ) ) return [ false, 'Je mag deze groep niet beheren.' ];
            if ( $doel === '' ) return [ false, 'Kies eerst een groep.' ];
            if ( ! isset( $mag[ $doel ] ) ) return [ false, 'Je mag geen leerlingen in die groep zetten.' ];
            if ( $doel === $slot ) return [ false, 'Dat is dezelfde groep.' ];

            $ids = array_filter( array_map( 'absint', (array) ( $_POST['leerlingen'] ?? [] ) ) );
            if ( ! $ids ) return [ false, 'Selecteer eerst leerlingen.' ];

            $in_slot = arrahma_leerling_ids_in_slot( $slot );
            $ruimte  = arrahma_cap_for( $doel ) - arrahma_rooster_count( $doel );
            $gedaan  = 0;
            foreach ( $ids as $id ) {
                if ( ! in_array( (int) $id, $in_slot, true ) ) continue;
                if ( $gedaan >= $ruimte ) {
                    return [ false, $gedaan . ' verplaatst; daarna zat ' . arrahma_roster_label( $doel ) . ' vol.' ];
                }
                // De klas hoort bij het oude blok en gaat dus niet mee. Volgt de leerling het doelblok
                // al, dan is verplaatsen zinloos: de deelname zou botsen op (leerling, rooster).
                if ( arrahma_volgt_les( (int) $id, $doel ) ) continue;
                $wpdb->update( $deelnames, [ 'rooster' => $doel, 'klas' => '' ], [ 'inschrijving_id' => (int) $id, 'rooster' => $slot ], [ '%s', '%s' ], [ '%d', '%s' ] );
                $gedaan++;
            }
            return [ true, $gedaan . ' leerling' . ( $gedaan === 1 ? '' : 'en' ) . ' verplaatst naar ' . arrahma_roster_label( $doel ) . '.' ];

        case 'les_toevoegen':
        case 'les_opslaan': {
            $nieuw   = ( $actie === 'les_toevoegen' );
            $lessen  = arrahma_eigen_lessen();
            $slot    = $nieuw ? '' : sanitize_key( wp_unslash( $_POST['les'] ?? '' ) );
            if ( ! $nieuw && ! isset( $lessen[ $slot ] ) ) return [ false, 'Les niet gevonden.' ];
            if ( $nieuw && count( $lessen ) >= ARRAHMA_EIGEN_MAX ) {
                return [ false, 'Er zijn al ' . (int) ARRAHMA_EIGEN_MAX . ' eigen lessen.' ];
            }

            $n   = $naam( 'naam' );
            $dag = $post( 'dag' );
            if ( $n === '' || $dag === '' ) return [ false, 'Vul een naam en een lesdag in.' ];
            if ( arrahma_eigen_naam_bezet( $n, $slot ) ) return [ false, 'Er bestaat al een les met de naam "' . $n . '".' ];

            // De lesdagen worden uit deze tekst afgeleid; zonder herkenbare dag heeft de les er geen.
            $weekdagen = arrahma_weekdagen_uit_tekst( $dag );
            if ( ! $weekdagen ) {
                return [ false, 'Schrijf de lesdag voluit, bijvoorbeeld "Zaterdag" of "Maandag & woensdag". Anders weet het systeem niet wanneer er les is.' ];
            }

            $gekozen = isset( $_POST['velden'] ) && is_array( $_POST['velden'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['velden'] ) ) : [];
            $gekozen = array_values( array_intersect( array_keys( arrahma_eigen_veld_groepen() ), $gekozen ) );
            $cap     = arrahma_clamp_cap( (int) $post( 'cap' ) ?: ARRAHMA_GROEP_CAP );
            $bevestigd = ! empty( $_POST['bevestig'] );

            if ( ! $nieuw ) {
                // Verzet je de dag, dan vallen bestaande aanwezigheidsregels er misschien buiten.
                $kwijt = arrahma_aanwezigheid_buiten_dagen( $slot, $weekdagen );
                if ( $kwijt > 0 && ! $bevestigd ) {
                    return [ false, $kwijt . ' aanwezigheidsregel(s) vallen buiten deze lesdag(en) en verdwijnen uit de lijsten (ze blijven wel bewaard). Zet het vinkje aan om door te gaan.' ];
                }
                // Een veldgroep uitvinken waar al gegevens in staan: melden, niet wissen.
                $verdwenen = array_values( array_diff( (array) $lessen[ $slot ]['velden'], $gekozen ) );
                $met_data  = $verdwenen ? arrahma_eigen_aantal_met_gegevens( $slot, $verdwenen ) : 0;
                if ( $met_data > 0 && ! $bevestigd ) {
                    return [ false, 'Bij ' . $met_data . ' deelnemer(s) staan gegevens in een veld dat je uitvinkt. Ze blijven bewaard maar zijn niet meer zichtbaar. Zet het vinkje aan om door te gaan.' ];
                }
            }

            $zichtbaar = sanitize_key( wp_unslash( $_POST['zichtbaar'] ?? 'nee' ) );
            if ( ! in_array( $zichtbaar, [ 'nee', 'link', 'ja' ], true ) ) $zichtbaar = 'nee';
            $prijs = (float) str_replace( [ ' ', ',' ], [ '', '.' ], $post( 'prijs' ) );
            $reglement = esc_url_raw( trim( (string) wp_unslash( $_POST['reglement'] ?? '' ) ) );

            $record = [
                'naam'      => $n,
                'dag'       => $dag,
                'tijd'      => $post( 'tijd' ),
                'velden'    => $gekozen,
                'cap'       => $cap,
                'zichtbaar' => $zichtbaar,
                'prijs'     => max( 0, $prijs ),
                'reglement' => $reglement,
                'actief'    => $nieuw ? true : ! empty( $lessen[ $slot ]['actief'] ),
            ];

            $opgeslagen = get_option( ARRAHMA_EIGEN_OPTION, [] );
            if ( ! is_array( $opgeslagen ) ) $opgeslagen = [];
            if ( $nieuw ) {
                $slot = 'eigen_' . substr( md5( uniqid( '', true ) ), 0, 10 );
            } else {
                $record = array_merge( $opgeslagen[ $slot ] ?? [], $record );
            }
            $opgeslagen[ $slot ] = $record;
            update_option( ARRAHMA_EIGEN_OPTION, $opgeslagen, false );

            return [ true, $nieuw
                ? 'Les "' . $n . '" aangemaakt. Koppel er een docent aan bij Docenten, en voeg deelnemers toe via Beheer op de docentenpagina.'
                : 'Les "' . $n . '" opgeslagen.' ];
        }

        case 'les_archiveren':
        case 'les_heractiveren': {
            $slot   = sanitize_key( wp_unslash( $_POST['les'] ?? '' ) );
            $lessen = get_option( ARRAHMA_EIGEN_OPTION, [] );
            if ( ! is_array( $lessen ) || ! isset( $lessen[ $slot ] ) ) return [ false, 'Les niet gevonden.' ];
            $lessen[ $slot ]['actief'] = ( $actie === 'les_heractiveren' );
            update_option( ARRAHMA_EIGEN_OPTION, $lessen, false );
            return [ true, $actie === 'les_heractiveren'
                ? 'Les weer in gebruik.'
                : 'Les gearchiveerd: hij blijft bestaan met zijn deelnemers en aanwezigheid, maar verdwijnt uit de keuzelijsten.' ];
        }

        case 'les_verwijderen': {
            $slot   = sanitize_key( wp_unslash( $_POST['les'] ?? '' ) );
            $lessen = get_option( ARRAHMA_EIGEN_OPTION, [] );
            if ( ! is_array( $lessen ) || ! isset( $lessen[ $slot ] ) ) return [ false, 'Les niet gevonden.' ];

            $deelnemers = arrahma_slot_aantal_leerlingen( $slot );
            if ( $deelnemers > 0 ) {
                return [ false, 'Er zitten nog ' . $deelnemers . ' deelnemer(s) in deze les. Verplaats of verwijder ze eerst, of archiveer de les.' ];
            }
            $aanwezigheid = arrahma_slot_aantal_aanwezigheid( $slot );
            if ( $aanwezigheid > 0 ) {
                return [ false, 'Er staan nog ' . $aanwezigheid . ' aanwezigheidsregel(s) op deze les. Archiveer hem, of laat het bestuur de aanwezigheid eerst opruimen.' ];
            }

            $naam_was = (string) ( $lessen[ $slot ]['naam'] ?? '' );
            unset( $lessen[ $slot ] );
            update_option( ARRAHMA_EIGEN_OPTION, $lessen, false );
            arrahma_slot_opruimen( $slot );
            return [ true, 'Les "' . $naam_was . '" verwijderd.' ];
        }

        // ── Lesblokken voor kinderen
        case 'blok_toevoegen':
        case 'blok_opslaan': {
            $nieuw    = ( $actie === 'blok_toevoegen' );
            $register = arrahma_rooster_register();
            $slot     = $nieuw ? '' : sanitize_key( wp_unslash( $_POST['slot'] ?? '' ) );
            if ( ! $nieuw && ! isset( $register['blokken'][ $slot ] ) ) return [ false, 'Lesblok niet gevonden.' ];
            if ( $nieuw && count( $register['blokken'] ) >= ARRAHMA_ROOSTER_MAX ) {
                return [ false, 'Er zijn al ' . (int) ARRAHMA_ROOSTER_MAX . ' lesblokken.' ];
            }

            $dag  = $post( 'dag' );
            $tijd = $post( 'tijd' );
            $blok = $post( 'blok' );
            $bezwaar = arrahma_rooster_dag_controle( $dag, $slot, $nieuw, ! empty( $_POST['bevestig'] ) );
            if ( $bezwaar !== null ) return [ false, $bezwaar ];
            if ( $tijd === '' ) return [ false, 'Vul een lestijd in, bijvoorbeeld "09:00–11:00".' ];

            $record = [ 'dag' => $dag, 'tijd' => $tijd, 'blok' => $blok,
                        'actief' => $nieuw ? true : ! empty( $register['blokken'][ $slot ]['actief'] ) ];

            // Twee blokken met hetzelfde label zijn in de keuzelijsten niet te onderscheiden.
            $label = $dag . ' — ' . $tijd . ( $blok !== '' ? ' (' . $blok . ')' : '' );
            if ( arrahma_rooster_label_bezet( $label, $slot ) ) {
                return [ false, 'Er bestaat al een lesblok of lesgroep met de omschrijving "' . $label . '". Geef dit blok een eigen blokaanduiding, dag of tijd.' ];
            }

            if ( $nieuw ) {
                $slot = 'blok_' . substr( md5( uniqid( '', true ) ), 0, 10 );
            } else {
                $record = array_merge( $register['blokken'][ $slot ], $record );
            }
            $register['blokken'][ $slot ] = $record;
            arrahma_rooster_bewaren( $register );

            return [ true, $nieuw
                ? 'Lesblok "' . $label . '" aangemaakt. Stel de capaciteit en de status in bij Instellingen, en koppel er docenten aan bij Docenten.'
                : 'Lesblok "' . $label . '" opgeslagen.' ];
        }

        case 'blok_archiveren':
        case 'blok_heractiveren':
        case 'groep_archiveren':
        case 'groep_heractiveren': {
            $soort    = strpos( $actie, 'blok_' ) === 0 ? 'blokken' : 'groepen';
            $woord    = $soort === 'blokken' ? 'Lesblok' : 'Lesgroep';
            $aan      = ( substr( $actie, -12 ) === 'heractiveren' );
            $register = arrahma_rooster_register();
            $slot     = sanitize_key( wp_unslash( $_POST['slot'] ?? '' ) );
            if ( ! isset( $register[ $soort ][ $slot ] ) ) return [ false, $woord . ' niet gevonden.' ];

            $register[ $soort ][ $slot ]['actief'] = $aan;
            arrahma_rooster_bewaren( $register );
            return [ true, $aan
                ? $woord . ' weer in gebruik.'
                : $woord . ' gearchiveerd: leerlingen en aanwezigheid blijven bewaard, maar hij verdwijnt uit het formulier en uit de keuzelijsten.' ];
        }

        case 'blok_verwijderen':
        case 'groep_verwijderen': {
            $soort    = $actie === 'blok_verwijderen' ? 'blokken' : 'groepen';
            $woord    = $soort === 'blokken' ? 'Lesblok' : 'Lesgroep';
            $register = arrahma_rooster_register();
            $slot     = sanitize_key( wp_unslash( $_POST['slot'] ?? '' ) );
            if ( ! isset( $register[ $soort ][ $slot ] ) ) return [ false, $woord . ' niet gevonden.' ];

            $bezwaar = arrahma_rooster_verwijder_bezwaar( $slot );
            if ( $bezwaar !== null ) return [ false, $bezwaar ];

            $label_was = arrahma_roster_label( $slot );
            unset( $register[ $soort ][ $slot ] );
            arrahma_rooster_bewaren( $register );
            arrahma_slot_opruimen( $slot );
            return [ true, $woord . ' "' . $label_was . '" verwijderd.' ];
        }

        // ── Lesgroepen voor jongeren & volwassenen
        case 'groep_toevoegen':
        case 'groep_opslaan': {
            $nieuw    = ( $actie === 'groep_toevoegen' );
            $register = arrahma_rooster_register();
            $slot     = $nieuw ? '' : sanitize_key( wp_unslash( $_POST['slot'] ?? '' ) );
            if ( ! $nieuw && ! isset( $register['groepen'][ $slot ] ) ) return [ false, 'Lesgroep niet gevonden.' ];
            if ( $nieuw && count( $register['groepen'] ) >= ARRAHMA_ROOSTER_MAX ) {
                return [ false, 'Er zijn al ' . (int) ARRAHMA_ROOSTER_MAX . ' lesgroepen.' ];
            }

            $categorie = sanitize_key( wp_unslash( $_POST['categorie'] ?? '' ) );
            $niveau    = sanitize_key( wp_unslash( $_POST['niveau'] ?? '' ) );
            $dag       = $post( 'dag' );
            $tijd      = $post( 'tijd' );

            // De doelgroep bepaalt welke niveaus kunnen; kinderen horen bij een lesblok, niet hier.
            $doelgroepen = array_diff( arrahma_active_categories(), [ 'kinderen' ] );
            if ( ! in_array( $categorie, $doelgroepen, true ) ) {
                return [ false, 'Kies een doelgroep (broeders of zusters, jongeren of volwassenen).' ];
            }
            if ( ! isset( arrahma_niveaus_voor_categorie( $categorie )[ $niveau ] ) ) {
                return [ false, 'Dit niveau hoort niet bij deze doelgroep. Kies een niveau uit de lijst.' ];
            }

            // Een bestaande groep van doelgroep wisselen laat de inschrijving_voor van haar
            // leerlingen uit de pas lopen met de groep waar ze in zitten.
            if ( ! $nieuw ) {
                $was = (string) ( $register['groepen'][ $slot ]['categorie'] ?? '' );
                if ( $was !== $categorie && arrahma_slot_aantal_leerlingen( $slot ) > 0 ) {
                    return [ false, 'Deze groep heeft al leerlingen, dus de doelgroep kan niet meer wijzigen. Maak een nieuwe groep aan en verplaats ze daarheen.' ];
                }
            }

            $bezwaar = arrahma_rooster_dag_controle( $dag, $slot, $nieuw, ! empty( $_POST['bevestig'] ) );
            if ( $bezwaar !== null ) return [ false, $bezwaar ];
            if ( $tijd === '' ) return [ false, 'Vul een lestijd in, bijvoorbeeld "19:00–20:30".' ];

            $label = $dag . ' ' . $tijd . ' — ' . arrahma_niveau_label( $niveau );
            if ( arrahma_rooster_label_bezet( $label, $slot ) ) {
                return [ false, 'Er bestaat al een lesgroep met de omschrijving "' . $label . '". Kies een andere dag, tijd of niveau.' ];
            }

            $record = [ 'categorie' => $categorie, 'niveau' => $niveau, 'dag' => $dag, 'tijd' => $tijd,
                        'actief' => $nieuw ? true : ! empty( $register['groepen'][ $slot ]['actief'] ) ];

            if ( $nieuw ) {
                $slot = 'groep_' . substr( md5( uniqid( '', true ) ), 0, 10 );
            } else {
                // array_merge houdt onder andere standaard_status van de oorspronkelijke groep heel.
                $record = array_merge( $register['groepen'][ $slot ], $record );
            }
            $register['groepen'][ $slot ] = $record;
            arrahma_rooster_bewaren( $register );

            return [ true, $nieuw
                ? 'Lesgroep "' . $label . '" aangemaakt. Stel de capaciteit en de status in bij Instellingen, en koppel er docenten aan bij Docenten.'
                : 'Lesgroep "' . $label . '" opgeslagen.' ];
        }

        case 'rooster_herstellen': {
            if ( $post( 'bevestig_tekst' ) !== 'HERSTEL' ) {
                return [ false, 'Typ HERSTEL in het vakje om het rooster terug te zetten naar de standaard.' ];
            }
            // Alleen de optie weg; arrahma_rooster_register() valt dan terug op de standaarden.
            // Leerlingen, aanwezigheid en klassen blijven onaangeroerd.
            delete_option( ARRAHMA_ROOSTER_OPTION );
            return [ true, 'Het lesrooster staat weer op de standaard uit de plugin. Zelf toegevoegde blokken en groepen zijn daarmee verdwenen uit de keuzelijsten; hun leerlingen en aanwezigheid staan nog in de database.' ];
        }

        case 'vakantie_toevoegen':
            $n   = $naam( 'naam' );
            $van = $post( 'van' );
            $tot = $post( 'tot' );
            if ( $n === '' || ! arrahma_geldige_datum( $van ) || ! arrahma_geldige_datum( $tot ) || $van > $tot ) {
                return [ false, 'Vul een naam in en een geldige periode (van vóór tot).' ];
            }
            $slots = [];
            if ( $post( 'bereik' ) === 'gekozen' ) {
                $gekozen = isset( $_POST['vakantie_slots'] ) && is_array( $_POST['vakantie_slots'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['vakantie_slots'] ) ) : [];
                $slots   = array_values( array_intersect( array_keys( arrahma_roster_labels() ), $gekozen ) );
                if ( ! $slots ) return [ false, 'Kies minstens één groep, of kies "Alle groepen".' ];
            }
            $vakanties   = arrahma_vakanties();
            $vakanties[] = [ 'naam' => $n, 'van' => $van, 'tot' => $tot, 'slots' => $slots ];
            update_option( ARRAHMA_VAKANTIES_OPTION, $vakanties, false );
            return [ true, 'Vakantie toegevoegd voor: ' . arrahma_vakantie_bereik( end( $vakanties ) ) . '.' ];

        case 'vakantie_verwijderen':
            $vakanties = arrahma_vakanties();
            unset( $vakanties[ absint( $_POST['index'] ?? -1 ) ] );
            update_option( ARRAHMA_VAKANTIES_OPTION, array_values( $vakanties ), false );
            return [ true, 'Vakantie verwijderd.' ];

        case 'uitzondering_toevoegen':
            $slot  = $post( 'slot' );
            $datum = $post( 'datum' );
            $soort = $post( 'soort' ) === 'extra' ? 'extra' : 'vervalt';
            if ( ! isset( $slots[ $slot ] ) || ! arrahma_geldige_datum( $datum ) ) return [ false, 'Kies een groep en een geldige datum.' ];
            $lijst = array_values( array_filter( arrahma_les_uitzonderingen(), function ( $u ) use ( $slot, $datum ) {
                return ! ( $u['slot'] === $slot && $u['datum'] === $datum ); // één uitzondering per groep per dag
            } ) );
            $lijst[] = [ 'slot' => $slot, 'datum' => $datum, 'soort' => $soort ];
            update_option( ARRAHMA_LES_UITZ_OPTION, $lijst, false );
            return [ true, $soort === 'extra' ? 'Extra les toegevoegd.' : 'Les laten vervallen.' ];

        case 'uitzondering_verwijderen':
            $lijst = arrahma_les_uitzonderingen();
            unset( $lijst[ absint( $_POST['index'] ?? -1 ) ] );
            update_option( ARRAHMA_LES_UITZ_OPTION, array_values( $lijst ), false );
            return [ true, 'Uitzondering verwijderd.' ];

        case 'docenten_opslaan':
            $invoer = isset( $_POST['eenheden'] ) && is_array( $_POST['eenheden'] ) ? wp_unslash( $_POST['eenheden'] ) : [];
            $geldig = arrahma_alle_eenheden();
            $coord  = isset( $_POST['coordinator'] ) && is_array( $_POST['coordinator'] ) ? array_map( 'absint', array_keys( $_POST['coordinator'] ) ) : [];
            $betaal = isset( $_POST['betaalinzage'] ) && is_array( $_POST['betaalinzage'] ) ? array_map( 'absint', array_keys( $_POST['betaalinzage'] ) ) : [];
            foreach ( get_users( [ 'role' => ARRAHMA_DOCENT_ROLE, 'fields' => 'ID' ] ) as $user_id ) {
                $gekozen = isset( $invoer[ $user_id ] ) && is_array( $invoer[ $user_id ] ) ? array_map( 'sanitize_key', $invoer[ $user_id ] ) : [];
                $gekozen = array_values( array_filter( $gekozen, function ( $k ) use ( $geldig ) { return isset( $geldig[ $k ] ); } ) );
                update_user_meta( (int) $user_id, ARRAHMA_DOCENT_META, $gekozen );

                // Coördinator: mag klassen van zijn eigen blokken maken en indelen (vaak een gedeeld account).
                // Betaalinzage: mag de bankgegevens op de leerlingpagina zien. Beide rechten staan per
                // account; een afwezig vinkje betekent dus het recht weghalen.
                $gebruiker = new WP_User( (int) $user_id );
                in_array( (int) $user_id, $coord, true )  ? $gebruiker->add_cap( ARRAHMA_KLAS_CAP )     : $gebruiker->remove_cap( ARRAHMA_KLAS_CAP );
                in_array( (int) $user_id, $betaal, true ) ? $gebruiker->add_cap( ARRAHMA_BETALING_CAP ) : $gebruiker->remove_cap( ARRAHMA_BETALING_CAP );
            }
            return [ true, 'Koppelingen van docenten opgeslagen.' ];
    }
    return [ false, 'Onbekende actie.' ];
}

add_action( 'admin_init', 'arrahma_klassen_post' );

/**
 * Verwerkt de formulieren van de Klassen-pagina vóór de uitvoer en stuurt daarna door.
 * Zonder die omleiding maakt een herladen van de pagina de vorige actie nog een keer.
 */
function arrahma_klassen_post(): void {
    if ( ! isset( $_POST['arrahma_klassen_actie'] ) || ! current_user_can( 'manage_options' ) ) return;
    if ( sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) !== 'arrahma-klassen' ) return;
    check_admin_referer( 'arrahma_klassen' );

    $melding = arrahma_klassen_actie( sanitize_key( wp_unslash( $_POST['arrahma_klassen_actie'] ) ) );
    set_transient( 'arrahma_klassen_melding_' . get_current_user_id(), $melding, 60 );
    wp_safe_redirect( add_query_arg(
        [ 'page' => 'arrahma-klassen', 'tab' => sanitize_key( wp_unslash( $_GET['tab'] ?? 'klassen' ) ) ],
        admin_url( 'admin.php' )
    ) );
    exit;
}

function arrahma_klassen_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $tabs = [ 'klassen' => 'Klassen', 'docenten' => 'Docenten', 'lessen' => 'Lessen', 'rooster' => 'Lesrooster & vakanties' ];
    $tab  = sanitize_key( $_GET['tab'] ?? 'klassen' );
    if ( $tab === 'eigen' ) $tab = 'lessen';   // het tabblad heette tot 1.27.0 "Eigen lessen"
    if ( ! isset( $tabs[ $tab ] ) ) $tab = 'klassen';

    $sleutel_melding = 'arrahma_klassen_melding_' . get_current_user_id();
    $melding         = get_transient( $sleutel_melding );
    if ( is_array( $melding ) ) {
        delete_transient( $sleutel_melding );
    } else {
        $melding = null;
    }
    ?>
    <div class="wrap">
      <h1>Klassen &amp; docenten</h1>
      <p style="color:#666;max-width:760px">Docenten houden de aanwezigheid bij op
        <a href="<?= esc_url( arrahma_docenten_url() ) ?>" target="_blank"><?= esc_html( arrahma_docenten_url() ) ?></a>
        — een gewone pagina van de website met de shortcode <code>[arrahma_docenten]</code>. Ze komen niet in dit beheerscherm.</p>
      <?php if ( ! get_option( ARRAHMA_DOCENTEN_URL_OPTION ) ) : ?>
        <div class="notice notice-warning"><p>De docentenpagina is nog niet gevonden. Maak een pagina (bijv. "Docenten", adres <code>/docenten</code>) met alleen de shortcode <code>[arrahma_docenten]</code> en bekijk hem één keer.</p></div>
      <?php endif; ?>
      <?php if ( $melding ) : ?>
        <div class="notice notice-<?= $melding[0] ? 'success' : 'error' ?> is-dismissible"><p><?= esc_html( $melding[1] ) ?></p></div>
      <?php endif; ?>
      <nav class="nav-tab-wrapper">
        <?php foreach ( $tabs as $sleutel => $label ) : ?>
          <a href="<?= esc_url( admin_url( 'admin.php?page=arrahma-klassen&tab=' . $sleutel ) ) ?>" class="nav-tab <?= $tab === $sleutel ? 'nav-tab-active' : '' ?>"><?= esc_html( $label ) ?></a>
        <?php endforeach; ?>
      </nav>
      <div style="max-width:980px;margin-top:1rem">
        <?php
        if ( $tab === 'klassen' ) arrahma_klassen_tab_klassen();
        if ( $tab === 'docenten' ) arrahma_klassen_tab_docenten();
        if ( $tab === 'lessen' ) arrahma_klassen_tab_lessen();
        if ( $tab === 'rooster' ) arrahma_klassen_tab_rooster();
        ?>
      </div>
    </div>
    <?php
}

/** Opent een beheerformulier met nonce en actie. */
function arrahma_klassen_form_open( string $actie, string $extra = '' ): string {
    return '<form method="post"' . $extra . '>' . wp_nonce_field( 'arrahma_klassen', '_wpnonce', true, false )
        . '<input type="hidden" name="arrahma_klassen_actie" value="' . esc_attr( $actie ) . '">';
}

function arrahma_klassen_tab_klassen(): void {
    $aantal = arrahma_actieve_aantallen_per_slot();
    $kaart  = 'background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.25rem;margin-bottom:1rem';

    echo '<p style="color:#666">Zonder klassen is het hele lesblok één klas. Maak klassen aan als een blok over meerdere docenten wordt verdeeld, en deel daarna de leerlingen in.</p>';

    foreach ( array_keys( arrahma_roster_labels() ) as $slot ) {
        $klassen = arrahma_klassen_van_slot( $slot );
        echo '<div style="' . $kaart . '"><h2 style="margin:0 0 .5rem;font-size:1.05rem">' . esc_html( arrahma_slot_naam( $slot ) )
            . ' <span style="color:#888;font-weight:400">· ' . (int) ( $aantal[ $slot ] ?? 0 ) . ' leerlingen</span></h2>';

        foreach ( $klassen as $id => $naam ) {
            echo '<div style="display:flex;gap:.5rem;align-items:center;margin:.3rem 0">'
                . arrahma_klassen_form_open( 'klas_hernoemen', ' style="display:flex;gap:.4rem"' )
                . '<input type="hidden" name="klas" value="' . esc_attr( $id ) . '">'
                . '<input type="text" name="naam" value="' . esc_attr( $naam ) . '" maxlength="' . ARRAHMA_KLASNAAM_MAX . '" required>'
                . '<button class="button">Hernoemen</button></form>'
                . arrahma_klassen_form_open( 'klas_verwijderen', ' onsubmit="return confirm(\'Klas verwijderen? De leerlingen komen weer bij Nog niet in een klas.\')"' )
                . '<input type="hidden" name="klas" value="' . esc_attr( $id ) . '">'
                . '<button class="button" style="color:#d32f2f;border-color:#d32f2f">Verwijderen</button></form></div>';
        }

        echo arrahma_klassen_form_open( 'klas_toevoegen', ' style="display:flex;gap:.4rem;margin:.5rem 0"' )
            . '<input type="hidden" name="slot" value="' . esc_attr( $slot ) . '">'
            . '<input type="text" name="naam" placeholder="Naam nieuwe klas, bijv. Klas A" maxlength="' . ARRAHMA_KLASNAAM_MAX . '" required>'
            . '<button class="button">Klas toevoegen</button></form>';

        if ( $klassen ) {
            $leerlingen = arrahma_leerlingen_van_slot( $slot );
            echo '<details' . ( $leerlingen ? ' open' : '' ) . '><summary style="cursor:pointer;margin:.5rem 0">Leerlingen indelen</summary>';
            if ( ! $leerlingen ) {
                echo '<p style="color:#888">Nog geen leerlingen in deze groep.</p>';
            } else {
                echo arrahma_klassen_form_open( 'indeling_opslaan' ) . '<input type="hidden" name="slot" value="' . esc_attr( $slot ) . '">'
                    . '<table class="widefat striped" style="max-width:640px"><tbody>';
                foreach ( $leerlingen as $rij ) {
                    $huidig = isset( $klassen[ (string) $rij->klas ] ) ? (string) $rij->klas : '';
                    echo '<tr><td>' . esc_html( trim( $rij->voornaam . ' ' . $rij->achternaam ) )
                        . '<br><small style="color:#888">' . esc_html( arrahma_niveau_label( $rij->niveau ) ) . '</small></td><td>'
                        . '<select name="indeling[' . (int) $rij->id . ']"><option value="">— nog niet in een klas —</option>';
                    foreach ( $klassen as $id => $naam ) {
                        echo '<option value="' . esc_attr( $id ) . '"' . selected( $huidig, $id, false ) . '>' . esc_html( $naam ) . '</option>';
                    }
                    echo '</select></td></tr>';
                }
                echo '</tbody></table><p><button class="button button-primary">Indeling opslaan</button></p></form>';
            }
            echo '</details>';
        }
        echo '</div>';
    }
}

function arrahma_klassen_tab_docenten(): void {
    $docenten = get_users( [ 'role' => ARRAHMA_DOCENT_ROLE, 'orderby' => 'display_name' ] );
    $eenheden = arrahma_alle_eenheden();

    echo '<p style="color:#666;max-width:760px">Een docent toevoegen: <a href="' . esc_url( admin_url( 'user-new.php' ) ) . '">Gebruikers → Nieuwe gebruiker</a>, '
        . 'kies bij <strong>Rol</strong> "Docent" en laat WordPress de inlogmail sturen. Koppel de docent daarna hier aan een of meer groepen of klassen. '
        . 'Stopt iemand, zet dan de rol op "Geen rol voor deze site" of verwijder het account. '
        . 'Een <strong>coördinator</strong> is gewoon zo\'n account (mag ook een gedeeld account zijn) met het vinkje hieronder aan: die kan op /docenten zelf de klassen van zijn groepen regelen. '
        . 'Met het tweede vinkje ziet iemand ook de betaalgegevens van een leerling; standaard blijven die op /docenten verborgen.</p>';

    if ( ! $docenten ) {
        echo '<p><em>Er zijn nog geen docenten.</em></p>';
        return;
    }

    echo arrahma_klassen_form_open( 'docenten_opslaan' );
    foreach ( $docenten as $docent ) {
        $gekozen = array_keys( arrahma_docent_eenheden( (int) $docent->ID ) );
        echo '<fieldset style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.25rem;margin-bottom:1rem">'
            . '<legend style="font-weight:600;padding:0 .35rem">' . esc_html( $docent->display_name ) . ' <span style="color:#888;font-weight:400">' . esc_html( $docent->user_email ) . '</span></legend>'
            . '<label style="display:block;margin-bottom:.6rem"><input type="checkbox" name="coordinator[' . (int) $docent->ID . ']" value="1"'
            . checked( user_can( $docent, ARRAHMA_KLAS_CAP ), true, false ) . '> <strong>Coördinator</strong> '
            . '<span style="color:#888">— mag op /docenten zelf klassen aanmaken, hernoemen en leerlingen indelen, voor de groepen hieronder.</span></label>'
            . '<label style="display:block;margin-bottom:.6rem"><input type="checkbox" name="betaalinzage[' . (int) $docent->ID . ']" value="1"'
            . checked( user_can( $docent, ARRAHMA_BETALING_CAP ), true, false ) . '> <strong>Mag betaalgegevens zien</strong> '
            . '<span style="color:#888">— ziet rekeningnummer, naam rekeninghouder en betaalwijze op de leerlingpagina. Wijzigen en exporteren blijft hier in wp-admin.</span></label>'
            . '<input type="hidden" name="eenheden[' . (int) $docent->ID . '][]" value="">'
            . '<div style="columns:2 320px;column-gap:1.5rem">';
        foreach ( $eenheden as $sleutel => $eenheid ) {
            $inspring = $eenheid['klas'] !== '' ? 'margin-left:1.4rem;' : 'margin-top:.35rem;';
            echo '<label style="display:block;break-inside:avoid;' . $inspring . '"><input type="checkbox" name="eenheden[' . (int) $docent->ID . '][]" value="' . esc_attr( $sleutel ) . '"'
                . checked( in_array( $sleutel, $gekozen, true ), true, false ) . '> ' . esc_html( $eenheid['label'] ) . '</label>';
        }
        echo '</div></fieldset>';
    }
    echo '<p><button class="button button-primary">Koppelingen opslaan</button></p></form>';
}

// ── Lesrooster: helpers voor het beheerscherm ────────────────

/**
 * Schrijft het register weg. Bestond de optie nog niet, dan worden de standaarden hiermee
 * meegezaaid: arrahma_rooster_register() gaf ze al terug, dus wat hier wegschrijft is compleet.
 */
function arrahma_rooster_bewaren( array $register ): void {
    update_option( ARRAHMA_ROOSTER_OPTION, [
        'blokken' => $register['blokken'] ?? [],
        'groepen' => $register['groepen'] ?? [],
    ], false );
}

/**
 * De twee controles die voor elk lesblok en elke lesgroep gelden. Geeft null als het mag,
 * anders de melding voor het bestuur.
 *
 * De lesdagen worden uit de dagtekst afgeleid (arrahma_weekdagen_uit_tekst), dus een dag zonder
 * herkenbare weekdagnaam levert een groep op die nul lesdagen heeft en waarvan de presentielijst
 * onbereikbaar is. En wie een dag verzet terwijl er aanwezigheid op de oude dag staat, verliest
 * die rijen uit de lijsten — ze blijven wel in de database.
 */
function arrahma_rooster_dag_controle( string $dag, string $slot, bool $nieuw, bool $bevestigd ): ?string {
    if ( $dag === '' ) return 'Vul een lesdag in.';

    $weekdagen = arrahma_weekdagen_uit_tekst( $dag );
    if ( ! $weekdagen ) {
        return 'Schrijf de lesdag voluit, bijvoorbeeld "Zaterdag" of "Maandag & woensdag". '
             . 'Afkortingen als "za" worden niet herkend, en dan weet het systeem niet wanneer er les is.';
    }

    if ( ! $nieuw ) {
        $kwijt = arrahma_aanwezigheid_buiten_dagen( $slot, $weekdagen );
        if ( $kwijt > 0 && ! $bevestigd ) {
            return $kwijt . ' aanwezigheidsregel(s) vallen buiten deze lesdag(en) en verdwijnen uit de '
                 . 'presentielijst en de kalender (ze blijven wel bewaard). Zet het vinkje aan om door te gaan.';
        }
    }
    return null;
}

/** Zou dit label gelijk zijn aan dat van een ander blok, groep of eigen les? */
function arrahma_rooster_label_bezet( string $label, string $negeer = '' ): bool {
    $sleutel = arrahma_klasnaam_sleutel( $label );
    foreach ( arrahma_roster_labels() as $id => $bestaand ) {
        if ( (string) $id === $negeer ) continue;
        if ( arrahma_klasnaam_sleutel( $bestaand ) === $sleutel ) return true;
    }
    return false;
}

/**
 * Mag deze roostersleutel echt verwijderd worden? null = ja, anders de reden.
 *
 * Uitgeschreven en afgewezen inschrijvingen tellen mee: hun rooster zou anders naar een groep
 * wijzen die niet meer bestaat. Voor een groep met voorgeschiedenis is archiveren het gereedschap.
 */
function arrahma_rooster_verwijder_bezwaar( string $slot ): ?string {
    $leerlingen = arrahma_slot_aantal_leerlingen( $slot );
    if ( $leerlingen > 0 ) {
        return 'Er staan nog ' . $leerlingen . ' inschrijving(en) op deze groep — uitgeschreven leerlingen '
             . 'van eerdere jaren tellen ook mee. Verplaats ze eerst naar een andere groep, of archiveer deze.';
    }
    $aanwezigheid = arrahma_slot_aantal_aanwezigheid( $slot );
    if ( $aanwezigheid > 0 ) {
        return 'Er staan nog ' . $aanwezigheid . ' aanwezigheidsregel(s) op deze groep. Archiveer hem; '
             . 'dan blijft de aanwezigheid bewaard en verdwijnt de groep wel uit de keuzelijsten.';
    }
    return null;
}

// ── Eigen lessen: helpers voor het beheerscherm ──────────────

/** Is deze lesnaam al in gebruik? Vergelijkt los van hoofdletters en dubbele spaties. */
function arrahma_eigen_naam_bezet( string $naam, string $negeer = '' ): bool {
    $sleutel = arrahma_klasnaam_sleutel( $naam );
    foreach ( arrahma_eigen_lessen() as $id => $les ) {
        if ( (string) $id === $negeer ) continue;
        if ( arrahma_klasnaam_sleutel( (string) $les['naam'] ) === $sleutel ) return true;
    }
    // Ook niet gelijk aan een bestaand lesblok of een lesgroep: anders zijn ze niet uit elkaar te houden.
    foreach ( arrahma_roster_labels() as $id => $label ) {
        if ( isset( arrahma_eigen_lessen()[ $id ] ) ) continue;
        if ( arrahma_klasnaam_sleutel( $label ) === $sleutel ) return true;
    }
    return false;
}

/** Keuzelijst voor de zichtbaarheid van een eigen les op het inschrijfformulier. */
function arrahma_eigen_zichtbaar_opties( string $huidig ): string {
    $opties = [
        'nee'  => 'Niet — deelnemers worden met de hand ingevoerd',
        'link' => 'Alleen via een toegangslink',
        'ja'   => 'Ja, zichtbaar voor iedereen',
    ];
    $html = '';
    foreach ( $opties as $waarde => $label ) {
        $html .= '<option value="' . esc_attr( $waarde ) . '"' . selected( $huidig, $waarde, false ) . '>' . esc_html( $label ) . '</option>';
    }
    return $html;
}

/** Hoeveel inschrijvingen (elke status) horen bij deze les? */
function arrahma_slot_aantal_leerlingen( string $slot ): int {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_DEELNAME_TABLE;
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE rooster = %s", $slot ) );
}

/** Hoeveel aanwezigheidsrijen horen bij deze les? */
function arrahma_slot_aantal_aanwezigheid( string $slot ): int {
    global $wpdb;
    $table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE rooster = %s", $slot ) );
}

/**
 * Aanwezigheid die buiten de nieuwe lesdagen zou vallen. Lesdagen worden uit de dagtekst afgeleid,
 * dus na het verzetten van een dag verdwijnen die rijen uit presentielijst, kalender en overzicht —
 * ze blijven wel in de database staan.
 */
function arrahma_aanwezigheid_buiten_dagen( string $slot, array $weekdagen ): int {
    global $wpdb;
    if ( ! $weekdagen ) return arrahma_slot_aantal_aanwezigheid( $slot );
    $table = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $lijst = implode( ',', array_map( 'intval', $weekdagen ) );
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE rooster = %s AND ( WEEKDAY(lesdatum) + 1 ) NOT IN ({$lijst})",
        $slot
    ) );
}

/** Leerlingen van deze les met gegevens in een veldgroep die op het punt staat te verdwijnen. */
function arrahma_eigen_aantal_met_gegevens( string $slot, array $groepen ): int {
    global $wpdb;
    $table    = $wpdb->prefix . ARRAHMA_TABLE;
    $bekend   = arrahma_eigen_veld_groepen();
    $kolommen = [];
    foreach ( $groepen as $groep ) {
        foreach ( $bekend[ $groep ]['kolommen'] ?? [] as $kolom ) {
            if ( $kolom === 'cp_anders' ) continue;            // vinkje zegt niets over ingevulde gegevens
            $kolommen[] = $kolom;
        }
    }
    if ( ! $kolommen ) return 0;

    $delen = [];
    foreach ( array_unique( $kolommen ) as $kolom ) {
        $delen[] = "( {$kolom} IS NOT NULL AND {$kolom} != '' )";
    }
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE id IN (SELECT inschrijving_id FROM {$wpdb->prefix}" . ARRAHMA_DEELNAME_TABLE . " WHERE rooster = %s)
         AND ( " . implode( ' OR ', $delen ) . " )",
        $slot
    ) );
}

/**
 * Haalt een lesblok, lesgroep of eigen les weg uit alle plekken waar de sleutel kan staan:
 * klassen, vakanties, lesuitzonderingen, capaciteit, status en docentkoppelingen.
 *
 * De rooster-kolom van bestaande inschrijvingen blijft bewust staan — die is de geschiedenis.
 */
function arrahma_slot_opruimen( string $slot ): void {
    $klassen = arrahma_klassen();
    foreach ( $klassen as $id => $klas ) {
        if ( ( $klas['slot'] ?? '' ) === $slot ) unset( $klassen[ $id ] );
    }
    update_option( ARRAHMA_KLASSEN_OPTION, $klassen, false );

    $vakanties = arrahma_vakanties();
    foreach ( $vakanties as $i => $vakantie ) {
        if ( empty( $vakantie['slots'] ) ) continue;
        $over = array_values( array_diff( (array) $vakantie['slots'], [ $slot ] ) );
        // Gold de vakantie alleen voor deze les, dan heeft hij geen betekenis meer.
        if ( ! $over ) { unset( $vakanties[ $i ] ); continue; }
        $vakanties[ $i ]['slots'] = $over;
    }
    update_option( ARRAHMA_VAKANTIES_OPTION, array_values( $vakanties ), false );

    $uitzonderingen = get_option( ARRAHMA_LES_UITZ_OPTION, [] );
    if ( is_array( $uitzonderingen ) && isset( $uitzonderingen[ $slot ] ) ) {
        unset( $uitzonderingen[ $slot ] );
        update_option( ARRAHMA_LES_UITZ_OPTION, $uitzonderingen, false );
    }

    foreach ( [ ARRAHMA_SLOT_CAP_OPTION, ARRAHMA_SLOT_STATUS_OPTION ] as $optie ) {
        $waarden = get_option( $optie, [] );
        if ( is_array( $waarden ) && isset( $waarden[ $slot ] ) ) {
            unset( $waarden[ $slot ] );
            update_option( $optie, $waarden );
        }
    }

    foreach ( get_users( [ 'role' => ARRAHMA_DOCENT_ROLE, 'fields' => 'ID' ] ) as $user_id ) {
        $eenheden = get_user_meta( (int) $user_id, ARRAHMA_DOCENT_META, true );
        if ( ! is_array( $eenheden ) || ! in_array( $slot, $eenheden, true ) ) continue;
        update_user_meta( (int) $user_id, ARRAHMA_DOCENT_META, array_values( array_diff( $eenheden, [ $slot ] ) ) );
    }
}

// ── Eigen lessen: het tabblad ────────────────────────────────

/** Opmaak van één kaart in het tabblad Lessen. */
function arrahma_lessen_kaart_stijl( bool $actief = true ): string {
    return 'background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.25rem;margin-bottom:1rem'
         . ( $actief ? '' : ';opacity:.65' );
}

/** Kop van een sectie in het tabblad Lessen. */
function arrahma_lessen_sectie_kop( string $titel, string $uitleg ): void {
    echo '<h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:2rem 0 .25rem">'
        . esc_html( $titel ) . '</h2>'
        . '<p style="color:#666;max-width:760px;margin:0 0 1rem">' . $uitleg . '</p>';
}

/**
 * Regel met de aantallen achter de titel van een kaart, plus de archiefmarkering.
 * Die aantallen bepalen of verwijderen mag, dus ze horen bij de knoppen in beeld te staan.
 */
function arrahma_lessen_aantallen( string $slot, bool $actief ): string {
    $leerlingen = arrahma_slot_aantal_leerlingen( $slot );
    $aanwez     = arrahma_slot_aantal_aanwezigheid( $slot );
    return ( $actief ? '' : ' <span style="color:#a06800;font-weight:400">· gearchiveerd</span>' )
        . ' <span style="color:#888;font-weight:400">· ' . $leerlingen . ' ' . ( $leerlingen === 1 ? 'leerling' : 'leerlingen' )
        . ' · ' . $aanwez . ' aanwezigheidsregels</span>';
}

/** Archiveer-, heractiveer- en verwijderknoppen onder een kaart, met de reden als het niet mag. */
function arrahma_lessen_knoppen( string $voorvoegsel, string $slot, bool $actief ): void {
    $bezwaar = arrahma_rooster_verwijder_bezwaar( $slot );

    echo '<p style="margin:.75rem 0 0;display:flex;gap:.5rem;flex-wrap:wrap">';
    echo arrahma_klassen_form_open( $actief ? $voorvoegsel . '_archiveren' : $voorvoegsel . '_heractiveren', ' style="display:inline"' )
        . '<input type="hidden" name="slot" value="' . esc_attr( $slot ) . '">'
        . '<button class="button">' . ( $actief ? 'Archiveren' : 'Weer in gebruik nemen' ) . '</button></form>';

    if ( $bezwaar === null ) {
        echo arrahma_klassen_form_open( $voorvoegsel . '_verwijderen', ' style="display:inline" onsubmit="return confirm(\'Definitief verwijderen? Dit kan niet ongedaan worden gemaakt.\')"' )
            . '<input type="hidden" name="slot" value="' . esc_attr( $slot ) . '">'
            . '<button class="button" style="color:#d32f2f;border-color:#d32f2f">Verwijderen</button></form>';
    } else {
        echo '<button class="button" disabled title="' . esc_attr( $bezwaar ) . '">Verwijderen</button>';
    }
    echo '</p>';

    if ( $bezwaar !== null ) {
        echo '<p class="description" style="margin:.5rem 0 0">' . esc_html( $bezwaar ) . '</p>';
    }
}

/** Het vinkje dat nodig is zodra er gegevens of aanwezigheid in het geding zijn. */
function arrahma_lessen_bevestiging(): void {
    echo '<p style="margin:.75rem 0 0"><label style="color:#666;font-size:.9rem">'
        . '<input type="checkbox" name="bevestig" value="1"> Ja, ik weet het zeker '
        . '(nodig als er aanwezigheid of gegevens in het geding zijn)</label></p>';
}

function arrahma_klassen_tab_lessen(): void {
    echo '<p style="color:#666;max-width:760px">Hier staat het hele lesaanbod: de lesblokken voor de kinderen, de lesgroepen '
        . 'voor broeders en zusters, en de eigen lessen. Je kunt groepen toevoegen, de dag of tijd aanpassen, ze archiveren '
        . 'en — zolang er niemand meer in zit — verwijderen.</p>'
        . '<p style="color:#666;max-width:760px"><strong>Capaciteit en status</strong> (open, gesloten, alleen via link) stel je in bij '
        . '<a href="' . esc_url( admin_url( 'admin.php?page=arrahma-instellingen' ) ) . '">Instellingen</a>, waar ze voor álle groepen '
        . 'bij elkaar staan. Docenten koppel je op het tabblad <em>Docenten</em>.</p>';

    arrahma_klassen_sectie_blokken();
    arrahma_klassen_sectie_groepen();
    arrahma_klassen_sectie_eigen();
    arrahma_klassen_sectie_herstel();
}

/** Sectie "Kinderen — lesblokken". */
function arrahma_klassen_sectie_blokken(): void {
    $blokken = arrahma_kinderen_blokken();

    arrahma_lessen_sectie_kop( 'Kinderen — lesblokken',
        'Een lesblok is een vast moment waarop de kinderen lesdagen hebben. De <strong>lesdag(en)</strong> bepalen '
        . 'wanneer er les is en dus ook wanneer de presentielijst bestaat: schrijf ze voluit, bijvoorbeeld '
        . '<code>Zaterdag &amp; zondag</code>. Meerdere dagen in één blok mag.' );

    foreach ( $blokken as $slot => $blok ) {
        $actief = ! empty( $blok['actief'] );
        $dagen  = arrahma_slot_weekdagen( $slot );

        echo '<div style="' . arrahma_lessen_kaart_stijl( $actief ) . '">'
            . arrahma_klassen_form_open( 'blok_opslaan' )
            . '<input type="hidden" name="slot" value="' . esc_attr( $slot ) . '">'
            . '<h3 style="margin:0 0 .75rem;font-size:1.05rem">' . esc_html( arrahma_roster_label( $slot ) )
            . arrahma_lessen_aantallen( $slot, $actief ) . '</h3>';

        echo '<table class="form-table" style="margin:0"><tbody>'
            . '<tr><th scope="row" style="width:160px"><label>Lesdag(en)</label></th><td>'
            . '<input type="text" name="dag" value="' . esc_attr( (string) ( $blok['dag'] ?? '' ) ) . '" maxlength="60" class="regular-text" required>'
            . '<p class="description">Voluit, bijv. <code>Zaterdag &amp; zondag</code>. Hieruit volgt op welke dagen er les is.'
            . ( $dagen ? '' : ' <strong style="color:#d32f2f">Nu herkent het systeem geen enkele lesdag.</strong>' ) . '</p></td></tr>'
            . '<tr><th scope="row"><label>Tijd</label></th><td>'
            . '<input type="text" name="tijd" value="' . esc_attr( (string) ( $blok['tijd'] ?? '' ) ) . '" maxlength="20" class="regular-text" placeholder="09:00–11:00" required></td></tr>'
            . '<tr><th scope="row"><label>Blokaanduiding</label></th><td>'
            . '<input type="text" name="blok" value="' . esc_attr( (string) ( $blok['blok'] ?? '' ) ) . '" maxlength="20" class="regular-text" placeholder="blok 1">'
            . '<p class="description">Alleen nodig als meerdere blokken dezelfde dagen hebben; komt achter de omschrijving te staan.</p></td></tr>'
            . '</tbody></table>';

        arrahma_lessen_bevestiging();
        echo '<p style="margin:.75rem 0 0"><button class="button button-primary">Opslaan</button></p></form>';
        arrahma_lessen_knoppen( 'blok', $slot, $actief );
        echo '</div>';
    }

    if ( count( $blokken ) >= ARRAHMA_ROOSTER_MAX ) {
        echo '<p><em>Het maximum van ' . (int) ARRAHMA_ROOSTER_MAX . ' lesblokken is bereikt.</em></p>';
        return;
    }

    echo '<div style="' . arrahma_lessen_kaart_stijl() . '"><h3 style="margin:0 0 .75rem;font-size:1.05rem">Nieuw lesblok</h3>'
        . arrahma_klassen_form_open( 'blok_toevoegen' )
        . '<table class="form-table" style="margin:0"><tbody>'
        . '<tr><th scope="row" style="width:160px"><label for="blok-dag">Lesdag(en)</label></th><td>'
        . '<input id="blok-dag" type="text" name="dag" maxlength="60" class="regular-text" placeholder="Zaterdag &amp; zondag" required>'
        . '<p class="description">Voluit schrijven; hieruit volgt op welke dagen er les is.</p></td></tr>'
        . '<tr><th scope="row"><label for="blok-tijd">Tijd</label></th><td>'
        . '<input id="blok-tijd" type="text" name="tijd" maxlength="20" class="regular-text" placeholder="09:00–11:00" required></td></tr>'
        . '<tr><th scope="row"><label for="blok-blok">Blokaanduiding</label></th><td>'
        . '<input id="blok-blok" type="text" name="blok" maxlength="20" class="regular-text" placeholder="blok 1"></td></tr>'
        . '</tbody></table>'
        . '<p style="margin:.75rem 0 0"><button class="button button-primary">Lesblok toevoegen</button></p></form></div>';
}

/** Sectie "Lesgroepen — jongeren & volwassenen". */
function arrahma_klassen_sectie_groepen(): void {
    $groepen     = arrahma_groepen();
    $doelgroepen = array_diff( arrahma_active_categories(), [ 'kinderen' ] );
    $labels      = arrahma_category_labels();

    arrahma_lessen_sectie_kop( 'Lesgroepen — jongeren &amp; volwassenen',
        'Een lesgroep koppelt een doelgroep en een niveau aan één vast lesmoment, zodat de deelnemer op het '
        . 'formulier in één keer niveau én lesmoment kiest. De niveaus zelf staan vast in de plugin; welke je kunt '
        . 'kiezen hangt af van de doelgroep.' );

    foreach ( $groepen as $slot => $groep ) {
        $actief    = ! empty( $groep['actief'] );
        $categorie = (string) ( $groep['categorie'] ?? '' );
        $dagen     = arrahma_slot_weekdagen( $slot );
        $heeft_leerlingen = arrahma_slot_aantal_leerlingen( $slot ) > 0;

        echo '<div style="' . arrahma_lessen_kaart_stijl( $actief ) . '">'
            . arrahma_klassen_form_open( 'groep_opslaan' )
            . '<input type="hidden" name="slot" value="' . esc_attr( $slot ) . '">'
            . '<h3 style="margin:0 0 .75rem;font-size:1.05rem">' . esc_html( arrahma_slot_naam( $slot ) )
            . arrahma_lessen_aantallen( $slot, $actief ) . '</h3>';

        echo '<table class="form-table" style="margin:0"><tbody>'
            . '<tr><th scope="row" style="width:160px"><label>Doelgroep</label></th><td>';
        if ( $heeft_leerlingen ) {
            echo '<strong>' . esc_html( $labels[ $categorie ] ?? $categorie ) . '</strong>'
                . '<input type="hidden" name="categorie" value="' . esc_attr( $categorie ) . '">'
                . '<p class="description">Deze groep heeft al leerlingen, dus de doelgroep staat vast. '
                . 'Maak een nieuwe groep aan en verplaats ze daarheen als het anders moet.</p>';
        } else {
            echo '<select name="categorie">';
            foreach ( $doelgroepen as $cat ) {
                echo '<option value="' . esc_attr( $cat ) . '"' . selected( $categorie, $cat, false ) . '>' . esc_html( $labels[ $cat ] ?? $cat ) . '</option>';
            }
            echo '</select><p class="description">Bepaalt ook welke niveaus kunnen. Wissel je van doelgroep, kies dan ook een passend niveau.</p>';
        }
        echo '</td></tr>';

        echo '<tr><th scope="row"><label>Niveau</label></th><td><select name="niveau">';
        foreach ( arrahma_niveaus_voor_categorie( $categorie ) as $waarde => $label ) {
            echo '<option value="' . esc_attr( $waarde ) . '"' . selected( (string) ( $groep['niveau'] ?? '' ), $waarde, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></td></tr>'
            . '<tr><th scope="row"><label>Lesdag(en)</label></th><td>'
            . '<input type="text" name="dag" value="' . esc_attr( (string) ( $groep['dag'] ?? '' ) ) . '" maxlength="60" class="regular-text" required>'
            . '<p class="description">Voluit, bijv. <code>Zondag</code>.'
            . ( $dagen ? '' : ' <strong style="color:#d32f2f">Nu herkent het systeem geen enkele lesdag.</strong>' ) . '</p></td></tr>'
            . '<tr><th scope="row"><label>Tijd</label></th><td>'
            . '<input type="text" name="tijd" value="' . esc_attr( (string) ( $groep['tijd'] ?? '' ) ) . '" maxlength="20" class="regular-text" placeholder="19:00–20:30" required></td></tr>'
            . '</tbody></table>';

        arrahma_lessen_bevestiging();
        echo '<p style="margin:.75rem 0 0"><button class="button button-primary">Opslaan</button></p></form>';
        arrahma_lessen_knoppen( 'groep', $slot, $actief );
        echo '</div>';
    }

    if ( count( $groepen ) >= ARRAHMA_ROOSTER_MAX ) {
        echo '<p><em>Het maximum van ' . (int) ARRAHMA_ROOSTER_MAX . ' lesgroepen is bereikt.</em></p>';
        return;
    }

    // Het niveauveld hoort bij de gekozen doelgroep, dus de lijsten gaan mee naar de browser.
    $niveaus_json = wp_json_encode( array_map( 'arrahma_niveaus_voor_categorie', array_combine( $doelgroepen, $doelgroepen ) ) );

    echo '<div style="' . arrahma_lessen_kaart_stijl() . '"><h3 style="margin:0 0 .75rem;font-size:1.05rem">Nieuwe lesgroep</h3>'
        . arrahma_klassen_form_open( 'groep_toevoegen' )
        . '<table class="form-table" style="margin:0"><tbody>'
        . '<tr><th scope="row" style="width:160px"><label for="groep-cat">Doelgroep</label></th><td>'
        . '<select id="groep-cat" name="categorie">';
    foreach ( $doelgroepen as $cat ) {
        echo '<option value="' . esc_attr( $cat ) . '">' . esc_html( $labels[ $cat ] ?? $cat ) . '</option>';
    }
    echo '</select></td></tr>'
        . '<tr><th scope="row"><label for="groep-niveau">Niveau</label></th><td>'
        . '<select id="groep-niveau" name="niveau"></select></td></tr>'
        . '<tr><th scope="row"><label for="groep-dag">Lesdag(en)</label></th><td>'
        . '<input id="groep-dag" type="text" name="dag" maxlength="60" class="regular-text" placeholder="Zondag" required>'
        . '<p class="description">Voluit schrijven; hieruit volgt op welke dagen er les is.</p></td></tr>'
        . '<tr><th scope="row"><label for="groep-tijd">Tijd</label></th><td>'
        . '<input id="groep-tijd" type="text" name="tijd" maxlength="20" class="regular-text" placeholder="19:00–20:30" required></td></tr>'
        . '</tbody></table>'
        . '<p style="margin:.75rem 0 0"><button class="button button-primary">Lesgroep toevoegen</button></p></form></div>';

    echo '<script>(function(){'
        . 'var niveaus = ' . $niveaus_json . ';'
        . 'var cat = document.getElementById("groep-cat"), niv = document.getElementById("groep-niveau");'
        . 'if (!cat || !niv) return;'
        . 'function vul(){ var lijst = niveaus[cat.value] || {}; niv.innerHTML = "";'
        . ' Object.keys(lijst).forEach(function(k){ var o = document.createElement("option"); o.value = k; o.textContent = lijst[k]; niv.appendChild(o); }); }'
        . 'cat.addEventListener("change", vul); vul();'
        . '})();</script>';
}

/** Sectie "Rooster terugzetten naar de standaard". */
function arrahma_klassen_sectie_herstel(): void {
    if ( get_option( ARRAHMA_ROOSTER_OPTION, null ) === null ) return;   // nog niets aangepast

    echo '<h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:#2d3a4a;margin:2rem 0 .25rem">Rooster terugzetten</h2>'
        . '<div style="' . arrahma_lessen_kaart_stijl() . '">'
        . '<p style="margin:0 0 .75rem;color:#666">Zet de lesblokken en lesgroepen terug naar de standaard uit de plugin. '
        . 'Zelf toegevoegde blokken en groepen verdwijnen daarmee uit de keuzelijsten; hun leerlingen en aanwezigheid '
        . 'blijven in de database staan. Eigen lessen blijven ongemoeid.</p>'
        . arrahma_klassen_form_open( 'rooster_herstellen' )
        . '<p style="margin:0"><label>Typ <code>HERSTEL</code> om te bevestigen: '
        . '<input type="text" name="bevestig_tekst" class="regular-text" style="max-width:140px" autocomplete="off"></label> '
        . '<button class="button">Terugzetten</button></p></form></div>';
}

function arrahma_klassen_sectie_eigen(): void {
    $lessen = arrahma_eigen_lessen();
    $kaart  = 'background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.25rem;margin-bottom:1rem';

    arrahma_lessen_sectie_kop( 'Eigen lessen',
        'Een <strong>eigen les</strong> is een les die niet in het Arabisch onderwijs past — bijvoorbeeld een '
        . 'Qur\'an muraja\'a-les waar je alleen namen en telefoonnummers bijhoudt. Anders dan bij de blokken en groepen '
        . 'hierboven kies je per les welke gegevens je bijhoudt, en staat de capaciteit, de prijs en de zichtbaarheid '
        . 'bij de les zelf in plaats van bij Instellingen.' );

    foreach ( $lessen as $slot => $les ) {
        $aantal  = arrahma_slot_aantal_leerlingen( $slot );
        $aanwez  = arrahma_slot_aantal_aanwezigheid( $slot );
        $dagen   = arrahma_slot_weekdagen( $slot );
        $actief  = ! empty( $les['actief'] );

        echo '<div style="' . $kaart . ( $actief ? '' : ';opacity:.65' ) . '">'
            . arrahma_klassen_form_open( 'les_opslaan' )
            . '<input type="hidden" name="les" value="' . esc_attr( $slot ) . '">'
            . '<h2 style="margin:0 0 .75rem;font-size:1.05rem">' . esc_html( $les['naam'] )
            . ( $actief ? '' : ' <span style="color:#a06800;font-weight:400">· gearchiveerd</span>' )
            . ' <span style="color:#888;font-weight:400">· ' . (int) $aantal . ' ' . ( $aantal === 1 ? 'deelnemer' : 'deelnemers' )
            . ' · ' . (int) $aanwez . ' aanwezigheidsregels</span></h2>';

        echo '<table class="form-table" style="margin:0"><tbody>'
            . '<tr><th scope="row" style="width:160px"><label>Naam</label></th><td>'
            . '<input type="text" name="naam" value="' . esc_attr( $les['naam'] ) . '" maxlength="' . (int) ARRAHMA_EIGEN_NAAM_MAX . '" class="regular-text" required></td></tr>'
            . '<tr><th scope="row"><label>Lesdag(en)</label></th><td>'
            . '<input type="text" name="dag" value="' . esc_attr( $les['dag'] ?? '' ) . '" maxlength="60" class="regular-text" required>'
            . '<p class="description">Schrijf de dag voluit, bijv. <code>Zaterdag</code> of <code>Maandag &amp; woensdag</code>. '
            . 'Hieruit volgt op welke dagen er les is.' . ( $dagen ? '' : ' <strong style="color:#d32f2f">Nu herkent het systeem geen enkele lesdag.</strong>' ) . '</p></td></tr>'
            . '<tr><th scope="row"><label>Tijd</label></th><td>'
            . '<input type="text" name="tijd" value="' . esc_attr( $les['tijd'] ?? '' ) . '" maxlength="20" class="regular-text" placeholder="09:00–11:00"></td></tr>'
            . '<tr><th scope="row"><label>Max. deelnemers</label></th><td>'
            . '<input type="number" name="cap" value="' . (int) arrahma_cap_for( $slot ) . '" min="' . (int) ARRAHMA_CAP_MIN . '" max="' . (int) ARRAHMA_CAP_MAX . '" step="1"></td></tr>'
            . '<tr><th scope="row"><label>Op het inschrijfformulier</label></th><td><select name="zichtbaar">'
            . arrahma_eigen_zichtbaar_opties( (string) ( $les['zichtbaar'] ?? 'nee' ) )
            . '</select><p class="description">Met <em>alleen via een link</em> verschijnt de les alleen voor wie de toegangslink heeft. '
            . 'De link staat onder <a href="' . esc_url( admin_url( 'admin.php?page=arrahma-instellingen#toegangslinks' ) ) . '">Instellingen → Toegangslinks</a>.</p></td></tr>'
            . '<tr><th scope="row"><label>Kosten per maand</label></th><td>&euro; '
            . '<input type="text" name="prijs" value="' . esc_attr( arrahma_eigen_prijs( $slot ) > 0 ? rtrim( rtrim( number_format( arrahma_eigen_prijs( $slot ), 2, ',', '' ), '0' ), ',' ) : '' ) . '" size="8" placeholder="leeg = gratis">'
            . '<p class="description">Laat leeg voor een gratis les: dan vervallen de betaalstap, het rekeningnummer en het incasso-akkoord.</p></td></tr>'
            . '<tr><th scope="row"><label>Reglement (link)</label></th><td>'
            . '<input type="url" name="reglement" value="' . esc_attr( (string) ( $les['reglement'] ?? '' ) ) . '" class="regular-text" placeholder="leeg = het algemene reglement"></td></tr>'
            . '<tr><th scope="row">Gegevens die je bijhoudt</th><td>';

        echo '<p class="description" style="margin:0 0 .5rem">Voor- en achternaam worden altijd gevraagd.</p>';
        foreach ( arrahma_eigen_veld_groepen() as $groep => $info ) {
            $aan = in_array( $groep, (array) $les['velden'], true );
            echo '<label style="display:inline-block;margin-right:1.25rem"><input type="checkbox" name="velden[]" value="' . esc_attr( $groep ) . '"'
                . checked( $aan, true, false ) . '> ' . esc_html( $info['label'] ) . '</label>';
        }
        echo '<p class="description">Uitvinken verbergt een veld; al ingevulde gegevens blijven bewaard.</p>';
        echo '</td></tr></tbody></table>';

        echo '<p style="margin:.75rem 0 0"><label style="color:#666;font-size:.9rem">'
            . '<input type="checkbox" name="bevestig" value="1"> Ja, ik weet het zeker (nodig als er gegevens of aanwezigheid in het geding zijn)</label></p>';
        echo '<p style="margin:.75rem 0 0"><button class="button button-primary">Opslaan</button></p></form>';

        echo '<p style="margin:.75rem 0 0;display:flex;gap:.5rem;flex-wrap:wrap">';
        echo arrahma_klassen_form_open( $actief ? 'les_archiveren' : 'les_heractiveren', ' style="display:inline"' )
            . '<input type="hidden" name="les" value="' . esc_attr( $slot ) . '">'
            . '<button class="button">' . ( $actief ? 'Archiveren' : 'Weer in gebruik nemen' ) . '</button></form>';
        echo arrahma_klassen_form_open( 'les_verwijderen', ' style="display:inline" onsubmit="return confirm(\'Deze les verwijderen? Dit kan alleen als er geen deelnemers en geen aanwezigheid meer zijn.\')"' )
            . '<input type="hidden" name="les" value="' . esc_attr( $slot ) . '">'
            . '<button class="button" style="color:#d32f2f;border-color:#d32f2f">Verwijderen</button></form>';
        echo '</p>';

        if ( $aantal > 0 ) {
            echo '<p class="description" style="margin:.5rem 0 0">Er zitten nog deelnemers in deze les; verwijderen kan pas als ze eruit zijn. '
                . 'Archiveren kan wel: de les blijft dan bestaan, maar verdwijnt uit de keuzelijsten.</p>';
        }
        echo '</div>';
    }

    if ( count( $lessen ) >= ARRAHMA_EIGEN_MAX ) {
        echo '<p><em>Het maximum van ' . (int) ARRAHMA_EIGEN_MAX . ' eigen lessen is bereikt.</em></p>';
        return;
    }

    echo '<div style="' . $kaart . '"><h2 style="margin:0 0 .75rem;font-size:1.05rem">Nieuwe les</h2>'
        . arrahma_klassen_form_open( 'les_toevoegen' )
        . '<table class="form-table" style="margin:0"><tbody>'
        . '<tr><th scope="row" style="width:160px"><label for="eigen-naam">Naam</label></th><td>'
        . '<input id="eigen-naam" type="text" name="naam" maxlength="' . (int) ARRAHMA_EIGEN_NAAM_MAX . '" class="regular-text" placeholder="Bijv. Qur\'an muraja\'a" required></td></tr>'
        . '<tr><th scope="row"><label for="eigen-dag">Lesdag(en)</label></th><td>'
        . '<input id="eigen-dag" type="text" name="dag" maxlength="60" class="regular-text" placeholder="Zaterdag" required></td></tr>'
        . '<tr><th scope="row"><label for="eigen-tijd">Tijd</label></th><td>'
        . '<input id="eigen-tijd" type="text" name="tijd" maxlength="20" class="regular-text" placeholder="09:00–11:00"></td></tr>'
        . '<tr><th scope="row"><label for="eigen-cap">Max. deelnemers</label></th><td>'
        . '<input id="eigen-cap" type="number" name="cap" value="' . (int) ARRAHMA_GROEP_CAP . '" min="' . (int) ARRAHMA_CAP_MIN . '" max="' . (int) ARRAHMA_CAP_MAX . '" step="1"></td></tr>'
        . '<tr><th scope="row"><label for="eigen-zicht">Op het inschrijfformulier</label></th><td>'
        . '<select id="eigen-zicht" name="zichtbaar">' . arrahma_eigen_zichtbaar_opties( 'nee' ) . '</select></td></tr>'
        . '<tr><th scope="row"><label for="eigen-prijs">Kosten per maand</label></th><td>&euro; '
        . '<input id="eigen-prijs" type="text" name="prijs" size="8" placeholder="leeg = gratis"></td></tr>'
        . '<tr><th scope="row">Gegevens die je bijhoudt</th><td>';
    foreach ( arrahma_eigen_veld_groepen() as $groep => $info ) {
        echo '<label style="display:inline-block;margin-right:1.25rem"><input type="checkbox" name="velden[]" value="' . esc_attr( $groep ) . '"'
            . checked( $groep === 'telefoon', true, false ) . '> ' . esc_html( $info['label'] ) . '</label>';
    }
    echo '</td></tr></tbody></table>'
        . '<p style="margin:.75rem 0 0"><button class="button button-primary">Les toevoegen</button></p></form></div>';
}

function arrahma_klassen_tab_rooster(): void {
    $slots = arrahma_roster_labels();
    $kaart = 'background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.25rem;margin-bottom:1rem';

    echo '<p style="color:#666;max-width:760px">Lesdagen volgen vanzelf uit de dag van elke groep, het hele jaar door. Hier haal je vakanties eruit, '
        . 'laat je een losse les vervallen of voeg je een extra les toe.</p>';

    // ── Vakanties
    echo '<div style="' . $kaart . '"><h2 style="margin-top:0;font-size:1.05rem">Vakanties</h2>'
        . '<p style="color:#666;margin-top:0">Een vakantie geldt voor alle groepen, of alleen voor de blokken die je aanvinkt — bijvoorbeeld alleen de kinderen, of alleen de weekendblokken.</p>';
    $vakanties = arrahma_vakanties();
    if ( $vakanties ) {
        echo '<table class="widefat striped"><tbody>';
        foreach ( $vakanties as $i => $v ) {
            echo '<tr><td><strong>' . esc_html( $v['naam'] ) . '</strong></td><td style="white-space:nowrap">' . esc_html( arrahma_format_date( $v['van'] ) . ' t/m ' . arrahma_format_date( $v['tot'] ) ) . '</td>'
                . '<td style="color:#555">' . esc_html( arrahma_vakantie_bereik( $v ) ) . '</td><td style="text-align:right">'
                . arrahma_klassen_form_open( 'vakantie_verwijderen' ) . '<input type="hidden" name="index" value="' . (int) $i . '"><button class="button-link" style="color:#d32f2f">Verwijderen</button></form></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo arrahma_klassen_form_open( 'vakantie_toevoegen', ' id="arrahma-vakantie-form" style="margin-top:1rem;display:grid;gap:.75rem"' )
        . '<div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:end">'
        . '<label>Naam<br><input type="text" name="naam" placeholder="Herfstvakantie" required></label>'
        . '<label>Van<br><input type="date" name="van" required></label>'
        . '<label>Tot en met<br><input type="date" name="tot" required></label></div>'
        . '<fieldset style="border:1px solid #e0e0e0;border-radius:8px;padding:.75rem 1rem"><legend style="padding:0 .35rem;font-weight:600">Voor wie?</legend>'
        . '<label style="margin-right:1.25rem"><input type="radio" name="bereik" value="alle" checked> Alle groepen</label>'
        . '<label><input type="radio" name="bereik" value="gekozen"> Alleen gekozen groepen</label>'
        . '<div id="arrahma-vakantie-slots" hidden><div style="margin-top:.75rem;display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:.75rem 1.5rem">';
    $per_doelgroep = [];
    foreach ( array_keys( $slots ) as $slot ) $per_doelgroep[ arrahma_slot_doelgroep( $slot ) ][] = $slot;
    foreach ( $per_doelgroep as $doelgroep => $groep_slots ) {
        echo '<div><label style="display:block;font-weight:600;margin-bottom:.25rem"><input type="checkbox" class="arrahma-vak-alles"> ' . esc_html( $doelgroep ) . ' — alles</label>';
        foreach ( $groep_slots as $slot ) {
            echo '<label style="display:block;margin-left:1.4rem"><input type="checkbox" name="vakantie_slots[]" value="' . esc_attr( $slot ) . '"> ' . esc_html( arrahma_roster_label( $slot ) ) . '</label>';
        }
        echo '</div>';
    }
    echo '</div></div></fieldset><p style="margin:0"><button class="button">Vakantie toevoegen</button></p></form></div>';
    ?>
    <script>
    (function () {
      var form = document.getElementById('arrahma-vakantie-form');
      if (!form) return;
      var lijst = document.getElementById('arrahma-vakantie-slots');
      form.querySelectorAll('input[name="bereik"]').forEach(function (r) {
        r.addEventListener('change', function () { lijst.hidden = form.querySelector('input[name="bereik"]:checked').value !== 'gekozen'; });
      });
      // "Doelgroep — alles" vinkt alle blokken van die doelgroep aan of uit, en volgt ze terug.
      lijst.querySelectorAll('.arrahma-vak-alles').forEach(function (alles) {
        var blok = alles.closest('div'), items = blok.querySelectorAll('input[name="vakantie_slots[]"]');
        alles.addEventListener('change', function () { items.forEach(function (i) { i.checked = alles.checked; }); });
        items.forEach(function (i) { i.addEventListener('change', function () {
          var aan = Array.prototype.filter.call(items, function (x) { return x.checked; }).length;
          alles.checked = aan === items.length; alles.indeterminate = aan > 0 && aan < items.length;
        }); });
      });
    })();
    </script>
    <?php

    // ── Uitzonderingen per groep
    echo '<div style="' . $kaart . '"><h2 style="margin-top:0;font-size:1.05rem">Losse les laten vervallen of extra les</h2>';
    $lijst = arrahma_les_uitzonderingen();
    if ( $lijst ) {
        echo '<table class="widefat striped"><tbody>';
        foreach ( $lijst as $i => $u ) {
            echo '<tr><td>' . esc_html( arrahma_datum_lang( $u['datum'] ) ) . '</td><td>' . esc_html( arrahma_slot_naam( $u['slot'] ) ) . '</td><td>'
                . ( $u['soort'] === 'extra' ? 'Extra les' : 'Vervalt' ) . '</td><td style="text-align:right">'
                . arrahma_klassen_form_open( 'uitzondering_verwijderen' ) . '<input type="hidden" name="index" value="' . (int) $i . '"><button class="button-link" style="color:#d32f2f">Verwijderen</button></form></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo arrahma_klassen_form_open( 'uitzondering_toevoegen', ' style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:end;margin-top:.75rem"' )
        . '<label>Groep<br><select name="slot" required><option value="">— kies —</option>';
    foreach ( array_keys( $slots ) as $slot ) {
        echo '<option value="' . esc_attr( $slot ) . '">' . esc_html( arrahma_slot_naam( $slot ) ) . '</option>';
    }
    echo '</select></label><label>Datum<br><input type="date" name="datum" required></label>'
        . '<label>Soort<br><select name="soort"><option value="vervalt">Les vervalt</option><option value="extra">Extra les</option></select></label>'
        . '<button class="button">Toevoegen</button></form></div>';

    // ── Controle: eerstvolgende lessen per groep
    echo '<div style="' . $kaart . '"><h2 style="margin-top:0;font-size:1.05rem">Eerstvolgende lessen</h2><table class="widefat striped"><tbody>';
    foreach ( array_keys( $slots ) as $slot ) {
        $data  = [];
        $datum = arrahma_verschuif_datum( arrahma_vandaag(), -1 );
        for ( $i = 0; $i < 3; $i++ ) {
            $datum = arrahma_zoek_les( $slot, $datum, 1 );
            if ( ! $datum ) break;
            $data[] = arrahma_datum_kort( $datum );
        }
        echo '<tr><td>' . esc_html( arrahma_slot_naam( $slot ) ) . '</td><td>' . esc_html( $data ? implode( ', ', $data ) : 'geen les gevonden' ) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}

// ── Beheer: aanwezigheidsoverzicht en export ─────────────────

/** Periode uit de URL, standaard de afgelopen ARRAHMA_SIGNAAL_WEKEN weken. */
function arrahma_periode_uit_request(): array {
    $tot = sanitize_text_field( wp_unslash( $_GET['tot'] ?? '' ) );
    $van = sanitize_text_field( wp_unslash( $_GET['van'] ?? '' ) );
    if ( ! arrahma_geldige_datum( $tot ) ) $tot = arrahma_vandaag();
    if ( ! arrahma_geldige_datum( $van ) ) $van = arrahma_verschuif_datum( $tot, -7 * ARRAHMA_SIGNAAL_WEKEN );
    if ( $van > $tot ) [ $van, $tot ] = [ $tot, $van ];
    return [ $van, $tot ];
}

add_action( 'admin_init', function () {
    if ( ( $_GET['page'] ?? '' ) !== 'arrahma-aanwezigheid' || ! current_user_can( 'manage_options' ) ) return;
    if ( ! isset( $_GET['export'], $_GET['_wpnonce'] ) ) return;
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'arrahma_export_aanwezigheid' ) ) return;

    $soort = sanitize_key( $_GET['export'] );
    if ( $soort === 'aanwezigheid' ) {
        $alles = ! empty( $_GET['alles'] );
        [ $van, $tot ] = arrahma_periode_uit_request();
        arrahma_export_aanwezigheid_csv( $alles ? '' : $van, $alles ? '' : $tot );
        exit;
    }
    if ( $soort === 'notities' ) {
        arrahma_export_notities_csv();
        exit;
    }
} );

function arrahma_csv_start( string $naam ) {
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . $naam . '-' . date( 'Y-m-d' ) . '.csv"' );
    header( 'Pragma: no-cache' );
    $out = fopen( 'php://output', 'w' );
    fprintf( $out, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) ); // UTF-8 BOM voor Excel
    return $out;
}

function arrahma_export_aanwezigheid_csv( string $van, string $tot, array $slots = [] ): void {
    global $wpdb;
    $a     = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $i     = $wpdb->prefix . ARRAHMA_TABLE;
    $delen = [];
    if ( $van !== '' ) {
        $delen[] = $wpdb->prepare( 'a.lesdatum BETWEEN %s AND %s', $van, $tot );
    } else {
        // "Export alles" had geen bovengrens. Sinds je vooruit kunt afmelden zouden die rijen in de
        // CSV staan alsof de les al geweest is; de export uit het portaal stopt al bij vandaag.
        $delen[] = $wpdb->prepare( 'a.lesdatum <= %s', arrahma_vandaag() );
    }
    if ( $slots ) {
        $in      = implode( ',', array_fill( 0, count( $slots ), '%s' ) );
        $delen[] = $wpdb->prepare( "a.rooster IN ({$in})", $slots );
    }
    $where = $delen ? 'WHERE ' . implode( ' AND ', $delen ) : '';
    $rows  = $wpdb->get_results(
        "SELECT a.*, i.voornaam, i.achternaam,
                COALESCE(dl.inschrijving_voor, i.inschrijving_voor) AS inschrijving_voor,
                dl.klas, dl.rooster AS rooster_nu
         FROM {$a} a
         LEFT JOIN {$i} i ON i.id = a.inschrijving_id
         LEFT JOIN {$wpdb->prefix}" . ARRAHMA_DEELNAME_TABLE . " dl ON dl.inschrijving_id = a.inschrijving_id AND dl.rooster = a.rooster
         {$where}
         ORDER BY a.lesdatum, a.rooster, i.voornaam, i.achternaam"
    );
    $labels = arrahma_aanwezig_statussen();
    $cats   = arrahma_category_labels();

    $out = arrahma_csv_start( 'aanwezigheid' );
    fputcsv( $out, [ 'Lesdatum', 'Groep', 'Klas (nu)', 'Voornaam', 'Achternaam', 'Doelgroep', 'Status', 'Ingevuld door', 'Gewijzigd op' ], ';' );
    foreach ( $rows as $r ) {
        $klas = $r->rooster_nu === $r->rooster ? ( arrahma_klassen_van_slot( (string) $r->rooster )[ (string) $r->klas ] ?? '' ) : '';
        fputcsv( $out, [
            $r->lesdatum,
            arrahma_roster_label( $r->rooster ),
            $klas,
            $r->voornaam ?? '(verwijderd)',
            $r->achternaam ?? '',
            $cats[ $r->inschrijving_voor ?? '' ] ?? '',
            $labels[ $r->status ] ?? $r->status,
            arrahma_gebruiker_naam( (int) $r->door ),
            $r->gewijzigd_op,
        ], ';' );
    }
    fclose( $out );
}

function arrahma_export_notities_csv( array $slots = [] ): void {
    global $wpdb;
    $n     = $wpdb->prefix . ARRAHMA_NOTITIE_TABLE;
    $i     = $wpdb->prefix . ARRAHMA_TABLE;
    $where = '';
    if ( $slots ) {
        $in    = implode( ',', array_fill( 0, count( $slots ), '%s' ) );
        $where = $wpdb->prepare( "WHERE i.id IN (SELECT inschrijving_id FROM {$wpdb->prefix}" . ARRAHMA_DEELNAME_TABLE . " WHERE rooster IN ({$in}))", $slots );
    }
    $rows = $wpdb->get_results(
        "SELECT n.*, i.voornaam, i.achternaam FROM {$n} n LEFT JOIN {$i} i ON i.id = n.inschrijving_id
         {$where} ORDER BY n.aangemaakt_op"
    );

    $out = arrahma_csv_start( 'notities' );
    fputcsv( $out, [ 'Datum', 'Voornaam', 'Achternaam', 'Groep', 'Auteur', 'Notitie', 'Aangepast op' ], ';' );
    foreach ( $rows as $r ) {
        fputcsv( $out, [
            $r->aangemaakt_op,
            $r->voornaam ?? '(verwijderd)',
            $r->achternaam ?? '',
            // Notities horen bij de leerling, niet bij één les: alle lessen in de kolom.
            implode( '; ', array_map( 'arrahma_roster_label', arrahma_roosters_van( (int) $r->inschrijving_id ) ) ),
            arrahma_gebruiker_naam( (int) $r->auteur ),
            $r->tekst,
            $r->gewijzigd_op ?? '',
        ], ';' );
    }
    fclose( $out );
}

/** Leerlingen met vaak "afwezig" (zonder bericht) in de afgelopen weken. */
function arrahma_signaallijst(): array {
    global $wpdb;
    $a = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $i = $wpdb->prefix . ARRAHMA_TABLE;
    return $wpdb->get_results( $wpdb->prepare(
        "SELECT i.*, s.rooster, s.aantal, s.laatste
         FROM ( SELECT inschrijving_id, rooster, COUNT(*) AS aantal, MAX(lesdatum) AS laatste
                FROM {$a} WHERE status = 'afwezig' AND lesdatum >= %s AND lesdatum <= %s
                GROUP BY inschrijving_id, rooster HAVING COUNT(*) >= %d ) s
         JOIN {$i} i ON i.id = s.inschrijving_id
         JOIN {$wpdb->prefix}" . ARRAHMA_DEELNAME_TABLE . " dl ON dl.inschrijving_id = s.inschrijving_id AND dl.rooster = s.rooster
         WHERE " . arrahma_actief_sql( 'dl.status' ) . "
         ORDER BY s.aantal DESC, s.laatste DESC",
        arrahma_verschuif_datum( arrahma_vandaag(), -7 * ARRAHMA_SIGNAAL_WEKEN ),
        arrahma_vandaag(),
        ARRAHMA_SIGNAAL_DREMPEL
    ) );
}

function arrahma_aanwezigheid_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $kaart = 'background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:1rem 1.25rem;margin-bottom:1rem';
    [ $van, $tot ] = arrahma_periode_uit_request();
    $export = function ( array $args ) {
        return wp_nonce_url( add_query_arg( $args, admin_url( 'admin.php?page=arrahma-aanwezigheid' ) ), 'arrahma_export_aanwezigheid' );
    };
    ?>
    <div class="wrap" style="max-width:1200px">
      <h1>Aanwezigheid</h1>
      <p><a class="button" href="<?= esc_url( arrahma_docenten_url() ) ?>" target="_blank">Docentenpagina openen</a>
         <a class="button" href="<?= esc_url( $export( [ 'export' => 'aanwezigheid', 'van' => $van, 'tot' => $tot ] ) ) ?>">Export aanwezigheid (deze periode)</a>
         <a class="button" href="<?= esc_url( $export( [ 'export' => 'aanwezigheid', 'alles' => 1 ] ) ) ?>">Export aanwezigheid (alles)</a>
         <a class="button" href="<?= esc_url( $export( [ 'export' => 'notities' ] ) ) ?>">Export notities</a></p>

      <div style="<?= $kaart ?>">
        <h2 style="margin-top:0;font-size:1.05rem">Signaallijst — <?= (int) ARRAHMA_SIGNAAL_DREMPEL ?>× of vaker afwezig zonder bericht in de afgelopen <?= (int) ARRAHMA_SIGNAAL_WEKEN ?> weken</h2>
        <?php arrahma_render_signaallijst(); ?>
      </div>

      <div style="<?= $kaart ?>">
        <h2 style="margin-top:0;font-size:1.05rem">Per groep</h2>
        <?php arrahma_render_aanwezigheid_matrix( $van, $tot ); ?>
      </div>
    </div>
    <?php
}

function arrahma_render_signaallijst(): void {
    $lijst = arrahma_signaallijst();
    if ( ! $lijst ) {
        echo '<p style="color:#888">Niemand op de lijst.</p>';
        return;
    }
    echo '<table class="widefat striped"><thead><tr><th>Leerling</th><th>Groep</th><th>Afwezig</th><th>Laatst</th><th>Bellen</th></tr></thead><tbody>';
    foreach ( $lijst as $r ) {
        $detail = add_query_arg( 'leerling', (int) $r->id, arrahma_docenten_url() );
        $bellen = $r->telefoon;
        if ( ! empty( $r->cp_anders ) && $r->cp_telefoon ) {
            $bellen = trim( $r->cp_voornaam . ' ' . $r->cp_achternaam ) . ': ' . $r->cp_telefoon . ( $r->telefoon ? ' · ' . $r->telefoon : '' );
        }
        echo '<tr><td><a href="' . esc_url( $detail ) . '" target="_blank">' . esc_html( trim( $r->voornaam . ' ' . $r->achternaam ) ) . '</a></td>'
            . '<td>' . esc_html( arrahma_slot_naam( (string) $r->rooster ) ) . '</td>'
            . '<td><strong>' . (int) $r->aantal . '×</strong></td>'
            . '<td>' . esc_html( arrahma_format_date( $r->laatste ) ) . '</td>'
            . '<td>' . esc_html( $bellen ) . '</td></tr>';
    }
    echo '</tbody></table>';
}

function arrahma_render_aanwezigheid_matrix( string $van, string $tot ): void {
    global $wpdb;
    $eenheden = arrahma_alle_eenheden();
    $sleutel  = sanitize_key( $_GET['eenheid'] ?? '' );
    ?>
    <form method="get" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:end;margin-bottom:1rem">
      <input type="hidden" name="page" value="arrahma-aanwezigheid">
      <label>Groep<br><select name="eenheid"><option value="">— kies —</option>
        <?php foreach ( $eenheden as $k => $e ) : ?>
          <option value="<?= esc_attr( $k ) ?>" <?= selected( $sleutel, $k, false ) ?>><?= esc_html( $e['label'] ) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label>Van<br><input type="date" name="van" value="<?= esc_attr( $van ) ?>"></label>
      <label>Tot en met<br><input type="date" name="tot" value="<?= esc_attr( $tot ) ?>"></label>
      <button class="button button-primary">Toon</button>
    </form>
    <?php
    $eenheid = $eenheden[ $sleutel ] ?? null;
    if ( ! $eenheid ) return;

    if ( arrahma_verschuif_datum( $van, ARRAHMA_MAX_PERIODE_DAGEN ) < $tot ) {
        $van = arrahma_verschuif_datum( $tot, -ARRAHMA_MAX_PERIODE_DAGEN );
        echo '<p style="color:#888">Periode ingekort tot ' . (int) ARRAHMA_MAX_PERIODE_DAGEN . ' dagen, vanaf ' . esc_html( arrahma_format_date( $van ) ) . '. Gebruik de export voor langere periodes.</p>';
    }

    $slot    = $eenheid['slot'];
    $data    = arrahma_lesdata_in_periode( $slot, $van, $tot );
    $secties = arrahma_eenheid_secties( $eenheid );
    $table   = $wpdb->prefix . ARRAHMA_AANWEZIG_TABLE;
    $rows    = $wpdb->get_results( $wpdb->prepare(
        "SELECT inschrijving_id, lesdatum, status FROM {$table} WHERE rooster = %s AND lesdatum BETWEEN %s AND %s",
        $slot, $van, $tot
    ) );
    $raster = [];
    foreach ( $rows as $r ) $raster[ (int) $r->inschrijving_id ][ $r->lesdatum ] = $r->status;

    $letters = arrahma_aanwezig_letters();
    $kleuren = arrahma_aanwezig_kleuren();
    $labels  = arrahma_aanwezig_statussen();

    if ( ! $data ) {
        echo '<p style="color:#888">Geen lessen in deze periode.</p>';
        return;
    }

    echo '<p style="color:#666">';
    foreach ( $letters as $status => $letter ) {
        echo '<strong style="color:' . esc_attr( $kleuren[ $status ] ) . '">' . esc_html( $letter ) . '</strong> ' . esc_html( $labels[ $status ] ) . ' &nbsp; ';
    }
    echo '· niet ingevuld</p><div style="overflow-x:auto"><table class="widefat striped" style="width:auto;white-space:nowrap"><thead><tr><th>Leerling</th>';
    foreach ( $data as $d ) {
        echo '<th style="text-align:center;font-size:.75rem">' . esc_html( arrahma_datum_kort( $d ) ) . '</th>';
    }
    foreach ( $letters as $status => $letter ) {
        echo '<th style="text-align:center;color:' . esc_attr( $kleuren[ $status ] ) . '">' . esc_html( $letter ) . '</th>';
    }
    echo '</tr></thead><tbody>';

    foreach ( $secties as $sectie ) {
        if ( $sectie['titel'] !== '' ) {
            echo '<tr><td colspan="' . ( count( $data ) + 5 ) . '" style="font-weight:600;background:#f4f6f8">' . esc_html( $sectie['titel'] ) . '</td></tr>';
        }
        foreach ( $sectie['rijen'] as $rij ) {
            $telling = array_fill_keys( array_keys( $letters ), 0 );
            echo '<tr><td>' . esc_html( trim( $rij->voornaam . ' ' . $rij->achternaam ) ) . '</td>';
            foreach ( $data as $d ) {
                $status = $raster[ (int) $rij->id ][ $d ] ?? '';
                if ( isset( $telling[ $status ] ) ) $telling[ $status ]++;
                echo $status !== ''
                    ? '<td style="text-align:center;font-weight:700;color:' . esc_attr( $kleuren[ $status ] ?? '#888' ) . '" title="' . esc_attr( $labels[ $status ] ?? $status ) . '">' . esc_html( $letters[ $status ] ?? '?' ) . '</td>'
                    : '<td style="text-align:center;color:#ccc">·</td>';
            }
            foreach ( $telling as $aantal ) echo '<td style="text-align:center">' . (int) $aantal . '</td>';
            echo '</tr>';
        }
    }
    echo '</tbody></table></div>';
}
