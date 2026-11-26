<?php
$pageTitle = "Emvy Dorm — Find your place, Book your space";
$activeNav = 'home';

// Use the shared PDO connection from db.php so the home page follows the
// same host/database settings as the rest of the app.
$rooms = [
    ['room' => '101', 'capacity' => 2, 'status' => 'Available'],
    ['room' => '102', 'capacity' => 2, 'status' => 'Available'],
    ['room' => '201', 'capacity' => 4, 'status' => 'Available'],
];

try {
    require_once __DIR__ . '/db.php';
    $rows = $pdo->query("SELECT room_no, capacity, status FROM rooms ORDER BY room_no")->fetchAll(PDO::FETCH_ASSOC);
    if ($rows) {
        $rooms = [];
        foreach ($rows as $r) {
            $rooms[] = ['room' => $r['room_no'], 'capacity' => (int)$r['capacity'], 'status' => ucfirst($r['status'])];
        }
    }
} catch (Throwable $e) {
    error_log('Home page room list failed: ' . $e->getMessage());
    // Keep the fallback rooms above so the home page still loads.
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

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
                    <a href="/login.php"  class="btn btn-outline" data-i18n="hero.getStarted">Get Started</a>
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>
