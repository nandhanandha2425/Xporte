<?php

namespace App\Filament\Admin\Pages;

use App\Auth\Permissions;
use App\Domain\Quotations\QuotationReports;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;

class Reports extends Page
{
    protected string $view = 'filament.admin.pages.reports';

    public static function canAccess(): bool
    {
        return Gate::allows(Permissions::REPORTS_VIEW);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    protected function getViewData(): array
    {
        return ['report' => app(QuotationReports::class)->snapshot($this->staff())];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')->label('Export CSV')
                ->authorize(fn (): bool => static::canAccess() && Gate::allows(Permissions::REPORTS_EXPORT))
                ->action(function (QuotationReports $reports) {
                    Gate::authorize(Permissions::REPORTS_EXPORT);
                    $staff = $this->staff();
                    $report = $reports->snapshot($staff);
                    activity('quotation')->causedBy($staff)->event('reports_exported')->log('Exported marketplace reports');

                    return response()->streamDownload(function () use ($report): void {
                        $output = fopen('php://output', 'wb');
                        if ($output === false) {
                            return;
                        }

                        fputcsv($output, ['Report', 'Group', 'Metric', 'Value'], escape: '');
                        foreach ($report['funnel'] as $row) {
                            fputcsv($output, ['Quotation funnel', $row['stage'], 'Quotations', $row['count']], escape: '');
                        }
                        foreach (['quoted' => 'Quotations sent', 'accepted' => 'Accepted quotations', 'rate' => 'Acceptance rate'] as $key => $label) {
                            fputcsv($output, ['Conversion', '', $label, $report['conversion'][$key]], escape: '');
                        }
                        foreach ($report['suppliers'] as $row) {
                            foreach (['assigned' => 'Briefs', 'responded' => 'Responses', 'on_time' => 'On time', 'response_rate' => 'Response rate', 'on_time_rate' => 'On-time rate'] as $key => $label) {
                                fputcsv($output, ['Supplier responses', self::csvLabel($row['name']), $label, $row[$key]], escape: '');
                            }
                        }
                        foreach ($report['products'] as $row) {
                            fputcsv($output, ['Published products', self::csvLabel($row['category']), $row['type'], $row['count']], escape: '');
                        }
                        if ($report['margin'] !== null) {
                            foreach (['subtotal' => 'Accepted subtotal (INR)', 'cost' => 'Supplier cost (INR)', 'amount' => 'Margin (INR)'] as $key => $label) {
                                fputcsv($output, ['Margin', '', $label, $report['margin'][$key]], escape: '');
                            }
                        }
                        fclose($output);
                    }, 'marketplace-reports-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
                }),
        ];
    }

    private function staff(): User
    {
        $staff = auth()->user();
        abort_unless($staff instanceof User, 403);

        return $staff;
    }

    private static function csvLabel(string $text): string
    {
        return preg_match('/^[\s\p{Z}\x00-\x1f]*[=+\-@]|^[\x00-\x1f]/u', $text) === 1 ? "'".$text : $text;
    }
}
