<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTraineeRequest;
use App\Http\Requests\UpdateTraineeRequest;
use App\Http\Resources\TraineeResource;
use App\Models\Enrollment;
use App\Models\Setting;
use App\Models\Trainee;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TraineeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Trainee::class);

        return TraineeResource::collection(Trainee::query()->paginate());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTraineeRequest $request): TraineeResource
    {
        $validated = $request->validated();

        $trainee = DB::transaction(function () use ($request, $validated): Trainee {
            $trainee = Trainee::create($validated);
            $registrationFee = round((float) Setting::get('registration_fee', 0), 2);

            if ($registrationFee > 0) {
                $trainee->registrations()->create([
                    'payable_type' => 'trainee',
                    'registrar_id' => $request->user()?->id,
                    'amount' => $registrationFee,
                ]);
            }

            return $trainee;
        });

        return new TraineeResource($trainee);
    }

    /**
     * Display the specified resource.
     */
    public function show(Trainee $trainee): TraineeResource
    {
        Gate::authorize('view', $trainee);

        return new TraineeResource($trainee);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTraineeRequest $request, Trainee $trainee): TraineeResource
    {
        $validated = $request->validated();

        $trainee->update($validated);

        return new TraineeResource($trainee);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Trainee $trainee): Response
    {
        Gate::authorize('delete', $trainee);

        $trainee->enrollments()
            ->withExists('payments')
            ->each(fn (Enrollment $enrollment) => Gate::authorize('delete', $enrollment));

        $trainee->delete();

        return response()->noContent();
    }
}
