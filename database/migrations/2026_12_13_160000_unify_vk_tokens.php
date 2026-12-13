<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema, Crypt};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vk_accounts', function (Blueprint $table) {
            $table->string('friend_token_policy', 16)->default('auto');
            $table->boolean('stats_auto_enabled')->default(true);
        });
        Schema::table('vk_account_tokens', function (Blueprint $table) {
            $table->string('source', 16)->default('oauth');
            $table->unsignedBigInteger('permissions_mask')->nullable();
            $table->dateTime('permissions_checked_at')->nullable();
            $table->string('permissions_error', 80)->nullable();
            $table->boolean('for_friends')->nullable();
            $table->unique(['vk_account_id','vk_application_id','source'], 'vk_token_source_unique');
            $table->unique(['vk_account_id','for_friends'], 'vk_token_friend_unique');
        });
        Schema::table('vk_account_tokens', fn (Blueprint $table) => $table->dropUnique(['vk_account_id','vk_application_id']));
        $app = DB::table('vk_applications')->where('id', 1)->where('name', 'Основной')->where('mode', 'classic')->first();
        if (!$app) return; // No guessed application or cross-owner assignment.
        DB::table('vk_accounts')->where('user_id', $app->user_id)->whereNotNull('token')->where('token','!=','')->chunkById(100, function ($accounts) use ($app) {
            foreach ($accounts as $account) DB::transaction(function () use ($account,$app) {
                $current = DB::table('vk_accounts')->where('id',$account->id)->where('user_id',$app->user_id)->lockForUpdate()->first();
                if (!$current || trim((string)$current->token)==='') return;
                $primary = !DB::table('vk_account_tokens')->where('vk_account_id',$current->id)->where('is_primary',true)->exists();
                DB::table('vk_account_tokens')->insert([
                    'user_id'=>$app->user_id,'vk_account_id'=>$current->id,'vk_application_id'=>$app->id,'source'=>'legacy','auth_mode'=>'classic',
                    'access_token'=>Crypt::encryptString($current->token),'auto_refresh'=>false,'is_primary'=>$primary?true:null,
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                $fields=['token'=>''];
                if ($primary) $fields += ['check_token'=>false,'token_status'=>null,'token_checked_at'=>null,'token_error'=>null,'stats_attempted_at'=>null];
                DB::table('vk_accounts')->where('id',$current->id)->update($fields);
            });
        });
    }
    public function down(): void { throw new \RuntimeException('Restore the pre-migration backup instead of deleting token data.'); }
};
