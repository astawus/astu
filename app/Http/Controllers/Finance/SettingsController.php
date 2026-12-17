<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /**
     * Finance configuration is stored in the school `settings` JSON so every
     * school controls its own payment instructions.
     *
     * @var array<int, string>
     */
    public const KEYS = [
        'payment_instructions',
        'payment_contact',
    ];

    public function index(Request $request): View
    {
        $school = $this->currentSchool();

        abort_unless($school, 403, 'Select or switch to a school before opening its finance settings.');

        return view('finance.settings', [
            'school' => $school,
            'paymentInstructions' => (string) $school->setting('payment_instructions', ''),
            'paymentContact' => (string) $school->setting('payment_contact', ''),
            'canManage' => $request->user()->hasPermission('finance.configure'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $school = $this->currentSchool();

        abort_unless($school, 403, 'Select or switch to a school before opening its finance settings.');

        $data = $request->validate([
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
            'payment_contact' => ['nullable', 'string', 'max:150'],
        ]);

        $old = [
            'payment_instructions' => (string) $school->setting('payment_instructions', ''),
            'payment_contact' => (string) $school->setting('payment_contact', ''),
        ];

        $settings = $school->settings ?? [];

        foreach (self::KEYS as $key) {
            $settings[$key] = trim((string) ($data[$key] ?? ''));
        }

        $school->update(['settings' => $settings]);

        $this->audit(
            'finance.settings_updated',
            $school,
            "Finance payment instructions updated for {$school->name}",
            $old,
            [
                'payment_instructions' => $settings['payment_instructions'],
                'payment_contact' => $settings['payment_contact'],
            ],
        );

        return back()->with('success', 'Finance payment instructions saved. They are shown to students and guardians on their invoice pages.');
    }
}
