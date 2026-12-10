@if($events->isNotEmpty())
    <section aria-labelledby="today-events-heading" class="border-b border-slate-200 bg-slate-100/80 py-10 sm:py-14">
        <div class="container">
            <div class="mx-auto max-w-5xl">
                <div class="mb-5 flex items-center gap-3 sm:mb-7">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary" aria-hidden="true">
                        <i class="fa-light fa-calendar-day text-xl"></i>
                    </span>
                    <h2 id="today-events-heading" class="text-2xl font-black tracking-tight text-slate-900 sm:text-4xl">
                        {{ __('general.home_today.title') }}
                    </h2>
                </div>

                <ol class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm divide-y divide-slate-200">
                    @foreach($events as $event)
                        @php
                            [$icon, $labelClass] = match ($event['type']) {
                                'training' => ['fa-basketball', 'bg-blue-50 text-blue-800'],
                                'match' => ['fa-trophy', 'bg-rose-50 text-rose-800'],
                                default => ['fa-users', 'bg-violet-50 text-violet-800'],
                            };
                        @endphp
                        <li class="grid min-w-0 grid-cols-[auto_minmax(0,1fr)] items-start gap-x-4 gap-y-3 px-4 py-4 sm:px-6 sm:py-5 lg:grid-cols-[5.25rem_minmax(0,1fr)_auto] lg:items-center lg:gap-x-6">
                            <time datetime="{{ $event['starts_at']->toIso8601String() }}" class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-center text-base font-bold tabular-nums text-slate-800 sm:text-lg">
                                {{ $event['starts_at']->format('H:i') }}
                            </time>
                            <div class="min-w-0">
                                <p class="mb-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold text-slate-600">
                                    <span class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-bold {{ $labelClass }}">
                                        <i class="fa-light {{ $icon }}" aria-hidden="true"></i>
                                        {{ $event['type_label'] }}
                                    </span>
                                    <span class="min-w-0 break-words">{{ $event['teams'] }}</span>
                                </p>
                                <h3 class="mt-0.5 break-words text-base font-bold leading-snug text-slate-900 sm:text-xl">{{ $event['title'] }}</h3>
                            </div>
                            @if($event['attendance'])
                                <div class="col-span-2 flex flex-wrap items-center gap-x-4 gap-y-2 lg:col-span-1 lg:justify-end">
                                    <ul aria-label="{{ __('general.home_today.attendance') }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm font-medium text-slate-700">
                                        @foreach($event['attendance'] as $status => $count)
                                            <li class="whitespace-nowrap">
                                                @unless($loop->first)<span class="mr-2 text-slate-400" aria-hidden="true">·</span>@endunless
                                                {{ __('general.home_today.'.$status) }} <strong class="tabular-nums text-slate-950">{{ $count }}</strong>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <a href="{{ $event['attendance_url'] }}" aria-label="{{ __('general.home_today.action') }} · {{ $event['title'] }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-bold text-slate-900 transition-colors hover:border-primary hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                                        {{ __('general.home_today.action') }}
                                        <i class="fa-light fa-arrow-right text-xs" aria-hidden="true"></i>
                                    </a>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>
@endif
