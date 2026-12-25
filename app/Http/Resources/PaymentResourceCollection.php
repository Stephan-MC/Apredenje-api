<?php

namespace App\Http\Resources;

use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

/**
 * @property-read Collection<int, PaymentResource> $collection
 */
class PaymentResourceCollection extends ResourceCollection
{
    public static $wrap = 'data';

    /**
     * Transform the resource collection into an array grouped by academic period and training.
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
    public function toArray(Request $request): array
    {
        $payments = $this->collection->map(
            fn ($item) => $item instanceof Payment ? $item : $item->resource,
        );

        return $payments
            ->groupBy(fn ($payment) => $payment->payable->academic_period_id)
            ->sortBy(fn ($periodPayments) => $periodPayments->first()->payable->academicPeriod->start_date)
            ->map(function ($periodPayments): array {
                $period = $periodPayments->first()->payable->academicPeriod;

                return [
                    'academic_period' =>  AcademicPeriodResource::make($period),
                    'total_paid' => (float) $periodPayments->sum('amount'),
                    'trainings' => $periodPayments
                        ->groupBy(fn (Payment $payment) => $payment->payable->training_id)
                        ->map(function (Collection $trainingPayments): array {
                            /** @var Enrollment $enrollment */
                            $enrollment = $trainingPayments->first()->payable;

                            return [
                                'training' =>  TrainingResource::make($enrollment->training),
                                'enrollment_id' => $enrollment->id,
                                'fee' => $enrollment->fee !== null ? (float) $enrollment->fee : null,
                                'total_paid' => (float) $trainingPayments->sum('amount'),
                                'payments_count' => $trainingPayments->count(),
                                'payments' => PaymentResource::collection($trainingPayments),
                            ];
                        })
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }
}
