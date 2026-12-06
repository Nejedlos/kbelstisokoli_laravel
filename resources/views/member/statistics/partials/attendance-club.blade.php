@php
    $clubTotals = $club['totals'];
    $leaderScale = max([1, ...array_column($club['leaders'], 'total')]);
    $teamScale = max([1, ...array_column($club['teams'], 'total')]);
    $clubTeams = collect($club['teams']);
    $defaultTeamId = $clubTeams->first(fn ($team) => $team['leaders'] !== [])['id'] ?? null;
    $selectedClubTeam = $selectedTeam === null
        ? null
        : $clubTeams->firstWhere('id', $selectedTeam->id);
    $activityIcons = [
        'training' => 'fa-stopwatch',
        'match' => 'fa-basketball',
        'event' => 'fa-people-group',
    ];
    $rankColors = [
        1 => 'bg-amber-100 text-amber-900',
        2 => 'bg-slate-200 text-slate-800',
        3 => 'bg-orange-100 text-orange-900',
    ];
@endphp

<section aria-labelledby="attendance-club-title" class="min-w-0 space-y-4 sm:space-y-5">
    <header class="rounded-3xl bg-linear-to-br from-secondary via-slate-900 to-primary-950 p-5 text-white shadow-lg shadow-slate-900/10 sm:p-7 lg:p-8">
        <div class="grid gap-5 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)] lg:items-end lg:gap-8">
            <div class="min-w-0">
                <h2 id="attendance-club-title" class="text-xl font-black tracking-tight sm:text-2xl">
                    {{ __('attendance_club.title') }}
                </h2>
                @if($selectedTeam !== null)
                    <p class="mt-1 wrap-break-word text-sm font-semibold text-slate-200">{{ $selectedTeam->name }}</p>
                @endif
                <dl class="mt-4">
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <dt class="order-2 text-sm font-bold text-slate-200 sm:text-base">{{ __('attendance_club.confirmed') }}</dt>
                        <dd class="order-1 text-5xl leading-none font-black tracking-tight text-white tabular-nums sm:text-6xl">
                            {{ $clubTotals['total'] }}
                        </dd>
                    </div>
                </dl>
                <dl class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-xs font-semibold text-slate-200 sm:text-sm">
                    <div class="flex items-center gap-1.5">
                        <dt class="flex items-center gap-1.5">
                            <span class="size-2.5 rounded-xs bg-primary-400" aria-hidden="true"></span>
                            {{ __('attendance_club.club_records') }}
                        </dt>
                        <dd class="font-black text-white tabular-nums">{{ $clubTotals['attended'] }}</dd>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <dt class="flex items-center gap-1.5">
                            <span class="size-2.5 rounded-xs bg-sky-400" aria-hidden="true"></span>
                            {{ __('attendance_club.import_records') }}
                        </dt>
                        <dd class="font-black text-white tabular-nums">{{ $clubTotals['imported'] }}</dd>
                    </div>
                </dl>
            </div>

            <dl class="grid grid-cols-2 gap-2 min-[430px]:grid-cols-3 sm:gap-3">
                <div class="flex flex-col justify-end rounded-2xl border border-white/15 bg-white/10 p-3 sm:p-4">
                    <dt class="text-xs font-semibold text-slate-100 sm:text-sm">{{ __('attendance_club.events') }}</dt>
                    <dd class="order-first mb-1 text-3xl font-black tabular-nums">{{ $clubTotals['events'] }}</dd>
                </div>
                <div class="flex flex-col justify-end rounded-2xl border border-white/15 bg-white/10 p-3 sm:p-4">
                    <dt class="text-xs font-semibold text-slate-100 sm:text-sm">{{ __('attendance_club.players') }}</dt>
                    <dd class="order-first mb-1 text-3xl font-black tabular-nums">{{ $clubTotals['players'] }}</dd>
                </div>
                <div class="col-span-2 flex flex-col justify-end rounded-2xl border border-white/15 bg-white/10 p-3 min-[430px]:col-span-1 sm:p-4">
                    @if($selectedClubTeam !== null)
                        <dt class="text-xs font-semibold text-slate-100 sm:text-sm">{{ __('attendance_club.team_rate') }}</dt>
                        <dd class="order-first mb-1 text-3xl font-black tabular-nums">
                            @include('member.statistics.partials.attendance-rate', ['rate' => $selectedClubTeam['rate']])
                        </dd>
                    @else
                        <dt class="text-xs font-semibold text-slate-100 sm:text-sm">{{ __('attendance_club.teams') }}</dt>
                        <dd class="order-first mb-1 text-3xl font-black tabular-nums">{{ count($club['teams']) }}</dd>
                    @endif
                </div>
            </dl>
        </div>
    </header>

    <div class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,0.75fr)] lg:items-start sm:gap-5">
        <section aria-labelledby="attendance-club-leaders-title" class="min-w-0 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <h3 id="attendance-club-leaders-title" class="text-xl font-black tracking-tight text-secondary">
                {{ $selectedTeam === null ? __('attendance_club.club_leaders') : __('attendance_club.team_leaders', ['team' => $selectedTeam->name]) }}
            </h3>
            @if($club['leaders'] !== [])
                <ol role="list" class="mt-2 divide-y divide-slate-100">
                    @foreach($club['leaders'] as $leader)
                        <li class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-2.5 py-3 last:pb-0 sm:gap-x-3">
                            <span class="mt-0.5 grid size-8 place-items-center rounded-lg text-sm font-black tabular-nums {{ $rankColors[$leader['rank']] ?? 'bg-slate-100 text-slate-700' }}">
                                <span aria-hidden="true">{{ $leader['rank'] }}</span>
                                <span class="sr-only">{{ __('attendance_club.rank', ['rank' => $leader['rank']]) }}</span>
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <span class="wrap-break-word font-bold text-secondary">{{ $leader['name'] }}</span>
                                    @if($selectedTeam === null)
                                        <span class="wrap-break-word text-xs font-semibold text-slate-600">{{ $leader['team'] }}</span>
                                    @endif
                                </div>
                                <div class="mt-2 flex h-2 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                                    <span class="bg-primary-600" style="width: {{ round(100 * $leader['attended'] / $leaderScale, 2) }}%"></span>
                                    <span class="bg-sky-600" style="width: {{ round(100 * $leader['imported'] / $leaderScale, 2) }}%"></span>
                                </div>
                                <p class="mt-1.5 text-xs text-slate-600 tabular-nums">
                                    {{ __('attendance_club.source_counts', ['attended' => $leader['attended'], 'imported' => $leader['imported']]) }}
                                </p>
                            </div>
                            <span class="text-right text-lg font-black text-secondary tabular-nums sm:text-xl">
                                <span aria-hidden="true">{{ $leader['total'] }}</span>
                                <span class="sr-only">{{ __('attendance_club.attendance_count', ['count' => $leader['total']]) }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            @else
                <p class="mt-3 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">{{ __('attendance_club.no_leaders') }}</p>
            @endif
        </section>

        <section aria-labelledby="attendance-activity-mix-title" class="min-w-0 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <h3 id="attendance-activity-mix-title" class="text-xl font-black tracking-tight text-secondary">
                {{ __('attendance_club.activity_mix') }}
            </h3>
            @if($clubTotals['total'] > 0)
                <ul role="list" class="mt-4 space-y-4">
                    @foreach($activityIcons as $kind => $icon)
                        @php
                            $activity = $club['activities'][$kind];
                            $activityShare = (int) round(100 * $activity['total'] / $clubTotals['total']);
                        @endphp
                        <li class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 rounded-2xl border border-slate-200/80 bg-slate-50 p-3 sm:p-4">
                            <span class="grid size-9 place-items-center rounded-xl bg-white text-secondary ring-1 ring-slate-200" aria-hidden="true">
                                <i class="fa-light {{ $icon }}"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-baseline justify-between gap-x-2">
                                    <span class="text-sm font-bold text-secondary">{{ __("attendance_club.activities.$kind") }}</span>
                                    <span class="text-lg font-black text-secondary tabular-nums">
                                        <span aria-hidden="true">{{ $activity['total'] }}</span>
                                        <span class="sr-only">{{ __('attendance_club.attendance_count', ['count' => $activity['total']]) }}</span>
                                    </span>
                                </div>
                                <div class="mt-2 flex h-2 overflow-hidden rounded-full bg-slate-200" aria-hidden="true">
                                    <span class="bg-primary-600" style="width: {{ round(100 * $activity['attended'] / $clubTotals['total'], 2) }}%"></span>
                                    <span class="bg-sky-600" style="width: {{ round(100 * $activity['imported'] / $clubTotals['total'], 2) }}%"></span>
                                </div>
                                <p class="mt-1.5 text-xs font-semibold text-slate-600 tabular-nums">
                                    {{ __('attendance_club.activity_share', ['percent' => $activityShare]) }}
                                </p>
                                <p class="mt-1 text-xs text-slate-600 tabular-nums">
                                    {{ __('attendance_club.source_counts', ['attended' => $activity['attended'], 'imported' => $activity['imported']]) }}
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-3 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">{{ __('attendance_club.no_activities') }}</p>
            @endif
        </section>
    </div>

    @if($selectedTeam === null)
        <section aria-labelledby="attendance-club-teams-title" class="min-w-0 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <h3 id="attendance-club-teams-title" class="text-xl font-black tracking-tight text-secondary">
                {{ __('attendance_club.team_comparison') }}
            </h3>
            @if($club['teams'] !== [])
                <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ __('attendance_club.team_comparison_hint') }}</p>
                <div class="mt-4 space-y-2">
                    @foreach($club['teams'] as $clubTeam)
                        <details class="group min-w-0 rounded-2xl border border-slate-200 bg-slate-50 open:border-slate-300 open:bg-white" @if($clubTeam['id'] === $defaultTeamId) open @endif>
                            <summary class="grid cursor-pointer list-none grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-2.5 rounded-2xl p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:gap-x-4 sm:p-4 [&::-webkit-details-marker]:hidden">
                                <span class="grid size-8 place-items-center rounded-lg bg-white text-secondary ring-1 ring-slate-200" aria-hidden="true">
                                    <i class="fa-light fa-chevron-down text-xs transition-transform group-open:rotate-180 motion-reduce:transition-none"></i>
                                </span>
                                <span class="min-w-0">
                                    <span class="block wrap-break-word font-bold text-secondary">{{ $clubTeam['name'] }}</span>
                                    <span class="mt-2 flex h-2 overflow-hidden rounded-full bg-slate-200" aria-hidden="true">
                                        <span class="bg-primary-600" style="width: {{ round(100 * $clubTeam['attended'] / $teamScale, 2) }}%"></span>
                                        <span class="bg-sky-600" style="width: {{ round(100 * $clubTeam['imported'] / $teamScale, 2) }}%"></span>
                                    </span>
                                    <span class="mt-1.5 block text-xs text-slate-600 tabular-nums">
                                        {{ __('attendance_club.source_counts', ['attended' => $clubTeam['attended'], 'imported' => $clubTeam['imported']]) }}
                                    </span>
                                </span>
                                <span class="text-right text-lg font-black text-secondary tabular-nums sm:text-xl">
                                    <span aria-hidden="true">{{ $clubTeam['total'] }}</span>
                                    <span class="sr-only">{{ __('attendance_club.attendance_count', ['count' => $clubTeam['total']]) }}</span>
                                </span>
                            </summary>
                            <div class="rounded-b-2xl border-t border-slate-200 px-3 py-3 sm:px-4">
                                <h4 class="text-sm font-bold text-secondary">{{ __('attendance_club.team_leaders', ['team' => $clubTeam['name']]) }}</h4>
                                @if($clubTeam['leaders'] !== [])
                                    <ol role="list" class="mt-1 divide-y divide-slate-100">
                                        @foreach($clubTeam['leaders'] as $leader)
                                            <li class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-2.5 py-2.5 last:pb-0 sm:gap-3">
                                                <span class="grid size-7 place-items-center rounded-lg text-xs font-black tabular-nums {{ $rankColors[$leader['rank']] ?? 'bg-slate-100 text-slate-700' }}">
                                                    <span aria-hidden="true">{{ $leader['rank'] }}</span>
                                                    <span class="sr-only">{{ __('attendance_club.rank', ['rank' => $leader['rank']]) }}</span>
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="wrap-break-word text-sm font-bold text-secondary">{{ $leader['name'] }}</p>
                                                    <p class="mt-0.5 text-xs text-slate-600 tabular-nums">
                                                        {{ __('attendance_club.source_counts', ['attended' => $leader['attended'], 'imported' => $leader['imported']]) }}
                                                    </p>
                                                </div>
                                                <span class="text-base font-black text-secondary tabular-nums">
                                                    <span aria-hidden="true">{{ $leader['total'] }}</span>
                                                    <span class="sr-only">{{ __('attendance_club.attendance_count', ['count' => $leader['total']]) }}</span>
                                                </span>
                                            </li>
                                        @endforeach
                                    </ol>
                                @else
                                    <p class="mt-2 text-sm text-slate-600">{{ __('attendance_club.no_leaders') }}</p>
                                @endif
                            </div>
                        </details>
                    @endforeach
                </div>
            @else
                <p class="mt-3 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">{{ __('attendance_club.no_teams') }}</p>
            @endif
        </section>
    @endif

    <div class="space-y-1 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm leading-relaxed text-slate-600 sm:px-5">
        <p>{{ __('attendance_club.ranking_basis') }}</p>
        <p>{{ __('attendance_club.source_basis') }}</p>
    </div>
</section>
