<div class="min-h-screen flex flex-col justify-center py-12 px-4 sm:px-6 lg:px-8 transition-colors"
     :class="darkMode ? 'bg-slate-950 text-slate-100' : 'bg-slate-50 text-slate-900'">

    <!-- ლოგო / სათაური -->
    <div class="sm:mx-auto sm:w-full sm:max-w-md text-center mb-8">
        <img src="/images/logo.png" alt="Vopi Logo" class="inline-flex items-center justify-center w-16 h-16">
        <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight transition-colors"
            :class="darkMode ? 'text-white' : 'text-slate-900'">
            ავტორიზაცია
        </h2>
        <p class="mt-2 text-sm transition-colors"
           :class="darkMode ? 'text-slate-400' : 'text-slate-500'">
            შედი შენს Vopi-ს სტუდენტურ სივრცეში
        </p>
    </div>

    <!-- ფორმის კარტა -->
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
        <div class="backdrop-blur-xl py-8 px-6 shadow-2xl rounded-3xl sm:px-10 transition-colors border"
             :class="darkMode ? 'bg-slate-900/90 border-slate-800/80 text-white shadow-2xl shadow-black/50' : 'bg-white border-slate-100 text-slate-900 shadow-xl'">

            <!-- ერთიანი ერორების ბლოკი ფორმის ზევით -->
            @if ($errors->any())
                <div class="mb-6 flex items-start gap-3 rounded-2xl p-4 text-sm transition-colors border"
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

            <form wire:submit.prevent="login" class="space-y-5">

                <!-- ელ-ფოსტა -->
                <div>
                    <label for="email"
                           class="block text-xs font-semibold uppercase tracking-wider mb-2 transition-colors"
                           :class="darkMode ? 'text-slate-400' : 'text-slate-600'">
                        ელ-ფოსტა
                    </label>
                    <input id="email"
                           type="email"
                           wire:model.blur="email"
                           autocomplete="email"
                           autofocus
                           class="w-full px-4 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 transition-all"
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

                <!-- პაროლი -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label for="password"
                               class="block text-xs font-semibold uppercase tracking-wider transition-colors"
                               :class="darkMode ? 'text-slate-400' : 'text-slate-600'">
                            პაროლი
                        </label>
                        @if (Route::has('password.request'))
                            <a href="{{ route('password.request') }}"
                               class="text-xs font-medium transition-colors"
                               :class="darkMode ? 'text-indigo-400 hover:text-indigo-300' : 'text-indigo-600 hover:text-indigo-500'">
                                დაგავიწყდა?
                            </a>
                        @endif
                    </div>
                    <input id="password"
                           type="password"
                           wire:model.blur="password"
                           autocomplete="current-password"
                           class="w-full px-4 py-3.5 border rounded-xl text-base focus:outline-none focus:ring-2 transition-all"
                           :class="[
                               @error('password')
                                   (darkMode ? 'border-rose-500/70 focus:ring-rose-500' : 'border-rose-400 focus:ring-rose-500')
                               @else
                                   (darkMode ? 'border-slate-800 focus:ring-indigo-500' : 'border-slate-200 focus:ring-indigo-500')
                               @enderror,
                               darkMode ? 'bg-slate-950/60 text-white placeholder-slate-600' : 'bg-slate-50 text-slate-900 placeholder-slate-400'
                           ]"
                           placeholder="••••••••">
                </div>

                <!-- მიმახსოვრე ჩექბოქსი -->
                <div class="flex items-center justify-between text-sm">
                    <label class="flex items-center gap-3 cursor-pointer select-none">
                        <input type="checkbox"
                               wire:model="remember"
                               class="w-4 h-4 rounded border text-indigo-600 focus:ring-indigo-500"
                               :class="darkMode ? 'border-slate-800 bg-slate-950' : 'border-slate-300 bg-slate-50'">
                        <span class="transition-colors" :class="darkMode ? 'text-slate-300' : 'text-slate-700'">მიმახსოვრე</span>
                    </label>
                </div>

                <!-- შესვლის ღილაკი -->
                <div>
                    <button type="submit"
                            class="w-full py-4 px-4 bg-indigo-600 hover:bg-indigo-500 active:scale-[0.98] text-white font-semibold rounded-xl shadow-lg shadow-indigo-600/30 transition-all duration-200 text-base">
                        შესვლა
                    </button>
                </div>
            </form>

            <!-- რეგისტრაციის ლინკი -->
            <div class="mt-8 text-center text-sm transition-colors"
                 :class="darkMode ? 'text-slate-400' : 'text-slate-500'">
                არ გაქვს ანგარიში?
                <a href="{{ route('register') }}"
                   class="font-semibold ml-1 transition-colors"
                   :class="darkMode ? 'text-indigo-400 hover:text-indigo-300' : 'text-indigo-600 hover:text-indigo-500'">
                    დარეგისტრირდი
                </a>
            </div>

            <!-- დახმარება / კონტაქტი -->
            <div class="mt-6 pt-5 border-t text-center transition-colors"
                 :class="darkMode ? 'border-slate-800/80' : 'border-slate-100'">
                <p class="text-xs mb-3 transition-colors"
                   :class="darkMode ? 'text-slate-400' : 'text-slate-500'">
                    კითხვა გაქვს ან ხარვეზი შენიშნე?
                </p>
                <a href="https://www.facebook.com/messages/t/865395110001790"
                   data-app-url="fb-messenger://user-thread/865395110001790"
                   onclick="return openMessengerApp(this)"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="inline-flex items-center justify-center gap-2 w-full py-2.5 px-4 rounded-xl text-xs sm:text-sm font-semibold transition-all border"
                   :class="darkMode
                       ? 'bg-indigo-950/60 hover:bg-indigo-900/70 text-indigo-300 border-indigo-500/30'
                       : 'bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border-indigo-200/80'">
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>
                    </svg>
                    <span>დაუკავშირდი ადმინს</span>
                </a>
            </div>

        </div>
    </div>
</div>

<script>
    if (typeof window.openMessengerApp !== 'function') {
        window.openMessengerApp = function (link) {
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
        };
    }
</script>
