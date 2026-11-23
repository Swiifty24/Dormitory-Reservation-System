<?php
$title = "Emvy Dorm — Find your place, Book your space";

/**
 * Room list for the hero search suggestions.
 * Tries the databases in order and falls back to static data if the DB
 * is unreachable (so the home page never breaks because of the search).
 */
$SEARCH_DB_CONFIGS = [
    ['host' => '192.168.1.190', 'db' => 'dormitory_system', 'user' => 'kali', 'pass' => '12345678'],
    ['host' => '192.168.1.190', 'db' => 'dorm_db',          'user' => 'dorm', 'pass' => '12345678'],
];
$rooms = [
    ['room' => '101', 'capacity' => 2, 'status' => 'Available'],
    ['room' => '102', 'capacity' => 2, 'status' => 'Available'],
    ['room' => '201', 'capacity' => 4, 'status' => 'Available'],
];
foreach ($SEARCH_DB_CONFIGS as $cfg) {
    try {
        $pdo = new PDO(
            "mysql:host={$cfg['host']};dbname={$cfg['db']};charset=utf8mb4",
            $cfg['user'],
            $cfg['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 2]
        );
        $rows = $pdo->query("SELECT room_no, capacity, status FROM rooms ORDER BY room_no")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) {
            $rooms = [];
            foreach ($rows as $r) {
                $rooms[] = ['room' => $r['room_no'], 'capacity' => (int)$r['capacity'], 'status' => ucfirst($r['status'])];
            }
            break;
        }
    } catch (Exception $e) {
        continue; // try next config, else keep fallback data
    }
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
</head>
<body>

    <!--  NAVBAR  -->
    <nav class="navbar">
        <a href="index.php" class="nav-brand">
            <span class="brand-accent">EMVY</span>
        </a>
        <ul class="nav-links" id="navLinks">
            <li><a href="index.php"   class="nav-link active" data-i18n="nav.home">Home</a></li>
            <li><a href="rooms.php"   class="nav-link" data-i18n="nav.rooms">Rooms</a></li>
            <li><a href="reserve.php" class="nav-link" data-i18n="nav.reserve">Reserve</a></li>
            <li><a href="contact.php" class="nav-link" data-i18n="nav.contact">Contact</a></li>
        </ul>

        <!-- Language Changer -->
        <div class="lang-switcher" id="langSwitcher">
            <button class="lang-btn" id="langBtn" aria-haspopup="true" aria-expanded="false">
                <svg class="lang-globe" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>
                </svg>
                <span class="lang-flag" id="langFlag">🇺🇸</span>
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
        <button class="hamburger" id="hamburger" aria-label="Toggle menu" aria-expanded="false" aria-controls="navLinks">
            <span></span><span></span><span></span>
        </button>
    </nav>

    <!-- ===================== HERO ===================== -->
    <section id="home" class="hero">
        <!-- Sliding background carousel (behind tint, text and overlays) -->
        <div class="hero-carousel" aria-hidden="true">
            <div class="hero-track">
                <img src="Images/bg3-web.jpg" alt="">
                <img src="Images/bg4-web.jpg" alt="">
                <img src="Images/bg5-web.jpg" alt="">
            </div>
        </div>
        <div class="hero-inner">
            <div class="hero-content">
                <span class="hero-badge" data-i18n="hero.badge">🎓 Student Housing</span>
                <h1 class="hero-title"><span data-i18n="hero.titleLine1">Find your place,</span><br><span class="text-accent" data-i18n="hero.titleLine2">Book your space.</span></h1>
                <p class="hero-subtitle" data-i18n="hero.subtitle">
                    Safe, comfortable, and affordable dormitory rooms for students.
                    Reserve online in minutes — no paperwork hassle.
                </p>
                <div class="hero-actions">
                    <a href="rooms.php"   class="btn btn-primary" data-i18n="hero.browseRooms">Browse Rooms</a>
                    <a href="reserve.php" class="btn btn-outline" data-i18n="hero.makeReservation">Make a Reservation</a>
                </div>
                <!-- Search bar: type to match rooms (from DB) and nearby places -->
                <form class="hero-search" id="heroSearchForm" role="search" autocomplete="off">
                    <span class="hero-search-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.3-4.3"/></svg>
                    </span>
                    <input type="text" id="heroSearch" data-i18n="search.placeholder"
                           placeholder="Search rooms or places…" aria-label="Search rooms or places">
                    <ul class="hero-search-suggestions" id="heroSearchSuggestions" role="listbox" aria-label="Search results"></ul>
                </form>
                <div class="hero-stats">
                    <div class="stat"><strong>3+</strong><span data-i18n="hero.stat.rooms">Rooms</span></div>
                    <div class="stat-divider"></div>
                    <div class="stat"><strong>100%</strong><span data-i18n="hero.stat.secure">Secure</span></div>
                    <div class="stat-divider"></div>
                    <div class="stat"><strong>24/7</strong><span data-i18n="hero.stat.support">Support</span></div>
                </div>
            </div>
        </div>
        <!-- Slide dots (click to jump to a photo; also shows the current one) -->
        <div class="hero-dots">
            <button class="hero-dot active" aria-label="Show photo 1"></button>
            <button class="hero-dot" aria-label="Show photo 2"></button>
            <button class="hero-dot" aria-label="Show photo 3"></button>
        </div>
    </section>

    <!-- ===================== FEATURES ===================== -->
    <section id="features" class="features section">
        <div class="container">
            <h2 class="section-title"><span data-i18n="features.title">Why choose </span><span class="text-accent">Emvy Dorm?</span></h2>
            <p class="section-subtitle" data-i18n="features.subtitle">Everything you need for a comfortable student life.</p>
            <div class="features-grid">
                <div class="feature-card feature-span-2 card-featured-pink">
                    <span class="feature-tag">01 · Security</span>
                    <h3 data-i18n="features.secure.title">Secure &amp; Safe</h3>
                    <p data-i18n="features.secure.desc">24-hour security and CCTV monitoring throughout the building.</p>
                </div>
                <div class="feature-card card-white">
                    <span class="feature-tag">02 · Wi-Fi</span>
                    <h3 data-i18n="features.wifi.title">Free Wi-Fi</h3>
                    <p data-i18n="features.wifi.desc">High-speed internet included in every room at no extra cost.</p>
                </div>
                <div class="feature-card card-white">
                    <span class="feature-tag">03 · Cleaning</span>
                    <h3 data-i18n="features.housekeeping.title">Housekeeping</h3>
                    <p data-i18n="features.housekeeping.desc">Regular cleaning and maintenance to keep your room spotless.</p>
                </div>
                <div class="feature-card feature-span-2 card-white">
                    <span class="feature-tag">04 · Booking</span>
                    <h3 data-i18n="features.booking.title">Easy Booking</h3>
                    <p data-i18n="features.booking.desc">Reserve your room online in minutes with instant confirmation.</p>
                </div>
            </div>
        </div>
    </section>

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
        // ===================== i18n TRANSLATIONS =====================
        const translations = {
            en: {
                'nav.home':    'Home',
                'nav.rooms':   'Rooms',
                'nav.reserve': 'Reserve',
                'nav.contact': 'Contact',
                'nav.bookNow': 'Book Now',

                'search.placeholder': 'Search rooms or places…',
                'search.rooms':       'Rooms',
                'search.places':      'Nearby places',
                'search.noResults':   'No matching rooms or places found.',
                'search.recent':      'Recent searches',
                'search.recommended': 'Recommended',
                'search.clear':       'Clear',

                'hero.badge':          'Student Housing',
                'hero.titleLine1':     'Find your place,',
                'hero.titleLine2':     'Book your space.',
                'hero.subtitle':       'Safe, comfortable, and affordable dormitory rooms for students. Reserve online in minutes — no paperwork hassle.',
                'hero.browseRooms':    'Browse Rooms',
                'hero.makeReservation':'Make a Reservation',
                'hero.stat.rooms':     'Rooms',
                'hero.stat.secure':    'Secure',
                'hero.stat.support':   'Support',

                'features.title':              'Why choose ',
                'features.subtitle':           'Everything you need for a comfortable student life.',
                'features.secure.title':       'Secure & Safe',
                'features.secure.desc':        '24-hour security and CCTV monitoring throughout the building.',
                'features.wifi.title':         'Free Wi-Fi',
                'features.wifi.desc':          'High-speed internet included in every room at no extra cost.',
                'features.housekeeping.title': 'Housekeeping',
                'features.housekeeping.desc':  'Regular cleaning and maintenance to keep your room spotless.',
                'features.booking.title':      'Easy Booking',
                'features.booking.desc':       'Reserve your room online in minutes with instant confirmation.',

                'rooms.title':       'Available ',
                'rooms.subtitle':    'Choose the room that fits your needs and budget.',
                'rooms.available':   'Available',
                'rooms.maintenance': 'Maintenance',
                'rooms.unavailable': 'Unavailable',
                'rooms.capacity':    'Capacity:',
                'rooms.size':        'Size:',
                'rooms.sharedBath':  'Shared bathroom',
                'rooms.privateBath': 'Private bathroom',
                'rooms.perMonth':    '/month',
                'rooms.reserve':     'Reserve',

                'reserve.title':        'Make a ',
                'reserve.subtitle':     "Fill in the form below and we'll confirm your booking.",
                'reserve.studentNo':    'Student No.',
                'reserve.fullName':     'Full Name',
                'reserve.email':        'Email Address',
                'reserve.preferredRoom':'Preferred Room',
                'reserve.selectRoom':   'Select a room',
                'reserve.checkIn':      'Check-in Date',
                'reserve.checkOut':     'Check-out Date',
                'reserve.message':      'Message / Special Requests',
                'reserve.submit':       'Submit Reservation',

                'contact.title':    'Get in ',
                'contact.subtitle': "Have questions? We're happy to help.",
                'contact.address':  'Address',
                'contact.phone':    'Phone',
                'contact.email':    'Email',

                'footer.rights': 'All rights reserved.',
            },

            tl: {
                'nav.home':    'Tahanan',
                'nav.rooms':   'Mga Silid',
                'nav.reserve': 'Magreserba',
                'nav.contact': 'Makipag-ugnayan',
                'nav.bookNow': 'Mag-book Na',

                'search.placeholder': 'Maghanap ng mga silid o lugar…',
                'search.rooms':       'Mga Silid',
                'search.places':      'Mga kalapit na lugar',
                'search.noResults':   'Walang katumbas na silid o lugar.',
                'search.recent':      'Mga huling hinanap',
                'search.recommended': 'Inirerekomenda',
                'search.clear':       'Burahin',

                'hero.badge':          '🎓 Tirahan ng Estudyante',
                'hero.titleLine1':     'Hanapin ang iyong lugar,',
                'hero.titleLine2':     'I-book ang iyong espasyo.',
                'hero.subtitle':       'Ligtas, komportable, at abot-kayang mga silid sa dormitoryo para sa mga estudyante. Mag-reserve online sa ilang minuto — walang abala sa papel.',
                'hero.browseRooms':    'Tingnan ang mga Silid',
                'hero.makeReservation':'Gumawa ng Reserbasyon',
                'hero.stat.rooms':     'Mga Silid',
                'hero.stat.secure':    'Ligtas',
                'hero.stat.support':   'Suporta',

                'features.title':              'Bakit pumili ng ',
                'features.subtitle':           'Lahat ng kailangan mo para sa komportableng buhay estudyante.',
                'features.secure.title':       'Ligtas at Protektado',
                'features.secure.desc':        '24-oras na seguridad at CCTV monitoring sa buong gusali.',
                'features.wifi.title':         'Libreng Wi-Fi',
                'features.wifi.desc':          'Mabilis na internet kasama sa bawat silid nang walang dagdag na bayad.',
                'features.housekeeping.title': 'Paglilinis',
                'features.housekeeping.desc':  'Regular na paglilinis at pagpapanatili para manatiling malinis ang iyong silid.',
                'features.booking.title':      'Madaling Pag-book',
                'features.booking.desc':       'Mag-reserve ng iyong silid online sa ilang minuto na may agarang kumpirmasyon.',

                'rooms.title':       'Mga Available na ',
                'rooms.subtitle':    'Piliin ang silid na angkop sa iyong pangangailangan at badyet.',
                'rooms.available':   'Available',
                'rooms.maintenance': 'Pagpapanatili',
                'rooms.unavailable': 'Hindi Available',
                'rooms.capacity':    'Kapasidad:',
                'rooms.size':        'Sukat:',
                'rooms.sharedBath':  'Shared na banyo',
                'rooms.privateBath': 'Sariling banyo',
                'rooms.perMonth':    '/buwan',
                'rooms.reserve':     'I-reserve',

                'reserve.title':        'Gumawa ng ',
                'reserve.subtitle':     'Punan ang form sa ibaba at iko-confirm namin ang iyong booking.',
                'reserve.studentNo':    'Numero ng Estudyante',
                'reserve.fullName':     'Buong Pangalan',
                'reserve.email':        'Email Address',
                'reserve.preferredRoom':'Gustong Silid',
                'reserve.selectRoom':   'Pumili ng silid',
                'reserve.checkIn':      'Petsa ng Check-in',
                'reserve.checkOut':     'Petsa ng Check-out',
                'reserve.message':      'Mensahe / Espesyal na Kahilingan',
                'reserve.submit':       'Isumite ang Reserbasyon',

                'contact.title':    'Makipag-',
                'contact.subtitle': 'May mga katanungan? Masaya kaming tumulong.',
                'contact.address':  'Address',
                'contact.phone':    'Telepono',
                'contact.email':    'Email',

                'footer.rights': 'Lahat ng karapatan ay nakalaan.',
            },

            cbk: {
                'nav.home':    'Casa',
                'nav.rooms':   'Mga Cuarto',
                'nav.reserve': 'Reservar',
                'nav.contact': 'Contacto',
                'nav.bookNow': 'Reservar Ya',

                'search.placeholder': 'Busca un cuarto o lugar…',
                'search.rooms':       'Mga Cuarto',
                'search.places':      'Lugares cerca',
                'search.noResults':   'No hay cuarto o lugar que hace match.',
                'search.recent':      'Ultima busca',
                'search.recommended': 'Recomendado',
                'search.clear':       'Borrá',

                'hero.badge':          '🎓 Vivienda para Estudiante',
                'hero.titleLine1':     'Busca tu lugar,',
                'hero.titleLine2':     'Reserva tu espacio.',
                'hero.subtitle':       'Seguro, cómodo, y asequible na mga cuarto del dormitorio para con los estudiantes. Reserva online en minutos — sin molestia de papel.',
                'hero.browseRooms':    'Mira los Cuartos',
                'hero.makeReservation':'Hace una Reservación',
                'hero.stat.rooms':     'Mga Cuarto',
                'hero.stat.secure':    'Seguro',
                'hero.stat.support':   'Apoyo',

                'features.title':              '¿Por qué escoge ',
                'features.subtitle':           'Todo el que necesita para una cómoda vida estudiantil.',
                'features.secure.title':       'Seguro y Protegido',
                'features.secure.desc':        'Seguridad de 24 horas y monitoreo de CCTV en todo el edificio.',
                'features.wifi.title':         'Wi-Fi Libre',
                'features.wifi.desc':          'Internet de alta velocidad incluido en cada cuarto sin costo adicional.',
                'features.housekeeping.title': 'Limpieza',
                'features.housekeeping.desc':  'Limpieza y mantenimiento regular para mantener tu cuarto impecable.',
                'features.booking.title':      'Fácil Reservación',
                'features.booking.desc':       'Reserva tu cuarto online en minutos con confirmación instantánea.',

                'rooms.title':       'Mga Cuarto na ',
                'rooms.subtitle':    'Escoge el cuarto que conviene con tus necesidades y presupuesto.',
                'rooms.available':   'Disponible',
                'rooms.maintenance': 'Mantenimiento',
                'rooms.unavailable': 'No Disponible',
                'rooms.capacity':    'Capacidad:',
                'rooms.size':        'Tamaño:',
                'rooms.sharedBath':  'Baño compartido',
                'rooms.privateBath': 'Baño propio',
                'rooms.perMonth':    '/mes',
                'rooms.reserve':     'Reservar',

                'reserve.title':        'Hace una ',
                'reserve.subtitle':     'Llena el formulario abajo y vamos a confirmar tu reservación.',
                'reserve.studentNo':    'Número de Estudiante',
                'reserve.fullName':     'Nombre Completo',
                'reserve.email':        'Correo Electrónico',
                'reserve.preferredRoom':'Cuarto Preferido',
                'reserve.selectRoom':   'Escoge un cuarto',
                'reserve.checkIn':      'Fecha de Check-in',
                'reserve.checkOut':     'Fecha de Check-out',
                'reserve.message':      'Mensaje / Petición Especial',
                'reserve.submit':       'Enviar Reservación',

                'contact.title':    'Comunícate ',
                'contact.subtitle': '¿Tiene preguntas? Con gusto vamos a ayudar.',
                'contact.address':  'Dirección',
                'contact.phone':    'Teléfono',
                'contact.email':    'Correo',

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

            // Translate all data-i18n elements
            document.querySelectorAll('[data-i18n]').forEach(el => {
                const key = el.getAttribute('data-i18n');
                if (t[key] !== undefined) {
                    // For inputs / selects use placeholder / value; otherwise innerHTML
                    if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
                        el.placeholder = t[key];
                    } else if (el.tagName === 'OPTION') {
                        el.textContent = t[key];
                    } else {
                        el.textContent = t[key];
                    }
                }
            });

            // Update lang button label
            document.getElementById('langLabel').textContent = langMeta[lang].label;
            document.getElementById('langFlag').textContent  = langMeta[lang].flag;

            // Update active option highlight
            document.querySelectorAll('.lang-option').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.lang === lang);
            });

            // Update html lang attribute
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
                langDropdown.classList.remove('open');
                langBtn.setAttribute('aria-expanded', 'false');
            });
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', () => {
            langDropdown.classList.remove('open');
            langBtn.setAttribute('aria-expanded', 'false');
        });

        // Apply saved language on load
        applyLang(currentLang);

        // ===================== MOBILE HAMBURGER =====================
        const hamburger = document.getElementById('hamburger');
        const navLinks  = document.querySelector('.nav-links');

        function closeMenu() {
            navLinks.classList.remove('open');
            hamburger.classList.remove('active');
            hamburger.setAttribute('aria-expanded', 'false');
            document.body.style.overflow = '';
        }

        hamburger.addEventListener('click', () => {
            const isOpen = navLinks.classList.toggle('open');
            hamburger.classList.toggle('active', isOpen);
            hamburger.setAttribute('aria-expanded', String(isOpen));
            // Lock body scroll while the menu is open
            document.body.style.overflow = isOpen ? 'hidden' : '';
        });

        // Close the menu when a nav link inside it is tapped
        navLinks.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', closeMenu);
        });

        // Reset menu state if the viewport grows past the mobile breakpoint
        window.addEventListener('resize', () => {
            if (window.innerWidth > 768) closeMenu();
        });

        // ===================== ACTIVE NAV ON SCROLL =====================
        const sections = document.querySelectorAll('section[id]');
        const links    = document.querySelectorAll('.nav-link');
        window.addEventListener('scroll', () => {
            let current = '';
            sections.forEach(s => {
                if (window.scrollY >= s.offsetTop - 80) current = s.id;
            });
            links.forEach(l => {
                const href = l.getAttribute('href');
                if (href.startsWith('#')) {
                    l.classList.toggle('active', href === '#' + current);
                } else if (href === 'index.php') {
                    l.classList.toggle('active', current === 'home' || current === '');
                }
            });
        });
        // ===================== HERO BACKGROUND CAROUSEL =====================
        const heroTrack = document.querySelector('.hero-track');
        const heroSlides = document.querySelectorAll('.hero-track img');
        const heroDots   = document.querySelectorAll('.hero-dot');
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (heroTrack && heroSlides.length) {
            // Preload every slide so no slide-in ever reveals a blank frame
            Promise.all(Array.from(heroSlides).map(img =>
                img.complete ? Promise.resolve() : new Promise(res => { img.onload = img.onerror = res; })
            )).then(() => {
                let current = 0;
                let timer = null;

                function showSlide(next) {
                    current = next;
                    // Move the whole row of photos by (next * 100%) of the hero width
                    heroTrack.style.transform = `translateX(-${next * 100}%)`;
                    heroDots.forEach((dot, i) => dot.classList.toggle('active', i === next));
                }

                function tick() { showSlide((current + 1) % heroSlides.length); }
                function startTimer()  { timer = setInterval(tick, 3500); }   // advance every 3.5s
                function restartTimer(){ clearInterval(timer); startTimer(); }

                // Click a dot to slide to that photo and restart the auto-cycle
                heroDots.forEach((dot, i) => {
                    dot.addEventListener('click', () => {
                        showSlide(i);
                        restartTimer();
                    });
                });

                // Initial state, then go
                showSlide(0);

                // Reduced-motion users get a static photo but can still jump via dots
                if (reduceMotion || heroSlides.length < 2) return;
                startTimer();
            });
        }

        // ===================== HERO SEARCH BAR =====================
        const HERO_ROOMS = <?= json_encode($rooms) ?>;

        /* Nearby places shown in the search dropdown.
            TODO: edit these names to match your actual surroundings. */
        const HERO_PLACES = [
            'Ateneo de Zamboanga University',
            'Zamboanga City Hall',
            'Paseo del Mar',
            'Canelar Barter Trade Center',
            'Zamboanga City Medical Center',
            'WMSU Main Campus',
        ];

        const searchInput = document.getElementById('heroSearch');
        const searchForm  = document.getElementById('heroSearchForm');
        const searchList  = document.getElementById('heroSearchSuggestions');
        const t           = (key) => translations[currentLang][key];

        /* Custom inline icons — plain black strokes, no emoji.
            Colored to var(--primary) (#16111C) via .search-icon CSS. */
        const svg = {
            search: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.3-4.3"/></svg>',
            room:   '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 4v16"/><path d="M2 8h18a2 2 0 0 1 2 2v10"/><path d="M2 17h20"/><path d="M6 8v9"/></svg>',
            pin:    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>',
            recent: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></svg>',
        };

        function searchItems() {
            const items = HERO_ROOMS.map(r => ({
                type: 'room',  name: `Room ${r.room}`, icon: svg.room,
                meta: `${r.capacity} pax · ${r.status}`,
                label: `Room ${r.room}`, keyword: `room ${r.room} ${r.status} ${r.capacity}`,
            }));
            HERO_PLACES.forEach((p, i) => items.push({
                type: 'place', name: p, icon: svg.pin, meta: `Place ${String(i + 1).padStart(2, '0')}`,
                label: p, keyword: `place ${p}`,
            }));
            return items;
        }

        // ===================== RECENT SEARCHES =====================
        // Saved in localStorage: [{ type: 'room'|'place'|'query', name: '...' }]
        const RECENT_KEY = 'emvyRecentSearches';

        function getRecents() {
            try { return JSON.parse(localStorage.getItem(RECENT_KEY)) || []; }
            catch (e) { return []; }
        }

        function addRecent(item) {
            const rec = getRecents().filter(r => !(r.type === item.type && r.name === item.name));
            rec.unshift({ type: item.type, name: item.name });
            localStorage.setItem(RECENT_KEY, JSON.stringify(rec.slice(0, 5)));
        }

        function clearRecents() {
            localStorage.removeItem(RECENT_KEY);
            renderSuggestions(searchInput.value);
        }

        // Rebuild a full suggestion row from a saved {type, name} record
        function recentItem(r) {
            if (r.type === 'query') {
                return { type: 'query', name: r.name, label: r.name,
                         icon: svg.recent, meta: '', keyword: r.name };
            }
            if (r.type === 'room') {
                const room = HERO_ROOMS.find(x => `Room ${x.room}` === r.name);
                if (!room) return null;   // room left the DB — drop it silently
                return { type: 'room', name: r.name, label: r.name,
                         icon: svg.room, meta: `${room.capacity} pax · ${room.status}`,
                         keyword: `room ${r.room} ${room.status} ${room.capacity}` };
            }
            if (!HERO_PLACES.includes(r.name)) return null;
            return { type: 'place', name: r.name, label: r.name,
                     icon: svg.pin, meta: 'Place', keyword: `place ${r.name}` };
        }

        function renderSuggestions(q) {
            const query = q.trim().toLowerCase();
            const all   = searchItems();

            searchList.innerHTML = '';

            // Empty query → the user's recent searches if they have any,
            // otherwise a curated "Recommended" menu
            if (!query) {
                const recents = getRecents().map(recentItem).filter(Boolean);
                if (recents.length) {
                    addGroup(t('search.recent'), recents, true);
                } else {
                    addGroup(t('search.recommended'), [
                        ...all.filter(it => it.type === 'room'  && /Available/i.test(it.meta)).slice(0, 3),
                        ...all.filter(it => it.type === 'place').slice(0, 3),
                    ]);
                }
                searchList.classList.add('open');
                return;
            }

            const matches = all.filter(it => it.keyword.toLowerCase().includes(query));
            searchList.classList.add('open');

            if (!matches.length) {
                const empty = document.createElement('li');
                empty.className = 'search-empty';
                empty.textContent = t('search.noResults');
                searchList.appendChild(empty);
                return;
            }

            addGroup(t('search.rooms'),  matches.filter(m => m.type === 'room'));
            addGroup(t('search.places'), matches.filter(m => m.type === 'place'));
        }

        function addGroup(label, arr, withClear = false) {
            if (!arr.length) return;
            const head = document.createElement('li');
            head.className = 'search-group-label';
            head.innerHTML = `<span>${label}</span>`
                + (withClear ? `<button type="button" class="search-clear">${t('search.clear')}</button>` : '');
            if (withClear) {
                head.querySelector('.search-clear').addEventListener('click', (e) => {
                    e.stopPropagation();
                    clearRecents();
                });
            }
            searchList.appendChild(head);
            arr.forEach(it => {
                const li  = document.createElement('li');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'search-suggestion';
                btn.innerHTML = `<span class="search-icon">${it.icon}</span><span>${it.name}</span>`
                    + (it.meta ? `<span class="search-meta">${it.meta}</span>` : '');
                btn.addEventListener('click', () => pick(it));
                li.appendChild(btn);
                searchList.appendChild(li);
            });
        }

        function pick(item) {
            addRecent(item);
            closeSuggestions();
            searchInput.value = item.type === 'query' ? item.name : item.label;

            if (item.type === 'query') {
                window.location.href = `rooms.php?search=${encodeURIComponent(item.name)}`;
            } else if (item.type === 'room') {
                // Rooms page will read this parameter when real room cards land
                window.location.href = `rooms.php?search=${encodeURIComponent(item.name.replace('Room ', ''))}`;
            } else {
                // Places open a Maps lookup so they work even without stored data
                window.open(`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(item.name)}`, '_blank', 'noopener');
            }
        }

        function closeSuggestions() { searchList.classList.remove('open'); }

        searchInput.addEventListener('input',  () => renderSuggestions(searchInput.value));
        // Focusing an empty input shows the full list as a starting menu
        searchInput.addEventListener('focus',  () => renderSuggestions(searchInput.value));
        searchInput.addEventListener('click',  (e) => e.stopPropagation());
        searchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { closeSuggestions(); searchInput.blur(); }
            if (e.key === 'Enter') {
                e.preventDefault();
                const first = searchList.querySelector('.search-suggestion');
                if (first) first.click();
                closeSuggestions();
            }
        });
        // Allow plain typing search: submit goes to rooms.php with the query
        searchForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const q = searchInput.value.trim();
            if (q) {
                addRecent({ type: 'query', name: q });
                window.location.href = `rooms.php?search=${encodeURIComponent(q)}`;
            }
        });

        // Close the suggestions when clicking anywhere outside the search bar
        document.addEventListener('click', (e) => {
            if (!searchForm.contains(e.target)) closeSuggestions();
        });
    </script>

</body>
</html>
