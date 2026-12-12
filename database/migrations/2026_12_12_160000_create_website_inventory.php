<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cms_platforms')) Schema::create('cms_platforms', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('category');
            $table->timestamps();
        });
        if (! Schema::hasTable('websites')) Schema::create('websites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('domain_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cms_platform_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vps_hoster_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vps_server_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('url', 2048);
            $table->string('admin_url', 2048)->nullable();
            $table->string('platform_version')->nullable();
            $table->string('hosting_type')->nullable();
            $table->string('status')->default('development');
            $table->string('file_path', 2048)->nullable();
            $table->string('repository_url', 2048)->nullable();
            $table->date('started_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        if (! Schema::hasTable('website_accounts')) Schema::create('website_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('login');
            $table->text('password')->nullable();
            $table->string('role')->nullable();
            $table->string('login_url', 2048)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        if (! Schema::hasTable('website_databases')) Schema::create('website_databases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('engine');
            $table->string('host')->nullable();
            $table->unsignedSmallInteger('port')->nullable();
            $table->string('login')->nullable();
            $table->text('password')->nullable();
            $table->string('admin_url', 2048)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        $groups = [
            'cms'=>['WordPress','Joomla','Drupal','MODX','DataLife Engine'],
            'shop'=>['OpenCart','PrestaShop','Magento','1С-Битрикс','CS-Cart'],
            'framework'=>['Laravel','Symfony','Django','Yii','FastAPI','Next.js'],
            'forum'=>['phpBB','XenForo','Invision Community'],
            'builder'=>['Tilda','Wix','Webflow'],
            'other'=>['Самописный сайт','Статический HTML'],
        ];
        foreach ($groups as $category => $names) foreach ($names as $name) {
            DB::table('cms_platforms')->insertOrIgnore(['name'=>$name,'category'=>$category,'created_at'=>now(),'updated_at'=>now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('website_databases');
        Schema::dropIfExists('website_accounts');
        Schema::dropIfExists('websites');
        Schema::dropIfExists('cms_platforms');
    }
};
