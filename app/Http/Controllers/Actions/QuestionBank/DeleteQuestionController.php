<?php

namespace App\Http\Controllers\Actions\QuestionBank;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Models\RoomQuestion;
use Illuminate\Http\Request;

class DeleteQuestionController extends Controller
{
    public function __invoke(Request $request, $code, $questionId)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$room->isInQuestionBankPhase()) {
            return response()->json(['error' => 'غير مصرح'], 403);
        }

        $question = RoomQuestion::where('id', $questionId)
            ->where('room_id', $room->id)
            ->where('status', 'pending')
            ->firstOrFail();

        // Only creator can delete
        if ($question->creator_id !== $player->id) {
            return response()->json(['error' => 'يمكنك حذف أسئلتك فقط'], 403);
        }

        $question->delete();

        $totalInBank = $room->getQuestionBankCount();

        broadcast(new GameStateUpdated($room, 'question_bank_updated', [
            'total_questions' => $totalInBank,
        ]))->toOthers();

        return response()->json([
            'success' => true,
            'total_in_bank' => $totalInBank,
            'player_questions_count' => $room->questions()->where('creator_id', $player->id)->count(),
        ]);
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
