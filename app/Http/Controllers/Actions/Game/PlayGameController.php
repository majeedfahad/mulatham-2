<?php

namespace App\Http\Controllers\Actions\Game;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;

class PlayGameController extends Controller
{
    public function __invoke($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player) {
            return redirect()->route('game.landing');
        }

        if ($room->isFinished()) {
            return redirect()->route('game.results', $code);
        }

        if ($room->isInLobby()) {
            return redirect()->route('game.lobby', $code);
        }

        // Question bank phase data
        $isQuestionBankPhase = $room->isInQuestionBankPhase();
        $timerStarted = $room->hasQuestionBankTimerStarted();
        $remainingTime = $room->getQuestionBankRemainingTime();
        $hasAcknowledged = $room->hasPlayerAcknowledged($player->id);
        $acknowledgedCount = $room->getAcknowledgedCount();
        $totalPlayers = $room->activePlayers()->count();

        $playerQuestionsCount = $room->questions()
            ->where('creator_id', $player->id)
            ->whereNotNull('question_text')
            ->where('question_text', '!=', '')
            ->count();

        $maxQuestionsPerPlayer = $room->max_questions_per_player ?? config('game.max_questions_per_player', 5);
        $totalQuestionsInBank = $room->getQuestionBankCount();

        // Game play data
        $currentQuestion = $room->currentQuestion()->with('creator')->first();
        $currentQuestionNumber = $room->current_question_index;
        $totalQuestions = $room->getTotalQuestionsCount();

        $hasAnswered = false;
        $answers = collect();
        $playerAnswer = null;

        if ($currentQuestion) {
            $hasAnswered = $currentQuestion->hasPlayerAnswered($player);

            if ($currentQuestion->isRevealing() || $currentQuestion->isCompleted()) {
                $answers = $currentQuestion->answers()
                    ->with('player')
                    ->get()
                    ->map(function ($answer) {
                        return [
                            'fake_name' => $answer->player->fake_name,
                            'answer' => $answer->answer,
                            'is_correct' => $answer->is_correct,
                            'player_id' => $answer->player->id,
                            'is_revealed' => $answer->player->isRevealed(),
                        ];
                    });
            }

            $playerAnswer = $currentQuestion->getAnswerByPlayer($player);
        }

        // Players for reveal
        $activePlayers = $room->players()
            ->whereIn('status', ['active'])
            ->where('id', '!=', $player->id)
            ->get();

        $allPlayersForGuess = $room->players()
            ->whereIn('status', ['active', 'revealed'])
            ->get();

        // Reveal frequency info
        $revealFrequency = $room->reveal_frequency ?? app(\App\Services\Game\PhaseTransitionService::class)
            ->defaultRevealFrequency($room->activePlayers()->count());
        $isRevealRound = ($currentQuestionNumber % $revealFrequency) === 0 || $currentQuestionNumber <= 1;

        return view('game.play', compact(
            'room', 'player',
            'isQuestionBankPhase', 'timerStarted', 'remainingTime',
            'hasAcknowledged', 'acknowledgedCount', 'totalPlayers',
            'playerQuestionsCount', 'maxQuestionsPerPlayer', 'totalQuestionsInBank',
            'currentQuestion', 'currentQuestionNumber', 'totalQuestions',
            'hasAnswered', 'answers', 'playerAnswer',
            'activePlayers', 'allPlayersForGuess',
            'revealFrequency', 'isRevealRound'
        ));
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
