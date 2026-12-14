@php
    $ic = fn (string $p, string $c = 'ap-ic') => '<svg class="' . $c . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
    $I = [
        'left' => '<path d="m15 18-6-6 6-6"/>',
        'check' => '<path d="M5 12l5 5L20 7"/>',
        'spark' => '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3z"/><path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15z"/>',
        'spinner' => '<path d="M21 12a9 9 0 1 1-6.219-8.56"/>',
        'arrow' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'crown' => '<path d="m2 4 3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"/>',
    ];
    $totals = $stats['totals'] ?? ['all' => 0, 'completed' => 0, 'overdue' => 0, 'rate' => 0, 'active_days_7' => 0];
    $weekDays = $stats['week_days'] ?? [];
    $subjects = $stats['subjects'] ?? [];
    $tipsList = $report['tips'] ?? [];
@endphp

<div class="ap"
     x-data="{
         darkMode: localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark'),
         generating: false,
         progress: 0,
         _timer: null,
         updateTheme() {
             this.darkMode = localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark');
         },
         startGen() {
             clearInterval(this._timer);
             this.generating = true;
             this.progress = 8;
             this._timer = setInterval(() => {
                 if (!this.generating) {
                     clearInterval(this._timer);
                     return;
                 }
                 if (this.progress < 92) {
                     const step = this.progress < 50 ? 9 : (this.progress < 78 ? 5 : 2);
                     this.progress = Math.min(92, this.progress + step);
                 }
             }, 220);
         },
         finishGen() {
             clearInterval(this._timer);
             if (this.generating) {
                 this.progress = 100;
                 setTimeout(() => {
                     this.generating = false;
                     this.progress = 0;
                 }, 350);
             }
         }
     }"
     x-init="
         setInterval(() => updateTheme(), 150);
         window.addEventListener('storage', () => updateTheme());
         Livewire.hook('request', ({ succeed, fail }) => {
             succeed(() => finishGen());
             fail(() => finishGen());
         });
     "
     :class="{ 'ap-dark': darkMode }">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Georgian:wght@400;500;600;700;800&family=Noto+Serif+Georgian:wght@600;700&display=swap" rel="stylesheet">

    <style>
        .ap {
            --bg: #F4F6FB; --surface: #FFFFFF; --surface2: #ECEFF8; --ink: #14172B; --muted: #5E6784; --line: #E0E4F0;
            --brand: #5B4DF0; --brand2: #7C3AED; --brand-soft: #E9E7FE;
            --ok: #16A34A; --ok-soft: rgba(22,163,74,.14);
            --mid: #D97706; --mid-soft: rgba(217,119,6,.15);
            --danger: #DC2626; --danger-soft: rgba(220,38,38,.14);
            --shadow: 0 1px 2px rgba(20,23,43,.05), 0 12px 30px -16px rgba(20,23,43,.18);
            font-family: 'Noto Sans Georgian', system-ui, sans-serif;
            background: var(--bg); color: var(--ink);
            min-height: 100vh; padding-bottom: 4.5rem;
        }
        .ap.ap-dark {
            --bg: #0A0D1D; --surface: #121731; --surface2: #1A2145; --ink: #E8ECFA; --muted: #98A3C8; --line: #262E54;
            --brand: #8077FF; --brand2: #9F67FF; --brand-soft: #262A5E;
            --ok: #22C55E; --ok-soft: rgba(34,197,94,.16);
            --mid: #F59E0B; --mid-soft: rgba(245,158,11,.16);
            --danger: #F87171; --danger-soft: rgba(248,113,113,.16);
            --shadow: 0 12px 32px -16px rgba(0,0,0,.75);
        }
        .ap * { box-sizing: border-box; }
        .ap svg { flex-shrink: 0; }
        .ap button, .ap a[href], .ap [wire\:click] { cursor: pointer; }
        .ap button:disabled { cursor: not-allowed; opacity: .55; }
        .ap-ic { width: 1.05rem; height: 1.05rem; flex-shrink: 0; }
        .ap-h2-ic {
            width: 1.2rem;
            height: 1.2rem;
            min-width: 1.2rem;
            min-height: 1.2rem;
            flex-shrink: 0;
            color: var(--brand);
        }

        @keyframes apSpin {
            to { transform: rotate(360deg); }
        }
        .ap-spin {
            animation: apSpin .75s linear infinite;
        }

        .ap-wrap { max-width: 78rem; margin: 0 auto; padding: 1.25rem .9rem 0; }
        @media (min-width: 640px) { .ap-wrap { padding: 1.65rem 1.35rem 0; } }
        @media (min-width: 1024px) { .ap-wrap { padding: 2.1rem 2rem 0; } }

        .ap-top {
            display: flex; flex-direction: column; gap: .95rem; margin-bottom: 1.4rem;
        }
        @media (min-width: 900px) {
            .ap-top { flex-direction: row; align-items: center; justify-content: space-between; }
        }
        .ap-hello { font-size: .82rem; font-weight: 700; color: var(--brand); }
        .ap-title { font-family: 'Noto Serif Georgian', Georgia, serif; font-weight: 700; font-size: clamp(1.45rem, 4vw, 2.1rem); line-height: 1.2; margin-top: .2rem; }

        .ap-actions { display: inline-flex; flex-wrap: wrap; align-items: center; gap: .6rem; }
        @media (max-width: 639px) { .ap-actions { display: grid; grid-template-columns: 1fr; width: 100%; } }

        .ap-btn {
            height: 2.75rem; padding: 0 1.1rem; border-radius: 14px;
            display: inline-flex; align-items: center; justify-content: center; gap: .48rem;
            font-size: .85rem; font-weight: 700; text-decoration: none; white-space: nowrap;
            transition: transform .15s ease, box-shadow .18s ease, background-color .15s ease, border-color .15s ease, filter .15s ease;
        }
        .ap-btn:hover:not(:disabled) { transform: translateY(-1.5px); }
        .ap-btn:active:not(:disabled) { transform: scale(.98); }

        .ap-btn.back { background: var(--surface); border: 1px solid var(--line); color: var(--ink); }
        .ap-btn.back:hover { border-color: var(--brand); color: var(--brand); }

        .ap-btn.cta {
            background: linear-gradient(135deg, var(--brand) 0%, var(--brand2) 100%);
            border: 1px solid transparent; color: #FFFFFF;
            box-shadow: 0 8px 20px -8px rgba(91, 77, 240, .55);
        }
        .ap-btn.cta:disabled { background: var(--surface); border: 1px solid var(--line); color: var(--muted); box-shadow: none; }

        .ap-btn.upgrade {
            background: linear-gradient(135deg, #4F46E5 0%, #7C3AED 100%);
            border: 1px solid rgba(165, 180, 252, 0.45);
            color: #FFFFFF;
            font-weight: 800;
            box-shadow: 0 8px 22px -6px rgba(91, 77, 240, 0.65), inset 0 1px 0 rgba(255, 255, 255, 0.25);
        }
        .ap-btn.upgrade:hover {
            filter: brightness(1.08);
            box-shadow: 0 12px 26px -6px rgba(124, 58, 237, 0.8), 0 0 0 2px rgba(128, 119, 255, 0.28);
        }
        .ap.ap-dark .ap-btn.upgrade {
            background: linear-gradient(135deg, #6366F1 0%, #8B5CF6 100%);
            border: 1px solid rgba(196, 181, 253, 0.35);
            color: #FFFFFF;
            box-shadow: 0 10px 26px -6px rgba(128, 119, 255, 0.55), inset 0 1px 0 rgba(255, 255, 255, 0.22);
        }

        .ap-card {
            background: var(--surface); border: 1px solid var(--line);
            border-radius: 22px; box-shadow: var(--shadow); padding: 1.25rem;
        }
        @media (min-width: 640px) { .ap-card { padding: 1.5rem; } }

        .ap-section { margin-top: 1.35rem; }
        .ap-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; margin-bottom: .95rem; }
        .ap-h2 { font-weight: 800; font-size: 1.1rem; display: inline-flex; align-items: center; gap: .55rem; }
        .ap-tag {
            font-size: .74rem; font-weight: 700; padding: .25rem .72rem;
            border-radius: 999px; background: var(--brand-soft); color: var(--brand);
        }
        .ap-small { font-size: .86rem; line-height: 1.62; color: var(--muted); }

        .ap-grid-2 { display: grid; grid-template-columns: 1fr; gap: 1.1rem; }
        @media (min-width: 920px) { .ap-grid-2 { grid-template-columns: 1fr 1.15fr; gap: 1.25rem; } }

        .ap-big-stat {
            display: flex; align-items: baseline; gap: .65rem; flex-wrap: wrap; margin-top: .25rem;
        }
        .ap-big-num { font-size: clamp(2rem, 4.5vw, 2.5rem); font-weight: 800; line-height: 1.05; color: var(--ink); }
        .ap-big-sub { font-size: .86rem; font-weight: 600; color: var(--muted); }

        .ap-streak-row {
            margin-top: 1.15rem;
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: .45rem;
        }
        .ap-day-pill {
            background: var(--surface2);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: .7rem .3rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: .42rem;
            text-align: center;
        }
        .ap-day-pill.today {
            border-color: var(--brand);
            box-shadow: 0 0 0 2px var(--brand-soft);
        }
        .ap-day-name { font-size: .76rem; font-weight: 800; color: var(--ink); }
        .ap-day-dot {
            width: 2.05rem; height: 2.05rem; border-radius: 999px;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: .72rem; font-weight: 800;
        }
        .ap-day-dot.full { background: var(--ok); color: #FFFFFF; }
        .ap-day-dot.partial { background: var(--brand); color: #FFFFFF; }
        .ap-day-dot.missed { background: var(--danger-soft); color: var(--danger); }
        .ap-day-dot.empty { background: var(--surface); border: 1px dashed var(--line); color: var(--muted); }
        .ap-day-count { font-size: .68rem; font-weight: 700; color: var(--muted); }

        .ap-legend {
            margin-top: .95rem;
            display: flex; flex-wrap: wrap; gap: .85rem;
            font-size: .76rem; font-weight: 600; color: var(--muted);
        }
        .ap-legend span { display: inline-flex; align-items: center; gap: .35rem; }
        .ap-leg-dot { width: .6rem; height: .6rem; border-radius: 999px; display: inline-block; }

        .ap-subj-list { display: grid; gap: .7rem; margin-top: .4rem; }
        .ap-subj-row {
            background: var(--surface2); border: 1px solid var(--line);
            border-radius: 15px; padding: .8rem .95rem;
        }
        .ap-subj-top {
            display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .45rem;
        }
        .ap-subj-name { font-size: .9rem; font-weight: 700; color: var(--ink); overflow-wrap: anywhere; }
        .ap-subj-badge {
            font-size: .74rem; font-weight: 800; padding: .18rem .58rem; border-radius: 999px; flex-shrink: 0;
        }
        .ap-subj-badge.good { background: var(--ok-soft); color: var(--ok); }
        .ap-subj-badge.mid { background: var(--mid-soft); color: var(--mid); }
        .ap-subj-badge.low { background: var(--danger-soft); color: var(--danger); }
        .ap-bar { height: 7px; border-radius: 999px; background: var(--surface); overflow: hidden; }
        .ap-bar-fill { height: 100%; border-radius: 999px; transition: width .4s ease; }
        .ap-bar-fill.good { background: var(--ok); }
        .ap-bar-fill.mid { background: var(--mid); }
        .ap-bar-fill.low { background: var(--danger); }

        .ap-ai-card {
            position: relative;
            overflow: hidden;
            border: 1px solid var(--line);
            background: linear-gradient(160deg, var(--surface) 0%, var(--surface2) 100%);
        }
        .ap-gen-box {
            display: flex; flex-direction: column; gap: .55rem;
            padding: 1rem 1.2rem; border-radius: 16px;
            background: var(--brand-soft); border: 1px solid rgba(91, 77, 240, 0.25);
            color: var(--brand); margin-bottom: .95rem;
        }
        .ap-gen-top {
            display: flex; align-items: center; justify-content: space-between; gap: .75rem;
            font-weight: 800; font-size: .88rem;
        }
        .ap-gen-left {
            display: inline-flex; align-items: center; gap: .55rem;
        }
        .ap-gen-track {
            width: 100%; height: 8px; border-radius: 999px;
            background: rgba(91, 77, 240, 0.16); overflow: hidden;
        }
        .ap-gen-fill {
            height: 100%; border-radius: 999px;
            background: linear-gradient(90deg, var(--brand) 0%, var(--brand2) 100%);
            transition: width .22s ease;
        }

        .ap-ai-banner {
            background: linear-gradient(135deg, rgba(91, 77, 240, 0.13) 0%, rgba(124, 58, 237, 0.08) 100%);
            border: 1px solid rgba(91, 77, 240, 0.28);
            border-radius: 18px;
            padding: 1.2rem 1.35rem;
        }
        .ap-ai-headline {
            font-family: 'Noto Serif Georgian', Georgia, serif;
            font-size: 1.15rem;
            font-weight: 700;
            color: var(--brand);
            margin-bottom: .45rem;
        }
        .ap-ai-summary {
            font-size: .95rem;
            font-weight: 500;
            line-height: 1.68;
            color: var(--ink);
        }

        .ap-tips-grid {
            margin-top: 1.15rem;
            display: grid; grid-template-columns: 1fr; gap: .95rem;
        }
        @media (min-width: 768px) {
            .ap-tips-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        .ap-tip {
            background: var(--surface);
            border: 1px solid var(--line);
            border-top: 3px solid var(--brand);
            border-radius: 18px;
            padding: 1.15rem;
            display: flex;
            flex-direction: column;
            gap: .55rem;
            box-shadow: 0 6px 18px -12px rgba(20, 23, 43, .22);
        }
        .ap-tip:nth-child(2) { border-top-color: #10B981; }
        .ap-tip:nth-child(3) { border-top-color: #8B5CF6; }

        .ap-tip-top {
            display: flex; align-items: center; justify-content: flex-start; gap: .5rem;
        }
        .ap-tip-badge {
            font-size: .71rem; font-weight: 800; letter-spacing: .03em;
            padding: .2rem .6rem; border-radius: 999px;
            background: var(--surface2); color: var(--muted);
        }
        .ap-tip-title {
            font-size: .95rem; font-weight: 800; color: var(--ink); line-height: 1.35;
        }
        .ap-tip-text {
            font-size: .85rem; line-height: 1.62; color: var(--muted);
        }
    </style>

    <div class="ap-wrap">
        <header class="ap-top">
            <div style="min-width:0">
                <p class="ap-hello">Vopi · ყველა მომხმარებლის საერთო სურათი</p>
                <h1 class="ap-title">სისტემური ანალიზი და AI რჩევები</h1>
            </div>

            <div class="ap-actions">
                <a href="/dashboard" class="ap-btn back">
                    {!! $ic($I['left']) !!}
                    <span>კალენდარში დაბრუნება</span>
                </a>

                <button type="button"
                        @click="if (!$el.disabled) startGen()"
                        wire:click="refreshReport"
                        :disabled="generating || @js($refreshedToday)"
                        class="ap-btn cta">
                    @if($refreshedToday)
                        {!! $ic($I['check']) !!}
                        <span>დღეს განახლდა (1/1)</span>
                    @else
                        <template x-if="!generating">
                            <span style="display:inline-flex;align-items:center;gap:.45rem">
                                {!! $ic($I['spark']) !!}
                                <span>AI შეფასების განახლება</span>
                            </span>
                        </template>
                        <template x-if="generating">
                            <span style="display:inline-flex;align-items:center;gap:.45rem">
                                {!! $ic($I['spinner'], 'ap-ic ap-spin') !!}
                                <span x-text="`მუშავდება... ${progress}%`"></span>
                            </span>
                        </template>
                    @endif
                </button>

                <a href="{{ route('pricing') }}" class="ap-btn upgrade">
                    {!! $ic($I['crown']) !!}
                    <span>გადადი ახალ პაკეტზე</span>
                    {!! $ic($I['arrow']) !!}
                </a>
            </div>
        </header>

        @if($limitMessage !== '')
            <p class="ap-small" style="margin-bottom:.9rem">{{ $limitMessage }}</p>
        @endif

        <div class="ap-grid-2">
            <section class="ap-card">
                <div class="ap-head" style="margin-bottom:.35rem">
                    <h2 class="ap-h2">ბოლო 7 დღის საერთო რიტმი</h2>
                    <span class="ap-tag">{{ $totals['active_days_7'] ?? 0 }} / 7 აქტიური დღე</span>
                </div>
                <div class="ap-big-stat">
                    <span class="ap-big-num">{{ $totals['rate'] ?? 0 }}%</span>
                    <span class="ap-big-sub">სულ შესრულებულია {{ $totals['completed'] ?? 0 }} / {{ $totals['all'] ?? 0 }} დავალება</span>
                </div>

                <div class="ap-streak-row">
                    @foreach($weekDays as $wd)
                        @php $st = $wd['status'] ?? 'empty'; @endphp
                        <div class="ap-day-pill {{ !empty($wd['is_today']) ? 'today' : '' }}">
                            <span class="ap-day-name">{{ $wd['day'] ?? '' }}</span>
                            <span class="ap-day-dot {{ $st }}">
                                @if($st === 'full')
                                    {!! $ic($I['check']) !!}
                                @elseif($st === 'partial')
                                    {{ $wd['rate'] }}%
                                @elseif($st === 'missed')
                                    !
                                @else
                                    —
                                @endif
                            </span>
                            <span class="ap-day-count">{{ $wd['done'] ?? 0 }}/{{ $wd['total'] ?? 0 }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="ap-legend">
                    <span><i class="ap-leg-dot" style="background:var(--ok)"></i> სრულად შესრულებული</span>
                    <span><i class="ap-leg-dot" style="background:var(--brand)"></i> ნაწილობრივ</span>
                    <span><i class="ap-leg-dot" style="background:var(--danger)"></i> გამოტოვებული</span>
                </div>
            </section>

            <section class="ap-card">
                <div class="ap-head" style="margin-bottom:.5rem">
                    <h2 class="ap-h2">საგნების საერთო სტატუსი</h2>
                    <span class="ap-tag">ყველა მომხმარებლის ბაზა</span>
                </div>

                @if(!empty($subjects))
                    <div class="ap-subj-list">
                        @foreach($subjects as $sub)
                            @php
                                $lvl = $sub['level'] ?? 'mid';
                                $statusLabel = $lvl === 'good' ? 'კარგად მიდის' : ($lvl === 'mid' ? 'ყურადღება სჭირდება' : 'გროვდება');
                            @endphp
                            <div class="ap-subj-row">
                                <div class="ap-subj-top">
                                    <span class="ap-subj-name">{{ $sub['title'] }}</span>
                                    <span class="ap-subj-badge {{ $lvl }}">{{ $statusLabel }} · {{ $sub['done'] }}/{{ $sub['total'] }}</span>
                                </div>
                                <div class="ap-bar">
                                    <div class="ap-bar-fill {{ $lvl }}" style="width: {{ max(4, min(100, $sub['rate'] ?? 0)) }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="ap-small" style="margin-top:.8rem">როცა სისტემაში საგნები და დავალებები დაემატება, აქ გამოჩნდება საერთო სტატუსი.</p>
                @endif
            </section>
        </div>

        <section class="ap-card ap-ai-card ap-section">
            <div class="ap-head">
                <h2 class="ap-h2">
                    {!! $ic($I['spark'], 'ap-h2-ic') !!}
                    <span>AI შეფასება და რჩევები მონაცემების ბაზის მიხედვით</span>
                </h2>
                <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                    @if(!empty($reportDate))
                        <span class="ap-small">{{ $reportDate }}</span>
                    @endif
                    <span class="ap-tag">{{ (($report['source'] ?? 'local') === 'ai') ? 'AI ანალიზი' : 'პერსონალური რჩევები' }}</span>
                </div>
            </div>

            <div x-show="generating" x-cloak class="ap-gen-box">
                <div class="ap-gen-top">
                    <span class="ap-gen-left">
                        {!! $ic($I['spinner'], 'ap-ic ap-spin') !!}
                        <span>AI აანალიზებს მონაცემებს და ადგენს რჩევებს...</span>
                    </span>
                    <span x-text="`${progress}%`"></span>
                </div>
                <div class="ap-gen-track">
                    <div class="ap-gen-fill" :style="`width: ${progress}%`"></div>
                </div>
            </div>

            <div class="ap-ai-banner">
                <div class="ap-ai-headline">{{ $report['headline'] ?? '' }}</div>
                <p class="ap-ai-summary">{{ $report['summary'] ?? '' }}</p>
            </div>

            <div class="ap-tips-grid">
                @foreach($tipsList as $tip)
                    <div class="ap-tip">
                        <div class="ap-tip-top">
                            <span class="ap-tip-badge">{{ is_array($tip) ? ($tip['badge'] ?? 'რჩევა') : 'რჩევა' }}</span>
                        </div>
                        <div class="ap-tip-title">{{ is_array($tip) ? ($tip['title'] ?? 'რჩევა') : 'რჩევა' }}</div>
                        <p class="ap-tip-text">{{ is_array($tip) ? ($tip['text'] ?? '') : $tip }}</p>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
</div>
