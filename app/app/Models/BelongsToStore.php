<?php

namespace App\Models;

use App\Support\CurrentStore;

/**
 * Limits a model to the current store and stamps new rows with it.
 */
trait BelongsToStore
{
    protected static function bootBelongsToStore(): void
    {
        static::addGlobalScope('store', fn ($query) => $query->where($query->getModel()->getTable().'.store_id', CurrentStore::id()));
        static::creating(fn ($model) => $model->store_id ??= CurrentStore::id());
    }
}
