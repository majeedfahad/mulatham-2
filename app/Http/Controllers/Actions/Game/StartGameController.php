<?php

namespace App\Http\Controllers\Actions\Game;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Services\TelegramService;
use Illuminate\Http\Request;

class StartGameController extends Controller
{
    public function __invoke(Request $request, $code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$player->isHost()) {
            return back()->withErrors(['error' => 'فقط المضيف يمكنه بدء اللعبة']);
        }

        if (!$room->isInLobby()) {
            return back()->withErrors(['error' => 'اللعبة بدأت بالفعل']);
        }

        $minPlayers = config('game.min_players', 3);
        $playerCount = $room->players()->count();

        if ($playerCount < $minPlayers) {
            return back()->withErrors(['error' => "يجب أن يكون هناك {$minPlayers} لاعبين على الأقل"]);
        }

        // Remove unready players (except host)
        $room->players()->where('status', 'waiting')->where('is_host', false)->delete();

        // Activate all players
        $room->players()->update(['status' => 'active']);

        // Apply lobby settings
        $settings = [
            'status' => 'playing',
            'phase' => 'question_bank',
            'current_question_index' => 0,
            'question_bank_timer_started' => false,
            'acknowledged_players' => [],
        ];

        if ($request->filled('question_bank_duration')) {
            $settings['question_bank_duration'] = max(30, min(180, (int) $request->question_bank_duration));
        }

        if ($request->filled('max_questions_per_player')) {
            $settings['max_questions_per_player'] = max(1, min(10, (int) $request->max_questions_per_player));
        }

        if ($request->filled('reveal_frequency')) {
            $settings['reveal_frequency'] = max(1, min(5, (int) $request->reveal_frequency));
        }

        $room->update($settings);

        // Telegram notification
        try {
            $telegram = app(TelegramService::class);
            $playerNames = $room->players()->pluck('name')->toArray();
            $telegram->notifyGameStarted($room->code, count($playerNames), $playerNames);
        } catch (\Exception $e) {
            // Don't fail the game start
        }

        broadcast(new GameStateUpdated($room, 'game_started', [
            'redirect_url' => route('game.play', $code),
        ]));

        return redirect()->route('game.play', $code);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
