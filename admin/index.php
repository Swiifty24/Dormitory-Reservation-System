<?php
session_start();

// Protect this page — must be logged in
if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit;
}

$adminUser = htmlspecialchars($_SESSION['admin_user'] ?? 'Admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emvy Dorm — Admin Dashboard</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --primary:      #16111C;
            --primary-dark: #C2185B;
            --bg:           #ffd1dc;
            --bg-alt:       #FAF8F9;
            --surface:      #ffffff;
            --text:         #1e293b;
            --text-muted:   #64748b;
            --border:       #e8e4e6;
            --radius:       12px;
            --shadow:       0 4px 24px rgba(0,0,0,.06);
            --nav-h:        68px;
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: var(--bg-alt);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* ─── Navbar ─── */
        .navbar {
            height: var(--nav-h);
            background: rgba(255, 255, 255, 0.55);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.35);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 2rem;
        }
        .nav-brand {
            font-size: 1.25rem;
            font-weight: 900;
            letter-spacing: .04em;
            color: var(--primary-dark);
            text-decoration: none;
        }
        .nav-right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .nav-user {
            font-size: .88rem;
            color: var(--text-muted);
            font-weight: 500;
        }
        .nav-user strong {
            color: var(--text);
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .4rem;
            min-height: 40px;
            padding: .5rem 1.2rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: .88rem;
            font-family: inherit;
            cursor: pointer;
            transition: all .2s;
            border: 2px solid transparent;
            text-decoration: none;
        }
        .btn-primary {
            background: var(--primary);
            color: #fff;
        }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-outline {
            background: transparent;
            color: var(--primary);
            border-color: var(--primary);
        }
        .btn-outline:hover { background: var(--primary); color: #fff; }
        .btn-danger-outline {
            background: transparent;
            color: #b91c1c;
            border-color: #fecaca;
        }
        .btn-danger-outline:hover {
            background: #b91c1c;
            color: #fff;
            border-color: #b91c1c;
        }
        .btn svg {
            width: 16px;
            height: 16px;
        }

        /* ─── Main Content ─── */
        .main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }

        .welcome-card {
            text-align: center;
            max-width: 520px;
            width: 100%;
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(194, 24, 91, 0.12);
            border-radius: 24px;
            padding: 3rem 2.5rem;
            box-shadow: 0 14px 40px rgba(61, 43, 58, .09);
        }

        .welcome-emoji {
            font-size: 3rem;
            margin-bottom: 1rem;
        }

        .welcome-card h1 {
            font-family: 'Fraunces', serif;
            font-size: clamp(1.5rem, 3vw, 2rem);
            font-weight: 700;
            color: var(--primary);
            margin-bottom: .5rem;
        }
        .welcome-card h1 span {
            color: var(--primary-dark);
        }

        .welcome-card p {
            color: var(--text-muted);
            font-size: 1rem;
            margin-bottom: 2rem;
            max-width: 380px;
            margin-left: auto;
            margin-right: auto;
        }

        .welcome-actions {
            display: flex;
            gap: .75rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        /* ─── Footer ─── */
        .footer {
            text-align: center;
            padding: 1.5rem 2rem;
            font-size: .82rem;
            color: var(--text-muted);
            border-top: 1px solid var(--border);
        }
        .footer a {
            color: var(--primary-dark);
            text-decoration: none;
            font-weight: 600;
        }
    </style>
</head>
<body>

    <nav class="navbar">
        <a href="index.php" class="nav-brand">EMVY</a>
        <div class="nav-right">
            <span class="nav-user">Logged in as <strong><?= $adminUser ?></strong></span>
            <a href="logout.php" class="btn btn-danger-outline">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                    <polyline points="16 17 21 12 16 7"/>
                    <line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
                Logout
            </a>
        </div>
    </nav>

    <main class="main">
        <div class="welcome-card">
            <div class="welcome-emoji">👋</div>
            <h1>Welcome to the <span>Admin Page</span></h1>
            <p>You are now signed in to the Emvy Dorm admin panel. Use this dashboard to manage your dormitory.</p>
            <div class="welcome-actions">
                <a href="../index.php" class="btn btn-outline">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>
                    </svg>
                    Back to Website
                </a>
            </div>
        </div>
    </main>

    <footer class="footer">
        &copy; <?= date('Y') ?> <a href="../index.php">Emvy Dormitory</a>. All rights reserved.
    </footer>

</body>
</html>
