<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTrainingTraineeRequest;
use App\Http\Requests\UpdateTrainingTraineeRequest;
use App\Http\Resources\TraineeResource;
use App\Models\Registration;
use App\Models\Trainee;
use App\Models\Training;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TrainingTraineeController extends Controller
{
    /**
     * Display a listing of trainees enrolled in the training.
     */
    public function index(Request $request, Training $training): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [Registration::class, $training]);

        $request->validate([
            'academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
        ]);

        $trainees = Trainee::query()
            ->whereHas('registrations', function (Builder $query) use ($training, $request): void {
                $query->where('training_id', $training->id)
                    ->when(
                        $request->input('academic_period_id'),
                        fn (Builder $registrationQuery, string $academicPeriodId) => $registrationQuery->where('academic_period_id', $academicPeriodId),
                    );
            })
            ->paginate();

        return TraineeResource::collection($trainees);
    }

    /**
     * Enroll an existing trainee in the training.
     */
    public function store(StoreTrainingTraineeRequest $request, Training $training): JsonResponse
    {
        $registration = $training->registrations()->create([
            ...$request->validated(),
            'registrar_id' => $request->user()?->id,
        ]);

        $trainee = Trainee::findOrFail($registration->trainee_id);

        return (new TraineeResource($trainee))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Display the specified enrolled trainee.
     */
    public function show(Training $training, Trainee $trainee): TraineeResource
    {
        Gate::authorize('viewAny', [Registration::class, $training]);

        return new TraineeResource($trainee);
    }

    /**
     * Update the trainee's registration details for the training.
     */
    public function update(UpdateTrainingTraineeRequest $request, Training $training, Trainee $trainee): TraineeResource
    {
        $validated = $request->validated();
        $registrations = $training->registrations()->where('trainee_id', $trainee->id)->get();

        $registration = $this->resolveRegistrationForUpdate($request, $registrations);

        Gate::authorize('update', $registration);

        if (
            array_key_exists('academic_period_id', $validated)
            && $validated['academic_period_id'] !== $registration->academic_period_id
            && $training->registrations()
                ->where('trainee_id', $trainee->id)
                ->where('academic_period_id', $validated['academic_period_id'])
                ->whereKeyNot($registration->id)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'academic_period_id' => 'This trainee is already enrolled in this training for the selected academic period.',
            ]);
        }

        $registration->update(Arr::only($validated, ['academic_period_id', 'fee', 'fee_reason']));

        return new TraineeResource($trainee);
    }

    /**
     * Unenroll the trainee from the training.
     */
    public function destroy(Request $request, Training $training, Trainee $trainee): Response
    {
        Gate::authorize('deleteAny', Registration::class);

        $request->validate([
            'academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
        ]);

        $registrations = $training->registrations()
            ->where('trainee_id', $trainee->id)
            ->when(
                $request->input('academic_period_id'),
                fn (Builder $query, string $academicPeriodId) => $query->where('academic_period_id', $academicPeriodId),
            )
            ->withExists('payments')
            ->get();

        abort_if($registrations->isEmpty(), Response::HTTP_NOT_FOUND);

        $registrations->each(fn (Registration $registration) => Gate::authorize('delete', $registration));

        DB::transaction(function () use ($registrations): void {
            $registrations->each(fn (Registration $registration) => $registration->delete());
        });

        return response()->noContent();
    }

    /**
     * Resolve the specific registration record to update.
     *
     * @param  Collection<int, Registration>  $registrations
     */
    private function resolveRegistrationForUpdate(UpdateTrainingTraineeRequest $request, Collection $registrations): Registration
    {
        if ($request->filled('current_academic_period_id')) {
            $registration = $registrations->firstWhere('academic_period_id', $request->input('current_academic_period_id'));

            if (! $registration instanceof Registration) {
                throw ValidationException::withMessages([
                    'current_academic_period_id' => 'The trainee is not enrolled in this training for the specified academic period.',
                ]);
            }

            return $registration;
        }

        if ($registrations->count() === 1) {
            return $registrations->firstOrFail();
        }

        if ($request->filled('academic_period_id')) {
            $registration = $registrations->firstWhere('academic_period_id', $request->input('academic_period_id'));

            if ($registration instanceof Registration) {
                return $registration;
            }
        }

        throw ValidationException::withMessages([
            'current_academic_period_id' => 'This trainee has multiple enrollments in this training. Specify current_academic_period_id to identify which enrollment to update.',
        ]);
    }
}
