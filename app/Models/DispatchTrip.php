<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DispatchTrip extends Model
{
    use SoftDeletes;

    protected $table = 'dispatch_trips';

    protected $guarded = [];

    protected $casts = [
        'dispatch_date'        => 'date',
        'status'               => 'integer',
        'partial_paid_amount'  => 'decimal:2',
        'less_freight_per_qty' => 'decimal:2',
        'accrued_late_fee'     => 'decimal:2',
    ];

    public function statusBadge(bool $withPaidAmount = false): string
    {
        $badge = match ((int) $this->status) {
            DispatchManagement::STATUS_PAID    => '<span class="badge bg-success-light text-success">Paid</span>',
            DispatchManagement::STATUS_PARTIAL => '<span class="badge bg-warning-light text-warning">Partial Payment</span>',
            default                            => '<span class="badge bg-danger-light text-danger">Unpaid</span>',
        };

        if ($withPaidAmount && (int) $this->status === DispatchManagement::STATUS_PARTIAL && $this->partial_paid_amount !== null) {
            $badge .= '<small class="d-block text-muted mt-1">Paid ₹ '.number_format((float) $this->partial_paid_amount, 2).'</small>';
        }

        return $badge;
    }

    public function dealer()
    {
        return $this->belongsTo(DealerManagement::class, 'dealer_id');
    }

    public function report()
    {
        return $this->belongsTo(WeeklyReport::class, 'weekly_report_id');
    }

    public function transporter()
    {
        return $this->belongsTo(User::class, 'transport_id');
    }

    public function weeklyItems()
    {
        return $this->hasMany(WeeklyReportItem::class, 'dispatch_trip_id')->orderBy('id');
    }

    public function dispatches()
    {
        return $this->hasMany(DispatchManagement::class, 'dispatch_trip_id')->orderBy('id');
    }

    public function lateFeeDispatch()
    {
        return $this->belongsTo(DispatchManagement::class, 'late_fee_dispatch_id');
    }

    public function label(): string
    {
        return 'DD-'.$this->id;
    }

    /** Trip number, with the office reference when one was entered. */
    public function displayLabel(): string
    {
        $reference = trim((string) $this->reference);

        return $reference === '' ? $this->label() : $this->label().' · '.$reference;
    }

    /** Same label, with the reference wrapped so it can be shown in red. */
    public function displayLabelHtml(): string
    {
        return self::formatHtml($this->displayLabel());
    }

    public static function formatHtml(string $text): string
    {
        $html = '';
        $offset = 0;
        if (preg_match_all('/DD-\d+ · .+?(?=, DD-\d+|$)/u', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$chunk, $position]) {
                if ($position > $offset) {
                    $html .= e(substr($text, $offset, $position - $offset));
                }
                [$trip, $reference] = explode(' · ', $chunk, 2);
                $html .= e($trip).' · <span class="trip-reference-text">'.e($reference).'</span>';
                $offset = $position + strlen($chunk);
            }
        }
        if ($offset < strlen($text)) {
            $html .= e(substr($text, $offset));
        }

        return $html;
    }

    /** Name, city, and address typed for this trip's bill. Empty when the dealer is billed. */
    public function billToText(): string
    {
        return collect([$this->bill_to_name, $this->bill_to_city, $this->bill_to_address])
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->implode(', ');
    }
}
