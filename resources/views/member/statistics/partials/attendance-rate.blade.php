@if($rate !== null)
    {{ __('attendance_statistics.percent', ['rate' => $rate]) }}
@else
    <span aria-hidden="true" title="{{ __('attendance_statistics.no_rate') }}">—</span>
    <span class="sr-only">{{ __('attendance_statistics.no_rate') }}</span>
@endif
