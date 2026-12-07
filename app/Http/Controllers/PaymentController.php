<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\UpdatePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\Student;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Payment::class);

        return PaymentResource::collection(Payment::query()->with('training')->paginate());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePaymentRequest $request)
    {
        $attributes = $request->safe()->merge([
            'registrar_id' => $request->user()?->id
        ]);

        $student = Student::with('training', 'payments')->find($attributes->str('stundent_id'));

        if (Student::find($attributes->str('student_id'))->payments->sum('amount') >=  $student->training->fee) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'The current student has completed all payments', 'payments' => $student->payments]);
        }

        $payment = Payment::create($attributes->toArray());

        return $payment->toResource();
    }

    /**
     * Display the specified resource.
     */
    public function show(Payment $payment): PaymentResource
    {
        Gate::authorize('view', $payment);

        return new PaymentResource($payment);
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
