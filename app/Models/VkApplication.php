<?php
namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VkApplication extends Model
{
    use BelongsToUser;
    protected $guarded = ['id','user_id'];
    protected $hidden = ['client_secret','service_token'];
    protected $casts = ['client_secret'=>'encrypted','service_token'=>'encrypted'];
    public const MODES = ['classic'=>'Классический OAuth','vkid'=>'VK ID / PKCE'];
    public const CLASSIC_SCOPES = ['notify','friends','photos','audio','video','stories','pages','status','notes','wall','wallmenu','ads','offline','docs','groups','notifications','stats','email','market','messages','offers','questions','+256'];
    public const VKID_SCOPES = ['vkid.personal_info','email','phone'];
    // Extra VK API scopes are request candidates, not a guarantee of VK ID access.
    public static function scopeOptionsFor(?string $mode): array
    {
        return $mode === 'vkid' ? array_values(array_unique(array_merge(self::VKID_SCOPES, array_diff(self::CLASSIC_SCOPES, ['+256'])))) : self::CLASSIC_SCOPES;
    }
    public function usesBlankRedirect(): bool
    {
        if ($this->mode !== 'classic') return false;
        $parts = explode(',', $this->requestedScope());
        return in_array('messages', $parts, true)
            || (count($parts) === 1 && ctype_digit($parts[0]) && (((int)$parts[0] & 4096) !== 0));
    }
    public function tokens(): HasMany { return $this->hasMany(VkAccountToken::class); }
    public function requestedScope(): string
    {
        $parts = preg_split('/[\s,]+/', trim((string)$this->scope), -1, PREG_SPLIT_NO_EMPTY);
        return implode($this->mode === 'vkid' ? ' ' : ',', array_unique($parts));
    }
}
