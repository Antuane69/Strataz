<?php

use App\Http\Controllers\FootballController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\SportsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SportsController::class, 'index'])->name('home');
Route::get('/futbol', [FootballController::class, 'index'])->name('football.index');
Route::get('/futbol/partidos/{fixture}', [FootballController::class, 'show'])->name('football.show');
Route::post('/futbol/partidos/{fixture}/actualizar', [FootballController::class, 'refresh'])->name('football.refresh');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', fn () => to_route('home'))->name('dashboard');
    Route::get('/portafolio', [PortfolioController::class, 'index'])->name('portfolio.index');
    Route::post('/portafolio/apuestas', [PortfolioController::class, 'store'])->name('portfolio.store');
    Route::patch('/portafolio/apuestas/{bet}', [PortfolioController::class, 'update'])->name('portfolio.update');
    Route::delete('/portafolio/apuestas/{bet}', [PortfolioController::class, 'destroy'])->name('portfolio.destroy');
    Route::put('/portafolio/presupuesto', [PortfolioController::class, 'updateBudget'])->name('portfolio.budget');
});

Route::redirect('/detalle', '/');
Route::get('/detalle/{game}', [SportsController::class, 'show'])->name('public.detalle');
Route::post('/detalle/{game}/actualizar', [SportsController::class, 'forceRefresh'])->name('public.detalle.force-refresh');
Route::inertia('/estadisticas', 'public/estadisticas/page')->name('public.estadisticas');
Route::inertia('/en_vivo', 'public/en_vivo/page')->name('public.en-vivo');
Route::inertia('/noticias', 'public/noticias/page')->name('public.noticias');
Route::inertia('/calendario', 'public/calendario/page')->name('public.calendario');
Route::get('/iniciar_sesion', fn () => to_route('login'))->name('public.iniciar-sesion');
Route::get('/registrarme', fn () => to_route('register'))->name('public.registrarme');

require __DIR__.'/settings.php';
