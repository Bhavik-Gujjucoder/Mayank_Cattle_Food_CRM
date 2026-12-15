<?php

namespace App\Exports;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class WeeklyReportWorkbook implements WithMultipleSheets
{
    /**
     * @param  list<array{date: Carbon, report: \App\Models\WeeklyReport|null}>  $days
     * @param  array{mode: string, date: string|null, date_from: string|null, date_to: string|null, order_type?: string|null}  $filters
     */
    public function __construct(
        protected array $days,
        protected array $filters,
    ) {}

    public function sheets(): array
    {
        return [
            new WeeklyReportSimpleSheet($this->days, $this->filters),
            new WeeklyReportExport($this->days, $this->filters),
        ];
    }
}
