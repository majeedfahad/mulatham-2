<?php

namespace App\Http\Controllers\Actions\Game;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Services\Game\PhaseTransitionService;

class NextQuestionController extends Controller
{
    protected PhaseTransitionService $phaseService;

    public function __construct(PhaseTransitionService $phaseService)
    {
        $this->phaseService = $phaseService;
    }

    public function __invoke($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$player->isHost()) {
            return back()->withErrors(['error' => 'فقط المضيف يمكنه الانتقال للسؤال التالي']);
        }

        $result = $this->phaseService->moveToNextQuestion($room);

        if ($result === 'finished') {
            return redirect()->route('game.results', $code);
        }

        return back();
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
