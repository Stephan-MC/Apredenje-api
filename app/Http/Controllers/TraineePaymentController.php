<?php

namespace App\Http\Controllers;

use App\Http\Resources\PaymentResource;
use App\Http\Resources\TraineeTrainingPaymentsResource;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Trainee;
use App\Models\Training;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TraineePaymentController extends Controller
{
    /**
     * Display the trainee's enrollment payments grouped by training.
     */
    public function index(Request $request, Trainee $trainee): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [Payment::class, $trainee]);

        $request->validate([
            'academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
        ]);

        $academicPeriodId = $request->input('academic_period_id');

        $trainings = Training::query()
            ->whereHas('payments', function (Builder $query) use ($trainee, $academicPeriodId): void {
                $query->where('enrollments.trainee_id', $trainee->id)
                    ->when(
                        $academicPeriodId,
                        fn (Builder $scoped, string $periodId) => $scoped->where('enrollments.academic_period_id', $periodId),
                    );
            })
            ->with([
                'payments' => fn (HasManyThrough $query) => $query
                    ->where('enrollments.trainee_id', $trainee->id)
                    ->when(
                        $academicPeriodId,
                        fn (Builder $scoped, string $periodId) => $scoped->where('enrollments.academic_period_id', $periodId),
                    )
                    ->with('payable')
                    ->latest('payments.created_at'),
            ])
            ->orderBy('title')
            ->paginate();

        return TraineeTrainingPaymentsResource::collection($trainings);
    }

    /**
     * Display a specific payment belonging to the trainee.
     */
    public function show(Trainee $trainee, Payment $payment): PaymentResource
    {
        $payable = $payment->payable;

        $belongsToTrainee = ($payable instanceof Trainee && $payable->id === $trainee->id)
            || ($payable instanceof Enrollment && $payable->trainee_id === $trainee->id);

        abort_unless($belongsToTrainee, Response::HTTP_NOT_FOUND);

        Gate::authorize('view', $payment);

        if ($payable instanceof Enrollment) {
            $payable->load('training');
        }

        return new PaymentResource($payment);
    }
}
