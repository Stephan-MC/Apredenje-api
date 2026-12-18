<?php

namespace App\Http\Controllers;

use App\Http\Resources\PaymentResource;
use App\Http\Resources\TraineeTrainingPaymentsResource;
use App\Models\Payment;
use App\Models\Trainee;
use App\Models\Training;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TraineePaymentController extends Controller
{
    /**
     * Display the trainee's payments grouped by training.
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
                $query->where('registrations.trainee_id', $trainee->id)
                    ->when(
                        $academicPeriodId,
                        fn (Builder $scoped, string $periodId) => $scoped->where('registrations.academic_period_id', $periodId),
                    );
            })
            ->with([
                'payments' => fn (HasManyThrough $query) => $query
                    ->where('registrations.trainee_id', $trainee->id)
                    ->when(
                        $academicPeriodId,
                        fn (Builder $scoped, string $periodId) => $scoped->where('registrations.academic_period_id', $periodId),
                    )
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
        Gate::authorize('view', $payment);

        return new PaymentResource($payment->load('training'));
    }
}
