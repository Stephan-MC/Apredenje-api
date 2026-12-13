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

        $student = Student::with('training', 'payments')->find($attributes->str('student_id'));
        $paid = $student->payments->sum('amount');
        $fee = $student->training->fee;

        if ($paid >=  $fee) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'The current student has completed all payments', 'payments' => $student->payments]);
        }

        if ($paid + $request->integer('amount') > $fee) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => "The current student is required to pay only ".$fee - $paid." to complete his fees"]);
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
