<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTraineeEnrollmentRequest;
use App\Http\Requests\UpdateTraineeEnrollmentRequest;
use App\Http\Resources\EnrollmentResource;
use App\Models\Enrollment;
use App\Models\Trainee;
use App\Models\Training;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TraineeEnrollmentController extends Controller
{
    /**
     * Display all the enrollments of a given trainee.
     */
    public function index(Trainee $trainee)
    {
        Gate::authorize('viewAny', Enrollment::class);

        return $trainee->enrollments()
            ->with('training', 'academicPeriod')
            ->paginate()
            ->toResourceCollection();
    }

    /**
     * Enroll a trainee in a given training.
     */
    public function store(StoreTraineeEnrollmentRequest $request, Trainee $trainee): EnrollmentResource
    {
        Gate::authorize('create', Enrollment::class);

        $attributes = $request->safe();
        $training = Training::findOrFail($attributes['training_id']);

        if ($attributes->float('fee') > $training->fee) {
            throw \Illuminate\Validation\ValidationException::withMessages(['fee' => 'The fee cannot be more than the training Fee']);
        }

        $enrollment = $trainee->enrollments()->create([
            'training_id' => $training->id,
            'academic_period_id' => $attributes->string('academic_period_id'),
            'registrar_id' => $request->user()?->id,
            'fee' => $attributes->float('fee', $training->fee),
            'fee_reason' => $attributes->string('fee_reason'),
        ]);

        return new EnrollmentResource($enrollment->load('training'));
    }

    /**
     * Show a specified enrollment belonging to a trainee.
     */
    public function show(Trainee $trainee, Enrollment $enrollment): EnrollmentResource
    {
        Gate::authorize('view', $enrollment);

        return new EnrollmentResource($enrollment);
    }

    /**
     * Update a specified enrollment belonging to a trainee.
     */
    public function update(UpdateTraineeEnrollmentRequest $request, Trainee $trainee, Enrollment $enrollment): EnrollmentResource
    {
        $enrollment->update($request->validated());

        return new EnrollmentResource($enrollment->load('training'));
    }

    /**
     * Unenroll a trainee by deleting the specified enrollment.
     */
    public function destroy(Trainee $trainee, Enrollment $enrollment): Response
    {
        Gate::authorize('delete', $enrollment);

        $enrollment->delete();

        return response()->noContent();
    }
}
