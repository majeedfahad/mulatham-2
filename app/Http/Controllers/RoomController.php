<?php

namespace App\Http\Controllers;

use App\Events\PlayerUpdated;
use App\Events\GameStateUpdated;
use App\Models\Room;
use App\Models\RoomPlayer;
use Illuminate\Http\Request;

class RoomController extends Controller
{
    /**
     * Landing page — create or join.
     */
    public function landing()
    {
        return view('game.landing');
    }

    /**
     * Create a new room.
     */
    public function create(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:50',
            'fake_name' => 'required|string|max:50',
        ]);

        $room = Room::create([
            'code' => Room::generateCode(),
            'status' => 'lobby',
            'max_questions' => config('game.max_questions', 8),
            'min_players_to_end' => config('game.min_players_to_end', 2),
        ]);

        $token = RoomPlayer::generateToken();

        $room->players()->create([
            'name' => $request->name,
            'fake_name' => $request->fake_name,
            'is_host' => true,
            'session_token' => $token,
        ]);

        session(['player_token' => $token, 'room_code' => $room->code]);

        return redirect()->route('game.lobby', $room->code);
    }

    /**
     * Join an existing room.
     */
    public function join(Request $request)
    {
        $request->validate([
            'code' => 'required|string|size:6',
            'name' => 'required|string|max:50',
            'fake_name' => 'required|string|max:50',
        ]);

        $room = Room::where('code', strtoupper($request->code))->first();

        if (!$room) {
            return back()->withErrors(['code' => 'الغرفة غير موجودة']);
        }

        if (!$room->isInLobby()) {
            return back()->withErrors(['code' => 'اللعبة بدأت بالفعل']);
        }

        // Check if fake name is taken
        if ($room->players()->where('fake_name', $request->fake_name)->exists()) {
            return back()->withErrors(['fake_name' => 'الاسم المستعار مأخوذ، اختر اسم ثاني']);
        }

        $token = RoomPlayer::generateToken();

        $room->players()->create([
            'name' => $request->name,
            'fake_name' => $request->fake_name,
            'session_token' => $token,
        ]);

        session(['player_token' => $token, 'room_code' => $room->code]);

        broadcast(new PlayerUpdated($room, 'joined'))->toOthers();

        return redirect()->route('game.lobby', $room->code);
    }

    /**
     * Show lobby.
     */
    public function lobby(Request $request, $code)
    {
        $room = Room::where('code', $code)->firstOrFail();

        // Allow token-based auth via URL
        if ($request->has('token')) {
            $player = $room->players()->where('session_token', $request->token)->first();
            if ($player) {
                session(['player_token' => $request->token, 'room_code' => $room->code]);
            }
        }

        $player = $this->getCurrentPlayer($room);

        if (!$player) {
            return redirect()->route('game.landing')->withErrors(['error' => 'أنت لست في هذه الغرفة']);
        }

        // If game already playing, redirect to play
        if ($room->isPlaying()) {
            return redirect()->route('game.play', $code);
        }

        if ($room->isFinished()) {
            return redirect()->route('game.results', $code);
        }

        $players = $room->players()->get();
        $showChangeName = $request->has('play_again');

        return view('game.lobby', compact('room', 'player', 'players', 'showChangeName'));
    }

    /**
     * Toggle ready status.
     */
    public function toggleReady(Request $request, $code)
    {
        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$room->isInLobby()) {
            return back();
        }

        if ($player->status === 'ready') {
            $player->update(['status' => 'waiting']);
        } else {
            $player->markReady();
        }

        broadcast(new PlayerUpdated($room, 'ready_toggled', $player))->toOthers();

        return back();
    }

    /**
     * Change fake name (lobby only).
     */
    public function changeFakeName(Request $request, $code)
    {
        $request->validate([
            'fake_name' => 'required|string|max:50',
        ]);

        $room = Room::where('code', $code)->firstOrFail();
        $player = $this->getCurrentPlayer($room);

        if (!$player || !$room->isInLobby()) {
            return back()->withErrors(['error' => 'لا يمكن تغيير الاسم الآن']);
        }

        // Check if taken by another player
        $taken = $room->players()
            ->where('fake_name', $request->fake_name)
            ->where('id', '!=', $player->id)
            ->exists();

        if ($taken) {
            return back()->withErrors(['fake_name' => 'الاسم المستعار مأخوذ']);
        }

        $player->update(['fake_name' => $request->fake_name]);

        broadcast(new PlayerUpdated($room, 'name_changed', $player))->toOthers();

        return back();
    }

    /**
     * Leave the room.
     */
    public function leave($code)
    {
        $room = Room::where('code', $code)->first();
        $player = $this->getCurrentPlayer($room);

        if ($player && $room) {
            $wasHost = $player->isHost();
            $player->delete();

            $remainingPlayers = $room->players()->count();

            if ($remainingPlayers === 0) {
                $room->delete();
            } else {
                if ($wasHost) {
                    $newHost = $room->transferHost();
                    if ($newHost) {
                        broadcast(new PlayerUpdated($room, 'host_changed', $newHost))->toOthers();
                    }
                }

                broadcast(new PlayerUpdated($room, 'left', null))->toOthers();

                // End game if not enough players
                if ($room->isPlaying()) {
                    $activeCount = $room->activePlayers()->count();
                    if ($activeCount < 2) {
                        $room->update(['status' => 'finished', 'phase' => null]);
                        broadcast(new GameStateUpdated($room, 'game_ended', [
                            'reason' => 'not_enough_players',
                            'redirect_url' => route('game.results', $code),
                        ]));
                    }
                }
            }
        }

        session()->forget(['player_token', 'room_code']);

        return redirect()->route('game.landing');
    }

    /**
     * Kick a player (host only).
     */
    public function kick($code, $playerId)
    {
        $room = Room::where('code', $code)->first();
        $currentPlayer = $this->getCurrentPlayer($room);

        if (!$currentPlayer || !$currentPlayer->isHost()) {
            return response()->json(['success' => false, 'message' => 'غير مصرح'], 403);
        }

        $playerToKick = $room->players()->find($playerId);

        if (!$playerToKick) {
            return response()->json(['success' => false, 'message' => 'اللاعب غير موجود'], 404);
        }

        if ($playerToKick->isHost()) {
            return response()->json(['success' => false, 'message' => 'لا يمكن طرد المضيف'], 400);
        }

        $playerToKick->delete();

        broadcast(new PlayerUpdated($room, 'kicked', null));

        if ($room->isPlaying()) {
            $activeCount = $room->activePlayers()->count();
            if ($activeCount < 2) {
                $room->update(['status' => 'finished', 'phase' => null]);
                broadcast(new GameStateUpdated($room, 'game_ended', [
                    'reason' => 'not_enough_players',
                    'redirect_url' => route('game.results', $code),
                ]));
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * Get the current player from session.
     */
    protected function getCurrentPlayer(?Room $room): ?RoomPlayer
    {
        $token = session('player_token');

        if (!$token || !$room) {
            return null;
        }

        return $room->players()->where('session_token', $token)->first();
    }
}
