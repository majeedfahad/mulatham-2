<?php

namespace App\Http\Controllers\Actions\QuestionBank;

use App\Events\GameStateUpdated;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Models\RoomQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubmitQuestionController extends Controller
{
    public function __invoke(Request $request, $code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$room->isInQuestionBankPhase()) {
            return response()->json(['error' => 'غير مصرح'], 403);
        }

        // Server-side timer validation
        if ($room->hasQuestionBankTimerStarted() && $room->hasQuestionBankTimerExpired()) {
            return response()->json(['error' => 'انتهى الوقت'], 410);
        }

        $request->validate([
            'question_text' => 'required|string|max:500',
            'question_type' => 'required|in:text,choice',
            'correct_answer' => 'required_if:question_type,text|nullable|string|max:200',
            'choices' => 'required_if:question_type,choice|nullable|array|min:2|max:4',
            'choices.*' => 'required|string|max:200',
            'correct_choice_index' => 'required_if:question_type,choice|nullable|integer|min:0|max:3',
        ]);

        $maxPerPlayer = $room->max_questions_per_player ?? config('game.max_questions_per_player', 5);
        $currentCount = $room->questions()->where('creator_id', $player->id)->count();

        if ($currentCount >= $maxPerPlayer) {
            return response()->json(['error' => 'وصلت الحد الأقصى من الأسئلة'], 422);
        }

        try {
            $question = DB::transaction(function () use ($room, $player, $request) {
                return RoomQuestion::create([
                    'room_id' => $room->id,
                    'creator_id' => $player->id,
                    'question_text' => $request->question_text,
                    'question_type' => $request->question_type,
                    'correct_answer' => $request->question_type === 'text' ? $request->correct_answer : null,
                    'choices' => $request->question_type === 'choice' ? $request->choices : null,
                    'correct_choice_index' => $request->question_type === 'choice' ? $request->correct_choice_index : null,
                    'status' => 'pending',
                ]);
            });

            $newCount = $room->questions()->where('creator_id', $player->id)->count();
            $totalInBank = $room->getQuestionBankCount();

            broadcast(new GameStateUpdated($room, 'question_bank_updated', [
                'total_questions' => $totalInBank,
                'player_id' => $player->id,
            ]))->toOthers();

            return response()->json([
                'success' => true,
                'question' => [
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                ],
                'player_questions_count' => $newCount,
                'total_in_bank' => $totalInBank,
            ]);
        } catch (\Exception $e) {
            \Log::error('Question bank error: ' . $e->getMessage());
            return response()->json(['error' => 'حدث خطأ'], 500);
        }
    }

    private function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');
        if (!$token || !$room) return null;
        return $room->players()->where('session_token', $token)->first();
    }
}
