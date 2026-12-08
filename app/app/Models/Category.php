<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Kategori produk untuk katalog kedai.
 */
class Category extends Model
{
    use HasFactory;

    protected $table = 'categories';

    protected $fillable = [
        'store_id',
        'name',
        'slug',
        'sort_order',
        'active',
        'description',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Auto-generate slug from name when creating/updating.
     */
    protected static function booted(): void
    {
        static::saving(function (self $category) {
            if ($category->isDirty('name') && empty($category->slug)) {
                $category->slug = Str::slug($category->name);
            }
        });
    }

    /**
     * Store that owns this category.
     */
    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Products belonging to this category.
     */
    public function products()
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Scope: only active categories.
     */
    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    /**
     * Scope: ordered by sort_order then name.
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
