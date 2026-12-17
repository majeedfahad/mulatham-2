<?php

namespace App\Http\Controllers\Actions\QuestionBank;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use Illuminate\Http\Request;

class AcknowledgeController extends Controller
{
    public function __invoke(Request $request, $code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$room->isInQuestionBankPhase()) {
            return response()->json(['error' => 'غير مصرح'], 403);
        }

        if ($room->hasPlayerAcknowledged($player->id)) {
            return response()->json(['already_acknowledged' => true]);
        }

        $room->acknowledgePlayer($player->id);

        broadcast(new GameStateUpdated($room, 'player_acknowledged', [
            'player_id' => $player->id,
            'acknowledged_count' => $room->getAcknowledgedCount(),
            'total_players' => $room->activePlayers()->count(),
        ]))->toOthers();

        // Check if all players acknowledged → start timer
        if ($room->allPlayersAcknowledged()) {
            $room->startQuestionBankTimer();

            broadcast(new GameStateUpdated($room, 'question_bank_timer_started', [
                'timer' => $room->getQuestionBankRemainingTime(),
            ]));
        }

        return response()->json([
            'success' => true,
            'all_acknowledged' => $room->allPlayersAcknowledged(),
        ]);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
