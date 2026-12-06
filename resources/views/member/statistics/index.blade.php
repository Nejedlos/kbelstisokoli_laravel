@extends('layouts.member', [
    'title' => __('attendance_statistics.title'),
    'subtitle' => __('attendance_statistics.subtitle'),
    'showActiveTeamBadge' => false,
])

@section('content')
    @php
        $counts = [
            'attended' => ['fa-check', 'bg-emerald-100 text-emerald-800'],
            'absent' => ['fa-xmark', 'bg-rose-100 text-rose-800'],
            'excused' => ['fa-clock', 'bg-amber-100 text-amber-900'],
            'imported' => ['fa-basketball', 'bg-sky-100 text-sky-900'],
        ];
        $series = [
            'personal' => ['attendance_statistics.my_rate', 'bg-primary-700'],
            'team' => [$selectedTeam ? 'attendance_statistics.team_rate' : 'attendance_statistics.club_rate', 'bg-sky-700'],
        ];
        $chartTicks = [100, 75, 50, 25, 0];
        $manualRecordCount = $personal['attended'] + $personal['absent'] + $personal['excused'];
        $hasMonthlyData = collect($months)->contains(
            fn ($month) => $month['personal']['rate'] !== null || $month['team']['rate'] !== null
        );
    @endphp

    <div class="space-y-6 sm:space-y-8">
        <form action="{{ route('member.statistics.index') }}" method="GET"
              class="grid items-end gap-4 rounded-3xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-[minmax(0,0.7fr)_minmax(0,1.3fr)_auto] sm:p-5">
            <div class="min-w-0">
                <label for="attendance-stats-season" class="mb-1.5 block text-sm font-bold text-secondary">
                    {{ __('attendance_statistics.season') }}
                </label>
                <select id="attendance-stats-season" name="season"
                        class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5 text-sm font-semibold text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    @foreach($periods as $value => $label)
                        <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label for="attendance-stats-team" class="mb-1.5 block text-sm font-bold text-secondary">
                    {{ __('attendance_statistics.team') }}
                </label>
                <select id="attendance-stats-team" name="team"
                        class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5 text-sm font-semibold text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    <option value="" @selected($selectedTeam === null)>{{ __('attendance_statistics.all_teams') }}</option>
                    @foreach($availableTeams as $availableTeam)
                        <option value="{{ $availableTeam->id }}" @selected($selectedTeam?->id === $availableTeam->id)>{{ $availableTeam->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit"
                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-primary-700 px-5 py-2.5 text-sm font-bold text-white transition-colors hover:bg-primary-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                <i class="fa-light fa-filter" aria-hidden="true"></i>
                {{ __('attendance_statistics.apply_filters') }}
            </button>
        </form>

        @include('member.statistics.partials.attendance-club')

        <section aria-labelledby="attendance-personal-title" class="space-y-3">
            <h2 id="attendance-personal-title" class="text-xl font-black tracking-tight text-secondary">
                {{ __('attendance_statistics.personal') }}
            </h2>
            <div class="grid min-w-0 gap-3 xl:grid-cols-3">
                <dl class="rounded-3xl border border-slate-700 bg-secondary p-5 text-white sm:p-6">
                    <dt class="text-sm font-bold text-slate-200">{{ __('attendance_statistics.personal_rate') }}</dt>
                    <dd class="mt-2 text-4xl font-black tracking-tight tabular-nums sm:text-5xl">
                        @if($personal['rate'] !== null)
                            {{ __('attendance_statistics.percent', ['rate' => $personal['rate']]) }}
                        @else
                            <span aria-hidden="true">—</span>
                            <span class="sr-only">{{ __('attendance_statistics.no_rate') }}</span>
                        @endif
                    </dd>
                    <dd class="mt-3 text-sm text-slate-200">
                        @if($manualRecordCount > 0)
                            {{ __('attendance_statistics.manual_records', ['count' => $manualRecordCount]) }}
                        @else
                            {{ __('attendance_statistics.no_manual_records') }}
                        @endif
                    </dd>
                </dl>
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:col-span-2">
                    @foreach($counts as $key => [$icon, $color])
                        <div class="flex min-w-0 flex-col items-start rounded-3xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                            <div class="mb-3 inline-flex size-9 items-center justify-center rounded-full {{ $color }}">
                                <i class="fa-light {{ $icon }}" aria-hidden="true"></i>
                            </div>
                            <dt class="text-sm font-semibold leading-snug text-slate-600">{{ __("attendance_statistics.counts.$key") }}</dt>
                            <dd class="mt-auto pt-1.5 text-3xl font-black text-secondary tabular-nums">{{ $personal[$key] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        <section aria-labelledby="attendance-monthly-title" class="card min-w-0 rounded-3xl">
            <div class="p-5 sm:p-6">
                <h2 id="attendance-monthly-title" class="text-xl font-black tracking-tight text-secondary">
                    {{ __('attendance_statistics.monthly') }}
                </h2>

                @if($hasMonthlyData)
                    <div class="mt-3 flex flex-wrap gap-x-5 gap-y-2" aria-hidden="true">
                        @foreach($series as [$label, $color])
                            <span class="inline-flex items-center gap-2 text-sm font-semibold text-slate-700">
                                <span class="size-3 rounded-sm {{ $color }}"></span>
                                {{ __($label) }}
                            </span>
                        @endforeach
                        <span class="inline-flex items-center gap-2 text-sm text-slate-600">
                            <span class="h-0.5 w-3 rounded-sm bg-slate-300"></span>
                            {{ __('attendance_statistics.no_rate') }}
                        </span>
                    </div>

                    <div class="mt-5 grid min-w-0 grid-cols-[auto_minmax(0,1fr)] items-start gap-2 sm:gap-3">
                        <div class="flex h-40 flex-col justify-between text-right text-xs font-medium text-slate-600 tabular-nums sm:h-48" aria-hidden="true">
                            @foreach($chartTicks as $tick)
                                <span>{{ __('attendance_statistics.percent', ['rate' => $tick]) }}</span>
                            @endforeach
                        </div>
                        <div tabindex="0" role="region" aria-labelledby="attendance-monthly-title"
                             class="min-w-0 overflow-x-auto pb-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                            <div class="relative w-max min-w-full" aria-hidden="true">
                                <div class="pointer-events-none absolute inset-x-0 top-0 flex h-40 flex-col justify-between sm:h-48">
                                    @foreach($chartTicks as $tick)
                                        <div class="border-t border-slate-200"></div>
                                    @endforeach
                                </div>
                                <div class="relative flex">
                                    @foreach($months as $month)
                                        <div class="min-w-10 flex-1 text-center sm:min-w-12">
                                            <div class="flex h-40 items-end justify-center gap-0.5 sm:h-48 sm:gap-1">
                                                @foreach($series as $key => [$label, $color])
                                                    @php
                                                        $rate = $month[$key]['rate'];
                                                        $rateLabel = $rate === null
                                                            ? __('attendance_statistics.no_rate')
                                                            : __('attendance_statistics.percent', ['rate' => $rate]);
                                                    @endphp
                                                    <span title="{{ $month['label'] }} · {{ __($label) }} · {{ $rateLabel }}"
                                                          class="inline-block w-3 rounded-t-sm sm:w-4 {{ $rate === null ? 'bg-slate-300' : 'min-h-0.5 '.$color }}"
                                                          style="height: {{ $rate === null ? '0.125rem' : (int) $rate.'%' }}"></span>
                                                @endforeach
                                            </div>
                                            <div class="pt-2 text-xs font-semibold text-slate-600">{{ $month['label'] }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <details class="mt-3 rounded-xl border border-slate-200 bg-slate-50">
                        <summary class="cursor-pointer rounded-xl px-4 py-2.5 text-sm font-bold text-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                            {{ __('attendance_statistics.chart_values') }}
                        </summary>
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">{{ __('attendance_statistics.monthly') }}</caption>
                            <thead class="border-y border-slate-200 bg-white text-slate-700">
                                <tr>
                                    <th scope="col" class="px-3 py-2 sm:px-4">{{ __('attendance_statistics.month') }}</th>
                                    @foreach($series as [$label])
                                        <th scope="col" class="px-3 py-2 text-right sm:px-4">{{ __($label) }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 text-slate-700">
                                @foreach($months as $month)
                                    <tr>
                                        <th scope="row" class="px-3 py-2 font-semibold sm:px-4">{{ $month['label'] }}</th>
                                        @foreach(array_keys($series) as $key)
                                            <td class="px-3 py-2 text-right tabular-nums sm:px-4">
                                                @include('member.statistics.partials.attendance-rate', ['rate' => $month[$key]['rate']])
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                @else
                    <p class="mt-3 rounded-2xl bg-slate-50 px-4 py-4 text-sm leading-relaxed text-slate-600">
                        {{ __('attendance_statistics.no_monthly_data') }}
                    </p>
                @endif
            </div>
            <div class="space-y-1.5 border-t border-slate-200 bg-slate-50/80 px-5 py-4 text-sm leading-relaxed text-slate-600 sm:px-6">
                <p>{{ __('attendance_statistics.method') }}</p>
                <p>{{ __('attendance_statistics.import_method') }}</p>
            </div>
        </section>

        <details class="card min-w-0 rounded-3xl">
            <summary id="attendance-teams-title" class="cursor-pointer rounded-3xl p-5 text-lg font-black tracking-tight text-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:px-6">
                {{ __('attendance_statistics.team_summary') }}
            </summary>

            @if(count($teams) > 0)
                <div tabindex="0" role="region" aria-labelledby="attendance-teams-title"
                     class="overflow-x-auto focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary">
                    <table class="min-w-full text-left text-sm">
                        <caption class="sr-only">{{ __('attendance_statistics.team_summary') }}</caption>
                        <thead class="border-y border-slate-200 bg-slate-50 text-slate-700">
                            <tr>
                                <th scope="col" class="px-5 py-3 sm:px-6">{{ __('attendance_statistics.team') }}</th>
                                <th scope="col" class="px-3 py-3 text-right">{{ __('attendance_statistics.personal_rate') }}</th>
                                @foreach(array_keys($counts) as $key)
                                    <th scope="col" class="px-3 py-3 text-right last:pr-5 sm:last:pr-6">{{ __("attendance_statistics.counts.$key") }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($teams as $teamTotals)
                                <tr>
                                    <th scope="row" class="px-5 py-3.5 font-bold text-secondary sm:px-6">{{ $teamTotals['name'] }}</th>
                                    <td class="px-3 py-3.5 text-right font-bold text-secondary tabular-nums">
                                        @include('member.statistics.partials.attendance-rate', ['rate' => $teamTotals['rate']])
                                        @if($teamTotals['rate'] !== null)
                                            <div aria-hidden="true" class="mt-1.5 ml-auto h-1.5 w-16 overflow-hidden rounded-full bg-sky-100 sm:w-20">
                                                <div class="h-full rounded-full bg-sky-700" style="width: {{ $teamTotals['rate'] }}%"></div>
                                            </div>
                                        @endif
                                    </td>
                                    @foreach(array_keys($counts) as $key)
                                        <td class="px-3 py-3.5 text-right text-slate-700 tabular-nums last:pr-5 sm:last:pr-6">{{ $teamTotals[$key] }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="border-t border-slate-200 px-5 py-4 text-sm leading-relaxed text-slate-600 sm:px-6">
                    {{ __('attendance_statistics.no_teams') }}
                </p>
            @endif
        </details>

        <section id="attendance-history" aria-labelledby="attendance-history-title" class="card min-w-0 rounded-3xl">
            <h2 id="attendance-history-title" class="p-5 text-xl font-black tracking-tight text-secondary sm:px-6">
                {{ __('attendance_statistics.history') }}
            </h2>
            @if($history->isNotEmpty())
                <ul role="list" class="divide-y divide-slate-100 border-t border-slate-200">
                    @foreach($history as $record)
                        <li class="flex flex-col gap-2 px-5 py-4 sm:grid sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:gap-4 sm:px-6">
                            <div class="min-w-0">
                                <p class="font-bold wrap-break-word text-secondary">{{ $record['name'] }}</p>
                                <span class="text-sm text-slate-600">{{ __("attendance_statistics.kinds.{$record['kind']}") }}</span>
                                <span aria-hidden="true" class="mx-1.5 text-slate-400">·</span>
                                <time class="text-sm text-slate-600 tabular-nums" datetime="{{ $record['date']->toDateString() }}">
                                    {{ $record['date']->locale(app()->getLocale())->isoFormat('LL') }}
                                </time>
                            </div>
                            <div class="flex flex-wrap gap-2 sm:justify-end">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold {{ $counts[$record['status']][1] }}">
                                    <i class="fa-light {{ $counts[$record['status']][0] }}" aria-hidden="true"></i>
                                    {{ __("attendance_statistics.statuses.{$record['status']}") }}
                                </span>
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $record['source'] === 'imported' ? 'bg-sky-100 text-sky-900' : 'bg-slate-100 text-slate-700' }}">
                                    <i class="fa-light {{ $record['source'] === 'imported' ? 'fa-basketball' : 'fa-clipboard-check' }}" aria-hidden="true"></i>
                                    {{ __("attendance_statistics.sources.{$record['source']}") }}
                                </span>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if($history->hasPages())
                    <div class="border-t border-slate-200 p-5 sm:px-6">
                        {{ $history->appends(['season' => $period, 'team' => $selectedTeam?->id])->fragment('attendance-history')->links() }}
                    </div>
                @endif
            @else
                <p class="border-t border-slate-200 px-5 py-4 text-sm leading-relaxed text-slate-600 sm:px-6">
                    {{ __('attendance_statistics.no_history') }}
                </p>
            @endif
        </section>

        <nav aria-labelledby="attendance-other-title" class="space-y-3">
            <h2 id="attendance-other-title" class="text-xl font-black tracking-tight text-secondary">
                {{ __('attendance_statistics.other_statistics') }}
            </h2>
            <ul role="list" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach([
                    ['nav.my_statistics', 'member.statistics.me', 'fa-chart-bar'],
                    ['nav.players_statistics', 'member.statistics.players', 'fa-users'],
                    ['nav.matches_statistics', 'member.statistics.matches', 'fa-trophy'],
                    ['nav.competition_standings', 'member.statistics.standings', 'fa-list-ol'],
                ] as [$label, $route, $icon])
                    <li>
                        <a href="{{ route($route) }}" class="group flex h-full items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3.5 text-sm font-bold text-secondary transition-colors hover:border-primary-300 hover:text-primary-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                            <i class="fa-light {{ $icon }} shrink-0 text-primary-700" aria-hidden="true"></i>
                            <span>{{ __($label) }}</span>
                            <i class="fa-light fa-arrow-right ml-auto shrink-0 text-slate-500 group-hover:text-primary-700" aria-hidden="true"></i>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    </div>
@endsection
