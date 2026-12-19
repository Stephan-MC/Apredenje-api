<?php

namespace App\Http\Resources;

use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

class PaymentResourceCollection extends ResourceCollection
{
    public static $wrap = 'data';

    /**
     * Transform the resource collection into an array grouped by academic period and training.
     *
     * @return array<int, array<string, mixed>>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, Payment> $payments */
        $payments = $this->collection->map(
            fn (mixed $item): Payment => $item instanceof Payment ? $item : $item->resource,
        );

        return $payments
            ->groupBy(fn (Payment $payment) => $payment->payable->academic_period_id)
            ->sortBy(fn (Collection $periodPayments) => $periodPayments->first()->payable->academicPeriod->start_date)
            ->map(function (Collection $periodPayments): array {
                $period = $periodPayments->first()->payable->academicPeriod;

                return [
                    'academic_period' => new AcademicPeriodResource($period),
                    'total_paid' => (float) $periodPayments->sum('amount'),
                    'trainings' => $periodPayments
                        ->groupBy(fn (Payment $payment) => $payment->payable->training_id)
                        ->map(function (Collection $trainingPayments): array {
                            /** @var Enrollment $enrollment */
                            $enrollment = $trainingPayments->first()->payable;

                            return [
                                'training' => new TrainingResource($enrollment->training),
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
