<div class="max-w-6xl mx-auto px-4 py-8 space-y-6">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="min-w-0">
            <p class="text-sm text-slate-500 dark:text-slate-400">პერსონალური სასწავლო ანალიტიკა</p>
            <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white break-words">AI შედეგების ანალიზი და რჩევები</h1>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full md:w-auto shrink-0">
            <a href="/dashboard" class="w-full sm:w-auto inline-flex items-center justify-center px-4 py-2.5 sm:py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-sm font-semibold text-slate-700 dark:text-slate-200 hover:border-indigo-500 text-center">
                ← კალენდარში დაბრუნება
            </a>
            <button type="button"
                    wire:click="refreshReport"
                    wire:loading.attr="disabled"
                    wire:loading.class="animate-pulse ring-2 ring-indigo-300 dark:ring-indigo-500/40"
                    wire:target="refreshReport"
                    @if($refreshedToday) disabled @endif
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 sm:py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 active:scale-[0.98] transition-all duration-150 disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100 text-center">
                <svg wire:loading wire:target="refreshReport"
                     class="w-4 h-4 animate-spin text-white shrink-0"
                     xmlns="http://www.w3.org/2000/svg"
                     fill="none"
                     viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span wire:loading.remove wire:target="refreshReport">
                    {{ $refreshedToday ? 'დღეს განახლდა (1/1)' : 'AI ანალიზის განახლება' }}
                </span>
                <span wire:loading wire:target="refreshReport">AI აანალიზებს...</span>
            </button>
        </div>
    </div>

    @if($limitMessage !== '')
        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $limitMessage }}</p>
    @endif

    {{-- დღე / კვირა / წინა თვე ბარათები --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-400">დღეს</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-3xl font-bold text-slate-900 dark:text-white">{{ $stats['day']['rate'] ?? 0 }}%</span>
                <span class="text-sm text-slate-500 dark:text-slate-400">{{ $stats['day']['done'] ?? 0 }} / {{ $stats['day']['total'] ?? 0 }} დავალება</span>
            </div>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">შესრულებული: {{ $stats['day']['doneTime'] ?? '0 წთ' }} · დაგეგმილი: {{ $stats['day']['plannedTime'] ?? '0 წთ' }}</p>
        </div>

        <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-purple-600 dark:text-purple-400">ბოლო 7 დღე</div>
            @php $delta = $stats['week']['delta'] ?? 0; @endphp
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-3xl font-bold text-slate-900 dark:text-white">{{ $stats['week']['rate'] ?? 0 }}%</span>
                <span class="text-sm font-semibold {{ $delta >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                    {{ $delta > 0 ? '+'.$delta.'%' : $delta.'%' }} წინა 7 დღესთან
                </span>
            </div>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">ფოკუს-დრო: {{ $stats['week']['focusTime'] ?? '0 წთ' }} · შესრულდა {{ $stats['week']['done'] ?? 0 }}/{{ $stats['week']['total'] ?? 0 }}</p>
        </div>

        <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-amber-600 dark:text-amber-400">წინა თვე ({{ $stats['prevMonth']['label'] ?? '' }})</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-3xl font-bold text-slate-900 dark:text-white">{{ $stats['prevMonth']['rate'] ?? 0 }}%</span>
                <span class="text-sm text-slate-500 dark:text-slate-400">{{ $stats['prevMonth']['done'] ?? 0 }} / {{ $stats['prevMonth']['total'] ?? 0 }} დავალება</span>
            </div>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">სასწავლო დრო: {{ $stats['prevMonth']['studyTime'] ?? '0 წთ' }}</p>
        </div>
    </div>

    {{-- AI შეფასება და დეტალური ანალიზი --}}
    <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-6 shadow-sm space-y-5">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white">AI-ს შეფასება შენს შედეგებზე</h2>
            <span class="text-xs px-2.5 py-1 rounded-full bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 font-semibold">
                {{ ($report['source'] ?? 'local') === 'ai' ? 'AI ანალიზი' : 'სტატისტიკური ანალიზი' }}
            </span>
        </div>

        <p class="text-sm leading-relaxed text-slate-800 dark:text-slate-200 font-medium">
            {{ $report['overview'] ?? '' }}
        </p>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2">
            <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 p-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white mb-1">დღის ანალიზი</h3>
                <p class="text-xs leading-relaxed text-slate-600 dark:text-slate-300">{{ $report['day_analysis'] ?? '' }}</p>
            </div>
            <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 p-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white mb-1">კვირის ტენდენცია</h3>
                <p class="text-xs leading-relaxed text-slate-600 dark:text-slate-300">{{ $report['week_analysis'] ?? '' }}</p>
            </div>
            <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 p-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white mb-1">წინა თვის შეჯამება</h3>
                <p class="text-xs leading-relaxed text-slate-600 dark:text-slate-300">{{ $report['month_analysis'] ?? '' }}</p>
            </div>
        </div>

        <div class="pt-2">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white mb-2.5">პრაქტიკული რჩევები და დახმარება</h3>
            <ul class="space-y-2 text-sm text-slate-700 dark:text-slate-200 list-disc pl-5">
                @foreach(($report['tips'] ?? []) as $tip)
                    <li class="leading-relaxed">{{ $tip }}</li>
                @endforeach
            </ul>
        </div>
    </div>

    {{-- საგნების / დავალებების სტატისტიკა --}}
    @if(!empty($stats['subjects']))
        <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-6 shadow-sm">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white mb-4">წინა თვის საგნები / აქტივობები</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($stats['subjects'] as $sub)
                    <div class="rounded-xl border border-slate-200 dark:border-slate-800 p-4">
                        <div class="flex items-center justify-between gap-2">
                            <b class="text-sm text-slate-900 dark:text-white truncate">{{ $sub['title'] }}</b>
                            <span class="text-xs font-bold text-indigo-600 dark:text-indigo-400">{{ $sub['rate'] }}%</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            შესრულებული: {{ $sub['done'] }} / {{ $sub['total'] }} · გამოტოვებული: {{ $sub['missed'] }}
                        </p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>