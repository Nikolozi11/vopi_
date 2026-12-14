@php
    $ic = fn (string $p, string $c = 'pp-ic') => '<svg class="' . $c . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
    $I = [
        'left' => '<path d="m15 18-6-6 6-6"/>',
        'check' => '<path d="M5 12l5 5L20 7"/>',
        'close' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    ];
@endphp

<div class="pp"
     x-data="{ darkMode: localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark'),
               updateTheme() { this.darkMode = localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark'); } }"
     x-init="setInterval(() => updateTheme(), 150); window.addEventListener('storage', () => updateTheme());"
     @keydown.escape.window="$wire.closeDemoModal()"
     :class="{ 'pp-dark': darkMode }">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Georgian:wght@400;500;600;700&family=Noto+Serif+Georgian:wght@600;700&display=swap" rel="stylesheet">

    <style>
        .pp {
            --bg: #F4F6FB; --surface: #FFFFFF; --surface2: #ECEFF8; --ink: #14172B; --muted: #5E6784; --line: #E0E4F0;
            --brand: #5B4DF0; --brand-soft: #E9E7FE;
            --shadow: 0 1px 2px rgba(20,23,43,.05), 0 10px 28px -14px rgba(20,23,43,.16);
            font-family: 'Noto Sans Georgian', system-ui, sans-serif;
            background: var(--bg); color: var(--ink);
            min-height: 100vh; padding-bottom: 4rem;
        }
        .pp.pp-dark {
            --bg: #0A0D1D; --surface: #121731; --surface2: #1A2145; --ink: #E8ECFA; --muted: #98A3C8; --line: #262E54;
            --brand: #8077FF; --brand-soft: #262A5E;
            --shadow: 0 10px 30px -16px rgba(0,0,0,.7);
        }
        .pp * { box-sizing: border-box; }
        .pp svg { flex-shrink: 0; }
        .pp button, .pp a[href], .pp [wire\:click] { cursor: pointer; }
        .pp button:disabled { cursor: not-allowed; opacity: .55; }
        .pp-ic { width: 1.1rem; height: 1.1rem; }

        .pp-wrap { max-width: 72rem; margin: 0 auto; padding: 1.25rem 1rem 0; }
        @media (min-width: 1024px) { .pp-wrap { padding: 2rem 2rem 0; } }

        .pp-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1rem; margin-bottom: 1.5rem; }
        .pp-kicker { font-size: .85rem; font-weight: 600; color: var(--brand); }
        .pp-title { font-family: 'Noto Serif Georgian', Georgia, serif; font-weight: 700; font-size: clamp(1.5rem, 4.5vw, 2.2rem); line-height: 1.15; margin-top: .15rem; }
        .pp-back {
            height: 2.5rem; padding: 0 1rem; border-radius: 12px;
            background: var(--surface); border: 1px solid var(--line); color: var(--ink);
            display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
            font-size: .85rem; font-weight: 600; text-decoration: none;
        }
        .pp-back:hover { border-color: var(--brand); }

        .pp-grid { display: grid; grid-template-columns: 1fr; gap: 1.25rem; align-items: center; }
        @media (min-width: 768px) { .pp-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }

        /* პაკეტების ბარათები ყოველთვის თეთრი და მკაფიო კონტრასტით */
        .pp-card {
            background: #FFFFFF; color: #14172B;
            border-radius: 24px; overflow: hidden;
            display: flex; flex-direction: column; justify-content: space-between;
            box-shadow: 0 10px 28px -14px rgba(20,23,43,.22);
        }
        .pp-card.regular { border: 2px solid #2563EB; }
        .pp-card.featured { border: 3px solid #2563EB; }
        @media (min-width: 768px) { .pp-card.featured { transform: translateY(-8px); } }

        .pp-head-feat {
            background: #2563EB; color: #FFFFFF;
            padding: 1.1rem 1.25rem; display: flex; align-items: center; justify-content: center; gap: .6rem;
        }
        .pp-head-reg {
            padding: 1.5rem 1.25rem .65rem; display: flex; align-items: center; justify-content: center; gap: .6rem;
            color: #14172B;
        }
        .pp-name { font-size: 1.5rem; font-weight: 700; }
        .pp-price-box {
            padding: .85rem 1.25rem 1.15rem; text-align: center;
            border-bottom: 1px solid #E2E8F0; color: #14172B;
        }
        .pp-price { font-size: 2.4rem; font-weight: 800; line-height: 1.05; }
        .pp-period { font-size: 1.2rem; font-weight: 700; }

        .pp-list { list-style: none; margin: 0; padding: 1.35rem 1.4rem; display: grid; gap: .85rem; }
        .pp-item { display: flex; align-items: flex-start; gap: .65rem; font-size: .9rem; font-weight: 500; line-height: 1.4; color: #1E293B; }
        .pp-chk {
            width: 1.2rem; height: 1.2rem; border-radius: 999px;
            background: #2563EB; color: #FFFFFF;
            display: inline-flex; align-items: center; justify-content: center; margin-top: .1rem;
        }

        .pp-foot { padding: 0 1.4rem 1.4rem; }
        .pp-cta {
            width: 100%; height: 2.8rem; border-radius: 12px;
            border: none; color: #FFFFFF; font-size: .9rem; font-weight: 700;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .pp-cta.feat { background: #2563EB; }
        .pp-cta.feat:hover { background: #1D4ED8; }
        .pp-cta.reg { background: #14172B; }
        .pp-cta.reg:hover { background: #2563EB; }

        .pp-modal-bg {
            position: fixed; inset: 0; z-index: 9999;
            background: rgba(8,10,24,.65); display: flex; align-items: center; justify-content: center; padding: 1rem;
        }
        .pp-modal {
            width: 100%; max-width: 27rem; background: var(--surface); color: var(--ink);
            border: 1px solid var(--line); border-radius: 22px; padding: 1.35rem; box-shadow: var(--shadow);
        }
        .pp-badge {
            display: inline-flex; align-items: center; padding: .25rem .7rem; border-radius: 999px;
            background: var(--brand-soft); color: var(--brand); font-size: .78rem; font-weight: 700;
        }
    </style>

    <div class="pp-wrap">
        <header class="pp-top">
            <div>
                <p class="pp-kicker">Vopi ტარიფები</p>
                <h1 class="pp-title">აირჩიე შენზე მორგებული პაკეტი</h1>
            </div>

            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}" class="pp-back">
                {!! $ic($I['left']) !!}
                <span>უკან დაბრუნება</span>
            </a>
        </header>

        <div class="pp-grid">
            @foreach($plans as $plan)
                @php $isFeatured = $plan['featured']; @endphp
                <div class="pp-card {{ $isFeatured ? 'featured' : 'regular' }}">
                    <div>
                        @if($isFeatured)
                            <div class="pp-head-feat">
                                {!! $ic($I['check'], 'pp-ic') !!}
                                <span class="pp-name">{{ $plan['name'] }}</span>
                            </div>
                        @else
                            <div class="pp-head-reg">
                                <span style="color:#2563EB;display:inline-flex">{!! $ic($I['check'], 'pp-ic') !!}</span>
                                <span class="pp-name">{{ $plan['name'] }}</span>
                            </div>
                        @endif

                        <div class="pp-price-box">
                            <span class="pp-price">{{ $plan['price'] }}</span>
                            <span class="pp-period">₾/თვე</span>
                        </div>

                        <ul class="pp-list">
                            @foreach($plan['features'] as $feature)
                                <li class="pp-item">
                                    <span class="pp-chk">{!! $ic($I['check'], 'pp-ic') !!}</span>
                                    <span>{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="pp-foot">
                        <button type="button"
                                wire:click="selectPlan('{{ $plan['key'] }}')"
                                wire:loading.attr="disabled"
                                wire:target="selectPlan('{{ $plan['key'] }}')"
                                class="pp-cta {{ $isFeatured ? 'feat' : 'reg' }}">
                            <span wire:loading.remove wire:target="selectPlan('{{ $plan['key'] }}')">პაკეტის არჩევა</span>
                            <span wire:loading wire:target="selectPlan('{{ $plan['key'] }}')">იტვირთება...</span>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    @if($selectedPlanName)
        <div class="pp-modal-bg" wire:click.self="closeDemoModal">
            <div class="pp-modal" role="dialog" aria-modal="true">
                <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem">
                    <span class="pp-badge">Demo ვერსია · {{ $selectedPlanName }} ({{ $selectedPlanPrice }} ₾/თვე)</span>
                    <button type="button" wire:click="closeDemoModal" style="background:none;border:none;color:var(--muted)" aria-label="დახურვა">
                        {!! $ic($I['close']) !!}
                    </button>
                </div>

                <h2 style="font-weight:700;font-size:1.05rem;margin-top:.85rem">ფასიანი პაკეტები ჯერ არ არის გააქტიურებული</h2>
                <p style="font-size:.88rem;line-height:1.55;color:var(--muted);margin-top:.4rem">
                    ამ ეტაპზე <b>Vopi</b> მუშაობს სატესტო (Demo) რეჟიმში და ონლაინ გადახდის ფუნქცია ჯერ ჩართული არ არის. თანხა არ ჩამოგეჭრება.
                </p>

                <div style="margin-top:1.15rem;display:flex;justify-content:flex-end">
                    <button type="button" wire:click="closeDemoModal" class="pp-cta feat" style="width:auto;padding:0 1.25rem;height:2.4rem">
                        გასაგებია
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
