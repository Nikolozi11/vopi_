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
        @keyframes vp-fly { 0% { transform: translate(-46px, 30px) rotate(-18deg); opacity: 0; } 55% { opacity: 1; } 100% { transform: none; opacity: 1; } }
        @keyframes vp-float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-5px); } }
        @keyframes vp-slide { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
        @keyframes vp-spin { to { transform: rotate(360deg); } }
        .vp-card { animation: vp-rise .5s cubic-bezier(.2, .8, .2, 1) both; }
        .vp-err { animation: vp-slide .25s ease-out both; }
        .vp-badge { position: relative; width: 4.5rem; height: 4.5rem; margin: 0 auto; display: flex; align-items: center; justify-content: center; border-radius: 50%; animation: vp-pop .55s cubic-bezier(.2, .9, .3, 1.2) both; }
        .vp-badge::before { content: ''; position: absolute; inset: 0; border-radius: 50%; background: currentColor; opacity: .25; animation: vp-ring 1.4s ease-out .3s both; }
        .vp-env { animation: vp-fly .8s cubic-bezier(.2, .8, .2, 1) .1s both, vp-float 3s ease-in-out 1s infinite; }
        .vp-tick { stroke-dasharray: 26; stroke-dashoffset: 26; animation: vp-draw .45s ease-out .55s forwards; }
        .vp-spinner { width: 1.1rem; height: 1.1rem; border-radius: 50%; border: 2px solid rgba(255,255,255,.4); border-top-color: #fff; animation: vp-spin .7s linear infinite; display: inline-block; }
        .vp-btn { position: relative; overflow: hidden; transition: transform .12s, filter .15s; }
        .vp-btn:hover { filter: brightness(1.08); }
        .vp-btn:active { transform: scale(.98); }
        @media (prefers-reduced-motion: reduce) { .vp-card, .vp-err, .vp-badge, .vp-badge::before, .vp-env, .vp-tick, .vp-spinner { animation-duration: .01ms !important; animation-iteration-count: 1 !important; } .vp-tick { stroke-dashoffset: 0; } }
    </style>

    <div class="sm:mx-auto sm:w-full sm:max-w-md vp-card">
        <div class="text-center mb-6">
            <img src="/images/logo.png" alt="Vopi Logo" class="inline-flex w-14 h-14">
            <h2 class="text-2xl font-extrabold tracking-tight">პაროლის აღდგენა</h2>
            @unless($sent)
                <p class="mt-2 text-sm" :class="darkMode ? 'text-slate-400' : 'text-slate-500'">ჩაწერე ელფოსტა და გამოგიგზავნით ბმულს ახალი პაროლის დასაყენებლად</p>
            @endunless
        </div>

        <div class="py-7 px-5 sm:py-9 sm:px-8 rounded-3xl border"
             :class="darkMode ? 'bg-slate-900/90 border-slate-800/80 shadow-2xl shadow-black/50' : 'bg-white border-slate-100 shadow-xl'">

            @if($sent)
                <div class="text-center" x-data="{ left: 60, tick() { if (this.left > 0) { this.left--; } } }" x-init="setInterval(() => tick(), 1000)">
                    <div class="vp-badge text-emerald-500 bg-emerald-500/15">
                        <svg class="vp-env w-9 h-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="2.5" y="5" width="19" height="14" rx="2.5"/>
                            <path d="m3 7 9 6.2L21 7"/>
                        </svg>
                    </div>
                    <h3 class="mt-5 text-lg font-bold">შეამოწმე ფოსტა</h3>
                    <p class="mt-2 text-sm leading-relaxed" :class="darkMode ? 'text-slate-400' : 'text-slate-500'">
                        თუ ეს ელფოსტა რეგისტრირებულია, ბმული უკვე გზაშია. შეამოწმე შემოსული და სპამის საქაღალდეც.
                    </p>

                    <button type="button" wire:click="send" :disabled="left > 0" wire:loading.attr="disabled" wire:target="send"
                            class="vp-btn mt-6 w-full py-3 rounded-xl font-semibold text-sm border disabled:opacity-60 disabled:cursor-not-allowed"
                            :class="darkMode ? 'border-slate-700 text-slate-200' : 'border-slate-200 text-slate-700'">
                        <span x-show="left > 0">ხელახლა გაგზავნა <b x-text="left"></b> წმ-ში</span>
                        <span x-show="left === 0">ხელახლა გაგზავნა</span>
                    </button>

                    <a href="/" class="mt-4 inline-block text-sm font-semibold" :class="darkMode ? 'text-indigo-400' : 'text-indigo-600'">← შესვლაზე დაბრუნება</a>
                </div>
            @else
                <form wire:submit="send" class="space-y-5">
                    <div>
                        <label for="fp-email" class="block text-xs font-semibold mb-2" :class="darkMode ? 'text-slate-400' : 'text-slate-600'">ელფოსტა</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none" :class="darkMode ? 'text-slate-500' : 'text-slate-400'">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="m3 7 9 6.2L21 7"/></svg>
                            </span>
                            <input id="fp-email" type="email" wire:model="email" autocomplete="email" autofocus placeholder="name@example.com"
                                   class="w-full pl-12 pr-4 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-all"
                                   :class="darkMode ? 'bg-slate-950/60 border-slate-800 text-white placeholder-slate-600' : 'bg-slate-50 border-slate-200 text-slate-900 placeholder-slate-400'">
                        </div>
                        @error('email') <span class="vp-err text-xs text-rose-500 block mt-1.5">{{ $message }}</span> @enderror
                    </div>

                    <button type="submit" wire:loading.attr="disabled" wire:target="send"
                            class="vp-btn w-full bg-indigo-600 text-white font-semibold py-3.5 rounded-xl shadow-lg shadow-indigo-600/30 disabled:opacity-70 inline-flex items-center justify-center gap-2">
                        <span wire:loading wire:target="send" class="vp-spinner"></span>
                        <span wire:loading.remove wire:target="send">გამომიგზავნე ბმული</span>
                        <span wire:loading wire:target="send">იგზავნება...</span>
                    </button>

                    <div class="text-center">
                        <a href="/" class="text-sm font-semibold" :class="darkMode ? 'text-indigo-400' : 'text-indigo-600'">← შესვლაზე დაბრუნება</a>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>
