<?php

use App\Models\{OkAccount, OkAccountToken};
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ok_acc') || !DB::table('ok_acc')->exists()) return;
        $owner = config('data_ownership.legacy_owner_id') ?: 1;
        if (!ctype_digit((string)$owner) || !DB::table('users')->where('id',$owner)->exists()) {
            throw new RuntimeException('Legacy OK owner missing. Set DB_LEGACY_OWNER_ID to the intended existing user (default: 1).');
        }
        // Never mutate ok_acc. Either all rows transfer or none do. No API calls.
        DB::transaction(function () use ($owner) {
            DB::table('users')->where('id',$owner)->lockForUpdate()->first();
            DB::table('ok_acc')->orderBy('id')->chunkById(250,function ($rows) use ($owner) {
                foreach ($rows as $row) {
                    if (OkAccount::withTrashed()->ownedBy((int)$owner)->where('legacy_id',$row->id)->exists()) continue;
                    if (trim((string)$row->okid)==='' || OkAccount::withTrashed()->ownedBy((int)$owner)->where('okid',$row->okid)->exists()) {
                        throw new RuntimeException('Blank or duplicate OK identity in legacy inventory. No records imported. Resolve source conflicts before retrying.');
                    }
                    $account = new OkAccount;
                    $account->forceFill([
                        'user_id'=>(int)$owner,'legacy_id'=>$row->id,'okid'=>$row->okid,
                        'username'=>$row->username,'login'=>$row->login,'pass'=>$row->pass,
                        'desc'=>$row->desc,'time'=>$row->time,'code'=>$row->code,'friends'=>$row->friends,
                        'followers'=>$row->followers,'image'=>$row->image,'price'=>$row->price,
                        'eros_rew'=>$row->eros_rew,'legacy_is_del'=>$row->is_del,
                        'deleted_at'=>(int)$row->is_del!==0 ? now() : null,
                    ])->save();
                    if ((string)$row->token!=='' || (string)$row->rtoken!=='') {
                        $token = new OkAccountToken;
                        $token->forceFill(['user_id'=>(int)$owner,'ok_account_id'=>$account->id,
                            'source'=>'legacy','access_token'=>$row->token,'refresh_token'=>$row->rtoken])->save();
                    }
                }
            });
        });
    }
    public function down(): void
    {
        throw new RuntimeException('Legacy OK import is non-destructive; restore a backup for rollback.');
    }
};
