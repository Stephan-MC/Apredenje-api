<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAcademicPeriodRequest;
use App\Http\Requests\UpdateAcademicPeriodRequest;
use App\Http\Resources\AcademicPeriodResource;
use App\Models\AcademicPeriod;
use App\Models\Student;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AcademicPeriodController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', AcademicPeriod::class);

        return AcademicPeriodResource::collection(AcademicPeriod::query()->paginate());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAcademicPeriodRequest $request): AcademicPeriodResource
    {
        $academicPeriod = AcademicPeriod::create($request->validated());

        return new AcademicPeriodResource($academicPeriod);
    }

    /**
     * Display the specified resource.
     */
    public function show(AcademicPeriod $academicPeriod): AcademicPeriodResource
    {
        Gate::authorize('view', $academicPeriod);

        return new AcademicPeriodResource($academicPeriod);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAcademicPeriodRequest $request, AcademicPeriod $academicPeriod): AcademicPeriodResource
    {
        $academicPeriod->update($request->validated());

        return new AcademicPeriodResource($academicPeriod);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(AcademicPeriod $academicPeriod): Response
    {
        Gate::authorize('delete', $academicPeriod);

        $academicPeriod->students()
            ->withExists('payments')
            ->each(fn (Student $student) => Gate::authorize('delete', $student));

        $academicPeriod->delete();

        return response()->noContent();
    }
}
