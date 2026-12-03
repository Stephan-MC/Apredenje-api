<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSessionRequest;
use App\Http\Requests\UpdateSessionRequest;
use App\Http\Resources\SessionResource;
use App\Models\Session;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class SessionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Session::class);

        $sessions = Session::query()
            ->when($request->has('mine') ? $request->user() : null, fn (Builder $query, User $user) => $query->forUser($user))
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
