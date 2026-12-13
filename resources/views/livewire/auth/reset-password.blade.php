<div class="min-h-screen flex flex-col justify-center py-8 px-4 sm:px-6 lg:px-8 transition-colors"
     x-data="{ darkMode: localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark') }"
     x-init="setInterval(() => darkMode = localStorage.getItem('darkMode') === 'true' || document.documentElement.classList.contains('dark'), 150)"
     :class="darkMode ? 'bg-slate-950 text-slate-100' : 'bg-slate-50 text-slate-900'">
    @include('livewire.partials.ui-fixes')

    <style>
        @keyframes vp-rise { from { opacity: 0; transform: translateY(14px) scale(.98); } to { opacity: 1; transform: none; } }
        @keyframes vp-draw { to { stroke-dashoffset: 0; } }
        @keyframes vp-ring { 0% { transform: scale(.6); opacity: .9; } 100% { transform: scale(1.9); opacity: 0; } }
        @keyframes vp-pop { 0% { transform: scale(.4); opacity: 0; } 60% { transform: scale(1.12); opacity: 1; } 100% { transform: scale(1); } }
        @keyframes vp-slide { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
        @keyframes vp-spin { to { transform: rotate(360deg); } }
        @keyframes vp-burst { 0% { transform: translate(0, 0) scale(.4); opacity: 1; } 100% { transform: translate(var(--x), var(--y)) scale(1); opacity: 0; } }
        .vp-card { animation: vp-rise .5s cubic-bezier(.2, .8, .2, 1) both; }
        .vp-err { animation: vp-slide .25s ease-out both; }
        .vp-badge { position: relative; width: 4.5rem; height: 4.5rem; margin: 0 auto; display: flex; align-items: center; justify-content: center; border-radius: 50%; animation: vp-pop .55s cubic-bezier(.2, .9, .3, 1.2) both; }
        .vp-badge::before { content: ''; position: absolute; inset: 0; border-radius: 50%; background: currentColor; opacity: .25; animation: vp-ring 1.4s ease-out .3s both; }
        .vp-tick { stroke-dasharray: 26; stroke-dashoffset: 26; animation: vp-draw .45s ease-out .5s forwards; }
        .vp-dot { position: absolute; left: 50%; top: 50%; width: 8px; height: 8px; margin: -4px; border-radius: 50%; animation: vp-burst .9s ease-out .45s both; }
        .vp-spinner { width: 1.1rem; height: 1.1rem; border-radius: 50%; border: 2px solid rgba(255,255,255,.4); border-top-color: #fff; animation: vp-spin .7s linear infinite; display: inline-block; }
        .vp-btn { transition: transform .12s, filter .15s; }
        .vp-btn:hover { filter: brightness(1.08); }
        .vp-btn:active { transform: scale(.98); }
        /* პაროლის სიძლიერის ზოლები */
        .vp-seg { height: 6px; border-radius: 6px; transition: background-color .3s, transform .3s; transform-origin: left; }
        /* მოთხოვნების ნიშნები */
        .vp-rule { display: flex; align-items: center; gap: .5rem; font-size: .8rem; transition: color .25s; }
        .vp-rule i { width: 1.1rem; height: 1.1rem; border-radius: 50%; border: 2px solid currentColor; display: inline-flex; align-items: center; justify-content: center; transition: background-color .25s, border-color .25s, transform .25s; flex-shrink: 0; }
        .vp-rule i svg { width: .7rem; height: .7rem; opacity: 0; transform: scale(.3); transition: opacity .2s, transform .25s cubic-bezier(.2, .9, .3, 1.4); }
        .vp-rule.ok i { background: #10b981; border-color: #10b981; color: #fff; transform: scale(1.1); }
        .vp-rule.ok i svg { opacity: 1; transform: scale(1); }
        .vp-rule.ok { color: #10b981; }
        .vp-eye { cursor: pointer; }
        @media (prefers-reduced-motion: reduce) { .vp-card, .vp-err, .vp-badge, .vp-badge::before, .vp-tick, .vp-dot, .vp-spinner { animation-duration: .01ms !important; animation-iteration-count: 1 !important; } .vp-tick { stroke-dashoffset: 0; } }
    </style>

    <div class="sm:mx-auto sm:w-full sm:max-w-md vp-card">
        <div class="text-center mb-6">
            <img src="/images/logo.png" alt="Vopi Logo" class="inline-flex w-14 h-14">
            <h2 class="text-2xl font-extrabold tracking-tight">{{ $done ? 'მზადაა!' : 'ახალი პაროლი' }}</h2>
            @unless($done)
                <p class="mt-2 text-sm" :class="darkMode ? 'text-slate-400' : 'text-slate-500'">მოიფიქრე პაროლი, რომელსაც დაიმახსოვრებ</p>
            @endunless
        </div>

        <div class="py-7 px-5 sm:py-9 sm:px-8 rounded-3xl border"
             :class="darkMode ? 'bg-slate-900/90 border-slate-800/80 shadow-2xl shadow-black/50' : 'bg-white border-slate-100 shadow-xl'">

            @if($done)
                <div class="text-center">
                    <div class="relative" style="width:4.5rem;margin:0 auto">
                        @foreach([['-70px','-60px','#6366f1'],['70px','-62px','#10b981'],['-84px','6px','#f59e0b'],['84px','8px','#ec4899'],['-40px','-92px','#10b981'],['44px','-90px','#6366f1'],['-52px','66px','#ec4899'],['54px','64px','#f59e0b']] as [$x,$y,$c])
                            <span class="vp-dot" style="--x:{{ $x }};--y:{{ $y }};background:{{ $c }}"></span>
                        @endforeach
                        <div class="vp-badge text-emerald-500 bg-emerald-500/15">
                            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path class="vp-tick" d="M5 12.5l4.5 4.5L19 7.5"/>
                            </svg>
                        </div>
                    </div>
                    <h3 class="mt-6 text-lg font-bold">პაროლი შეიცვალა</h3>
                    <p class="mt-2 text-sm" :class="darkMode ? 'text-slate-400' : 'text-slate-500'">ახლა შეგიძლია შეხვიდე ახალი პაროლით.</p>
                    <a href="/" class="vp-btn mt-6 block w-full bg-indigo-600 text-white font-semibold py-3.5 rounded-xl shadow-lg shadow-indigo-600/30">შესვლა</a>
                </div>
            @else
                <form wire:submit="save" class="space-y-5"
                      x-data="{
                          pw: '', pw2: '', show: false,
                          get len() { return this.pw.length >= 8 },
                          get mix() { return /[A-Za-z]/.test(this.pw) && /\d/.test(this.pw) },
                          get same() { return this.pw.length > 0 && this.pw === this.pw2 },
                          get score() { let s = 0; if (this.len) s++; if (this.mix) s++; if (this.pw.length >= 12) s++; if (/[^A-Za-z0-9]/.test(this.pw) || (/[A-Z]/.test(this.pw) && /[a-z]/.test(this.pw))) s++; return this.pw ? Math.max(1, s) : 0 },
                          get label() { return ['', 'სუსტი', 'საშუალო', 'კარგი', 'ძლიერი'][this.score] },
                          get color() { return ['', '#f43f5e', '#f59e0b', '#84cc16', '#10b981'][this.score] }
                      }">
                    <div>
                        <label for="rp-email" class="block text-xs font-semibold mb-2" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">ელფოსტა</label>
                        <input id="rp-email" type="email" wire:model="email" autocomplete="email"
                               class="w-full px-4 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-all"
                               :class="darkMode ? 'bg-slate-950/60 border-slate-800 text-white' : 'bg-slate-50 border-slate-200 text-slate-900'">
                        @error('email') <span class="vp-err text-xs text-rose-500 block mt-1.5">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label for="rp-pass" class="block text-xs font-semibold mb-2" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">ახალი პაროლი</label>
                        <div class="relative">
                            <input id="rp-pass" :type="show ? 'text' : 'password'" wire:model="password" x-model="pw" autocomplete="new-password"
                                   class="w-full pl-4 pr-12 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-all"
                                   :class="darkMode ? 'bg-slate-950/60 border-slate-800 text-white' : 'bg-slate-50 border-slate-200 text-slate-900'">
                            <button type="button" @click="show = !show" class="vp-eye absolute inset-y-0 right-0 px-4 flex items-center" :class="darkMode ? 'text-slate-400 hover:text-slate-200' : 'text-slate-400 hover:text-slate-700'" :aria-label="show ? 'პაროლის დამალვა' : 'პაროლის ჩვენება'">
                                <svg x-show="!show" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg x-show="show" x-cloak class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.5 10.5 0 0 1 12 19c-6.5 0-10-7-10-7a18 18 0 0 1 4.06-5.06"/><path d="M9.9 4.24A9.6 9.6 0 0 1 12 4c6.5 0 10 7 10 7a18 18 0 0 1-2.16 3.19"/><path d="M1 1l22 22"/></svg>
                            </button>
                        </div>
                        @error('password') <span class="vp-err text-xs text-rose-500 block mt-1.5">{{ $message }}</span> @enderror

                        {{-- სიძლიერის ზოლი --}}
                        <div class="mt-3" x-show="pw.length" x-transition>
                            <div class="grid grid-cols-4 gap-1.5">
                                <template x-for="i in 4" :key="i">
                                    <div class="vp-seg" :style="'background:' + (i <= score ? color : (darkMode ? '#1e293b' : '#e2e8f0'))"></div>
                                </template>
                            </div>
                            <div class="mt-1.5 text-xs font-semibold" :style="'color:' + color" x-text="label"></div>
                        </div>

                        <div class="mt-3 space-y-1.5" :class="darkMode ? 'text-slate-500' : 'text-slate-400'">
                            <div class="vp-rule" :class="len && 'ok'"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></i>მინიმუმ 8 სიმბოლო</div>
                            <div class="vp-rule" :class="mix && 'ok'"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></i>ასოც და ციფრიც</div>
                        </div>
                    </div>

                    <div>
                        <label for="rp-pass2" class="block text-xs font-semibold mb-2" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">გაიმეორე პაროლი</label>
                        <input id="rp-pass2" :type="show ? 'text' : 'password'" wire:model="password_confirmation" x-model="pw2" autocomplete="new-password"
                               class="w-full px-4 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-all"
                               :class="darkMode ? 'bg-slate-950/60 border-slate-800 text-white' : 'bg-slate-50 border-slate-200 text-slate-900'">
                        <div class="mt-2 vp-rule" :class="[same && 'ok', darkMode ? 'text-slate-500' : 'text-slate-400']"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></i>პაროლები ერთმანეთს ემთხვევა</div>
                    </div>

                    <button type="submit" wire:loading.attr="disabled" wire:target="save"
                            class="vp-btn w-full bg-indigo-600 text-white font-semibold py-3.5 rounded-xl shadow-lg shadow-indigo-600/30 disabled:opacity-70 inline-flex items-center justify-center gap-2">
                        <span wire:loading wire:target="save" class="vp-spinner"></span>
                        <span wire:loading.remove wire:target="save">პაროლის შეცვლა</span>
                        <span wire:loading wire:target="save">ინახება...</span>
                    </button>
                </form>
            @endif
        </div>
    </div>
</div>
