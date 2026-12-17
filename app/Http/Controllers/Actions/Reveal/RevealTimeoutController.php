<?php

namespace App\Http\Controllers\Actions\Reveal;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;

class RevealTimeoutController extends Controller
{
    /**
     * Handle reveal timeout — NO penalty, just cancel.
     * Previously this revealed the player (too harsh).
     */
    public function __invoke($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || $room->revealing_player_id !== $player->id) {
            return back();
        }

        // Just clear the lock — no penalty
        $room->clearRevealLock();

        broadcast(new GameStateUpdated($room, 'reveal_cancelled', [
            'reason' => 'timeout',
            'player_fake_name' => $player->fake_name,
        ]))->toOthers();

        return back()->with('reveal_timeout', true);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
