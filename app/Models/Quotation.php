<?php

namespace App\Models;

use App\Support\IndianAmountInWords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** A fee quotation for a client (Billing → Quotations). Items: [{service, description, billing, amount}]. */
class Quotation extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'rejected' => 'Not accepted'];

    public const AMOUNT_MODES = ['both' => 'Fee for each service and total', 'items' => 'Fee for each service only', 'total' => 'Total only (lump sum)'];

    protected $fillable = ['quotation_number', 'client_id', 'client_name', 'address', 'gstin_pan', 'attention', 'quote_date', 'valid_days', 'fy',
        'intro', 'items', 'amount_mode', 'total_amount', 'total_overridden', 'terms', 'status', 'notes', 'created_by'];

    protected $casts = ['items' => 'array', 'quote_date' => 'date', 'total_amount' => 'float', 'total_overridden' => 'boolean', 'valid_days' => 'integer'];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function itemsTotal(): float
    {
        return round(array_sum(array_map(fn ($i) => (float) ($i['amount'] ?? 0), $this->items ?? [])), 2);
    }

    public function showItemAmounts(): bool
    {
        return $this->amount_mode !== 'total';
    }

    public function showTotal(): bool
    {
        return $this->amount_mode !== 'items';
    }

    public function validUntil(): Carbon
    {
        return $this->quote_date->copy()->addDays($this->valid_days);
    }

    public function amountInWords(): string
    {
        return IndianAmountInWords::rupees($this->total_amount);
    }

    public static function fyFor(Carbon $d): string
    {
        $y = $d->month >= 4 ? $d->year : $d->year - 1;

        return $y.'-'.substr((string) ($y + 1), -2);
    }

    /** QT/2026-27/001 — numbered per financial year. */
    public static function nextNumber(?Carbon $date = null): string
    {
        $fy = self::fyFor($date ?? Carbon::today());
        $prefix = 'QT/'.$fy.'/';
        $last = self::query()->where('quotation_number', 'like', $prefix.'%')->pluck('quotation_number')
            ->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }
}
