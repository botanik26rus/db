<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('email_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name', 253);
            $table->string('webmail_host', 259)->nullable();
            $table->timestamps();
            $table->unique(['user_id','name']);
        });
        Schema::table('email_accounts', fn (Blueprint $table) => $table->foreignId('email_domain_id')->nullable()->constrained()->restrictOnDelete());
        DB::table('email_accounts')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $name = \App\Models\EmailDomain::fromAddress($row->login);
                if ($name === null) continue;
                $id = DB::table('email_domains')->where('user_id',$row->user_id)->where('name',$name)->value('id');
                if (!$id) $id = DB::table('email_domains')->insertGetId(['user_id'=>$row->user_id,'name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
                DB::table('email_accounts')->where('id',$row->id)->update(['email_domain_id'=>$id]);
            }
        });
    }
    public function down(): void
    {
        Schema::table('email_accounts', fn (Blueprint $table) => $table->dropConstrainedForeignId('email_domain_id'));
        Schema::dropIfExists('email_domains');
    }
};
