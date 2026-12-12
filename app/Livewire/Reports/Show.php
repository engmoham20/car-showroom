<?php

namespace App\Livewire\Reports;

use App\Livewire\Concerns\AuthorizesPermissions;
use App\Reports\FilterSet;
use App\Reports\ReportRegistry;
use Livewire\Component;
use Mpdf\Mpdf;

class Show extends Component
{
    use AuthorizesPermissions;

    public string $reportKey;

    /** القيم قيد التحرير في النموذج */
    public array $filters = [];

    /** القيم المطبقة فعلياً على التقرير والتصدير */
    public array $applied = [];

    public function mount(string $reportKey): void
    {
        $this->ensureCan('reports.view');

        $def = ReportRegistry::find($reportKey);
        abort_unless($def, 404);
        abort_unless(ReportRegistry::canView(auth()->user(), $def), 403);

        $this->reportKey = $reportKey;
        $this->filters = $def['defaults'] ?? [];
        $this->applied = $this->filters;
    }

    public function apply(): void
    {
        $this->applied = array_filter($this->filters, fn ($v) => $v !== null && $v !== '');
    }

    public function resetFilters(): void
    {
        $def = ReportRegistry::find($this->reportKey);
        $this->filters = $def['defaults'] ?? [];
        $this->applied = $this->filters;
    }

    public function render()
    {
        $user = auth()->user();
        $def = ReportRegistry::find($this->reportKey);

        $missing = ReportRegistry::missingRequired($def, $this->applied);
        $result = null;
        $filterSet = FilterSet::make($this->applied, $def['defaults'] ?? []);

        if ($missing === []) {
            [$result, $filterSet] = ReportRegistry::run($this->reportKey, $this->applied, $user);
        }

        $urlFilters = ['f' => $this->applied];

        return view('livewire.reports.show', [
            'def' => $def,
            'filterDefs' => ReportRegistry::filterDefinitions($def),
            'result' => $result,
            'filterSet' => $filterSet,
            'missing' => $missing,
            'ranges' => FilterSet::RANGES,
            'canExport' => $user->can('reports.export'),
            'canPdf' => class_exists(Mpdf::class),
            'canPrint' => $user->can('reports.print'),
            'pdfUrl' => route('reports.export', ['key' => $this->reportKey, 'format' => 'pdf'] + $urlFilters),
            'excelUrl' => route('reports.export', ['key' => $this->reportKey, 'format' => 'excel'] + $urlFilters),
            'printUrl' => route('reports.export', ['key' => $this->reportKey, 'format' => 'print'] + $urlFilters),
        ])->title($def['title']);
    }
}
