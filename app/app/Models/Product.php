<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Produk menu kedai.
 */
class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    protected $fillable = [
        'store_id',
        'category_id',
        'prototype_id',
        'name',
        'description',
        'price',
        'tone',
        'icon',
        'labels',
        'options',
        'available',
        'is_recommended',
        'sort_order',
        'image_path',
    ];

    protected $casts = [
        'available' => 'boolean',
        'is_recommended' => 'boolean',
        'labels' => 'array',
        'options' => 'array',
    ];

    /**
     * Store that owns this product.
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Category this product belongs to.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Scope: only available products.
     */
    public function scopeAvailable($query)
    {
        return $query->where('available', true);
    }

    /**
     * Scope: ordered by sort_order then name.
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
