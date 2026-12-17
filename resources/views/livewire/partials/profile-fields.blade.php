@php
    $days = [
        1 => 'ორშაბათი',
        2 => 'სამშაბათი',
        3 => 'ოთხშაბათი',
        4 => 'ხუთშაბათი',
        5 => 'პარასკევი',
        6 => 'შაბათი',
        7 => 'კვირა',
    ];
    $shortDays = [
        1 => 'ორშ',
        2 => 'სამ',
        3 => 'ოთხ',
        4 => 'ხუთ',
        5 => 'პარ',
        6 => 'შაბ',
        7 => 'კვი',
    ];
    $in = 'w-full px-3 py-2 border rounded-xl text-sm font-medium focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors';
    $selectedDays = collect($school_days ?? [])->map(fn ($d) => (int) $d)->values()->all();
    $sortedDays = collect($selectedDays)->sort()->values()->all();
@endphp

<style>
    @keyframes vp-slide { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
    .vp-err { animation: vp-slide .25s ease-out both; }

    .vp-day-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: .45rem .9rem;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 600;
        border: 1px solid transparent;
        transition: transform .16s ease, background-color .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease;
        user-select: none;
        cursor: pointer;
    }
    .vp-day-pill:hover { transform: translateY(-1px); }
    .vp-day-pill:active { transform: scale(.95); }
    .vp-day-pill.is-on {
        background: linear-gradient(135deg, #4f46e5, #6366f1);
        border-color: #6366f1;
        color: #ffffff !important;
        box-shadow: 0 6px 16px -4px rgba(79, 70, 229, .55);
    }

    .vp-toggle-track {
        position: relative;
        width: 2.85rem;
        height: 1.6rem;
        border-radius: 999px;
        background: rgba(148, 163, 184, .32);
        border: 1px solid rgba(148, 163, 184, .25);
        transition: background-color .2s ease, border-color .2s ease;
        flex-shrink: 0;
        cursor: pointer;
    }
    .vp-toggle-track::after {
        content: '';
        position: absolute;
        top: 2px;
        left: 2px;
        width: 1.22rem;
        height: 1.22rem;
        border-radius: 999px;
        background: #ffffff;
        box-shadow: 0 2px 6px rgba(0, 0, 0, .35);
        transition: transform .22s cubic-bezier(.2, .9, .3, 1.25);
    }
    input:checked + .vp-toggle-track {
        background: #4f46e5;
        border-color: #6366f1;
    }
    input:checked + .vp-toggle-track::after {
        transform: translateX(1.22rem);
    }

    .vp-field-dark {
        background-color: #0f172a !important;
        border-color: #334155 !important;
        color: #f8fafc !important;
        color-scheme: dark;
    }
    .vp-field-dark::placeholder {
        color: #94a3b8 !important;
    }

    .vp-field-light {
        background-color: #ffffff !important;
        border-color: #cbd5e1 !important;
        color: #0f172a !important;
        color-scheme: light;
    }
    .vp-field-light::placeholder {
        color: #64748b !important;
    }

    @media (prefers-reduced-motion: reduce) {
        .vp-err { animation-duration: .01ms !important; animation-iteration-count: 1 !important; }
    }
</style>

{{-- სკოლა --}}
<div class="border-t pt-4 space-y-3.5" :class="darkMode ? 'border-slate-800' : 'border-slate-100'">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
        <label class="text-xs font-bold tracking-wide" :class="darkMode ? 'text-slate-200' : 'text-slate-700'">
            <span class="inline-flex items-center gap-2">
                <svg class="w-4 h-4 text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21.42 10.9a1 1 0 0 0 0-1.84L12.83 5.2a2 2 0 0 0-1.66 0L2.6 9.1a1 1 0 0 0 0 1.83l8.57 3.9a2 2 0 0 0 1.66 0Z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/>
                </svg>
                სკოლა
            </span>
        </label>

        <label class="inline-flex items-center gap-2.5 cursor-pointer select-none self-start sm:self-auto">
            <input type="checkbox" wire:model.live="custom_school_times" class="sr-only" aria-label="დრო დღეების მიხედვით">
            <span class="vp-toggle-track"></span>
            <span class="text-xs font-semibold" :class="darkMode ? 'text-slate-200' : 'text-slate-700'">
                დრო დღეების მიხედვით
            </span>
        </label>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach($days as $n => $label)
            @php $isOn = in_array((int) $n, $selectedDays, true); @endphp
            <label class="cursor-pointer select-none">
                <input type="checkbox" value="{{ $n }}" wire:model.live="school_days" class="sr-only">
                <span class="vp-day-pill {{ $isOn ? 'is-on' : '' }}"
                      @if(! $isOn)
                          :class="darkMode ? 'bg-slate-900 text-slate-200 border-slate-700 hover:border-slate-500' : 'bg-white text-slate-700 border-slate-300 hover:border-slate-400'"
                      @endif>
                    {{ $shortDays[$n] ?? $label }}
                </span>
            </label>
        @endforeach
    </div>

    @if(! $custom_school_times)
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <span class="text-[11px] font-medium block mb-1" :class="darkMode ? 'text-slate-300' : 'text-slate-600'">იწყება</span>
                <input type="time" wire:model="school_start_time" class="{{ $in }}" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
            </div>
            <div>
                <span class="text-[11px] font-medium block mb-1" :class="darkMode ? 'text-slate-300' : 'text-slate-600'">მთავრდება</span>
                <input type="time" wire:model="school_end_time" class="{{ $in }}" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
            </div>
        </div>
    @else
        <div class="space-y-2">
            @if(count($sortedDays) === 0)
                <p class="text-xs rounded-xl p-3 border" :class="darkMode ? 'bg-slate-900/80 border-slate-800 text-slate-300' : 'bg-slate-50 border-slate-200 text-slate-600'">
                    მონიშნე დღეები, რომ თითოეულისთვის დრო მიუთითო.
                </p>
            @else
                @foreach($sortedDays as $dNum)
                    <div wire:key="school-day-{{ $dNum }}" class="grid grid-cols-12 items-center gap-2 p-2.5 rounded-xl border"
                         :class="darkMode ? 'bg-slate-900/70 border-slate-800' : 'bg-slate-50 border-slate-200'">
                        <span class="col-span-4 text-xs font-semibold" :class="darkMode ? 'text-slate-100' : 'text-slate-800'">{{ $days[$dNum] ?? $dNum }}</span>
                        <div class="col-span-4">
                            <input type="time" wire:model="school_day_times.{{ $dNum }}.start" class="{{ $in }}" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                        </div>
                        <div class="col-span-4">
                            <input type="time" wire:model="school_day_times.{{ $dNum }}.end" class="{{ $in }}" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                        </div>
                    </div>
                @endforeach
            @endif
        </div>
    @endif
</div>

{{-- წრეები / ჰობი --}}
<div class="border-t pt-4" :class="darkMode ? 'border-slate-800' : 'border-slate-100'">
    <div class="flex items-center justify-between mb-3">
        <label class="inline-flex items-center gap-3 cursor-pointer select-none">
            <input type="checkbox" wire:model.live="has_activity" class="sr-only" aria-label="გაქვს წრე ან ჰობი?">
            <span class="vp-toggle-track"></span>
            <span class="text-xs font-bold tracking-wide" :class="darkMode ? 'text-slate-200' : 'text-slate-700'">
                <span class="inline-flex items-center gap-2">
                    <svg class="w-4 h-4 text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>
                    </svg>
                    წრეები / ჰობი <span class="font-normal opacity-75"></span>
                </span>
            </span>
        </label>
        @if($has_activity)
            <button type="button" wire:click="addActivityInput" class="text-xs font-semibold" :class="darkMode ? 'text-indigo-400 hover:text-indigo-300' : 'text-indigo-600 hover:text-indigo-500'">+ დამატება</button>
        @endif
    </div>

    @if($has_activity)
        <div class="space-y-3">
            @foreach($activities as $i => $act)
                @php $actSlots = $act['schedule'] ?? []; @endphp
                <div wire:key="act-{{ $i }}" class="p-3 rounded-xl border space-y-2" :class="darkMode ? 'bg-slate-900/70 border-slate-800' : 'bg-slate-50 border-slate-200'">
                    <div class="flex items-center gap-2">
                        <input type="text" wire:model="activities.{{ $i }}.name" placeholder="მაგ: გიტარა, ცურვა..." class="flex-1 {{ $in }}" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                        @if(count($activities) > 1)
                            <button type="button" wire:click="removeActivityInput({{ $i }})" class="text-rose-500 font-bold px-2 text-lg">&times;</button>
                        @endif
                    </div>
                    @foreach($actSlots as $j => $slot)
                        <div wire:key="act-{{ $i }}-{{ $j }}" class="flex flex-wrap items-center gap-1.5">
                            <select wire:model="activities.{{ $i }}.schedule.{{ $j }}.day" class="{{ $in }} !w-auto" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                                @foreach($days as $n => $label)
                                    <option value="{{ $n }}">{{ $shortDays[$n] ?? $label }}</option>
                                @endforeach
                            </select>
                            <input type="time" wire:model="activities.{{ $i }}.schedule.{{ $j }}.start" class="{{ $in }} !w-auto flex-1 min-w-[6.5rem]" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                            <span class="text-xs font-semibold" :class="darkMode ? 'text-slate-300' : 'text-slate-600'">–</span>
                            <input type="time" wire:model="activities.{{ $i }}.schedule.{{ $j }}.end" class="{{ $in }} !w-auto flex-1 min-w-[6.5rem]" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                            @if(count($actSlots) > 1)
                                <button type="button" wire:click="removeSlot('activities', {{ $i }}, {{ $j }})" class="text-rose-500 font-bold px-1">&times;</button>
                            @endif
                        </div>
                    @endforeach
                    <button type="button" wire:click="addSlot('activities', {{ $i }})" class="text-[11px] font-semibold" :class="darkMode ? 'text-indigo-400 hover:text-indigo-300' : 'text-indigo-600 hover:text-indigo-500'">+ კიდევ ერთი დღე</button>
                </div>
            @endforeach
        </div>
    @endif
</div>

{{-- რეპეტიტორები --}}
<div class="border-t pt-4" :class="darkMode ? 'border-slate-800' : 'border-slate-100'">
    <div class="flex items-center justify-between mb-3">
        <label class="inline-flex items-center gap-3 cursor-pointer select-none">
            <input type="checkbox" wire:model.live="has_tutor" class="sr-only" aria-label="გყავს რეპეტიტორი?">
            <span class="vp-toggle-track"></span>
            <span class="text-xs font-bold tracking-wide" :class="darkMode ? 'text-slate-200' : 'text-slate-700'">
                <span class="inline-flex items-center gap-2">
                    <svg class="w-4 h-4 text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M2 3h20"/><path d="M21 3v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V3"/><path d="m7 21 5-5 5 5"/>
                    </svg>
                    გყავს რეპეტიტორი?
                </span>
            </span>
        </label>
        @if($has_tutor)
            <button type="button" wire:click="addTutorInput" class="text-xs font-semibold" :class="darkMode ? 'text-indigo-400 hover:text-indigo-300' : 'text-indigo-600 hover:text-indigo-500'">+ დამატება</button>
        @endif
    </div>
    @if($has_tutor)
        <div class="space-y-3">
            @foreach($tutors as $i => $tutor)
                @php $tutorSlots = $tutor['schedule'] ?? []; @endphp
                <div wire:key="tut-{{ $i }}" class="p-3 rounded-xl border space-y-2" :class="darkMode ? 'bg-slate-900/70 border-slate-800' : 'bg-slate-50 border-slate-200'">
                    <div class="flex items-center gap-2">
                        <input type="text" wire:model="tutors.{{ $i }}.subject" placeholder="საგანი (მაგ: მათემატიკა)" class="flex-1 {{ $in }}" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                        @if(count($tutors) > 1)
                            <button type="button" wire:click="removeTutorInput({{ $i }})" class="text-rose-500 font-bold px-2 text-lg">&times;</button>
                        @endif
                    </div>
                    @foreach($tutorSlots as $j => $slot)
                        <div wire:key="tut-{{ $i }}-{{ $j }}" class="flex flex-wrap items-center gap-1.5">
                            <select wire:model="tutors.{{ $i }}.schedule.{{ $j }}.day" class="{{ $in }} !w-auto" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                                @foreach($days as $n => $label)
                                    <option value="{{ $n }}">{{ $shortDays[$n] ?? $label }}</option>
                                @endforeach
                            </select>
                            <input type="time" wire:model="tutors.{{ $i }}.schedule.{{ $j }}.start" class="{{ $in }} !w-auto flex-1 min-w-[6.5rem]" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                            <span class="text-xs font-semibold" :class="darkMode ? 'text-slate-300' : 'text-slate-600'">–</span>
                            <input type="time" wire:model="tutors.{{ $i }}.schedule.{{ $j }}.end" class="{{ $in }} !w-auto flex-1 min-w-[6.5rem]" :class="darkMode ? 'vp-field-dark' : 'vp-field-light'">
                            @if(count($tutorSlots) > 1)
                                <button type="button" wire:click="removeSlot('tutors', {{ $i }}, {{ $j }})" class="text-rose-500 font-bold px-1">&times;</button>
                            @endif
                        </div>
                    @endforeach
                    <button type="button" wire:click="addSlot('tutors', {{ $i }})" class="text-[11px] font-semibold" :class="darkMode ? 'text-indigo-400 hover:text-indigo-300' : 'text-indigo-600 hover:text-indigo-500'">+ კიდევ ერთი დღე</button>
                </div>
            @endforeach
        </div>
    @endif
</div>

@if ($errors->any())
    <div class="vp-err flex items-start gap-3 rounded-2xl p-4 text-sm transition-colors border mt-4"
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