<?php

namespace App\Http\Controllers;

use App\Http\Resources\PaymentResource;
use App\Http\Resources\PaymentResourceCollection;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Trainee;
use Dedoc\Scramble\Attributes\Response as DedocResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TraineePaymentController extends Controller
{
    /**
     * Display the trainee's enrollment payments grouped by academic period and training alongside registration.
     *
     * @return array<int, array<{
     *  academic_period: \App\Http\Resources\AcademicPeriodResource,
     *  total_paid: float,
     *  trainings: array<int, array<{
     *      training: \App\Http\Resources\TrainingResource,
     *      enrollment_id: string,
     *      fee: float|null,
     *      total_paid: float,
     *      payments_count: int,
     *      payments: \App\Http\Resources\PaymentResource
     *  }>>
     * }>>
     */
    public function index(Request $request, Trainee $trainee)
    {
        Gate::authorize('viewAny', [Payment::class, $trainee]);

        $request->validate([
            'academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
        ]);

        $academicPeriodId = $request->input('academic_period_id');
        $registration = $trainee->registrations()->first();

        return  PaymentResourceCollection::make(
            $trainee->payments()
                ->with(['payable.academicPeriod', 'payable.training'])
                ->when(
                    $academicPeriodId,
                    fn (Builder $query, string $periodId) => $query->where('enrollments.academic_period_id', $periodId),
                )
                ->latest('payments.created_at')
                ->paginate($request->input('page', 30)),
        )->additional([
            'registration' => $registration ?  PaymentResource::make($registration) : null,
        ]);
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
