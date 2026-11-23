<?php
$title = "Emvy Dorm — Reserve";
require_once __DIR__ . '/includes/auth.php'; // starts the session and gives us CSRF helpers

$pdo = null;
$dbError = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('Reserve page database error: ' . $e->getMessage());
    $dbError = 'The booking service is unavailable. Please try again later.';
}

$rooms = [];
if ($pdo) {
    try {
        $rooms = $pdo->query('SELECT id, room_no, capacity, status FROM rooms ORDER BY room_no')
                     ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Room list query failed: ' . $e->getMessage());
        $dbError = 'Could not load the room list.';
    }
}

$values = [
    'full_name'  => '',
    'student_no' => '',
    'email'      => '',
    'room_id'    => '',
    'check_in'   => '',
    'check_out'  => '',
];
$success = $_SESSION['reserve_success'] ?? null;
$error   = $_SESSION['reserve_error'] ?? null;
unset($_SESSION['reserve_success'], $_SESSION['reserve_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $key => $unused) {
        $values[$key] = trim((string)($_POST[$key] ?? ''));
    }

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request security token. Please try again.';
    } elseif ($values['full_name'] === '' || strlen($values['full_name']) > 100) {
        $error = 'Please enter your full name (100 characters or fewer).';
    } elseif ($values['student_no'] === '' || strlen($values['student_no']) > 20) {
        $error = 'Please enter your student number (20 characters or fewer).';
    } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 100) {
        $error = 'Please enter a valid email address (100 characters or fewer).';
    } elseif ((int)$values['room_id'] <= 0) {
        $error = 'Please choose a room.';
    } else {
        $checkIn  = DateTime::createFromFormat('!Y-m-d', $values['check_in']);
        $checkOut = DateTime::createFromFormat('!Y-m-d', $values['check_out']);
        $today    = new DateTime('today');

        if (!$checkIn || $checkIn->format('Y-m-d') !== $values['check_in']) {
            $error = 'Please enter a valid check-in date.';
        } elseif (!$checkOut || $checkOut->format('Y-m-d') !== $values['check_out']) {
            $error = 'Please enter a valid check-out date.';
        } elseif ($checkIn < $today) {
            $error = 'Check-in cannot be in the past.';
        } elseif ($checkOut <= $checkIn) {
            $error = 'Check-out must be after check-in.';
        } elseif (!$pdo) {
            $error = 'The booking service is unavailable. Please try again later.';
        } else {
            try {
                $pdo->beginTransaction();

                $roomStmt = $pdo->prepare('SELECT capacity, status FROM rooms WHERE id = ? FOR UPDATE');
                $roomStmt->execute([(int)$values['room_id']]);
                $room = $roomStmt->fetch(PDO::FETCH_ASSOC);

                if (!$room) {
                    throw new RuntimeException('That room no longer exists.');
                }
                if ($room['status'] === 'maintenance') {
                    throw new RuntimeException('That room is under maintenance.');
                }

                $studentStmt = $pdo->prepare('SELECT id FROM students WHERE student_no = ?');
                $studentStmt->execute([$values['student_no']]);
                $studentId = (int)$studentStmt->fetchColumn();

                if (!$studentId) {
                    $newStudent = $pdo->prepare('INSERT INTO students (student_no, full_name, email) VALUES (?, ?, ?)');
                    $newStudent->execute([$values['student_no'], $values['full_name'], $values['email']]);
                    $studentId = (int)$pdo->lastInsertId();
                }

                $overlapStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM reservations
                     WHERE room_id = ?
                       AND status NOT IN ('cancelled', 'declined')
                       AND check_in < ? AND check_out > ?"
                );
                $overlapStmt->execute([(int)$values['room_id'], $values['check_out'], $values['check_in']]);
                $booked = (int)$overlapStmt->fetchColumn();

                if ($booked >= (int)$room['capacity']) {
                    throw new RuntimeException('That room is already full for the selected dates.');
                }

                $insert = $pdo->prepare(
                    "INSERT INTO reservations (student_id, room_id, check_in, check_out, status)
                     VALUES (?, ?, ?, ?, 'pending')"
                );
                $insert->execute([$studentId, (int)$values['room_id'], $values['check_in'], $values['check_out']]);

                $pdo->commit();
                $_SESSION['reserve_success'] = 'Reservation submitted. An admin will review it shortly.';
                header('Location: reserve.php');
                exit;
            } catch (RuntimeException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $e->getMessage();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Reservation insert failed: ' . $e->getMessage());
                $error = 'Could not submit the reservation. Please try again.';
            }
        }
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
            <li><a href="rooms.php"   class="nav-link" data-i18n="nav.rooms">Rooms</a></li>
            <li><a href="reserve.php" class="nav-link active" data-i18n="nav.reserve">Reserve</a></li>
            <li><a href="contact.php" class="nav-link" data-i18n="nav.contact">Contact</a></li>
        </ul>

        <!-- Language Changer -->
        <div class="lang-switcher" id="langSwitcher">
            <button class="lang-btn" id="langBtn" aria-haspopup="true" aria-expanded="false">
                <span class="lang-flag" id="langFlag">🌐</span>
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

    <!-- ===================== RESERVE ===================== -->
    <main>
        <section id="reserve" class="section">
            <div class="container">
                <h2 class="section-title"><span data-i18n="reserve.title">Make a </span><span class="text-accent">Reservation</span></h2>

                <?php if ($success): ?>
                    <div class="form-message ok"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="form-message err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($dbError): ?>
                    <div class="form-message err"><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
                <?php else: ?>
                    <form method="POST" action="reserve.php" class="reserve-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="full_name">Full name</label>
                                <input type="text" id="full_name" name="full_name" maxlength="100" required
                                       value="<?= htmlspecialchars($values['full_name'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="form-group">
                                <label for="student_no">Student number</label>
                                <input type="text" id="student_no" name="student_no" maxlength="20" required
                                       value="<?= htmlspecialchars($values['student_no'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" maxlength="100" required
                                   value="<?= htmlspecialchars($values['email'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="room_id">Room</label>
                                <select id="room_id" name="room_id" required>
                                    <option value="">Choose a room</option>
                                    <?php foreach ($rooms as $room): ?>
                                        <?php if ($room['status'] === 'maintenance') { continue; } ?>
                                        <option value="<?= (int)$room['id'] ?>" <?= (int)$values['room_id'] === (int)$room['id'] ? 'selected' : '' ?>>
                                            Room <?= htmlspecialchars((string)$room['room_no'], ENT_QUOTES, 'UTF-8') ?> &mdash; <?= (int)$room['capacity'] ?> beds
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="check_in">Check-in</label>
                                <input type="date" id="check_in" name="check_in" min="<?= date('Y-m-d') ?>" required
                                       value="<?= htmlspecialchars($values['check_in'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="check_out">Check-out</label>
                            <input type="date" id="check_out" name="check_out" min="<?= date('Y-m-d') ?>" required
                                   value="<?= htmlspecialchars($values['check_out'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <button type="submit" class="btn btn-primary">Submit reservation</button>
                    </form>
                <?php endif; ?>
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

                'reserve.title': 'Make a ',

                'footer.rights': 'All rights reserved.',
            },

            tl: {
                'nav.home':    'Tahanan',
                'nav.rooms':   'Mga Silid',
                'nav.reserve': 'Magreserba',
                'nav.contact': 'Makipag-ugnayan',
                'nav.bookNow': 'Mag-book Na',

                'reserve.title': 'Gumawa ng ',

                'footer.rights': 'Lahat ng karapatan ay nakalaan.',
            },

            cbk: {
                'nav.home':    'Casa',
                'nav.rooms':   'Mga Cuarto',
                'nav.reserve': 'Reservar',
                'nav.contact': 'Contacto',
                'nav.bookNow': 'Reservar Ya',

                'reserve.title': 'Hace una ',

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
            document.getElementById('langFlag').textContent  = langMeta[lang].flag;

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
    </script>

</body>
</html>
