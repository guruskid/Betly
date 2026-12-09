<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', [
            'settings' => SystemSetting::orderBy('group')->orderBy('key')->get(),
        ]);
    }

    public function update(Request $request, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:5000'],
        ]);

        foreach ($validated['settings'] as $key => $value) {
            $setting = SystemSetting::where('key', $key)->first();

            if ($setting) {
                $before = $audit->snapshot($setting);
                $setting->fill([
                    'value' => $value,
                    'updated_by' => $request->user()->id,
                ])->save();
                $audit->record('setting.updated', $setting, $before, $audit->snapshot($setting), $request);
            }
        }

        return back()->with('success', 'Platform settings saved.');
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:system_settings,key'],
            'value' => ['nullable', 'string', 'max:5000'],
            'type' => ['required', 'in:string,integer,boolean,datetime'],
            'group' => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_public' => ['nullable', 'boolean'],
        ]);

        $setting = SystemSetting::create($validated + [
            'is_public' => $request->boolean('is_public'),
            'updated_by' => $request->user()->id,
        ]);
        $audit->record('setting.created', $setting, null, $audit->snapshot($setting), $request);

        return back()->with('success', 'Setting created.');
    }

    public function destroy(Request $request, SystemSetting $setting, AuditService $audit): RedirectResponse
    {
        $before = $audit->snapshot($setting);
        $audit->record('setting.deleted', $setting, $before, null, $request);
        $setting->delete();

        return back()->with('success', 'Setting removed.');
    }
}
