<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vk_account_tokens', function (Blueprint $table) {
            $table->string('auth_mode', 16)->default('unknown');
            $table->text('requested_scope')->nullable();
        });
        // Before this migration the application mode could not change with tokens attached.
        DB::table('vk_account_tokens as t')->join('vk_applications as a', function ($join) {
            $join->on('a.id', '=', 't.vk_application_id')->on('a.user_id', '=', 't.user_id');
        })->whereIn('a.mode', ['classic', 'vkid'])->select('t.id', 'a.mode')->chunkById(500, function ($rows) {
            foreach ($rows->groupBy('mode') as $mode => $group) {
                DB::table('vk_account_tokens')->whereIn('id', $group->pluck('id'))->update(['auth_mode'=>$mode]);
            }
        }, 't.id', 'id');
    }
    public function down(): void
    {
        // Rolling back would lose original authentication modes after application edits.
        throw new \RuntimeException('Restore a pre-migration backup instead of dropping VK token metadata.');
    }
};
