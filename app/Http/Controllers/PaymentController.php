<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\UpdatePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Payment::class);

        return PaymentResource::collection(Payment::query()->with('payable')->paginate());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePaymentRequest $request): PaymentResource
    {
        $attributes = $request->safe()->merge([
            'registrar_id' => $request->user()?->id,
        ]);

        if ($attributes->str('payable_type')->toString() === 'enrollment') {
            $enrollment = Enrollment::with('payments')->findOrFail($attributes->str('payable_id')->toString());
            $paid = $enrollment->payments->sum('amount');
            $fee = $enrollment->fee;

            if ($fee !== null && $paid >= $fee) {
                throw ValidationException::withMessages([
                    'amount' => 'The current enrollment has completed all payments',
                    'payments' => $enrollment->payments,
                ]);
            }

            if ($fee !== null && $paid + $request->float('amount') > $fee) {
                throw ValidationException::withMessages([
                    'amount' => 'The current enrollment is required to pay only '.($fee - $paid).' to complete fees',
                ]);
            }
        }

        $payment = Payment::create($attributes->toArray());

        return new PaymentResource($payment->load('payable'));
    }

    /**
     * Display the specified resource.
     */
    public function show(Payment $payment): PaymentResource
    {
        Gate::authorize('view', $payment);

        return new PaymentResource($payment->load('payable'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePaymentRequest $request, Payment $payment): PaymentResource
    {
        $payment->update($request->safe()->toArray());

        return new PaymentResource($payment);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Payment $payment): Response
    {
        Gate::authorize('delete', $payment);
        $payment->delete();

        return response()->noContent();
    }
}
