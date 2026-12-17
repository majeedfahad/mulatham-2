<?php

namespace App\Http\Controllers\Actions\Game;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Services\Game\GameEndService;

class EndGameController extends Controller
{
    protected GameEndService $endService;

    public function __construct(GameEndService $endService)
    {
        $this->endService = $endService;
    }

    public function __invoke($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$player->isHost()) {
            return back()->withErrors(['error' => 'فقط المضيف يمكنه إنهاء اللعبة']);
        }

        $this->endService->endGame($room, 'host_ended');

        return redirect()->route('game.results', $code);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
