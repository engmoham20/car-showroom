<?php

namespace App\Livewire\Reports;

use App\Livewire\Concerns\AuthorizesPermissions;
use App\Reports\ReportRegistry;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('مركز التقارير')]
class Index extends Component
{
    use AuthorizesPermissions;

    public string $search = '';

    public function mount(): void
    {
        $this->ensureCan('reports.view');
    }

    public function render()
    {
        $term = trim($this->search);
        $groups = [];

        foreach (ReportRegistry::accessible(auth()->user()) as $group => $reports) {
            $filtered = array_values(array_filter($reports, fn ($r) => $term === '' || str_contains($r['title'].' '.$r['description'], $term)));
            if ($filtered) {
                $groups[$group] = $filtered;
            }
        }

        return view('livewire.reports.index', ['groups' => $groups]);
    }
}
