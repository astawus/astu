<?php

namespace App\Http\Controllers;

use App\Models\EducationalIndicator;
use App\Models\IndicatorDefinition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IndicatorDefinitionController extends Controller
{
    public function index(): View
    {
        $schoolId = $this->schoolId();
        $definitions = IndicatorDefinition::effectiveForSchool($schoolId);
        $storedCount = IndicatorDefinition::query()->withoutGlobalScopes()->where('school_id', $schoolId)->count();
        $active = $definitions->where('is_active', true);

        return view('indicators.definitions', [
            'definitions' => $definitions,
            'storedCount' => $storedCount,
            'metrics' => IndicatorDefinition::METRICS,
            'categories' => IndicatorDefinition::CATEGORIES,
            'units' => IndicatorDefinition::UNITS,
            'qualities' => EducationalIndicator::DATA_QUALITIES,
            'directions' => IndicatorDefinition::THRESHOLD_DIRECTIONS,
            'defaultBlank' => new IndicatorDefinition([
                'metric_key' => 'student_enrollment',
                'category' => 'access',
                'unit' => 'students',
                'data_quality' => 'partial',
                'threshold_direction' => 'at_least',
                'is_active' => true,
                'sort_order' => 0,
            ]),
            'stats' => [
                'total' => $definitions->count(),
                'active' => $active->count(),
                'stored' => $storedCount,
                'percent' => $definitions->where('unit', 'percent')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $data = $this->validated($request, $schoolId);
        $data['school_id'] = $schoolId;
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;
        $data['threshold_direction'] = $data['threshold_direction'] ?? 'at_least';
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['calculation_method'] = filled($data['calculation_method'] ?? null)
            ? $data['calculation_method']
            : (IndicatorDefinition::METRICS[$data['metric_key']]['calculation_method'] ?? null);

        $definition = IndicatorDefinition::query()->create($data);

        $this->audit('indicator_definition.created', $definition, "Indicator definition {$definition->code} created");

        return back()->with('success', "Indicator definition {$definition->name} saved.");
    }

    public function update(Request $request, IndicatorDefinition $definition): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $this->authorizeDefinition($definition);

        $data = $this->validated($request, $schoolId, $definition);

        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        } else {
            unset($data['is_active']);
        }

        if (empty($data['threshold_direction'])) {
            unset($data['threshold_direction']);
        }

        if (array_key_exists('calculation_method', $data) && blank($data['calculation_method'])) {
            $data['calculation_method'] = IndicatorDefinition::METRICS[$data['metric_key'] ?? $definition->metric_key]['calculation_method'] ?? null;
        }

        $definition->update($data);

        $this->audit('indicator_definition.updated', $definition, "Indicator definition {$definition->code} updated");

        return back()->with('success', "Indicator definition {$definition->name} updated.");
    }

    public function destroy(IndicatorDefinition $definition): RedirectResponse
    {
        $this->schoolId();
        $this->authorizeDefinition($definition);

        $label = $definition->name;
        $definition->delete();

        $this->audit('indicator_definition.deleted', null, "Indicator definition {$label} deleted");

        return back()->with('success', "Indicator definition {$label} deleted. The built-in default is shown again if one exists for that code.");
    }

    public function restoreDefaults(): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $deleted = IndicatorDefinition::query()
            ->withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->delete();

        $this->audit('indicator_definition.restored', null, "Restored default indicator definitions ({$deleted} custom row(s) removed)");

        return back()->with('success', 'Custom indicator definitions cleared; built-in default definitions restored.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, int $schoolId, ?IndicatorDefinition $definition = null): array
    {
        $unique = Rule::unique('indicator_definitions', 'code')
            ->where(fn ($query) => $query->where('school_id', $schoolId));

        if ($definition) {
            $unique->ignore($definition->id);
        }

        return $request->validate([
            'code' => ['required', 'string', 'max:40', $unique],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(IndicatorDefinition::CATEGORIES))],
            'metric_key' => ['required', Rule::in(IndicatorDefinition::metricKeys())],
            'definition' => ['nullable', 'string', 'max:2000'],
            'numerator_label' => ['nullable', 'string', 'max:150'],
            'denominator_label' => ['nullable', 'string', 'max:150'],
            'calculation_method' => ['nullable', 'string', 'max:200'],
            'data_source' => ['nullable', 'string', 'max:150'],
            'reporting_period' => ['nullable', 'string', 'max:150'],
            'responsible_unit' => ['nullable', 'string', 'max:120'],
            'performance_threshold' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000'],
            'threshold_direction' => ['nullable', Rule::in(array_keys(IndicatorDefinition::THRESHOLD_DIRECTIONS))],
            'unit' => ['required', Rule::in(IndicatorDefinition::UNITS)],
            'data_quality' => ['required', Rule::in(EducationalIndicator::DATA_QUALITIES)],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);
    }

    protected function authorizeDefinition(IndicatorDefinition $definition): void
    {
        abort_unless((int) $definition->school_id === $this->schoolId(), 404);
    }
}
