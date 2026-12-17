<?php

namespace App\Services\Game;

use App\Events\GameStateUpdated;
use App\Models\Room;

class GameEndService
{
    /**
     * Check if the game should end.
     */
    public function shouldEndGame(Room $room): bool
    {
        $activeCount = $room->activePlayers()->count();
        $totalQuestionsInBank = $room->questions()->count();
        $questionsCompleted = $room->current_question_index >= $totalQuestionsInBank;

        return $activeCount <= $room->min_players_to_end || $questionsCompleted;
    }

    /**
     * End the game and broadcast.
     *
     * @return string 'finished'
     */
    public function endGame(Room $room, string $reason = 'normal'): string
    {
        $room->update([
            'status' => 'finished',
            'phase' => null,
        ]);

        $room->clearRevealLock();

        broadcast(new GameStateUpdated($room, 'game_ended', [
            'reason' => $reason,
            'redirect_url' => route('game.results', $room->code),
        ]));

        return 'finished';
    }
}
