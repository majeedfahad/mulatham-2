<?php

namespace App\Http\Controllers\Actions\Reveal;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use Illuminate\Support\Facades\DB;

class StartRevealController extends Controller
{
    public function __invoke($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$player->canReveal()) {
            return response()->json(['error' => 'لا يمكنك الكشف'], 403);
        }

        $currentQuestion = $room->currentQuestion()->first();

        if (!$currentQuestion || !$currentQuestion->isRevealing()) {
            return response()->json(['error' => 'انتهت مرحلة الكشف'], 410);
        }

        // Use DB transaction with lock to prevent race condition
        $result = DB::transaction(function () use ($room, $player) {
            $room = Room::lockForUpdate()->find($room->id);

            // Clear stale locks (>15 seconds)
            if ($room->revealing_player_id && $room->reveal_started_at) {
                if (now()->diffInSeconds($room->reveal_started_at) > 15) {
                    $room->clearRevealLock();
                    $room->refresh();
                }
            }

            // Check if someone else is revealing
            if ($room->revealing_player_id && $room->revealing_player_id !== $player->id) {
                return ['error' => 'لاعب آخر يحاول الكشف', 'status' => 409];
            }

            // Lock for this player
            $room->update([
                'revealing_player_id' => $player->id,
                'reveal_started_at' => now(),
            ]);

            return ['success' => true];
        });

        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], $result['status']);
        }

        broadcast(new GameStateUpdated($room, 'reveal_started', [
            'revealing_player_id' => $player->id,
            'revealing_player_name' => $player->fake_name,
        ]))->toOthers();

        return response()->json(['success' => true, 'timeout' => config('game.reveal_timer', 10)]);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
