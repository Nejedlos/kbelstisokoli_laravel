<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\BasketballMatch;
use App\Models\MatchPrediction;
use App\Services\Attendance\AttendanceStatisticsService;
use App\Services\Member\MemberContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StatisticsController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, AttendanceStatisticsService $attendance): View
    {
        $filters = $request->validate([
            'season' => ['nullable', 'string', 'regex:/^\d{4}\/\d{4}$/'],
            'team' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return view('member.statistics.index', $attendance->report(
            $request->user(),
            $filters['season'] ?? null,
            isset($filters['team']) ? (int) $filters['team'] : null,
            (int) ($filters['page'] ?? 1),
        ));
    }

    /**
     * Display my statistics.
     */
    public function me(Request $request): View
    {
        $activeTeamId = app(MemberContext::class)->getActiveTeamId();

        return view('member.statistics.me', [
            'title' => __('nav.my_statistics'),
            'activeTeamId' => $activeTeamId,
        ]);
    }

    /**
     * Display players statistics.
     */
    public function players(Request $request): View
    {
        $activeTeamId = app(MemberContext::class)->getActiveTeamId();

        return view('member.statistics.players', [
            'title' => __('nav.players_statistics'),
            'activeTeamId' => $activeTeamId,
        ]);
    }

    /**
     * Display matches statistics.
     */
    public function matches(Request $request): View
    {
        $activeTeamId = app(MemberContext::class)->getActiveTeamId();

        return view('member.statistics.matches', [
            'title' => __('nav.matches_statistics'),
            'activeTeamId' => $activeTeamId,
        ]);
    }

    /**
     * Display match detail.
     */
    public function matchDetail(int $matchId): View
    {
        $match = BasketballMatch::with(['team', 'opponent', 'season'])->findOrFail($matchId);
        $prediction = MatchPrediction::where('basketball_match_id', $matchId)->first();

        return view('member.statistics.match-detail', [
            'title' => __('matches.match_detail'),
            'match' => $match,
            'prediction' => $prediction,
        ]);
    }

    /**
     * Display competition standings.
     */
    public function standings(Request $request): View
    {
        $activeTeamId = app(MemberContext::class)->getActiveTeamId();

        return view('member.statistics.standings', [
            'title' => __('nav.competition_standings'),
            'activeTeamId' => $activeTeamId,
        ]);
    }
}
