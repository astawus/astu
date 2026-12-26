@php
    $value = function (string $field, mixed $fallback = null) use ($definition, $useOld) {
        $modelValue = $definition->getAttribute($field) ?? $fallback;

        return $useOld ? old($field, $modelValue) : $modelValue;
    };
    $activeValue = $useOld
        ? (string) old('is_active', $definition->is_active ? '1' : '0')
        : (string) ($definition->is_active ? '1' : '0');
    $selectedCategory = (string) $value('category', 'performance');
    $selectedMetric = (string) $value('metric_key', 'student_enrollment');
    $selectedUnit = (string) $value('unit', 'percent');
    $selectedQuality = (string) $value('data_quality', 'partial');
    $selectedDirection = (string) $value('threshold_direction', 'at_least');
@endphp

<div class="col-md-4">
    <label class="form-label" for="{{ $prefix }}-code">Code *</label>
    <input id="{{ $prefix }}-code" name="code" value="{{ $value('code') }}" class="form-control form-control-sm" required maxlength="40" aria-label="Code">
</div>
<div class="col-md-8">
    <label class="form-label" for="{{ $prefix }}-name">Name *</label>
    <input id="{{ $prefix }}-name" name="name" value="{{ $value('name') }}" class="form-control form-control-sm" required maxlength="150" aria-label="Name">
</div>
<div class="col-md-6">
    <label class="form-label" for="{{ $prefix }}-category">Category *</label>
    <select id="{{ $prefix }}-category" name="category" class="form-select form-select-sm" required aria-label="Category">
        @foreach ($categories as $categoryKey => $categoryLabel)
            <option value="{{ $categoryKey }}" @selected($selectedCategory === $categoryKey)>{{ $categoryLabel }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-6">
    <label class="form-label" for="{{ $prefix }}-metric_key">Computed metric key *</label>
    <select id="{{ $prefix }}-metric_key" name="metric_key" class="form-select form-select-sm" required aria-label="Computed metric key">
        @foreach ($metrics as $metricKey => $metric)
            <option value="{{ $metricKey }}" @selected($selectedMetric === $metricKey)>{{ $metric['name'] }} ({{ $metricKey }})</option>
        @endforeach
    </select>
    <div class="form-text">The observed value is always computed from recorded data using this fixed metric key. The calculation method text is documentation only; arbitrary formulas are not executed.</div>
</div>
<div class="col-12">
    <label class="form-label" for="{{ $prefix }}-definition">Definition</label>
    <textarea id="{{ $prefix }}-definition" name="definition" rows="2" class="form-control form-control-sm" maxlength="2000" aria-label="Definition">{{ $value('definition') }}</textarea>
</div>
<div class="col-md-6">
    <label class="form-label" for="{{ $prefix }}-numerator_label">Numerator label</label>
    <input id="{{ $prefix }}-numerator_label" name="numerator_label" value="{{ $value('numerator_label') }}" class="form-control form-control-sm" maxlength="150" aria-label="Numerator label">
</div>
<div class="col-md-6">
    <label class="form-label" for="{{ $prefix }}-denominator_label">Denominator label</label>
    <input id="{{ $prefix }}-denominator_label" name="denominator_label" value="{{ $value('denominator_label') }}" class="form-control form-control-sm" maxlength="150" aria-label="Denominator label">
</div>
<div class="col-md-6">
    <label class="form-label" for="{{ $prefix }}-calculation_method">Calculation method</label>
    <input id="{{ $prefix }}-calculation_method" name="calculation_method" value="{{ $value('calculation_method') }}" class="form-control form-control-sm" maxlength="200" aria-label="Calculation method">
</div>
<div class="col-md-6">
    <label class="form-label" for="{{ $prefix }}-data_source">Data source</label>
    <input id="{{ $prefix }}-data_source" name="data_source" value="{{ $value('data_source') }}" class="form-control form-control-sm" maxlength="150" aria-label="Data source">
</div>
<div class="col-md-6">
    <label class="form-label" for="{{ $prefix }}-reporting_period">Reporting period</label>
    <input id="{{ $prefix }}-reporting_period" name="reporting_period" value="{{ $value('reporting_period') }}" class="form-control form-control-sm" maxlength="150" aria-label="Reporting period">
</div>
<div class="col-md-6">
    <label class="form-label" for="{{ $prefix }}-responsible_unit">Responsible unit</label>
    <input id="{{ $prefix }}-responsible_unit" name="responsible_unit" value="{{ $value('responsible_unit') }}" class="form-control form-control-sm" maxlength="120" aria-label="Responsible unit">
</div>
<div class="col-md-4">
    <label class="form-label" for="{{ $prefix }}-performance_threshold">Performance threshold</label>
    <input id="{{ $prefix }}-performance_threshold" type="number" step="0.01" name="performance_threshold" value="{{ $value('performance_threshold') }}" class="form-control form-control-sm" aria-label="Performance threshold">
</div>
<div class="col-md-4">
    <label class="form-label" for="{{ $prefix }}-threshold_direction">Threshold direction</label>
    <select id="{{ $prefix }}-threshold_direction" name="threshold_direction" class="form-select form-select-sm" aria-label="Threshold direction">
        @foreach ($directions as $directionKey => $directionLabel)
            <option value="{{ $directionKey }}" @selected($selectedDirection === $directionKey)>{{ $directionLabel }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-4">
    <label class="form-label" for="{{ $prefix }}-unit">Unit *</label>
    <select id="{{ $prefix }}-unit" name="unit" class="form-select form-select-sm" required aria-label="Unit">
        @foreach ($units as $unit)
            <option value="{{ $unit }}" @selected($selectedUnit === $unit)>{{ ucfirst($unit) }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-4">
    <label class="form-label" for="{{ $prefix }}-data_quality">Data quality status *</label>
    <select id="{{ $prefix }}-data_quality" name="data_quality" class="form-select form-select-sm" required aria-label="Data quality status">
        @foreach ($qualities as $quality)
            <option value="{{ $quality }}" @selected($selectedQuality === $quality)>{{ ucfirst($quality) }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-4">
    <label class="form-label" for="{{ $prefix }}-sort_order">Display order</label>
    <input id="{{ $prefix }}-sort_order" type="number" min="0" max="10000" step="1" name="sort_order" value="{{ $value('sort_order', 0) }}" class="form-control form-control-sm" aria-label="Display order">
</div>
<div class="col-md-4 d-flex align-items-end">
    <div class="form-check mb-2">
        <input type="hidden" name="is_active" value="0">
        <input class="form-check-input" type="checkbox" id="{{ $prefix }}-is_active" name="is_active" value="1" @checked($activeValue === '1') aria-label="Active indicator definition">
        <label class="form-check-label" for="{{ $prefix }}-is_active">Active (shown on M&amp;E dashboard)</label>
    </div>
</div>
