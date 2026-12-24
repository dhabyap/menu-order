<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Someone asking for a store through the landing page. A platform admin turns
 * it into a store by hand.
 */
class StoreApplication extends Model
{
    protected $fillable = ['store_name', 'owner_name', 'whatsapp', 'note', 'status', 'store_id'];
}
