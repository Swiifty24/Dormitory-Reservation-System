<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = "Emvy Dorm — Find your place, Book your space";
$activeNav = 'home';

$approvedRoomsCount = 0;
$registeredUsersCount = 0;

try {
    require_once __DIR__ . '/db.php';
    if (isset($pdo) && $pdo instanceof PDO) {
        $roomStmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE listing_status = ?');
        $roomStmt->execute(['approved']);
        $approvedRoomsCount = (int)$roomStmt->fetchColumn();

        $userStmt = $pdo->prepare('SELECT COUNT(*) FROM users');
        $userStmt->execute();
        $registeredUsersCount = (int)$userStmt->fetchColumn();
    }
} catch (Throwable $e) {
    error_log('Home page counts failed: ' . $e->getMessage());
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
                    <a href="rooms.php" class="btn btn-primary" data-i18n="hero.browseRooms">Browse rooms</a>
                    <?php if ($user): ?>
                        <a href="/post-room.php" class="btn btn-outline"><?= icon('plus') ?><span data-i18n="hero.createRoom">Create a room</span></a>
                    <?php else: ?>
                        <a href="/register.php" class="btn btn-outline" data-i18n="hero.signUp">Sign up</a>
                    <?php endif; ?>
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
                    <div class="stat"><strong><?= $approvedRoomsCount ?></strong><span data-i18n="hero.stat.approved">Approved rooms</span></div>
                    <div class="stat-divider"></div>
                    <div class="stat"><strong><?= $registeredUsersCount ?></strong><span data-i18n="hero.stat.users">Registered users</span></div>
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

    <!-- ===================== HOW IT WORKS: GUESTS ===================== -->
    <section class="section">
        <div class="container">
            <h2 class="section-title">How it works for <span class="text-accent">guests</span></h2>
            <p class="section-subtitle">Find an approved room and reserve your bed in three simple steps.</p>
            <div class="steps-grid">
                <article class="card step-card">
                    <span class="step-num">Step 1</span>
                    <h3>Browse approved rooms</h3>
                    <p>Explore listings that have already passed admin review, complete with monthly rates, bed capacity, photos, amenities, and nearby places.</p>
                </article>
                <article class="card step-card">
                    <span class="step-num">Step 2</span>
                    <h3>Check dates and map location</h3>
                    <p>Open any room to inspect its pinned map location and verify how many beds are free from your move-in date.</p>
                </article>
                <article class="card step-card">
                    <span class="step-num">Step 3</span>
                    <h3>Book in 3 easy steps</h3>
                    <p>Reserve your beds in three quick steps right from the room page, then track or cancel upcoming stays anytime in My bookings.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- ===================== HOW IT WORKS: ROOM OWNERS ===================== -->
    <section class="section section-alt">
        <div class="container">
            <h2 class="section-title">How it works for <span class="text-accent">room owners</span></h2>
            <p class="section-subtitle">Share your dormitory space and manage listings in one place.</p>
            <div class="steps-grid">
                <article class="card step-card">
                    <span class="step-num">Step 1</span>
                    <h3>Post your room</h3>
                    <p>Fill out the Create a room form with your title, monthly price, bed capacity, address, map pin, amenities, nearby places, and photos.</p>
                </article>
                <article class="card step-card">
                    <span class="step-num">Step 2</span>
                    <h3>Get reviewed</h3>
                    <p>An admin checks every new or updated listing before it goes live, and any feedback is visible right inside My listings.</p>
                </article>
                <article class="card step-card">
                    <span class="step-num">Step 3</span>
                    <h3>Receive bookings</h3>
                    <p>Once approved, guests can reserve available beds in your room and you can keep track of stays on your listings and bookings pages.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- ===================== FEATURES ===================== -->
    <section id="features" class="features section">
        <div class="container">
            <h2 class="section-title">What you can do on <span class="text-accent">Emvy Dorm</span></h2>
            <p class="section-subtitle">Practical tools built for finding and listing student rooms.</p>
            <div class="features-grid">
                <article class="feature-card card-white">
                    <span class="feature-icon"><?= icon('rooms') ?></span>
                    <h3>Browse approved rooms</h3>
                    <p>Every listing in the room directory has been approved by an admin before becoming visible. You can compare prices, bed capacities, and photo galleries side by side.</p>
                </article>
                <article class="feature-card card-white">
                    <span class="feature-icon"><?= icon('pin') ?></span>
                    <h3>Map location pins</h3>
                    <p>Room owners place a pin on an interactive map inside the Philippines when posting a room. Each listing page displays a read-only map, the street address, and a link to OpenStreetMap.</p>
                </article>
                <article class="feature-card card-white">
                    <span class="feature-icon"><?= icon('wifi') ?></span>
                    <h3>Amenities &amp; nearby places</h3>
                    <p>Listings clearly show checked amenities along with any custom extras provided by the owner. You can also see nearby schools, stores, and transit stops with walking times.</p>
                </article>
                <article class="feature-card card-white">
                    <span class="feature-icon"><?= icon('reservations') ?></span>
                    <h3>Booking in 3 easy steps</h3>
                    <p>Reserve beds directly from any room page using the three-step booking form. Availability updates against existing approved bookings and shows an estimated total before confirmation.</p>
                </article>
                <article class="feature-card card-white">
                    <span class="feature-icon"><?= icon('calendar') ?></span>
                    <h3>My bookings</h3>
                    <p>View all of your upcoming and past reservations from one clean list in your account menu. If your plans change before your move-in date, you can cancel an eligible booking right away.</p>
                </article>
                <article class="feature-card card-white">
                    <span class="feature-icon"><?= icon('list') ?></span>
                    <h3>My listings &amp; edits</h3>
                    <p>Owners can post rooms, update details or photos, and check whether each listing is pending, approved, or declined. Declined listings show the admin's reason so you can edit and resubmit.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- ===================== WHY ROOMS ARE REVIEWED & LIVE COUNTS ===================== -->
    <section class="section section-alt">
        <div class="container">
            <div class="home-review-grid">
                <div class="card home-review-card">
                    <h2>Why rooms are reviewed</h2>
                    <p>Every new room submission goes through an admin check before guests can browse or book it. Admins verify the room photos, pricing, capacity, address, amenities, nearby places, and map location—and if anything needs fixing, they send back a clear reason so the owner can update and resubmit.</p>
                </div>
                <div class="home-counts">
                    <div class="card home-count-card">
                        <span class="home-count-icon"><?= icon('approve', 'ic-lg') ?></span>
                        <strong><?= $approvedRoomsCount ?></strong>
                        <span>Approved rooms</span>
                    </div>
                    <div class="card home-count-card">
                        <span class="home-count-icon"><?= icon('users', 'ic-lg') ?></span>
                        <strong><?= $registeredUsersCount ?></strong>
                        <span>Registered users</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ===================== FINAL CALL TO ACTION ===================== -->
    <section class="section">
        <div class="container">
            <div class="card home-cta">
                <h2>Ready to get started?</h2>
                <p>Explore approved rooms or submit your own room for admin review.</p>
                <div class="home-cta-actions">
                    <a href="/rooms.php" class="btn btn-primary"><?= icon('rooms') ?><span>Browse rooms</span></a>
                    <a href="/post-room.php" class="btn btn-outline"><?= icon('plus') ?><span>Create a room</span></a>
                </div>
            </div>
        </div>
    </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
