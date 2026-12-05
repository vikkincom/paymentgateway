<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    protected $fillable = ['name', 'receiving_address'];

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->where('purpose','sale');
    }
}
