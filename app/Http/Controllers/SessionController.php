<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSessionRequest;
use App\Http\Requests\UpdateSessionRequest;
use App\Http\Resources\SessionResource;
use App\Models\Session;
use App\Models\User;
use App\Rules\TrainerExists;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SessionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Session::class);

        if (in_array($request->input('mine'), ['true', 'false'], true)) {
            $request->merge(['mine' => $request->boolean('mine')]);
        }

        $request->validate([
            'mine' => ['sometimes', 'nullable', 'boolean'],
            'training_id' => ['sometimes', 'nullable', 'ulid', 'exists:trainings,id'],
            'academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
            'trainer_id' => ['sometimes', 'nullable', 'ulid', new TrainerExists],
            'batch_type_id' => ['sometimes', 'nullable', 'ulid', 'exists:batch_types,id'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', Rule::when($request->filled('from'), ['after_or_equal:from'])],
        ]);

        $shouldFilterMine = $request->input('mine') === null
            ? $request->has('mine')
            : $request->boolean('mine');

        $sessions = Session::query()
            ->when($shouldFilterMine ? $request->user() : null, fn (Builder $query, User $user) => $query->forUser($user))
            ->when($request->input('training_id'), fn (Builder $query, string $trainingId) => $query->where('training_id', $trainingId))
            ->when($request->input('academic_period_id'), fn (Builder $query, string $academicPeriodId) => $query->where('academic_period_id', $academicPeriodId))
            ->when($request->input('trainer_id'), fn (Builder $query, string $trainerId) => $query->forTrainer($trainerId))
            ->when($request->input('batch_type_id'), fn (Builder $query, string $batchTypeId) => $query->whereHas('batches', fn (Builder $batch) => $batch->where('batch_type_id', $batchTypeId)))
            ->when($request->input('from'), fn (Builder $query, string $from) => $query->where('time', '>=', Carbon::parse($from)))
            ->when($request->input('to'), function (Builder $query, string $to) {
                $query->whereDate('time', '<=', Carbon::parse($to)->endOfDay());
            })
            ->orderBy('time')
            ->paginate();

        return SessionResource::collection($sessions);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSessionRequest $request): SessionResource
    {
        $session = Session::create($request->validated());

        return new SessionResource($session);
    }

    /**
     * Display the specified resource.
     */
    public function show(Session $session): SessionResource
    {
        Gate::authorize('view', $session);

        return new SessionResource($session);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSessionRequest $request, Session $session): SessionResource
    {
        $session->update($request->validated());

        return new SessionResource($session);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Session $session): Response
    {
        Gate::authorize('delete', $session);
        $session->delete();

        return response()->noContent();
    }
}
