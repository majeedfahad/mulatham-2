<?php

namespace App\Services\Game;

use App\Events\GameStateUpdated;
use App\Models\Room;
use App\Models\RoomQuestion;
use Illuminate\Support\Facades\DB;

class PhaseTransitionService
{
    protected GameScoringService $scoring;
    protected GameEndService $endService;

    public function __construct(GameScoringService $scoring, GameEndService $endService)
    {
        $this->scoring = $scoring;
        $this->endService = $endService;
    }

    /**
     * Transition from answering → revealing (or skip to next question).
     * Called from submitAnswer and heartbeat.
     *
     * @return string 'revealing'|'next_question'|'finished'
     */
    public function transitionToRevealPhase(Room $room, RoomQuestion $question): string
    {
        return DB::transaction(function () use ($room, $question) {
            // Re-fetch with lock to prevent double-transition
            $question = RoomQuestion::lockForUpdate()->find($question->id);

            if (!$question || !$question->isAnswering()) {
                return $question?->status ?? 'unknown';
            }

            // Award creator points (single place!)
            $this->scoring->awardCreatorPoints($question);

            // Check if this should be a reveal round
            if ($this->shouldHaveRevealPhase($room)) {
                $question->startRevealing();
                $room->update(['phase' => 'revealing']);

                broadcast(new GameStateUpdated($room, 'reveal_phase_started', [
                    'phase' => 'revealing',
                    'answers' => $this->formatAnswers($question),
                ]));

                return 'revealing';
            }

            // No reveal this round - show answers briefly then auto-advance
            $question->complete();

            broadcast(new GameStateUpdated($room, 'answers_shown', [
                'phase' => 'answers_shown',
                'answers' => $this->formatAnswers($question),
                'auto_advance' => true,
                'advance_delay' => 5,
            ]));

            return 'answers_shown';
        });
    }

    /**
     * Move to the next question.
     *
     * @return string 'continue'|'finished'
     */
    public function moveToNextQuestion(Room $room): string
    {
        return DB::transaction(function () use ($room) {
            $room = Room::lockForUpdate()->find($room->id);

            // Clear reveal lock
            $room->clearRevealLock();

            // Mark current question as completed
            $currentQuestion = $room->currentQuestion()->first();
            if ($currentQuestion && !$currentQuestion->isCompleted()) {
                $currentQuestion->complete();
            }

            // Check if game should end
            if ($this->endService->shouldEndGame($room)) {
                return $this->endService->endGame($room);
            }

            // Get next question from bank
            $nextQuestion = $room->getRandomPendingQuestion();

            if (!$nextQuestion) {
                return $this->endService->endGame($room);
            }

            $nextIndex = $room->current_question_index + 1;

            // Update question
            $nextQuestion->update([
                'status' => 'answering',
                'question_order' => $nextIndex,
            ]);

            // Update room
            $room->update([
                'current_question_index' => $nextIndex,
                'phase' => 'answering',
            ]);

            // Broadcast
            broadcast(new GameStateUpdated($room, 'next_question', [
                'question_number' => $nextIndex,
                'total_questions' => $room->getTotalQuestionsCount(),
                'phase' => 'answering',
                'question_text' => $nextQuestion->question_text,
                'question_type' => $nextQuestion->question_type,
                'choices' => $nextQuestion->choices,
                'creator_fake_name' => $nextQuestion->creator?->fake_name,
            ]));

            return 'continue';
        });
    }

    /**
     * Should this round have a reveal phase?
     * Based on player count and question number.
     */
    public function shouldHaveRevealPhase(Room $room): bool
    {
        $activePlayers = $room->activePlayers()->count();
        $questionIndex = $room->current_question_index;

        // Determine reveal frequency
        $revealEvery = $room->reveal_frequency ?? $this->defaultRevealFrequency($activePlayers);

        // First question always has reveal phase
        if ($questionIndex <= 1) {
            return true;
        }

        return ($questionIndex % $revealEvery) === 0;
    }

    /**
     * Default reveal frequency based on player count.
     */
    public function defaultRevealFrequency(int $playerCount): int
    {
        if ($playerCount <= 5) {
            return 2;
        } elseif ($playerCount <= 8) {
            return 2;
        } elseif ($playerCount <= 12) {
            return 3;
        }
        return 3;
    }

    /**
     * Format answers for broadcasting.
     */
    public function formatAnswers(RoomQuestion $question): array
    {
        return $question->answers()
            ->with('player')
            ->get()
            ->map(function ($ans) {
                return [
                    'fake_name' => $ans->player->fake_name,
                    'answer' => $ans->answer,
                    'is_correct' => $ans->is_correct,
                    'player_id' => $ans->player->id,
                    'is_revealed' => $ans->player->isRevealed(),
                ];
            })
            ->toArray();
    }
}
