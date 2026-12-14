<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTrainingTraineeRequest;
use App\Http\Requests\UpdateTrainingTraineeRequest;
use App\Http\Resources\TraineeResource;
use App\Models\Student;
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
     * Display a listing of trainees enrolled in a given training.
     */
    public function index(Request $request, Training $training): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [Student::class, $training]);

        $request->validate([
            'academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
        ]);

        $trainees = Trainee::query()
            ->whereHas('students', function (Builder $query) use ($training, $request): void {
                $query->where('training_id', $training->id)
                    ->when(
                        $request->input('academic_period_id'),
                        fn (Builder $studentQuery, string $academicPeriodId) => $studentQuery->where('academic_period_id', $academicPeriodId),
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
        $student = $training->students()->create([
            ...$request->validated(),
            'registrar_id' => $request->user()?->id,
        ]);

        $trainee = Trainee::findOrFail($student->trainee_id);

        return (new TraineeResource($trainee))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Display the specified enrolled trainee.
     */
    public function show(Training $training, Trainee $trainee): TraineeResource
    {
        Gate::authorize('viewAny', [Student::class, $training]);

        return new TraineeResource($trainee);
    }

    /**
     * Update the trainee's enrollment details for the training.
     */
    public function update(UpdateTrainingTraineeRequest $request, Training $training, Trainee $trainee): TraineeResource
    {
        $validated = $request->validated();
        $students = $training->students()->where('trainee_id', $trainee->id)->get();

        $student = $this->resolveEnrollmentForUpdate($request, $students);

        Gate::authorize('update', $student);

        if (
            array_key_exists('academic_period_id', $validated)
            && $validated['academic_period_id'] !== $student->academic_period_id
            && $training->students()
                ->where('trainee_id', $trainee->id)
                ->where('academic_period_id', $validated['academic_period_id'])
                ->whereKeyNot($student->id)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'academic_period_id' => 'This trainee is already enrolled in this training for the selected academic period.',
            ]);
        }

        $student->update(Arr::only($validated, ['academic_period_id', 'fee', 'fee_reason']));

        return new TraineeResource($trainee);
    }

    /**
     * Unenroll the trainee from the training.
     */
    public function destroy(Request $request, Training $training, Trainee $trainee): Response
    {
        Gate::authorize('deleteAny', Student::class);

        $request->validate([
            'academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
        ]);

        $students = $training->students()
            ->where('trainee_id', $trainee->id)
            ->when(
                $request->input('academic_period_id'),
                fn (Builder $query, string $academicPeriodId) => $query->where('academic_period_id', $academicPeriodId),
            )
            ->withExists('payments')
            ->get();

        abort_if($students->isEmpty(), Response::HTTP_NOT_FOUND);

        $students->each(fn (Student $student) => Gate::authorize('delete', $student));

        DB::transaction(function () use ($students): void {
            $students->each(fn (Student $student) => $student->delete());
        });

        return response()->noContent();
    }

    /**
     * Resolve the specific student enrollment record to update.
     *
     * @param  Collection<int, Student>  $students
     */
    private function resolveEnrollmentForUpdate(UpdateTrainingTraineeRequest $request, Collection $students): Student
    {
        if ($request->filled('current_academic_period_id')) {
            $student = $students->firstWhere('academic_period_id', $request->input('current_academic_period_id'));

            if (! $student instanceof Student) {
                throw ValidationException::withMessages([
                    'current_academic_period_id' => 'The trainee is not enrolled in this training for the specified academic period.',
                ]);
            }

            return $student;
        }

        if ($students->count() === 1) {
            return $students->firstOrFail();
        }

        if ($request->filled('academic_period_id')) {
            $student = $students->firstWhere('academic_period_id', $request->input('academic_period_id'));

            if ($student instanceof Student) {
                return $student;
            }
        }

        throw ValidationException::withMessages([
            'current_academic_period_id' => 'This trainee has multiple enrollments in this training. Specify current_academic_period_id to identify which enrollment to update.',
        ]);
    }
}
