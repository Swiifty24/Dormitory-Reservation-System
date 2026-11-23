<?php
$title = "Emvy Dorm — Rooms";

/* Seed rooms from schema.sql. These are used ONLY when the DB cannot be reached. */
$fallbackRows = [
    ['room_no' => '101', 'capacity' => 2, 'status' => 'available'],
    ['room_no' => '102', 'capacity' => 2, 'status' => 'available'],
    ['room_no' => '201', 'capacity' => 4, 'status' => 'available'],
];

/*
 * Data flow: try db.php -> SELECT the rooms -> use that result.
 * A successful query wins even if it returns zero rooms.
 * Only a connection/query error falls back to the seed list above.
 * Never show the raw database error to a visitor.
 */
$roomRows = $fallbackRows;
if (is_file(__DIR__ . '/db.php')) {
    try {
        require __DIR__ . '/db.php';
        if (isset($pdo)) {
            $stmt = $pdo->query("SELECT room_no, capacity, status FROM rooms ORDER BY room_no");
            $roomRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable $e) {
        $roomRows = $fallbackRows;
    }
}

/* Normalise the data and add the known room type/tagline facts. */
$rooms = [];
foreach ($roomRows as $row) {
    $capacity = (int) $row['capacity'];
    $status   = in_array($row['status'], ['available', 'full', 'maintenance'], true)
        ? $row['status'] : 'available';
    $isQuad   = $capacity >= 4;

    $rooms[] = [
        'no'          => (string) $row['room_no'],
        'capacity'    => $capacity,
        'status'      => $status,
        'typeValue'   => $isQuad ? 'quad' : 'double',
        'typeKey'     => $isQuad ? 'rooms.quad' : 'rooms.double',
        'typeLabel'   => $isQuad ? 'Quad Room' : 'Double Room',
        'taglineKey'  => $isQuad ? 'rooms.taglineQuad' : 'rooms.taglineDouble',
        'taglineLabel' => $isQuad ? 'Room for four.' : 'Room for two.',
    ];
}
usort($rooms, fn($a, $b) => strnatcmp($a['no'], $b['no']));

$statusCounts = ['available' => 0, 'full' => 0, 'maintenance' => 0];
foreach ($rooms as $room) {
    $statusCounts[$room['status']]++;
}

/* Stock photos used for the browsing cards. */
$roomImages = ['Images/bg3-web.jpg', 'Images/bg4-web.jpg', 'Images/bg5-web.jpg'];

/* Hand-drawn inline SVG icons. No icon library or icon font is used. */
function room_icon(string $name): string
{
    $attrs = 'class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
           . 'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
    $icons = [
        'search'  => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/>',
        'sliders' => '<path d="M4 7h16M4 12h16M4 17h16"/><circle cx="9" cy="7" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="7" cy="17" r="2"/>',
        'users'   => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 5.8a3 3 0 0 1 0 4.4"/><path d="M17.5 14.7c2.1.8 3.5 2.8 3.5 5.3"/>',
        'bed'     => '<path d="M3 19V6"/><path d="M3 13h18v6"/><path d="M3 19h18"/><path d="M7 13V9h5v4"/>',
        'bath'    => '<path d="M4 12h16v2a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5z"/><path d="M6 12V6a2 2 0 0 1 4 0"/><path d="m8 19-1 2M16 19l1 2"/>',
        'snow'    => '<path d="M12 2v20M4.5 6.5l15 11M19.5 6.5l-15 11"/><path d="M9 4.5 12 6l3-1.5M9 19.5 12 18l3 1.5M4.7 9.3 7.5 11l-.5 3.2M19.3 9.3 16.5 11l.5 3.2"/>',
        'door'    => '<path d="M5 21V4h11v17"/><path d="M5 21h14"/><circle cx="13" cy="12" r=".8"/>',
        'check'   => '<path d="M20 6 9 17l-5-5"/>',
        'spark'   => '<path d="m12 3 1.7 4.3L18 9l-4.3 1.7L12 15l-1.7-4.3L6 9l4.3-1.7z"/><path d="m5 16 .8 2.2L8 19l-2.2.8L5 22l-.8-2.2L2 19l2.2-.8z"/>',
        'home'    => '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M9 20v-6h6v6"/>',
        'arrow'   => '<path d="M4 12h15M13 6l6 6-6 6"/>',
    ];
    return '<svg ' . $attrs . '>' . ($icons[$name] ?? '') . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        /* Pin footer to the very bottom even on short pages */
        body { display: flex; flex-direction: column; min-height: 100vh; }
        main { flex: 1; }
    </style>
</head>
<body>

    <!--  NAVBAR  -->
    <nav class="navbar">
        <a href="index.php" class="nav-brand">
            <span class="brand-accent">EMVY</span>
        </a>
        <ul class="nav-links">
            <li><a href="index.php"   class="nav-link" data-i18n="nav.home">Home</a></li>
            <li><a href="rooms.php"   class="nav-link active" data-i18n="nav.rooms">Rooms</a></li>
            <li><a href="reserve.php" class="nav-link" data-i18n="nav.reserve">Reserve</a></li>
            <li><a href="contact.php" class="nav-link" data-i18n="nav.contact">Contact</a></li>
        </ul>

        <!-- Language Changer -->
        <div class="lang-switcher" id="langSwitcher">
            <button class="lang-btn" id="langBtn" aria-haspopup="true" aria-expanded="false">
                <svg class="lang-globe" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>
                </svg>
                <span class="lang-label" id="langLabel">EN</span>
                <svg class="lang-caret" viewBox="0 0 10 6" width="10" height="6" aria-hidden="true">
                    <path d="M0 0l5 6 5-6z" fill="currentColor"/>
                </svg>
            </button>
            <ul class="lang-dropdown" id="langDropdown" role="menu">
                <li role="menuitem"><button class="lang-option active" data-lang="en">🇺🇸 English</button></li>
                <li role="menuitem"><button class="lang-option" data-lang="tl">🇵🇭 Tagalog</button></li>
                <li role="menuitem"><button class="lang-option" data-lang="cbk">🇵🇭 Chavacano</button></li>
            </ul>
        </div>

        <a href="reserve.php" class="btn btn-primary nav-cta" data-i18n="nav.bookNow">Book Now</a>
        <button class="hamburger" id="hamburger" aria-label="Toggle menu">
            <span></span><span></span><span></span>
        </button>
    </nav>

    <!-- ===================== ROOMS ===================== -->
    <main>
        <section class="rooms-hero">
            <div class="rooms-hero-inner">
                <span class="rooms-eyebrow"><?= room_icon('spark') ?><span data-i18n="rooms.eyebrow">Student living</span></span>
                <h1 class="rooms-title" data-i18n="rooms.pageTitle">Find a room that feels like home</h1>
                <p class="rooms-subtitle" data-i18n="rooms.pageSubtitle">Browse every room, compare what fits, and reserve your space in minutes.</p>

                <form class="rooms-search" id="roomsSearchForm" role="search" autocomplete="off">
                    <div class="rooms-search-field">
                        <?= room_icon('search') ?>
                        <div class="rooms-search-control">
                            <label for="roomSearch" data-i18n="rooms.searchLabel">Search</label>
                            <input type="search" id="roomSearch" data-i18n="rooms.searchPlaceholder"
                                   placeholder="Room number or type">
                        </div>
                    </div>

                    <div class="rooms-search-field">
                        <?= room_icon('bed') ?>
                        <div class="rooms-search-control">
                            <label for="typeFilter" data-i18n="rooms.roomType">Room type</label>
                            <select id="typeFilter">
                                <option value="" data-i18n="rooms.allTypes">All rooms</option>
                                <option value="double" data-i18n="rooms.double">Double Room</option>
                                <option value="quad" data-i18n="rooms.quad">Quad Room</option>
                            </select>
                        </div>
                    </div>

                    <div class="rooms-search-field">
                        <?= room_icon('sliders') ?>
                        <div class="rooms-search-control">
                            <label for="sortFilter" data-i18n="rooms.sort">Sort by</label>
                            <select id="sortFilter">
                                <option value="recommended" data-i18n="rooms.sortRecommended">Recommended</option>
                                <option value="number" data-i18n="rooms.sortNumber">Room number</option>
                                <option value="capacity-low" data-i18n="rooms.sortCapacityLow">Capacity: low to high</option>
                                <option value="capacity-high" data-i18n="rooms.sortCapacityHigh">Capacity: high to low</option>
                            </select>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary rooms-search-submit">
                        <span data-i18n="rooms.searchBtn">Search rooms</span>
                        <?= room_icon('arrow') ?>
                    </button>
                </form>
            </div>
        </section>

        <section class="rooms-browse section">
            <div class="container">
                <div class="browse-layout">

                    <!-- FILTER SIDEBAR -->
                    <aside class="filter-panel" aria-label="Room filters">
                        <div class="filter-panel-head">
                            <h2><?= room_icon('sliders') ?><span data-i18n="rooms.filters">Filters</span></h2>
                            <button type="button" class="filter-reset" id="resetFilters" data-i18n="rooms.reset">Reset</button>
                        </div>

                        <fieldset class="filter-group">
                            <legend data-i18n="rooms.status">Status</legend>
                            <label class="filter-check">
                                <input type="checkbox" name="status" value="available" checked>
                                <span class="filter-check-box"><?= room_icon('check') ?></span>
                                <span class="filter-check-label" data-i18n="rooms.available">Available</span>
                                <span class="filter-count"><?= $statusCounts['available'] ?></span>
                            </label>
                            <label class="filter-check">
                                <input type="checkbox" name="status" value="full" checked>
                                <span class="filter-check-box"><?= room_icon('check') ?></span>
                                <span class="filter-check-label" data-i18n="rooms.full">Full</span>
                                <span class="filter-count"><?= $statusCounts['full'] ?></span>
                            </label>
                            <label class="filter-check">
                                <input type="checkbox" name="status" value="maintenance" checked>
                                <span class="filter-check-box"><?= room_icon('check') ?></span>
                                <span class="filter-check-label" data-i18n="rooms.maintenance">Maintenance</span>
                                <span class="filter-count"><?= $statusCounts['maintenance'] ?></span>
                            </label>
                        </fieldset>

                        <fieldset class="filter-group">
                            <legend data-i18n="rooms.guests">Guests</legend>
                            <label class="filter-radio">
                                <input type="radio" name="capacity" value="" checked>
                                <span class="filter-radio-dot"></span>
                                <span data-i18n="rooms.anyGuests">Any capacity</span>
                            </label>
                            <label class="filter-radio">
                                <input type="radio" name="capacity" value="2">
                                <span class="filter-radio-dot"></span>
                                <span>2 <span data-i18n="rooms.guestsUnit">guests</span></span>
                            </label>
                            <label class="filter-radio">
                                <input type="radio" name="capacity" value="4">
                                <span class="filter-radio-dot"></span>
                                <span>4 <span data-i18n="rooms.guestsUnit">guests</span></span>
                            </label>
                        </fieldset>
                    </aside>

                    <!-- ROOM RESULTS -->
                    <div class="rooms-results">
                        <div class="results-toolbar">
                            <p class="results-count" aria-live="polite">
                                <strong id="roomResultCount"><?= count($rooms) ?></strong>
                                <span id="roomResultLabel" data-i18n="rooms.roomsFound">rooms found</span>
                            </p>
                            <span class="results-note"><?= room_icon('spark') ?><span data-i18n="rooms.pricePending">Price to be confirmed</span></span>
                        </div>

                        <div class="stay-list" id="stayList">
                            <?php foreach ($rooms as $i => $room): ?>
                                <?php
                                $image = $roomImages[$i % count($roomImages)];
                                $badgeKey = 'rooms.' . $room['status'];
                                ?>
                                <article class="stay-card"
                                         data-room="<?= htmlspecialchars($room['no'], ENT_QUOTES, 'UTF-8') ?>"
                                         data-type="<?= $room['typeValue'] ?>"
                                         data-capacity="<?= $room['capacity'] ?>"
                                         data-status="<?= $room['status'] ?>">
                                    <div class="stay-media">
                                        <img src="<?= htmlspecialchars($image, ENT_QUOTES, 'UTF-8') ?>"
                                             alt="Bedroom in <?= htmlspecialchars($room['typeLabel'], ENT_QUOTES, 'UTF-8') ?>"
                                             loading="lazy">
                                        <span class="badge badge-<?= $room['status'] ?> stay-badge">
                                            <span data-i18n="<?= $badgeKey ?>"><?= ucfirst($room['status']) ?></span>
                                        </span>
                                        <span class="stay-room-no">
                                            <?= room_icon('door') ?>
                                            <span data-i18n="rooms.roomWord">Room</span> <?= htmlspecialchars($room['no'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>

                                    <div class="stay-body">
                                        <p class="stay-kicker" data-i18n="<?= $room['typeKey'] ?>"><?= htmlspecialchars($room['typeLabel'], ENT_QUOTES, 'UTF-8') ?></p>
                                        <h3 class="stay-name"><span data-i18n="rooms.roomWord">Room</span> <?= htmlspecialchars($room['no'], ENT_QUOTES, 'UTF-8') ?></h3>
                                        <p class="stay-tagline" data-i18n="<?= $room['taglineKey'] ?>"><?= htmlspecialchars($room['taglineLabel'], ENT_QUOTES, 'UTF-8') ?></p>

                                        <ul class="stay-specs">
                                            <li><?= room_icon('users') ?><span><?= $room['capacity'] ?> <span data-i18n="rooms.guestsUnit">guests</span></span></li>
                                            <li><?= room_icon('bed') ?><span data-i18n="rooms.beds">Beds</span><strong>[TODO]</strong></li>
                                            <li><?= room_icon('bath') ?><span data-i18n="rooms.bath">Bath</span><strong>[TODO]</strong></li>
                                            <li><?= room_icon('snow') ?><span data-i18n="rooms.aircon">Aircon</span><strong>[TODO]</strong></li>
                                        </ul>
                                    </div>

                                    <div class="stay-side">
                                        <div class="stay-price">
                                            <span class="stay-price-label" data-i18n="rooms.priceFrom">From</span>
                                            <div><strong>[TODO]</strong><small data-i18n="rooms.perMonth">/month</small></div>
                                        </div>

                                        <?php if ($room['status'] === 'available'): ?>
                                            <a class="btn btn-primary btn-sm btn-block"
                                               href="reserve.php?room=<?= urlencode($room['no']) ?>">
                                                <span data-i18n="rooms.reserve">Reserve</span>
                                                <?= room_icon('arrow') ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="btn btn-disabled btn-sm btn-block">
                                                <span data-i18n="rooms.unavailable">Unavailable</span>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>

                        <div class="rooms-empty" id="roomsEmpty" hidden>
                            <span class="rooms-empty-icon"><?= room_icon('home') ?></span>
                            <h3 data-i18n="rooms.noResultsTitle">No rooms match your filters</h3>
                            <p data-i18n="rooms.noResultsText">Try clearing a filter or searching for another room type.</p>
                            <button type="button" class="btn btn-outline btn-sm" id="emptyReset" data-i18n="rooms.reset">Reset</button>
                        </div>
                    </div>

                </div>
            </div>
        </section>
    </main>

    <!-- ===================== FOOTER ===================== -->
    <footer class="footer">
        <div class="container footer-inner">
            <a href="index.php" class="brand-accent">EMVY</a>
            <p class="footer-copy">&copy; <?= date('Y') ?> Emvy Dormitory. <span data-i18n="footer.rights">All rights reserved.</span></p>
            <nav class="footer-links">
                <a href="index.php"   data-i18n="nav.home">Home</a>
                <a href="rooms.php"   data-i18n="nav.rooms">Rooms</a>
                <a href="reserve.php" data-i18n="nav.reserve">Reserve</a>
                <a href="contact.php" data-i18n="nav.contact">Contact</a>
            </nav>
        </div>
    </footer>

    <script>
        // ===================== i18N TRANSLATIONS =====================
        const translations = {
            en: {
                'nav.home':    'Home',
                'nav.rooms':   'Rooms',
                'nav.reserve': 'Reserve',
                'nav.contact': 'Contact',
                'nav.bookNow': 'Book Now',

                'rooms.eyebrow':            'Student living',
                'rooms.pageTitle':          'Find a room that feels like home',
                'rooms.pageSubtitle':       'Browse every room, compare what fits, and reserve your space in minutes.',
                'rooms.searchLabel':        'Search',
                'rooms.searchPlaceholder':  'Room number or type',
                'rooms.roomType':           'Room type',
                'rooms.allTypes':           'All rooms',
                'rooms.double':             'Double Room',
                'rooms.quad':               'Quad Room',
                'rooms.taglineDouble':      'Room for two.',
                'rooms.taglineQuad':        'Room for four.',
                'rooms.sort':               'Sort by',
                'rooms.sortRecommended':    'Recommended',
                'rooms.sortNumber':         'Room number',
                'rooms.sortCapacityLow':    'Capacity: low to high',
                'rooms.sortCapacityHigh':   'Capacity: high to low',
                'rooms.searchBtn':          'Search rooms',
                'rooms.filters':            'Filters',
                'rooms.reset':              'Reset',
                'rooms.status':             'Status',
                'rooms.available':          'Available',
                'rooms.full':               'Full',
                'rooms.maintenance':        'Maintenance',
                'rooms.guests':             'Guests',
                'rooms.anyGuests':          'Any capacity',
                'rooms.guestsUnit':         'guests',
                'rooms.roomsFound':         'rooms found',
                'rooms.roomFound':          'room found',
                'rooms.priceFrom':          'From',
                'rooms.perMonth':           '/month',
                'rooms.pricePending':       'Price to be confirmed',
                'rooms.reserve':            'Reserve',
                'rooms.unavailable':        'Unavailable',
                'rooms.beds':               'Beds',
                'rooms.bath':               'Bath',
                'rooms.aircon':             'Aircon',
                'rooms.roomWord':           'Room',
                'rooms.noResultsTitle':     'No rooms match your filters',
                'rooms.noResultsText':      'Try clearing a filter or searching for another room type.',

                'footer.rights': 'All rights reserved.',
            },

            tl: {
                'nav.home':    'Tahanan',
                'nav.rooms':   'Mga Silid',
                'nav.reserve': 'Magreserba',
                'nav.contact': 'Makipag-ugnayan',
                'nav.bookNow': 'Mag-book Na',

                'rooms.eyebrow':            'Tirahan ng estudyante',
                'rooms.pageTitle':          'Humanap ng silid na parang tahanan',
                'rooms.pageSubtitle':       'Tingnan ang lahat ng silid, ihambing ang akma, at magreserba sa ilang minuto.',
                'rooms.searchLabel':        'Maghanap',
                'rooms.searchPlaceholder':  'Numero o uri ng silid',
                'rooms.roomType':           'Uri ng silid',
                'rooms.allTypes':           'Lahat ng silid',
                'rooms.double':             'Double Room',
                'rooms.quad':               'Quad Room',
                'rooms.taglineDouble':      'Silid para sa dalawa.',
                'rooms.taglineQuad':        'Silid para sa apat.',
                'rooms.sort':               'Ayusin ayon sa',
                'rooms.sortRecommended':    'Inirerekomenda',
                'rooms.sortNumber':         'Numero ng silid',
                'rooms.sortCapacityLow':    'Kapasidad: mababa hanggang mataas',
                'rooms.sortCapacityHigh':   'Kapasidad: mataas hanggang mababa',
                'rooms.searchBtn':          'Maghanap ng silid',
                'rooms.filters':            'Mga filter',
                'rooms.reset':              'I-reset',
                'rooms.status':             'Katayuan',
                'rooms.available':          'Available',
                'rooms.full':               'Puno',
                'rooms.maintenance':        'Pagpapanatili',
                'rooms.guests':             'Mga bisita',
                'rooms.anyGuests':          'Kahit anong kapasidad',
                'rooms.guestsUnit':         'bisita',
                'rooms.roomsFound':         'silid ang nahanap',
                'rooms.roomFound':          'silid ang nahanap',
                'rooms.priceFrom':          'Mula sa',
                'rooms.perMonth':           '/buwan',
                'rooms.pricePending':       'Kumpirmahin ang presyo',
                'rooms.reserve':            'I-reserve',
                'rooms.unavailable':        'Hindi available',
                'rooms.beds':               'Mga kama',
                'rooms.bath':               'Banyo',
                'rooms.aircon':             'Aircon',
                'rooms.roomWord':           'Silid',
                'rooms.noResultsTitle':     'Walang silid na tumutugma',
                'rooms.noResultsText':      'Subukang tanggalin ang filter o maghanap ng ibang uri ng silid.',

                'footer.rights': 'Lahat ng karapatan ay nakalaan.',
            },

            cbk: {
                'nav.home':    'Casa',
                'nav.rooms':   'Mga Cuarto',
                'nav.reserve': 'Reservar',
                'nav.contact': 'Contacto',
                'nav.bookNow': 'Reservar Ya',

                'rooms.eyebrow':            'Cuarto del estudiante',
                'rooms.pageTitle':          'Busca un cuarto que se siente casa',
                'rooms.pageSubtitle':       'Mira todo el cuarto, compara lo que conviene, y reserva tu espacio en minutos.',
                'rooms.searchLabel':        'Busca',
                'rooms.searchPlaceholder':  'Numero o tipo de cuarto',
                'rooms.roomType':           'Tipo de cuarto',
                'rooms.allTypes':           'Todo el cuarto',
                'rooms.double':             'Double Room',
                'rooms.quad':               'Quad Room',
                'rooms.taglineDouble':      'Cuarto para dos.',
                'rooms.taglineQuad':        'Cuarto para cuatro.',
                'rooms.sort':               'Ordena por',
                'rooms.sortRecommended':    'Recomendado',
                'rooms.sortNumber':         'Numero de cuarto',
                'rooms.sortCapacityLow':    'Capacidad: bajo a alto',
                'rooms.sortCapacityHigh':   'Capacidad: alto a bajo',
                'rooms.searchBtn':          'Busca cuarto',
                'rooms.filters':            'Filtros',
                'rooms.reset':              'Reinicia',
                'rooms.status':             'Estado',
                'rooms.available':          'Disponible',
                'rooms.full':               'Lleno',
                'rooms.maintenance':        'Mantenimiento',
                'rooms.guests':             'Huespedes',
                'rooms.anyGuests':          'Cualquier capacidad',
                'rooms.guestsUnit':         'huespedes',
                'rooms.roomsFound':         'cuarto encontrao',
                'rooms.roomFound':          'cuarto encontrao',
                'rooms.priceFrom':          'Desde',
                'rooms.perMonth':           '/mes',
                'rooms.pricePending':       'Confirma el precio',
                'rooms.reserve':            'Reserva',
                'rooms.unavailable':        'No disponible',
                'rooms.beds':               'Camas',
                'rooms.bath':               'Banyo',
                'rooms.aircon':             'Aircon',
                'rooms.roomWord':           'Cuarto',
                'rooms.noResultsTitle':     'No hay cuarto que coincide',
                'rooms.noResultsText':      'Proba quita un filtro o busca otro tipo de cuarto.',

                'footer.rights': 'Todos los derechos reservados.',
            }
        };

        const langMeta = {
            en:  { label: 'EN',  flag: '🇺🇸' },
            tl:  { label: 'TL',  flag: '🇵🇭' },
            cbk: { label: 'CBK', flag: '🇵🇭' },
        };

        let currentLang = localStorage.getItem('lang') || 'en';

        function applyLang(lang) {
            currentLang = lang;
            localStorage.setItem('lang', lang);
            const t = translations[lang];

            document.querySelectorAll('[data-i18n]').forEach(el => {
                const key = el.getAttribute('data-i18n');
                if (t[key] !== undefined) {
                    if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
                        el.placeholder = t[key];
                    } else {
                        el.textContent = t[key];
                    }
                }
            });

            document.getElementById('langLabel').textContent = langMeta[lang].label;

            document.querySelectorAll('.lang-option').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.lang === lang);
            });

            document.documentElement.lang = lang;
        }

        // ===================== LANG DROPDOWN TOGGLE =====================
        const langBtn      = document.getElementById('langBtn');
        const langDropdown = document.getElementById('langDropdown');

        langBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const open = langDropdown.classList.toggle('open');
            langBtn.setAttribute('aria-expanded', open);
        });

        document.querySelectorAll('.lang-option').forEach(btn => {
            btn.addEventListener('click', () => {
                applyLang(btn.dataset.lang);
                applyRoomFilters();   // refresh language-aware search and result text
                langDropdown.classList.remove('open');
                langBtn.setAttribute('aria-expanded', 'false');
            });
        });

        document.addEventListener('click', () => {
            langDropdown.classList.remove('open');
            langBtn.setAttribute('aria-expanded', 'false');
        });

        applyLang(currentLang);

        // ===================== MOBILE HAMBURGER =====================
        const hamburger = document.getElementById('hamburger');
        const navLinks  = document.querySelector('.nav-links');
        hamburger.addEventListener('click', () => {
            navLinks.classList.toggle('open');
            hamburger.classList.toggle('active');
        });

        // ===================== ROOM BROWSING FILTERS =====================
        const roomsForm    = document.getElementById('roomsSearchForm');
        const roomSearch   = document.getElementById('roomSearch');
        const typeFilter   = document.getElementById('typeFilter');
        const sortFilter   = document.getElementById('sortFilter');
        const statusInputs = [...document.querySelectorAll('input[name="status"]')];
        const capacityInputs = [...document.querySelectorAll('input[name="capacity"]')];
        const stayList     = document.getElementById('stayList');
        const cards        = [...stayList.querySelectorAll('.stay-card')];
        const originalOrder = new Map(cards.map((card, index) => [card, index]));
        const resultCount  = document.getElementById('roomResultCount');
        const resultLabel  = document.getElementById('roomResultLabel');
        const emptyState   = document.getElementById('roomsEmpty');

        function selectedCapacity() {
            const checked = capacityInputs.find(input => input.checked);
            return checked ? Number(checked.value) || 0 : 0;
        }

        function roomText(key) {
            const dict = translations[currentLang] || translations.en;
            return dict[key] || key;
        }

        function applyRoomFilters() {
            const query    = roomSearch.value.trim().toLowerCase();
            const type     = typeFilter.value;
            const capacity = selectedCapacity();
            const statuses = statusInputs.filter(input => input.checked).map(input => input.value);
            const sort     = sortFilter.value;

            const visible = cards.filter(card => {
                // Search the visible words too, so it works in every language.
                const haystack        = (card.dataset.room + ' ' + card.textContent).toLowerCase();
                const matchesQuery    = !query || haystack.includes(query);
                const matchesType     = !type || card.dataset.type === type;
                const matchesCapacity = !capacity || Number(card.dataset.capacity) >= capacity;
                const matchesStatus   = !statuses.length || statuses.includes(card.dataset.status);
                return matchesQuery && matchesType && matchesCapacity && matchesStatus;
            });

            visible.sort((a, b) => {
                if (sort === 'number') {
                    return a.dataset.room.localeCompare(b.dataset.room, undefined, { numeric: true });
                }
                if (sort === 'capacity-low') {
                    return Number(a.dataset.capacity) - Number(b.dataset.capacity);
                }
                if (sort === 'capacity-high') {
                    return Number(b.dataset.capacity) - Number(a.dataset.capacity);
                }
                return originalOrder.get(a) - originalOrder.get(b);
            });

            cards.forEach(card => { card.hidden = true; });
            visible.forEach(card => { card.hidden = false; stayList.appendChild(card); });

            resultCount.textContent = visible.length;
            resultLabel.textContent = roomText(
                visible.length === 1 ? 'rooms.roomFound' : 'rooms.roomsFound'
            );
            emptyState.hidden = visible.length !== 0;
            stayList.hidden = visible.length === 0;
        }

        function resetRoomFilters() {
            roomSearch.value = '';
            typeFilter.value = '';
            sortFilter.value = 'recommended';
            statusInputs.forEach(input => { input.checked = true; });
            capacityInputs.forEach(input => { input.checked = input.value === ''; });
            applyRoomFilters();
        }

        roomsForm.addEventListener('submit', (event) => {
            event.preventDefault();
            applyRoomFilters();
        });
        roomSearch.addEventListener('input', applyRoomFilters);
        typeFilter.addEventListener('change', applyRoomFilters);
        sortFilter.addEventListener('change', applyRoomFilters);
        statusInputs.forEach(input => input.addEventListener('change', applyRoomFilters));
        capacityInputs.forEach(input => input.addEventListener('change', applyRoomFilters));
        document.getElementById('resetFilters').addEventListener('click', resetRoomFilters);
        document.getElementById('emptyReset').addEventListener('click', resetRoomFilters);

        applyRoomFilters();
    </script>

</body>
</html>
