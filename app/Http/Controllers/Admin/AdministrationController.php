<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminOperationException;
use App\Services\AdminOperationsService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AdministrationController extends Controller
{
    public function index(Request $request, AdminOperationsService $operations): Response
    {
        $filters = $request->validate([
            'sport' => ['sometimes', Rule::in(['nfl', 'football'])],
            'state' => ['sometimes', Rule::in(['all', 'pending-analysis', 'issues', 'queued', 'closing', 'archived', 'unresolved'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $sport = $filters['sport'] ?? 'nfl';
        $state = $filters['state'] ?? 'all';
        $search = trim($filters['search'] ?? '');

        return Inertia::render('admin/index', [
            'filters' => ['sport' => $sport, 'state' => $state, 'search' => $search],
            'overview' => $operations->overview(),
            'integrations' => $operations->integrations(),
            'matches' => $operations->matches($sport, $state, $search),
            'analyses' => $operations->analyses(),
            'analysisFailures' => $operations->analysisFailures(),
            'queues' => $operations->queues(),
            'events' => $operations->events(),
            'updatedAt' => now()->toIso8601String(),
        ]);
    }

    public function retryMatch(Request $request, AdminOperationsService $operations, string $league, int $match): RedirectResponse
    {
        return $this->run(fn () => $operations->retryMatch($request->user(), $league, $match), 'Partido encolado para revisión.');
    }

    public function retryCalendar(Request $request, AdminOperationsService $operations, string $league): RedirectResponse
    {
        return $this->run(fn () => $operations->retryCalendar($request->user(), $league), 'Sincronización de calendario encolada.');
    }

    public function correctArchive(Request $request, AdminOperationsService $operations, string $league, int $match): RedirectResponse
    {
        return $this->run(fn () => $operations->correctArchive($request->user(), $league, $match), 'Comprobación oficial del archivo encolada.');
    }

    public function retryPortfolio(Request $request, AdminOperationsService $operations): RedirectResponse
    {
        return $this->run(fn () => $operations->retryPortfolio($request->user()), 'Revisión de liquidaciones encolada.');
    }

    private function run(callable $operation, string $success): RedirectResponse
    {
        try {
            $operation();
            Inertia::flash('toast', ['type' => 'success', 'message' => $success]);
        } catch (ModelNotFoundException $exception) {
            throw $exception;
        } catch (AdminOperationException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);
            Inertia::flash('toast', ['type' => 'error', 'message' => 'No se pudo completar la operación.']);
        }

        return back();
    }
}
