<?php

use App\Http\Controllers\RoomController;
use App\Http\Controllers\Actions\Game\StartGameController;
use App\Http\Controllers\Actions\Game\PlayGameController;
use App\Http\Controllers\Actions\Game\SubmitAnswerController;
use App\Http\Controllers\Actions\Game\NextQuestionController;
use App\Http\Controllers\Actions\Game\EndGameController;
use App\Http\Controllers\Actions\Game\SkipAnswerPhaseController;
use App\Http\Controllers\Actions\Game\GameStateController;
use App\Http\Controllers\Actions\Game\HeartbeatController;
use App\Http\Controllers\Actions\Game\GameResultsController;
use App\Http\Controllers\Actions\QuestionBank\AcknowledgeController;
use App\Http\Controllers\Actions\QuestionBank\SubmitQuestionController;
use App\Http\Controllers\Actions\QuestionBank\DeleteQuestionController;
use App\Http\Controllers\Actions\QuestionBank\EndQuestionBankController;
use App\Http\Controllers\Actions\Reveal\StartRevealController;
use App\Http\Controllers\Actions\Reveal\AttemptRevealController;
use App\Http\Controllers\Actions\Reveal\CancelRevealController;
use App\Http\Controllers\Actions\Reveal\RevealTimeoutController;
use App\Http\Controllers\SuggestionController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Game Routes
|--------------------------------------------------------------------------
*/

// Landing
Route::get('/', [RoomController::class, 'landing'])->name('game.landing');

// Room management
Route::post('/room/create', [RoomController::class, 'create'])->name('game.create');
Route::post('/room/join', [RoomController::class, 'join'])->name('game.join');
Route::get('/room/{code}', [RoomController::class, 'lobby'])->name('game.lobby');
Route::post('/room/{code}/ready', [RoomController::class, 'toggleReady'])->name('game.ready');
Route::post('/room/{code}/leave', [RoomController::class, 'leave'])->name('game.leave');
Route::post('/room/{code}/change-name', [RoomController::class, 'changeFakeName'])->name('game.changeName');
Route::post('/room/{code}/kick/{playerId}', [RoomController::class, 'kick'])->name('game.kick');

// Game actions
Route::post('/room/{code}/start', StartGameController::class)->name('game.start');
Route::get('/room/{code}/play', PlayGameController::class)->name('game.play');
Route::post('/room/{code}/answer', SubmitAnswerController::class)->name('game.answer');
Route::post('/room/{code}/next', NextQuestionController::class)->name('game.next');
Route::post('/room/{code}/end', EndGameController::class)->name('game.end');
Route::post('/room/{code}/skip-answers', SkipAnswerPhaseController::class)->name('game.skipAnswers');
Route::get('/room/{code}/state', GameStateController::class)->name('game.state');
Route::post('/room/{code}/heartbeat', HeartbeatController::class)->name('game.heartbeat');

// Question bank
Route::post('/room/{code}/question-bank/acknowledge', AcknowledgeController::class)->name('game.questionBank.acknowledge');
Route::post('/room/{code}/question-bank/add', SubmitQuestionController::class)->name('game.questionBank.add');
Route::delete('/room/{code}/question-bank/{questionId}', DeleteQuestionController::class)->name('game.questionBank.delete');
Route::post('/room/{code}/question-bank/end', EndQuestionBankController::class)->name('game.questionBank.end');

// Reveal
Route::post('/room/{code}/start-reveal', StartRevealController::class)->name('game.startReveal');
Route::post('/room/{code}/reveal', AttemptRevealController::class)->name('game.reveal');
Route::post('/room/{code}/cancel-reveal', CancelRevealController::class)->name('game.cancelReveal');
Route::post('/room/{code}/reveal-timeout', RevealTimeoutController::class)->name('game.revealTimeout');

// Results
Route::get('/room/{code}/results', [GameResultsController::class, 'results'])->name('game.results');
Route::post('/room/{code}/play-again', [GameResultsController::class, 'playAgain'])->name('game.playAgain');

/*
|--------------------------------------------------------------------------
| Suggestions
|--------------------------------------------------------------------------
*/
Route::prefix('suggestions')->name('suggestions.')->group(function () {
    Route::get('/', [SuggestionController::class, 'index'])->name('index');
    Route::get('/create', [SuggestionController::class, 'create'])->name('create');
    Route::post('/store', [SuggestionController::class, 'store'])->name('store');
    Route::post('/{suggestion}/vote', [SuggestionController::class, 'vote'])->name('vote');
    Route::post('/{suggestion}/unvote', [SuggestionController::class, 'unvote'])->name('unvote');
});

/*
|--------------------------------------------------------------------------
| Webhooks
|--------------------------------------------------------------------------
*/
Route::prefix('webhooks')->name('webhooks.')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->group(function () {
    Route::post('/sentry', [WebhookController::class, 'sentry'])->name('sentry');
});

/*
|--------------------------------------------------------------------------
| Legacy Routes
|--------------------------------------------------------------------------
*/
Route::get('/old', function () {
    return view('welcome');
})->middleware('guest')->name('old.welcome');

Auth::routes();

Route::get('fakename', [\App\Http\Controllers\FakenameController::class, 'create'])->name('fakename.create');
Route::post('fakename', [\App\Http\Controllers\FakenameController::class, 'store'])->name('fakename.store');

Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/question/{id}', [App\Http\Controllers\HomeController::class, 'question'])->name('question');
Route::post('answerQuestion/{id}', [App\Http\Controllers\HomeController::class, 'answerQuestion'])->name('answerQuestion');
Route::get('users', [App\Http\Controllers\HomeController::class, 'users'])->name('users');

Route::middleware(['auth', 'settings'])->prefix('Settings')->name('settings.')->group(function () {
    Route::get('/', [\App\Http\Controllers\SettingController::class, 'index'])->name('index');
    Route::get('/admin', [\App\Http\Controllers\SettingController::class, 'admin'])->name('admin');
    Route::get('/users', [\App\Http\Controllers\SettingController::class, 'users'])->name('users');
    Route::get('/deActiveSetting/{id}', [\App\Http\Controllers\SettingController::class, 'deActiveSetting'])->name('deActiveSetting');
    Route::get('/activeSetting/{id}', [\App\Http\Controllers\SettingController::class, 'activeSetting'])->name('activeSetting');
    Route::post('elimination', [\App\Http\Controllers\SettingController::class, 'elimination'])->name('elimination');

    Route::prefix('Question')->name('questions.')->group(function () {
        Route::get('/', [\App\Http\Controllers\QuestionController::class, 'index'])->name('index');
        Route::get('create', [\App\Http\Controllers\QuestionController::class, 'create'])->name('create');
        Route::get('show/{id}', [\App\Http\Controllers\QuestionController::class, 'show'])->name('show');
        Route::get('edit/{id}', [\App\Http\Controllers\QuestionController::class, 'edit'])->name('edit');
        Route::post('store', [\App\Http\Controllers\QuestionController::class, 'store'])->name('store');
        Route::post('update/{id}', [\App\Http\Controllers\QuestionController::class, 'update'])->name('update');
        Route::get('destroy/{id}', [\App\Http\Controllers\QuestionController::class, 'destroy'])->name('destroy');
        Route::get('activeQuestion/{id}', [\App\Http\Controllers\QuestionController::class, 'activeQuestion'])->name('activeQuestion');
        Route::get('deActiveQuestion/{id}', [\App\Http\Controllers\QuestionController::class, 'deActiveQuestion'])->name('deActiveQuestion');
        Route::get('correctAnswer/{id}', [\App\Http\Controllers\QuestionController::class, 'correctAnswer'])->name('correctAnswer');
        Route::get('wrongAnswer/{id}', [\App\Http\Controllers\QuestionController::class, 'wrongAnswer'])->name('wrongAnswer');
    });
});
