<?php

namespace App\Http\Controllers\Actions\Reveal;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;

class CancelRevealController extends Controller
{
    public function __invoke($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if ($player && $room->revealing_player_id === $player->id) {
            $room->clearRevealLock();
            broadcast(new GameStateUpdated($room, 'reveal_cancelled', []))->toOthers();
        }

        return response()->json(['success' => true]);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
