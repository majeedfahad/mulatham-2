<?php

namespace App\Http\Controllers\Actions\QuestionBank;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Services\Game\PhaseTransitionService;

class EndQuestionBankController extends Controller
{
    protected PhaseTransitionService $phaseService;

    public function __construct(PhaseTransitionService $phaseService)
    {
        $this->phaseService = $phaseService;
    }

    public function __invoke($code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$player->isHost()) {
            return back()->withErrors(['error' => 'فقط المضيف']);
        }

        if (!$room->isInQuestionBankPhase()) {
            return back();
        }

        // Need at least 1 question
        $questionCount = $room->getQuestionBankCount();
        if ($questionCount < 1) {
            return back()->withErrors(['error' => 'يجب إضافة سؤال واحد على الأقل']);
        }

        // Get first question and start
        $firstQuestion = $room->getRandomPendingQuestion();

        if (!$firstQuestion) {
            return back()->withErrors(['error' => 'لا توجد أسئلة متاحة']);
        }

        $firstQuestion->update([
            'status' => 'answering',
            'question_order' => 1,
        ]);

        $room->update([
            'phase' => 'answering',
            'current_question_index' => 1,
        ]);

        broadcast(new GameStateUpdated($room, 'question_bank_ended', [
            'total_questions' => $questionCount,
            'first_question' => $firstQuestion->question_text,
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
