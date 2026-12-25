<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ProductView extends Model
{
    use HasFactory;

    protected $table = 'product_views';

    /**
     * The aggregation table stores no created_at / updated_at columns.
     */
    public $timestamps = false;

    protected $fillable = [
        'store_id',
        'product_id',
        'session_id',
        'view_date',
        'count',
    ];

    protected $casts = [
        'view_date' => 'date',
        'count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (ProductView $view): void {
            if ($view->store_id === null && $view->product_id !== null) {
                $view->store_id = DB::table('products')->where('id', $view->product_id)->value('store_id');
            }
        });
    }
}
