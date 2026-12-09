<?php
function auth_ui_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * Returns a data-i18n attribute for a text element, or '' when no key is given.
 */
function auth_i18n_attr(array $keys, string $name): string
{
    if (empty($keys[$name])) {
        return '';
    }
    return ' data-i18n="' . auth_ui_escape($keys[$name]) . '"';
}

/**
 * Opens the shared auth page shell (header, hero, card).
 * $keys maps 'eyebrow' | 'heading' | 'description' to translation keys (see auth_ui_script()).
 * Pass $navLabel/$navHref only when an extra action link is wanted in the header.
 */
function auth_page_start(
    string $title,
    string $eyebrow,
    string $heading,
    string $description,
    string $icon = 'fa-user-shield',
    ?string $navLabel = null,
    ?string $navHref = null,
    array $keys = []
): void {
    ?>
    <!DOCTYPE html>
    <html lang="en" data-lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="theme-color" content="#073b2c">
        <title><?php echo auth_ui_escape($title); ?> | Mutya Rice Mill</title>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;700;800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
        <link rel="stylesheet" href="auth-ui.css">
    </head>
    <body class="auth-page">
        <main class="auth-shell">
            <header class="auth-header">
                <a class="auth-brand" href="../index.php">
                    <img src="../assets/uploads/pfp/Official%20Logo.png" alt="">
                    <span class="auth-brand-divider" aria-hidden="true"></span>
                    <span class="auth-brand-copy">
                        <strong>Mutya Rice Mill</strong>
                        <small>Coco Pandan Premium Rice</small>
                    </span>
                </a>
                <nav class="auth-nav" aria-label="Main navigation">
                    <a class="auth-nav-home" href="../index.php"><i class="fas fa-house" aria-hidden="true"></i> <span data-i18n="nav_home">Home</span></a>
                    <div class="auth-lang" role="group" aria-label="Language">
                        <button type="button" data-lang-btn="en" aria-pressed="true">EN</button>
                        <button type="button" data-lang-btn="tl" aria-pressed="false">TL</button>
                    </div>
                    <?php if ($navLabel !== null && $navHref !== null): ?>
                        <a class="auth-nav-action" href="<?php echo auth_ui_escape($navHref); ?>"><?php echo auth_ui_escape($navLabel); ?></a>
                    <?php endif; ?>
                </nav>
            </header>

            <div class="auth-layout">
                <section class="auth-hero" aria-label="Mutya Rice Mill employee portal">
                    <div class="auth-hero-copy">
                        <p class="auth-hero-eyebrow" data-i18n="hero_eyebrow">MUTYA RICE MILL · EMPLOYEE PORTAL</p>
                        <h1 data-i18n-html="hero_title">Your workday,<br>all in one <span>place.</span></h1>
                        <p class="auth-hero-description" data-i18n="hero_desc">Attendance, payroll, schedules, and employee services—organized in one secure portal.</p>
                        <ul class="auth-features">
                            <li><i class="fas fa-fingerprint" aria-hidden="true"></i><span><strong data-i18n="f1_t">Check your attendance</strong><small data-i18n="f1_d">See your time-in, time-out, and attendance records.</small></span></li>
                            <li><i class="fas fa-money-check-dollar" aria-hidden="true"></i><span><strong data-i18n="f2_t">View payroll &amp; payslips</strong><small data-i18n="f2_d">Find your payroll details and payslips in one place.</small></span></li>
                            <li><i class="fas fa-users" aria-hidden="true"></i><span><strong data-i18n="f3_t">Manage your work</strong><small data-i18n="f3_d">Keep up with schedules, leave requests, and employee information.</small></span></li>
                        </ul>
                    </div>
                </section>

                <section class="auth-content" aria-labelledby="auth-title">
                    <div class="auth-card">
                        <div class="auth-card-icon"><i class="fas <?php echo auth_ui_escape($icon); ?>" aria-hidden="true"></i></div>
                        <p class="auth-eyebrow"<?php echo auth_i18n_attr($keys, 'eyebrow'); ?>><?php echo auth_ui_escape($eyebrow); ?></p>
                        <h2 id="auth-title"<?php echo auth_i18n_attr($keys, 'heading'); ?>><?php echo auth_ui_escape($heading); ?></h2>
                        <p class="auth-description"<?php echo auth_i18n_attr($keys, 'description'); ?>><?php echo auth_ui_escape($description); ?></p>
    <?php
}

/**
 * Closes the shared auth page shell and outputs the language script.
 */
function auth_page_end(): void
{
    ?>
                    </div>
                    <footer class="auth-footer">
                        <i class="fas fa-shield-halved" aria-hidden="true"></i>
                        <span data-i18n="footer_secure">Secure employee access</span>
                        <span aria-hidden="true">·</span>
                        <span>&copy; 2026 Mutya Rice Mill</span>
                    </footer>
                </section>
            </div>
        </main>
        <?php auth_ui_script(); ?>
    </body>
    </html>
    <?php
}

/**
 * EN / TL language toggle. Choice is remembered in localStorage.
 * Any element with data-i18n (text), data-i18n-html (HTML) or data-i18n-ph (placeholder)
 * is translated when the key exists in the dictionary below.
 */
function auth_ui_script(): void
{
    ?>
    <script>
    (function () {
        var STORAGE_KEY = 'mutya-auth-lang';
        var dict = {
            en: {
                nav_home: 'Home',
                hero_eyebrow: 'MUTYA RICE MILL · EMPLOYEE PORTAL',
                hero_title: 'Your workday,<br>all in one <span>place.</span>',
                hero_desc: 'Attendance, payroll, schedules, and employee services—organized in one secure portal.',
                f1_t: 'Check your attendance',
                f1_d: 'See your time-in, time-out, and attendance records.',
                f2_t: 'View payroll & payslips',
                f2_d: 'Find your payroll details and payslips in one place.',
                f3_t: 'Manage your work',
                f3_d: 'Keep up with schedules, leave requests, and employee information.',
                footer_secure: 'Secure employee access',
                login_eyebrow: 'Welcome back',
                login_heading: 'Sign in to your account',
                login_desc: 'Enter your email or username and password to continue.',
                label_identifier: 'Email or username',
                ph_identifier: 'Enter your email or username',
                label_password: 'Password',
                ph_password: 'Enter your password',
                forgot: 'Forgot password?',
                btn_signin: 'Sign in',
                login_note: 'Accounts are created by the administrator. Your first sign-in needs a one-time code sent to your email.'
            },
            tl: {
                nav_home: 'Home',
                hero_eyebrow: 'MUTYA RICE MILL · PORTAL NG EMPLOYEE',
                hero_title: 'Ang trabaho mo,<br>nasa <span>iisang lugar.</span>',
                hero_desc: 'Attendance, payroll, schedule, at serbisyo ng empleyado—nasa iisang ligtas na portal.',
                f1_t: 'Tingnan ang attendance',
                f1_d: 'Makita ang time-in, time-out, at mga record ng attendance mo.',
                f2_t: 'Tingnan ang payroll at payslip',
                f2_d: 'Hanapin ang detalye ng sahod at payslip mo sa iisang lugar.',
                f3_t: 'Pamahalaan ang trabaho',
                f3_d: 'Subaybayan ang schedule, leave request, at impormasyon ng empleyado.',
                footer_secure: 'Ligtas na access ng empleyado',
                login_eyebrow: 'Maligayang pagbabalik',
                login_heading: 'Mag-sign in sa iyong account',
                login_desc: 'Ilagay ang email o username at password para magpatuloy.',
                label_identifier: 'Email o username',
                ph_identifier: 'Ilagay ang email o username',
                label_password: 'Password',
                ph_password: 'Ilagay ang password',
                forgot: 'Nakalimutan ang password?',
                btn_signin: 'Mag-sign in',
                login_note: 'Ang admin ang gumagawa ng account. Sa unang sign-in, kailangan ang one-time code na ipapadala sa email mo.'
            }
        };

        function currentLang() {
            var saved = null;
            try { saved = localStorage.getItem(STORAGE_KEY); } catch (e) {}
            return saved === 'tl' ? 'tl' : 'en';
        }

        function applyLang(lang) {
            var strings = dict[lang] || dict.en;
            document.documentElement.lang = lang;
            document.documentElement.setAttribute('data-lang', lang);

            document.querySelectorAll('[data-i18n]').forEach(function (el) {
                var key = el.getAttribute('data-i18n');
                if (strings[key] !== undefined) el.textContent = strings[key];
            });
            document.querySelectorAll('[data-i18n-html]').forEach(function (el) {
                var key = el.getAttribute('data-i18n-html');
                if (strings[key] !== undefined) el.innerHTML = strings[key];
            });
            document.querySelectorAll('[data-i18n-ph]').forEach(function (el) {
                var key = el.getAttribute('data-i18n-ph');
                if (strings[key] !== undefined) el.setAttribute('placeholder', strings[key]);
            });
            document.querySelectorAll('[data-lang-btn]').forEach(function (btn) {
                btn.setAttribute('aria-pressed', btn.getAttribute('data-lang-btn') === lang ? 'true' : 'false');
            });
        }

        document.querySelectorAll('[data-lang-btn]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var lang = btn.getAttribute('data-lang-btn');
                try { localStorage.setItem(STORAGE_KEY, lang); } catch (e) {}
                applyLang(lang);
            });
        });

        applyLang(currentLang());
    })();
    </script>
    <?php
}
?>
