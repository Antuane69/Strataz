<?php

use App\Http\Controllers\Admin\AdministrationController;
use App\Http\Controllers\FootballController;
use App\Http\Controllers\OddsHistoryController;
use App\Http\Controllers\ParlayBuilderController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\SportsController;
use App\Http\Controllers\StatisticsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SportsController::class, 'index'])->name('home');
Route::get('/futbol', [FootballController::class, 'index'])->name('football.index');
Route::get('/futbol/partidos/{fixture}', [FootballController::class, 'show'])->name('football.show');
Route::post('/futbol/partidos/{fixture}/actualizar', [FootballController::class, 'refresh'])->middleware('throttle:public-match-refresh')->name('football.refresh');
Route::get('/partidos/{league}/{match}/historial-cuotas', [OddsHistoryController::class, 'show'])
    ->whereIn('league', ['nfl', 'football'])->whereNumber('match')->name('odds-history.show');
Route::get('/parlays', [ParlayBuilderController::class, 'index'])->name('parlays.index');
Route::get('/parlays/partidos/{league}/{match}/mercados', [ParlayBuilderController::class, 'markets'])->whereIn('league', ['nfl', 'football'])->whereNumber('match')->name('parlays.markets');
Route::get('/parlays/evaluar', [ParlayBuilderController::class, 'evaluate'])->name('parlays.evaluate');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', fn () => to_route('home'))->name('dashboard');
    Route::get('/portafolio', [PortfolioController::class, 'index'])->name('portfolio.index');
    Route::post('/portafolio/apuestas', [PortfolioController::class, 'store'])->name('portfolio.store');
    Route::post('/parlays/portafolio', [ParlayBuilderController::class, 'store'])->name('parlays.store');
    Route::post('/portafolio/recomendaciones/{league}/{pick}', [PortfolioController::class, 'storeRecommendation'])
        ->whereIn('league', ['nfl', 'football'])->whereNumber('pick')->name('portfolio.recommendation.store');
    Route::patch('/portafolio/apuestas/{bet}', [PortfolioController::class, 'update'])->name('portfolio.update');
    Route::delete('/portafolio/apuestas/{bet}', [PortfolioController::class, 'destroy'])->name('portfolio.destroy');
    Route::put('/portafolio/presupuesto', [PortfolioController::class, 'updateBudget'])->name('portfolio.budget');
});

Route::middleware(['auth', 'verified', 'can:manage-content'])->prefix('administracion')->name('admin.')->group(function () {
    Route::get('/', [AdministrationController::class, 'index'])->name('index');
    Route::middleware('throttle:12,1')->group(function () {
        Route::post('/partidos/{league}/{match}/reintentar', [AdministrationController::class, 'retryMatch'])
            ->whereIn('league', ['nfl', 'football'])->whereNumber('match')->name('retry-match');
        Route::post('/partidos/{league}/{match}/corregir-archivo', [AdministrationController::class, 'correctArchive'])
            ->whereIn('league', ['nfl', 'football'])->whereNumber('match')->name('correct-archive');
        Route::post('/calendario/{league}/reintentar', [AdministrationController::class, 'retryCalendar'])
            ->whereIn('league', ['nfl', 'football'])->name('retry-calendar');
        Route::post('/liquidaciones/reintentar', [AdministrationController::class, 'retryPortfolio'])->name('retry-portfolio');
    });
});

Route::redirect('/detalle', '/');
Route::get('/detalle/{game}', [SportsController::class, 'show'])->name('public.detalle');
Route::post('/detalle/{game}/actualizar', [SportsController::class, 'forceRefresh'])->middleware('throttle:public-match-refresh')->name('public.detalle.force-refresh');
Route::get('/estadisticas', [StatisticsController::class, 'index'])->name('public.estadisticas');
Route::inertia('/en_vivo', 'public/en_vivo/page')->name('public.en-vivo');
Route::inertia('/noticias', 'public/noticias/page')->name('public.noticias');
Route::inertia('/calendario', 'public/calendario/page')->name('public.calendario');
Route::get('/iniciar_sesion', fn () => to_route('login'))->name('public.iniciar-sesion');
Route::get('/registrarme', fn () => to_route('register'))->name('public.registrarme');

require __DIR__.'/settings.php';
