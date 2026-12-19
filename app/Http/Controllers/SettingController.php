<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSettingRequest;
use App\Http\Resources\SettingResource;
use App\Models\Setting;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class SettingController extends Controller
{
    /**
     * Display a listing of application settings.
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Setting::class);

        return SettingResource::collection(Setting::query()->orderBy('key')->paginate());
    }

    /**
     * Display the specified setting.
     */
    public function show(Setting $setting): SettingResource
    {
        Gate::authorize('view', $setting);

        return new SettingResource($setting);
    }

    /**
     * Update the specified setting value.
     */
    public function update(UpdateSettingRequest $request, Setting $setting): SettingResource
    {
        $value = $request->validated('value');

        $setting->update([
            'value' => $value !== null ? (string) $value : null,
        ]);

        return new SettingResource($setting);
    }
}
