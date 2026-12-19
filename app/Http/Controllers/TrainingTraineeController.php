<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTrainingTraineeRequest;
use App\Http\Resources\TraineeResource;
use App\Models\Enrollment;
use App\Models\Trainee;
use App\Models\Training;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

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
}
