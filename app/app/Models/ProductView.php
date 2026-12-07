<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductView extends Model
{
    use HasFactory;

    protected $table = 'product_views';

    /**
     * The aggregation table stores no created_at / updated_at columns.
     */
    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'session_id',
        'view_date',
        'count',
    ];

    protected $casts = [
        'view_date' => 'date',
        'count' => 'integer',
    ];
}
