@php
    $months = ['იანვარი','თებერვალი','მარტი','აპრილი','მაისი','ივნისი','ივლისი','აგვისტო','სექტემბერი','ოქტომბერი','ნოემბერი','დეკემბერი'];
    $wd = \App\Services\ScheduleService::DAYS;
    $wdShort = [1 => 'ორშ', 2 => 'სამ', 3 => 'ოთხ', 4 => 'ხუთ', 5 => 'პარ', 6 => 'შაბ', 7 => 'კვი'];
    $kind = ['school_task' => 'task', 'task' => 'task', 'tutor' => 'tutor', 'activity' => 'activity', 'break' => 'break', 'school' => 'school'];
    $typeLabels = ['school_task' => 'სკოლის დავალება', 'tutor' => 'რეპეტიტორი', 'activity' => 'წრე / ჰობი', 'break' => 'დასვენება'];
    $ic = fn (string $p, string $c = 'pd-ic') => '<svg class="' . $c . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';

    $I = [
        'left' => '<path d="m15 18-6-6 6-6"/>',
        'right' => '<path d="m9 18 6-6-6-6"/>',
        'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'close' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'check' => '<path d="M5 12l5 5L20 7"/>',
        'trash' => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/>',
        'chat' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'cam' => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3Z"/><circle cx="12" cy="13" r="3"/>',
        'mic' => '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0"/><path d="M12 18v4"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'user' => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'spark' => '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3z"/><path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15z"/>',
    ];

    if ($view === 'month') {
        $title = $months[$cur->month - 1] . ' ' . $cur->year;
    } elseif ($view === 'week') {
        $we = $from->copy()->addDays(6);
        $title = $from->month === $we->month
            ? $from->day . '–' . $we->day . ' ' . $months[$we->month - 1]
            : $from->day . ' ' . mb_substr($months[$from->month - 1], 0, 3) . ' – ' . $we->day . ' ' . mb_substr($months[$we->month - 1], 0, 3);
    } else {
        $title = $cur->day . ' ' . $months[$cur->month - 1];
    }
    $pct = $todayTotal > 0 ? round($todayDone / $todayTotal * 100) : 0;
    $hh = 3.6;
@endphp

<div class="pd"
     x-data="{ darkMode: localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark'),
               updateTheme() { this.darkMode = localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark'); } }"
     x-init="setInterval(() => updateTheme(), 150); window.addEventListener('storage', () => updateTheme());"
     @keydown.escape.window="$wire.closeSheet(); window.dispatchEvent(new CustomEvent('vopi-close-alert'))"
     :class="{ 'pd-dark': darkMode }">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Georgian:wght@400;500;600;700&family=Noto+Serif+Georgian:wght@600;700&display=swap" rel="stylesheet">

    <style>
        .pd {
            --bg: #F4F6FB; --surface: #FFFFFF; --surface2: #ECEFF8; --ink: #14172B; --muted: #5E6784; --line: #E0E4F0;
            --brand: #5B4DF0; --brand-soft: #E9E7FE; --danger: #D6336C; --warn-bg: #FFF3D6; --warn-ink: #8A5A00;
            --ok: #1FA971; --ok-soft: rgba(31,169,113,.14); --err-soft: rgba(214,51,108,.14);
            --c-task: #5B4DF0;     --s-task: #E9E7FE;
            --c-tutor: #B04FD8;    --s-tutor: #F5E6FB;
            --c-activity: #E58A00; --s-activity: #FDF0D8;
            --c-break: #0E9F8E;    --s-break: #DDF5F1;
            --c-school: #8B96B6;   --s-school: #E8EBF4;
            --shadow: 0 1px 2px rgba(20,23,43,.05), 0 10px 28px -14px rgba(20,23,43,.16);
            font-family: 'Noto Sans Georgian', system-ui, sans-serif; background: var(--bg); color: var(--ink);
            min-height: 100vh; padding-bottom: 9rem;
        }
        .pd.pd-dark {
            --bg: #0A0D1D; --surface: #121731; --surface2: #1A2145; --ink: #E8ECFA; --muted: #98A3C8; --line: #262E54;
            --brand: #8077FF; --brand-soft: #262A5E; --danger: #FF7AA8; --warn-bg: #3A2E10; --warn-ink: #FFD27A;
            --ok: #29C485; --ok-soft: rgba(41,196,133,.16); --err-soft: rgba(255,122,168,.16);
            --c-task: #8E88FF;     --s-task: #25285A;
            --c-tutor: #C98BFF;    --s-tutor: #33244F;
            --c-activity: #F2B04C; --s-activity: #3A2E12;
            --c-break: #3DD6C3;    --s-break: #123A39;
            --c-school: #8794B8;   --s-school: #1E2745;
            --shadow: 0 10px 30px -16px rgba(0,0,0,.7);
        }
        .pd * { box-sizing: border-box; }
        .pd svg { flex-shrink: 0; }
        .pd button, .pd summary, .pd select, .pd a[href], .pd [wire\:click], .pd input[type="checkbox"], .pd input[type="radio"],
        .pd input[type="file"], .pd input[type="time"], .pd input[type="date"], .pd label:has(input[type="file"]), .pd label:has(input[type="radio"]) { cursor: pointer; }
        .pd button:disabled { cursor: not-allowed; opacity: .55; }
        .pd, .pd * { scrollbar-width: thin; scrollbar-color: rgba(128,119,255,.45) transparent; }
        .pd ::-webkit-scrollbar { width: 8px; height: 8px; }
        .pd ::-webkit-scrollbar-thumb { background: rgba(128,119,255,.4); border-radius: 999px; border: 2px solid transparent; background-clip: content-box; }
        .pd ::-webkit-scrollbar-track { background: transparent; }
        .pd-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
        .pd-ic { width: 1.15rem; height: 1.15rem; }

        .k-task { --k: var(--c-task); --ks: var(--s-task); }
        .k-tutor { --k: var(--c-tutor); --ks: var(--s-tutor); }
        .k-activity { --k: var(--c-activity); --ks: var(--s-activity); }
        .k-break { --k: var(--c-break); --ks: var(--s-break); }
        .k-school { --k: var(--c-school); --ks: var(--s-school); }

        .pd-wrap { max-width: 80rem; margin: 0 auto; padding: 1.25rem 1rem 0; }
        .pd-grid { display: grid; gap: 1.25rem; grid-template-columns: minmax(0, 1fr); align-items: start; }
        @media (min-width: 1024px) { .pd-grid { grid-template-columns: minmax(0, 1fr) 19rem; gap: 1.75rem; } .pd-wrap { padding: 2rem 2rem 0; } }

        .pd-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1rem; margin-bottom: 1.1rem; }
        .pd-hello { font-size: .85rem; color: var(--muted); }
        .pd-title { font-family: 'Noto Serif Georgian', Georgia, serif; font-weight: 700; font-size: clamp(1.6rem, 5vw, 2.4rem); line-height: 1.1; margin-top: .15rem; }
        .pd-tools { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
        .pd-ibtn { width: 2.5rem; height: 2.5rem; display: inline-flex; align-items: center; justify-content: center; border-radius: 12px; background: var(--surface); border: 1px solid var(--line); color: var(--ink); transition: background-color .15s, border-color .15s; }
        .pd-ibtn:hover { border-color: var(--brand); }
        .pd-pill { height: 2.5rem; padding: 0 1rem; border-radius: 12px; background: var(--surface); border: 1px solid var(--line); font-weight: 600; font-size: .85rem; color: var(--ink); transition: all .15s ease; }
        .pd-pill:hover { border-color: var(--brand); }

        .pd-pill-link {
            display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
            text-decoration: none; font-weight: 700;
            color: #fff;
            background: linear-gradient(135deg, var(--brand) 0%, #7C3AED 100%);
            border: 1px solid transparent;
            box-shadow: 0 8px 20px -6px rgba(91, 77, 240, .55);
        }
        .pd-pill-link:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 24px -6px rgba(91, 77, 240, .7);
            filter: brightness(1.05);
        }
        .pd-pill-link:active { transform: scale(.98); }

        .pd-seg { display: inline-flex; padding: 3px; border-radius: 14px; background: var(--surface2); }
        .pd-seg button { height: 2.1rem; padding: 0 .95rem; border-radius: 11px; font-size: .85rem; font-weight: 600; color: var(--muted); transition: background-color .15s, color .15s; }
        .pd-seg button.on { background: var(--surface); color: var(--brand); box-shadow: 0 1px 4px rgba(20,23,43,.12); }
        @media (max-width: 639px) {
            .pd-wrap { padding: .75rem .75rem 0; }
            .pd-top { margin-bottom: .8rem; gap: .6rem; }
            .pd-tools { width: 100%; display: grid; grid-template-columns: 2.75rem minmax(0, 1fr) 2.75rem; gap: .5rem; }
            .pd-tools .pd-ibtn, .pd-tools .pd-pill { height: 2.75rem; width: auto; }
            .pd-tools .pd-pill { width: 100%; }
            .pd-tools .pd-pill-link { grid-column: 1 / -1; order: 3; height: 2.85rem; }
            .pd-tools .pd-seg { grid-column: 1 / -1; order: 2; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .pd-tools .pd-seg button { height: 2.5rem; padding: 0; font-size: .9rem; }
            .pd-title { font-size: 1.7rem; }
        }

        .pd-card { background: var(--surface); border: 1px solid var(--line); border-radius: 22px; box-shadow: var(--shadow); }
        .pd-pad { padding: 1.1rem; }
        .pd-cal { padding: .75rem; }
        @media (min-width: 640px) { .pd-cal { padding: 1.1rem; } }

        .pd-dows { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; margin-bottom: 6px; }
        .pd-dows span { text-align: center; font-size: .72rem; font-weight: 600; color: var(--muted); }
        .pd-month { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
        .pd-cell { position: relative; text-align: left; display: flex; flex-direction: column; gap: .25rem; min-height: 4.4rem; padding: .4rem .4rem .6rem; border-radius: 14px;
            background: var(--surface2); border: 1px solid transparent; transition: border-color .15s, transform .1s, background-color .15s; overflow: hidden; }
        .pd-cell:hover { border-color: var(--brand); }
        .pd-cell:active { transform: scale(.97); }
        .pd-cell.dim { opacity: .45; }
        .pd-cell.today { background: var(--brand-soft); border-color: var(--brand); }
        .pd-num { font-weight: 700; font-size: .9rem; line-height: 1; }
        .pd-cell.today .pd-num { color: var(--brand); }
        .pd-dots { display: flex; flex-wrap: wrap; gap: 3px; }
        .pd-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--k); }
        .pd-dot.done { opacity: .35; }
        .pd-chips { display: none; flex-direction: column; gap: 2px; min-width: 0; }
        .pd-chip { display: block; font-size: .7rem; font-weight: 500; line-height: 1.25; padding: 1px 5px; border-radius: 5px; background: var(--ks); color: var(--k); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pd-chip.done { text-decoration: line-through; opacity: .55; }
        .pd-more { font-size: .68rem; color: var(--muted); padding-left: 2px; }
        .pd-gauge { position: absolute; left: 6px; right: 6px; bottom: 5px; height: 4px; border-radius: 4px; background: rgba(128,128,160,.2); overflow: hidden; }
        .pd-gauge i { display: block; height: 100%; border-radius: 4px; background: var(--brand); }
        .pd-gauge.over i { background: var(--danger); }
        @media (min-width: 640px) {
            .pd-cell { min-height: 7.2rem; padding: .55rem .55rem .85rem; }
            .pd-dots { display: none; }
            .pd-chips { display: flex; }
            .pd-num { font-size: 1rem; }
        }

        .pd-wscale { display: grid; grid-template-columns: 4rem minmax(0, 1fr); margin-bottom: .35rem; }
        .pd-wscale div { position: relative; height: 1rem; }
        .pd-wscale span { position: absolute; transform: translateX(-50%); font-size: .68rem; color: var(--muted); }
        .pd-wrow { display: grid; grid-template-columns: 4rem minmax(0, 1fr); align-items: center; width: 100%; text-align: left; padding: .35rem .25rem; border-radius: 14px; transition: background-color .15s; }
        .pd-wrow:hover { background: var(--surface2); }
        .pd-wlab { display: flex; flex-direction: column; line-height: 1.15; }
        .pd-wlab b { font-size: 1.15rem; font-family: 'Noto Serif Georgian', Georgia, serif; }
        .pd-wlab small { font-size: .72rem; color: var(--muted); }
        .pd-wrow.today .pd-wlab b, .pd-wrow.today .pd-wlab small { color: var(--brand); }
        .pd-strip { position: relative; height: 2.6rem; border-radius: 10px; overflow: hidden; background-color: var(--surface2);
            background-image: linear-gradient(to right, var(--line) 1px, transparent 1px); background-size: calc(100% / 6) 100%; }
        .pd-sg { position: absolute; top: 5px; bottom: 5px; border-radius: 6px; background: var(--k); }
        .pd-sg.school { background: var(--ks); border: 1px solid var(--k); top: 3px; bottom: 3px; opacity: .85; }
        .pd-sg.done { opacity: .35; }
        .pd-wsum { font-size: .72rem; color: var(--muted); margin-top: .2rem; }

        .pd-dayhead { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; margin-bottom: .8rem; flex-wrap: wrap; }
        .pd-dayhead b { font-family: 'Noto Serif Georgian', Georgia, serif; font-size: 1.25rem; }
        .pd-hint { font-size: .82rem; color: var(--muted); }
        .pd-hours { position: relative; --hh: {{ $hh }}rem; }
        .pd-hour { display: grid; grid-template-columns: 3.2rem minmax(0, 1fr); height: var(--hh); border-top: 1px solid var(--line); }
        .pd-hlab { font-size: .72rem; color: var(--muted); padding-top: .25rem; font-variant-numeric: tabular-nums; }
        .pd-slots { display: flex; flex-direction: column; }
        .pd-slot { flex: 1; width: 100%; border-radius: 8px; position: relative; transition: background-color .12s; }
        .pd-slot + .pd-slot { border-top: 1px dashed var(--line); border-radius: 0 0 8px 8px; }
        .pd-slot.busy { cursor: not-allowed; }
        button.pd-slot:hover { background: var(--brand-soft); }
        button.pd-slot:hover::after { content: '+'; position: absolute; left: .6rem; top: 50%; transform: translateY(-50%); color: var(--brand); font-weight: 700; font-size: 1.1rem; }
        .pd-layer { position: absolute; top: 0; bottom: 0; left: 3.2rem; right: 0; pointer-events: none; }
        .pd-band { position: absolute; left: 0; right: 0; background: var(--ks); border-left: 3px solid var(--k); opacity: .75; border-radius: 6px; padding: .15rem .5rem; font-size: .72rem; color: var(--muted); overflow: hidden; }
        .pd-ev { position: absolute; pointer-events: auto; text-align: left; overflow: hidden; padding: .3rem .5rem; border-radius: 10px; border-left: 4px solid var(--k);
            background: var(--ks); color: var(--ink); box-shadow: 0 1px 3px rgba(20,23,43,.12); transition: transform .12s; }
        .pd-ev:hover { transform: scale(1.015); z-index: 3; }
        .pd-ev b { display: block; font-size: .82rem; line-height: 1.2; overflow: hidden; text-overflow: ellipsis; }
        .pd-ev small { display: block; font-size: .7rem; color: var(--muted); }
        .pd-ev.short { display: flex; align-items: center; gap: .5rem; padding: 0 .5rem; white-space: nowrap; }
        .pd-ev.short b { flex: 0 1 auto; min-width: 0; font-size: .8rem; }
        .pd-ev.short small { flex: 0 0 auto; }
        .pd-ev.done { opacity: .55; }
        .pd-ev.done b { text-decoration: line-through; }
        .pd-now { position: absolute; left: 3.2rem; right: 0; height: 2px; background: var(--danger); pointer-events: none; z-index: 4; }
        .pd-now::before { content: ''; position: absolute; left: -5px; top: -4px; width: 10px; height: 10px; border-radius: 50%; background: var(--danger); }

        .pd-legend { display: flex; flex-wrap: wrap; gap: .4rem 1rem; margin-top: 1rem; font-size: .75rem; color: var(--muted); }
        .pd-legend span { display: inline-flex; align-items: center; gap: .35rem; }
        .pd-legend i { width: 9px; height: 9px; border-radius: 3px; background: var(--k); display: inline-block; }

        .pd-aside { display: grid; gap: 1rem; }
        .pd-h { font-weight: 700; font-size: .95rem; margin-bottom: .7rem; }
        .pd-progress { height: 8px; border-radius: 8px; background: var(--surface2); overflow: hidden; }
        .pd-progress i { display: block; height: 100%; background: var(--brand); border-radius: 8px; transition: width .22s ease; }
        .pd-next { display: flex; gap: .75rem; padding: .7rem; border-radius: 14px; border-left: 4px solid var(--k); background: var(--ks); width: 100%; text-align: left; }
        .pd-next b { display: block; font-size: .92rem; }
        .pd-next small { color: var(--muted); font-size: .78rem; }
        .pd-row { display: flex; justify-content: space-between; gap: 1rem; font-size: .85rem; padding: .3rem 0; }
        .pd-row span { color: var(--muted); }
        .pd-link { color: var(--brand); font-weight: 600; font-size: .82rem; text-decoration: none; }
        .pd-link:hover { text-decoration: underline; }
        .pd-admin-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
            width: 100%; margin-top: .75rem; height: 2.5rem; padding: 0 .9rem;
            border-radius: 12px; background: var(--brand-soft); color: var(--brand);
            font-weight: 700; font-size: .84rem; text-decoration: none;
            border: 1px solid transparent; transition: transform .12s, border-color .15s, filter .15s;
        }
        .pd-admin-btn:hover { border-color: var(--brand); transform: translateY(-1px); }
        .pd-admin-btn:active { transform: scale(.98); }
        .pd-switch { -webkit-appearance: none; appearance: none; width: 2.9rem; height: 1.6rem; border-radius: 999px; background: rgba(148,163,184,.45); position: relative; flex-shrink: 0; transition: background-color .2s; }
        .pd-switch::after { content: ''; position: absolute; top: 3px; left: 3px; width: 1.2rem; height: 1.2rem; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.35); transition: transform .2s; }
        .pd-switch:checked { background: var(--brand); }
        .pd-switch:checked::after { transform: translateX(1.3rem); }
        .pd-switch:focus-visible, .pd-ibtn:focus-visible, .pd-pill:focus-visible, .pd-cell:focus-visible, .pd-slot:focus-visible, .pd-ev:focus-visible, .pd-wrow:focus-visible, .pd-seg button:focus-visible, .pd-titem:focus-visible, .pd-admin-btn:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }

        .pd-tasklist { display: flex; flex-direction: column; gap: .65rem; max-height: 22rem; overflow-y: auto; padding-right: 2px; }
        .pd-titem { display: flex; flex-direction: column; gap: .45rem; padding: .7rem .75rem; border-radius: 14px; border-left: 4px solid var(--k); background: var(--ks); width: 100%; text-align: left; transition: transform .12s, filter .12s; }
        .pd-titem:hover { transform: translateY(-1px); filter: brightness(1.03); }
        .pd-titem-top { display: flex; justify-content: space-between; align-items: flex-start; gap: .5rem; }
        .pd-titem-top b { font-size: .88rem; line-height: 1.25; color: var(--ink); overflow-wrap: anywhere; }
        .pd-titem-top small { font-size: .74rem; color: var(--muted); white-space: nowrap; flex-shrink: 0; }
        .pd-titem-meta { display: flex; justify-content: space-between; align-items: center; gap: .5rem; font-size: .74rem; font-weight: 600; }
        .pd-tbar { height: 6px; border-radius: 999px; background: rgba(128,136,168,.22); overflow: hidden; }
        .pd-tbar i { display: block; height: 100%; border-radius: 999px; transition: width .6s linear, background-color .3s ease; }
        .pd-badge-live { display: inline-flex; align-items: center; gap: 4px; font-size: .68rem; font-weight: 700; padding: 1px 6px; border-radius: 999px; background: rgba(31,169,113,.16); color: var(--ok); }
        .pd-badge-live::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; animation: pd-pulse 1.2s infinite; }

        .pd-overlay { position: fixed; inset: 0; z-index: 9990; background: rgba(8,10,24,.55); display: flex; align-items: flex-end; justify-content: center; }
        .pd-sheet { width: 100%; max-width: 30rem; max-height: 94dvh; overflow-y: auto; background: var(--surface); color: var(--ink); border-radius: 26px 26px 0 0;
            padding: 1.1rem 1.1rem calc(1.25rem + env(safe-area-inset-bottom)); animation: pd-up .22s ease-out; }
        @media (min-width: 640px) { .pd-overlay { align-items: center; } .pd-sheet { border-radius: 26px; } }
        @keyframes pd-up { from { transform: translateY(24px); opacity: .4; } to { transform: none; opacity: 1; } }
        @media (prefers-reduced-motion: reduce) { .pd-sheet, .pd-mic.on, .pd-modal-backdrop, .pd-modal-card, .pd-toast { animation: none; } .pd * { transition-duration: .01ms !important; } }
        .pd-grab { width: 2.5rem; height: 4px; border-radius: 4px; background: var(--line); margin: 0 auto .8rem; }
        .pd-label { display: block; font-size: .78rem; font-weight: 600; color: var(--muted); margin-bottom: .3rem; }
        .pd-field { width: 100%; padding: .7rem .85rem; font-size: 16px; border-radius: 12px; background: var(--surface2); color: var(--ink); border: 1px solid transparent; transition: border-color .15s; font-family: inherit; }
        .pd-field:hover { border-color: var(--line); }
        .pd-field:focus { outline: 2px solid var(--brand); outline-offset: 1px; border-color: transparent; }
        .pd-err { display: block; font-size: .75rem; color: var(--danger); margin-top: .25rem; }
        .pd-types { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
        .pd-type { position: relative; display: block; }
        .pd-type span { display: flex; align-items: center; gap: .5rem; padding: .6rem .75rem; border-radius: 12px; background: var(--surface2); font-size: .85rem; font-weight: 600; border: 2px solid transparent; transition: border-color .15s, background-color .15s; }
        .pd-type span::before { content: ''; width: 10px; height: 10px; border-radius: 3px; background: var(--k); }
        .pd-type input:checked + span { background: var(--ks); border-color: var(--k); }
        .pd-type input:focus-visible + span { outline: 2px solid var(--brand); outline-offset: 2px; }
        .pd-durs { display: flex; gap: .4rem; flex-wrap: wrap; margin-top: .5rem; }
        .pd-durs button { padding: .35rem .75rem; border-radius: 999px; background: var(--surface2); font-size: .8rem; font-weight: 600; color: var(--muted); }
        .pd-durs button.on { background: var(--brand); color: #fff; }
        .pd-durs button:hover { background: var(--brand-soft); color: var(--brand); }
        .pd-btn { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; width: 100%; height: 3rem; border-radius: 14px; background: var(--brand); color: #fff; font-weight: 700; font-size: .95rem; transition: filter .15s, transform .1s; }
        .pd-btn:hover { filter: brightness(1.08); }
        .pd-btn:active { transform: scale(.98); }
        .pd-btn.ghost { background: var(--surface2); color: var(--ink); }
        .pd-btn.danger { background: transparent; color: var(--danger); border: 1px solid var(--line); }
        .pd-warn { background: var(--warn-bg); color: var(--warn-ink); border-radius: 14px; padding: .8rem .9rem; font-size: .82rem; }

        @keyframes pd-fade-in { from { opacity: 0; } to { opacity: 1; } }
        @keyframes pd-fade-out { from { opacity: 1; } to { opacity: 0; } }
        @keyframes pd-pop-in {
            0% { opacity: 0; transform: translateY(10px) scale(.94); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes pd-pop-out {
            0% { opacity: 1; transform: translateY(0) scale(1); }
            100% { opacity: 0; transform: translateY(6px) scale(.96); }
        }
        @keyframes pd-toast-in {
            0% { opacity: 0; transform: translate(-50%, -14px) scale(.95); }
            100% { opacity: 1; transform: translate(-50%, 0) scale(1); }
        }
        @keyframes pd-spin { to { transform: rotate(360deg); } }

        .pd-modal-backdrop {
            position: fixed; inset: 0; z-index: 10005;
            background: rgba(8,10,24,.62); backdrop-filter: blur(4px);
            display: flex; align-items: center; justify-content: center; padding: 1rem;
            animation: pd-fade-in .14s cubic-bezier(.16,1,.3,1) forwards;
        }
        .pd-modal-backdrop.closing { animation: pd-fade-out .11s ease-in forwards; }

        .pd-modal-card {
            width: 100%; max-width: 24rem;
            background: var(--surface); color: var(--ink);
            border: 1px solid var(--line); border-radius: 22px; padding: 1.25rem;
            box-shadow: 0 24px 60px -16px rgba(8,10,24,.55);
            will-change: transform, opacity;
            animation: pd-pop-in .16s cubic-bezier(.16,1,.3,1) forwards;
        }
        .pd-modal-backdrop.closing .pd-modal-card { animation: pd-pop-out .11s ease-in forwards; }

        .pd-modal-head { display: flex; align-items: flex-start; gap: .8rem; }
        .pd-modal-badge { width: 2.5rem; height: 2.5rem; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; transition: background-color .15s, color .15s; }
        .pd-modal-badge.info, .pd-modal-badge.loading { background: var(--brand-soft); color: var(--brand); }
        .pd-modal-badge.success { background: var(--ok-soft); color: var(--ok); }
        .pd-modal-badge.warning { background: var(--warn-bg); color: var(--warn-ink); }
        .pd-modal-badge.error { background: var(--err-soft); color: var(--danger); }
        .pd-spin { animation: pd-spin .7s linear infinite; }
        .pd-modal-title { font-weight: 700; font-size: 1rem; line-height: 1.3; }
        .pd-modal-msg { margin-top: .35rem; font-size: .86rem; line-height: 1.5; color: var(--muted); overflow-wrap: anywhere; }
        .pd-modal-foot { margin-top: 1.1rem; display: flex; justify-content: flex-end; gap: .5rem; }
        .pd-modal-ok { height: 2.5rem; padding: 0 1.25rem; border-radius: 12px; background: var(--brand); color: #fff; font-weight: 700; font-size: .85rem; transition: filter .12s, transform .1s; }
        .pd-modal-ok:hover { filter: brightness(1.08); }
        .pd-modal-ok:active { transform: scale(.97); }

        .pd-fabs { position: fixed; right: 1rem; bottom: calc(1.1rem + env(safe-area-inset-bottom)); z-index: 9980; display: flex; flex-direction: column; align-items: flex-end; gap: .7rem; }
        @media (min-width: 640px) { .pd-fabs { right: 1.5rem; bottom: 1.5rem; } }
        .pd-fab { height: 3.5rem; min-width: 3.5rem; padding: 0 1.1rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
            font-weight: 700; font-size: .9rem; box-shadow: 0 14px 30px -10px rgba(40,30,160,.55); transition: transform .15s; }
        .pd-fab:hover { transform: translateY(-2px); }
        .pd-fab.add { background: var(--brand); color: #fff; }
        .pd-fab.chat { background: var(--surface); color: var(--brand); border: 1px solid var(--line); }
        .pd-chat { position: fixed; z-index: 9999; left: .5rem; right: .5rem; bottom: .5rem; height: calc(100dvh - 4.5rem); max-height: 42rem; display: flex; flex-direction: column; overflow: hidden;
            background: var(--surface); border: 1px solid var(--line); border-radius: 24px; box-shadow: 0 24px 60px -20px rgba(10,15,40,.5); padding-bottom: env(safe-area-inset-bottom); animation: pd-up .22s ease-out; }
        @media (min-width: 640px) { .pd-chat { left: auto; right: 1.5rem; bottom: 6rem; width: 24rem; height: 32rem; } }
        .pd-chat-head { display: flex; align-items: center; justify-content: space-between; padding: .85rem 1rem; background: var(--brand); color: #fff; }
        .pd-chat-body { flex: 1; overflow-y: auto; padding: 1rem; display: flex; flex-direction: column; gap: .6rem; background: var(--bg); overscroll-behavior: contain; }
        .pd-bubble { max-width: 85%; padding: .65rem .85rem; font-size: .85rem; line-height: 1.5; white-space: pre-line; border-radius: 18px; overflow-wrap: anywhere; }
        .pd-bubble.user { align-self: flex-end; background: var(--brand); color: #fff; border-bottom-right-radius: 6px; }
        .pd-bubble.ai { align-self: flex-start; background: var(--surface); border: 1px solid var(--line); border-bottom-left-radius: 6px; }
        .pd-chat-foot { padding: .7rem; border-top: 1px solid var(--line); background: var(--surface); }
        .pd-mic.on { background: var(--danger); color: #fff; animation: pd-pulse 1.2s ease-in-out infinite; }
        @keyframes pd-pulse { 50% { opacity: .55; } }
        .pd-iconbtn { width: 2.4rem; height: 2.4rem; display: inline-flex; align-items: center; justify-content: center; border-radius: 12px; color: var(--muted); flex-shrink: 0; }
        .pd-iconbtn:hover { background: var(--surface2); color: var(--brand); }

        .pd-alarm { position: fixed; inset: 0; z-index: 10000; background: rgba(8,10,24,.75); display: flex; align-items: center; justify-content: center; padding: 1rem; }
        .pd-alarm-box { width: 100%; max-width: 26rem; background: var(--surface); color: var(--ink); border-radius: 26px; padding: 1.4rem; text-align: center; box-shadow: 0 30px 80px -20px rgba(0,0,0,.7); animation: pd-ring 1s ease-in-out infinite; }
        @keyframes pd-ring { 0%, 100% { transform: rotate(0); } 10%, 30% { transform: rotate(-1.5deg); } 20%, 40% { transform: rotate(1.5deg); } 50% { transform: rotate(0); } }
        @media (prefers-reduced-motion: reduce) { .pd-alarm-box { animation: none; } }
        .pd-alarm-bell { width: 3.6rem; height: 3.6rem; border-radius: 50%; background: var(--brand-soft); color: var(--brand); display: inline-flex; align-items: center; justify-content: center; margin-bottom: .7rem; }
        .pd-alarm-bell svg { width: 1.8rem; height: 1.8rem; }
        .pd-alarm h2 { font-family: 'Noto Serif Georgian', Georgia, serif; font-size: 1.4rem; line-height: 1.25; overflow-wrap: anywhere; }
        .pd-alarm p { color: var(--muted); font-size: .9rem; margin-top: .3rem; overflow-wrap: anywhere; }
        .pd-alarm-q { margin: 1rem 0 .9rem; font-weight: 700; }
        .pd-alarm-btns { display: grid; gap: .6rem; }
        .pd-btn.good { background: #1FA971; }
        .pd-btn.bad { background: var(--danger); }
        .pd-toast { position: fixed; z-index: 10001; left: 50%; transform: translateX(-50%); top: 1rem; max-width: calc(100% - 2rem); background: var(--brand); color: #fff; padding: .7rem 1rem; border-radius: 14px; font-weight: 600; font-size: .9rem; box-shadow: 0 14px 30px -10px rgba(0,0,0,.5); animation: pd-toast-in .16s cubic-bezier(.16,1,.3,1) forwards; }
    </style>

    <div class="pd-wrap">

        {{-- ზედა ზოლი --}}
        <header class="pd-top">
            <div>
                <p class="pd-hello">გამარჯობა, {{ $firstName }}</p>
                <h1 class="pd-title">
                    @if($view === 'day')<span class="pd-hello" style="display:block;font-family:inherit;font-size:.9rem;font-weight:600">{{ $wd[$cur->dayOfWeekIso] }}</span>@endif
                    {{ $title }}
                </h1>
            </div>

            <div class="pd-tools">
                <div class="pd-seg" role="tablist" aria-label="ხედი">
                    <button type="button" wire:click="setView('month')" class="{{ $view === 'month' ? 'on' : '' }}" role="tab" aria-selected="{{ $view === 'month' ? 'true' : 'false' }}">თვე</button>
                    <button type="button" wire:click="setView('week')" class="{{ $view === 'week' ? 'on' : '' }}" role="tab" aria-selected="{{ $view === 'week' ? 'true' : 'false' }}">კვირა</button>
                    <button type="button" wire:click="setView('day')" class="{{ $view === 'day' ? 'on' : '' }}" role="tab" aria-selected="{{ $view === 'day' ? 'true' : 'false' }}">დღე</button>
                </div>
                <button type="button" wire:click="step(-1)" class="pd-ibtn" aria-label="წინა">{!! $ic($I['left']) !!}</button>
                <button type="button" wire:click="goToday" class="pd-pill">დღეს</button>
                <button type="button" wire:click="step(1)" class="pd-ibtn" aria-label="შემდეგი">{!! $ic($I['right']) !!}</button>
                <a href="{{ route('analytics') }}" class="pd-pill pd-pill-link">
                    {!! $ic($I['spark'], 'pd-ic') !!}
                    <span>AI ანალიტიკა</span>
                </a>
            </div>
        </header>

        <div class="pd-grid">

            {{-- კალენდარი --}}
            <section class="pd-card pd-cal" aria-label="კალენდარი">

                @if($view === 'month')
                    <div class="pd-dows">
                        @foreach($wdShort as $s)<span>{{ $s }}</span>@endforeach
                    </div>
                    <div class="pd-month">
                        @foreach($month as $wi => $weekRow)
                            @foreach($weekRow as $c)
                                @php
                                    $monthEntries = $c['entries'] ?? [];
                                @endphp
                                <button type="button" wire:key="m-{{ $c['key'] }}" wire:click="openDay('{{ $c['key'] }}')"
                                        class="pd-cell {{ $c['inMonth'] ? '' : 'dim' }} {{ $c['today'] ? 'today' : '' }}"
                                        aria-label="{{ $c['num'] }} {{ $months[(int) substr($c['key'], 5, 2) - 1] }}, დავალებები: {{ $c['count'] }}">
                                    <span class="pd-num">{{ $c['num'] }}</span>

                                    @if($c['count'])
                                        <span class="pd-dots">
                                            @foreach(array_slice($monthEntries, 0, 6) as $en)
                                                <i class="pd-dot k-{{ $kind[$en['kind']] ?? 'task' }} {{ $en['done'] ? 'done' : '' }}"></i>
                                            @endforeach
                                        </span>
                                        <span class="pd-chips">
                                            @foreach(array_slice($monthEntries, 0, 3) as $en)
                                                <span class="pd-chip k-{{ $kind[$en['kind']] ?? 'task' }} {{ $en['done'] ? 'done' : '' }}">{{ $en['time'] }} {{ $en['title'] }}</span>
                                            @endforeach
                                            @if($c['count'] > 3)<span class="pd-more">+{{ $c['count'] - 3 }} კიდევ</span>@endif
                                        </span>
                                    @endif

                                    @if($c['load'] > 0)
                                        <span class="pd-gauge {{ $c['over'] ? 'over' : '' }}" title="სასწავლო დატვირთვა"><i style="width: {{ $c['load'] }}%"></i></span>
                                    @endif
                                </button>
                            @endforeach
                        @endforeach
                    </div>
                    <p class="pd-hint" style="margin-top:.9rem">დააჭირე დღეს, რომ საათებად გაიშალოს. ქვედა ზოლი აჩვენებს, რამდენს უახლოვდები შენს დღიურ სასწავლო ლიმიტს.</p>

                @elseif($view === 'week')
                    <div class="pd-wscale" aria-hidden="true">
                        <span></span>
                        <div>
                            @foreach([6, 9, 12, 15, 18, 21] as $h)
                                <span style="left: {{ ($h - 6) / 18 * 100 }}%">{{ sprintf('%02d', $h) }}</span>
                            @endforeach
                        </div>
                    </div>
                    @foreach($week as $w)
                        <button type="button" wire:key="w-{{ $w['key'] }}" wire:click="openDay('{{ $w['key'] }}')" class="pd-wrow {{ $w['today'] ? 'today' : '' }}">
                            <span class="pd-wlab"><b>{{ $w['date']->day }}</b><small>{{ $wdShort[$w['date']->dayOfWeekIso] }}</small></span>
                            <span>
                                <span class="pd-strip" style="display:block">
                                    @foreach($w['segs'] as $sg)
                                        <i class="pd-sg k-{{ $sg['kind'] }} {{ $sg['kind'] === 'school' ? 'school' : '' }} {{ $sg['done'] ? 'done' : '' }}"
                                           style="left: {{ $sg['left'] }}%; width: {{ $sg['width'] }}%" title="{{ $sg['label'] }}"></i>
                                    @endforeach
                                </span>
                                @if($w['count'])<span class="pd-wsum" style="display:block">{{ $w['count'] }} დავალება · შესრულებულია {{ $w['done'] }}</span>@endif
                            </span>
                        </button>
                    @endforeach
                    <p class="pd-hint" style="margin-top:.9rem">ზოლზე 06:00-დან 24:00-მდე ჩანს სკოლა, რეპეტიტორი, წრეები და დავალებები. დააჭირე დღეს, რომ დაწვრილებით ნახო.</p>

                @else
                    <div class="pd-dayhead">
                        <b>{{ $wd[$cur->dayOfWeekIso] }}, {{ $cur->day }} {{ $months[$cur->month - 1] }}</b>
                        <span class="pd-hint">დააჭირე საათს ან ნახევარ საათს, რომ დავალება დაამატო</span>
                    </div>

                    <div class="pd-hours">
                        @for($h = $day['hStart']; $h < $day['hEnd']; $h++)
                            <div class="pd-hour" wire:key="h-{{ $h }}">
                                <span class="pd-hlab">{{ sprintf('%02d:00', $h) }}</span>
                                <div class="pd-slots">
                                    @foreach([0, 30] as $mm)
                                        @php
                                            $ss = $h * 60 + $mm; $se = $ss + 30;
                                            $busy = collect($day['bands'])->contains(fn ($b) => $b['sm'] < $se && $b['em'] > $ss);
                                            $tm = sprintf('%02d:%02d', $h, $mm);
                                        @endphp
                                        @if($busy)
                                            <div class="pd-slot busy" aria-hidden="true"></div>
                                        @else
                                            <button type="button" class="pd-slot" wire:click="openNew('{{ $day['key'] }}', '{{ $tm }}')" aria-label="დაამატე {{ $tm }}-ზე"></button>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endfor

                        <div class="pd-layer">
                            @foreach($day['bands'] as $b)
                                <div class="pd-band k-{{ $kind[$b['kind']] ?? 'school' }}"
                                     style="top: calc(var(--hh) * {{ ($b['sm'] - $day['hStart'] * 60) / 60 }}); height: calc(var(--hh) * {{ max(0.3, ($b['em'] - $b['sm']) / 60) }});">
                                    {{ $b['label'] }} · {{ sprintf('%02d:%02d', intdiv($b['sm'], 60), $b['sm'] % 60) }}–{{ $b['em'] >= 1440 ? '24:00' : sprintf('%02d:%02d', intdiv($b['em'], 60), $b['em'] % 60) }}
                                </div>
                            @endforeach

                            @foreach($day['events'] as $e)
                                @php $t = $e['task']; @endphp
                                <button type="button" wire:key="ev-{{ $t->id }}" wire:click="editTask({{ $t->id }})"
                                        class="pd-ev k-{{ $kind[$t->type] ?? 'task' }} {{ $t->is_completed ? 'done' : '' }} {{ ($e['em'] - $e['sm']) < 40 ? 'short' : '' }}"
                                        style="top: calc(var(--hh) * {{ ($e['sm'] - $day['hStart'] * 60) / 60 }});
                                               height: calc(var(--hh) * {{ max(0.5, ($e['em'] - $e['sm']) / 60) }} - 2px);
                                               left: calc({{ $e['lane'] }} / {{ $e['lanes'] }} * 100% + 2px);
                                               width: calc(100% / {{ $e['lanes'] }} - 4px);">
                                    <b>{{ $t->title }}</b>
                                    <small>{{ $t->start_time->format('H:i') }}–{{ $t->end_time->format('H:i') }}@if($t->description) · {{ $t->description }}@endif</small>
                                </button>
                            @endforeach

                            @foreach(($day['virtualEvents'] ?? []) as $ve)
                                @php
                                    $vStart = substr((string) $ve['start_time'], 0, 5);
                                    $vEnd = substr((string) $ve['end_time'], 0, 5);
                                @endphp
                                <button type="button"
                                        wire:key="ve-{{ $ve['rule_id'] }}-{{ $ve['occurrence_date'] }}"
                                        wire:click="materializeVirtual({{ (int) $ve['rule_id'] }}, '{{ $ve['occurrence_date'] }}')"
                                        class="pd-ev k-{{ $kind[$ve['type']] ?? 'activity' }} {{ ($ve['em'] - $ve['sm']) < 40 ? 'short' : '' }}"
                                        style="top: calc(var(--hh) * {{ ($ve['sm'] - $day['hStart'] * 60) / 60 }});
                                               height: calc(var(--hh) * {{ max(0.5, ($ve['em'] - $ve['sm']) / 60) }} - 2px);
                                               left: calc({{ $ve['lane'] }} / {{ $ve['lanes'] }} * 100% + 2px);
                                               width: calc(100% / {{ $ve['lanes'] }} - 4px);">
                                    <b>{{ $ve['title'] }}</b>
                                    <small>{{ $vStart }}–{{ $vEnd }}@if(!empty($ve['description'])) · {{ $ve['description'] }}@endif</small>
                                </button>
                            @endforeach

                            @if($day['nowTop'] !== null)
                                <div class="pd-now" style="top: calc(var(--hh) * {{ $day['nowTop'] }})"></div>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="pd-legend" aria-label="ფერების აღნიშვნა">
                    <span class="k-task"><i></i>სკოლის დავალება</span>
                    <span class="k-tutor"><i></i>რეპეტიტორი</span>
                    <span class="k-activity"><i></i>წრე / ჰობი</span>
                    <span class="k-break"><i></i>დასვენება</span>
                    @if($view !== 'month')<span class="k-school"><i></i>სკოლა (ფონად)</span>@endif
                </div>
            </section>

            {{-- გვერდითი პანელი --}}
            <aside class="pd-aside">
                <div class="pd-card pd-pad">
                    <div class="pd-h">დღეს</div>
                    <div class="pd-row" style="padding-top:0"><span>შესრულებულია</span><b>{{ $todayDone }} / {{ $todayTotal }}</b></div>
                    <div class="pd-progress" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><i style="width: {{ $pct }}%"></i></div>

                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:1.1rem;margin-bottom:.7rem">
                        <div class="pd-h" style="margin:0">ჩანიშნული დავალებები ({{ $upcomingTasks->count() }})</div>
                    </div>

                    <div id="vp-upcoming-data" data-tasks="{{ $upcomingTasks->toJson(JSON_UNESCAPED_UNICODE) }}" hidden></div>

                    <div x-data="vopiTaskTimers()" x-init="init()" wire:ignore.self>
                        <template x-if="items.length === 0">
                            <p class="pd-hint">დაგეგმილი დავალება არ გაქვს.</p>
                        </template>

                        <div class="pd-tasklist" x-show="items.length > 0">
                            <template x-for="t in items" :key="t.id">
                                <button type="button" @click="$wire.editTask(t.id)" class="pd-titem" :class="'k-' + t.kind">
                                    <div class="pd-titem-top">
                                        <b x-text="t.title"></b>
                                        <small x-text="t.timeLabel"></small>
                                    </div>

                                    <div class="pd-titem-meta">
                                        <span x-show="t.live" class="pd-badge-live">მიმდინარეობს</span>
                                        <span x-show="!t.live" style="color:var(--muted)">მოლოდინში</span>
                                        <span :style="'color:' + t.color" x-text="t.statusText"></span>
                                    </div>

                                    <div class="pd-tbar">
                                        <i :style="'width:' + t.pct + '%; background-color:' + t.color"></i>
                                    </div>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="pd-card pd-pad">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.4rem">
                        <div class="pd-h" style="margin:0">ჩემი რეჟიმი</div>
                        <a href="/profile" class="pd-link">შეცვლა</a>
                    </div>
                    <div class="pd-row"><span>მეცადინეობა დღეში</span><b>{{ $profile->avg_study_hours_per_day ?? 2 }} სთ</b></div>
                    <div class="pd-row"><span>ერთ საგანზე</span><b>{{ $profile->avg_minutes_per_subject ?? 45 }} წთ</b></div>
                    <div class="pd-row"><span>სკოლა</span><b>{{ substr($profile->school_start_time ?? '08:30', 0, 5) }}–{{ substr($profile->school_end_time ?? '14:30', 0, 5) }}</b></div>
                </div>

                <div class="pd-card pd-pad">
                    <label style="display:flex;align-items:center;justify-content:space-between;gap:1rem;cursor:pointer">
                        <span>
                            <b style="display:block;font-size:.95rem">მაღვიძარა</b>
                            <span class="pd-hint">შეტყობინება ტელეფონზეც, აპის დახურვისას</span>
                        </span>
                        <input type="checkbox" wire:model="pushEnabled" onchange="togglePushAlarm(this)" class="pd-switch" aria-label="მაღვიძარას ჩართვა">
                    </label>
                    <button type="button" wire:click="sendTestPush" onclick="vopiNotify('იგზავნება სატესტო შეტყობინება...', 'loading', 'შეტყობინების ტესტი')" wire:loading.attr="disabled" wire:target="sendTestPush" class="pd-link" style="margin-top:.8rem">შეტყობინების ტესტი</button>
                </div>

                <div class="pd-card pd-pad">
                    <div class="pd-h" style="margin-bottom:.25rem">დახმარება</div>
                    <p class="pd-hint">კითხვა გაქვს ან ხარვეზი შენიშნე?</p>
                    <a href="https://www.facebook.com/messages/t/865395110001790"
                       data-app-url="fb-messenger://user-thread/865395110001790"
                       onclick="return openMessengerApp(this)"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="pd-admin-btn">
                        {!! $ic($I['chat'], 'pd-ic') !!}
                        <span>დაუკავშირდი ადმინს</span>
                    </a>
                </div>
            </aside>
        </div>
    </div>

    {{-- დავალების ფანჯარა --}}
    @if($sheetOpen)
        <div class="pd-overlay" wire:click.self="closeSheet">
            <div class="pd-sheet" role="dialog" aria-label="{{ $editingId ? 'დავალების რედაქტირება' : 'ახალი დავალება' }}"
                 x-data="{
                    d: null,
                    toMin(v) { if (!v) return null; const a = v.split(':').map(Number); return a[0] * 60 + a[1]; },
                    fmt(t) { t = Math.max(0, Math.min(t, 1439)); return String(Math.floor(t / 60)).padStart(2, '0') + ':' + String(t % 60).padStart(2, '0'); },
                    put(ref, v) { ref.value = v; ref.dispatchEvent(new Event('input', { bubbles: true })); },
                    pick(m) { this.d = m; this.apply(); },
                    apply() { const s = this.toMin(this.$refs.start.value); if (s === null || !this.d) return; this.put(this.$refs.end, this.fmt(s + this.d)); },
                    now() { const n = new Date(); const t = Math.ceil((n.getHours() * 60 + n.getMinutes()) / 5) * 5; this.put(this.$refs.start, this.fmt(t)); this.apply(); },
                    len() { const s = this.toMin(this.$refs.start.value), e = this.toMin(this.$refs.end.value); return (s === null || e === null || e <= s) ? null : e - s; },
                    label() { const l = this.len(); if (!l) return ''; const h = Math.floor(l / 60), m = l % 60; return (h ? h + ' სთ ' : '') + (m ? m + ' წთ' : ''); }
                 }"
                 x-init="$nextTick(() => { const l = len(); d = [30, 45, 60, 90, 120].includes(l) ? l : null; })">
                <div class="pd-grab"></div>
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.9rem">
                    <h2 style="font-weight:700;font-size:1.1rem">{{ $editingId ? 'დავალების რედაქტირება' : 'ახალი დავალება' }}</h2>
                    <button type="button" wire:click="closeSheet" class="pd-iconbtn" aria-label="დახურვა">{!! $ic($I['close']) !!}</button>
                </div>

                <form wire:submit="saveTask" style="display:grid;gap:.95rem">
                    <div>
                        <label class="pd-label" for="f-title">საგანი ან დავალება</label>
                        <input id="f-title" type="text" wire:model="title" placeholder="მაგ: მათემატიკა" class="pd-field" autocomplete="off">
                        @error('title') <span class="pd-err">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="pd-label" for="f-desc">გვერდი, ნომერი, დეტალები</label>
                        <input id="f-desc" type="text" wire:model="description" placeholder="მაგ: გვ. 45, №3" class="pd-field" autocomplete="off">
                        @error('description') <span class="pd-err">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <span class="pd-label">ტიპი</span>
                        <div class="pd-types">
                            @foreach($typeLabels as $val => $lab)
                                <label class="pd-type k-{{ $kind[$val] }}">
                                    <input type="radio" value="{{ $val }}" wire:model="type" class="pd-sr">
                                    <span>{{ $lab }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="pd-label" for="f-date">თარიღი</label>
                        <input id="f-date" type="date" wire:model="date" class="pd-field">
                        @error('date') <span class="pd-err">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
                            <div>
                                <div style="display:flex;align-items:center;justify-content:space-between">
                                    <label class="pd-label" for="f-start">დაწყება</label>
                                    <button type="button" @click="now()" class="pd-link" style="margin-bottom:.3rem">ახლა</button>
                                </div>
                                <input id="f-start" x-ref="start" type="time" step="300" wire:model="start" @input="apply()" class="pd-field">
                                @error('start') <span class="pd-err">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="pd-label" for="f-end">დასრულება</label>
                                <input id="f-end" x-ref="end" type="time" step="300" wire:model="end" @input="d = [30,45,60,90,120].includes(len()) ? len() : null" class="pd-field">
                                @error('end') <span class="pd-err">{{ $message }}</span> @enderror
                            </div>
                        </div>
                        <span class="pd-label" style="margin-top:.8rem">რამდენ ხანს?</span>
                        <div class="pd-durs" style="margin-top:0" aria-label="ხანგრძლივობა">
                            @foreach([30 => '30 წთ', 45 => '45 წთ', 60 => '1 სთ', 90 => '1.5 სთ', 120 => '2 სთ'] as $m => $lab)
                                <button type="button" @click="pick({{ $m }})" :class="d === {{ $m }} ? 'on' : ''">{{ $lab }}</button>
                            @endforeach
                        </div>
                        <p class="pd-hint" x-show="label()" style="margin-top:.5rem">ხანგრძლივობა: <b x-text="label()"></b></p>
                    </div>

                    @if($conflictWarnings)
                        <div class="pd-warn" role="alert">
                            <div style="display:flex;align-items:center;gap:.4rem;font-weight:700;margin-bottom:.3rem">{!! $ic($I['alert']) !!} ამ დროს უკვე დაკავებულია</div>
                            @foreach($conflictWarnings as $w)<div>• {{ $w }}</div>@endforeach
                            <button type="button" wire:click="confirmConflict" style="margin-top:.5rem;font-weight:700;text-decoration:underline">მაინც დამატება</button>
                        </div>
                    @endif

                    <button type="submit" class="pd-btn" wire:loading.attr="disabled" wire:target="saveTask">{{ $editingId ? 'შენახვა' : 'დამატება განრიგში' }}</button>

                    @if($editingId)
                        <div>
                            <button type="button" wire:click="deleteTask({{ $editingId }})" wire:confirm="წავშალოთ დავალება?" class="pd-btn danger">{!! $ic($I['trash']) !!} წაშლა</button>
                        </div>
                    @endif
                </form>
            </div>
        </div>
    @endif

    {{-- მცურავი ღილაკები --}}
    <div class="pd-fabs" style="{{ $isChatOpen ? 'display:none' : '' }}">
        <button type="button" x-data @click="(() => { const n = new Date(), p = v => String(v).padStart(2, '0'); const today = n.getFullYear() + '-' + p(n.getMonth() + 1) + '-' + p(n.getDate());
                const t = Math.min(Math.ceil((n.getHours() * 60 + n.getMinutes()) / 5) * 5, 1380);
                const d = '{{ $addDate }}'; $wire.openNew(d === today ? d : d, d === today ? p(Math.floor(t / 60)) + ':' + p(t % 60) : '{{ $defaultTime }}'); })()" class="pd-fab add" aria-label="ახალი დავალება">{!! $ic($I['plus'], 'pd-ic') !!}</button>
        <button type="button" wire:click="toggleChat" class="pd-fab chat" aria-label="ასისტენტის გახსნა">{!! $ic($I['chat'], 'pd-ic') !!}</button>
    </div>

    {{-- ჩატი --}}
    @if($isChatOpen)
        <div class="pd-chat" role="dialog" aria-label="სასწავლო ასისტენტი">
            <div class="pd-chat-head">
                <div style="display:flex;align-items:center;gap:.5rem">
                    <img src="/images/logo.png" alt="" style="width:1.5rem;height:1.5rem">
                    <b style="font-size:.9rem">სასწავლო ასისტენტი</b>
                </div>
                <button type="button" wire:click="toggleChat" class="pd-iconbtn" style="color:#fff" aria-label="დახურვა">{!! $ic($I['close']) !!}</button>
            </div>

            <div id="chat-scroll" class="pd-chat-body">
                @foreach($chatHistory as $i => $msg)
                    <div wire:key="msg-{{ $i }}" class="pd-bubble {{ $msg['sender'] === 'user' ? 'user' : 'ai' }}">@if(!empty($msg['image']))<img src="{{ $msg['image'] }}" alt="გაგზავნილი ფოტო" style="display:block;border-radius:12px;margin-bottom:.5rem;max-height:10rem;width:auto">@endif{{ $msg['text'] }}</div>
                @endforeach

                <div id="vopi-ai-progress-wrap" wire:ignore class="pd-bubble ai" style="display:none;width:78%;max-width:18rem">
                    <div style="display:flex;justify-content:space-between;align-items:center;font-size:.78rem;font-weight:700;margin-bottom:.35rem">
                        <span>ვამუშავებ დავალებას...</span>
                        <span id="vopi-ai-pct-text">12%</span>
                    </div>
                    <div class="pd-progress" style="height:6px">
                        <i id="vopi-ai-pct-bar" style="width:12%"></i>
                    </div>
                </div>
            </div>

            <div class="pd-chat-foot" x-data="voiceInput()">
                @if($photo)
                    <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.5rem">
                        @if(str_starts_with((string) $photo->getMimeType(), 'image/'))
                            <img src="{{ $photo->temporaryUrl() }}" alt="არჩეული ფოტო" style="width:4rem;height:4rem;border-radius:12px;object-fit:cover;border:1px solid var(--line)">
                        @endif
                        <span style="flex:1;font-size:.78rem;color:var(--brand)">ფოტო მზადაა გასაგზავნად</span>
                        <button type="button" wire:click="removePhoto" class="pd-iconbtn" aria-label="ფოტოს მოხსნა">{!! $ic($I['close']) !!}</button>
                    </div>
                @endif
                <div wire:loading wire:target="photo" style="font-size:.75rem;color:var(--muted);margin-bottom:.5rem">ფოტო იტვირთება...</div>
                @error('photo') <div class="pd-err" style="margin-bottom:.5rem">{{ $message }}</div> @enderror

                <div style="display:flex;align-items:center;gap:.35rem">
                    <label class="pd-iconbtn" title="ფოტოს ატვირთვა" aria-label="ფოტოს ატვირთვა">
                        {!! $ic($I['cam'], 'pd-ic') !!}
                        <input type="file" accept="image/*" class="pd-sr" @change="pick($event)">
                    </label>
                    <button type="button" x-show="supported" @click="toggle()" :class="listening ? 'on' : ''" class="pd-iconbtn pd-mic" title="ხმით საუბარი" aria-label="ხმით საუბარი">{!! $ic($I['mic'], 'pd-ic') !!}</button>
                    <input type="text"
                           wire:model="aiMessage"
                           @keydown.enter="if ($event.target.value.trim() !== '') window.vopiAiProgress.start()"
                           wire:keydown.enter="sendMessageToAi"
                           placeholder="ჩაწერე ან თქვი დავალება..."
                           class="pd-field"
                           style="min-width:0;padding:.6rem .8rem">
                    <button type="button"
                            @click="window.vopiAiProgress.start()"
                            wire:click="sendMessageToAi"
                            wire:loading.attr="disabled"
                            wire:target="sendMessageToAi,photo"
                            class="pd-btn"
                            style="width:2.6rem;height:2.6rem;flex-shrink:0;padding:0"
                            aria-label="გაგზავნა">{!! $ic($I['send'], 'pd-ic') !!}</button>
                </div>
            </div>
        </div>
    @endif

    {{-- დიზაინის ალერტ-მოდალი --}}
    <div x-data="{
            open: false,
            closing: false,
            type: 'info',
            title: '',
            message: '',
            closeTimer: null,
            show(detail) {
                clearTimeout(this.closeTimer);
                this.closing = false;
                this.type = detail.type || 'info';
                this.title = detail.title || 'შეტყობინება';
                this.message = detail.message || '';
                this.open = true;
            },
            close() {
                if (!this.open || this.closing) return;
                this.closing = true;
                this.closeTimer = setTimeout(() => {
                    this.open = false;
                    this.closing = false;
                }, 110);
            }
         }"
         @vopi-alert.window="show($event.detail || {})"
         @vopi-close-alert.window="close()"
         wire:ignore.self>
        <template x-if="open">
            <div class="pd-modal-backdrop" :class="{ 'closing': closing }" @click.self="close()" role="alertdialog" aria-modal="true">
                <div class="pd-modal-card">
                    <div class="pd-modal-head">
                        <div class="pd-modal-badge" :class="type">
                            <template x-if="type === 'success'">{!! $ic($I['check'], 'pd-ic') !!}</template>
                            <template x-if="type === 'warning' || type === 'error'">{!! $ic($I['alert'], 'pd-ic') !!}</template>
                            <template x-if="type === 'info'">{!! $ic($I['bell'], 'pd-ic') !!}</template>
                            <template x-if="type === 'loading'">
                                <svg class="pd-ic pd-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
                            </template>
                        </div>
                        <div style="min-width:0;flex:1">
                            <div class="pd-modal-title" x-text="title"></div>
                            <p class="pd-modal-msg" x-text="message"></p>
                        </div>
                    </div>
                    <div class="pd-modal-foot" x-show="type !== 'loading'">
                        <button type="button" class="pd-modal-ok" @click="close()">კარგი</button>
                    </div>
                </div>
            </div>
        </template>
    </div>

    {{-- მაღვიძარას მონაცემები და ფანჯარა --}}
    <div id="vp-alarm-data" data-alarms="{{ $alarms->toJson(JSON_UNESCAPED_UNICODE) }}" hidden></div>
    <div x-data="vopiAlarm()" x-init="start()" wire:ignore.self>
        <template x-if="toast">
            <div class="pd-toast" role="status" x-text="toast"></div>
        </template>
        <template x-if="cur">
            <div class="pd-alarm" role="alertdialog" aria-live="assertive">
                <div class="pd-alarm-box">
                    <div class="pd-alarm-bell">{!! $ic($I['bell']) !!}</div>
                    <h2 x-text="cur.title"></h2>
                    <p x-text="cur.time"></p>
                    <p x-show="cur.description" x-text="cur.description"></p>
                    <div class="pd-alarm-q">დრო ამოიწურა. შეასრულე დავალება?</div>
                    <div class="pd-alarm-btns">
                        <button type="button" class="pd-btn good" @click="answer(true)">{!! $ic($I['check']) !!} შევასრულე</button>
                        <button type="button" class="pd-btn bad" @click="answer(false)">{!! $ic($I['close']) !!} ვერ შევასრულე</button>
                        <button type="button" class="pd-btn ghost" @click="snooze()">{!! $ic($I['clock']) !!} 5 წუთში შემახსენე</button>
                    </div>
                    <p x-show="muted" style="margin-top:.8rem">ხმისთვის ეკრანზე ერთხელ დააჭირე</p>
                </div>
            </div>
        </template>
    </div>

    {{-- სკრიპტები --}}
    <script>
        window.vopiAiProgress = (() => {
            let pct = 0;
            let timer = null;
            let hideTimer = null;

            const render = () => {
                const wrap = document.getElementById('vopi-ai-progress-wrap');
                const txt = document.getElementById('vopi-ai-pct-text');
                const bar = document.getElementById('vopi-ai-pct-bar');
                const sc = document.getElementById('chat-scroll');

                if (wrap) wrap.style.display = pct > 0 ? '' : 'none';
                if (txt) txt.textContent = pct + '%';
                if (bar) bar.style.width = pct + '%';
                if (sc && pct > 0) sc.scrollTop = sc.scrollHeight;
            };

            return {
                start() {
                    clearTimeout(hideTimer);
                    clearInterval(timer);
                    pct = 12;
                    render();

                    timer = setInterval(() => {
                        if (pct < 92) {
                            pct += pct < 50 ? 9 : (pct < 80 ? 5 : 3);
                            if (pct > 92) pct = 92;
                            render();
                        }
                    }, 250);
                },
                done() {
                    if (pct === 0 && !timer) return;
                    clearInterval(timer);
                    timer = null;
                    pct = 100;
                    render();

                    clearTimeout(hideTimer);
                    hideTimer = setTimeout(() => {
                        pct = 0;
                        render();
                    }, 250);
                },
            };
        })();

        function openMessengerApp(link) {
            const webUrl = link.getAttribute('href');
            const appUrl = link.getAttribute('data-app-url');
            const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent || '');

            if (!isMobile || !appUrl) {
                return true;
            }

            const startedAt = Date.now();
            window.location.href = appUrl;

            setTimeout(() => {
                if (!document.hidden && Date.now() - startedAt < 1600) {
                    window.open(webUrl, '_blank', 'noopener,noreferrer');
                }
            }, 900);

            return false;
        }

        function vopiNotify(message, type = 'info', title = null) {
            const titles = {
                info: 'შეტყობინება',
                success: 'წარმატება',
                warning: 'ყურადღება',
                error: 'შეცდომა',
                loading: 'მიმდინარეობს...',
            };
            window.dispatchEvent(new CustomEvent('vopi-alert', {
                detail: {
                    type,
                    title: title || titles[type] || titles.info,
                    message: String(message ?? ''),
                },
            }));
        }

        window.addEventListener('push-test-result', (e) => {
            const msg = e.detail?.message ?? '';
            const isErr = /შეცდომ|error|fail|არ/i.test(msg);
            vopiNotify(msg, isErr ? 'warning' : 'success', 'შეტყობინების ტესტი');
        });

        document.addEventListener('livewire:init', () => {
            Livewire.hook('morph.updated', () => {
                const el = document.getElementById('chat-scroll');
                if (el) el.scrollTop = el.scrollHeight;
                window.vopiAiProgress.done();
            });
        });

        function vopiTaskTimers() {
            const fmtDiff = (ms) => {
                const sec = Math.max(0, Math.floor(ms / 1000));
                const d = Math.floor(sec / 86400);
                const h = Math.floor((sec % 86400) / 3600);
                const m = Math.floor((sec % 3600) / 60);
                const s = sec % 60;
                if (d > 0) return `${d} დღე ${h} სთ`;
                if (h > 0) return `${h} სთ ${m} წთ`;
                if (m > 0) return `${m} წთ ${String(s).padStart(2, '0')} წმ`;
                return `${s} წმ`;
            };

            return {
                items: [],
                init() {
                    this.refresh();
                    setInterval(() => this.refresh(), 1000);
                    if (window.Livewire) {
                        Livewire.hook('morph.updated', () => this.refresh());
                    }
                },
                refresh() {
                    const el = document.getElementById('vp-upcoming-data');
                    if (!el) return;
                    let raw = [];
                    try { raw = JSON.parse(el.dataset.tasks || '[]'); } catch (e) {}
                    const now = Date.now();

                    this.items = raw
                        .filter(t => new Date(t.end).getTime() > now)
                        .map(t => {
                            const s = new Date(t.start).getTime();
                            const e = new Date(t.end).getTime();

                            if (now >= s) {
                                const total = Math.max(1, e - s);
                                const elapsed = now - s;
                                const pct = Math.min(100, Math.max(2, (elapsed / total) * 100));
                                const remRatio = (e - now) / total;

                                let color = '#1FA971';
                                if (remRatio <= 0.15) color = '#D6336C';
                                else if (remRatio <= 0.5) color = '#E58A00';

                                return {
                                    ...t,
                                    live: true,
                                    pct: pct.toFixed(1),
                                    color,
                                    statusText: 'დასრულებამდე: ' + fmtDiff(e - now),
                                };
                            } else {
                                const left = s - now;
                                const windowMs = 2 * 3600 * 1000;
                                const pct = Math.min(100, Math.max(6, ((windowMs - Math.min(left, windowMs)) / windowMs) * 100));
                                const color = left <= 15 * 60000 ? '#E58A00' : '#5B4DF0';

                                return {
                                    ...t,
                                    live: false,
                                    pct: pct.toFixed(1),
                                    color,
                                    statusText: 'დაწყებამდე: ' + fmtDiff(left),
                                };
                            }
                        });
                },
            };
        }

        async function resizeImage(file, max, quality) {
            let bmp;
            try { bmp = await createImageBitmap(file, { imageOrientation: 'from-image' }); }
            catch (e) { bmp = await new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = URL.createObjectURL(file); }); }
            const w = bmp.width, h = bmp.height, k = Math.min(1, max / Math.max(w, h));
            const c = document.createElement('canvas');
            c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k));
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
            ctx.drawImage(bmp, 0, 0, c.width, c.height);
            return new Promise((res) => c.toBlob(res, 'image/jpeg', quality));
        }

        function vopiAlarm() {
            const KEY = 'vopi_alarm_state';
            const load = () => { try { return JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e) { return {}; } };
            const save = (v) => { try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (e) {} };
            const hm = (iso) => { const d = new Date(iso); return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0'); };
            return {
                cur: null, toast: '', muted: false, ctx: null, ringTimer: null, titleTimer: null, baseTitle: document.title,
                start() {
                    if (window.__vopiAlarmOn) return;
                    window.__vopiAlarmOn = true;
                    const unlock = () => { this.audio(); document.removeEventListener('click', unlock); document.removeEventListener('touchstart', unlock); };
                    document.addEventListener('click', unlock);
                    document.addEventListener('touchstart', unlock);
                    setInterval(() => this.tick(), 3000);
                    this.tick();
                },
                audio() {
                    try {
                        this.ctx = this.ctx || new (window.AudioContext || window.webkitAudioContext)();
                        if (this.ctx.state === 'suspended') this.ctx.resume();
                        this.muted = this.ctx.state !== 'running';
                    } catch (e) { this.muted = true; }
                },
                beep() {
                    if (!this.ctx || this.ctx.state !== 'running') { this.muted = true; return; }
                    this.muted = false;
                    const t0 = this.ctx.currentTime;
                    [0, 0.25, 0.5].forEach((o) => {
                        const osc = this.ctx.createOscillator(), g = this.ctx.createGain();
                        osc.type = 'square'; osc.frequency.value = 880;
                        g.gain.setValueAtTime(0.0001, t0 + o);
                        g.gain.exponentialRampToValueAtTime(0.35, t0 + o + 0.02);
                        g.gain.exponentialRampToValueAtTime(0.0001, t0 + o + 0.2);
                        osc.connect(g).connect(this.ctx.destination);
                        osc.start(t0 + o); osc.stop(t0 + o + 0.22);
                    });
                },
                ring() {
                    this.audio();
                    this.beep();
                    this.ringTimer = setInterval(() => { this.audio(); this.beep(); if (navigator.vibrate) navigator.vibrate([500, 200, 500]); }, 1500);
                    let on = false;
                    this.titleTimer = setInterval(() => { on = !on; document.title = on ? '⏰ ' + this.cur.title : this.baseTitle; }, 800);
                },
                quiet() {
                    clearInterval(this.ringTimer); clearInterval(this.titleTimer);
                    this.ringTimer = this.titleTimer = null;
                    document.title = this.baseTitle;
                },
                notify(a) {
                    if (!('Notification' in window) || Notification.permission !== 'granted' || !document.hidden) return;
                    const opts = { body: a.time + (a.description ? '\n' + a.description : ''), icon: '/images/icon-192.png', tag: 'local-' + a.id, requireInteraction: true, vibrate: [500, 200, 500] };
                    if (navigator.serviceWorker) navigator.serviceWorker.ready.then((r) => r.showNotification('⏰ ' + a.title, opts)).catch(() => {});
                },
                tick() {
                    const el = document.getElementById('vp-alarm-data');
                    if (!el) return;
                    let list = [];
                    try { list = JSON.parse(el.dataset.alarms || '[]'); } catch (e) {}
                    const now = Date.now(), st = load();
                    for (const a of list) {
                        const s = new Date(a.start).getTime(), e = new Date(a.end).getTime();
                        const rec = st[a.id] || {};
                        if (s <= now && now - s < 90000 && !rec.started) {
                            rec.started = true; st[a.id] = rec; save(st);
                            this.toast = 'დაიწყო: ' + a.title; setTimeout(() => this.toast = '', 6000);
                            this.audio(); this.beep();
                        }
                        const due = e <= now && !rec.done && (!rec.snooze || rec.snooze <= now);
                        if (due && !this.cur) {
                            this.cur = { id: a.id, title: a.title, description: a.description, time: hm(a.start) + '–' + hm(a.end), recurring: !!a.recurring };
                            this.ring();
                            this.notify(this.cur);
                            break;
                        }
                    }
                },
                answer(done) {
                    if (!this.cur) return;
                    const item = this.cur, st = load();
                    st[item.id] = Object.assign(st[item.id] || {}, { done: true }); save(st);
                    this.quiet(); this.cur = null;
                    if (!item.recurring) {
                        this.$wire.resolveAlarm(item.id, done);
                    }
                },
                snooze() {
                    if (!this.cur) return;
                    const st = load();
                    st[this.cur.id] = Object.assign(st[this.cur.id] || {}, { snooze: Date.now() + 5 * 60000 }); save(st);
                    this.quiet(); this.cur = null;
                },
            };
        }

        function voiceInput() {
            const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
            return {
                supported: !!SR,
                listening: false,
                rec: null,
                async pick(e) {
                    const f = e.target.files[0];
                    if (!f) return;
                    try {
                        const [big, small] = await Promise.all([resizeImage(f, 1600, 0.85), resizeImage(f, 240, 0.72)]);
                        const thumb = await new Promise((r) => { const fr = new FileReader(); fr.onload = () => r(fr.result); fr.readAsDataURL(small); });
                        this.$wire.set('photoThumb', thumb, false);
                        this.$wire.upload('photo', new File([big], 'photo.jpg', { type: 'image/jpeg' }));
                    } catch (err) {
                        this.$wire.upload('photo', f);
                    }
                    e.target.value = '';
                },
                toggle() {
                    if (this.listening) { this.rec && this.rec.stop(); return; }
                    this.rec = new SR();
                    this.rec.lang = 'ka-GE';
                    this.rec.interimResults = false;
                    this.rec.onresult = (e) => {
                        const t = Array.from(e.results).map(r => r[0].transcript).join(' ');
                        const cur = this.$wire.aiMessage || '';
                        this.$wire.set('aiMessage', (cur ? cur + ' ' : '') + t);
                    };
                    this.rec.onend = () => { this.listening = false; };
                    this.rec.onerror = () => { this.listening = false; };
                    this.listening = true;
                    this.rec.start();
                },
            };
        }

        async function syncPushState() {
            const cb = document.querySelector('input[onchange="togglePushAlarm(this)"]');
            if (!cb || !('serviceWorker' in navigator) || !('PushManager' in window)) return;
            try {
                const reg = await navigator.serviceWorker.ready;
                const sub = await reg.pushManager.getSubscription();
                const on = !!sub && Notification.permission === 'granted';
                cb.checked = on;
                await @this.set('pushEnabled', on, false);
                if (on) await @this.call('savePushSubscription', sub.toJSON());
            } catch (e) { console.error(e); }
        }
        document.addEventListener('livewire:initialized', () => setTimeout(syncPushState, 200));

        async function togglePushAlarm(checkbox) {
            try {
                if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
                    vopiNotify('შენს ბრაუზერს არ აქვს Push შეტყობინებების მხარდაჭერა.', 'warning', 'მაღვიძარა');
                    checkbox.checked = false;
                    return;
                }

                if (checkbox.checked) {
                    vopiNotify('მიმდინარეობს მაღვიძარას ჩართვა...', 'loading', 'მაღვიძარა');
                } else {
                    vopiNotify('მიმდინარეობს მაღვიძარას გათიშვა...', 'loading', 'მაღვიძარა');
                }

                const registration = await navigator.serviceWorker.ready.catch(err => {
                    throw new Error('Service Worker მზად არ არის: ' + err.message);
                });

                if (checkbox.checked) {
                    const permission = await Notification.requestPermission();
                    if (permission !== 'granted') {
                        vopiNotify('შეტყობინებების ნებართვა უარყოფილია ბრაუზერის მიერ.', 'warning', 'მაღვიძარა');
                        checkbox.checked = false;
                        return;
                    }

                    const publicVapidKey = "{{ config('services.vapid.public') }}".trim();
                    if (!publicVapidKey) {
                        vopiNotify('VAPID საჯარო გასაღები არ არის კონფიგურირებული სერვერზე!', 'error', 'კონფიგურაციის შეცდომა');
                        checkbox.checked = false;
                        return;
                    }
                    if (!/^[A-Za-z0-9_-]{80,100}$/.test(publicVapidKey)) {
                        vopiNotify('VAPID საჯარო გასაღები არასწორია (უნდა იყოს ~87 ლათინური სიმბოლო). გადაამოწმე VAPID_PUBLIC_KEY სერვერზე.', 'error', 'კონფიგურაციის შეცდომა');
                        checkbox.checked = false;
                        return;
                    }

                    const convertedVapidKey = urlBase64ToUint8Array(publicVapidKey);

                    const subscription = await registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: convertedVapidKey
                    });

                    await @this.call('savePushSubscription', subscription.toJSON());
                    vopiNotify('მაღვიძარა წარმატებით ჩაირთო და სუბსკრიფცია შენახულია ბაზაში!', 'success', 'მაღვიძარა');
                } else {
                    const subscription = await registration.pushManager.getSubscription();
                    let endpoint = null;

                    if (subscription) {
                        endpoint = subscription.endpoint;
                        await subscription.unsubscribe();
                    }

                    await @this.call('deletePushSubscription', endpoint);
                    vopiNotify('მაღვიძარა გათიშულია.', 'info', 'მაღვიძარა');
                }
            } catch (error) {
                vopiNotify((error.name || 'Error') + ': ' + error.message, 'error', 'ბრაუზერის შეცდომა');
                console.error(error);
                checkbox.checked = !checkbox.checked;
            }
        }

        function urlBase64ToUint8Array(base64String) {
            const padding = '='.repeat((4 - base64String.length % 4) % 4);
            const base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
            const rawData = window.atob(base64);
            const outputArray = new Uint8Array(rawData.length);
            for (let i = 0; i < rawData.length; ++i) {
                outputArray[i] = rawData.charCodeAt(i);
            }
            return outputArray;
        }
    </script>
</div>
