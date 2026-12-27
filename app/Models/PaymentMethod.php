<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class PaymentMethod extends Model
{
    use HasFactory;

    protected $table = 'payment_methods';
    protected $primaryKey = 'uid';
    public $timestamps = false;
    protected $guarded = ['uid'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** Tender types shown on Cash / Barcode POS. Cash stays first as the default. */
    public const POS_TENDER_NAMES = ['Cash', 'EasyPaisa', 'JazzCash', 'UPaisa'];

    public static function ensurePosTenders(): void
    {
        foreach (self::POS_TENDER_NAMES as $name) {
            $row = self::query()
                ->whereRaw('LOWER(payment_method_name) = ?', [mb_strtolower($name)])
                ->orderBy('uid')
                ->first();

            if (!$row) {
                self::query()->create([
                    'payment_method_name' => $name,
                    'is_active' => true,
                ]);
                continue;
            }

            if (!$row->is_active) {
                $row->is_active = true;
                $row->save();
            }
        }
    }

    /**
     * @return Collection<int, self>
     */
    public static function posTenders(): Collection
    {
        try {
            self::ensurePosTenders();
        } catch (\Throwable $e) {
            Log::warning('Could not ensure POS payment methods: '.$e->getMessage());
        }

        $order = array_map('mb_strtolower', self::POS_TENDER_NAMES);

        return self::query()
            ->where('is_active', true)
            ->get()
            ->filter(function (self $method) use ($order) {
                return in_array(mb_strtolower((string) $method->payment_method_name), $order, true);
            })
            ->sortBy(function (self $method) use ($order) {
                return array_search(mb_strtolower((string) $method->payment_method_name), $order, true);
            })
            ->values();
    }
}
