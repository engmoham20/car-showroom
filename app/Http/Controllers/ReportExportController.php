<?php

namespace App\Http\Controllers;

use App\Reports\ReportRegistry;
use App\Services\ActivityLogger;
use App\Services\ReportExporter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Mpdf\Mpdf;

class ReportExportController extends Controller
{
    public function __invoke(Request $request, string $key, string $format, ReportExporter $exporter): Response|View
    {
        $user = auth()->user();
        abort_unless(ReportRegistry::find($key), 404);

        abort_unless($user->can(match ($format) {
            'print' => 'reports.print',
            default => 'reports.export',
        }), 403);
        abort_if($format === 'pdf' && ! class_exists(Mpdf::class), 503, 'تصدير PDF يتطلب تثبيت حزمة mPDF.');

        $input = (array) $request->query('f', []);
        $def = ReportRegistry::find($key);
        abort_if(ReportRegistry::missingRequired($def, $input) !== [], 422, 'حدد الفلاتر المطلوبة قبل التصدير.');

        [$result, $filters, $def] = ReportRegistry::run($key, $input, $user);
        $meta = $exporter->meta($result, $filters, $def, $user->name);

        ActivityLogger::log('export', 'reports', null, "تقرير «{$result->title}» ({$format})");

        if ($format === 'print') {
            return view('reports.print', ['result' => $result, 'meta' => $meta]);
        }

        $stamp = now()->format('Ymd-His');

        if ($format === 'pdf') {
            return response($exporter->pdf($result, $meta), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"report-{$key}-{$stamp}.pdf\"",
            ]);
        }

        return response($exporter->excel($result, $meta), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"report-{$key}-{$stamp}.xlsx\"",
        ]);
    }
}
