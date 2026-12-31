<?php
// FundPeer landing page.
session_start();
$loginError = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FundPeer | Community Lending</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="home_page">
    <!-- Menu section -->
    <header class="site_header">
        <nav class="site_nav" aria-label="Main navigation">
            <a class="brand" href="index.php"><span class="brand_mark">F</span><span>FundPeer</span></a>
            <ul class="nav_link">
                <li><a class="active" href="index.php">Home</a></li>
                <li><a id="admins-menu" href="#admins">Admins</a></li>
            </ul>
            <a class="nav_signin" href="#signin">Sign in <span aria-hidden="true">→</span></a>
        </nav>
    </header>

    <main class="landing_main">
        <section class="hero_copy">
            <p class="eyebrow"><span class="status_dot"></span> COMMUNITY LENDING PLATFORM</p>
            <h1>Good ideas deserve<br><span>good people.</span></h1>
            <p class="hero_description">A clear, connected way to bring borrowers and lenders together. Track applications, funding, and repayments in one trusted place.</p>
            <div class="hero_actions">
                <a class="primary_action" href="#signin">Get started <span aria-hidden="true">→</span></a>
                <a class="text_action" href="#lenders">Explore lending</a>
            </div>
            <div class="trust_note"><span aria-hidden="true">✳</span> Built for people. Backed by transparency.</div>
        </section>

        <section class="data_panel" aria-label="FundPeer platform overview">
            <div class="panel_topline">
                <div><span class="panel_icon">▦</span><span class="panel_title">fundpeer_overview</span></div>
                <span class="live_badge"><span class="status_dot"></span> LIVE</span>
            </div>
            <div class="panel_subtitle">A better view of community finance</div>
            <div class="metric_grid">
                <article class="metric_card"><span class="metric_label">APPLICATIONS</span><strong>Simple</strong><span class="metric_detail">Apply and follow progress</span></article>
                <article class="metric_card"><span class="metric_label">FUNDING</span><strong>Connected</strong><span class="metric_detail">Meet approved opportunities</span></article>
                <article class="metric_card"><span class="metric_label">REPAYMENTS</span><strong>On track</strong><span class="metric_detail">Keep schedules in view</span></article>
                <article class="metric_card metric_card_accent"><span class="metric_label">ACCOUNT</span><strong>One place</strong><span class="metric_detail">Your activity, clearly organized</span></article>
            </div>
            <div class="panel_footer"><span><i class="status_dot"></i> All systems operational</span><span>FundPeer / 01</span></div>
        </section>

        <section class="signin_card" id="admins" aria-labelledby="admins-title" hidden>
            <div class="signin_intro"><span class="signin_icon" aria-hidden="true">⌂</span><div><h2 id="admins-title">Admins</h2><p>Administrator contact information.</p></div></div>
            <?php
            require_once __DIR__ . '/DBconnect.php';
            $admins = $conn->query('SELECT `ID`, `email`, `phone` FROM `Admin` ORDER BY `ID`');
            ?>
            <?php if (!$admins): ?>
                <p role="alert">Could not load administrator information.</p>
            <?php else: ?>
                <div class="table_wrap"><table>
                    <thead><tr><th scope="col">ID</th><th scope="col">Email</th><th scope="col">Phone</th></tr></thead>
                    <tbody>
                    <?php if ($admins->num_rows === 0): ?>
                        <tr><td colspan="3">No administrators found.</td></tr>
                    <?php else: ?>
                        <?php while ($admin = $admins->fetch_assoc()): ?>
                            <tr><td><?php echo (int) $admin['ID']; ?></td><td><?php echo htmlspecialchars($admin['email'], ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo htmlspecialchars($admin['phone'], ENT_QUOTES, 'UTF-8'); ?></td></tr>
                        <?php endwhile; ?>
                    <?php endif; ?>
                    </tbody>
                </table></div>
                <?php $admins->free(); ?>
            <?php endif; ?>
            <?php $conn->close(); ?>
        </section>

        <section class="signin_card" id="signin" aria-labelledby="signin-title">
            <div class="signin_intro"><span class="signin_icon">↗</span><div><h2 id="signin-title">Welcome back</h2><p>Sign in to continue to FundPeer.</p></div></div>
            <?php if ($loginError !== ''): ?>
                <p role="alert"><?php echo htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <form class="login_form" action="login.php" method="post">
                <label for="account_type">Account type</label>
                <select id="account_type" name="account_type" required>
                    <option value="user">End user</option>
                    <option value="admin">Administrator</option>
                </select>
                <label for="user_id">User ID</label>
                <input id="user_id" name="user_id" type="number" inputmode="numeric" step="1" min="1" placeholder="Your user ID" autocomplete="username" required>
                <label for="password">Password</label>
                <div class="password_field">
                    <input id="password" name="password" type="password" placeholder="Your password" autocomplete="current-password" required>
                    <button type="button" id="toggle-password" aria-controls="password" aria-pressed="false">Show</button>
                </div>
                <button class="signin_button" type="submit">Sign in <span aria-hidden="true">→</span></button>
            </form>
            <p class="signup_prompt">New to FundPeer? <a href="signup.php">Create an account</a></p>
            <p class="signup_prompt"><a href="recover.php">Forgot password or user ID?</a></p>
        </section>
    </main>
    <script>
        const passwordField = document.getElementById('password');
        const passwordToggle = document.getElementById('toggle-password');
        passwordToggle.addEventListener('click', () => {
            const show = passwordField.type === 'password';
            passwordField.type = show ? 'text' : 'password';
            passwordToggle.textContent = show ? 'Hide' : 'Show';
            passwordToggle.setAttribute('aria-pressed', String(show));
        });
        const adminsSection = document.getElementById('admins');
        const adminsMenu = document.getElementById('admins-menu');
        const signinSection = document.getElementById('signin');
        const showAdmins = () => {
            adminsSection.hidden = false;
            signinSection.hidden = true;
        };
        adminsMenu.addEventListener('click', showAdmins);
        if (window.location.hash === '#admins') showAdmins();
    </script>
</body>
</html>
