<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTraineeRegistrationRequest;
use App\Http\Requests\UpdateTraineeRegistrationRequest;
use App\Http\Resources\RegistrationResource;
use App\Models\Registration;
use App\Models\Trainee;
use App\Models\Training;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TraineeRegistrationController extends Controller
{
    /**
     * Display all the Registrations of a given trainee
     */
    public function index(Trainee $trainee)
    {
        Gate::authorize('viewAny', Registration::class);

        return $trainee->registrations->toResourceCollection();
    }

    /**
     * Register a trainee for a given training
     */
    public function store(StoreTraineeRegistrationRequest $request, Trainee $trainee): RegistrationResource
    {
        Gate::authorize('create', Registration::class);

        $validated = $request->validated();
        $training = Training::findOrFail($validated['training_id']);

        $registration = DB::transaction(function () use ($request, $trainee, $training, $validated): Registration {
            $registration = $trainee->registrations()->create([
                'training_id' => $training->id,
                'academic_period_id' => $validated['academic_period_id'],
                'registrar_id' => $request->user()?->id,
                'fee' => $validated['fee'] ?? $training->fee,
                'fee_reason' => $validated['fee_reason'] ?? null,
            ]);

            if (round((float) $validated['registration_fee'], 2) > 0) {
                $registration->payments()->create([
                    'registrar_id' => $request->user()?->id,
                    'amount' => $validated['registration_fee'],
                ]);
            }

            return $registration;
        });

        return new RegistrationResource($registration->load('training'));
    }

    /**
     * Show a specified registration beloging to a trainee
     */
    public function show(Trainee $trainee, Registration $registration)
    {
        Gate::authorize('view', $registration);

        return $registration->toResource();
    }

    /**
     * Update a specified registration belonging to a trainee.
     */
    public function update(UpdateTraineeRegistrationRequest $request, Trainee $trainee, Registration $registration): RegistrationResource
    {
        Gate::authorize('update', $registration);
        $registration->update($request->validated());

        return new RegistrationResource($registration->load('training'));
    }
}
