<?php

namespace App\Http\Controllers\Actions\Game;

use App\Http\Controllers\Controller;
use App\Models\Room;

class GameStateController extends Controller
{
    public function __invoke($code)
    {
        $room = Room::where('code', $code)->first();

        if (!$room) {
            return response()->json(['error' => 'Room not found'], 404);
        }

        // Clear stale reveal locks (>15 seconds)
        if ($room->revealing_player_id && $room->reveal_started_at) {
            if (now()->diffInSeconds($room->reveal_started_at) > 15) {
                $room->clearRevealLock();
                $room->refresh();
            }
        }

        $totalPlayers = $room->players()->whereIn('status', ['active', 'revealed'])->count();

        // Question bank phase
        if ($room->isInQuestionBankPhase()) {
            return response()->json([
                'room_status' => $room->status,
                'phase' => 'question_bank',
                'remaining_time' => $room->getQuestionBankRemainingTime(),
                'total_questions_in_bank' => $room->getQuestionBankCount(),
                'total_players' => $totalPlayers,
                'current_question_index' => 0,
            ]);
        }

        $currentQuestion = $room->currentQuestion()->with('creator')->first();

        return response()->json([
            'room_status' => $room->status,
            'current_question_index' => $room->current_question_index,
            'phase' => $room->phase ?? ($currentQuestion ? $currentQuestion->status : null),
            'question_status' => $currentQuestion?->status,
            'question_text' => $currentQuestion?->question_text,
            'question_type' => $currentQuestion?->question_type,
            'choices' => $currentQuestion?->choices,
            'creator_fake_name' => $currentQuestion?->creator?->fake_name,
            'answers_count' => $currentQuestion ? $currentQuestion->answers()->count() : 0,
            'total_players' => $totalPlayers,
            'revealing_player_id' => $room->revealing_player_id,
            'reveal_started_at' => $room->reveal_started_at,
        ]);
    }
}
