<div class="min-h-screen flex flex-col justify-center py-8 px-4 sm:px-6 lg:px-8 transition-colors"
     :class="darkMode ? 'bg-slate-950 text-slate-100' : 'bg-slate-50 text-slate-900'">
    <style>
        @keyframes vp-rise { from { opacity: 0; transform: translateY(14px) scale(.98); } to { opacity: 1; transform: none; } }
        @keyframes vp-step { from { opacity: 0; transform: translateX(18px); } to { opacity: 1; transform: none; } }
        @keyframes vp-draw { to { stroke-dashoffset: 0; } }
        @keyframes vp-pop { 0% { transform: scale(.3); opacity: 0; } 60% { transform: scale(1.2); opacity: 1; } 100% { transform: scale(1); } }
        @keyframes vp-bump { 0% { transform: scale(1); } 40% { transform: scale(1.18) rotate(-6deg); } 100% { transform: scale(1); } }
        @keyframes vp-slide { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
        @keyframes vp-spin { to { transform: rotate(360deg); } }
        @keyframes vp-float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-4px); } }
        .vp-card { animation: vp-rise .5s cubic-bezier(.2, .8, .2, 1) both; }
        .vp-step { animation: vp-step .4s cubic-bezier(.2, .8, .2, 1) both; }
        .vp-err { animation: vp-slide .25s ease-out both; display: block; }
        .vp-role { transition: transform .15s, border-color .2s, background-color .2s, box-shadow .2s; }
        .vp-role:hover { transform: translateY(-2px); }
        .vp-role:active { transform: scale(.97); }
        .vp-role.is-on .vp-roleicon { animation: vp-bump .45s ease-out; }
        .vp-roletick { animation: vp-pop .35s cubic-bezier(.2, .9, .3, 1.3) both; }
        .vp-tick { stroke-dasharray: 26; stroke-dashoffset: 26; animation: vp-draw .35s ease-out .1s forwards; }
        .vp-dot { transition: background-color .35s, color .35s, box-shadow .35s, transform .35s; }
        .vp-dot.is-done { transform: scale(1.05); }
        .vp-line { position: relative; overflow: hidden; }
        .vp-line > i { position: absolute; inset: 0; background: #4f46e5; transform: scaleX(0); transform-origin: left; transition: transform .5s ease; }
        .vp-line.is-on > i { transform: scaleX(1); }
        .vp-bot { animation: vp-float 3s ease-in-out infinite; display: inline-block; }
        .vp-seg { height: 6px; border-radius: 6px; transition: background-color .3s; }
        .vp-rule { display: flex; align-items: center; gap: .5rem; font-size: .8rem; transition: color .25s; }
        .vp-rule i { width: 1.1rem; height: 1.1rem; border-radius: 50%; border: 2px solid currentColor; display: inline-flex; align-items: center; justify-content: center; transition: background-color .25s, border-color .25s, transform .25s; flex-shrink: 0; }
        .vp-rule i svg { width: .7rem; height: .7rem; opacity: 0; transform: scale(.3); transition: opacity .2s, transform .25s cubic-bezier(.2, .9, .3, 1.4); }
        .vp-rule.ok i { background: #10b981; border-color: #10b981; color: #fff; transform: scale(1.1); }
        .vp-rule.ok i svg { opacity: 1; transform: scale(1); }
        .vp-rule.ok { color: #10b981; }
        .vp-eye { cursor: pointer; }
        .vp-btn { transition: transform .12s, filter .15s; }
        .vp-btn:hover { filter: brightness(1.08); }
        .vp-btn:active { transform: scale(.98); }
        .vp-spinner { width: 1.1rem; height: 1.1rem; border-radius: 50%; border: 2px solid rgba(255,255,255,.4); border-top-color: #fff; animation: vp-spin .7s linear infinite; display: inline-block; }
        @media (prefers-reduced-motion: reduce) { .vp-card, .vp-step, .vp-err, .vp-roletick, .vp-tick, .vp-bot, .vp-spinner, .vp-role.is-on .vp-roleicon { animation-duration: .01ms !important; animation-iteration-count: 1 !important; } .vp-tick { stroke-dashoffset: 0; } }
    </style>

    <div class="vp-card sm:mx-auto sm:w-full sm:max-w-xl">

        <!-- ჰედერი -->
        <div class="text-center mb-6">
            <img src="/images/logo.png" alt="Vopi Logo" class="inline-flex items-center justify-center w-14 h-14">
            <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight transition-colors" :class="darkMode ? 'text-white' : 'text-slate-900'">რეგისტრაცია</h2>
            <p class="mt-2 text-sm transition-colors" :class="darkMode ? 'text-slate-400' : 'text-slate-500'">შექმენით ანგარიში და მართეთ სასწავლო პროცესი AI-სთან ერთად</p>
        </div>

        <div class="backdrop-blur-xl py-6 px-4 sm:py-8 sm:px-10 shadow-2xl rounded-3xl transition-colors border"
             :class="darkMode ? 'bg-slate-900/90 border-slate-800/80 text-white shadow-2xl shadow-black/50' : 'bg-white border-slate-100 text-slate-900 shadow-xl'">

            {{-- ეტაპების ინდიკატორი (მოსწავლისთვის) --}}
            @if($role === 'student')
                <div class="mb-6 flex items-center justify-center space-x-3 sm:space-x-4">
                    <div class="flex items-center space-x-2">
                        <span class="vp-dot w-8 h-8 rounded-full flex items-center justify-center text-sm font-semibold {{ $step === 1 ? 'bg-indigo-600 text-white shadow-md shadow-indigo-500/30' : 'bg-emerald-500 text-white is-done' }}">
                            @if($step === 1) 1 @else <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path class="vp-tick" d="M5 12.5l4.5 4.5L19 7.5"/></svg> @endif
                        </span>
                        <span class="text-xs font-medium" :class="darkMode ? 'text-slate-300' : 'text-slate-700'">ანგარიში</span>
                    </div>
                    <div class="vp-line w-10 sm:w-12 h-0.5 rounded {{ $step === 2 ? 'is-on' : '' }}" :class="darkMode ? 'bg-slate-800' : 'bg-slate-200'"><i></i></div>
                    <div class="flex items-center space-x-2">
                        <span class="vp-dot w-8 h-8 rounded-full flex items-center justify-center text-sm font-semibold {{ $step === 2 ? 'bg-indigo-600 text-white shadow-md shadow-indigo-500/30' : '' }}"
                              :class="darkMode ? '{{ $step === 2 ? '' : 'bg-slate-800 text-slate-400 border border-slate-700' }}' : '{{ $step === 2 ? '' : 'bg-slate-100 text-slate-500 border border-slate-200' }}'">2</span>
                        <span class="text-xs font-medium" :class="darkMode ? 'text-slate-300' : 'text-slate-700'">AI პროფილი</span>
                    </div>
                </div>
            @endif

            @if($step === 1)
                {{-- STEP 1: ძირითადი ინფორმაცია --}}
                <div class="vp-step space-y-5" wire:key="step-1">
                    <div>
                        <label class="block text-xs font-semibold mb-2 transition-colors" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">აირჩიეთ როლი</label>
                        <div class="grid grid-cols-3 gap-2 sm:gap-3">
                            <button type="button" wire:click="selectRole('student')" wire:key="role-student"
                                class="vp-role relative py-4 px-2 text-center rounded-2xl font-medium text-xs sm:text-sm flex flex-col items-center justify-center gap-1.5 {{ $role === 'student' ? 'is-on' : '' }}"
                                :class="darkMode ?
                                    ({{ $role === 'student' ? 'true' : 'false' }} ? 'border-2 border-indigo-500 bg-indigo-600/25 text-white shadow-lg shadow-indigo-500/20' : 'border border-slate-800 bg-slate-900/40 text-slate-400 hover:border-slate-700 hover:text-slate-200') :
                                    ({{ $role === 'student' ? 'true' : 'false' }} ? 'border-2 border-indigo-600 bg-indigo-50 text-indigo-900 shadow-md shadow-indigo-100' : 'border border-slate-200 bg-slate-50 text-slate-600 hover:border-slate-300 hover:text-slate-900')">
                                @if($role === 'student')
                                    <span class="vp-roletick absolute top-2 right-2 w-5 h-5 rounded-full bg-indigo-600 text-white flex items-center justify-center">
                                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"><path class="vp-tick" d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                                    </span>
                                @endif
                                <svg class="vp-roleicon w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/></svg>
                                <span class="font-semibold">მოსწავლე</span>
                            </button>

                            <button type="button" wire:click="selectRole('teacher')" wire:key="role-teacher"
                                class="vp-role relative py-4 px-2 text-center rounded-2xl font-medium text-xs sm:text-sm flex flex-col items-center justify-center gap-1.5 {{ $role === 'teacher' ? 'is-on' : '' }}"
                                :class="darkMode ?
                                    ({{ $role === 'teacher' ? 'true' : 'false' }} ? 'border-2 border-indigo-500 bg-indigo-600/25 text-white shadow-lg shadow-indigo-500/20' : 'border border-slate-800 bg-slate-900/40 text-slate-400 hover:border-slate-700 hover:text-slate-200') :
                                    ({{ $role === 'teacher' ? 'true' : 'false' }} ? 'border-2 border-indigo-600 bg-indigo-50 text-indigo-900 shadow-md shadow-indigo-100' : 'border border-slate-200 bg-slate-50 text-slate-600 hover:border-slate-300 hover:text-slate-900')">
                                @if($role === 'teacher')
                                    <span class="vp-roletick absolute top-2 right-2 w-5 h-5 rounded-full bg-indigo-600 text-white flex items-center justify-center">
                                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"><path class="vp-tick" d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                                    </span>
                                @endif
                                <svg class="vp-roleicon w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h20"/><path d="M21 3v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V3"/><path d="m7 21 5-5 5 5"/></svg>
                                <span class="font-semibold">მასწავლებელი</span>
                            </button>

                            <button type="button" wire:click="selectRole('parent')" wire:key="role-parent"
                                class="vp-role relative py-4 px-2 text-center rounded-2xl font-medium text-xs sm:text-sm flex flex-col items-center justify-center gap-1.5 {{ $role === 'parent' ? 'is-on' : '' }}"
                                :class="darkMode ?
                                    ({{ $role === 'parent' ? 'true' : 'false' }} ? 'border-2 border-indigo-500 bg-indigo-600/25 text-white shadow-lg shadow-indigo-500/20' : 'border border-slate-800 bg-slate-900/40 text-slate-400 hover:border-slate-700 hover:text-slate-200') :
                                    ({{ $role === 'parent' ? 'true' : 'false' }} ? 'border-2 border-indigo-600 bg-indigo-50 text-indigo-900 shadow-md shadow-indigo-100' : 'border border-slate-200 bg-slate-50 text-slate-600 hover:border-slate-300 hover:text-slate-900')">
                                @if($role === 'parent')
                                    <span class="vp-roletick absolute top-2 right-2 w-5 h-5 rounded-full bg-indigo-600 text-white flex items-center justify-center">
                                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"><path class="vp-tick" d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                                    </span>
                                @endif
                                <svg class="vp-roleicon w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                <span class="font-semibold">მშობელი</span>
                            </button>

                        </div>
                    </div>

                    {{-- ლამაზი ქართული ერორების ბლოკი სახელის და გვარის ველის ზემოთ --}}
                    @if ($errors->any())
                        <div class="vp-err flex items-start gap-3 rounded-2xl p-4 text-sm transition-colors border"
                             :class="darkMode ? 'bg-rose-950/60 border-rose-500/30 text-rose-200' : 'bg-rose-50 border-rose-200 text-rose-800'">
                            <svg class="w-5 h-5 shrink-0 mt-0.5 text-rose-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                            </svg>
                            <div class="space-y-1">
                                @foreach ($errors->all() as $error)
                                    <p class="font-medium leading-snug">{{ $error }}</p>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-semibold mb-2 transition-colors" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">სახელი და გვარი</label>
                        <input type="text"
                               wire:model.blur="name"
                               autocomplete="name"
                               class="w-full px-4 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 transition"
                               :class="[
                                   @error('name')
                                       (darkMode ? 'border-rose-500/70 focus:ring-rose-500' : 'border-rose-400 focus:ring-rose-500')
                                   @else
                                       (darkMode ? 'border-slate-800 focus:ring-indigo-500' : 'border-slate-200 focus:ring-indigo-500')
                                   @enderror,
                                   darkMode ? 'bg-slate-950/60 text-white placeholder-slate-600' : 'bg-slate-50 text-slate-900 placeholder-slate-400'
                               ]"
                               placeholder="ნიკოლოზ გასვიანი">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold mb-2 transition-colors" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">ელ-ფოსტა</label>
                        <input type="email"
                               wire:model.blur="email"
                               autocomplete="email"
                               class="w-full px-4 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 transition"
                               :class="[
                                   @error('email')
                                       (darkMode ? 'border-rose-500/70 focus:ring-rose-500' : 'border-rose-400 focus:ring-rose-500')
                                   @else
                                       (darkMode ? 'border-slate-800 focus:ring-indigo-500' : 'border-slate-200 focus:ring-indigo-500')
                                   @enderror,
                                   darkMode ? 'bg-slate-950/60 text-white placeholder-slate-600' : 'bg-slate-50 text-slate-900 placeholder-slate-400'
                               ]"
                               placeholder="student@vopi.ge">
                    </div>

                    {{-- პაროლი + სიძლიერე --}}
                    <div x-data="{
                            pw: '', pw2: '', show: false,
                            get len() { return this.pw.length >= 8 },
                            get mix() { return /[A-Za-z]/.test(this.pw) && /\d/.test(this.pw) },
                            get same() { return this.pw.length > 0 && this.pw === this.pw2 },
                            get score() { let s = 0; if (this.len) s++; if (this.mix) s++; if (this.pw.length >= 12) s++; if (/[^A-Za-z0-9]/.test(this.pw) || (/[A-Z]/.test(this.pw) && /[a-z]/.test(this.pw))) s++; return this.pw ? Math.max(1, s) : 0 },
                            get label() { return ['', 'სუსტი', 'საშუალო', 'კარგი', 'ძლიერი'][this.score] },
                            get color() { return ['', '#f43f5e', '#f59e0b', '#84cc16', '#10b981'][this.score] }
                         }">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold mb-2 transition-colors" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">პაროლი</label>
                                <div class="relative">
                                    <input :type="show ? 'text' : 'password'"
                                           wire:model.blur="password"
                                           x-model="pw"
                                           autocomplete="new-password"
                                           class="w-full px-4 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 transition pr-12"
                                           :class="[
                                               @error('password')
                                                   (darkMode ? 'border-rose-500/70 focus:ring-rose-500' : 'border-rose-400 focus:ring-rose-500')
                                               @else
                                                   (darkMode ? 'border-slate-800 focus:ring-indigo-500' : 'border-slate-200 focus:ring-indigo-500')
                                               @enderror,
                                               darkMode ? 'bg-slate-950/60 text-white placeholder-slate-600' : 'bg-slate-50 text-slate-900 placeholder-slate-400'
                                           ]"
                                           placeholder="••••••••">
                                    <button type="button" @click="show = !show" class="vp-eye absolute inset-y-0 right-0 px-4 flex items-center" :class="darkMode ? 'text-slate-400 hover:text-slate-200' : 'text-slate-400 hover:text-slate-700'" :aria-label="show ? 'პაროლის დამალვა' : 'პაროლის ჩვენება'">
                                        <svg x-show="!show" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                        <svg x-show="show" x-cloak class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.5 10.5 0 0 1 12 19c-6.5 0-10-7-10-7a18 18 0 0 1 4.06-5.06"/><path d="M9.9 4.24A9.6 9.6 0 0 1 12 4c6.5 0 10 7 10 7a18 18 0 0 1-2.16 3.19"/><path d="M1 1l22 22"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold mb-2 transition-colors" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">გაიმეორეთ</label>
                                <input :type="show ? 'text' : 'password'"
                                       wire:model.blur="password_confirmation"
                                       x-model="pw2"
                                       autocomplete="new-password"
                                       class="w-full px-4 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 focus:ring-indigo-500 transition"
                                       :class="darkMode ? 'bg-slate-950/60 border-slate-800 text-white placeholder-slate-600' : 'bg-slate-50 border-slate-200 text-slate-900 placeholder-slate-400'"
                                       placeholder="••••••••">
                            </div>
                        </div>

                        <div class="mt-3" x-show="pw.length" x-transition>
                            <div class="grid grid-cols-4 gap-1.5">
                                <template x-for="i in 4" :key="i">
                                    <div class="vp-seg" :style="'background:' + (i <= score ? color : (darkMode ? '#1e293b' : '#e2e8f0'))"></div>
                                </template>
                            </div>
                            <div class="mt-1.5 text-xs font-semibold" :style="'color:' + color" x-text="label"></div>
                        </div>

                        <div class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-1.5" :class="darkMode ? 'text-slate-500' : 'text-slate-400'">
                            <div class="vp-rule" :class="len && 'ok'"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></i>8+ სიმბოლო</div>
                            <div class="vp-rule" :class="mix && 'ok'"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></i>ასო და ციფრი</div>
                            <div class="vp-rule" :class="same && 'ok'"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></i>ემთხვევა</div>
                        </div>
                    </div>

                    <button type="button" wire:click="nextStep" wire:loading.attr="disabled" wire:target="nextStep"
                            class="vp-btn w-full mt-4 bg-indigo-600 text-white font-semibold py-4 px-4 rounded-xl shadow-lg shadow-indigo-600/30 text-base inline-flex items-center justify-center gap-2 disabled:opacity-70">
                        <span wire:loading wire:target="nextStep" class="vp-spinner"></span>
                        <span>{{ $role === 'student' ? 'შემდეგი ეტაპი (AI კითხვები) →' : 'რეგისტრაცია' }}</span>
                    </button>

                    <div class="mt-6 text-center text-sm transition-colors" :class="darkMode ? 'text-slate-400' : 'text-slate-500'">
                        უკვე გაქვთ ანგარიში?
                        <a href="{{ route('login') }}" class="font-semibold ml-1 transition-colors" :class="darkMode ? 'text-indigo-400 hover:text-indigo-300' : 'text-indigo-600 hover:text-indigo-500'">შესვლა</a>
                    </div>
                </div>

            @else

                {{-- STEP 2: AI ONBOARDING --}}
                <div class="vp-step space-y-5" wire:key="step-2">
                    <div class="border rounded-2xl p-4 flex items-start space-x-3 transition-colors" :class="darkMode ? 'bg-indigo-950/30 border-indigo-500/20 text-indigo-200' : 'bg-indigo-50/70 border-indigo-100 text-indigo-900'">
                        <span class="vp-bot text-2xl">🤖</span>
                        <p class="text-xs sm:text-sm leading-relaxed">მიუთითე სკოლის, რეპეტიტორისა და წრეების დღეები და საათები, რათა AI-მ დღის გეგმა ზუსტად გათვალოს. ყველაფრის შეცვლა მერე პროფილიდან შეგიძლია.</p>
                    </div>

                    @if ($errors->any())
                        <div class="vp-err flex items-start gap-3 rounded-2xl p-4 text-sm transition-colors border"
                             :class="darkMode ? 'bg-rose-950/60 border-rose-500/30 text-rose-200' : 'bg-rose-50 border-rose-200 text-rose-800'">
                            <svg class="w-5 h-5 shrink-0 mt-0.5 text-rose-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                            </svg>
                            <div class="space-y-1">
                                @foreach ($errors->all() as $error)
                                    <p class="font-medium leading-snug">{{ $error }}</p>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold mb-2" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">საშუალო სწავლის დრო (სთ/დღე)</label>
                            <input type="number" wire:model="avg_study_hours_per_day" min="1" max="12" class="w-full px-4 py-3 border rounded-xl text-base focus:outline-none focus:ring-2 focus:ring-indigo-500 transition" :class="darkMode ? 'bg-slate-950/60 border-slate-800 text-white' : 'bg-slate-50 border-slate-200 text-slate-900'">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold mb-2" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">დრო 1 საგანზე (წუთი)</label>
                            <input type="number" wire:model="avg_minutes_per_subject" min="15" max="180" class="w-full px-4 py-3 border rounded-xl text-base focus:outline-none focus:ring-2 focus:ring-indigo-500 transition" :class="darkMode ? 'bg-slate-950/60 border-slate-800 text-white' : 'bg-slate-50 border-slate-200 text-slate-900'">
                        </div>
                    </div>

                    @include('livewire.partials.profile-fields')

                    <div class="flex items-center space-x-3 pt-4 border-t" :class="darkMode ? 'border-slate-800' : 'border-slate-100'">
                        <button type="button" wire:click="previousStep" class="vp-btn w-1/3 border font-semibold py-3.5 px-4 rounded-xl text-sm" :class="darkMode ? 'bg-slate-900 border-slate-800 text-slate-300' : 'bg-slate-100 border-slate-200 text-slate-700'">← უკან</button>
                        <button type="button" wire:click="register" wire:loading.attr="disabled" wire:target="register"
                                class="vp-btn w-2/3 bg-indigo-600 text-white font-semibold py-3.5 px-4 rounded-xl shadow-lg shadow-indigo-600/30 text-sm inline-flex items-center justify-center gap-2 disabled:opacity-70">
                            <span wire:loading wire:target="register" class="vp-spinner"></span>
                            <span wire:loading.remove wire:target="register">დასრულება ✨</span>
                            <span wire:loading wire:target="register">იქმნება...</span>
                        </button>
                    </div>
                </div>
            @endif

        </div>
    </div>
</div>
