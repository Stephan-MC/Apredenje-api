<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTrainingTraineeRequest;
use App\Http\Requests\UpdateTrainingTraineeRequest;
use App\Http\Resources\TraineeResource;
use App\Models\Enrollment;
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
        Gate::authorize('viewAny', [Enrollment::class, $training]);

        $request->validate([
            'academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
        ]);

        $trainees = Trainee::query()
            ->whereHas('enrollments', function (Builder $query) use ($training, $request): void {
                $query->where('training_id', $training->id)
                    ->when(
                        $request->input('academic_period_id'),
                        fn (Builder $enrollmentQuery, string $academicPeriodId) => $enrollmentQuery->where('academic_period_id', $academicPeriodId),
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
        $enrollment = $training->enrollments()->create([
            ...$request->validated(),
            'registrar_id' => $request->user()?->id,
        ]);

        $trainee = Trainee::findOrFail($enrollment->trainee_id);

        return (new TraineeResource($trainee))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Display the specified enrolled trainee.
     */
    public function show(Training $training, Trainee $trainee): TraineeResource
    {
        Gate::authorize('viewAny', [Enrollment::class, $training]);

        return new TraineeResource($trainee);
    }

    /**
     * Update the trainee's enrollment details for the training.
     */
    public function update(UpdateTrainingTraineeRequest $request, Training $training, Trainee $trainee): TraineeResource
    {
        $validated = $request->validated();
        $enrollments = $training->enrollments()->where('trainee_id', $trainee->id)->get();

        $enrollment = $this->resolveEnrollmentForUpdate($request, $enrollments);

        Gate::authorize('update', $enrollment);

        if (
            array_key_exists('academic_period_id', $validated)
            && $validated['academic_period_id'] !== $enrollment->academic_period_id
            && $training->enrollments()
                ->where('trainee_id', $trainee->id)
                ->where('academic_period_id', $validated['academic_period_id'])
                ->whereKeyNot($enrollment->id)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'academic_period_id' => 'This trainee is already enrolled in this training for the selected academic period.',
            ]);
        }

        $enrollment->update(Arr::only($validated, ['academic_period_id', 'fee', 'fee_reason']));

        return new TraineeResource($trainee);
    }

    /**
     * Unenroll the trainee from the training.
     */
    public function destroy(Request $request, Training $training, Trainee $trainee): Response
    {
        Gate::authorize('deleteAny', Enrollment::class);

        $request->validate([
            'academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
        ]);

        $enrollments = $training->enrollments()
            ->where('trainee_id', $trainee->id)
            ->when(
                $request->input('academic_period_id'),
                fn (Builder $query, string $academicPeriodId) => $query->where('academic_period_id', $academicPeriodId),
            )
            ->withExists('payments')
            ->get();

        abort_if($enrollments->isEmpty(), Response::HTTP_NOT_FOUND);

        $enrollments->each(fn (Enrollment $enrollment) => Gate::authorize('delete', $enrollment));

        DB::transaction(function () use ($enrollments): void {
            $enrollments->each(fn (Enrollment $enrollment) => $enrollment->delete());
        });

        return response()->noContent();
    }

    /**
     * Resolve the specific enrollment record to update.
     *
     * @param  Collection<int, Enrollment>  $enrollments
     */
    private function resolveEnrollmentForUpdate(UpdateTrainingTraineeRequest $request, Collection $enrollments): Enrollment
    {
        if ($request->filled('current_academic_period_id')) {
            $enrollment = $enrollments->firstWhere('academic_period_id', $request->input('current_academic_period_id'));

            if (! $enrollment instanceof Enrollment) {
                throw ValidationException::withMessages([
                    'current_academic_period_id' => 'The trainee is not enrolled in this training for the specified academic period.',
                ]);
            }

            return $enrollment;
        }

        if ($enrollments->count() === 1) {
            return $enrollments->firstOrFail();
        }

        if ($request->filled('academic_period_id')) {
            $enrollment = $enrollments->firstWhere('academic_period_id', $request->input('academic_period_id'));

            if ($enrollment instanceof Enrollment) {
                return $enrollment;
            }
        }

        throw ValidationException::withMessages([
            'current_academic_period_id' => 'This trainee has multiple enrollments in this training. Specify current_academic_period_id to identify which enrollment to update.',
        ]);
    }
}
