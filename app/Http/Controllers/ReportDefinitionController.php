<?php

namespace App\Http\Controllers;

use App\Models\ReportDefinition;
use App\Services\ReportBuilderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ReportDefinitionController extends Controller
{
    public function index(Request $request, ReportBuilderService $builder): View
    {
        $schoolId = $this->schoolId();
        $canManage = (bool) $request->user()?->hasPermission('reports.custom');

        $definitions = ReportDefinition::query()
            ->where('school_id', $schoolId)
            ->with(['creator', 'updater'])
            ->orderBy('name')
            ->get();

        $editing = null;
        $editingId = $request->integer('edit');

        if ($canManage && $editingId > 0) {
            $editing = ReportDefinition::query()
                ->where('school_id', $schoolId)
                ->findOrFail($editingId);
        }

        return view('reports.custom.index', [
            'definitions' => $definitions,
            'options' => $builder->filterOptions($schoolId),
            'types' => ReportDefinition::TYPES,
            'schedules' => ReportDefinition::SCHEDULES,
            'filterLines' => $definitions->mapWithKeys(
                fn (ReportDefinition $definition): array => [$definition->id => $builder->describeFilters($definition)]
            ),
            'snapshots' => $definitions->mapWithKeys(
                fn (ReportDefinition $definition): array => [$definition->id => $builder->hasSnapshot($definition)]
            ),
            'editing' => $editing,
            'canManage' => $canManage,
        ]);
    }

    public function store(Request $request, ReportBuilderService $builder): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $data = $this->validatedData($request, $builder, $schoolId);

        $definition = ReportDefinition::query()->create([
            'school_id' => $schoolId,
            'name' => $data['name'],
            'type' => $data['type'],
            'filters' => $data['filters'],
            'schedule' => $data['schedule'],
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        $this->audit('report.definition_created', $definition, "Created custom report {$definition->name}", [], [
            'type' => $definition->type,
            'filters' => $definition->filters ?? [],
            'schedule' => $definition->schedule,
        ]);

        return redirect()->route('reports.custom.index')->with('success', 'Custom report saved.');
    }

    public function update(Request $request, ReportDefinition $definition, ReportBuilderService $builder): RedirectResponse
    {
        $this->ensureTenant($definition);
        $schoolId = $this->schoolId();
        $data = $this->validatedData($request, $builder, $schoolId, $definition);

        $old = [
            'name' => $definition->name,
            'type' => $definition->type,
            'filters' => $definition->filters ?? [],
            'schedule' => $definition->schedule,
        ];

        $filtersChanged = $old['type'] !== $data['type'] || $old['filters'] !== $data['filters'];
        $hadSnapshot = $builder->hasSnapshot($definition);

        if ($filtersChanged) {
            $builder->clearSnapshot($definition);
        }

        $definition->update([
            'name' => $data['name'],
            'type' => $data['type'],
            'filters' => $data['filters'],
            'schedule' => $data['schedule'],
            'updated_by' => $request->user()?->id,
        ]);

        $this->audit('report.definition_updated', $definition, "Updated custom report {$definition->name}", $old, [
            'name' => $definition->name,
            'type' => $definition->type,
            'filters' => $definition->filters ?? [],
            'schedule' => $definition->schedule,
            'snapshot_cleared' => $filtersChanged && $hadSnapshot,
        ]);

        return redirect()->route('reports.custom.index')->with(
            'success',
            $filtersChanged && $hadSnapshot
                ? 'Custom report updated. The previous local snapshot was cleared because the definition changed.'
                : 'Custom report updated.'
        );
    }

    public function destroy(ReportDefinition $definition, ReportBuilderService $builder): RedirectResponse
    {
        $this->ensureTenant($definition);
        $name = $definition->name;

        $builder->clearSnapshot($definition);
        $this->audit('report.definition_deleted', $definition, "Deleted custom report {$name}", [
            'name' => $name,
            'type' => $definition->type,
            'filters' => $definition->filters ?? [],
            'schedule' => $definition->schedule,
        ], []);

        $definition->delete();

        return redirect()->route('reports.custom.index')->with('success', 'Custom report deleted.');
    }

    public function preview(ReportDefinition $definition, ReportBuilderService $builder): View
    {
        $this->ensureTenant($definition);

        return view('reports.custom.preview', [
            'definition' => $definition->load(['creator', 'updater']),
            'preview' => $builder->preview($definition),
            'filterLines' => $builder->describeFilters($definition),
            'snapshotAvailable' => $builder->hasSnapshot($definition),
        ]);
    }

    public function export(ReportDefinition $definition, ReportBuilderService $builder): StreamedResponse
    {
        $this->ensureTenant($definition);

        return $builder->download($definition);
    }

    public function snapshot(ReportDefinition $definition, ReportBuilderService $builder): RedirectResponse
    {
        $this->ensureTenant($definition);

        try {
            $count = $builder->generateSnapshot($definition);
        } catch (Throwable $exception) {
            $builder->markSnapshotFailed($definition, $exception);
            $message = trim($exception->getMessage()) ?: $exception::class;

            return redirect()
                ->route('reports.custom.preview', $definition)
                ->with('error', 'Snapshot generation failed: '.$message);
        }

        return redirect()
            ->route('reports.custom.preview', $definition)
            ->with('success', "Local CSV snapshot generated with {$count} row(s).");
    }

    public function downloadSnapshot(ReportDefinition $definition, ReportBuilderService $builder): BinaryFileResponse
    {
        $this->ensureTenant($definition);

        return $builder->downloadSnapshot($definition);
    }

    /**
     * Validate and normalize a create or update request.
     *
     * @return array{name: string, type: string, schedule: string, filters: array<string, int|string>}
     */
    protected function validatedData(
        Request $request,
        ReportBuilderService $builder,
        int $schoolId,
        ?ReportDefinition $definition = null,
    ): array {
        $rawName = $request->input('name');

        if (is_string($rawName)) {
            $request->merge(['name' => trim($rawName)]);
        }

        $nameRule = Rule::unique('report_definitions', 'name')->where('school_id', $schoolId);

        if ($definition !== null) {
            $nameRule->ignore($definition->id);
        }

        $rawType = $request->input('type');
        $type = is_string($rawType) ? $rawType : '';
        $filterInput = $request->input('filters', []);
        $filterInput = is_array($filterInput) ? $filterInput : [];

        $rules = [
            'name' => ['required', 'string', 'max:120', $nameRule],
            'type' => ['required', Rule::in(array_keys(ReportDefinition::TYPES))],
            'schedule' => ['required', Rule::in(array_keys(ReportDefinition::SCHEDULES))],
            'filters' => ['nullable', 'array'],
        ];

        foreach ($builder->filterRules($type, $schoolId, $filterInput, 'filters.') as $field => $fieldRules) {
            $rules['filters.'.$field] = $fieldRules;
        }

        $data = $request->validate($rules);
        $validatedType = (string) $data['type'];

        return [
            'name' => trim((string) $data['name']),
            'type' => $validatedType,
            'schedule' => (string) $data['schedule'],
            'filters' => $builder->normalizeFilters($validatedType, $data['filters'] ?? []),
        ];
    }
}
