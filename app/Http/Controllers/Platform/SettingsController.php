<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /**
     * Platform-wide settings are stored in the key/value `system_settings` table.
     *
     * @var array<string, string>
     */
    public const KEYS = [
        'platform_name' => 'general',
        'support_email' => 'support',
        'support_phone' => 'support',
        'maintenance_notice' => 'maintenance',
    ];

    public function index(Request $request): View
    {
        return view('platform.settings.index', [
            'settings' => $this->currentSettings(),
            'canManage' => $request->user()->hasPermission('platform.settings.manage'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'platform_name' => ['required', 'string', 'max:80'],
            'support_email' => ['nullable', 'email', 'max:150'],
            'support_phone' => ['nullable', 'string', 'max:30'],
            'maintenance_notice' => ['nullable', 'string', 'max:500'],
        ]);

        $old = $this->currentSettings();

        foreach (self::KEYS as $key => $group) {
            SystemSetting::put($key, trim((string) ($data[$key] ?? '')), $group);
        }

        $new = $this->currentSettings();

        $this->audit(
            'platform.settings_updated',
            null,
            'Platform settings updated',
            $old,
            $new,
        );

        return back()->with('success', 'Platform settings saved. The maintenance notice is shown to signed-in users immediately.');
    }

    /**
     * @return array<string, string>
     */
    protected function currentSettings(): array
    {
        return [
            'platform_name' => (string) SystemSetting::get('platform_name', config('app.name', 'IEMS')),
            'support_email' => (string) SystemSetting::get('support_email', ''),
            'support_phone' => (string) SystemSetting::get('support_phone', ''),
            'maintenance_notice' => (string) SystemSetting::get('maintenance_notice', ''),
        ];
    }
}
