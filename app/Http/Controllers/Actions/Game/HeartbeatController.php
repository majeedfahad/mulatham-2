<?php

namespace App\Http\Controllers\Actions\Game;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Services\Game\PhaseTransitionService;

class HeartbeatController extends Controller
{
    protected PhaseTransitionService $phaseService;

    public function __construct(PhaseTransitionService $phaseService)
    {
        $this->phaseService = $phaseService;
    }

    public function __invoke($code)
    {
        $room = Room::where('code', $code)->first();
        $player = $this->getCurrentPlayer($room);

        if (!$player) {
            return response()->json(['success' => false], 401);
        }

        $player->updateLastSeen();

        $response = ['success' => true];

        // Check if we need to advance due to offline players
        if ($room->isPlaying()) {
            $currentQuestion = $room->currentQuestion()->first();

            if ($currentQuestion && $currentQuestion->isAnswering() && $currentQuestion->allPlayersAnswered()) {
                $this->phaseService->transitionToRevealPhase($room, $currentQuestion);
                $response['phase_changed'] = true;
                $response['new_phase'] = 'revealing';
            }
        }

        $response['players'] = $room->fresh()->players->map(function ($p) {
            return [
                'id' => $p->id,
                'name' => $p->name,
                'is_online' => $p->isOnline(),
                'is_host' => $p->is_host,
            ];
        });

        return response()->json($response);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
