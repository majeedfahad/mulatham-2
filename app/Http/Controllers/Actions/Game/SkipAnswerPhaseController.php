<?php

namespace App\Http\Controllers\Actions\Game;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Services\Game\PhaseTransitionService;

class SkipAnswerPhaseController extends Controller
{
    protected PhaseTransitionService $phaseService;

    public function __construct(PhaseTransitionService $phaseService)
    {
        $this->phaseService = $phaseService;
    }

    /**
     * Host skips the answer phase — unanswered players are treated as wrong.
     */
    public function __invoke($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$player->isHost()) {
            return response()->json(['error' => 'فقط المضيف'], 403);
        }

        $currentQuestion = $room->currentQuestion()->first();

        if (!$currentQuestion || !$currentQuestion->isAnswering()) {
            return response()->json(['error' => 'ليست مرحلة الإجابة'], 400);
        }

        // Transition to reveal (scoring will handle only submitted answers)
        $result = $this->phaseService->transitionToRevealPhase($room, $currentQuestion);

        return response()->json(['success' => true, 'phase' => $result]);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
