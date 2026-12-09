<!DOCTYPE html>
<html lang="fil" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description"
        content="Mutya Rice Mill offers premium, authentic Coco Pandan rice straight from San Isidro, Nueva Ecija. Experience pure, fresh grains milled with precision.">
    <title>Mutya Rice Mill | Premium Coco Pandan Rice</title>

    <!-- Added Favicon -->
    <link rel="icon" type="image/png" href="assets/uploads/pfp/Official Logo.png">

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;700;800&display=swap');

        :root {
            --emerald-900: #166534;
            --emerald-800: #175529;
        }

        body {  
            font-family: 'Plus Jakarta Sans', sans-serif;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        /* Glassmorphism Effect */
        .glass {
            background: rgba(255, 255, 255, 0.03);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        /* Hero Text Gradient */
        .text-gradient {
            background: linear-gradient(to right, #ffffff, #e5c131);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        /* Responsive Container */
        .container-tight {
            max-width: 1280px;
            margin-left: auto;
            margin-right: auto;
            padding-left: 1.5rem;
            padding-right: 1.5rem;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        ::-webkit-scrollbar-thumb {
            background: #166534;
            border-radius: 10px;
        }

        /* Scroll Animations */
        .fade-in-up {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 0.8s ease-out, transform 0.8s ease-out;
        }

        .fade-in-up.show {
            opacity: 1;
            transform: translateY(0);
        }

        .delay-100 {
            transition-delay: 100ms;
        }

        .delay-200 {
            transition-delay: 200ms;
        }

        .delay-300 {
            transition-delay: 300ms;
        }

        /* ===== Modern Navbar (2026) ===== */
        :root { --nav-h: 72px; }
        @media (min-width: 768px) { :root { --nav-h: 84px; } }

        .site-nav {
            position: sticky;
            top: 0;
            z-index: 100;
            color: #fff;
            left: 0;
            right: 0;
            width: 100%;
            isolation: isolate;
            /* Solid background so page content never shows through the bar */
            background-color: #064e3b;
            background-image: linear-gradient(135deg, #065f46 0%, #053b2e 100%);
            border-bottom: 1px solid rgba(255, 255, 255, .08);
            box-shadow: 0 1px 0 rgba(0, 0, 0, .2);
            transition: box-shadow .3s ease;
        }
        .site-nav.is-scrolled {
            box-shadow: 0 12px 32px -12px rgba(2, 44, 34, .65);
        }

        .nav-inner {
            height: var(--nav-h);
            transition: height .3s ease;
        }
        .site-nav.is-scrolled .nav-inner { height: calc(var(--nav-h) - 12px); }

        .brand-logo img {
            height: 44px;
            width: auto;
            transition: height .3s ease, transform .3s ease;
        }
        @media (min-width: 768px) { .brand-logo img { height: 56px; } }
        .site-nav.is-scrolled .brand-logo img { height: 38px; }
        @media (min-width: 768px) { .site-nav.is-scrolled .brand-logo img { height: 46px; } }
        .brand:hover .brand-logo img { transform: scale(1.06) rotate(-2deg); }

        .brand-name {
            font-weight: 800;
            font-size: 16px;
            letter-spacing: -.01em;
            white-space: nowrap;
        }
        @media (min-width: 640px) { .brand-name { font-size: 18px; } }
        @media (min-width: 1280px) { .brand-name { font-size: 20px; } }

        .brand-tag {
            margin-top: 4px;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .2em;
            text-transform: uppercase;
            color: #facc15;
            white-space: nowrap;
        }
        @media (max-width: 379px) { .brand-tag { display: none; } }

        .nav-link {
            position: relative;
            padding: .55rem .8rem;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, .85);
            transition: color .2s ease, background-color .2s ease;
        }
        .nav-link:hover { color: #fff; background: rgba(255, 255, 255, .08); }
        .nav-link.is-active { color: #facc15; }
        .nav-link::after {
            content: "";
            position: absolute;
            left: 50%;
            bottom: 2px;
            width: 0;
            height: 2px;
            border-radius: 2px;
            background: #facc15;
            transform: translateX(-50%);
            transition: width .25s ease;
        }
        .nav-link.is-active::after,
        .nav-link:hover::after { width: 18px; }

        .portal-btn {
            align-items: center;
            gap: .5rem;
            padding: .7rem 1.15rem;
            border-radius: 14px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: #064e3b;
            background: linear-gradient(135deg, #fde047, #facc15);
            box-shadow: 0 10px 24px -10px rgba(250, 204, 21, .7);
            transition: transform .2s ease, box-shadow .2s ease, filter .2s ease;
        }
        .portal-btn:hover { transform: translateY(-1px); filter: brightness(1.05); box-shadow: 0 14px 28px -10px rgba(250, 204, 21, .8); }
        .portal-btn:active { transform: scale(.97); }

        .nav-toggle {
            position: relative;
            width: 44px;
            height: 44px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 5px;
            border-radius: 12px;
            background: rgba(255, 255, 255, .08);
            border: 1px solid rgba(255, 255, 255, .12);
            transition: background-color .2s ease;
        }
        .nav-toggle:hover { background: rgba(255, 255, 255, .14); }
        .nav-toggle span {
            display: block;
            width: 20px;
            height: 2px;
            border-radius: 2px;
            background: #fff;
            transition: transform .3s ease, opacity .2s ease;
        }
        .nav-toggle[aria-expanded="true"] span:nth-child(1) { transform: translateY(7px) rotate(45deg); }
        .nav-toggle[aria-expanded="true"] span:nth-child(2) { opacity: 0; }
        .nav-toggle[aria-expanded="true"] span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }

        /* Mobile drawer: animates height via grid rows */
        .mobile-menu {
            display: grid;
            grid-template-rows: 0fr;
            opacity: 0;
            transition: grid-template-rows .35s ease, opacity .25s ease;
        }
        .mobile-menu.is-open { grid-template-rows: 1fr; opacity: 1; }
        .mobile-menu > .mobile-menu-inner {
            min-height: 0;
            overflow: hidden;
            background: rgba(2, 44, 34, .98);
            border-top: 1px solid rgba(255, 255, 255, .08);
        }
        .mobile-menu-panel {
            max-height: calc(100vh - var(--nav-h));
            overflow-y: auto;
            padding: .75rem 1rem 1.25rem;
        }
        @media (min-width: 640px) { .mobile-menu-panel { padding: .75rem 1.5rem 1.5rem; } }

        .mobile-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            padding: .9rem 1rem;
            border-radius: 14px;
            font-size: 15px;
            font-weight: 700;
            color: rgba(255, 255, 255, .92);
            transition: background-color .2s ease, color .2s ease;
        }
        .mobile-link i { width: 20px; text-align: center; color: rgba(255, 255, 255, .45); }
        .mobile-link:hover { background: rgba(255, 255, 255, .06); }
        .mobile-link.is-active { color: #facc15; background: rgba(250, 204, 21, .08); }
        .mobile-link.is-active i { color: #facc15; }

        .mobile-portal {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            margin-top: .75rem;
            padding: 1rem;
            border-radius: 14px;
            font-weight: 800;
            font-size: 14px;
            color: #064e3b;
            background: linear-gradient(135deg, #fde047, #facc15);
        }

        .mobile-menu.is-open .mobile-link,
        .mobile-menu.is-open .mobile-portal {
            animation: navItemIn .4s ease both;
        }
        .mobile-menu.is-open .mobile-link:nth-child(2) { animation-delay: .04s; }
        .mobile-menu.is-open .mobile-link:nth-child(3) { animation-delay: .08s; }
        .mobile-menu.is-open .mobile-link:nth-child(4) { animation-delay: .12s; }
        .mobile-menu.is-open .mobile-link:nth-child(5) { animation-delay: .16s; }
        .mobile-menu.is-open .mobile-link:nth-child(6) { animation-delay: .2s; }
        .mobile-menu.is-open .mobile-portal { animation-delay: .24s; }
        @keyframes navItemIn {
            from { opacity: 0; transform: translateY(-6px); }
            to   { opacity: 1; transform: none; }
        }

        .site-nav a:focus-visible,
        .site-nav button:focus-visible {
            outline: 2px solid #facc15;
            outline-offset: 3px;
            border-radius: 12px;
        }

        /* ===== Modern Hero (2026) ===== */
        .hero-photo {
            display: block;
            height: auto;
            aspect-ratio: 4 / 5;
        }
        @media (min-width: 640px) { .hero-photo { aspect-ratio: 5 / 4; } }
        @media (min-width: 1024px) {
            .hero { min-height: min(100svh, 980px); }
            /* Fit the photo inside the first screen on any laptop height */
            .hero-photo {
                aspect-ratio: auto;
                height: clamp(320px, calc(100svh - var(--nav-h) - 96px), 680px);
            }
        }
        .hero-title {
            font-size: clamp(2.5rem, 6.2vw, 5.25rem);
            line-height: .95;
            letter-spacing: -.045em;
        }
        .hero-accent {
            background: linear-gradient(100deg, #fef3c7 0%, #facc15 45%, #fbbf24 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
        .hero-eyebrow {
            background: rgba(6, 78, 59, .5);
            border: 1px solid rgba(250, 204, 21, .25);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        .hero-glow {
            position: absolute;
            border-radius: 9999px;
            filter: blur(90px);
            pointer-events: none;
        }
        .hero-glow-1 { width: 520px; height: 520px; top: -160px; left: -140px; background: #16a34a; opacity: .3; }
        .hero-glow-2 { width: 460px; height: 460px; bottom: -180px; right: -120px; background: #facc15; opacity: .12; }
        .hero-grain {
            position: absolute;
            inset: 0;
            opacity: .06;
            background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='160' height='160'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='2' stitchTiles='stitch'/></filter><rect width='100%' height='100%' filter='url(%23n)'/></svg>");
        }

        .hero-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .6rem;
            padding: .85rem 1.4rem;
            border-radius: 14px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: .14em;
            text-transform: uppercase;
            transition: transform .25s ease, box-shadow .25s ease, background-color .25s ease, border-color .25s ease;
        }
        .hero-btn:hover { transform: translateY(-2px); }
        .hero-btn:active { transform: scale(.98); }
        .hero-btn-primary {
            color: #052e16;
            background: linear-gradient(135deg, #fde047, #facc15);
            box-shadow: 0 14px 30px -12px rgba(250, 204, 21, .65);
        }
        .hero-btn-primary:hover { box-shadow: 0 18px 36px -12px rgba(250, 204, 21, .8); }
        .hero-btn-ghost {
            color: #fff;
            background: rgba(255, 255, 255, .05);
            border: 1px solid rgba(255, 255, 255, .18);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        .hero-btn-ghost:hover { background: rgba(255, 255, 255, .12); border-color: rgba(255, 255, 255, .3); }
        @media (min-width: 640px) { .hero-btn { font-size: 13px; } }


        .scroll-mouse {
            width: 22px;
            height: 34px;
            border: 2px solid rgba(255, 255, 255, .3);
            border-radius: 12px;
            display: flex;
            justify-content: center;
            padding-top: 6px;
        }
        .scroll-dot {
            width: 4px;
            height: 7px;
            border-radius: 2px;
            background: #facc15;
            animation: scrollDot 1.8s ease-in-out infinite;
        }
        @keyframes scrollDot {
            0%   { transform: translateY(0); opacity: 1; }
            80%  { transform: translateY(10px); opacity: 0; }
            100% { transform: translateY(10px); opacity: 0; }
        }

        @media (prefers-reduced-motion: reduce) {
            .scroll-dot, .animate-ping { animation: none !important; }
        }

        /* ===== Insights (light) ===== */
        .insight-card {
            padding: 2.5rem;
            border-radius: 2rem;
            background: rgba(255, 255, 255, .05);
            border: 1px solid rgba(250, 204, 21, .18);
            box-shadow: 0 24px 50px -30px rgba(0, 0, 0, .6);
            transition: transform .3s ease, box-shadow .3s ease, border-color .3s ease;
        }
        @media (min-width: 768px) { .insight-card { padding: 3.25rem; } }
        .insight-card:hover { transform: translateY(-4px); border-color: rgba(250, 204, 21, .4); box-shadow: 0 30px 60px -30px rgba(0, 0, 0, .75); }
        .insight-icon {
            width: 60px; height: 60px; flex-shrink: 0;
            display: grid; place-items: center;
            border-radius: 16px; background: #facc15; color: #064e3b; font-size: 1.1rem;
        }
        .insight-title { font-size: 1.25rem; font-weight: 800; letter-spacing: -.01em; color: #fff; }
        @media (min-width: 768px) { .insight-title { font-size: 1.5rem; } }
        .insight-stat {
            margin-top: 1.75rem;
            font-size: clamp(3.5rem, 8vw, 5.5rem);
            font-weight: 900; line-height: 1; letter-spacing: -.04em;
            color: #facc15;
        }
        .insight-stat-label { margin-top: .5rem; font-size: 1.1rem; font-weight: 700; color: #fff; }
        .insight-list { margin-top: 1.5rem; display: grid; gap: .75rem; list-style: none; padding: 0; }
        .insight-list li { display: flex; gap: .75rem; align-items: flex-start; font-size: .95rem; color: #d1fae5; }
        .insight-list i { margin-top: .3rem; color: #facc15; font-size: .75rem; }
        .feature { display: flex; gap: 1rem; align-items: flex-start; }
        .feature-icon {
            width: 48px; height: 48px; flex-shrink: 0;
            display: grid; place-items: center;
            border-radius: 12px; background: rgba(250, 204, 21, .12); color: #facc15;
        }
        .feature-title { font-weight: 800; font-size: 1rem; color: #fff; }
        .feature-desc { margin-top: 2px; font-size: .9rem; line-height: 1.5; color: #a7f3d0; opacity: .8; }

        .faq-item {
            border-radius: 1.25rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            overflow: hidden;
            transition: border-color .3s ease, box-shadow .3s ease, background-color .3s ease;
        }
        .faq-item[open] {
            background: #fff;
            border-color: #86efac;
            box-shadow: 0 16px 36px -22px rgba(6, 78, 59, .35);
        }
        .faq-item summary {
            list-style: none;
            cursor: pointer;
            display: flex; align-items: center; justify-content: space-between; gap: 1rem;
            padding: 1rem 1.15rem;
            font-weight: 800; font-size: .98rem; color: #0f172a;
        }
        @media (min-width: 768px) { .faq-item summary { padding: 1.3rem 1.5rem; font-size: 1.02rem; } }
        .faq-item summary::-webkit-details-marker { display: none; }
        .faq-item summary:focus-visible { outline: 2px solid #facc15; outline-offset: -2px; }
        .faq-icon {
            width: 30px; height: 30px; flex-shrink: 0;
            display: grid; place-items: center;
            border-radius: 999px; background: #dcfce7; color: #166534;
            transition: transform .3s ease, background-color .3s ease, color .3s ease;
        }
        .faq-item[open] .faq-icon { transform: rotate(45deg); background: #166534; color: #fff; }
        .faq-answer { padding: 0 1.15rem 1.1rem; font-size: .95rem; line-height: 1.7; color: #475569; }
        @media (min-width: 768px) { .faq-answer { padding: 0 1.35rem 1.25rem; } }

        /* ===== Modern Footer ===== */
        .site-footer {
            background: linear-gradient(180deg, #052e26 0%, #03241d 100%);
            border-top: 1px solid rgba(250, 204, 21, .25);
        }
        .footer-glow {
            position: absolute;
            top: -160px; right: -120px;
            width: 420px; height: 420px;
            border-radius: 9999px;
            background: #facc15;
            opacity: .08;
            filter: blur(120px);
            pointer-events: none;
        }
        .footer-logo {
            display: grid; place-items: center;
            padding: .4rem;
            border-radius: 14px;
            background: rgba(255, 255, 255, .06);
            border: 1px solid rgba(255, 255, 255, .1);
        }
        .footer-heading {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .2em;
            text-transform: uppercase;
            color: #fde68a;
        }
        .footer-link {
            color: rgba(236, 253, 245, .75);
            font-size: .9rem;
            transition: color .2s ease;
        }
        .footer-link:hover { color: #facc15; }
        .footer-contact { display: flex; align-items: center; gap: .75rem; color: rgba(236, 253, 245, .75); }
        .footer-contact-icon {
            width: 34px; height: 34px; flex-shrink: 0;
            display: grid; place-items: center;
            border-radius: 10px;
            background: rgba(255, 255, 255, .06);
            border: 1px solid rgba(255, 255, 255, .1);
            color: #facc15; font-size: .8rem;
        }
        .footer-social {
            width: 42px; height: 42px;
            display: grid; place-items: center;
            border-radius: 12px;
            color: #fff;
            background: rgba(255, 255, 255, .06);
            border: 1px solid rgba(255, 255, 255, .12);
            transition: background-color .2s ease, color .2s ease, transform .2s ease;
        }
        .footer-social:hover { background: #facc15; color: #052e26; transform: translateY(-2px); }
        .footer-portal {
            display: inline-flex; align-items: center; gap: .6rem;
            padding: .7rem 1rem;
            border-radius: 12px;
            font-size: .85rem; font-weight: 800; color: #052e26;
            background: linear-gradient(135deg, #fde047, #facc15);
            transition: transform .2s ease, box-shadow .2s ease;
        }
        .footer-portal:hover { transform: translateY(-1px); box-shadow: 0 10px 22px -10px rgba(250, 204, 21, .7); }
        .footer-portal:focus-visible, .footer-social:focus-visible, .footer-top:focus-visible, .footer-link:focus-visible {
            outline: 2px solid #facc15; outline-offset: 3px; border-radius: 6px;
        }
        .footer-top {
            display: inline-flex; align-items: center; gap: .5rem;
            font-size: 11px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase;
            color: rgba(236, 253, 245, .75);
            transition: color .2s ease;
        }
        .footer-top:hover { color: #facc15; }

        /* ===== Contact (full section) ===== */
        .contact-section {
            background: linear-gradient(180deg, #ffffff 0%, #f0fdf4 55%, #fffbeb 100%);
        }
        .contact-glow {
            position: absolute;
            width: 480px; height: 480px;
            border-radius: 9999px;
            filter: blur(130px);
            pointer-events: none;
        }
        .contact-glow-a { top: -200px; left: -160px; background: #86efac; opacity: .28; }
        .contact-glow-b { bottom: -220px; right: -160px; background: #fde047; opacity: .24; }
        .contact-eyebrow {
            font-size: 11px; font-weight: 800;
            letter-spacing: .22em; text-transform: uppercase; color: #047857;
        }
        .contact-title {
            margin-top: .9rem;
            font-size: clamp(2.6rem, 5.6vw, 4.6rem);
            font-weight: 800; line-height: 1.02; letter-spacing: -.035em; color: #0f172a;
        }
        .contact-accent {
            background: linear-gradient(100deg, #047857, #16a34a);
            -webkit-background-clip: text; background-clip: text;
            color: transparent;
        }
        .contact-lead { margin-top: 1.5rem; max-width: 34rem; font-size: 1.075rem; line-height: 1.7; color: #64748b; }
        @media (min-width: 640px) { .contact-lead { font-size: 1.15rem; } }

        .contact-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .6rem;
            padding: 1.15rem 1.85rem;
            border-radius: 16px;
            font-size: 13px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase;
            transition: transform .2s ease, box-shadow .2s ease, background-color .2s ease, border-color .2s ease;
        }
        .contact-btn:hover { transform: translateY(-2px); }
        .contact-btn:active { transform: scale(.98); }
        .contact-btn-primary {
            color: #fff; background: #064e3b;
            box-shadow: 0 14px 28px -14px rgba(6, 78, 59, .7);
        }
        .contact-btn-primary i { color: #facc15; font-size: 1.1rem; }
        .contact-btn-primary:hover { background: #065f46; box-shadow: 0 18px 34px -14px rgba(6, 78, 59, .8); }
        .contact-btn-secondary {
            color: #0f172a; background: #fff;
            border: 1px solid #e2e8f0;
        }
        .contact-btn-secondary i { color: #047857; }
        .contact-btn-secondary:hover { border-color: #86efac; background: #f7fee7; }

        .contact-tile {
            display: flex; flex-direction: column; gap: .35rem;
            height: 100%;
            padding: 2.25rem;
            border-radius: 2rem;
            min-height: 230px;
            background: rgba(255, 255, 255, .9);
            border: 1px solid #e2e8f0;
            box-shadow: 0 18px 40px -28px rgba(6, 78, 59, .35);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            transition: transform .25s ease, box-shadow .25s ease, border-color .25s ease;
        }
        a.contact-tile:hover {
            transform: translateY(-4px);
            border-color: #facc15;
            box-shadow: 0 26px 50px -26px rgba(6, 78, 59, .45);
        }
        a.contact-tile:focus-visible { outline: 2px solid #facc15; outline-offset: 3px; }
        .contact-tile-head { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: .75rem; }
        .contact-tile-icon {
            width: 64px; height: 64px; flex-shrink: 0;
            display: grid; place-items: center;
            border-radius: 19px; background: #064e3b; color: #facc15; font-size: 1.15rem;
        }
        .tile-arrow { color: #cbd5e1; font-size: .85rem; transition: color .2s ease, transform .2s ease; }
        a.contact-tile:hover .tile-arrow { color: #047857; transform: translate(2px, -2px); }
        .tile-label { font-size: 11px; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; color: #64748b; }
        .tile-value { font-size: 1.2rem; font-weight: 800; color: #0f172a; white-space: nowrap; }
        .tile-sub { font-size: .95rem; color: #64748b; }

        /* Keep section anchors clear of the sticky navbar */
        section[id], header[id] { scroll-margin-top: var(--nav-h); }

        @media (prefers-reduced-motion: reduce) {
            .site-nav *, .site-nav, .mobile-menu, .mobile-menu * {
                transition: none !important;
                animation: none !important;
            }
        }
    </style>
</head>

<body class="bg-[#F8FAFC] text-slate-900 relative">

    <nav id="siteNav" class="site-nav" aria-label="Main navigation">
        <div class="nav-inner max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-3 sm:gap-6">

            <!-- Brand -->
            <a href="#home" class="brand flex items-center gap-2.5 sm:gap-3 min-w-0 shrink-0" aria-label="Mutya Rice Mill home">
                <span class="brand-logo shrink-0">
                    <img src="assets/uploads/pfp/Official Logo.png" alt="Mutya Rice Mill Logo"
                        class="object-contain transition-transform duration-300">
                </span>
                <span class="flex flex-col leading-none min-w-0">
                    <span class="brand-name">Mutya Rice Mill</span>
                    <span class="brand-tag">Premium Quality</span>
                </span>
            </a>

            <!-- Desktop links -->
            <ul class="hidden lg:flex items-center gap-1 xl:gap-2 list-none m-0 p-0">
                <li><a href="#home" data-nav="home" class="nav-link is-active">Home</a></li>
                <li><a href="#faq" data-nav="faq" class="nav-link">FAQ</a></li>
                <li><a href="#insights" data-nav="insights" class="nav-link">Insights</a></li>
            </ul>

            <!-- Actions -->
            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <a href="auth/login.php" class="portal-btn hidden sm:inline-flex">
                    <i class="fas fa-fingerprint" aria-hidden="true"></i> Portal
                </a>
                <button type="button" id="navToggle" class="nav-toggle lg:hidden" aria-label="Open menu"
                    aria-expanded="false" aria-controls="mobileMenu">
                    <span></span><span></span><span></span>
                </button>
            </div>
        </div>

        <!-- Mobile drawer -->
        <div id="mobileMenu" class="mobile-menu lg:hidden">
            <div class="mobile-menu-inner">
                <div class="mobile-menu-panel">
                    <a href="#home" data-nav="home" class="mobile-link is-active">
                        <span>Home</span><i class="fas fa-house" aria-hidden="true"></i>
                    </a>
                    <a href="#faq" data-nav="faq" class="mobile-link">
                        <span>FAQ</span><i class="fas fa-circle-question" aria-hidden="true"></i>
                    </a>
                    <a href="#insights" data-nav="insights" class="mobile-link">
                        <span>Insights</span><i class="fas fa-chart-line" aria-hidden="true"></i>
                    </a>
                    <a href="auth/login.php" class="mobile-portal">
                        <i class="fas fa-fingerprint" aria-hidden="true"></i> Portal Login
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <header class="hero relative isolate overflow-hidden bg-emerald-950" id="home">
        <!-- Background layers -->
        <div class="absolute inset-0 -z-10" aria-hidden="true">
            <img src="public/assets/img/iconmutya.jpg" alt="" class="w-full h-full object-cover opacity-20">
            <div class="absolute inset-0 bg-gradient-to-b from-emerald-950/40 via-emerald-950/75 to-emerald-950"></div>
            <div class="hero-glow hero-glow-1"></div>
            <div class="hero-glow hero-glow-2"></div>
            <div class="hero-grain"></div>
        </div>

        <div class="container-tight grid grid-cols-1 lg:grid-cols-12 gap-14 lg:gap-14 xl:gap-20 items-center py-16 md:py-20 lg:py-14 lg:min-h-[calc(100svh-var(--nav-h))]" style="max-width: min(1400px, calc(100% - 3rem));">
            <!-- Copy -->
            <div class="min-w-0 lg:col-span-6 text-center lg:text-left">
                <span class="hero-eyebrow fade-in-up inline-flex items-center gap-2.5 rounded-full px-4 py-2 text-[10px] sm:text-xs font-extrabold uppercase tracking-[0.18em] text-yellow-300">
                    <span class="relative flex h-2 w-2" aria-hidden="true">
                        <span class="absolute inline-flex h-full w-full rounded-full bg-yellow-400 opacity-75 animate-ping"></span>
                        <span class="relative inline-flex h-2 w-2 rounded-full bg-yellow-400"></span>
                    </span>
                    Premium Rice Mill
                </span>

                <h1 class="hero-title fade-in-up delay-100 mt-5 font-extrabold text-white">
                    <span class="block">Pure.</span>
                    <span class="block hero-accent">Fresh.</span>
                    <span class="block">Premium.</span>
                </h1>

                <p class="fade-in-up delay-200 mt-5 max-w-md mx-auto lg:mx-0 text-sm sm:text-base leading-relaxed text-emerald-100/75">
                    <span class="text-yellow-300 font-semibold">Coco Pandan rice</span>, milled with precision from San Isidro, Nueva Ecija.
                </p>

                <div class="fade-in-up delay-300 mt-7 flex flex-col sm:flex-row items-stretch sm:items-center justify-center lg:justify-start gap-3">
                    <a href="#insights" class="hero-btn hero-btn-primary group">
                        Read Insights
                        <i class="fas fa-arrow-right text-[10px] transition-transform duration-300 group-hover:translate-x-1" aria-hidden="true"></i>
                    </a>
                    <a href="#contact" class="hero-btn hero-btn-ghost">
                        Get in Touch
                    </a>
                </div>

                <dl class="fade-in-up delay-300 mt-8 inline-grid grid-cols-3 divide-x divide-white/10 rounded-2xl border border-white/10 bg-white/[0.04] backdrop-blur-sm text-center">
                    <div class="px-4 sm:px-6 py-3">
                        <dt class="text-[9px] font-bold uppercase tracking-[0.16em] text-emerald-200/55">Origin</dt>
                        <dd class="mt-0.5 text-xs sm:text-sm font-bold text-white whitespace-nowrap">San Isidro</dd>
                    </div>
                    <div class="px-4 sm:px-6 py-3">
                        <dt class="text-[9px] font-bold uppercase tracking-[0.16em] text-emerald-200/55">Pack</dt>
                        <dd class="mt-0.5 text-xs sm:text-sm font-bold text-white whitespace-nowrap">25 KG</dd>
                    </div>
                    <div class="px-4 sm:px-6 py-3">
                        <dt class="text-[9px] font-bold uppercase tracking-[0.16em] text-emerald-200/55">Variety</dt>
                        <dd class="mt-0.5 text-xs sm:text-sm font-bold text-white whitespace-nowrap">Coco Pandan</dd>
                    </div>
                </dl>
            </div>

            <!-- Visual -->
            <div class="min-w-0 lg:col-span-6 relative fade-in-up delay-200">
                <div class="absolute -inset-8 bg-yellow-400/10 blur-3xl rounded-full" aria-hidden="true"></div>

                <div class="hero-frame relative mx-auto w-full max-w-[420px] sm:max-w-[520px] lg:max-w-none">
                    <div class="relative rounded-[2rem] p-2 sm:p-2.5 bg-white/5 border border-white/10 backdrop-blur-sm shadow-2xl">
                        <img src="public/assets/img/bigas.jpg" alt="Coco Pandan premium rice grains held in a hand"
                            class="hero-photo w-full rounded-[1.5rem] object-cover object-center transition-transform duration-700 hover:scale-[1.02]">
                    </div>
                </div>
            </div>
        </div>

        <a href="#insights" class="hidden md:flex absolute bottom-6 left-1/2 -translate-x-1/2 flex-col items-center gap-2 text-[10px] font-bold uppercase tracking-[0.25em] text-emerald-100/50 hover:text-yellow-300 transition-colors" aria-label="Scroll to insights">
            Scroll
            <span class="scroll-mouse" aria-hidden="true"><span class="scroll-dot"></span></span>
        </a>
    </header>

    <!-- FAQ SECTION -->
    <section id="faq" class="py-20 md:py-28 bg-white">
        <div class="mx-auto max-w-5xl px-6">
            <div class="text-center mb-10 md:mb-12 fade-in-up">
                <p class="text-[11px] font-extrabold uppercase tracking-[0.22em] text-emerald-700">FAQ</p>
                <h2 class="mt-3 text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight text-slate-900">Frequently Asked Questions</h2>
                <p class="mt-4 text-slate-500">Can't find your answer? <a href="https://m.me/100057608283015" target="_blank" rel="noopener" class="font-bold text-emerald-700 hover:underline">Message us on Facebook</a>.</p>
            </div>

            <div class="grid md:grid-cols-2 gap-4 md:gap-5 items-start">
                <details class="faq-item fade-in-up" open>
                    <summary><span>Which rice do you sell?</span><span class="faq-icon" aria-hidden="true"><i class="fas fa-plus text-xs"></i></span></summary>
                    <div class="faq-answer"><p>Our Coco Pandan rice, available in 5 kg, 25 kg, and 50 kg sacks.</p></div>
                </details>
                <details class="faq-item fade-in-up">
                    <summary><span>Where is the mill located?</span><span class="faq-icon" aria-hidden="true"><i class="fas fa-plus text-xs"></i></span></summary>
                    <div class="faq-answer"><p>We are based in San Isidro, Nueva Ecija.</p></div>
                </details>
                <details class="faq-item fade-in-up">
                    <summary><span>How do I place an order?</span><span class="faq-icon" aria-hidden="true"><i class="fas fa-plus text-xs"></i></span></summary>
                    <div class="faq-answer"><p>Message us on Facebook or call <strong>0960 560 9749</strong>, and we will help you choose the right sack size and quantity.</p></div>
                </details>
                <details class="faq-item fade-in-up">
                    <summary><span>Do you accept bulk or wholesale orders?</span><span class="faq-icon" aria-hidden="true"><i class="fas fa-plus text-xs"></i></span></summary>
                    <div class="faq-answer"><p>Yes. The 50 kg sack is our wholesale size, suited for commercial businesses, eateries, and large gatherings.</p></div>
                </details>
                <details class="faq-item fade-in-up">
                    <summary><span>How is your rice processed?</span><span class="faq-icon" aria-hidden="true"><i class="fas fa-plus text-xs"></i></span></summary>
                    <div class="faq-answer"><p>Our rice is milled with precision, and our smart processing helps reduce waste so you get fresh rice.</p></div>
                </details>
                <details class="faq-item fade-in-up">
                    <summary><span>Where can employees check their attendance and payslips?</span><span class="faq-icon" aria-hidden="true"><i class="fas fa-plus text-xs"></i></span></summary>
                    <div class="faq-answer"><p>Employees log in through the <a href="auth/login.php" class="font-bold text-emerald-700 hover:underline">Portal</a> to view their attendance, leave requests, and payslips.</p></div>
                </details>
            </div>
        </div>
    </section>

    <section id="insights" class="relative overflow-hidden bg-gradient-to-b from-[#052e26] to-[#03241d] py-24 md:py-36 text-white">
        <div class="absolute -top-24 -right-24 w-[320px] md:w-[480px] h-[320px] md:h-[480px] bg-yellow-300/30 blur-[120px] rounded-full pointer-events-none" aria-hidden="true"></div>
        <div class="absolute -bottom-24 -left-24 w-[280px] md:w-[400px] h-[280px] md:h-[400px] bg-emerald-300/25 blur-[120px] rounded-full pointer-events-none" aria-hidden="true"></div>
        <div class="container-tight relative z-10" style="max-width: min(1400px, calc(100% - 3rem));">
            <div class="max-w-2xl mx-auto text-center mb-12 md:mb-16 fade-in-up">
                <p class="text-[11px] font-extrabold uppercase tracking-[0.22em] text-yellow-300">Insights</p>
                <h2 class="mt-3 text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight text-white">Powered by Excellence</h2>
                <p class="mt-4 text-emerald-100/70">The people and the system behind every sack we deliver.</p>
            </div>

            <div class="grid md:grid-cols-2 gap-8 md:gap-10">
                <!-- Card 1: People -->
                <article class="insight-card fade-in-up delay-100">
                    <div class="flex items-center gap-4">
                        <span class="insight-icon" aria-hidden="true"><i class="fas fa-users"></i></span>
                        <h3 class="insight-title">Our People</h3>
                    </div>
                    <p class="insight-stat">100+</p>
                    <p class="insight-stat-label">Employees</p>
                    <ul class="insight-list">
                        <li><i class="fas fa-check" aria-hidden="true"></i> Hardworking, organized Filipino team</li>
                        <li><i class="fas fa-check" aria-hidden="true"></i> Working in unison at every stage</li>
                        <li><i class="fas fa-check" aria-hidden="true"></i> Committed to quality rice</li>
                    </ul>
                </article>

                <!-- Card 2: System -->
                <article class="insight-card fade-in-up delay-200">
                    <div class="flex items-center gap-4">
                        <span class="insight-icon" aria-hidden="true"><i class="fas fa-microchip"></i></span>
                        <h3 class="insight-title">What Our System Does</h3>
                    </div>
                    <ul class="mt-8 space-y-7">
                        <li class="feature">
                            <span class="feature-icon" aria-hidden="true"><i class="fas fa-clock"></i></span>
                            <div>
                                <p class="feature-title">Attendance tracking</p>
                                <p class="feature-desc">Employees clock in and out, and every shift is recorded.</p>
                            </div>
                        </li>
                        <li class="feature">
                            <span class="feature-icon" aria-hidden="true"><i class="fas fa-peso-sign"></i></span>
                            <div>
                                <p class="feature-title">Payroll and payslips</p>
                                <p class="feature-desc">Pay is computed from logged hours, with downloadable payslips.</p>
                            </div>
                        </li>
                        <li class="feature">
                            <span class="feature-icon" aria-hidden="true"><i class="fas fa-calendar-check"></i></span>
                            <div>
                                <p class="feature-title">Leave requests</p>
                                <p class="feature-desc">Employees file requests, and HR and admins review them.</p>
                            </div>
                        </li>
                        <li class="feature">
                            <span class="feature-icon" aria-hidden="true"><i class="fas fa-calendar-days"></i></span>
                            <div>
                                <p class="feature-title">Shift scheduling</p>
                                <p class="feature-desc">Work schedules are planned and viewed in one place.</p>
                            </div>
                        </li>
                        <li class="feature">
                            <span class="feature-icon" aria-hidden="true"><i class="fas fa-chart-line"></i></span>
                            <div>
                                <p class="feature-title">Reports</p>
                                <p class="feature-desc">Summaries that help management make decisions.</p>
                            </div>
                        </li>
                    </ul>
                </article>
            </div>
        </div>
    </section>

    <section id="contact" class="contact-section relative overflow-hidden">
        <div class="contact-glow contact-glow-a" aria-hidden="true"></div>
        <div class="contact-glow contact-glow-b" aria-hidden="true"></div>

        <div class="container-tight relative z-10 py-28 md:py-40 grid lg:grid-cols-12 gap-16 lg:gap-20 items-center" style="max-width: min(1400px, calc(100% - 3rem));">
            <!-- Message -->
            <div class="lg:col-span-6 text-center lg:text-left fade-in-up">
                <p class="contact-eyebrow">Contact us</p>
                <h2 class="contact-title">Let's talk about <span class="contact-accent">your rice.</span></h2>
                <p class="contact-lead mx-auto lg:mx-0">
                    Questions, bulk orders, or a visit to our mill in San Isidro? Send us a message and we'll get back to you.
                </p>

                <div class="mt-9 flex flex-col sm:flex-row items-stretch sm:items-center justify-center lg:justify-start gap-3">
                    <a href="https://m.me/100057608283015" target="_blank" rel="noopener" class="contact-btn contact-btn-primary">
                        <i class="fab fa-facebook-messenger" aria-hidden="true"></i>
                        Message on Messenger
                    </a>
                    <a href="tel:+639605609749" class="contact-btn contact-btn-secondary">
                        <i class="fas fa-phone" aria-hidden="true"></i>
                        Call now
                    </a>
                </div>
            </div>

            <!-- Details -->
            <div class="lg:col-span-6 fade-in-up delay-200">
                <ul class="grid grid-cols-1 sm:grid-cols-2 gap-5 md:gap-7">
                    <li>
                        <a href="tel:+639605609749" class="contact-tile">
                            <span class="contact-tile-head">
                                <span class="contact-tile-icon"><i class="fas fa-phone" aria-hidden="true"></i></span>
                                <i class="fas fa-arrow-up-right-from-square tile-arrow" aria-hidden="true"></i>
                            </span>
                            <span class="tile-label">Call us</span>
                            <span class="tile-value">0960 560 9749</span>
                            <span class="tile-sub">Tap to call</span>
                        </a>
                    </li>
                    <li>
                        <div class="contact-tile">
                            <span class="contact-tile-head">
                                <span class="contact-tile-icon"><i class="fas fa-clock" aria-hidden="true"></i></span>
                            </span>
                            <span class="tile-label">Hours</span>
                            <span class="tile-value">Mon–Sat, open 24/7</span>
                        </div>
                    </li>
                    <li>
                        <div class="contact-tile">
                            <span class="contact-tile-head">
                                <span class="contact-tile-icon"><i class="fas fa-location-dot" aria-hidden="true"></i></span>
                            </span>
                            <span class="tile-label">Location</span>
                            <span class="tile-value">San Isidro</span>
                            <span class="tile-sub">Nueva Ecija, Philippines</span>
                        </div>
                    </li>
                    <li>
                        <a href="https://www.facebook.com/profile.php?id=100057608283015" target="_blank" rel="noopener" class="contact-tile">
                            <span class="contact-tile-head">
                                <span class="contact-tile-icon"><i class="fab fa-facebook-f" aria-hidden="true"></i></span>
                                <i class="fas fa-arrow-up-right-from-square tile-arrow" aria-hidden="true"></i>
                            </span>
                            <span class="tile-label">Facebook</span>
                            <span class="tile-value">Mutya Rice Mill</span>
                            <span class="tile-sub">Follow and message us</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </section>

    <!-- MODERN FOOTER -->
    <footer class="site-footer relative overflow-hidden text-emerald-50">
        <div class="footer-glow" aria-hidden="true"></div>

        <div class="container-tight relative z-10 pt-16 md:pt-20 pb-10">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-12 md:gap-10">

                <!-- Brand -->
                <div class="md:col-span-5 text-center md:text-left">
                    <a href="#home" class="inline-flex items-center gap-3 group">
                        <span class="footer-logo"><img src="assets/uploads/pfp/Official Logo.png" alt="Mutya Rice Mill logo" class="h-12 w-auto object-contain transition-transform duration-300 group-hover:scale-105"></span>
                        <span class="flex flex-col leading-none text-left">
                            <span class="text-lg font-extrabold tracking-tight text-white">Mutya Rice Mill</span>
                            <span class="mt-1 text-[10px] font-bold uppercase tracking-[0.2em] text-yellow-300">Premium Quality</span>
                        </span>
                    </a>
                    <p class="mt-5 max-w-sm mx-auto md:mx-0 text-sm leading-relaxed text-emerald-100/70">
                        Premium Coco Pandan rice, milled with precision in San Isidro, Nueva Ecija.
                    </p>
                    <div class="mt-6 flex items-center justify-center md:justify-start gap-3">
                        <a href="https://www.facebook.com/profile.php?id=100057608283015" target="_blank" rel="noopener" aria-label="Mutya Rice Mill on Facebook" class="footer-social">
                            <i class="fab fa-facebook-f" aria-hidden="true"></i>
                        </a>
                        <a href="https://m.me/100057608283015" target="_blank" rel="noopener" aria-label="Message Mutya Rice Mill on Messenger" class="footer-social">
                            <i class="fab fa-facebook-messenger" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>

                <!-- Explore -->
                <nav class="md:col-span-2" aria-label="Footer navigation">
                    <h4 class="footer-heading">Explore</h4>
                    <ul class="mt-5 space-y-3">
                        <li><a href="#home" class="footer-link">Home</a></li>
                        <li><a href="#faq" class="footer-link">FAQ</a></li>
                        <li><a href="#insights" class="footer-link">Insights</a></li>
                        <li><a href="#contact" class="footer-link">Contact</a></li>
                    </ul>
                </nav>

                <!-- Contact -->
                <div class="md:col-span-3">
                    <h4 class="footer-heading">Get in touch</h4>
                    <ul class="mt-5 space-y-4 text-sm">
                        <li class="footer-contact">
                            <span class="footer-contact-icon"><i class="fas fa-location-dot" aria-hidden="true"></i></span>
                            <span>San Isidro, Nueva Ecija</span>
                        </li>
                        <li class="footer-contact">
                            <span class="footer-contact-icon"><i class="fas fa-phone" aria-hidden="true"></i></span>
                            <a href="tel:+639605609749" class="footer-link">0960 560 9749</a>
                        </li>
                        <li class="footer-contact">
                            <span class="footer-contact-icon"><i class="fas fa-clock" aria-hidden="true"></i></span>
                            <span>Mon–Sat, open 24/7</span>
                        </li>
                    </ul>
                </div>

                <!-- Staff -->
                <div class="md:col-span-2">
                    <h4 class="footer-heading">Staff</h4>
                    <a href="auth/login.php" class="footer-portal mt-5">
                        <i class="fas fa-fingerprint" aria-hidden="true"></i>
                        <span>Portal Login</span>
                        <i class="fas fa-arrow-right text-[10px] transition-transform duration-300 group-hover:translate-x-1" aria-hidden="true"></i>
                    </a>
                </div>
            </div>

            <!-- Bottom bar -->
            <div class="mt-14 pt-6 border-t border-white/10 flex flex-col sm:flex-row items-center justify-between gap-3 text-center sm:text-left">
                <p class="text-xs text-emerald-100/60">&copy; 2026 Mutya Rice Mill. All rights reserved.</p>
                <a href="#home" class="footer-top" aria-label="Back to top">
                    Back to top <i class="fas fa-arrow-up text-[10px]" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </footer>

    <script>
        // ===== Navbar: mobile drawer, scroll state, active section =====
        (function () {
            const nav = document.getElementById('siteNav');
            const toggle = document.getElementById('navToggle');
            const menu = document.getElementById('mobileMenu');
            const desktopMQ = window.matchMedia('(min-width: 1024px)');

            function setMenu(open) {
                menu.classList.toggle('is-open', open);
                toggle.setAttribute('aria-expanded', String(open));
                toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
            }
            const isOpen = () => menu.classList.contains('is-open');

            toggle.addEventListener('click', () => setMenu(!isOpen()));
            menu.querySelectorAll('a').forEach(a => a.addEventListener('click', () => setMenu(false)));
            document.addEventListener('keydown', e => { if (e.key === 'Escape') setMenu(false); });
            document.addEventListener('click', e => { if (isOpen() && !nav.contains(e.target)) setMenu(false); });
            desktopMQ.addEventListener('change', e => { if (e.matches) setMenu(false); });

            // Shrink navbar on scroll (throttled with rAF)
            let ticking = false;
            function updateScrollState() {
                nav.classList.toggle('is-scrolled', window.scrollY > 40);
                ticking = false;
            }
            window.addEventListener('scroll', () => {
                if (!ticking) { requestAnimationFrame(updateScrollState); ticking = true; }
            }, { passive: true });
            updateScrollState();

            // Highlight the link of the section currently in view
            const links = document.querySelectorAll('[data-nav]');
            const sections = ['home', 'insights', 'faq', 'contact']
                .map(id => document.getElementById(id)).filter(Boolean);
            const navObserver = new IntersectionObserver(entries => {
                entries.forEach(entry => {
                    if (!entry.isIntersecting) return;
                    const id = entry.target.id;
                    links.forEach(link => link.classList.toggle('is-active', link.dataset.nav === id));
                });
            }, { rootMargin: '-45% 0px -50% 0px' });
            sections.forEach(s => navObserver.observe(s));
        })();

        // Scroll Animations Observer
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('show');
                }
            });
        }, {
            threshold: 0.1 // Triggers when 10% of the element is visible
        });

        const hiddenElements = document.querySelectorAll('.fade-in-up');
        hiddenElements.forEach((el) => {
            // Reveal anything already on screen right away, so the first view never looks blank
            const r = el.getBoundingClientRect();
            if (r.top < window.innerHeight && r.bottom > 0) {
                el.classList.add('show');
            } else {
                observer.observe(el);
            }
        });
    </script>
</body>

</html>