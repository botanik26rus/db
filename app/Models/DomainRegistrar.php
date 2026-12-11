<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DomainRegistrar extends Model
{
    protected $fillable = ['name', 'website'];

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }
}
