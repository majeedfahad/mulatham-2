<?php

namespace App\Http\Controllers\Actions\Reveal;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Reveal;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Services\Game\GameEndService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttemptRevealController extends Controller
{
    protected GameEndService $endService;

    public function __construct(GameEndService $endService)
    {
        $this->endService = $endService;
    }

    public function __invoke(Request $request, $code)
    {
        $request->validate([
            'target_id' => 'required|exists:room_players,id',
            'guessed_player_id' => 'required|exists:room_players,id',
        ]);

        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$player->canReveal()) {
            return back()->withErrors(['error' => 'لا يمكنك الكشف الآن']);
        }

        $currentQuestion = $room->currentQuestion()->first();

        if (!$currentQuestion || !$currentQuestion->isRevealing()) {
            return back()->withErrors(['error' => 'لا يمكنك الكشف الآن']);
        }

        $target = RoomPlayer::findOrFail($request->target_id);
        $guessedPlayer = RoomPlayer::findOrFail($request->guessed_player_id);

        if ($target->id === $player->id) {
            return back()->withErrors(['error' => 'لا يمكنك الكشف عن نفسك']);
        }

        if ($target->isRevealed() || $target->isEliminated()) {
            return back()->withErrors(['error' => 'هذا اللاعب مكشوف بالفعل']);
        }

        // Process reveal in transaction
        $reveal = DB::transaction(function () use ($room, $currentQuestion, $player, $target, $guessedPlayer) {
            $reveal = Reveal::attempt($room, $currentQuestion, $player, $target, $guessedPlayer);
            $room->clearRevealLock();
            return $reveal;
        });

        // Broadcast result
        broadcast(new GameStateUpdated($room, 'reveal_completed', [
            'is_correct' => $reveal->is_correct,
            'guesser_fake_name' => $player->fake_name,
            'target_fake_name' => $target->fake_name,
            'target_real_name' => $target->name,
            'guessed_name' => $guessedPlayer->name,
            'guesser_eliminated' => !$reveal->is_correct,
            'target_revealed' => $reveal->is_correct,
            'points_transferred' => $reveal->points_transferred,
        ]));

        // Check if game should end
        if ($this->endService->shouldEndGame($room)) {
            $this->endService->endGame($room);
            return redirect()->route('game.results', $code);
        }

        return back()->with('reveal_result', [
            'is_correct' => $reveal->is_correct,
            'target_name' => $target->fake_name,
            'actual_name' => $target->name,
            'guessed_name' => $guessedPlayer->name,
        ]);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
