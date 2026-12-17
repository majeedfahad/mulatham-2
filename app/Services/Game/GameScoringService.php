<?php

namespace App\Services\Game;

use App\Models\Room;
use App\Models\RoomQuestion;
use App\Models\RoomPlayer;

class GameScoringService
{
    /**
     * Award points to the question creator based on wrong answers from OTHER players.
     * This is the SINGLE place where creator scoring happens.
     *
     * Rules:
     * - Multiple choice: +1 per wrong answer (always)
     * - Text questions: +1 per wrong answer ONLY if at least one other player got it right
     */
    public function awardCreatorPoints(RoomQuestion $question): int
    {
        if (!$question->creator_id) {
            return 0;
        }

        $otherAnswers = $question->answers()
            ->where('room_player_id', '!=', $question->creator_id)
            ->get();

        if ($otherAnswers->isEmpty()) {
            return 0;
        }

        $correctCount = $otherAnswers->where('is_correct', true)->count();
        $wrongCount = $otherAnswers->where('is_correct', false)->count();

        if ($wrongCount === 0) {
            return 0;
        }

        $shouldAward = false;

        if ($question->question_type === 'choice') {
            // Multiple choice: always award for wrong answers
            $shouldAward = true;
        } elseif ($correctCount > 0) {
            // Text: only award if mixed results (some got it right)
            $shouldAward = true;
        }

        if ($shouldAward) {
            $question->creator->addPoints($wrongCount);
            return $wrongCount;
        }

        return 0;
    }

    /**
     * Award point to a player for a correct answer.
     * Creator doesn't get points for answering their own question.
     */
    public function awardAnswerPoint(RoomPlayer $player, RoomQuestion $question, bool $isCorrect): void
    {
        if ($isCorrect && $question->creator_id !== $player->id && $player->isActive()) {
            $player->addPoints(1);
        }
    }
}
