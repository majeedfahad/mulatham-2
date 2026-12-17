<?php

namespace App\Http\Controllers\Actions\Game;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use Illuminate\Support\Facades\DB;

class GameResultsController extends Controller
{
    /**
     * Show game results.
     */
    public function results($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player) {
            return redirect()->route('game.landing');
        }

        if ($room->isInLobby()) {
            return redirect()->route('game.lobby', $code);
        }

        $allPlayers = $room->players()
            ->withCount([
                'answers as correct_answers_count' => function ($query) {
                    $query->where('is_correct', true);
                },
                'revealAttempts as successful_reveals_count' => function ($query) {
                    $query->where('is_correct', true);
                },
            ])
            ->get();

        $sortBy = [
            ['score', 'desc'],
            ['correct_answers_count', 'desc'],
            ['successful_reveals_count', 'desc'],
            ['created_at', 'asc'],
        ];

        $activePlayers = $allPlayers->where('status', 'active')->sortBy($sortBy)->values();
        $revealedPlayers = $allPlayers->where('status', 'revealed')->sortBy($sortBy)->values();

        $winner = $activePlayers->first();
        $players = $activePlayers->concat($revealedPlayers);

        $reveals = $room->reveals()
            ->with(['guesser', 'target', 'guessedPlayer'])
            ->orderBy('created_at')
            ->get();

        $unusedQuestions = $room->questions()
            ->where('creator_id', $player->id)
            ->where('status', 'pending')
            ->get(['id', 'question_text', 'question_type', 'choices', 'correct_choice_index', 'correct_answer']);

        return view('game.results', compact(
            'room', 'player', 'players', 'activePlayers',
            'revealedPlayers', 'reveals', 'winner', 'unusedQuestions'
        ));
    }

    /**
     * Reset room for play again.
     */
    public function playAgain($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player) {
            return redirect()->route('game.landing');
        }

        if (!$room->isFinished()) {
            return back()->withErrors(['error' => 'اللعبة لم تنتهِ بعد']);
        }

        DB::transaction(function () use ($room) {
            $room->questions()->each(function ($question) {
                $question->answers()->delete();
            });
            $room->questions()->delete();
            $room->reveals()->delete();

            $room->players()->update([
                'status' => 'waiting',
                'score' => 0,
            ]);

            $room->update([
                'status' => 'lobby',
                'phase' => null,
                'current_question_index' => 0,
                'question_bank_started_at' => null,
                'question_bank_timer_started' => false,
                'acknowledged_players' => [],
                'revealing_player_id' => null,
                'reveal_started_at' => null,
            ]);
        });

        broadcast(new GameStateUpdated($room, 'game_restarted', [
            'redirect_url' => route('game.lobby', ['code' => $code, 'play_again' => 1]),
        ]));

        return redirect()->route('game.lobby', ['code' => $code, 'play_again' => 1]);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
