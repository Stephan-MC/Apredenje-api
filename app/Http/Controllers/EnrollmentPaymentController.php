<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEnrollmentPaymentRequest;
use App\Http\Requests\UpdatePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class EnrollmentPaymentController extends Controller
{
    /**
     * Display a listing of payments for the specified enrollment.
     */
    public function index(Enrollment $enrollment): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [Payment::class, $enrollment->trainee]);

        return PaymentResource::collection(
            $enrollment->payments()->with('payable')->latest()->paginate(),
        );
    }

    /**
     * Record a new payment for the specified enrollment.
     */
    public function store(StoreEnrollmentPaymentRequest $request, Enrollment $enrollment): PaymentResource
    {
        $payment = $enrollment->payments()->create([
            'registrar_id' => $request->user()?->id,
            'amount' => $request->validated('amount'),
        ]);

        return new PaymentResource($payment->load('payable'));
    }

    /**
     * Display a specific payment for the specified enrollment.
     */
    public function show(Enrollment $enrollment, Payment $payment): PaymentResource
    {
        Gate::authorize('view', $payment);

        return new PaymentResource($payment->load('payable'));
    }

    /**
     * Update a specific payment for the specified enrollment.
     */
    public function update(UpdatePaymentRequest $request, Enrollment $enrollment, Payment $payment): PaymentResource
    {
        $payment->update($request->safe()->toArray());

        return new PaymentResource($payment->load('payable'));
    }

    /**
     * Remove a specific payment for the specified enrollment.
     */
    public function destroy(Enrollment $enrollment, Payment $payment): Response
    {
        Gate::authorize('delete', $payment);

        $payment->delete();

        return response()->noContent();
    }
}
