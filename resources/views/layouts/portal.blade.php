<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $pageTitle ?? 'KMoney' }}</title>

    {{-- PWA --}}
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#0b2244">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="KMoney">
    <link rel="apple-touch-icon" href="/assets/brand/icon-192.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/assets/brand/icon-192.png">

    {{-- Carattere del portale, self-hosted: la CSP consente solo font-src 'self'. --}}
    <link rel="preload" as="font" type="font/woff2" crossorigin
          href="{{ asset('fonts/inter-latin-wght-normal.woff2') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        /* Prevent flash of unstyled theme */
        (function () {
            var t = localStorage.getItem('km-theme');
            if (t) document.documentElement.setAttribute('data-theme', t);
            /* Menu a icone (rail). Va applicato QUI, prima del primo paint:
               se lo stato arrivasse a fine pagina, ogni caricamento mostrerebbe
               il menu largo che si stringe di scatto. */
            if (localStorage.getItem('km-nav') === 'rail') document.documentElement.classList.add('nav-rail');
        })();
    </script>
    <style>
        /* ============================================================
           KMoney Portal — Design System v2.0
           Hybrid Fineco (professional) + Revolut (modern)
           Light & Dark mode
           ============================================================ */

        /* ── CARATTERE ────────────────────────────────────── */
        /* Inter variabile (SIL OFL), servito da public/fonts/ e non da un CDN:
           la CSP dichiara font-src 'self' data:, quindi Google Fonts sarebbe
           bloccato in silenzio. Prima di questo il portale girava sui font di
           sistema, e "Aptos" su Mac e Linux non esiste nemmeno. */
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-display: swap;
            font-weight: 100 900;
            src: url('/fonts/inter-latin-wght-normal.woff2') format('woff2-variations');
            unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA,
                           U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122,
                           U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
        }
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-display: swap;
            font-weight: 100 900;
            src: url('/fonts/inter-latin-ext-wght-normal.woff2') format('woff2-variations');
            unicode-range: U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF,
                           U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF,
                           U+2020, U+20A0-20AB, U+20AD-20C0, U+2113, U+2C60-2C7F, U+A720-A7FF;
        }

        /* ── DESIGN TOKENS – LIGHT ─────────────────────────────────── */
        :root {
            /* Navy / Brand (Fineco core) */
            --navy:          #0b2244;
            --navy-deep:     #06152a;
            --navy-mid:      #10305e;
            --navy-soft:     #1a4080;

            /* Text */
            --ink:           #0d1c30;
            --ink-soft:      #4a637d;
            --ink-muted:     #7a95aa;

            /* Primary blue */
            --primary:       #0f52c4;
            --primary-strong:#0b3f9a;
            --primary-light: #e6effc;

            /* Accent violet (Revolut touch) */
            --accent:        #6d28d9;
            --accent-soft:   #ede9fe;

            /* Teal (positive / balances) */
            --teal:          #0284c7;
            --teal-strong:   #0369a1;
            --teal-soft:     #e0f2fe;

            /* Status */
            --success:       #065f46;
            --success-soft:  #d1fae5;
            --danger:        #9f1239;
            --danger-soft:   #ffe4e6;
            --warning:       #78350f;
            --warning-soft:  #fef3c7;

            /* Surfaces */
            --bg:            #edf1f8;
            --surface:       #ffffff;
            --surface-soft:  #f8fafc;
            --surface-hover: #f0f4fa;

            /* Borders */
            --line:          #dde6f0;
            --line-strong:   #c4d2e4;

            /* ALIAS STORICI (09/09/2026). Trentuno viste — ricarica, storico,
               checkout, shop, aziende… — scrivono `var(--card-bg)` e
               `var(--border)`, che non sono MAI stati definiti qui. Una var()
               inesistente rende invalida l'INTERA dichiarazione: quelle pagine
               restavano senza sfondo (trasparente sul grigio della pagina) e
               senza bordo (border-style torna a `none`), senza che nessun test
               se ne accorgesse. Definirli come alias ripara tutte e trentuno in
               un punto solo, e segue in automatico il tema. */
            --card-bg:       var(--surface);
            --border:        var(--line);

            /* Shadows */
            --shadow-xs: 0 1px 2px rgba(10,30,60,.04);
            --shadow:    0 2px 16px rgba(10,30,60,.08), 0 1px 4px rgba(10,30,60,.04);
            --shadow-lg: 0 8px 40px rgba(10,30,60,.12), 0 2px 10px rgba(10,30,60,.06);

            /* Shape */
            --radius:    16px;
            --radius-sm: 10px;
            --radius-lg: 22px;

            /* Gradients */
            --grad-sidebar: linear-gradient(175deg, #0b2244 0%, #06152a 100%);
            --grad-hero:    linear-gradient(145deg, #10305e 0%, #0b2244 55%, #060f20 100%);
            --grad-bar-in:  linear-gradient(180deg, #60a5fa, #0f52c4);
            --grad-bar-out: linear-gradient(180deg, #a5b4fc, #4f46e5);

            /* Commercio (shop) — 02/09/2026.
               La tavolozza del portale e' bancaria e non aveva un colore
               dell'acquisto: il bottone che mette nel carrello aveva lo stesso
               blu del bottone che filtra. --buy e' l'arancio complementare al
               navy, e sta solo sull'azione che porta soldi.
               NB (08/09/2026): la frase con il testo esatto del bottone e'
               stata riscritta di proposito. I commenti dentro <style> finiscono
               nell'HTML servito, e tre test del mini-carrello controllano che
               quel testo NON compaia sulle pagine dove il bottone non deve
               esserci: il commento li faceva cadere tutti e tre. */
            --buy:            #ea580c;
            --buy-strong:     #c2410c;
            --buy-soft:       #fff3ea;
            --buy-on:         #ffffff;
            --sale:           #dc2626;
            --sale-soft:      #fee2e2;
            --in-stock:       #047857;
            --in-stock-soft:  #d1fae5;
            --in-stock-on:    #ffffff;
            --sale-on:        #ffffff;
            --media-veil:     rgba(13,28,48,.55);
            /* Il fondo della cornice foto (08/09/2026). Dal ritaglio si e'
               passati alla foto INTERA dentro un riquadro quadrato, e quello
               che avanza e' questo colore.
               BIANCO, non grigio: le foto di catalogo hanno gia' il fondo
               bianco loro, e un grigio anche appena accennato disegnava il
               contorno del file dentro la cornice — un rettangolo bianco
               stampato in mezzo alla card. Col bianco il prodotto sembra
               posato sulla card, che e' come lo mostrano tutti i negozi.
               In tema scuro resta un blu-notte: li' il bordo della card
               separa gia' abbastanza. */
            --media-frame:    #ffffff;

            /* Bordi e "informativo" degli avvisi (02/09/2026).
               Servivano allo shop: le sue viste disegnavano i riquadri di
               avviso con esadecimali scritti a mano — #fde68a, #fecaca,
               #bfdbfe — che non avevano nessun corrispettivo scuro. */
            --success-line:   #a7f3d0;
            --warning-line:   #fde68a;
            --danger-line:    #fecaca;
            --info:           #0c4a86;
            --info-soft:      #eff6ff;
            --info-line:      #bfdbfe;
            --buy-line:       #fdba74;
            --accent-line:    #ddd6fe;
            --danger-on:      #ffffff;

            /* Testo e riquadri SOPRA una superficie che resta scura in
               entrambi i temi (.account-hero, i veli sulle foto). Dichiarati
               una volta sola e MAI ridefiniti nel blocco scuro: e' proprio il
               punto — la superficie non cambia, quindi non deve cambiare
               nemmeno cio' che ci sta sopra. Usare qui var(--ink) o
               var(--surface-soft) e' l'errore che rendeva illeggibili quei
               riquadri a tema invertito. */
            --on-dark:        #f1f6fc;
            --on-dark-soft:   #b9cbe0;
            --on-dark-muted:  #8ba4c0;
            --on-dark-veil:   rgba(255,255,255,.08);
            --on-dark-line:   rgba(255,255,255,.16);
            /* Testo scuro sopra una pastiglia BIANCA che sta dentro il pannello
               scuro (il campo quantita', la taglia scelta): anche questa non
               cambia col tema, quindi il testo nemmeno. */
            --on-dark-ink:        #0d1c30;
            --on-dark-accent:     #7dd3fc;
            --on-dark-accent-ink: #bae6fd;
        }

        /* ── DESIGN TOKENS – DARK ──────────────────────────────────── */
        [data-theme="dark"] {
            --navy:          #1a2e52;
            --navy-deep:     #0d1a30;
            --navy-mid:      #243866;
            --navy-soft:     #2e4880;

            --ink:           #dce8f5;
            --ink-soft:      #7d96b5;
            --ink-muted:     #4e6a88;

            --primary:       #4d8ff5;
            --primary-strong:#3a7ded;
            --primary-light: #0a1830;

            --accent:        #8b5cf6;
            --accent-soft:   #130d28;

            --teal:          #22d3ee;
            --teal-strong:   #06b6d4;
            --teal-soft:     #071c25;

            --success:       #34d399;
            --success-soft:  #061811;
            --danger:        #fb7185;
            --danger-soft:   #1e0810;
            --warning:       #fbbf24;
            --warning-soft:  #1c1205;

            --bg:            #060c16;
            --surface:       #0c1424;
            --surface-soft:  #101d32;
            --surface-hover: #152038;

            --line:          rgba(255,255,255,.07);
            --line-strong:   rgba(255,255,255,.13);

            --shadow-xs: 0 1px 2px rgba(0,0,0,.3);
            --shadow:    0 2px 16px rgba(0,0,0,.4),  0 1px 4px rgba(0,0,0,.25);
            --shadow-lg: 0 8px 40px rgba(0,0,0,.55), 0 2px 12px rgba(0,0,0,.3);

            --grad-sidebar: linear-gradient(175deg, #0d1c38 0%, #07101e 100%);
            --grad-hero:    linear-gradient(145deg, #192c50 0%, #0d1c38 55%, #060c18 100%);
            --grad-bar-in:  linear-gradient(180deg, #93c5fd, #3a7ded);
            --grad-bar-out: linear-gradient(180deg, #c4b5fd, #7c3aed);

            /* Commercio (shop) — 02/09/2026 */
            --buy:            #fb923c;
            --buy-strong:     #fdba74;
            --buy-soft:       #2a1608;
            --buy-on:         #1a0c02;
            --sale:           #f87171;
            --sale-soft:      #2a0d0d;
            --in-stock:       #34d399;
            --in-stock-soft:  #062018;
            --in-stock-on:    #04231a;
            --sale-on:        #2a0d0d;
            --media-veil:     rgba(3,7,14,.72);
            --media-frame:    #101b2c;

            /* Bordi e "informativo" degli avvisi (02/09/2026) */
            --success-line:   rgba(52,211,153,.30);
            --warning-line:   rgba(251,191,36,.30);
            --danger-line:    rgba(251,113,133,.30);
            --info:           #7db3f7;
            --info-soft:      #0a1830;
            --info-line:      rgba(125,179,247,.28);
            --buy-line:       rgba(251,146,60,.32);
            --accent-line:    rgba(139,92,246,.32);
            /* --danger in tema scuro e' un rosa chiaro: il testo sopra dev'essere
               scuro, non bianco. */
            --danger-on:      #2a0d0d;
        }

        /* ── RESET ─────────────────────────────────────────────────── */
        *, *::before, *::after { box-sizing: border-box; }
        html { background: var(--bg); }
        body {
            margin: 0;
            font-family: "Inter", "Aptos", "Segoe UI", system-ui, sans-serif;
            font-feature-settings: "cv05" 1, "ss03" 1; /* l con coda, cifre a un piano */
            font-size: 15px;
            line-height: 1.5;
            color: var(--ink);
            background: var(--bg);
            transition: background .28s ease, color .28s ease;
        }
        a { color: inherit; text-decoration: none; }
        button, input, select, textarea { font: inherit; }
        button[disabled] { opacity: .5; cursor: not-allowed; }

        /* ── FORM CONTROLS ──────────────────────────────────────────── */
        .form-control {
            display: block;
            width: 100%;
            padding: 9px 12px;
            font-size: 14px;
            font-weight: 400;
            line-height: 1.5;
            color: var(--ink);
            background: #fff;
            border: 1.5px solid #cbd5e1;
            border-radius: 8px;
            transition: border-color .15s, box-shadow .15s;
            outline: none;
            box-sizing: border-box;
        }
        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37,99,235,.12);
        }
        .form-control::placeholder { color: #94a3b8; }
        select.form-control { cursor: pointer; }
        textarea.form-control { resize: vertical; min-height: 80px; }

        /* ── BUTTONS ────────────────────────────────────────────────── */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 8px 18px;
            font-size: 13.5px;
            font-weight: 700;
            border-radius: 8px;
            border: 1.5px solid transparent;
            cursor: pointer;
            transition: background .15s, box-shadow .15s, transform .1s;
            line-height: 1;
            white-space: nowrap;
            text-decoration: none;
        }
        .btn:active { transform: translateY(1px); }
        .btn-primary {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
            box-shadow: 0 2px 8px rgba(37,99,235,.25);
        }
        .btn-primary:hover {
            background: var(--primary-strong);
            border-color: var(--primary-strong);
            box-shadow: 0 4px 12px rgba(37,99,235,.3);
        }
        .btn-secondary {
            background: #f1f5f9;
            border-color: #cbd5e1;
            color: var(--ink);
        }
        .btn-secondary:hover { background: #e2e8f0; }
        .btn-sm { padding: 5px 12px; font-size: 12px; border-radius: 6px; }
        .btn-danger {
            background: #fef2f2;
            border-color: #fecaca;
            color: #991b1b;
        }
        .btn-danger:hover { background: #fee2e2; }

        /* ── ALERT / FLASH ──────────────────────────────────────────── */
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 13.5px;
            font-weight: 500;
            border: 1px solid transparent;
        }
        .alert-success {
            background: #f0fdf4;
            border-color: #86efac;
            color: #166534;
        }
        .alert-danger {
            background: #fef2f2;
            border-color: #fca5a5;
            color: #991b1b;
        }
        .alert-warning {
            background: #fffbeb;
            border-color: #fde68a;
            color: #92400e;
        }

        /* ── LABEL nel contenuto principale (non sidebar) ───────────── */
        .card label, form label, .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--ink-soft);
            margin-bottom: 5px;
            letter-spacing: 0;
            text-transform: none;
        }

        /* ── APP SHELL ──────────────────────────────────────────────── */
        /* LA LARGHEZZA DEL MENU STA IN UNA VARIABILE SOLA (08/09/2026).
           Prima era scritta a mano in tre punti (qui, nella @media 1280 e nella
           @media 769 con !important): il menu a icone ne cambia una, e cambiarne
           tre e' come non cambiarne nessuna.
           ATTENZIONE: le custom property si risolvono per elemento, non per
           specificita' dell'antenato. Se --nav-w venisse ridefinita su
           .app-shell, quella vincerebbe SEMPRE su html.nav-rail. Per questo ogni
           sua dichiarazione sta su :root / html, e nessuna altrove. */
        :root { --nav-w: 272px; }
        .app-shell {
            min-height: 100vh;
            display: grid;
            grid-template-columns: var(--nav-w) minmax(0, 1fr);
        }

        /* ── SIDEBAR ────────────────────────────────────────────────── */
        .sidebar {
            position: sticky;
            top: 0;
            height: 100vh;
            overflow-y: auto;
            padding: 20px 14px;
            background: var(--grad-sidebar);
            border-right: 1px solid rgba(255,255,255,.05);
            scrollbar-width: thin;
            scrollbar-color: rgba(255,255,255,.18) transparent;
            transition: background .28s ease;
        }
        .sidebar::-webkit-scrollbar { width: 4px; }
        .sidebar::-webkit-scrollbar-track { background: transparent; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,.18); border-radius: 4px; }
        .sidebar::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,.32); }
        .sidebar::before {
            content: "";
            position: absolute;
            top: -60px; right: -60px;
            width: 220px; height: 220px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(255,255,255,.06), transparent 70%);
            pointer-events: none;
        }
        .sidebar::after {
            content: "";
            position: absolute;
            bottom: -50px; left: -40px;
            width: 180px; height: 180px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(79,70,229,.14), transparent 70%);
            pointer-events: none;
        }
        .sidebar-inner { position: relative; z-index: 1; display: grid; gap: 12px; }

        /* Brand lockup */
        .brand-lockup {
            display: flex; gap: 12px; align-items: center;
            padding: 14px; border-radius: 18px;
            background: rgba(255,255,255,.06);
            border: 1px solid rgba(255,255,255,.1);
            transition: background .18s;
        }
        .brand-lockup:hover { background: rgba(255,255,255,.09); }
        .brand-mark {
            flex-shrink: 0; width: 48px; height: 48px;
            border-radius: 14px; background: #fff;
            display: grid; place-items: center;
            box-shadow: 0 4px 14px rgba(0,0,0,.22);
        }
        .brand-mark img { width: 26px; height: 36px; object-fit: contain; display: block; }
        .brand-mark .brand-k { width: 26px; height: 32px; display: block; }
        .brand-copy strong { display: block; font-size: 20px; letter-spacing: -.01em; color: #fff; }
        .brand-copy small {
            display: block; margin-top: 2px;
            font-size: 10px; text-transform: uppercase;
            letter-spacing: .1em; color: rgba(255,255,255,.52);
        }

        /* Sidebar panel */
        .sidebar-panel {
            padding: 14px; border-radius: 15px;
            background: rgba(255,255,255,.04);
            border: 1px solid rgba(255,255,255,.07);
        }
        .sidebar-section-label {
            margin: 0 0 10px; font-size: 10px; font-weight: 700;
            text-transform: uppercase; letter-spacing: .12em;
            color: rgba(255,255,255,.42);
        }
        .sidebar-nav, .sidebar-nav-group { display: grid; gap: 3px; }
        .sidebar-nav-group { padding-top: 4px; border-top: 1px solid rgba(255,255,255,.06); }

        /* ── Grouped nav ── */
        .nav-group { display: grid; gap: 1px; }
        .nav-group + .nav-group { margin-top: 4px; }

        /* 05/11/2026 - leggibilita' del menu: il gruppo (PAGA, INCASSA...) deve
           sembrare una cartella, non una voce come le altre. Intestazione "a
           pillola" con il chevron in un cerchietto, il gruppo aperto si accende,
           i figli stanno su una linea verticale con icone piu' piccole. */
        .nav-group-btn {
            display: flex; align-items: center; gap: 10px;
            width: 100%; cursor: pointer;
            padding: 7px 10px; border-radius: 11px;
            background: rgba(255,255,255,.045);
            border: 1px solid rgba(255,255,255,.08);
            color: rgba(255,255,255,.72); font-size: 11.5px; font-weight: 800;
            text-transform: uppercase; letter-spacing: .1em;
            transition: background .15s, color .15s, border-color .15s;
        }
        .nav-group-btn:hover { background: rgba(255,255,255,.09); color: #fff; }
        .nav-group-btn:focus-visible { outline: 2px solid #60a5fa; outline-offset: 2px; }
        .nav-group-btn.open {
            background: rgba(59,130,246,.16);
            border-color: rgba(96,165,250,.38);
            color: #fff;
        }
        .nav-group-btn-label  { flex: 1; text-align: left; }
        /* chevron disegnato in CSS: ">" da chiuso, "v" da aperto */
        .nav-group-arrow {
            width: 22px; height: 22px; border-radius: 999px;
            display: grid; place-items: center;
            font-size: 0; /* nasconde il testo ▶ del markup */
            background: rgba(255,255,255,.12);
            transition: background .15s;
        }
        .nav-group-arrow::before {
            content: ''; width: 6px; height: 6px;
            border-right: 2px solid rgba(255,255,255,.9);
            border-bottom: 2px solid rgba(255,255,255,.9);
            transform: rotate(-45deg) translate(-1px, -1px);
            transition: transform .2s;
        }
        .nav-group-btn.open .nav-group-arrow { background: #3b82f6; }
        .nav-group-btn.open .nav-group-arrow::before { transform: rotate(45deg) translate(-1px, -1px); }
        /* quante voci contiene, visibile solo da chiuso */
        .nav-group-count {
            min-width: 20px; height: 18px; padding: 0 6px; border-radius: 999px;
            display: inline-flex; align-items: center; justify-content: center;
            background: rgba(255,255,255,.12); color: rgba(255,255,255,.8);
            font-size: 10.5px; font-weight: 700; letter-spacing: 0;
        }
        .nav-group-btn.open .nav-group-count { display: none; }
        /* gruppo chiuso che contiene la pagina corrente: puntino */
        .nav-group-btn.has-active:not(.open) .nav-group-btn-label::after {
            content: ''; display: inline-block; width: 7px; height: 7px;
            margin-left: 8px; border-radius: 50%; background: #60a5fa;
            vertical-align: middle; box-shadow: 0 0 0 3px rgba(96,165,250,.25);
        }

        .nav-group-items {
            display: grid; gap: 2px;
            overflow: hidden;
            max-height: 0;
            margin-left: 20px;
            transition: max-height .22s ease, opacity .18s;
            opacity: 0;
        }
        .nav-group-items.open {
            max-height: 1600px;
            opacity: 1;
            margin-top: 3px; padding: 2px 0 4px 8px;
            border-left: 2px solid rgba(96,165,250,.35);
        }
        /* figli: piu' piccoli e leggeri delle voci di primo livello, icona senza tessera */
        .nav-group-items .sidebar-link {
            padding: 7px 8px; font-size: 13px; font-weight: 500;
            color: rgba(255,255,255,.72);
        }
        .nav-group-items .sidebar-link .nav-icon {
            width: 22px; height: 22px; border-radius: 6px; font-size: 13px;
            background: transparent;
        }
        .nav-group-items .sidebar-link.active { font-weight: 700; background: rgba(59,130,246,.22); }
        .nav-group-items .sidebar-link.active .nav-icon { background: transparent; }

        /* 05/11/2026 - menu ADMIN: stessa lingua del menu utente. Le voci
           secondarie (.sidebar-nav-group dopo un .sidebar-link) si chiudono sotto
           la voce madre, con chevron, conteggio e linea verticale. La classe
           is-collapsible la mette lo script: senza JS il menu resta tutto aperto. */
        .sidebar-nav-group.is-collapsible {
            margin: 0 0 4px 20px; padding: 2px 0 4px 8px;
            border-top: 0; border-left: 2px solid rgba(96,165,250,.35);
        }
        .sidebar-nav-group.is-collapsible.is-closed { display: none; }
        .sidebar-nav-group.is-redundant { display: none; } /* una sola voce che porta alla stessa pagina della madre */
        .sidebar-nav-group.is-collapsible .subnav-icon { display: none; } /* le sigle a 2 lettere non si capivano */
        .sidebar-nav-group.is-collapsible .sidebar-sublink {
            padding: 7px 8px; font-size: 13px; font-weight: 500;
            color: rgba(255,255,255,.72);
        }
        .sidebar-nav-group.is-collapsible .sidebar-sublink:hover { color: #fff; }
        .sidebar-nav-group.is-collapsible .sidebar-sublink.active {
            font-weight: 700; color: #fff; background: rgba(59,130,246,.22);
        }
        .sidebar-link.has-sub.sub-open:not(.active) { background: rgba(59,130,246,.12); color: #fff; }
        .nav-sub-count {
            margin-left: auto; min-width: 20px; height: 18px; padding: 0 6px; border-radius: 999px;
            display: inline-flex; align-items: center; justify-content: center;
            background: rgba(255,255,255,.12); color: rgba(255,255,255,.8);
            font-size: 10.5px; font-weight: 700;
        }
        .sidebar-link.has-sub.sub-open .nav-sub-count { display: none; }
        .nav-sub-toggle {
            flex-shrink: 0; width: 22px; height: 22px; border-radius: 999px;
            display: grid; place-items: center; cursor: pointer;
            background: rgba(255,255,255,.12); transition: background .15s;
        }
        .sidebar-link.has-sub.sub-open .nav-sub-count + .nav-sub-toggle,
        .sidebar-link.has-sub.sub-open .nav-sub-toggle { margin-left: auto; }
        .nav-sub-toggle:hover { background: rgba(255,255,255,.22); }
        .nav-sub-toggle:focus-visible { outline: 2px solid #60a5fa; outline-offset: 2px; }
        .nav-sub-toggle::before {
            content: ''; width: 6px; height: 6px;
            border-right: 2px solid rgba(255,255,255,.9);
            border-bottom: 2px solid rgba(255,255,255,.9);
            transform: rotate(-45deg) translate(-1px, -1px);
            transition: transform .2s;
        }
        .sidebar-link.sub-open .nav-sub-toggle { background: #3b82f6; }
        .sidebar-link.sub-open .nav-sub-toggle::before { transform: rotate(45deg) translate(-1px, -1px); }
        /* gruppo chiuso che contiene la pagina corrente: puntino */
        .sidebar-link.has-sub.sub-has-active:not(.sub-open) > span:nth-child(2)::after {
            content: ''; display: inline-block; width: 7px; height: 7px;
            margin-left: 8px; border-radius: 50%; background: #60a5fa;
            vertical-align: middle; box-shadow: 0 0 0 3px rgba(96,165,250,.25);
        }

        /* 05/11/2026 - menu ADMIN raggruppato: le voci hanno ancora la tessera con
           la sigla (US, AC, LM...), quindi dentro ai gruppi la tessera resta. */
        .nav-group-admin .nav-group-items .sidebar-link .nav-icon {
            width: 26px; height: 26px; border-radius: 8px; font-size: 9.5px;
            background: rgba(255,255,255,.1);
        }
        .nav-group-admin .nav-group-items .sidebar-link.active .nav-icon { background: var(--primary); }
        .nav-group-items .sidebar-nav-group.is-collapsible { margin-left: 14px; }

        /* Links */
        .sidebar-link, .sidebar-sublink {
            display: flex; align-items: center; gap: 10px;
            border-radius: 10px;
            transition: background .16s, color .16s;
            color: rgba(255,255,255,.76);
        }
        .sidebar-link { padding: 9px 10px; font-size: 14px; font-weight: 600; }
        .sidebar-sublink { padding: 7px 10px 7px 16px; font-size: 12.5px; color: rgba(255,255,255,.58); }
        .sidebar-link:hover { background: rgba(255,255,255,.08); color: #fff; }
        .sidebar-sublink:hover { background: rgba(255,255,255,.06); color: rgba(255,255,255,.9); }
        /* Numerino del carrello nella voce di menu (fase C). */
        .nav-count {
            margin-left: auto; min-width: 20px; height: 20px; padding: 0 6px;
            border-radius: 999px; background: #0c4a86; color: #fff;
            font-size: 11px; font-weight: 700;
            display: inline-flex; align-items: center; justify-content: center;
        }

        .sidebar-link.active {
            background: rgba(255,255,255,.12); color: #fff;
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.1);
        }
        .sidebar-sublink.active { color: rgba(255,255,255,.95); }

        /* Icons */
        .nav-icon, .section-icon, .subnav-icon { display: grid; place-items: center; font-weight: 800; }
        .nav-icon {
            flex-shrink: 0; width: 30px; height: 30px;
            border-radius: 9px; background: rgba(255,255,255,.1);
            color: rgba(255,255,255,.9); font-size: 10px; letter-spacing: .02em;
        }
        .sidebar-link.active .nav-icon { background: var(--primary); }
        .subnav-icon {
            flex-shrink: 0; width: 18px; height: 18px;
            border-radius: 999px; background: rgba(255,255,255,.08);
            color: rgba(255,255,255,.65); font-size: 8px;
        }

        /* Sidebar note / user */
        .sidebar-note { margin: 0; font-size: 12.5px; line-height: 1.55; color: rgba(255,255,255,.58); }
        .sidebar-user { display: flex; gap: 10px; align-items: center; }
        .sidebar-user strong { display: block; font-size: 13.5px; color: #fff; }
        .sidebar-user span { display: block; font-size: 11.5px; color: rgba(255,255,255,.58); }
        .sidebar-avatar {
            flex-shrink: 0; width: 40px; height: 40px;
            border-radius: 12px;
            background: linear-gradient(135deg, #1c5da8, #0b3f9a);
            color: #fff; font-size: 14px; font-weight: 800;
            display: grid; place-items: center;
            border: 1.5px solid rgba(255,255,255,.15);
        }
        .logout-btn {
            width: 100%; min-height: 40px; margin-top: 10px;
            border: 1px solid rgba(255,255,255,.14);
            border-radius: 10px; color: rgba(255,255,255,.82);
            background: rgba(255,255,255,.05); cursor: pointer;
            font-size: 13px; transition: background .16s;
        }
        .logout-btn:hover { background: rgba(255,255,255,.09); color: #fff; }
        .switch-profile-btn { display: none; width: 100%; text-align: left; border: none; background: rgba(255,255,255,.06); color: rgba(255,255,255,.78); cursor: pointer; font-size: 13px; font-weight: 700; padding: 10px 14px; border-radius: 12px; gap: 10px; align-items: center; margin-bottom: 6px; transition: background .15s; }
        .switch-profile-btn:hover { background: rgba(255,255,255,.11); color: #fff; }
        .switch-profile-btn svg { flex-shrink: 0; opacity: .7; }
        /* Overlay switch profilo */
        .switch-overlay { display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(0,0,0,.55); backdrop-filter: blur(4px); align-items: center; justify-content: center; }
        .switch-overlay.open { display: flex; }
        .switch-modal { background: var(--bg); border-radius: 20px; padding: 28px 24px; width: min(92%, 360px); box-shadow: 0 20px 60px rgba(0,0,0,.2); }
        .switch-modal h3 { margin: 0 0 8px; font-size: 19px; }
        .switch-modal p { margin: 0 0 20px; font-size: 14px; color: var(--ink-muted); line-height: 1.5; }
        .switch-modal-msg { display: none; margin-top: 14px; padding: 10px 14px; border-radius: 10px; font-size: 14px; font-weight: 600; }
        .switch-modal-msg.ok { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .switch-modal-msg.err { background: #fff1f2; color: #9f1239; border: 1px solid #fecdd3; }

        /* ── CONTENT SHELL ──────────────────────────────────────────── */
        .content-shell {
            padding: 14px; background: var(--bg);
            transition: background .28s ease;
            /* Prevent horizontal overflow without creating a scroll container on <main>.
               overflow-x:hidden on <main> would trigger the CSS spec rule that computes
               overflow-y as 'auto', turning the element into a scroll container and
               breaking page-level scrolling on iOS. Use overflow-x:clip instead (no BFC).
               Applied at ALL breakpoints (not just mobile): the grid track already uses
               minmax(0, 1fr) so it can't grow, but a wide child (long text, a table) can
               still spill out and enlarge the document's scrollable width. Since .sidebar
               is only position:fixed on mobile — on tablet/desktop it's position:sticky,
               which only pins vertically — that extra document width let the whole page
               (sidebar included) scroll horizontally, so the sidebar appeared to "shift
               too far left" whenever that overflow occurred. */
            overflow-x: clip;
        }

        /* ── TOPBAR ─────────────────────────────────────────────────── */
        .topbar {
            display: flex; justify-content: space-between;
            align-items: center; gap: 10px; flex-wrap: wrap;
            margin-bottom: 10px; padding: 10px 14px;
            border-radius: var(--radius);
            background: var(--surface);
            border: 1px solid var(--line);
            box-shadow: var(--shadow);
            transition: background .28s, border-color .28s;
        }
        .topbar-title h1 {
            margin: 0; font-size: 20px; font-weight: 700;
            letter-spacing: -.02em; color: var(--ink);
        }
        .topbar-title p { margin: 2px 0 0; font-size: 12.5px; color: var(--ink-soft); line-height: 1.4; }
        .topbar-tools { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }

        .company-switch {
            display: flex; align-items: center; gap: 10px;
            padding: 7px 10px; border-radius: var(--radius-sm);
            background: var(--surface-soft); border: 1px solid var(--line);
            color: var(--ink); transition: background .2s;
        }
        .company-switch:hover { background: var(--surface-hover); }
        .account-switcher-wrap { position: relative; }
        .account-switcher-btn { display: flex; align-items: center; gap: 6px; padding: 6px 10px; background: var(--surface); border: 1.5px solid var(--border); border-radius: 8px; cursor: pointer; font-size: 13px; font-weight: 600; color: var(--ink); white-space: nowrap; }
        .account-switcher-btn:hover { background: var(--surface-hover); }
        .account-switcher-menu { display: none; position: absolute; right: 0; top: calc(100% + 6px); background: var(--bg); border: 1px solid var(--border); border-radius: 10px; box-shadow: 0 4px 16px rgba(0,0,0,.1); min-width: 200px; z-index: 9999; overflow: hidden; }
        .account-switcher-menu.open { display: block; }
        .account-switcher-item { display: block; padding: 10px 14px; font-size: 13px; color: var(--ink); text-decoration: none; border: none; background: none; width: 100%; text-align: left; cursor: pointer; }
        .account-switcher-item:hover { background: var(--surface-hover); }
        .account-switcher-item.active-account { background: #eff6ff; color: #1a56db; font-weight: 700; }
        .account-switcher-item .sub-badge { font-size: 10px; background: #e0e7ff; color: #3730a3; padding: 1px 6px; border-radius: 99px; margin-left: 4px; }
        .company-switch strong { display: block; font-size: 12.5px; font-weight: 700; }
        .company-switch small { display: block; font-size: 11px; color: var(--ink-soft); }

        /* Theme toggle */
        .theme-toggle {
            width: 36px; height: 36px;
            border-radius: var(--radius-sm);
            border: 1px solid var(--line);
            background: var(--surface-soft);
            cursor: pointer; display: grid; place-items: center;
            font-size: 15px; line-height: 1;
            transition: background .16s, border-color .16s, transform .12s;
        }
        .theme-toggle:hover { background: var(--surface-hover); transform: scale(1.08); }

        /* Notification bell — e la stessa forma la usa l'icona del carrello */
        .notif-bell,
        .cart-bell {
            position: relative;
            width: 36px; height: 36px;
            border-radius: var(--radius-sm);
            border: 1px solid var(--line);
            background: var(--surface-soft);
            display: grid; place-items: center;
            font-size: 16px; line-height: 1; color: var(--ink);
            transition: background .16s, transform .12s;
            text-decoration: none;
        }
        .notif-bell:hover,
        .cart-bell:hover { background: var(--surface-hover); transform: scale(1.08); }
        .notif-badge {
            position: absolute; top: -5px; right: -5px;
            min-width: 18px; height: 18px; padding: 0 4px;
            border-radius: 999px;
            background: var(--danger); color: #fff;
            font-size: 10px; font-weight: 800;
            display: grid; place-items: center;
            border: 2px solid var(--surface);
            line-height: 1;
        }

        /* ── PILLS / CHIPS ──────────────────────────────────────────── */
        .pill, .k-tag, .chip {
            display: inline-flex; align-items: center; gap: 5px;
            min-height: 26px; padding: 0 10px; border-radius: 999px;
            font-size: 10.5px; font-weight: 700;
            text-transform: uppercase; letter-spacing: .07em; white-space: nowrap;
        }
        .pill { background: var(--primary-light); color: var(--primary-strong); border: 1px solid rgba(15,82,196,.18); }
        .pill.success, .chip.success { background: var(--success-soft); color: var(--success); border: 1px solid rgba(6,95,70,.18); }
        .pill.warn, .chip.pink { background: var(--danger-soft); color: var(--danger); border: 1px solid rgba(159,18,57,.18); }
        .k-tag { background: var(--primary-light); color: var(--primary-strong); border: 1px solid rgba(15,82,196,.18); }
        .chip { background: var(--surface-soft); color: var(--ink-soft); border: 1px solid var(--line); }

        /* Chip che contiene un testo di lunghezza imprevedibile — il nome di
           un negozio, per dire. Senza questo, "'LE CONTRADE' - RISTORANTE
           PIZZERIA ..." usciva dalla scheda prodotto e finiva tagliato dal
           bordo (segnalato da Laura il 25/08/2026): il `white-space: nowrap`
           qui sopra impedisce l'a capo e niente lo tratteneva.
           Serve tutto e tre: `display:block` perche' l'ellissi non funziona su
           un contenitore flex, `min-width:0` perche' altrimenti la larghezza
           minima di un elemento flex e' quella del suo contenuto e il
           max-width non lo tocca, `max-width:100%` per il limite vero.
           Metti sempre anche title="" col testo intero: l'ellissi nasconde,
           e chi legge deve poter recuperare il nome per esteso. */
        .chip-ellipsis {
            display: block; min-width: 0; max-width: 100%;
            overflow: hidden; text-overflow: ellipsis;
            line-height: 24px;
        }

        /* Chip che e' un link — oggi il nome del venditore sulla scheda
           prodotto (08/09/2026). Deve restare identico al chip muto finche'
           nessuno ci passa sopra: se il nome del negozio si colorasse di blu
           in mezzo alla griglia, ruberebbe l'occhio al titolo del prodotto,
           che e' quello che si deve leggere per primo. Il segnale che sia
           cliccabile arriva col puntatore, non prima. */
        a.chip { text-decoration: none; }
        a.chip-link:hover, a.chip-link:focus-visible {
            color: var(--primary-strong);
            border-color: var(--primary);
            background: var(--primary-light);
        }

        /* Il nome del venditore dentro la scheda prodotto: eredita il colore
           del testo che lo circonda (in testata e' grigio, nella colonna
           destra e' nero) e si scopre link solo al passaggio del mouse. Stesso
           ragionamento del chip qui sopra: il nome del negozio non deve
           gridare piu' forte del titolo del prodotto. */
        .seller-link { color: inherit; text-decoration: none; }
        .seller-link:hover, .seller-link:focus-visible { color: var(--primary); text-decoration: underline; }

        /* ── NOTICES ────────────────────────────────────────────────── */
        .notice {
            margin-bottom: 14px; padding: 11px 14px;
            border-radius: var(--radius-sm);
            font-size: 13.5px; font-weight: 600;
            background: var(--surface-soft); border: 1px solid var(--line); color: var(--ink-soft);
        }
        .notice.success {
            background: var(--success-soft); color: var(--success);
            border-color: rgba(6,95,70,.2);
            animation: noticeSlideIn .35s cubic-bezier(.22,1,.36,1) both;
        }
        .notice.error {
            background: var(--danger-soft); color: var(--danger);
            border-color: rgba(159,18,57,.2);
            animation: noticeSlideIn .35s cubic-bezier(.22,1,.36,1) both;
        }
        @keyframes noticeSlideIn {
            from { opacity: 0; transform: translateY(-8px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* ── PAGE INTRO ─────────────────────────────────────────────── */
        /* ── PAGE INTRO ─────────────────────────────────────────────── */
        .page-intro {
            position: relative; overflow: hidden;
            margin-bottom: 12px; padding: 13px 18px;
            border-radius: var(--radius);
            background:
                linear-gradient(135deg, color-mix(in srgb, var(--surface) 94%, var(--primary) 6%), var(--surface) 62%),
                var(--surface);
            border: 1px solid var(--line);
            border-left: 4px solid var(--primary);
            box-shadow: var(--shadow);
            transition: background .28s, border-color .28s;
        }
        .page-intro::after {
            content: "";
            position: absolute; inset: 0 0 auto auto;
            width: 38%; height: 100%;
            background: linear-gradient(120deg, transparent, rgba(15,82,196,.08));
            clip-path: polygon(40% 0, 100% 0, 100% 100%, 0 100%);
            pointer-events: none;
        }
        /* Variante orizzontale: titolo a sx, azioni a dx */
        .page-intro.page-intro--row {
            display: flex; align-items: center;
            justify-content: space-between; gap: 16px; flex-wrap: wrap;
        }
        .page-intro--row .page-intro-body { flex: 1; min-width: 0; }
        .page-intro--row .page-actions { margin-top: 0; flex-shrink: 0; }
        .page-intro.delegate-hero, .page-intro.is-suspended { border-left-color: var(--warning); }
        .page-intro h2 {
            position: relative; z-index: 1;
            margin: 2px 0 0; font-size: 18px; font-weight: 700;
            letter-spacing: -.02em;
            font-family: "Inter", "Aptos Display", "Aptos", "Segoe UI", sans-serif;
            letter-spacing: -.015em;
        }
        .page-intro p { position: relative; z-index: 1; margin: 3px 0 0; max-width: 720px; font-size: 12.5px; line-height: 1.45; color: var(--ink-soft); }
        .page-intro .eyebrow, .page-intro .page-actions { position: relative; z-index: 1; }

        /* Typography */
        .section-title, .card-title {
            margin: 0; font-weight: 700; letter-spacing: -.01em;
            font-family: "Inter", "Aptos Display", "Aptos", "Segoe UI", sans-serif;
            letter-spacing: -.015em;
        }
        .section-title { font-size: 20px; color: var(--ink); }
        .card-title    { font-size: 16px; color: var(--ink); }

        /* ── ACTIONS / CTAs ─────────────────────────────────────────── */
        .page-actions, .quick-actions, .form-actions, .mini-list, .table-tags {
            display: flex; gap: 8px; flex-wrap: wrap;
        }
        .page-actions { margin-top: 8px; }
        .form-actions { justify-content: flex-end; margin-top: 14px; }

        .cta {
            display: inline-flex; align-items: center;
            justify-content: center; gap: 6px;
            min-height: 36px; padding: 0 14px;
            border-radius: 9px;
            background: linear-gradient(180deg, color-mix(in srgb, var(--primary) 92%, #fff 8%), var(--primary-strong));
            border: 1px solid color-mix(in srgb, var(--primary) 86%, #06152a 14%);
            color: #fff; font-size: 13px; font-weight: 700; letter-spacing: .02em;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(15,82,196,.25);
            transition: background .16s, transform .12s, box-shadow .16s;
        }
        .cta:hover {
            background: var(--primary-strong);
            transform: translateY(-1px);
            box-shadow: 0 4px 16px rgba(15,82,196,.36);
        }
        .cta:active { transform: translateY(0); }
        .cta.secondary {
            background: var(--surface); color: var(--ink);
            border-color: var(--line-strong); box-shadow: var(--shadow-xs);
        }
        .cta.secondary:hover { background: var(--surface-hover); box-shadow: var(--shadow); }

        /* ── SUMMARY TOPLINE ────────────────────────────────────────── */
        .summary-topline {
            display: flex; justify-content: flex-end; gap: 16px; flex-wrap: wrap;
            margin: 0 0 10px; padding: 8px 14px;
            border-radius: var(--radius-sm);
            background: var(--surface); border: 1px solid var(--line);
            font-size: 12.5px; color: var(--ink-soft);
            transition: background .28s, border-color .28s;
        }
        .summary-topline strong { color: var(--ink); }

        /* ── GRID LAYOUTS ───────────────────────────────────────────── */
        .stack, .summary-cards, .timeline-list { display: grid; gap: 12px; }
        .portal-grid, .summary-grid, .admin-grid, .grid-cards,
        .spotlight-grid, .catalog-grid, .stats-grid, .hero-strip,
        .entity-grid, .info-grid, .form-split, .tile-grid { display: grid; gap: 12px; }

        .portal-grid   { grid-template-columns: 306px minmax(0, 1fr); align-items: start; }
        .summary-grid  { grid-template-columns: minmax(0, 1.25fr) minmax(280px, .85fr); }
        .delegate-grid { grid-template-columns: 340px minmax(0, 1fr); }
        .admin-grid, .spotlight-grid, .grid-cards,
        .stats-grid, .entity-grid, .tile-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }

        /* ── CATALOGO PRODOTTI: righe SEMPRE piene (27/08/2026, richiesta Laura) ──
           Le colonne NON sono piu' libere (`auto-fill`): con `auto-fill` il numero
           di colonne dipendeva dai pixel disponibili e su un monitor largo ne
           uscivano 7, cioe' 15 prodotti a pagina = due righe piene + UNO solo,
           orfano, in fondo. Qui le colonne sono a scaglioni, e ogni scaglione e'
           un DIVISORE dei 15 prodotti per pagina (5 e 3): cosi' ogni pagina piena
           chiude sempre l'ultima riga. Sul telefono restano 2 colonne (piu'
           leggibili di 3 su 360px): 15 e' dispari, quindi l'ultima card si allarga
           su entrambe le colonne invece di lasciare mezza riga vuota.
           Gli scaglioni sono in px di CSS, quindi lo ZOOM del browser li attraversa
           da solo: zoom out = piu' spazio = si resta a 5 colonne piu' a lungo.
           PAGINAZIONE: con auto-fill le colonne variano (6/5/4/3/2), quindi
           nessun numero le riempie tutte. `paginate(20)` in ListingController
           divide per 5, 4 e 2 — i tre casi che capitano davvero su desktop. */
        /* COLONNE CONTATE SULLO SPAZIO, NON SULLA FINESTRA (08/09/2026).
           Con il menu che si stringe e la barra dei filtri che si apre, la
           stessa finestra da 1440 offre al catalogo 856, 1060 o 1344 pixel:
           un numero fisso di colonne per breakpoint sbaglierebbe in due casi
           su tre. Con auto-fill le colonne le decide lo spazio davvero
           disponibile. Sotto i 560 resta la regola a due colonne: li' 200px
           di minimo darebbero una colonna sola. */
        .catalog-grid { grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 14px; }
        @media (max-width: 560px) {
            .catalog-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
            /* L'orfana di fine pagina occupa la riga intera invece di lasciarla a meta'. */
            .catalog-grid > .catalog-card:last-child:nth-child(odd) { grid-column: span 2; }
        }
        .hero-strip    { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .info-grid     { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .info-grid > div { min-width: 0; }
        .info-grid strong { overflow-wrap: anywhere; }

        /* ── COPY FIELD (valori lunghi: email, numeri conto) ────────── */
        .copy-field { display: inline-flex; align-items: center; gap: 6px; max-width: 100%; min-width: 0; vertical-align: bottom; }
        .copy-field > strong {
            display: block; min-width: 0; overflow: hidden;
            text-overflow: ellipsis; white-space: nowrap; overflow-wrap: normal;
        }
        .copy-field-btn {
            flex: none; display: inline-flex; align-items: center; justify-content: center;
            width: 24px; height: 24px; padding: 0; border-radius: 7px;
            border: 1px solid var(--line); background: var(--surface);
            color: var(--ink-soft); cursor: pointer;
            opacity: .55; transition: opacity .18s, border-color .18s, color .18s, transform .12s;
        }
        .copy-field:hover .copy-field-btn, .copy-field-btn:focus-visible { opacity: 1; }
        .copy-field-btn:hover { border-color: var(--primary); color: var(--primary); }
        .copy-field-btn:active { transform: scale(.92); }
        .copy-field-btn svg { width: 13px; height: 13px; }
        .copy-field-btn.copied { color: #16a34a; border-color: #16a34a; opacity: 1; }
        .form-split    { grid-template-columns: minmax(0, 1.1fr) minmax(280px, .9fr); }

        /* ── CARDS ──────────────────────────────────────────────────── */
        .card, .dark-panel, .dark-stat, .spotlight-card, .catalog-card,
        .section-panel, .form-card, .stat-card {
            position: relative;
            border-radius: var(--radius-sm);
            background: var(--surface); border: 1px solid var(--line);
            box-shadow: var(--shadow);
            transition: background .28s, border-color .28s, box-shadow .28s;
        }
        .card-pad, .light-card, .spotlight-card, .catalog-card,
        .section-panel, .dark-stat, .form-body, .stat-card { padding: 14px; }
        .light-card { background: var(--surface); }
        .card:hover, .section-panel:hover, .stat-card:hover {
            border-color: var(--line-strong);
            box-shadow: 0 6px 22px rgba(10,30,60,.10), 0 1px 4px rgba(10,30,60,.05);
        }
        .stat-card {
            overflow: hidden;
            min-height: 86px;
            border-left: 3px solid color-mix(in srgb, var(--primary) 84%, var(--teal) 16%);
            background:
                linear-gradient(180deg, color-mix(in srgb, var(--surface) 96%, #fff 4%), var(--surface)),
                var(--surface);
        }
        .stat-card::after {
            content: "";
            position: absolute;
            left: 0; right: 0; bottom: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary), var(--teal), var(--accent));
            opacity: .55;
        }
        .stat-card strong, .stat-card .section-title {
            letter-spacing: -.03em;
            font-variant-numeric: tabular-nums;
        }

        /* Dark hero cards */
        .account-hero, .dark-panel, .dark-stat {
            position: relative; overflow: hidden;
            color: #fff;
            background:
                linear-gradient(135deg, rgba(255,255,255,.08), transparent 42%),
                linear-gradient(160deg, #081b36 0%, #0b2244 46%, #111827 100%);
            border-color: rgba(255,255,255,.07);
        }
        .account-hero { padding: 18px; }

        /* Structured banking accents */
        .account-hero::before, .dark-stat::before {
            content: ""; position: absolute; inset: 0;
            background:
                linear-gradient(90deg, transparent 0 58%, rgba(255,255,255,.06) 58% 59%, transparent 59%),
                linear-gradient(0deg, transparent 0 70%, rgba(255,255,255,.05) 70% 71%, transparent 71%);
            pointer-events: none;
        }
        .account-hero::after, .dark-stat::after {
            content: ""; position: absolute;
            right: 16px; top: 16px; width: 54px; height: 34px;
            border-radius: 8px;
            border: 1px solid rgba(255,255,255,.22);
            background: linear-gradient(135deg, rgba(255,255,255,.16), rgba(255,255,255,.04));
            pointer-events: none;
        }

        /* Metrics in hero */
        .metric { position: relative; z-index: 1; margin-top: 10px; }
        .metric-label, .stat-label {
            font-size: 10px; font-weight: 700;
            text-transform: uppercase; letter-spacing: .1em; color: rgba(255,255,255,.6);
        }
        .metric-value, .stat-value {
            margin-top: 3px; font-size: 22px; font-weight: 800;
            letter-spacing: -.01em; color: #fff;
        }
        .stat-note { margin-top: 5px; font-size: 11.5px; color: rgba(255,255,255,.68); }
        .hero-title {
            position: relative; z-index: 1;
            margin: 10px 0 12px; font-size: 18px; font-weight: 700;
            letter-spacing: -.01em; color: #fff;
        }

        /* KPI Strip */
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 10px;
        }
        .kpi-card {
            padding: 14px 16px;
            border-radius: var(--radius);
            background: var(--surface);
            border: 1px solid var(--line);
            box-shadow: var(--shadow-xs);
            transition: background .28s, border-color .28s;
        }
        .kpi-label {
            font-size: 10px; font-weight: 700;
            text-transform: uppercase; letter-spacing: .1em;
            color: var(--ink-muted);
        }
        .kpi-value {
            margin-top: 4px; font-size: 22px; font-weight: 800;
            letter-spacing: -.02em; color: var(--ink);
        }
        .kpi-value.positive { color: var(--success); }
        .kpi-value.teal     { color: var(--teal-strong); }
        .kpi-note {
            margin-top: 2px; font-size: 11px; color: var(--ink-muted);
        }

        /* Hero badge / section icon */
        .hero-badge, .section-icon {
            width: 44px; height: 44px; border-radius: 13px;
            background: rgba(255,255,255,.12); color: #fff;
            font-size: 12px; display: grid; place-items: center;
        }

        /* ── SECTION HEAD ───────────────────────────────────────────── */
        .panel-title, .section-head, .entity-head, .catalog-head,
        .spotlight-head, .company-head {
            display: flex; justify-content: space-between;
            gap: 10px; align-items: flex-start;
        }
        .section-head {
            margin-bottom: 10px;
            padding-bottom: 9px;
            border-bottom: 1px solid var(--line);
        }
        .eyebrow, .subtle, .table-muted { color: var(--ink-soft); }
        .eyebrow { font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .1em; }
        .subtle { font-size: 13px; }

        /* ── PROGRESS BAR ───────────────────────────────────────────── */
        .progress {
            height: 6px; border-radius: 999px;
            background: rgba(255,255,255,.14); overflow: hidden; margin-top: 10px;
        }
        .progress span {
            display: block; height: 100%; border-radius: 999px;
            background: linear-gradient(90deg, var(--teal), var(--primary));
            transition: width .45s ease;
        }

        /* ── CHART ──────────────────────────────────────────────────── */
        .chart-box { min-height: 300px; padding: 20px; }
        .chart-lines {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(50px, 1fr));
            align-items: end; gap: 12px; min-height: 200px; margin-top: 16px;
        }
        .chart-col {
            display: grid; justify-items: center;
            align-content: end; gap: 8px; min-height: 200px;
        }
        .chart-bars {
            display: flex; align-items: flex-end; justify-content: center;
            gap: 6px; width: 100%; min-height: 160px;
            padding: 0 4px; border-bottom: 1px solid var(--line);
        }
        .bar {
            width: 14px; min-height: 8px;
            border-radius: 6px 6px 3px 3px;
            transition: opacity .18s, transform .18s; cursor: default;
        }
        .bar:hover { opacity: .8; transform: scaleY(1.03); transform-origin: bottom; }
        .bar.income  { background: var(--grad-bar-in); }
        .bar.expense { background: var(--grad-bar-out); }
        .chart-label {
            font-size: 10.5px; font-weight: 700;
            text-transform: uppercase; letter-spacing: .08em; color: var(--ink-muted);
        }

        /* ── DARK STAT CARDS ────────────────────────────────────────── */
        .dark-stat {
            border-radius: var(--radius);
            border: 1px solid rgba(255,255,255,.07);
        }

        /* ── TRANSACTIONS TABLE ─────────────────────────────────────── */
        .transactions-table, .admin-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            overflow: hidden;
            border-radius: var(--radius-sm);
            border: 1px solid var(--line);
            /* display:block lets a table wider than its column (many columns, long
               unbreakable values) scroll horizontally INSIDE itself instead of
               growing past .content-shell and forcing the whole page to scroll —
               which used to be the case above 720px and is what dragged the sticky
               sidebar off-screen to the left (see .content-shell overflow-x: clip). */
            display: block;
            overflow-x: auto;
        }
        .transactions-table th, .transactions-table td,
        .admin-table th, .admin-table td {
            padding: 9px 12px; border-top: 1px solid var(--line);
            vertical-align: middle; transition: border-color .28s;
        }
        .transactions-table thead th, .admin-table thead th {
            padding: 10px 12px; color: var(--ink-muted);
            font-size: 10.5px; font-weight: 700;
            text-transform: uppercase; letter-spacing: .08em;
            text-align: left;
            background: linear-gradient(180deg, color-mix(in srgb, var(--surface-soft) 86%, #fff 14%), var(--surface-soft));
            border-top: none; border-bottom: 1px solid var(--line);
        }
        /* ── Tabella che riempie la propria colonna ──────────────────
           display:block (regola sopra) fa scorrere la tabella dentro se'
           stessa, ma ha un effetto collaterale: la tabella vera dentro al
           blocco si stringe sul CONTENUTO e lascia spazio bianco a destra.
           Dove la tabella ha poche colonne e deve occupare tutta la colonna,
           si avvolge in <div class="table-scroll">: lo scorrimento passa al
           contenitore (quindi niente sporgenze sulla pagina, che
           .content-shell taglierebbe) e la tabella torna larga al 100%. */
        .table-scroll { overflow-x: auto; }
        .table-scroll > .transactions-table,
        .table-scroll > .admin-table {
            display: table; width: 100%; overflow: visible;
        }
        .transactions-table tbody tr, .admin-table tbody tr { transition: background .16s; }
        .transactions-table tbody tr:hover, .admin-table tbody tr:hover { background: var(--surface-soft); }
        .date-block { font-size: 13px; font-weight: 700; line-height: 1.25; color: var(--ink); white-space: nowrap; }
        .date-block span {
            display: inline; color: var(--ink-soft);
            font-size: 13px; font-weight: 400; text-transform: capitalize; letter-spacing: 0;
        }
        .flow { font-weight: 600; font-size: 12px; white-space: nowrap; }
        .flow.out { color: var(--danger); }
        .flow.in  { color: var(--success); }
        .flow small { display: none; }
        .trx-month-group td {
            padding: 6px 12px 5px; background: var(--surface-soft);
            font-size: 11px; font-weight: 700; color: var(--ink-muted);
            text-transform: uppercase; letter-spacing: .08em;
            border-top: 1px solid var(--line);
        }

        /* ── FORM ELEMENTS ──────────────────────────────────────────── */
        .entity-meta, .meta-row { display: flex; gap: 8px; flex-wrap: wrap; }
        .field-grid { display: grid; gap: 14px; }
        .field label { display: block; margin-bottom: 6px; font-size: 12.5px; font-weight: 700; color: var(--ink-soft); }
        {{-- 12/08/2026: esclusi radio/checkbox — la regola sotto (pensata per
             input di testo/select/textarea, min-height 44px per touch target)
             si applicava per cascata anche a <input type="radio"/checkbox">
             dentro un wrapper .field (es. "Disponibilità"/"Tipo di consegna"
             in admin/listing-create.blade.php), gonfiando i pallini di
             selezione a 13x44px invece della dimensione nativa. Bug segnalato
             da Laura, presente anche in altre viste con lo stesso pattern
             (admin/companies, admin/roles, admin/transfers, admin/user-show,
             admin/users, auth/register, portal/companies, portal/profile-edit). --}}
        .field input:not([type="radio"]):not([type="checkbox"]), .field select, .field textarea {
            width: 100%; min-height: 44px; padding: 10px 14px;
            border-radius: 9px; border: 1px solid var(--line-strong);
            background: var(--surface); color: var(--ink);
            transition: border-color .16s, box-shadow .16s, background .28s;
        }
        .field input:focus, .field select:focus, .field textarea:focus {
            outline: none; border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15,82,196,.12);
        }
        .field textarea { min-height: 100px; resize: vertical; }
        .field input.is-locked, .field input:disabled {
            background: var(--line, #eef0f3); color: var(--ink-soft);
            cursor: not-allowed; opacity: .75;
        }
        /* Alias per il markup che usa le classi piatte "field-label"/"field-input"
           direttamente su label/input invece del wrapper .field (usato in
           resources/views/portal/shop-create.blade.php per il form prodotto shop).
           Senza queste regole gli input risultavano completamente privi di stile
           — bug già notato e aggirato localmente in shop-show.blade.php (vedi
           commento su .qty-field lì), ma mai risolto alla radice. 12/08/2026. */
        .field-label { display: block; margin-bottom: 6px; font-size: 12.5px; font-weight: 700; color: var(--ink-soft); }
        /* Il messaggio d'errore sotto il campo che lo riguarda (27/08/2026).
           Prima esisteva solo l'avviso unico in cima alla pagina: su un form
           lungo come quello dell'indirizzo diceva che cosa mancava ma non
           dove. */
        .campo-errore { color: #b91c1c; font-size: 12.5px; margin: 6px 0 0; }
        .field-input:not([type="radio"]):not([type="checkbox"]) {
            width: 100%; min-height: 44px; padding: 10px 14px;
            border-radius: 9px; border: 1px solid var(--line-strong);
            background: var(--surface); color: var(--ink);
            transition: border-color .16s, box-shadow .16s, background .28s;
        }
        .field-input:focus {
            outline: none; border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15,82,196,.12);
        }
        .field-input:disabled {
            background: var(--line, #eef0f3); color: var(--ink-soft);
            cursor: not-allowed; opacity: .75;
        }
        /* .btn-outline: usato per il link "Annulla" nel form prodotto shop,
           mai definito in questo layout — stesso problema di cui sopra. */
        .btn-outline {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            min-height: 36px; padding: 0 14px; border-radius: 9px;
            background: var(--surface); color: var(--ink);
            border: 1px solid var(--line-strong); box-shadow: var(--shadow-xs);
            font-size: 13px; font-weight: 700; letter-spacing: .02em;
            text-decoration: none; cursor: pointer;
            transition: background .16s, box-shadow .16s;
        }
        .btn-outline:hover { background: var(--surface-hover); box-shadow: var(--shadow); }
        .field-inline { display: grid; grid-template-columns: minmax(0, 1fr) 180px; gap: 14px; }
        /* ── PASSWORD TOGGLE ─────────────────────────────────────────── */
        .pw-wrap { position: relative; }
        .pw-wrap input { padding-right: 42px !important; }
        .pw-eye {
            position: absolute; right: 11px; top: 50%; transform: translateY(-50%);
            background: none; border: none; cursor: pointer; padding: 4px;
            color: var(--ink-soft); display: flex; align-items: center; line-height: 1;
        }
        .pw-eye:hover { color: var(--ink); }

        /* ── PERMISSION TILES ───────────────────────────────────────── */
        .permission-grid, .role-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .check-tile {
            position: relative; display: block;
            padding: 14px 16px; border-radius: var(--radius);
            background: var(--surface-soft); border: 1px solid var(--line);
            cursor: pointer; transition: border-color .16s, background .16s;
        }
        .check-tile:hover { border-color: var(--primary); background: var(--surface); }
        .check-tile input.check-mark { position: absolute; top: 14px; right: 14px; width: 15px; height: 15px; margin: 0; accent-color: var(--primary); }
        .check-tile-copy { display: grid; gap: 6px; padding-right: 26px; }
        .check-tile-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .check-tile-head strong { font-size: 14px; line-height: 1.2; }
        .check-tile-meta {
            display: inline-flex; align-items: center; min-height: 20px; padding: 0 8px;
            border-radius: 999px; background: var(--primary-light); color: var(--primary-strong);
            font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase;
        }
        .check-tile .subtle { font-size: 12px; }
        .perm-badges { display: flex; flex-wrap: wrap; gap: 5px; }
        .perm-badge, .perm-more {
            display: inline-flex; align-items: center;
            min-height: 20px; padding: 0 7px;
            border-radius: 999px; font-size: 10px; font-weight: 700;
        }
        .perm-badge { background: var(--surface-soft); color: var(--ink-soft); border: 1px solid var(--line); }
        .perm-more  { background: var(--warning-soft); color: var(--warning); border: 1px solid rgba(120,53,15,.15); }
        .perm-empty { font-size: 12px; color: var(--ink-soft); }

        /* ── MISC ───────────────────────────────────────────────────── */
        .form-shell { max-width: 1100px; margin: 0 auto; display: grid; gap: 20px; }
        .form-header { padding: 22px 26px; font-size: 28px; font-weight: 700; letter-spacing: -.02em; }
        .timeline-item {
            display: grid; gap: 10px; padding: 14px 16px;
            border-radius: var(--radius-sm); background: var(--surface);
            border: 1px solid var(--line);
            box-shadow: var(--shadow-xs);
            transition: background .2s, border-color .2s, box-shadow .2s;
        }
        .timeline-item:hover { border-color: var(--line-strong); background: var(--surface); box-shadow: var(--shadow); }
        .empty-state {
            padding: 22px; text-align: center;
            border-radius: var(--radius); border: 1.5px dashed var(--line-strong);
            background: var(--surface-soft); color: var(--ink-soft);
        }
        .section-title-band { display: none; }

        /* ── COMPACT-FIRST: riduzione spazi verticali globali ────────── */
        /* hero-strip: numeri più piccoli e meno margine */
        .hero-strip .section-title { font-size: 20px !important; }
        .hero-strip { margin-bottom: 12px !important; }
        /* stat-card: meno padding interno */
        .stat-card { padding: 14px 16px !important; }
        /* page-intro: riduci h2 e descrizione */
        .page-intro { padding: 12px 16px; margin-bottom: 10px; }
        .page-intro h2 { font-size: 17px; margin: 0; }
        .page-intro p { font-size: 12px; margin: 2px 0 0; line-height: 1.4; }
        /* section-head: meno margine inferiore */
        .section-head { margin-bottom: 8px !important; }
        /* field-grid: gap ridotto */
        .field-grid { gap: 10px !important; }
        /* form-actions: meno margine sopra */
        .form-actions { margin-top: 10px !important; }
        /* light-card: meno padding */
        .light-card { padding: 14px 16px !important; }
        /* data-table: righe più compatte */
        .data-table th, .data-table td { padding: 7px 10px !important; font-size: 13px; }
        .data-table thead th { padding: 6px 10px !important; }

        /* ── RESPONSIVE ─────────────────────────────────────────────── */
        @media (max-width: 1280px) {
            :root { --nav-w: 236px; }
            .sidebar { padding: 16px 10px; }
            .hero-strip, .info-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 980px) {
            /* .catalog-grid NON e' qui: il catalogo ha la sua scaletta di colonne
               (5 / 3 / 2) piu' su, e a una colonna non ci va mai. */
            .portal-grid, .summary-grid, .delegate-grid, .admin-grid, .grid-cards,
            .spotlight-grid, .stats-grid, .hero-strip, .entity-grid,
            .info-grid, .form-split, .tile-grid, .permission-grid, .role-grid {
                grid-template-columns: 1fr;
            }
            .content-shell { padding: 14px; }
            .topbar { padding: 10px 14px; }
            .page-intro { padding: 14px 16px; }
        }
        @media (max-width: 720px) {
            .topbar { flex-direction: column; align-items: flex-start; }
            .topbar-tools, .quick-actions, .page-actions, .form-actions { width: 100%; }
            .cta, .logout-btn { width: 100%; }
            .field-inline { grid-template-columns: 1fr; }
            /* display:block/overflow-x:auto for .transactions-table, .admin-table
               is now set at the base rule above, applying at every breakpoint. */
        }

        /* ── MOBILE HAMBURGER + SIDEBAR OVERLAY ────────────────────── */
        .hamburger-btn {
            display: none;
            background: none;
            border: 1.5px solid var(--line);
            cursor: pointer;
            padding: 7px 9px;
            border-radius: 10px;
            color: var(--ink);
            flex-direction: column;
            gap: 4px;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .hamburger-btn span {
            display: block;
            width: 18px;
            height: 2px;
            background: currentColor;
            border-radius: 2px;
            transition: transform .22s, opacity .22s, width .22s;
        }
        .hamburger-btn.open span:nth-child(1) { transform: translateY(6px) rotate(45deg); }
        .hamburger-btn.open span:nth-child(2) { opacity: 0; width: 0; }
        .hamburger-btn.open span:nth-child(3) { transform: translateY(-6px) rotate(-45deg); }

        .sidebar-overlay {
            display: none;
            position: fixed; inset: 0;
            background: rgba(0,0,0,.45);
            z-index: 999;
            opacity: 0;
            pointer-events: none;
            transition: opacity .28s;
        }

        @media (min-width: 769px) {
            .app-shell {
                display: grid !important;
                grid-template-columns: var(--nav-w) minmax(0, 1fr) !important;
                align-items: start;
            }
            .app-shell > .sidebar {
                grid-column: 1;
                grid-row: 1;
            }
            .app-shell > .content-shell {
                grid-column: 2;
                grid-row: 1;
                min-width: 0;
            }
        }

        /* ── MENU A ICONE (RAIL) ─ 08/09/2026 ───────────────────────
           PERCHE': con la barra dei filtri dello shop aperta, il menu disteso
           (272) piu' i filtri (264) si prendono il 39% di una finestra da 1440
           e il catalogo scende da cinque colonne a quattro. A icone la cornice
           torna al 24% e le cinque colonne tornano. Vale su tutto il portale,
           non solo sullo shop: e' il menu a stringersi, non lo shop.
           SOTTO I 769px NON SI APPLICA: li' il menu e' gia' un pannello fuori
           schermo con l'hamburger, e un rail sopra un pannello non vuol dire
           niente. */
        .rail-btn { display: none; }

        @media (min-width: 769px) {
            html.nav-rail { --nav-w: 68px; }
            html.nav-rail .sidebar { padding: 20px 8px; overflow-x: hidden; }

            /* IL PEZZO CHE NON SI VEDE FINCHE' NON SI GUARDA (08/09/2026).
               .sidebar-inner e' una griglia: la sua colonna e' larga quanto il
               contenuto piu' largo (min-content), e con la larghezza scesa a
               68px il contenuto restava a 140 e le icone uscivano mezze dal
               bordo. minmax(0, 1fr) toglie alla colonna il diritto di allargarsi
               oltre il contenitore; min-width:0 fa lo stesso ai figli flex. */
            html.nav-rail .sidebar-inner,
            html.nav-rail .sidebar-nav,
            html.nav-rail .sidebar-nav-group,
            html.nav-rail .nav-group,
            html.nav-rail .nav-group-items { grid-template-columns: minmax(0, 1fr); }
            html.nav-rail .sidebar-inner > *,
            html.nav-rail .sidebar-panel > *,
            html.nav-rail .brand-lockup,
            html.nav-rail .sidebar-link,
            html.nav-rail .nav-group-btn { min-width: 0; }
            html.nav-rail .sidebar-panel { padding: 8px 6px; }
            html.nav-rail .brand-lockup { padding: 8px; justify-content: center; }
            html.nav-rail .brand-mark { width: 40px; height: 40px; border-radius: 12px; }
            html.nav-rail .brand-mark img { width: 22px; height: 30px; }
            html.nav-rail .brand-mark .brand-k { width: 22px; height: 27px; }

            /* Via tutto cio' che e' parola. Resta l'icona, che e' il menu. */
            html.nav-rail .brand-copy,
            html.nav-rail .sidebar-section-label,
            html.nav-rail .sidebar-sublink,
            html.nav-rail .nav-group-btn-label,
            html.nav-rail .nav-group-arrow,
            html.nav-rail .sidebar-note,
            html.nav-rail .sidebar-user > *:not(.sidebar-avatar),
            html.nav-rail .sidebar-link > span:not(.nav-icon):not(.nav-count) { display: none; }

            html.nav-rail .sidebar-link,
            html.nav-rail .nav-group-btn { justify-content: center; padding-left: 4px; padding-right: 4px; position: relative; }
            html.nav-rail .nav-group-items .sidebar-link { padding-left: 4px; }
            /* a icone il gruppo e' solo l'icona: via chevron, conteggio, linea dei figli */
            html.nav-rail .nav-group-count { display: none; }
            html.nav-rail .nav-sub-count,
            html.nav-rail .nav-sub-toggle { display: none; }
            html.nav-rail .sidebar-nav-group.is-collapsible { display: none; }
            html.nav-rail .nav-group-btn { padding: 4px; background: transparent; border-color: transparent; }
            html.nav-rail .nav-group-btn.open { background: rgba(59,130,246,.16); border-color: rgba(96,165,250,.38); }
            html.nav-rail .nav-group-items { margin-left: 0; }
            html.nav-rail .nav-group-items.open { padding: 2px 0 4px 0; border-left: 0; }
            html.nav-rail .nav-group-items .sidebar-link { padding: 4px; }
            html.nav-rail .nav-group-items .sidebar-link .nav-icon { width: 30px; height: 30px; border-radius: 9px; font-size: 10px; background: rgba(255,255,255,.1); }
            html.nav-rail .nav-group-items .sidebar-link.active .nav-icon { background: var(--primary); }
            html.nav-rail .sidebar-user { justify-content: center; }

            /* Il numerino del carrello non ha piu' una riga su cui stare:
               diventa un bollo sull'angolo dell'icona. */
            html.nav-rail .nav-count {
                position: absolute; top: 2px; right: 6px; margin-left: 0;
                min-width: 16px; height: 16px; padding: 0 4px; font-size: 9px;
            }

            /* "Esci dal pannello" non ci sta: resta il simbolo. */
            html.nav-rail .logout-btn { font-size: 0; padding: 0; }
            html.nav-rail .logout-btn::after { content: '\21BA'; font-size: 16px; font-weight: 700; }

            /* Il bottone che apre e chiude, nella barra in alto.
               IL DEFAULT STA SOPRA, FUORI DALLA MEDIA (imparato a mani in
               pasta l'08/09): scritto sotto, a parita' di specificita' avrebbe
               vinto lui e il bottone sarebbe rimasto invisibile su desktop —
               senza errori, senza test rossi, semplicemente non c'era. */
            .rail-btn {
                display: grid; place-items: center;
                width: 34px; height: 34px; flex: 0 0 34px;
                border: 1.5px solid var(--line); border-radius: 10px;
                background: var(--surface); color: var(--ink-soft);
                font-size: 15px; font-weight: 700; line-height: 1; cursor: pointer;
                transition: background .16s, color .16s, transform .22s;
            }
            .rail-btn:hover { background: var(--surface-hover); color: var(--ink); }
            html.nav-rail .rail-btn { transform: rotate(180deg); }
        }

        @media (max-width: 768px) {
            .app-shell { display: block; }
            .sidebar {
                position: fixed !important;
                top: 0; left: 0;
                width: 280px !important;
                height: 100vh !important;
                overflow-y: auto !important;
                z-index: 1000;
                padding: 20px 14px !important;
                transform: translateX(-100%);
                transition: transform .28s cubic-bezier(.4,0,.2,1);
            }
            .sidebar.is-open { transform: translateX(0) !important; }
            .sidebar.is-open { touch-action: pan-y; user-select: none; }
            /* Lock page scroll while sidebar is open (prevents scroll-through) */
            body.sidebar-open { overflow: hidden; }
            .sidebar-overlay { display: block; }
            .sidebar-overlay.is-open { opacity: 1; pointer-events: auto; }
            .hamburger-btn { display: flex !important; }
            .topbar { flex-direction: row !important; align-items: center !important; flex-wrap: nowrap !important; gap: 10px !important; }
            .topbar-title { flex: 1; min-width: 0; }
            .topbar-title h1 { font-size: 16px !important; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .topbar-title p { display: none; }
            .topbar-tools { width: auto !important; min-width: 0 !important; flex-wrap: nowrap !important; overflow: hidden; }
            .company-switch { display: none !important; }
            .account-switcher-wrap { display: none !important; }
            .topbar-tools .pill { display: none !important; }
        }

        /* ── BOTTOM NAVIGATION BAR ──────────────────────────────────── */
        .mobile-bottom-nav {
            display: none;
            position: fixed;
            bottom: 0; left: 0; right: 0;
            background: var(--surface);
            border-top: 1.5px solid var(--line);
            box-shadow: 0 -2px 20px rgba(10,30,60,.10);
            z-index: 900;
            padding-bottom: env(safe-area-inset-bottom, 0px);
        }
        .mobile-bottom-nav-inner {
            display: flex;
            height: 58px;
            align-items: stretch;
        }
        .mobile-tab {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;
            padding: 6px 2px;
            color: var(--ink-muted);
            font-size: 10px;
            font-weight: 600;
            text-decoration: none;
            background: none;
            border: none;
            cursor: pointer;
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
            user-select: none;
            transition: color .15s, background .15s;
            border-radius: 0;
        }
        .mobile-tab.active { color: var(--primary); }
        .mobile-tab:active { background: var(--surface-hover); }
        .mobile-tab-icon { font-size: 19px; line-height: 1; }
        .mobile-tab-label { font-size: 9px; font-weight: 700; letter-spacing: .03em; text-transform: uppercase; }
        /* Active indicator line */
        .mobile-tab { position: relative; }
        .mobile-tab.active::before {
            content: "";
            position: absolute;
            top: 0; left: 20%; right: 20%;
            height: 2.5px;
            background: var(--primary);
            border-radius: 0 0 3px 3px;
        }
        /* QR tab centrale — stile CTA prominente */
        .mobile-tab--qr {
            flex: 0 0 72px;
            position: relative;
            margin: -10px 4px 0;
        }
        .mobile-tab--qr .mobile-tab-qr-inner {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: var(--primary);
            color: #fff;
            box-shadow: 0 4px 14px rgba(15,82,196,.45);
            margin: 0 auto;
        }
        .mobile-tab--qr .mobile-tab-qr-inner svg { width: 22px; height: 22px; }
        .mobile-tab--qr .mobile-tab-label { color: var(--primary); margin-top: 2px; font-size: 9px; }
        .mobile-tab--qr:active .mobile-tab-qr-inner { transform: scale(.94); }

        /* ── MOBILE APP EXPERIENCE ──────────────────────────────────── */
        @media (max-width: 768px) {
            /* Global touch polish */
            a, button { -webkit-tap-highlight-color: transparent; touch-action: manipulation; }
            * { -webkit-font-smoothing: antialiased; }

            /* Show bottom nav for portal users */
            .has-bottom-nav .mobile-bottom-nav { display: block; }

            /* Padding bottom per non coprire contenuto con bottom nav */
            .has-bottom-nav .content-shell {
                padding-bottom: calc(68px + env(safe-area-inset-bottom, 0px)) !important;
            }

            /* Sidebar: momentum scroll + no overscroll */
            .sidebar { -webkit-overflow-scrolling: touch; overscroll-behavior: contain; }

            /* Previeni auto-zoom iOS su input (richiede font-size ≥ 16px) */
            input:not([type=checkbox]):not([type=radio]),
            select, textarea {
                font-size: 16px !important;
            }

            /* Touch target minimo 44px su CTA */
            .cta, .btn { min-height: 44px !important; padding-top: 10px !important; padding-bottom: 10px !important; }

            /* Topbar più compatta */
            .topbar { padding: 8px 12px !important; margin-bottom: 8px !important; border-radius: 12px !important; }

            /* Card border-radius app-like */
            .card, .card-pad, .light-card, .stat-card, .section-panel, .form-card { border-radius: 12px !important; }

            /* KPI / hero strips: 2 colonne su mobile */
            .hero-strip { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
            .kpi-strip  { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }

            /* Meno padding interno su mobile */
            .content-shell { padding: 10px !important; }
            .card-pad, .light-card { padding: 12px !important; }
            .stat-card { padding: 12px 14px !important; }

            /* Tabelle scrollabili */
            .transactions-table, .admin-table { font-size: 12px !important; }

            /* Page intro compatta */
            .page-intro { padding: 10px 14px !important; margin-bottom: 8px !important; }
            .page-intro h2 { font-size: 15px !important; }

            /* Stack azioni su tutta larghezza */
            .page-actions, .form-actions, .quick-actions { flex-direction: column !important; }
            .page-actions .cta, .form-actions .cta, .form-actions .btn { width: 100% !important; }

            /* overflow-x: clip on .content-shell is now set at the base rule above,
               applying to every breakpoint (see comment there). */
        }

        /* Pill nascosto su schermi molto piccoli (< 400px) */
        @media (max-width: 400px) {
            .topbar-tools .pill { display: none !important; }
            .topbar-tools { gap: 6px !important; }
        }
    </style>
    @stack('head')
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.min.css" rel="stylesheet">
    <style>
        .ts-wrapper { flex: 1; min-width: 0; }
        .ts-wrapper.single .ts-control { border-radius: 10px; border: 1.5px solid var(--border, #e2e8f0); background: var(--surface, #fff); color: var(--text, #1e293b); font-size: 14px; padding: 9px 36px 9px 12px; cursor: pointer; }
        .ts-wrapper.single.input-active .ts-control { border-color: #0f52c4; box-shadow: 0 0 0 3px rgba(15,82,196,.12); }
        .ts-dropdown { border-radius: 10px; border: 1.5px solid #e2e8f0; box-shadow: 0 8px 24px rgba(0,0,0,.12); font-size: 14px; margin-top: 4px; }
        .ts-dropdown .option { padding: 9px 14px; }
        .ts-dropdown .option.active { background: #0f52c4; color: #fff; }
        .ts-dropdown-content { max-height: 240px; }
        .ts-control input { color: var(--text, #1e293b) !important; }
        [data-theme="dark"] .ts-wrapper.single .ts-control,
        [data-theme="dark"] .ts-dropdown { background: #162032; color: #e2e8f0; border-color: #2d3f5a; }
        [data-theme="dark"] .ts-dropdown .option { color: #e2e8f0; }
    </style>
</head>
<body class="{{ !(auth()->user()?->canAccessBackoffice()) ? 'has-bottom-nav' : '' }}">
    @php
        $authUser = auth()->user();
        $viewer = $currentUser ?? $authUser;
        $isBackoffice = (bool) ($authUser?->canAccessBackoffice());
        // Operatore di backoffice ristretto (es. "Gestore Aziende e Prodotti", 2026-08-12): vede
        // solo le voci di menu delle sezioni per cui ha un permesso — vedi EnsureCanAccessBackoffice
        // per l'enforcement lato rotte (qui e' solo la visibilità del menu).
        $isFullBackoffice = $isBackoffice && ($authUser?->is_super_admin || $authUser?->hasPermission('backoffice.full'));
        $companyName = $isBackoffice ? 'Sala controllo' : (($currentAccount ?? null)?->display_name ?? $authUser?->company?->name ?? 'KMoney');
        $companyInitials = strtoupper(substr($companyName, 0, 2));
        $userInitials = strtoupper(substr($authUser?->name ?? 'KM', 0, 2));
        $isDelegate = (bool) ($viewer?->managed_account_id);
        $switchableAccounts = $viewer ? $viewer->switchableAccounts() : collect();
        $activeAccountId = session('active_account_id');
        $topbarTitle = $pageTitle ?? 'KMoney';
        $profileLabel = $isBackoffice ? ($authUser?->is_super_admin ? 'Superadmin' : 'Backoffice') : ($isDelegate ? 'Delegato' : (($currentAccount ?? null)?->owner_type === 'private' ? 'Privato' : 'Azienda'));
        // Visibilità menu utente (risolto una volta sola per questa request)
        $menuVis = app(\App\Services\MenuVisibilityService::class);
        $mv = fn(string $k) => $isBackoffice || $menuVis->isVisible($k, $viewer);
    @endphp
    <div class="sidebar-overlay" id="sidebar-overlay" onclick="closeSidebar()"></div>
    <div class="app-shell">
        <aside class="sidebar" id="portal-sidebar">
            <div class="sidebar-inner">
                <a href="{{ $isBackoffice ? ($isFullBackoffice ? route('admin.dashboard') : route('admin.companies.index')) : route('portal.dashboard') }}" class="brand-lockup">
                    <span class="brand-mark"><span class="brand-k">@include('partials.brand-k')</span></span>
                    <span class="brand-copy">
                        <strong>KMoney</strong>
                        <small>{{ $isBackoffice ? 'Backoffice bancario' : ($isDelegate ? 'Console delegato' : 'Conti privati e aziendali') }}</small>
                    </span>
                </a>
                <section class="sidebar-panel">
                    <p class="sidebar-section-label">Navigazione</p>
                    <nav class="sidebar-nav">
                        @if ($isBackoffice)
                            @if($isFullBackoffice)
                            <a data-ag="_bacheca" data-ao="0" class="sidebar-link {{ ($activeNav ?? '') === 'admin' ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span class="nav-icon">SA</span><span>Bacheca</span></a>
                            <div class="sidebar-nav-group">
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'admin' ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span class="subnav-icon">OV</span><span>Panoramica</span></a>
                            </div>
                            <a data-ag="persone" data-ao="1" class="sidebar-link {{ ($activeNav ?? '') === 'users' ? 'active' : '' }}" href="{{ route('admin.users.index') }}"><span class="nav-icon">US</span><span>Utenti</span></a>
                            <div class="sidebar-nav-group">
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'users' ? 'active' : '' }}" href="{{ route('admin.users.index') }}#create-user"><span class="subnav-icon">AN</span><span>Anagrafica</span></a>
                            </div>
                            <a data-ag="conti" data-ao="3" class="sidebar-link {{ ($activeNav ?? '') === 'limits' ? 'active' : '' }}" href="{{ route('admin.limits.index') }}"><span class="nav-icon">LM</span><span>Limiti</span></a>
                            <div class="sidebar-nav-group">
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'limits' ? 'active' : '' }}" href="{{ route('admin.limits.index') }}"><span class="subnav-icon">DF</span><span>Default</span></a>
                            </div>
                            <a data-ag="persone" data-ao="2" class="sidebar-link {{ ($activeNav ?? '') === 'roles' ? 'active' : '' }}" href="{{ route('admin.roles.index') }}"><span class="nav-icon">RB</span><span>Ruoli</span></a>
                            <div class="sidebar-nav-group">
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'roles' ? 'active' : '' }}" href="{{ route('admin.roles.index') }}#create-role"><span class="subnav-icon">PM</span><span>Permessi</span></a>
                            </div>
                            <a data-ag="conti" data-ao="1" class="sidebar-link {{ ($activeNav ?? '') === 'accounts' ? 'active' : '' }}" href="{{ route('admin.accounts.index') }}"><span class="nav-icon">AC</span><span>Conti</span></a>
                            @endif
                            <a data-ag="aziende" data-ao="1" class="sidebar-link {{ ($activeNav ?? '') === 'companies' ? 'active' : '' }}" href="{{ route('admin.companies.index') }}"><span class="nav-icon">AZ</span><span>Aziende</span></a>
                            <div class="sidebar-nav-group">
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'companies' ? 'active' : '' }}" href="{{ route('admin.companies.index') }}"><span class="subnav-icon">DR</span><span>Directory</span></a>
                            </div>
                            {{-- KYC da verificare (02/12/2026): prima c'era solo la tile in
                                 dashboard, quindi chi non apriva la bacheca non la vedeva mai. --}}
                            @if($isFullBackoffice || $authUser?->hasPermission('companies.read'))
                            <a data-ag="aziende" data-ao="1" class="sidebar-link {{ ($activeNav ?? '') === 'kyc' ? 'active' : '' }}" href="{{ route('admin.kyc.index') }}">
                                <span class="nav-icon">KC</span>
                                <span>KYC da verificare</span>
                                @php $kycSidebarPending = \App\Models\Company::where('kyc_status', 'under_review')->count(); @endphp
                                @if($kycSidebarPending > 0)
                                <span style="margin-left:auto;background:#ef4444;color:#fff;border-radius:999px;padding:1px 7px;font-size:10px;font-weight:700;">{{ $kycSidebarPending }}</span>
                                @endif
                            </a>
                            @endif
                            <a data-ag="aziende" data-ao="2" class="sidebar-link {{ in_array($activeNav ?? '', ['admin-listings', 'admin-listing-orders', 'admin-listing-categories', 'admin-listing-offers']) ? 'active' : '' }}" href="{{ route('admin.listings.index') }}"><span class="nav-icon">🛒</span><span>Shop</span></a>
                            <div class="sidebar-nav-group">
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'admin-listings' ? 'active' : '' }}" href="{{ route('admin.listings.index') }}"><span class="subnav-icon">MD</span><span>Moderazione</span></a>
                                @if($isFullBackoffice)
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'admin-listing-orders' ? 'active' : '' }}" href="{{ route('admin.listings.orders') }}"><span class="subnav-icon">OR</span><span>Ordini</span></a>
                                @endif
                                {{-- Gli ordini dei negozi (fase B, 27/08/2026): l'admin li
                                     gestisce per conto delle aziende dalla STESSA pagina che
                                     usa il venditore, cosi' vede quello che vede lui. Diversa
                                     da "Ordini" qui sopra, che e' la vista sui movimenti. --}}
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'vendite' ? 'active' : '' }}" href="{{ route('portal.sales.index') }}"><span class="subnav-icon">GO</span><span>Gestione ordini</span></a>
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'admin-listing-categories' ? 'active' : '' }}" href="{{ route('admin.listing-categories.index') }}"><span class="subnav-icon">CT</span><span>Categorie</span></a>
                                {{-- Attributi prodotti variabili (2026-08-25, fase D). --}}
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'admin-listing-attributes' ? 'active' : '' }}" href="{{ route('admin.listing-attributes.index') }}"><span class="subnav-icon">AT</span><span>Attributi</span></a>
                                {{-- "Offerte della settimana" (2026-08-13, richiesta di Laura): stesso
                                     livello di visibilità di Moderazione/Categorie (niente gate
                                     $isFullBackoffice — il ruolo "Gestore Aziende e Prodotti" la vede
                                     anche lui, vedi EnsureCanAccessBackoffice::ALLOWED_ROUTES_BY_PERMISSION). --}}
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'admin-listing-offers' ? 'active' : '' }}" href="{{ route('admin.listing-offers.index') }}"><span class="subnav-icon">OF</span><span>Offerte</span></a>
                            </div>
                            @if($isFullBackoffice)
                            <a data-ag="conti" data-ao="2" class="sidebar-link {{ ($activeNav ?? '') === 'transfers' ? 'active' : '' }}" href="{{ route('admin.transfers.index') }}"><span class="nav-icon">MV</span><span>Movimenti</span></a>
                            <div class="sidebar-nav-group">
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'transfers' ? 'active' : '' }}" href="{{ route('admin.transfers.index') }}"><span class="subnav-icon">ST</span><span>Storni</span></a>
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'failed-payments' ? 'active' : '' }}" href="{{ route('admin.failed-payments.index') }}"><span class="subnav-icon">NR</span><span>Non riusciti</span></a>
                                <a class="sidebar-sublink {{ ($activeNav ?? '') === 'report' ? 'active' : '' }}" href="{{ route('admin.report') }}"><span class="subnav-icon">RP</span><span>Rapporti</span></a>
                            </div>
                            @if(auth()->user()?->is_super_admin)
                            @if(config('kmoney.mlm_enabled'))
                            <a data-ag="_mlm" data-ao="0" class="sidebar-link {{ ($activeNav ?? '') === 'mlm' ? 'active' : '' }}" href="{{ route('admin.mlm.index') }}"><span class="nav-icon">MLM</span><span>MLM Agenti</span></a>
                            <div class="sidebar-nav-group">
                                <a class="sidebar-sublink" href="{{ route('admin.mlm.tree.roots') }}"><span class="subnav-icon">AB</span><span>Albero</span></a>
                                <a class="sidebar-sublink" href="{{ route('admin.mlm.clients.assign-form') }}"><span class="subnav-icon">AC</span><span>Assegna clienti</span>
                                    @php $unattachedClientsSidebarCount = \App\Models\User::where('mlm_role', 'cliente')->whereNull('mlm_client_agent_id')->count(); @endphp
                                    @if($unattachedClientsSidebarCount > 0)
                                        <span class="pill" style="background:rgba(217,119,6,.15);color:#b45309;margin-left:6px;font-size:10px;padding:1px 7px;">{{ $unattachedClientsSidebarCount }}</span>
                                    @endif
                                </a>
                                <a class="sidebar-sublink" href="{{ route('admin.mlm.requests.index') }}"><span class="subnav-icon">RQ</span><span>Richieste agente</span>
                                    @php $pendingAgentRequests = \App\Models\User::where('mlm_agent_request_status', 'pending')->count(); @endphp
                                    @if($pendingAgentRequests > 0)
                                        <span class="pill" style="background:rgba(217,119,6,.15);color:#b45309;margin-left:6px;font-size:10px;padding:1px 7px;">{{ $pendingAgentRequests }}</span>
                                    @endif
                                </a>
                                <a class="sidebar-sublink" href="{{ route('admin.mlm.payouts.index') }}"><span class="subnav-icon">EU</span><span>Liquidazioni</span></a>
                                <a class="sidebar-sublink" href="{{ route('admin.mlm.earnings.index') }}"><span class="subnav-icon">RP</span><span>Report guadagni</span></a>
                                <a class="sidebar-sublink" href="{{ route('admin.company-reports.index') }}"><span class="subnav-icon">SA</span><span>Segnalazioni aziende</span>
                                    @php $pendingCompanyReports = \App\Models\CompanyReport::where('status', 'pending')->count(); @endphp
                                    @if($pendingCompanyReports > 0)
                                        <span class="pill" style="background:rgba(217,119,6,.15);color:#b45309;margin-left:6px;font-size:10px;padding:1px 7px;">{{ $pendingCompanyReports }}</span>
                                    @endif
                                </a>
                            </div>
                            @endif
                            <a data-ag="sistema" data-ao="2" class="sidebar-link {{ ($activeNav ?? '') === 'audit' ? 'active' : '' }}" href="{{ route('admin.audit') }}"><span class="nav-icon">AL</span><span>Audit Log</span></a>
                            <a data-ag="sistema" data-ao="1" class="sidebar-link {{ ($activeNav ?? '') === 'analytics' ? 'active' : '' }}" href="{{ route('admin.analytics') }}"><span class="nav-icon">&#128202;</span><span>Analytics</span></a>
                            <a data-ag="ky" data-ao="2" class="sidebar-link {{ ($activeNav ?? '') === 'circuito' ? 'active' : '' }}" href="{{ route('admin.circuito') }}"><span class="nav-icon">&#128280;</span><span>Circuito KY</span></a>
                            <a data-ag="sistema" data-ao="4" class="sidebar-link {{ ($activeNav ?? '') === 'branding' ? 'active' : '' }}" href="{{ route('admin.branding') }}"><span class="nav-icon">&#127912;</span><span>Brand</span></a>
                            <a data-ag="ky" data-ao="7" class="sidebar-link {{ ($activeNav ?? '') === 'admin-nfc-cards' ? 'active' : '' }}" href="{{ route('admin.nfc-cards.index') }}"><span class="nav-icon">&#128246;</span><span>Card NFC</span></a>
                            <a data-ag="quote" data-ao="4" class="sidebar-link {{ ($activeNav ?? '') === 'admin-mandate-subscriptions' ? 'active' : '' }}" href="{{ route('admin.mandate-subscriptions.index') }}"><span class="nav-icon">AB</span><span>Abbonamenti portali</span></a>
                            <a data-ag="sistema" data-ao="3" class="sidebar-link {{ ($activeNav ?? '') === 'webhook-deliveries' ? 'active' : '' }}" href="{{ route('admin.webhook-deliveries') }}"><span class="nav-icon">WD</span><span>Log Webhook</span></a>
                            <a data-ag="aziende" data-ao="3" class="sidebar-link {{ ($activeNav ?? '') === 'admin-sectors' ? 'active' : '' }}" href="{{ route('admin.sectors.index') }}"><span class="nav-icon">ST</span><span>Settori</span></a>
                            <a data-ag="conti" data-ao="4" class="sidebar-link {{ ($activeNav ?? '') === 'admin-credit-requests' ? 'active' : '' }}" href="{{ route('admin.credit-requests.index') }}">
                                <span class="nav-icon">FD</span>
                                <span>Richieste Fido</span>
                                @php $pendingFidoCount = \App\Models\CreditLimitRequest::where('status','pending')->count(); @endphp
                                @if($pendingFidoCount > 0)
                                <span style="margin-left:auto;background:#ef4444;color:#fff;border-radius:999px;padding:1px 7px;font-size:10px;font-weight:700;">{{ $pendingFidoCount }}</span>
                                @endif
                            </a>
                            <a data-ag="ky" data-ao="1" class="sidebar-link {{ ($activeNav ?? '') === 'emit' ? 'active' : '' }}" href="{{ route('admin.ky.emit') }}"><span class="nav-icon">KY</span><span>Emissione KY</span></a>
                            <a data-ag="ky" data-ao="3" class="sidebar-link {{ ($activeNav ?? '') === 'integrity' ? 'active' : '' }}" href="{{ route('admin.integrity.index') }}"><span class="nav-icon">⚖</span><span>Integrità KY</span></a>
                            @endif
                            <a data-ag="ky" data-ao="4" class="sidebar-link {{ ($activeNav ?? '') === 'admin-ky-cards' ? 'active' : '' }}" href="{{ route('admin.ky-cards.index') }}"><span class="nav-icon">KY</span><span>KYCard</span></a>
                            <a data-ag="ky" data-ao="6" class="sidebar-link {{ ($activeNav ?? '') === 'admin-ky-bonifici' ? 'active' : '' }}" href="{{ route('admin.ky-cards.pending-transfers') }}"><span class="nav-icon">&#127968;</span><span>Bonifici KY</span></a>
                            <a data-ag="ky" data-ao="5" class="sidebar-link {{ ($activeNav ?? '') === 'admin-ky-orders' ? 'active' : '' }}" href="{{ route('admin.ky-cards.orders') }}"><span class="nav-icon">&#128203;</span><span>Ordini KYCard</span></a>
                            @if(auth()->user()->hasFullBackofficeAccess())
                            <a data-ag="ky" data-ao="8" class="sidebar-link {{ ($activeNav ?? '') === 'admin-giftcards' ? 'active' : '' }}" href="{{ route('admin.giftcards.index') }}"><span class="nav-icon">&#127873;</span><span>Gift card</span></a>
                            @endif
                            {{-- Una voce sola per le tre quote (04/09/2026): stanno tutte
                                 su /admin/quote, impostazioni in cima e pagamenti in tre
                                 schede. --}}
                            <a data-ag="quote" data-ao="1" class="sidebar-link {{ ($activeNav ?? '') === 'quote' ? 'active' : '' }}" href="{{ route('admin.quote.index') }}"><span class="nav-icon">&#127915;</span><span>Quote del circuito</span></a>
                            <a data-ag="quote" data-ao="3" class="sidebar-link {{ ($activeNav ?? '') === 'cashback' ? 'active' : '' }}" href="{{ route('admin.cashback.index') }}"><span class="nav-icon">CB</span><span>Cashback</span></a>
                            <a data-ag="quote" data-ao="2" class="sidebar-link {{ ($activeNav ?? '') === 'admin-fees' ? 'active' : '' }}" href="{{ route('admin.fees.index') }}"><span class="nav-icon">&#x1F4B0;</span><span>Commissioni</span></a>
                            <a data-ag="comm" data-ao="1" class="sidebar-link {{ ($activeNav ?? '') === 'broadcast' ? 'active' : '' }}" href="{{ route('admin.broadcast.index') }}"><span class="nav-icon">&#x1F4E2;</span><span>Comunicazioni</span></a>
                            <a data-ag="comm" data-ao="2" class="sidebar-link {{ ($activeNav ?? '') === 'admin-support' ? 'active' : '' }}" href="{{ route('admin.support.index') }}"><span class="nav-icon">&#x2753;</span><span>Assistenza</span></a>
                            <a data-ag="sistema" data-ao="5" class="sidebar-link {{ ($activeNav ?? '') === 'admin-contract' ? 'active' : '' }}" href="{{ route('admin.contract-settings') }}"><span class="nav-icon">&#x1F4DC;</span><span>Contratto</span></a>
                            <a data-ag="sistema" data-ao="6" class="sidebar-link {{ ($activeNav ?? '') === 'admin-menu-visibility' ? 'active' : '' }}" href="{{ route('admin.menu-visibility.index') }}"><span class="nav-icon">&#x1F441;</span><span>Menu utenti</span></a>
                            <a data-ag="persone" data-ao="3" class="sidebar-link {{ ($activeNav ?? '') === 'broker' ? 'active' : '' }}" href="{{ route('broker.dashboard') }}"><span class="nav-icon">BR</span><span>Operatori</span></a>
                            @endif
                        @else
                        @php
                            $an = $activeNav ?? '';
                            // Calcola quale gruppo ha una voce attiva — aperto di default
                            $grpOverview  = in_array($an, ['conto','movimenti','wallet','richieste']);
                            $grpPaga      = in_array($an, ['paga','paga-sonic','paga-codice','rate','scheduled-payments','netting']);
                            $grpIncassa   = in_array($an, ['incasso-qr','incasso-nfc','incasso-sonic','incasso-codice','link-pagamento','kit-merchant']);
                            $grpCarte     = in_array($an, ['nfc-cards','ky-cards','fido','conti']);
                            $grpCircuito  = in_array($an, ['aziende','shop','annunci','referral','invita']);
                            $grpStrumenti = in_array($an, ['report-merchant','webhooks','api-tokens','docs-api','broker']);
                        @endphp

                        {{-- ── PANORAMICA (sempre visibile, niente collasso) ── --}}
                        <div class="nav-group">
                            @if($mv('conto'))
                            <a class="sidebar-link {{ $an === 'conto' ? 'active' : '' }}" href="{{ route('portal.dashboard') }}">
                                <span class="nav-icon">🏠</span><span>{{ $isDelegate ? 'Delegato' : 'Home' }}</span>
                            </a>
                            @endif
                            @if($mv('movimenti'))
                            <a class="sidebar-link {{ $an === 'movimenti' ? 'active' : '' }}" href="{{ route('portal.movements') }}">
                                <span class="nav-icon">📋</span><span>Movimenti</span>
                            </a>
                            @endif
                            @if($mv('wallet'))
                            <a class="sidebar-link {{ $an === 'wallet' ? 'active' : '' }}" href="{{ route('portal.wallet') }}">
                                <span class="nav-icon">💳</span><span>Wallet</span>
                            </a>
                            @endif
                            @if($mv('richieste'))
                            <a class="sidebar-link {{ in_array($an, ['richieste','richieste-text']) ? 'active' : '' }}" href="{{ route('portal.requests') }}">
                                <span class="nav-icon">🔔</span><span>Richieste</span>
                            </a>
                            @endif
                        </div>

                        {{-- ── PAGA ── --}}
                        {{-- 14/08/2026: il gruppo si basava su $mv('incasso-qr') (chiave del gruppo
                             Incassa, copia-incolla) invece che sulla chiave 'paga' di "Invia KY". --}}
                        @php $showPaga = $mv('paga')||$mv('paga-sonic')||$mv('paga-codice')||$mv('rate')||$mv('scheduled-payments')||$mv('netting'); @endphp
                        @if($showPaga)
                        <div class="nav-group" data-group="paga">
                            <button class="nav-group-btn {{ $grpPaga ? 'open' : '' }}" onclick="toggleGroup(this)">
                                <span class="nav-icon" style="background:rgba(59,130,246,.25);color:#93c5fd;">↑</span>
                                <span class="nav-group-btn-label">Paga</span>
                                <span class="nav-group-arrow">▶</span>
                            </button>
                            <div class="nav-group-items {{ $grpPaga ? 'open' : '' }}">
                                @if($mv('paga'))
                                <a class="sidebar-link {{ $an === 'paga' ? 'active' : '' }}" href="{{ route('portal.invia') }}">
                                    <span class="nav-icon">💸</span><span>Invia KY</span>
                                </a>
                                @endif
                                @if($mv('paga-codice'))
                                <a class="sidebar-link {{ $an === 'paga-codice' ? 'active' : '' }}" href="{{ route('portal.paga-codice.form') }}">
                                    <span class="nav-icon">🔢</span><span>Paga Codice</span>
                                </a>
                                @endif
                                @if($mv('rate'))
                                <a class="sidebar-link {{ $an === 'rate' ? 'active' : '' }}" href="{{ route('portal.payment-plans.index') }}">
                                    <span class="nav-icon">📅</span><span>Rateizza</span>
                                </a>
                                @endif
                                @if($mv('scheduled-payments'))
                                <a class="sidebar-link {{ $an === 'scheduled-payments' ? 'active' : '' }}" href="{{ route('portal.scheduled-payments.index') }}">
                                    <span class="nav-icon">⏰</span><span>Programmati</span>
                                </a>
                                @endif
                                @if($mv('netting'))
                                <a class="sidebar-link {{ $an === 'netting' ? 'active' : '' }}" href="{{ route('portal.netting.index') }}">
                                    <span class="nav-icon">⇄</span><span>Compensa</span>
                                </a>
                                @endif
                            </div>
                        </div>
                        @endif

                        {{-- ── INCASSA ── --}}
                        @php $showIncassa = $mv('incasso-qr')||$mv('incasso-nfc')||$mv('incasso-sonic')||$mv('incasso-codice')||$mv('link-pagamento')||$mv('kit-merchant'); @endphp
                        @if($showIncassa)
                        <div class="nav-group" data-group="incassa">
                            <button class="nav-group-btn {{ $grpIncassa ? 'open' : '' }}" onclick="toggleGroup(this)">
                                <span class="nav-icon" style="background:rgba(16,185,129,.22);color:#6ee7b7;">↓</span>
                                <span class="nav-group-btn-label">Incassa</span>
                                <span class="nav-group-arrow">▶</span>
                            </button>
                            <div class="nav-group-items {{ $grpIncassa ? 'open' : '' }}">
                                @if($mv('incasso-qr'))
                                <a class="sidebar-link {{ $an === 'incasso-qr' ? 'active' : '' }}" href="{{ route('portal.incasso-qr.form') }}">
                                    <span class="nav-icon">QR</span><span>QR con importo</span>
                                </a>
                                @endif
                                @if($mv('incasso-nfc'))
                                <a class="sidebar-link {{ $an === 'incasso-nfc' ? 'active' : '' }}" href="{{ route('portal.incasso-nfc.form') }}">
                                    <span class="nav-icon">NFC</span><span>NFC</span>
                                </a>
                                @endif
                                @if($mv('incasso-codice'))
                                <a class="sidebar-link {{ $an === 'incasso-codice' ? 'active' : '' }}" href="{{ route('portal.incasso-codice.form') }}">
                                    <span class="nav-icon">🔢</span><span>Codice</span>
                                </a>
                                @endif
                                @if($mv('link-pagamento'))
                                <a class="sidebar-link {{ $an === 'link-pagamento' ? 'active' : '' }}" href="{{ route('portal.payment-links.index') }}">
                                    <span class="nav-icon">🔗</span><span>Link pagamento</span>
                                </a>
                                @endif
                                @if($mv('kit-merchant'))
                                <a class="sidebar-link {{ $an === 'kit-merchant' ? 'active' : '' }}" href="{{ route('portal.merchant-kit') }}">
                                    <span class="nav-icon">🛠️</span><span>Kit merchant</span>
                                </a>
                                @endif
                            </div>
                        </div>
                        @endif

                        {{-- ── CARTE & CONTO ── --}}
                        @php $showCarte = $mv('nfc-cards')||$mv('ky-cards')||$mv('fido')||($mv('sottoconti') && !$isDelegate && ($currentUser??$authUser)?->canCreateSubaccountsFor($currentAccount??$currentUser?->managedAccount)); @endphp
                        @if($showCarte)
                        <div class="nav-group" data-group="carte">
                            <button class="nav-group-btn {{ $grpCarte ? 'open' : '' }}" onclick="toggleGroup(this)">
                                <span class="nav-icon" style="background:rgba(168,85,247,.22);color:#d8b4fe;">💳</span>
                                <span class="nav-group-btn-label">Carte & Conto</span>
                                <span class="nav-group-arrow">▶</span>
                            </button>
                            <div class="nav-group-items {{ $grpCarte ? 'open' : '' }}">
                                @if($mv('ky-cards'))
                                <a class="sidebar-link {{ $an === 'ky-cards' ? 'active' : '' }}" href="{{ route('portal.ky-cards.index') }}">
                                    <span class="nav-icon">💰</span><span>Ricarica KY</span>
                                </a>
                                @endif
                                @if($mv('nfc-cards'))
                                <a class="sidebar-link {{ $an === 'nfc-cards' ? 'active' : '' }}" href="{{ route('portal.nfc-cards.index') }}">
                                    <span class="nav-icon">📶</span><span>Card NFC</span>
                                </a>
                                @endif
                                @if($mv('fido'))
                                <a class="sidebar-link {{ $an === 'fido' ? 'active' : '' }}" href="{{ route('portal.fido') }}">
                                    <span class="nav-icon">FD</span><span>Fido</span>
                                </a>
                                @endif
                                @if($mv('sottoconti') && !$isDelegate && ($currentAccount??$currentUser?->managedAccount??null) !== null && ($currentUser??$authUser)?->canCreateSubaccountsFor($currentAccount??$currentUser?->managedAccount))
                                <a class="sidebar-link {{ $an === 'conti' ? 'active' : '' }}" href="{{ route('portal.accounts.structure') }}">
                                    <span class="nav-icon">SC</span><span>Sottoconti</span>
                                </a>
                                @endif
                            </div>
                        </div>
                        @endif

                        {{-- ── CIRCUITO ── --}}
                        {{-- "Segnala un'azienda" (29/07/2026): visibile a tutti i clienti per default.
                             Dal 14/08/2026 ha una sua chiave menu-visibility ('company-reports', ON di
                             default) invece di essere legata al solo account_holder_type === 'private':
                             così resta visibile anche alle aziende con le altre voci Circuito spente,
                             e l'admin può comunque nasconderla. --}}
                        @php
                            $cuViewer = $currentUser ?? $authUser;
                            $canMkt   = (bool) $cuViewer?->canAccessMarketplace();
                            $canPlan  = ($canMkt || $cuViewer?->is_super_admin) && $cuViewer?->company_id;
                            $showCircuito = ($mv('aziende') && $cuViewer?->canViewCompaniesDirectory())
                                || $mv('shop') || $mv('shop-offers') || $mv('cart')
                                || $mv('ordini')
                                || ($mv('vendite') && ($cuViewer?->canAccessBackoffice() || ($canMkt && $cuViewer?->company_id)))
                                || ($mv('plan') && $canPlan)
                                || $mv('annunci')
                                || $mv('invita')
                                || $mv('company-reports');
                        @endphp
                        @if($showCircuito)
                        <div class="nav-group" data-group="circuito">
                            <button class="nav-group-btn {{ $grpCircuito ? 'open' : '' }}" onclick="toggleGroup(this)">
                                <span class="nav-icon" style="background:rgba(234,179,8,.18);color:#fde047;">🌐</span>
                                <span class="nav-group-btn-label">Circuito</span>
                                <span class="nav-group-arrow">▶</span>
                            </button>
                            <div class="nav-group-items {{ $grpCircuito ? 'open' : '' }}">
                                @if($mv('aziende') && $cuViewer?->canViewCompaniesDirectory())
                                <a class="sidebar-link {{ $an === 'aziende' ? 'active' : '' }}" href="{{ route('portal.companies') }}">
                                    <span class="nav-icon">🏢</span><span>Directory</span>
                                </a>
                                @endif
                                {{-- 27/08/2026, segnalato da Laura: Shop, Carrello e
                                     Offerte NON dipendono piu' da `$canMkt`.
                                     Il permesso marketplace serve a PUBBLICARE un
                                     prodotto (ListingController::create/store); sfogliare
                                     il catalogo, riempire il carrello e passare in cassa
                                     sono aperti a chiunque stia nel portale — nessuna di
                                     quelle rotte lo controlla. Il menu era piu' severo
                                     della realta' e nascondeva pagine che l'utente poteva
                                     benissimo aprire scrivendone l'indirizzo: chi aveva
                                     due cose nel carrello non trovava il link al carrello.
                                     Restano tutte spegnibili dalle loro chiavi. --}}
                                @if($mv('shop'))
                                <a class="sidebar-link {{ $an === 'shop' ? 'active' : '' }}" href="{{ route('portal.shop') }}">
                                    <span class="nav-icon">🛒</span><span>Shop</span>
                                </a>
                                @endif
                                {{-- Carrello (2026-08-25, fase C). Il numerino arriva da un
                                     view composer in AppServiceProvider: serve su ogni pagina,
                                     non solo nello shop. --}}
                                @if($mv('cart'))
                                <a class="sidebar-link {{ $an === 'cart' ? 'active' : '' }}" href="{{ route('portal.cart') }}">
                                    <span class="nav-icon">🧺</span>
                                    <span>Carrello</span>
                                    {{-- Il numerino c'e' SEMPRE nel markup, nascosto
                                         quando e' a zero: cosi' il JavaScript che
                                         aggiunge al carrello senza ricaricare la
                                         pagina ha qualcosa da aggiornare anche al
                                         primo prodotto (27/08/2026). --}}
                                    <span class="nav-count" data-carrello-conteggio {{ ($cartCount ?? 0) < 1 ? 'hidden' : '' }}>{{ $cartCount ?? 0 }}</span>
                                </a>
                                @endif
                                {{-- Ordini (fase B, 27/08/2026).

                                     "I miei ordini" NON e' dietro a `$canMkt`, a
                                     differenza di Shop e Carrello: e' lo storico dei
                                     PROPRI acquisti, e chi ha comprato deve poterlo
                                     rivedere anche il giorno in cui gli venisse tolto
                                     il permesso marketplace. La pagina si limita da
                                     sola - senza ordini mostra lo stato vuoto - e resta
                                     comunque spegnibile dalla sua chiave.
                                     (Segnalato da Laura il 27/08: da utenza privata la
                                     voce non compariva.)

                                     "Ordini ricevuti" invece e' roba da negozio, e
                                     l'admin la usa per gestire gli ordini per conto
                                     delle aziende. --}}
                                @if($mv('ordini'))
                                <a class="sidebar-link {{ $an === 'ordini' ? 'active' : '' }}" href="{{ route('portal.orders.index') }}">
                                    <span class="nav-icon">📦</span><span>I miei ordini</span>
                                </a>
                                @endif
                                @if($mv('vendite') && ($cuViewer?->canAccessBackoffice() || ($canMkt && $cuViewer?->company_id)))
                                <a class="sidebar-link {{ $an === 'vendite' ? 'active' : '' }}" href="{{ route('portal.sales.index') }}">
                                    <span class="nav-icon">🧾</span><span>{{ $cuViewer?->canAccessBackoffice() ? 'Ordini dei negozi' : 'Ordini ricevuti' }}</span>
                                </a>
                                @endif
                                {{-- "Offerte della settimana" (2026-08-13, richiesta di Laura): stesso
                                     requisito di accesso del link Shop, ma dal 14/08/2026 con chiave
                                     menu-visibility propria ('shop-offers') così si può spegnere da sola. --}}
                                @if($mv('shop-offers'))
                                <a class="sidebar-link {{ $an === 'shop-offers' ? 'active' : '' }}" href="{{ route('portal.shop.offers') }}">
                                    <span class="nav-icon">🔥</span><span>Offerte della settimana</span>
                                </a>
                                @endif
                                @if($mv('plan') && $canPlan)
                                <a class="sidebar-link {{ $an === 'plan' ? 'active' : '' }}" href="{{ route('portal.plan.index') }}">
                                    <span class="nav-icon">💎</span><span>Il mio piano</span>
                                </a>
                                @endif
                                {{-- Come sopra: `AnnouncementController::index()` non
                                     controlla `canAccessAnnouncements()`, la bacheca si
                                     legge e basta. --}}
                                @if($mv('annunci'))
                                <a class="sidebar-link {{ $an === 'annunci' ? 'active' : '' }}" href="{{ route('portal.announcements') }}">
                                    <span class="nav-icon">📣</span><span>Annunci</span>
                                </a>
                                @endif
                                @if($mv('invita'))
                                <a class="sidebar-link {{ $an === 'referral' ? 'active' : '' }}" href="{{ route('portal.referral') }}">
                                    <span class="nav-icon">🎁</span><span>Invita un amico</span>
                                </a>
                                @endif
                                @if($mv('company-reports'))
                                <a class="sidebar-link {{ $an === 'company-reports' ? 'active' : '' }}" href="{{ route('portal.company-reports.index') }}">
                                    <span class="nav-icon">&#127970;</span><span>Segnala un'azienda</span>
                                </a>
                                @endif
                            </div>
                        </div>
                        @endif

                        {{-- ── STRUMENTI ── --}}
                        @php
                            $canDev = !$isDelegate && ($currentUser??$authUser)?->canAccessBackoffice();
                            // "|| config('kmoney.mlm_enabled')" (2026-07-29, punto 2): senza questo
                            // il gruppo "Strumenti" — e quindi la voce "Lavora con noi"/gli strumenti
                            // agente sotto — poteva restare completamente nascosto a un cliente che
                            // avesse tutte le altre voci (report, webhook, help, ecc.) disattivate da
                            // menu-visibility, impedendogli di trovare il percorso "diventa agente".
                            // 14/08/2026: le voci MLM hanno ora una chiave menu-visibility ciascuna,
                            // quindi il gruppo si apre solo se ne resta almeno una accesa (prima
                            // bastava mlm_enabled e il gruppo poteva restare vuoto).
                            $mlmOn         = (bool) config('kmoney.mlm_enabled');
                            $viewerIsAgent = $mlmOn && (bool) $cuViewer?->isMlmAgent();
                            $mlmKeys       = $viewerIsAgent
                                ? ['mlm-agent-contract','mlm-struttura','mlm-clienti','mlm-company-reports','mlm-invitati','mlm-registra-agente','mlm-guadagni','mlm-prelievi','mlm-payment-details']
                                : ['mlm-agent-request'];
                            $showMlm = $mlmOn && collect($mlmKeys)->contains(fn($k) => $mv($k));
                            $showStrumenti = $mv('report-merchant')||($mv('webhooks')&&$canDev)||($mv('api-tokens')&&$canDev)||($mv('docs-api')&&$canDev)||($mv('operatore')&&(($currentUser??$authUser)?->hasRole('broker')||$isBackoffice))||$mv('help')||$showMlm;
                        @endphp
                        @if($showStrumenti)
                        <div class="nav-group" data-group="strumenti">
                            <button class="nav-group-btn {{ $grpStrumenti ? 'open' : '' }}" onclick="toggleGroup(this)">
                                <span class="nav-icon" style="background:rgba(148,163,184,.15);color:#94a3b8;">⚙️</span>
                                <span class="nav-group-btn-label">Strumenti</span>
                                <span class="nav-group-arrow">▶</span>
                            </button>
                            <div class="nav-group-items {{ $grpStrumenti ? 'open' : '' }}">
                                @if($mv('report-merchant'))
                                <a class="sidebar-link {{ $an === 'report-merchant' ? 'active' : '' }}" href="{{ route('portal.merchant-report') }}">
                                    <span class="nav-icon">📊</span><span>Report</span>
                                </a>
                                @endif
                                @if($mv('webhooks') && $canDev)
                                <a class="sidebar-link {{ $an === 'webhooks' ? 'active' : '' }}" href="{{ route('portal.webhooks.index') }}">
                                    <span class="nav-icon">WH</span><span>Webhook</span>
                                </a>
                                @endif
                                @if($mv('api-tokens') && $canDev)
                                <a class="sidebar-link {{ $an === 'api-tokens' ? 'active' : '' }}" href="{{ route('portal.api-tokens.index') }}">
                                    <span class="nav-icon">API</span><span>Token API</span>
                                </a>
                                @endif
                                @if($mv('docs-api') && $canDev)
                                <a class="sidebar-link {{ $an === 'docs-api' ? 'active' : '' }}" href="{{ route('portal.docs-api') }}">
                                    <span class="nav-icon">📖</span><span>Docs API</span>
                                </a>
                                @endif
                                @if($mv('operatore') && (($currentUser??$authUser)?->hasRole('broker') || ($authUser?->hasFullBackofficeAccess() ?? false)))
                                <a class="sidebar-link {{ $an === 'broker' ? 'active' : '' }}" href="{{ route('broker.dashboard') }}">
                                    <span class="nav-icon">BR</span><span>Operatore</span>
                                </a>
                                @endif
                                @if($mlmOn)
                                @if($viewerIsAgent)
                                @if($mv('mlm-agent-contract'))
                                <a class="sidebar-link {{ $an === 'mlm-agent-contract' ? 'active' : '' }}" href="{{ route('portal.mlm.agent-contract.view') }}">
                                    <span class="nav-icon">&#128220;</span><span>Il mio contratto</span>
                                </a>
                                @endif
                                @if($mv('mlm-struttura'))
                                <a class="sidebar-link {{ $an === 'mlm-struttura' ? 'active' : '' }}" href="{{ route('portal.mlm.struttura') }}">
                                    <span class="nav-icon">&#127795;</span><span>La mia struttura</span>
                                </a>
                                @endif
                                @if($mv('mlm-clienti'))
                                <a class="sidebar-link {{ $an === 'mlm-clienti' ? 'active' : '' }}" href="{{ route('portal.mlm.clienti') }}">
                                    <span class="nav-icon">&#128101;</span><span>I miei clienti</span>
                                </a>
                                @endif
                                @if($mv('mlm-company-reports'))
                                <a class="sidebar-link {{ $an === 'mlm-company-reports' ? 'active' : '' }}" href="{{ route('portal.mlm.company-reports.index') }}">
                                    <span class="nav-icon">&#127970;</span><span>Segnalazioni aziende</span>
                                    @php $pendingMyCompanyReports = \App\Models\CompanyReport::where('agent_user_id', ($currentUser??$authUser)?->id)->where('status', 'pending')->count(); @endphp
                                    @if($pendingMyCompanyReports > 0)
                                        <span class="pill" style="background:rgba(217,119,6,.15);color:#b45309;margin-left:6px;font-size:10px;padding:1px 7px;">{{ $pendingMyCompanyReports }}</span>
                                    @endif
                                </a>
                                @endif
                                @if($mv('mlm-invitati'))
                                <a class="sidebar-link {{ $an === 'mlm-invitati' ? 'active' : '' }}" href="{{ route('portal.mlm.invitati') }}">
                                    <span class="nav-icon">&#9993;</span><span>I miei inviti</span>
                                </a>
                                @endif
                                @if($mv('mlm-registra-agente'))
                                <a class="sidebar-link {{ $an === 'mlm-registra-agente' ? 'active' : '' }}" href="{{ route('portal.mlm.agent-create.show') }}">
                                    <span class="nav-icon">&#128100;</span><span>Registra agente</span>
                                </a>
                                @endif
                                @if($mv('mlm-guadagni'))
                                <a class="sidebar-link {{ $an === 'mlm-guadagni' ? 'active' : '' }}" href="{{ route('portal.mlm.earnings') }}">
                                    <span class="nav-icon">&#128200;</span><span>I miei guadagni</span>
                                </a>
                                @endif
                                @if($mv('mlm-prelievi'))
                                <a class="sidebar-link {{ $an === 'mlm-prelievi' ? 'active' : '' }}" href="{{ route('portal.mlm.prelievi') }}">
                                    <span class="nav-icon">&euro;</span><span>Prelievi</span>
                                </a>
                                @endif
                                @if($mv('mlm-payment-details'))
                                <a class="sidebar-link {{ $an === 'mlm-payment-details' ? 'active' : '' }}" href="{{ route('portal.mlm.payment-details.edit') }}">
                                    <span class="nav-icon">KY</span><span>Dati bancari KNM</span>
                                </a>
                                @endif
                                @else
                                {{-- "Lavora con noi" (punto 2, 2026-07-29, richiesta di Laura): visibile
                                     solo a chi è già cliente registrato (questo blocco sidebar esiste solo
                                     nel portale, quindi dopo login) e SOLO se non è già agente/in attesa di
                                     firma contratto (vedi MlmAgentRequestController::show). Porta alla
                                     spiegazione + richiesta di adesione come agente KNM. --}}
                                @if($mv('mlm-agent-request'))
                                <a class="sidebar-link {{ $an === 'mlm-agent-request' ? 'active' : '' }}" href="{{ route('portal.mlm.agent-request.show') }}">
                                    <span class="nav-icon">&#128188;</span><span>Lavora con noi</span>
                                </a>
                                @endif
                                @endif
                                @endif
                                @if($mv('help'))
                                <a class="sidebar-link {{ $an === 'help' ? 'active' : '' }}" href="{{ route('help.index') }}">
                                    <span class="nav-icon">❓</span><span>Assistenza</span>
                                </a>
                                @endif
                            </div>
                        </div>
                        @endif

                        @endif
                    </nav>
                </section>
                <section class="sidebar-panel">
                    <p class="sidebar-section-label">Presidio</p>
                    <p class="sidebar-note">{{ $isBackoffice ? 'Vista centrale per governare utenze, conti, limiti operativi e movimenti senza impersonare i clienti.' : ($isDelegate ? 'Console essenziale per il delegato con saldo, disponibilità e limiti residui del sottoconto assegnato.' : 'Un unico ambiente operativo per conto principale, sottoconti e movimenti del circuito.') }}</p>
                </section>
                <section class="sidebar-panel">
                    <div class="sidebar-user">
                        <div class="sidebar-avatar">{{ $userInitials }}</div>
                        <div>
                            <strong>{{ $authUser?->name }}</strong>
                            <span>{{ $authUser?->email }}</span>
                        </div>
                    </div>
                    @if(!$isBackoffice && $mv('profile') && ($currentAccount ?? null)?->owner_type !== 'private')
                    <a class="sidebar-link {{ ($activeNav ?? '') === 'profile' ? 'active' : '' }}" href="{{ route('portal.profile.edit') }}" style="margin-bottom:2px;">
                        <span class="nav-icon">PF</span><span>Profilo azienda</span>
                        @php
                            $__company = auth()->user()?->company;
                            $__filled = collect(['sector','tagline','description','city','website','phone','email'])
                                ->filter(fn($f) => !empty($__company?->{$f}))->count();
                            $__hasSocial = $__company && ($__company->linkedin_url || $__company->instagram_url || $__company->facebook_url);
                            $__pct = $__company ? round((($__filled + ($__hasSocial ? 1 : 0)) / 8) * 100) : 0;
                        @endphp
                        @if($__pct < 100)
                            <span style="margin-left:auto;font-size:10px;background:#7c3aed;color:#ede9fe;border-radius:4px;padding:1px 5px;font-weight:700;">{{ $__pct }}%</span>
                        @else
                            <span style="margin-left:auto;font-size:10px;background:#065f46;color:#d1fae5;border-radius:4px;padding:1px 5px;font-weight:700;">OK</span>
                        @endif
                    </a>
                    @endif
                    @if(!$isBackoffice && $mv('profilo-personale') && ($currentAccount ?? null)?->owner_type === 'private')
                    <a class="sidebar-link {{ ($activeNav ?? '') === 'profilo' ? 'active' : '' }}" href="{{ route('portal.personal-profile.edit') }}" style="margin-bottom:2px;">
                        <span class="nav-icon">👤</span><span>Il mio profilo</span>
                    </a>
                    @endif
                    @if($mv('security'))
                    <a class="sidebar-link {{ ($activeNav ?? '') === 'security' ? 'active' : '' }}" href="{{ route('portal.security') }}" style="margin-bottom:6px;">
                        <span class="nav-icon">2F</span><span>Sicurezza</span>
                        @if(auth()->user()?->hasTwoFactorEnabled())
                            <span style="margin-left:auto;font-size:10px;background:#065f46;color:#d1fae5;border-radius:4px;padding:1px 5px;font-weight:700;">ON</span>
                        @endif
                    </a>
                    @endif
                    @if($mv('login-logs'))
                    <a class="sidebar-link {{ ($activeNav ?? '') === 'sessioni' ? 'active' : '' }}" href="{{ route('portal.login-logs') }}" style="margin-bottom:6px;">
                        <span class="nav-icon">&#x1F512;</span><span>Accessi</span>
                    </a>
                    @endif
                    @if(!$isBackoffice && $mv('balance-alerts'))
                    <a class="sidebar-link {{ ($activeNav ?? '') === 'balance-alerts' ? 'active' : '' }}" href="{{ route('portal.balance-alerts.index') }}" style="margin-bottom:6px;">
                        <span class="nav-icon">&#x1F514;</span> Avvisi saldo
                    </a>
                    @endif
                    @if(!$isBackoffice && $mv('beneficiari'))
                    <a class="sidebar-link {{ ($activeNav ?? '') === 'beneficiari' ? 'active' : '' }}" href="{{ route('portal.beneficiaries.index') }}" style="margin-bottom:6px;">
                        <span class="nav-icon">&#x1F4CB;</span><span>Beneficiari</span>
                    </a>
                    @endif
                    @if(!$isBackoffice && $mv('notifications'))
                    <a class="sidebar-link {{ ($activeNav ?? '') === 'notifications' ? 'active' : '' }}" href="{{ route('portal.notification-preferences') }}" style="margin-bottom:6px;">
                        <span class="nav-icon">&#x1F514;</span><span>Notifiche</span>
                    </a>
                    @endif
                    @if($mv('email-change'))
                    <a class="sidebar-link {{ ($activeNav ?? '') === 'email-change' ? 'active' : '' }}" href="{{ route('portal.email-change') }}" style="margin-bottom:6px;">
                        <span class="nav-icon">&#x2709;</span><span>Cambia email</span>
                    </a>
                    @endif
                    {{-- Cambia profilo con impronta (visibile solo se WebAuthn disponibile e non in backoffice) --}}
                    @if(!$isBackoffice)
                    <button id="btn-switch-profile" class="switch-profile-btn" type="button">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><path d="M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
                        Cambia profilo
                    </button>
                    @endif
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button class="logout-btn" type="submit">Esci dal pannello</button>
                    </form>

                    {{-- Modal switch profilo --}}
                    <div class="switch-overlay" id="switch-overlay">
                        <div class="switch-modal">
                            <h3>Cambia profilo</h3>
                            <p>Usa la tua impronta o Face ID per accedere a un profilo diverso registrato su questo dispositivo.</p>
                            <button id="btn-switch-confirm" style="width:100%;min-height:52px;border:none;border-radius:14px;background:linear-gradient(135deg,#4d7386,#718b5c);color:#fff;font-size:16px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;" type="button">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2C8.5 2 5.5 4.1 4.2 7.1"/><path d="M3.5 12c0-1.4.3-2.7.8-3.9"/><path d="M12 22c3.5 0 6.5-2.1 7.8-5.1"/><path d="M20.5 12c0 1.4-.3 2.7-.8 3.9"/><path d="M12 8a4 4 0 0 1 4 4c0 1-.2 2-.7 2.8"/><path d="M8.5 15.2A4 4 0 0 1 8 12a4 4 0 0 1 4-4"/><path d="M12 12v.01"/></svg>
                                Autentica con impronta
                            </button>
                            <div id="switch-msg" class="switch-modal-msg"></div>
                            <button onclick="closeSwitchOverlay()" style="width:100%;margin-top:12px;border:none;background:none;color:var(--ink-muted);font-size:14px;cursor:pointer;padding:8px;">Annulla</button>
                        </div>
                    </div>
                </section>
            </div>
        </aside>
        <main class="content-shell">
            <header class="topbar">
                <button class="hamburger-btn" id="hamburger-btn" onclick="toggleSidebar()" aria-label="Menu">
                    <span></span><span></span><span></span>
                </button>
                <button class="rail-btn" id="nav-rail-btn" type="button" onclick="toggleNavRail()"
                        aria-controls="portal-sidebar" aria-expanded="true"
                        aria-label="Riduci il menu a icone" title="Riduci il menu a icone">&laquo;</button>
                <div class="topbar-title">
                    <h1>{{ $topbarTitle }}</h1>
                </div>
                @hasSection('page-actions')
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    @yield('page-actions')
                </div>
                @endif
                <div class="topbar-tools">
                    {{-- Carrello (2026-08-25, fase C): sta qui, accanto alle altre
                         icone, perche' e' l'unico posto visibile da OGNI pagina
                         del portale. Il numerino arriva dal view composer in
                         AppServiceProvider. Nessuna condizione sul permesso
                         marketplace: se uno non compra, il carrello sara'
                         semplicemente vuoto — nasconderlo a chi invece serve
                         sarebbe l'errore piu' costoso dei due. --}}
                    @if (!$isBackoffice)
                    <a href="{{ route('portal.cart') }}" class="cart-bell" title="Carrello">
                        🛒
                        <span class="notif-badge" data-carrello-conteggio data-breve {{ ($cartCount ?? 0) < 1 ? 'hidden' : '' }}>{{ ($cartCount ?? 0) > 9 ? '9+' : ($cartCount ?? 0) }}</span>
                    </a>
                    @endif
                    {{-- Campanella: visibile a tutti. Il backoffice ha la sua pagina
                         (/admin/notifiche) perche' /notifiche rimanda gli admin alla
                         dashboard (02/12/2026). --}}
                    @php $unreadCount = auth()->user()?->unreadNotifications()->count() ?? 0; @endphp
                    <a href="{{ $isBackoffice ? route('admin.notifications.index') : route('portal.notifications') }}" class="notif-bell" title="Notifiche">
                        🔔
                        @if ($unreadCount > 0)
                            <span class="notif-badge">{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>
                        @endif
                    </a>
                    <button class="theme-toggle" id="km-theme-btn" onclick="toggleTheme()" title="Cambia tema">🌙</button>
                    @if ($switchableAccounts->count() > 1)
                    <div class="account-switcher-wrap">
                        <button class="account-switcher-btn" onclick="toggleSwitcher()" type="button">
                            <span>{{ ($activeAccountId ? $switchableAccounts->firstWhere('id', $activeAccountId)?->account_name : null) ?? $companyName }}</span>
                            <span style="font-size:10px;opacity:.6;">&#9660;</span>
                        </button>
                        <div class="account-switcher-menu" id="account-switcher-menu">
                            @foreach ($switchableAccounts as $sw)
                                <form method="POST" action="{{ route('portal.switch-account') }}" style="margin:0;">
                                    @csrf
                                    <input type="hidden" name="account_id" value="{{ $sw->id }}">
                                    <button type="submit" class="account-switcher-item {{ $activeAccountId == $sw->id ? 'active-account' : '' }}">
                                        {{ $sw->account_name ?? $sw->display_name }}
                                        @if ($sw->isSubAccount())
                                            <span class="sub-badge">sub</span>
                                        @endif
                                    </button>
                                </form>
                            @endforeach
                            @if ($activeAccountId)
                                <form method="POST" action="{{ route('portal.switch-account') }}" style="margin:0;">
                                    @csrf
                                    <input type="hidden" name="account_id" value="0">
                                    <button type="submit" class="account-switcher-item" style="border-top:1px solid var(--border);color:#888;">
                                        Torna al conto principale
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                    @else
                    <div class="company-switch">
                        <div class="sidebar-avatar" style="width:36px;height:36px;border-radius:10px;font-size:13px;">{{ $companyInitials }}</div>
                        <div>
                            <small>{{ $profileLabel }}</small>
                            <strong>{{ $companyName }}</strong>
                        </div>
                    </div>
                    @endif
                    <span class="pill {{ $isBackoffice ? 'warn' : ($isDelegate ? 'warn' : 'success') }}">{{ $profileLabel }}</span>
                </div>
            </header>
            {{-- Quota di iscrizione da saldare (31/08/2026): l'utente entra e
                 vede tutto, ma finche' non paga non invia, non incassa e non
                 compra. Il banner e' l'unico avviso permanente: il resto del
                 blocco vive in EnsureRegistrationFeePaid, che pero' si fa
                 sentire solo quando l'utente prova ad agire. --}}
            @php
                $quotaIscrizioneDovuta = app(\App\Services\RegistrationFeeService::class)->isDueFor(auth()->user());
                $quotaAgenteDovuta     = app(\App\Services\AgentCodeFeeService::class)->isDueFor(auth()->user());
                // Quota di apertura conto delle aziende (03/09/2026). Entra in
                // FONDO alla stessa catena, e non a lato: due banner insieme
                // vorrebbero dire non far leggere nessuno dei due. In pratica
                // non si incrocia mai con le altre — chi ha un conto aziendale
                // non paga la quota dei privati e non fa l'agente — ma la
                // catena resta l'unico posto dove si decide quale avviso esce.
                $quotaAperturaContoDovuta = app(\App\Services\CompanyAccountFeeService::class)->isDueFor(auth()->user());
            @endphp
            @if ($quotaIscrizioneDovuta && ! request()->routeIs('portal.registration-fee.*'))
                <div class="notice error" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
                    <span>Quota di iscrizione da saldare: fino ad allora non puoi inviare KY, incassare o acquistare.</span>
                    <a class="cta" href="{{ route('portal.registration-fee.show') }}" style="padding:6px 12px;font-size:13px;">Salda ora</a>
                </div>
            @elseif ($quotaAgenteDovuta && ! $quotaIscrizioneDovuta && ! request()->routeIs('portal.mlm.agent-code-fee.*'))
                {{-- Una quota alla volta: se le dovesse entrambe vedrebbe due
                     banner rossi identici e non capirebbe quale saldare.

                     E LA QUOTA DEL BANNER DEV'ESSERE QUELLA CHE STA
                     BLOCCANDO. Fino al 02/09/2026 qui c'era solo il controllo
                     sulla rotta: sulla pagina dei 30 il primo ramo si
                     spegneva da solo e compariva il banner rosso dell'ALTRA
                     quota, con «Salda ora» che portava altrove. Chi guardava
                     leggeva «quota per il codice agente» sopra un importo di
                     30 euro e non capiva piu' cosa stesse pagando. Ora il
                     banner dei 480 esce solo quando i 30 non sono dovuti:
                     tanto e' l'ordine in cui il middleware le fa pagare. --}}
                @php
                    // Il conto e' fermo solo per chi nel circuito non e' ancora
                    // entrato pagando (02/09/2026): agli altri manca la firma,
                    // e un banner che grida «non puoi incassare» sarebbe falso.
                    $contoFermo = app(\App\Services\RegistrationFeeService::class)->isSuspendedFor(auth()->user());
                @endphp
                <div class="notice {{ $contoFermo ? 'error' : '' }}" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
                    <span>
                        @if($contoFermo)
                            Quota per il codice agente da saldare: fino ad allora non puoi inviare KY, incassare o acquistare, né firmare il contratto di nomina.
                        @else
                            Ti manca un passo per diventare agente: la quota per il codice. Il tuo conto intanto funziona normalmente.
                        @endif
                    </span>
                    <a class="cta" href="{{ route('portal.mlm.percorso') }}" style="padding:6px 12px;font-size:13px;">{{ $contoFermo ? 'Salda ora' : 'Continua' }}</a>
                </div>
            @elseif ($quotaAperturaContoDovuta && ! $quotaIscrizioneDovuta && ! $quotaAgenteDovuta && ! request()->routeIs('portal.company-account-fee.*'))
                {{-- NON rosso, e non e' una svista: questa quota non blocca
                     niente (decisione di Laura del 03/09). Il conto funziona,
                     e un banner d'allarme direbbe il falso. Insieme al
                     sollecito per email e' pero' l'unica cosa che chiede i 600
                     euro, quindi resta su tutte le pagine finche' non e'
                     saldata. --}}
                <div class="notice" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
                    <span>Quota di apertura del conto aziendale da saldare. Il conto intanto funziona normalmente.</span>
                    <a class="cta" href="{{ route('portal.company-account-fee.show') }}" style="padding:6px 12px;font-size:13px;">Salda ora</a>
                </div>
            @endif
            @if (session('portal_success'))<div class="notice success">{{ session('portal_success') }}</div>@endif
            @if (session('portal_error'))<div class="notice error">{{ session('portal_error') }}</div>@endif
            {{-- 08/09/2026: `portal_info` era usato in giro per i controller (per
                 esempio da Admin\UserController::verifyUserEmail) ma nessuno lo
                 stampava: quei messaggi sparivano e basta. --}}
            @if (session('portal_info'))<div class="notice">{{ session('portal_info') }}</div>@endif
            @if ($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
            @yield('content')
        </main>
    </div>

    <script>

        function toggleSwitcher() {
            var menu = document.getElementById('account-switcher-menu');
            if (menu) menu.classList.toggle('open');
        }
        document.addEventListener('click', function(e) {
            var wrap = document.querySelector('.account-switcher-wrap');
            var menu = document.getElementById('account-switcher-menu');
            if (menu && wrap && !wrap.contains(e.target)) {
                menu.classList.remove('open');
            }
        });

        /* ── MENU A ICONE ───────────────────────────────────────────
           La classe la mette gia' lo script in testa alla pagina, prima del
           primo paint. Qui c'e' solo l'interruttore e i fumetti: a icone il
           nome della voce non si legge piu', e senza title il menu diventa un
           indovinello. */
        function labelNavIcons(on) {
            document.querySelectorAll('.sidebar-link, .nav-group-btn').forEach(function (el) {
                if (!on) { el.removeAttribute('title'); return; }
                var s = el.querySelector('.nav-group-btn-label')
                     || el.querySelector('span:not(.nav-icon):not(.nav-count)');
                if (s) el.setAttribute('title', s.textContent.trim());
            });
        }

        function toggleNavRail(force) {
            var root = document.documentElement;
            var on = (typeof force === 'boolean') ? force : !root.classList.contains('nav-rail');
            if (on === root.classList.contains('nav-rail')) return on;
            root.classList.toggle('nav-rail', on);
            try { localStorage.setItem('km-nav', on ? 'rail' : 'wide'); } catch (e) {}
            var btn = document.getElementById('nav-rail-btn');
            if (btn) {
                btn.setAttribute('aria-expanded', on ? 'false' : 'true');
                var lbl = on ? 'Allarga il menu' : 'Riduci il menu a icone';
                btn.setAttribute('aria-label', lbl);
                btn.setAttribute('title', lbl);
            }
            labelNavIcons(on);
            return on;
        }

        (function () {
            var on = document.documentElement.classList.contains('nav-rail');
            var btn = document.getElementById('nav-rail-btn');
            if (btn && on) {
                btn.setAttribute('aria-expanded', 'false');
                btn.setAttribute('aria-label', 'Allarga il menu');
                btn.setAttribute('title', 'Allarga il menu');
            }
            labelNavIcons(on);
        })();

        function toggleSidebar() {
            var sidebar = document.querySelector('.sidebar');
            var overlay = document.getElementById('sidebar-overlay');
            var btn = document.getElementById('hamburger-btn');
            var opening = !sidebar.classList.contains('is-open');
            sidebar.classList.toggle('is-open');
            overlay.classList.toggle('is-open');
            if (btn) btn.classList.toggle('open');
            document.body.classList.toggle('sidebar-open', opening);
        }
        // ── Switch profilo WebAuthn ─────────────────────────────────────────────────
        (function () {
            // Helpers base64url
            function b64urlToBuffer(b) {
                b = b.replace(/-/g, '+').replace(/_/g, '/');
                var pad = b.length % 4; if (pad) b += '===='.slice(pad);
                var bin = atob(b), buf = new Uint8Array(bin.length);
                for (var i = 0; i < bin.length; i++) buf[i] = bin.charCodeAt(i);
                return buf.buffer;
            }
            function bufferToB64url(buf) {
                var bytes = new Uint8Array(buf), bin = '';
                bytes.forEach(function(b) { bin += String.fromCharCode(b); });
                return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=/g, '');
            }

            var switchBtn = document.getElementById('btn-switch-profile');
            var confirmBtn = document.getElementById('btn-switch-confirm');
            var overlay = document.getElementById('switch-overlay');
            var msg = document.getElementById('switch-msg');

            // Mostra il bottone solo se il browser supporta WebAuthn
            if (switchBtn && window.PublicKeyCredential) {
                switchBtn.style.display = 'flex';
            }

            window.closeSwitchOverlay = function () {
                if (overlay) overlay.classList.remove('open');
                if (msg) { msg.style.display = 'none'; msg.className = 'switch-modal-msg'; }
            };

            if (switchBtn) {
                switchBtn.addEventListener('click', function () {
                    if (overlay) overlay.classList.add('open');
                    closeSidebar();
                });
            }

            if (confirmBtn) {
                confirmBtn.addEventListener('click', async function () {
                    confirmBtn.disabled = true;
                    confirmBtn.textContent = 'In attesa del dispositivo…';
                    if (msg) { msg.style.display = 'none'; }

                    try {
                        // 1. Ottieni challenge discoverable
                        var optRes = await fetch('{{ route("webauthn.switch.options") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: '{}',
                        });
                        var optData = await optRes.json();
                        if (!optRes.ok) { showSwitchMsg(optData.error || 'Errore opzioni.', 'err'); return; }

                        // 2. Decodifica challenge
                        optData.challenge = b64urlToBuffer(optData.challenge);
                        if (optData.allowCredentials) {
                            optData.allowCredentials = optData.allowCredentials.map(function (c) {
                                return Object.assign({}, c, { id: b64urlToBuffer(c.id) });
                            });
                        }

                        // 3. Prompt biometrico — browser mostra tutti i profili registrati
                        var assertion = await navigator.credentials.get({ publicKey: optData });

                        // 4. Prepara payload
                        var payload = {
                            id: assertion.id,
                            rawId: bufferToB64url(assertion.rawId),
                            type: assertion.type,
                            response: {
                                clientDataJSON: bufferToB64url(assertion.response.clientDataJSON),
                                authenticatorData: bufferToB64url(assertion.response.authenticatorData),
                                signature: bufferToB64url(assertion.response.signature),
                                userHandle: assertion.response.userHandle ? bufferToB64url(assertion.response.userHandle) : null,
                            },
                        };

                        // 5. Verifica e switch
                        var verRes = await fetch('{{ route("webauthn.switch.verify") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: JSON.stringify(payload),
                        });
                        var verData = await verRes.json();

                        if (!verRes.ok) { showSwitchMsg(verData.error || 'Switch fallito.', 'err'); return; }

                        if (verData.same_user) {
                            showSwitchMsg('Sei già su questo profilo.', 'ok');
                            return;
                        }

                        showSwitchMsg('Profilo cambiato! Reindirizzamento…', 'ok');
                        setTimeout(function () { window.location.href = verData.redirect; }, 700);

                    } catch (err) {
                        if (err.name === 'NotAllowedError') {
                            showSwitchMsg('Autenticazione annullata.', 'err');
                        } else {
                            showSwitchMsg('Errore: ' + err.message, 'err');
                        }
                    } finally {
                        confirmBtn.disabled = false;
                        confirmBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2C8.5 2 5.5 4.1 4.2 7.1"/><path d="M3.5 12c0-1.4.3-2.7.8-3.9"/><path d="M12 22c3.5 0 6.5-2.1 7.8-5.1"/><path d="M20.5 12c0 1.4-.3 2.7-.8 3.9"/><path d="M12 8a4 4 0 0 1 4 4c0 1-.2 2-.7 2.8"/><path d="M8.5 15.2A4 4 0 0 1 8 12a4 4 0 0 1 4-4"/><path d="M12 12v.01"/></svg> Autentica con impronta';
                    }
                });
            }

            function showSwitchMsg(text, type) {
                if (!msg) return;
                msg.textContent = text;
                msg.className = 'switch-modal-msg ' + type;
                msg.style.display = 'block';
            }
        })();
        // ── Fine switch profilo ──────────────────────────────────────────────────

        function closeSidebar() {
            var sidebar = document.querySelector('.sidebar');
            var overlay = document.getElementById('sidebar-overlay');
            var btn = document.getElementById('hamburger-btn');
            // Restore CSS transition before removing class so the slide-out animates
            sidebar.style.transition = '';
            sidebar.style.transform = '';
            // Allow a microtask so the browser sees the cleared inline transform
            // before the class change, preventing a snap-to-hidden without animation
            requestAnimationFrame(function () {
                sidebar.classList.remove('is-open');
                overlay.classList.remove('is-open');
                if (btn) btn.classList.remove('open');
                document.body.classList.remove('sidebar-open');
            });
        }
        /* Chiudi sidebar quando si clicca un link (navigazione mobile) */
        document.addEventListener('DOMContentLoaded', function () {
            var links = document.querySelectorAll('.sidebar-link, .sidebar-sublink');
            links.forEach(function (link) {
                link.addEventListener('click', function () {
                    if (window.innerWidth <= 768) closeSidebar();
                });
            });

            /* ── Swipe-to-close sidebar su mobile ── */
            var sidebar = document.querySelector('.sidebar');
            var swipeTouchStartX = 0;
            var swipeTouchStartY = 0;
            var swipeDirection = null; // 'h' | 'v' | null

            function resetSidebarInlineStyle() {
                sidebar.style.transition = '';
                sidebar.style.transform = '';
            }

            sidebar.addEventListener('touchstart', function (e) {
                swipeTouchStartX = e.touches[0].clientX;
                swipeTouchStartY = e.touches[0].clientY;
                swipeDirection = null;
            }, { passive: true });

            sidebar.addEventListener('touchmove', function (e) {
                if (!sidebar.classList.contains('is-open')) return;
                var dx = e.touches[0].clientX - swipeTouchStartX;
                var dy = e.touches[0].clientY - swipeTouchStartY;

                // Determina direzione al primo spostamento significativo
                if (swipeDirection === null && (Math.abs(dx) > 5 || Math.abs(dy) > 5)) {
                    swipeDirection = Math.abs(dx) >= Math.abs(dy) ? 'h' : 'v';
                }

                if (swipeDirection === 'v') return; // scroll verticale: non toccare nulla

                if (swipeDirection === 'h' && dx < 0) {
                    e.preventDefault();
                    sidebar.style.transition = 'none';
                    sidebar.style.transform = 'translateX(' + Math.max(dx, -280) + 'px)';
                }
            }, { passive: false });

            sidebar.addEventListener('touchend', function (e) {
                if (swipeDirection === 'h') {
                    var dx = e.changedTouches[0].clientX - swipeTouchStartX;
                    if (dx < -60) {
                        resetSidebarInlineStyle();
                        closeSidebar();
                    } else {
                        resetSidebarInlineStyle();
                    }
                }
                swipeDirection = null;
            }, { passive: true });

            sidebar.addEventListener('touchcancel', function () {
                resetSidebarInlineStyle();
                swipeDirection = null;
            }, { passive: true });
        });

        function _updateThemeColor(isDark) {
            var meta = document.querySelector('meta[name="theme-color"]');
            if (meta) meta.setAttribute('content', isDark ? '#0d1a30' : '#0b2244');
        }

        function toggleTheme() {
            var html = document.documentElement;
            var isDark = html.getAttribute('data-theme') === 'dark';
            var next = isDark ? 'light' : 'dark';
            html.setAttribute('data-theme', next);
            localStorage.setItem('km-theme', next);
            var btn = document.getElementById('km-theme-btn');
            if (btn) btn.textContent = next === 'dark' ? '☀️' : '🌙';
            _updateThemeColor(next === 'dark');
        }

        /* Sync button icon + theme-color on page load */
        (function () {
            var btn = document.getElementById('km-theme-btn');
            var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            if (btn) btn.textContent = isDark ? '☀️' : '🌙';
            _updateThemeColor(isDark);
        })();

        /* Swipe gesture: bordo sinistro → apre sidebar; swipe left → chiude */
        (function () {
            var startX = null, startY = null;
            var EDGE = 32, MIN_SWIPE = 55, MAX_VERTICAL = 90;
            document.addEventListener('touchstart', function (e) {
                startX = e.touches[0].clientX;
                startY = e.touches[0].clientY;
            }, { passive: true });
            document.addEventListener('touchend', function (e) {
                if (startX === null) return;
                var dx = e.changedTouches[0].clientX - startX;
                var dy = Math.abs(e.changedTouches[0].clientY - startY);
                if (dy > MAX_VERTICAL) { startX = null; return; }
                var sidebar = document.querySelector('.sidebar');
                if (startX < EDGE && dx > MIN_SWIPE) {
                    // Swipe right da bordo: apri sidebar
                    if (sidebar && !sidebar.classList.contains('is-open')) toggleSidebar();
                } else if (dx < -MIN_SWIPE) {
                    // Swipe left ovunque: chiudi sidebar se aperta
                    if (sidebar && sidebar.classList.contains('is-open')) closeSidebar();
                }
                startX = null;
            }, { passive: true });
        })();

        /* PWA — Service Worker + Push Notifications */
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js')
                    .then(function (reg) {
                        console.log('[KMoney SW] Registrato:', reg.scope);
                        // Inizializza push dopo che il SW e' pronto
                        if ('PushManager' in window) {
                            navigator.serviceWorker.ready.then(function (readyReg) {
                                window._kmPushInit(readyReg);
                            });
                        }
                    })
                    .catch(function (err) { console.warn('[KMoney SW] Registrazione fallita:', err); });
            });
        }

        /* Web Push — sottoscrizione automatica se l'utente ha gia' dato il permesso */
        window._kmPushInit = function (reg) {
            var pushEnabled = localStorage.getItem('km-push-enabled');
            // Se il permesso è già granted (es. dopo reinstall PWA), sincronizziamo
            // anche senza km-push-enabled=1 per recuperare subscription perse
            var permissionGranted = ('Notification' in window) && Notification.permission === 'granted';
            if (pushEnabled !== '1' && !permissionGranted) return;

            reg.pushManager.getSubscription().then(function (existing) {
                if (existing) {
                    // Subscription già nel browser: sincronizza col DB per sicurezza
                    _kmSaveSubscription(existing);
                } else if (permissionGranted) {
                    // Permesso concesso ma nessuna subscription: ne creiamo una nuova
                    _kmPushSubscribe(reg);
                }
            });
        };

        // Salva una subscription esistente nel DB (senza ricrearla)
        window._kmSaveSubscription = function (sub) {
            var key  = sub.getKey('p256dh');
            var auth = sub.getKey('auth');
            fetch('/push/subscribe', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? ''
                },
                body: JSON.stringify({
                    endpoint: sub.endpoint,
                    keys: {
                        p256dh: key  ? btoa(String.fromCharCode.apply(null, new Uint8Array(key)))  : '',
                        auth:   auth ? btoa(String.fromCharCode.apply(null, new Uint8Array(auth))) : ''
                    },
                    contentEncoding: (PushManager.supportedContentEncodings || ['aesgcm'])[0]
                })
            }).then(function (r) {
                if (r.ok) console.log('[KMoney Push] Subscription sincronizzata col DB.');
            }).catch(function (err) {
                console.warn('[KMoney Push] Errore sync subscription:', err);
            });
        };

        window._kmPushSubscribe = function (reg) {
            fetch('/push/vapid-key')
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    var applicationServerKey = _urlBase64ToUint8Array(data.publicKey);
                    return reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: applicationServerKey
                    });
                })
                .then(function (sub) {
                    localStorage.setItem('km-push-enabled', '1');
                    return _kmSaveSubscription(sub);
                })
                .catch(function (err) {
                    console.warn('[KMoney Push] Errore iscrizione:', err);
                    localStorage.removeItem('km-push-enabled');
                });
        };

        /* Richiede il permesso push e si iscrive (chiamato dal pulsante nelle notifiche) */
        window.kmRequestPush = function () {
            if (! ('Notification' in window) || ! ('serviceWorker' in navigator)) return;
            Notification.requestPermission().then(function (permission) {
                if (permission !== 'granted') return;
                localStorage.setItem('km-push-enabled', '1');
                navigator.serviceWorker.ready.then(function (reg) {
                    _kmPushSubscribe(reg);
                });
            });
        };

        /* Utility: converte base64url in Uint8Array per applicationServerKey */
        function _urlBase64ToUint8Array(base64String) {
            var padding = '='.repeat((4 - base64String.length % 4) % 4);
            var base64  = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
            var rawData = window.atob(base64);
            var output  = new Uint8Array(rawData.length);
            for (var i = 0; i < rawData.length; ++i) { output[i] = rawData.charCodeAt(i); }
            return output;
        }

        /* PWA — Install prompt (banner "Aggiungi alla schermata home") */
        (function () {
            var LS_DISMISS = 'km-pwa-install-dismissed';
            var COOLDOWN_DAYS = 14; // mostra di nuovo dopo N giorni se ignorato

            function isDismissed() {
                try {
                    var ts = parseInt(localStorage.getItem(LS_DISMISS) || '0', 10);
                    if (!ts) return false;
                    return (Date.now() - ts) < COOLDOWN_DAYS * 86400000;
                } catch (e) { return false; }
            }

            function setDismissed() {
                try { localStorage.setItem(LS_DISMISS, String(Date.now())); } catch (e) {}
            }

            function isStandalone() {
                return window.matchMedia('(display-mode: standalone)').matches
                    || window.navigator.standalone === true;
            }

            // ── Android/Chrome: beforeinstallprompt ──────────────────────────────
            window.addEventListener('beforeinstallprompt', function (e) {
                e.preventDefault(); // blocca il prompt nativo automatico
                window._kmInstallPrompt = e; // esposto globalmente per altre pagine

                if (isStandalone() || isDismissed()) return;

                var banner = document.createElement('div');
                banner.id = 'pwa-install-banner';
                banner.style.cssText = [
                    'position:fixed;bottom:16px;left:50%;transform:translateX(-50%);',
                    'background:#0b2244;color:#fff;padding:12px 20px;border-radius:12px;',
                    'display:flex;align-items:center;gap:12px;z-index:9999;',
                    'box-shadow:0 4px 24px rgba(0,0,0,.28);font-size:13px;',
                    'max-width:calc(100vw - 32px);'
                ].join('');
                banner.innerHTML = [
                    '<span>📲 Installa <strong>KMoney</strong> come app</span>',
                    '<button id="pwa-install-btn" style="background:#0f52c4;color:#fff;border:none;border-radius:8px;padding:7px 14px;font-size:12px;font-weight:700;cursor:pointer;">Installa</button>',
                    '<button id="pwa-dismiss-btn" style="background:transparent;color:rgba(255,255,255,.5);border:none;cursor:pointer;font-size:18px;line-height:1;padding:4px 0 4px 4px;" aria-label="Ignora">&#x2715;</button>'
                ].join('');
                document.body.appendChild(banner);

                document.getElementById('pwa-install-btn').addEventListener('click', function () {
                    e.prompt();
                    e.userChoice.then(function (choice) {
                        window._kmInstallPrompt = null;
                        banner.remove();
                        if (choice.outcome === 'dismissed') setDismissed();
                    });
                });

                document.getElementById('pwa-dismiss-btn').addEventListener('click', function () {
                    setDismissed();
                    banner.remove();
                });
            });

            // ── iOS Safari: nessun beforeinstallprompt — mostra istruzioni manuali ──
            (function () {
                var isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
                if (!isIos || isStandalone() || isDismissed()) return;

                // Mostra solo dopo 2 visite per non disturbare al primo accesso
                var VISITS_KEY = 'km-pwa-visits';
                var visits = parseInt(localStorage.getItem(VISITS_KEY) || '0', 10) + 1;
                try { localStorage.setItem(VISITS_KEY, String(visits)); } catch(e){}
                if (visits < 2) return;

                var banner = document.createElement('div');
                banner.id = 'pwa-ios-banner';
                banner.style.cssText = [
                    'position:fixed;bottom:0;left:0;right:0;',
                    'background:#0b2244;color:#fff;padding:16px 20px 20px;',
                    'z-index:9999;box-shadow:0 -4px 24px rgba(0,0,0,.3);font-size:13px;',
                    'border-radius:16px 16px 0 0;'
                ].join('');
                banner.innerHTML = [
                    '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">',
                    '  <strong style="font-size:14px;">📲 Installa KMoney</strong>',
                    '  <button id="pwa-ios-dismiss" style="background:transparent;color:rgba(255,255,255,.5);border:none;cursor:pointer;font-size:20px;line-height:1;" aria-label="Chiudi">&#x2715;</button>',
                    '</div>',
                    '<p style="margin:0 0 8px;line-height:1.5;color:rgba(255,255,255,.85);">',
                    '  Tocca <strong>Condividi</strong> <span style="font-size:16px;">⬆</span> in basso,',
                    '  poi <strong>"Aggiungi a schermata Home"</strong> per usare KMoney come app.',
                    '</p>',
                ].join('');
                document.body.appendChild(banner);

                document.getElementById('pwa-ios-dismiss').addEventListener('click', function () {
                    setDismissed();
                    banner.remove();
                });
            })();
        })();

        /* ── Menu admin raggruppato (05/11/2026) ───────────────────────────────── */
        /* Le voci admin sono marcate nel markup con data-ag (gruppo) e data-ao
           (ordine). Qui si costruiscono i gruppi con le stesse classi del menu
           utente, cosi' si comportano allo stesso modo (fisarmonica, conteggio,
           puntino, menu a icone). Le voci nascoste dai permessi non esistono nel
           markup, e un gruppo senza voci non viene creato. */
        (function () {
            var nav = document.querySelector('.sidebar-nav');
            if (!nav || !nav.querySelector(':scope > .sidebar-link[data-ag]')) return;
            var ORDER = [
                { k: '_bacheca' },
                { k: 'persone', t: 'Persone',            i: '\uD83D\uDC65' },
                { k: 'aziende', t: 'Aziende e shop',     i: '\uD83C\uDFE2' },
                { k: 'conti',   t: 'Conti e movimenti',  i: '\uD83D\uDCB6' },
                { k: 'ky',      t: 'KY e carte',         i: '\uD83E\uDE99' },
                { k: 'quote',   t: 'Quote e compensi',   i: '\uD83E\uDDFE' },
                { k: '_mlm' },
                { k: 'comm',    t: 'Comunicazione',      i: '\uD83D\uDCE3' },
                { k: 'sistema', t: 'Sistema',            i: '\u2699' }
            ];
            var units = [];
            Array.prototype.slice.call(nav.children).forEach(function (ch) {
                if (!ch.classList.contains('sidebar-link')) return;
                var nodes = [ch], nx = ch.nextElementSibling;
                if (nx && nx.classList.contains('sidebar-nav-group')) nodes.push(nx);
                units.push({ key: ch.getAttribute('data-ag') || '', ao: parseInt(ch.getAttribute('data-ao') || '0', 10), nodes: nodes });
            });
            var used = {};
            ORDER.forEach(function (g) {
                var mine = units.filter(function (u) { return u.key === g.k; })
                                .sort(function (a, b) { return a.ao - b.ao; });
                if (!mine.length) return;
                mine.forEach(function (u) { used[u.key] = true; });
                if (g.k.charAt(0) === '_') {            // voce fuori dai gruppi
                    mine.forEach(function (u) { u.nodes.forEach(function (n) { nav.appendChild(n); }); });
                    return;
                }
                var box = document.createElement('div');
                box.className = 'nav-group nav-group-admin';
                box.setAttribute('data-group', 'adm-' + g.k);
                var btn = document.createElement('button');
                btn.type = 'button'; btn.className = 'nav-group-btn';
                btn.innerHTML = '<span class="nav-icon" style="background:rgba(59,130,246,.25);color:#93c5fd;">' + g.i + '</span>'
                              + '<span class="nav-group-btn-label"></span><span class="nav-group-arrow">\u25B6</span>';
                btn.querySelector('.nav-group-btn-label').textContent = g.t;
                btn.addEventListener('click', function () { toggleGroup(btn); });
                var items = document.createElement('div');
                items.className = 'nav-group-items';
                mine.forEach(function (u) { u.nodes.forEach(function (n) { items.appendChild(n); }); });
                if (items.querySelector('.active')) { btn.classList.add('open'); items.classList.add('open'); }
                box.appendChild(btn); box.appendChild(items);
                nav.appendChild(box);
            });
            // qualunque voce non prevista resta in fondo, non sparisce
            units.forEach(function (u) {
                if (u.key && used[u.key]) return;
                if (ORDER.some(function (g) { return g.k === u.key; })) return;
                u.nodes.forEach(function (n) { nav.appendChild(n); });
            });
        })();

        /* ── Sidebar gruppi collassabili ───────────────────────────────────────── */
        /* 05/11/2026: a fisarmonica (un gruppo aperto alla volta). Vince il gruppo
           che contiene la pagina corrente (lo apre il server); se nessuno e' aperto
           si riapre l'ultimo scelto dall'utente. Ogni gruppo mostra quante voci ha,
           e da chiuso un puntino dice se la pagina corrente e' li' dentro. */
        (function () {
            var LS_KEY = 'km-nav-groups';
            function loadState() { try { return JSON.parse(localStorage.getItem(LS_KEY) || '{}'); } catch(e){ return {}; } }
            function saveState(s) { try { localStorage.setItem(LS_KEY, JSON.stringify(s)); } catch(e){} }
            var state = loadState();
            var groups = Array.prototype.slice.call(document.querySelectorAll('.nav-group[data-group]'));
            var keep = null;

            groups.forEach(function (grp) {
                var btn = grp.querySelector('.nav-group-btn');
                var items = grp.querySelector('.nav-group-items');
                if (!btn || !items) return;
                // conteggio voci
                var n = items.querySelectorAll('.sidebar-link').length;
                var arrow = btn.querySelector('.nav-group-arrow');
                if (n && arrow && !btn.querySelector('.nav-group-count')) {
                    var c = document.createElement('span');
                    c.className = 'nav-group-count'; c.textContent = n;
                    btn.insertBefore(c, arrow);
                }
                // pagina corrente dentro il gruppo?
                if (items.querySelector('.sidebar-link.active')) btn.classList.add('has-active');
                btn.setAttribute('aria-expanded', btn.classList.contains('open') ? 'true' : 'false');
                if (!keep && btn.classList.contains('open')) keep = grp;
                if (btn.classList.contains('has-active') && btn.classList.contains('open')) keep = grp;
            });

            if (!keep) {
                keep = groups.filter(function (g) { return state[g.dataset.group] === true; })[0] || null;
            }
            var next = {};
            groups.forEach(function (grp) {
                var btn = grp.querySelector('.nav-group-btn');
                var items = grp.querySelector('.nav-group-items');
                if (!btn || !items) return;
                var on = (grp === keep);
                btn.classList.toggle('open', on);
                items.classList.toggle('open', on);
                btn.setAttribute('aria-expanded', on ? 'true' : 'false');
                next[grp.dataset.group] = on;
            });
            saveState(next);
        })();

        function toggleGroup(btn) {
            var items = btn.nextElementSibling;
            if (!items) return;
            var isOpen = btn.classList.toggle('open');
            items.classList.toggle('open', isOpen);
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            var state = {};
            document.querySelectorAll('.nav-group[data-group]').forEach(function (grp) {
                var b = grp.querySelector('.nav-group-btn');
                var it = grp.querySelector('.nav-group-items');
                if (!b || !it) return;
                // aprendo uno si chiudono gli altri
                if (isOpen && b !== btn) { b.classList.remove('open'); it.classList.remove('open'); b.setAttribute('aria-expanded', 'false'); }
                state[grp.dataset.group] = b.classList.contains('open');
            });
            try { localStorage.setItem('km-nav-groups', JSON.stringify(state)); } catch(e) {}
        }

        /* ── Menu admin: voci secondarie richiudibili (05/11/2026) ─────────────── */
        (function () {
            var LS_KEY = 'km-nav-admin';
            var pairs = [];
            document.querySelectorAll('.sidebar-nav .sidebar-link').forEach(function (link) {
                var grp = link.nextElementSibling;
                if (!grp || !grp.classList.contains('sidebar-nav-group')) return;
                var subs = grp.querySelectorAll('.sidebar-sublink');
                if (!subs.length) return;
                // una sola voce che va alla stessa pagina della madre (Panoramica, Directory, Default): inutile
                if (subs.length === 1 && subs[0].getAttribute('href') === link.getAttribute('href')) {
                    grp.classList.add('is-redundant');
                    return;
                }
                grp.classList.add('is-collapsible');
                link.classList.add('has-sub');
                var count = document.createElement('span');
                count.className = 'nav-sub-count'; count.textContent = subs.length;
                var tog = document.createElement('span');
                tog.className = 'nav-sub-toggle'; tog.setAttribute('role', 'button');
                tog.setAttribute('tabindex', '0'); tog.setAttribute('aria-expanded', 'false');
                tog.setAttribute('aria-label', 'Apri o chiudi le voci');
                link.appendChild(count); link.appendChild(tog);
                var hasActive = !!grp.querySelector('.sidebar-sublink.active') || link.classList.contains('active');
                if (hasActive) link.classList.add('sub-has-active');
                pairs.push({ key: (link.getAttribute('href') || '').replace(/^.*\/\/[^\/]+/, ''), link: link, grp: grp, tog: tog, hasActive: hasActive });
            });
            if (!pairs.length) return;

            function setOpen(p, on) {
                p.grp.classList.toggle('is-closed', !on);
                p.link.classList.toggle('sub-open', on);
                p.tog.setAttribute('aria-expanded', on ? 'true' : 'false');
            }
            function save() {
                var st = {};
                pairs.forEach(function (p) { st[p.key] = p.link.classList.contains('sub-open'); });
                try { localStorage.setItem(LS_KEY, JSON.stringify(st)); } catch (e) {}
            }

            // all'avvio: vince il gruppo della pagina corrente, altrimenti l'ultimo scelto
            var saved = {};
            try { saved = JSON.parse(localStorage.getItem(LS_KEY) || '{}'); } catch (e) {}
            var keep = pairs.filter(function (p) { return p.hasActive; })[0]
                    || pairs.filter(function (p) { return saved[p.key] === true; })[0] || null;
            pairs.forEach(function (p) { setOpen(p, p === keep); });
            save();

            pairs.forEach(function (p) {
                function toggle(e) {
                    e.preventDefault(); e.stopPropagation(); // il chevron non deve far navigare il link
                    var on = !p.link.classList.contains('sub-open');
                    if (on) pairs.forEach(function (o) { if (o !== p) setOpen(o, false); });
                    setOpen(p, on); save();
                }
                p.tog.addEventListener('click', toggle);
                p.tog.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' || e.key === ' ') toggle(e);
                });
            });
        })();

    </script>
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('select').forEach(function (el) {
                // Skip if already initialized or explicitly excluded
                if (el.tomselect || el.dataset.noSearch !== undefined) return;
                new TomSelect(el, {
                    allowEmptyOption: true,
                    placeholder: el.options[0]?.text || '',
                    searchField: ['text'],
                    maxOptions: null,
                    plugins: el.multiple ? ['remove_button'] : [],
                    render: {
                        no_results: function() {
                            return '<div class="no-results" style="padding:10px 14px;color:#64748b;">Nessun risultato</div>';
                        }
                    }
                });
            });
        });
    </script>
    @stack('scripts')

    @include('partials.password-toggle')

    {{-- Mobile Bottom Navigation (solo portal, non backoffice) --}}
    @if (!$isBackoffice)
    <nav class="mobile-bottom-nav" id="mobile-bottom-nav">
        <div class="mobile-bottom-nav-inner">
            {{-- Dashboard --}}
            <a href="{{ route('portal.dashboard') }}"
               class="mobile-tab {{ ($activeNav ?? '') === 'conto' ? 'active' : '' }}">
                <span class="mobile-tab-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                </span>
                <span class="mobile-tab-label">Dashboard</span>
            </a>
            {{-- Ricevi --}}
            <a href="{{ route('portal.receive.form') }}"
               class="mobile-tab {{ in_array($activeNav ?? '', ['ricevi', 'incasso-qr', 'incasso-nfc', 'incasso-sonic', 'incasso-codice', 'link-pagamento']) ? 'active' : '' }}">
                <span class="mobile-tab-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="8 17 12 21 16 17"/><line x1="12" y1="3" x2="12" y2="21"/></svg>
                </span>
                <span class="mobile-tab-label">Ricevi</span>
            </a>
            {{-- Scanner — pulsante centrale CTA --}}
            <a href="{{ route('portal.scanner') }}"
               class="mobile-tab mobile-tab--qr {{ ($activeNav ?? '') === 'scanner' ? 'active' : '' }}"
               aria-label="Scanner QR">
                <span class="mobile-tab-qr-inner">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 7V5a1 1 0 0 1 1-1h2"/><path d="M17 4h2a1 1 0 0 1 1 1v2"/><path d="M20 17v2a1 1 0 0 1-1 1h-2"/><path d="M7 20H5a1 1 0 0 1-1-1v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg>
                </span>
                <span class="mobile-tab-label">Scanner</span>
            </a>
            {{-- Movimenti --}}
            <a href="{{ route('portal.movements') }}"
               class="mobile-tab {{ ($activeNav ?? '') === 'movimenti' ? 'active' : '' }}">
                <span class="mobile-tab-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                </span>
                <span class="mobile-tab-label">Movimenti</span>
            </a>
            {{-- Profilo --}}
            <a href="{{ (!$isBackoffice && ($currentAccount ?? null)?->owner_type !== 'private') ? route('portal.profile.edit') : route('portal.personal-profile.edit') }}"
               class="mobile-tab {{ ($activeNav ?? '') === 'profilo' ? 'active' : '' }}">
                <span class="mobile-tab-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </span>
                <span class="mobile-tab-label">Profilo</span>
            </a>
        </div>
    </nav>
    @endif

    {{-- Overlay: Sessione scaduta (419/401 su mobile) --}}
    <div id="km-session-expired" style="display:none;position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.48);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);align-items:center;justify-content:center;padding:24px;">
        <div style="background:var(--bg,#fff);border-radius:24px;padding:36px 28px;width:min(100%,360px);box-shadow:0 24px 64px rgba(0,0,0,.25);text-align:center;">
            <div style="width:64px;height:64px;background:var(--bg-soft,#f1f5f9);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:30px;">&#x23F1;</div>
            <h2 style="margin:0 0 10px;font-size:22px;font-weight:700;color:var(--ink,#1e293b);">Sessione scaduta</h2>
            <p style="margin:0 0 24px;font-size:14px;color:var(--ink-soft,#64748b);line-height:1.6;">La tua sessione e scaduta per inattivita.<br>Ricarica la pagina per continuare da dove eri rimasto.</p>
            <button onclick="window.location.reload()" style="display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:14px;background:var(--primary,#0b2244);color:#fff;border:none;border-radius:12px;font-size:15px;font-weight:600;cursor:pointer;margin-bottom:10px;">Ricarica la pagina</button>
            <button onclick="window.location.href='/'" style="display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:14px;background:transparent;color:var(--ink-soft,#64748b);border:1.5px solid var(--border,#e2e8f0);border-radius:12px;font-size:15px;font-weight:500;cursor:pointer;">Torna alla home</button>
            <p style="margin:16px 0 0;font-size:12px;color:var(--ink-muted,#94a3b8);">La pagina si ricarichera automaticamente tra <strong id="km-session-countdown">10</strong> secondi.</p>
        </div>
    </div>
    <script>
    (function () {
        var overlay = document.getElementById('km-session-expired');
        var countdownEl = document.getElementById('km-session-countdown');
        var shown = false;
        function showExpired() {
            if (shown) return;
            shown = true;
            overlay.style.display = 'flex';
            var secs = 10;
            var t = setInterval(function () {
                secs--;
                if (countdownEl) countdownEl.textContent = secs;
                if (secs <= 0) { clearInterval(t); window.location.reload(); }
            }, 1000);
        }
        function attachAxios(ax) {
            ax.interceptors.response.use(function (r) { return r; }, function (err) {
                var s = err.response && err.response.status;
                if (s === 419 || s === 401) showExpired();
                return Promise.reject(err);
            });
        }
        if (window.axios) { attachAxios(window.axios); }
        else { window.addEventListener('DOMContentLoaded', function () { if (window.axios) attachAxios(window.axios); }); }
        var _nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            return _nativeFetch.call(this, input, init).then(function (res) {
                if (res.status === 419 || res.status === 401) showExpired();
                return res;
            });
        };
        var hiddenAt = null;
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) { hiddenAt = Date.now(); }
            else if (hiddenAt && (Date.now() - hiddenAt) > 300000) {
                hiddenAt = null;
                _nativeFetch('/dashboard', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                    .then(function (res) { if (res.status === 401 || res.status === 419) showExpired(); })
                    .catch(function () {});
            } else { hiddenAt = null; }
        });
        window.addEventListener('pageshow', function (e) { if (e.persisted) window.location.reload(); });
    })();
    </script>

    <script>
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.copy-field-btn');
        if (!btn || btn.classList.contains('copied')) return;
        var text = btn.getAttribute('data-copy') || '';
        var prev = btn.innerHTML;
        function done() {
            btn.classList.add('copied');
            btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
            setTimeout(function () { btn.classList.remove('copied'); btn.innerHTML = prev; }, 1500);
        }
        function fallback() {
            var ta = document.createElement('textarea');
            ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); done(); } catch (err) {}
            document.body.removeChild(ta);
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(fallback);
        } else { fallback(); }
    });
    </script>

    {{--
        ── IL MINI-CARRELLO (27/08/2026, audit 26/08 blocco 5) ──────────────

        Prima, aggiungere al carrello ricaricava la pagina e ti sbatteva in
        cima: dalla scheda prodotto si perdeva anche la galleria, e dal
        catalogo si perdeva il punto in cui si stava scorrendo. Per comprare
        tre cose si ricaricava tre volte.

        Adesso l'aggiunta parte in background e questo riquadro conferma sul
        posto, con il numerino del carrello aggiornato dal SERVER (non sommato
        qui: due schede aperte sullo stesso conto devono vedere lo stesso
        numero).

        SENZA JAVASCRIPT NON CAMBIA NIENTE: i form restano form veri, con la
        loro azione e il loro invio. E se la richiesta in background fallisce
        — rete che cade, sessione scaduta — si lascia proseguire l'invio
        normale, cosi' l'utente finisce comunque nel carrello invece che
        davanti a un bottone che non fa niente.
    --}}
    <div id="mini-carrello" class="mini-carrello" hidden aria-live="polite">
        <div class="mini-carrello-testa">
            <strong id="mini-carrello-titolo">Aggiunto al carrello</strong>
            <button type="button" class="mini-carrello-chiudi" aria-label="Chiudi">&times;</button>
        </div>
        <div class="mini-carrello-corpo">
            <img id="mini-carrello-foto" alt="" hidden>
            <div>
                <div id="mini-carrello-prodotto"></div>
                <div id="mini-carrello-riga2" class="subtle"></div>
            </div>
        </div>
        <div class="mini-carrello-piede">
            <button type="button" class="cta-outline mini-carrello-continua">Continua a comprare</button>
            <a class="cta" href="{{ route('portal.cart') }}">Vai al carrello</a>
        </div>
    </div>

    <style>
        .mini-carrello {
            position: fixed; right: 18px; bottom: 18px; z-index: 900;
            width: min(340px, calc(100vw - 36px));
            background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;
            box-shadow: 0 12px 40px rgba(2,20,45,.18); padding: 14px 16px;
            color: #10263d;
        }
        .mini-carrello[hidden] { display: none; }
        .mini-carrello.errore { border-color: #fecaca; background: #fef2f2; }
        .mini-carrello-testa { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
        .mini-carrello-testa strong { font-size: 14px; }
        .mini-carrello-chiudi {
            background: none; border: none; font-size: 20px; line-height: 1;
            color: #94a3b8; cursor: pointer; padding: 0 2px;
        }
        .mini-carrello-corpo { display: flex; gap: 10px; align-items: center; margin: 10px 0 12px; }
        .mini-carrello-corpo img { width: 46px; height: 46px; object-fit: cover; border-radius: 8px; flex: 0 0 auto; }
        #mini-carrello-prodotto { font-size: 13.5px; font-weight: 600; }
        #mini-carrello-riga2 { font-size: 12px; }
        .mini-carrello-piede { display: flex; gap: 8px; }
        .mini-carrello-piede .cta, .mini-carrello-piede .cta-outline {
            flex: 1; text-align: center; font-size: 13px; padding: 8px 10px;
        }
        @media (max-width: 560px) {
            .mini-carrello { left: 18px; right: 18px; width: auto; }
        }
    </style>

    <script>
    (function () {
        var riquadro  = document.getElementById('mini-carrello');
        if (! riquadro) { return; }

        var titolo    = document.getElementById('mini-carrello-titolo');
        var prodotto  = document.getElementById('mini-carrello-prodotto');
        var riga2     = document.getElementById('mini-carrello-riga2');
        var foto      = document.getElementById('mini-carrello-foto');
        var piede     = riquadro.querySelector('.mini-carrello-piede');
        var timer     = null;

        function chiudi() { riquadro.hidden = true; }

        riquadro.querySelector('.mini-carrello-chiudi').addEventListener('click', chiudi);
        riquadro.querySelector('.mini-carrello-continua').addEventListener('click', chiudi);

        function mostra(dati, errore) {
            riquadro.classList.toggle('errore', !! errore);
            titolo.textContent = errore ? 'Non è stato possibile aggiungerlo' : 'Aggiunto al carrello';
            piede.hidden = !! errore;

            if (errore) {
                foto.hidden = true;
                prodotto.textContent = dati;
                riga2.textContent = '';
            } else {
                prodotto.textContent = dati.prodotto.titolo
                    + (dati.prodotto.variante ? ' — ' + dati.prodotto.variante : '');
                riga2.textContent = 'Nel carrello: ' + dati.righe
                    + (dati.righe === 1 ? ' articolo' : ' articoli');

                if (dati.prodotto.immagine) {
                    foto.src = dati.prodotto.immagine;
                    foto.hidden = false;
                } else {
                    foto.hidden = true;
                }
            }

            riquadro.hidden = false;

            // L'errore resta finche' non lo si chiude: e' una cosa da leggere.
            clearTimeout(timer);
            if (! errore) { timer = setTimeout(chiudi, 6000); }
        }

        function aggiornaNumerini(quante) {
            document.querySelectorAll('[data-carrello-conteggio]').forEach(function (elemento) {
                elemento.textContent = elemento.hasAttribute('data-breve') && quante > 9
                    ? '9+'
                    : quante;
                elemento.hidden = quante < 1;
            });
        }

        document.addEventListener('submit', function (evento) {
            var form = evento.target;

            if (! form.matches || ! form.matches('form[data-carrello]')) { return; }
            if (! window.fetch) { return; }   // browser vecchio: invio normale

            evento.preventDefault();

            var bottone = form.querySelector('button[type="submit"]');
            if (bottone) { bottone.disabled = true; }

            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
            .then(function (risposta) {
                return risposta.json().then(function (dati) {
                    return { stato: risposta.status, dati: dati };
                });
            })
            .then(function (esito) {
                if (bottone) { bottone.disabled = false; }

                if (esito.dati && esito.dati.ok) {
                    aggiornaNumerini(esito.dati.righe);
                    mostra(esito.dati, false);
                } else {
                    mostra((esito.dati && esito.dati.messaggio)
                        || 'Riprova, o apri la pagina del prodotto.', true);
                }
            })
            .catch(function () {
                // Rete caduta, sessione scaduta, risposta non leggibile: si
                // lascia fare al browser quello che avrebbe fatto senza di
                // noi. Meglio una pagina che si ricarica di un bottone morto.
                form.removeAttribute('data-carrello');
                form.submit();
            });
        });
    })();
    </script>

    {{-- Legal Footer --}}
    <footer style="background:var(--navy-deep,#06152a);border-top:1px solid rgba(255,255,255,.07);padding:14px 24px;text-align:center;">
        <p style="margin:0;font-size:11px;color:rgba(255,255,255,.38);">
            &copy; {{ date('Y') }} KMoney &mdash;
            <a href="{{ route('legal.privacy') }}" style="color:rgba(255,255,255,.5);">Privacy</a> &middot;
            <a href="{{ route('legal.terms') }}" style="color:rgba(255,255,255,.5);">Termini</a> &middot;
            <a href="{{ route('legal.contract') }}" style="color:rgba(255,255,255,.5);">Contratto</a> &middot;
            <a href="{{ route('legal.limits') }}" style="color:rgba(255,255,255,.5);">Limiti</a> &middot;
            <a href="{{ route('legal.aml-kyc') }}" style="color:rgba(255,255,255,.5);">AML/KYC</a> &middot;
            <a href="{{ route('legal.complaints') }}" style="color:rgba(255,255,255,.5);">Reclami</a>
        </p>
    </footer>
</body>
