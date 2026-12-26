<?php

namespace App\Http\Controllers;

use App\Models\EducationalIndicator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IndicatorController extends Controller
{
    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();

        $query = EducationalIndicator::query()->where('school_id', $schoolId);

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('period', 'like', "%{$search}%");
            });
        }

        if ($quality = $request->string('data_quality')->toString()) {
            $query->where('data_quality', $quality);
        }

        $base = EducationalIndicator::query()->where('school_id', $schoolId);

        return view('indicators.index', [
            'indicators' => $query->orderBy('name')->paginate(20)->withQueryString(),
            'units' => EducationalIndicator::UNITS,
            'qualities' => EducationalIndicator::DATA_QUALITIES,
            'thresholdDirections' => EducationalIndicator::THRESHOLD_DIRECTIONS,
            'stats' => [
                'total' => (clone $base)->count(),
                'verified' => (clone $base)->where('data_quality', 'verified')->count(),
                'flagged' => (clone $base)->where('data_quality', '!=', 'verified')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $data = $this->validated($request, $schoolId);
        $data['threshold_direction'] = $data['threshold_direction'] ?? 'at_least';

        $indicator = EducationalIndicator::query()->create([
            ...$data,
            'school_id' => $schoolId,
        ]);

        $this->audit('indicator.created', $indicator, "Educational indicator {$indicator->code} created");

        return back()->with('success', "Indicator {$indicator->name} added.");
    }

    public function update(Request $request, EducationalIndicator $indicator): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $this->authorizeIndicator($indicator);

        $data = $this->validated($request, $schoolId, $indicator);
        $data['threshold_direction'] = $data['threshold_direction'] ?? ($indicator->threshold_direction ?: 'at_least');

        $indicator->update($data);

        $this->audit('indicator.updated', $indicator, "Educational indicator {$indicator->code} updated");

        return back()->with('success', "Indicator {$indicator->name} updated.");
    }

    public function destroy(EducationalIndicator $indicator): RedirectResponse
    {
        $this->schoolId();
        $this->authorizeIndicator($indicator);

        $label = $indicator->name;
        $indicator->delete();

        $this->audit('indicator.deleted', null, "Educational indicator {$label} deleted");

        return back()->with('success', "Indicator {$label} deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, int $schoolId, ?EducationalIndicator $indicator = null): array
    {
        $unique = Rule::unique('educational_indicators', 'code')
            ->where(fn ($query) => $query->where('school_id', $schoolId));

        if ($indicator) {
            $unique->ignore($indicator->id);
        }

        return $request->validate([
            'code' => ['required', 'string', 'max:40', $unique],
            'name' => ['required', 'string', 'max:150'],
            'definition' => ['nullable', 'string', 'max:2000'],
            'numerator_label' => ['nullable', 'string', 'max:150'],
            'denominator_label' => ['nullable', 'string', 'max:150'],
            'calculation_method' => ['nullable', 'string', 'max:200'],
            'value' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000'],
            'unit' => ['required', Rule::in(EducationalIndicator::UNITS)],
            'period' => ['nullable', 'string', 'max:40'],
            'data_source' => ['nullable', 'string', 'max:150'],
            'responsible_unit' => ['nullable', 'string', 'max:120'],
            'performance_threshold' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000'],
            'threshold_direction' => ['nullable', Rule::in(array_keys(EducationalIndicator::THRESHOLD_DIRECTIONS))],
            'data_quality' => ['required', Rule::in(EducationalIndicator::DATA_QUALITIES)],
        ]);
    }

    protected function authorizeIndicator(EducationalIndicator $indicator): void
    {
        abort_unless((int) $indicator->school_id === $this->schoolId(), 404);
    }
}
