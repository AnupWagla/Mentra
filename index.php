<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Mentra is a centralized platform for students and supervisors to manage projects, track progress, and collaborate efficiently.">
    <title>Mentra - Project Supervision & Tracking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
</head>
<body>
    <nav class="navbar">
        <a class="logo" href="index.php">
            <img src="images/logo.png" alt="Mentra logo">
            <span class="logo-text">Mentra</span>
        </a>
        <div class="nav-links">
            <a href="#features" class="nav-link">Features</a>
            <a href="#get-started" class="nav-link">Get Started</a>
        </div>
        <div class="nav-actions">
            <a href="account/login.php" class="btn btn-ghost">Log in</a>
            <a href="account/register.php" class="btn btn-primary">Sign up</a>
        </div>
    </nav>

    <main>
        <section class="hero">
            <div class="hero-inner">
                <p class="eyebrow">Project supervision, simplified</p>
                <h1>Manage academic projects with <span class="highlight">clarity.</span></h1>
                <p class="hero-sub">Mentra brings students and supervisors together in one place to plan work, track milestones, and share feedback without the chaos.</p>
                <div class="hero-actions">
                    <a href="account/register.php" class="btn btn-primary btn-lg">Get started</a>
                    <a href="account/login.php" class="btn btn-outline btn-lg">I have an account</a>
                </div>
                <div class="hero-meta">
                    <span><i class="ti ti-circle-check"></i>Built for students & supervisors</span>
                    <span><i class="ti ti-circle-check"></i>Track every milestone</span>
                    <span><i class="ti ti-circle-check"></i>Clear, timely feedback</span>
                </div>
            </div>
        </section>

        <section class="features" id="features">
            <div class="section-head">
                <p class="eyebrow">Why Mentra</p>
                <h2>Everything your project needs, in one place.</h2>
                <p class="section-sub">A focused workspace designed around how academic projects actually run.</p>
            </div>
            <div class="feature-grid">
                <div class="feature-card">
                    <div class="feature-icon"><i class="ti ti-layout-dashboard"></i></div>
                    <h3>Centralized workspace</h3>
                    <p>Keep project details, documents, and updates organized in a single, easy-to-navigate hub.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon"><i class="ti ti-chart-line"></i></div>
                    <h3>Progress tracking</h3>
                    <p>Monitor milestones at a glance so students and supervisors always know what's next.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon"><i class="ti ti-messages"></i></div>
                    <h3>Direct feedback</h3>
                    <p>Share comments and guidance in context, keeping communication clear and actionable.</p>
                </div>
            </div>
        </section>

        <section class="cta-band" id="get-started">
            <div class="cta-inner">
                <div class="cta-copy">
                    <p class="eyebrow">Get started</p>
                    <h2>Ready to bring order to your project?</h2>
                    <p>Create an account in minutes and start tracking your work with your supervisor.</p>
                </div>
                <div class="cta-cards">
                    <a href="account/register.php" class="cta-card">
                        <div class="cta-card-icon"><i class="ti ti-user-plus"></i></div>
                        <div>
                            <h3>New here?</h3>
                            <p>Create your student account and get started.</p>
                        </div>
                        <span class="cta-card-arrow"><i class="ti ti-arrow-right"></i></span>
                    </a>
                    <a href="account/login.php" class="cta-card">
                        <div class="cta-card-icon"><i class="ti ti-login"></i></div>
                        <div>
                            <h3>Already registered?</h3>
                            <p>Log in to pick up where you left off.</p>
                        </div>
                        <span class="cta-card-arrow"><i class="ti ti-arrow-right"></i></span>
                    </a>
                </div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="footer-inner">
            <div class="footer-brand">
                <img src="images/logo.png" alt="Mentra logo" class="footer-logo">
                <span>Mentra</span>
            </div>
            <p class="footer-copy">&copy; 2026 Mentra. Project supervision & tracking system.</p>
        </div>
    </footer>
</body>
</html>
