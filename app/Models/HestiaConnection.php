<?php
namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class HestiaConnection extends Model
{
    use BelongsToUser;
    protected $fillable = ['label', 'panel_url', 'access_key', 'secret_key'];
    protected $hidden = ['access_key', 'secret_key'];
    public function emailDomains(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(EmailDomain::class); }
    protected function casts(): array
    {
        return ['access_key' => 'encrypted', 'secret_key' => 'encrypted'];
    }
}
