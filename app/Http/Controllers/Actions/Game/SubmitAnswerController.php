<?php

namespace App\Http\Controllers\Actions\Game;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomAnswer;
use App\Models\RoomPlayer;
use App\Services\Game\GameScoringService;
use App\Services\Game\PhaseTransitionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubmitAnswerController extends Controller
{
    protected GameScoringService $scoring;
    protected PhaseTransitionService $phaseService;

    public function __construct(GameScoringService $scoring, PhaseTransitionService $phaseService)
    {
        $this->scoring = $scoring;
        $this->phaseService = $phaseService;
    }

    public function __invoke(Request $request, $code)
    {
        $request->validate([
            'answer' => 'required|string|max:500',
        ]);

        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$player->canAnswer()) {
            return back()->withErrors(['error' => 'لا يمكنك الإجابة']);
        }

        $currentQuestion = $room->currentQuestion()->first();

        if (!$currentQuestion || !$currentQuestion->isAnswering()) {
            return back();
        }

        if ($currentQuestion->hasPlayerAnswered($player)) {
            return back();
        }

        $isCorrect = $currentQuestion->isAnswerCorrect($request->answer);

        DB::transaction(function () use ($currentQuestion, $player, $request, $isCorrect, $room) {
            RoomAnswer::create([
                'room_question_id' => $currentQuestion->id,
                'room_player_id' => $player->id,
                'answer' => $request->answer,
                'is_correct' => $isCorrect,
            ]);

            // Award point (creator doesn't get points for own question)
            $this->scoring->awardAnswerPoint($player, $currentQuestion, $isCorrect);
        });

        // Broadcast answer submitted
        broadcast(new GameStateUpdated($room, 'answer_submitted', [
            'answers_count' => $currentQuestion->answers()->count(),
            'total_players' => $currentQuestion->getOnlineAnswerablePlayersCount(),
        ]))->toOthers();

        // Check if all players answered → transition
        if ($currentQuestion->allPlayersAnswered()) {
            $this->phaseService->transitionToRevealPhase($room, $currentQuestion);
        }

        return back();
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
