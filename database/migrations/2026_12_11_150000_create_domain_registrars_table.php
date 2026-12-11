<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_registrars', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('website', 2048)->nullable();
            $table->timestamps();
        });

        // Initial editable directory, not a live registry or a ranking.
        $now = now();
        $registrars = [
            'REG.RU' => 'https://www.reg.ru/',
            'RU-CENTER' => 'https://www.nic.ru/',
            'R01' => 'https://r01.ru/',
            'Webnames.ru' => 'https://www.webnames.ru/',
            'Timeweb' => 'https://timeweb.com/',
            'Axelname' => 'https://axelname.ru/',
            'GoDaddy' => 'https://www.godaddy.com/',
            'Namecheap' => 'https://www.namecheap.com/',
            'Dynadot' => 'https://www.dynadot.com/',
            'Porkbun' => 'https://porkbun.com/',
            'Cloudflare Registrar' => 'https://www.cloudflare.com/products/registrar/',
        ];

        DB::table('domain_registrars')->insert(array_map(
            fn (string $name, string $website): array => [
                'name' => $name,
                'website' => $website,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            array_keys($registrars),
            array_values($registrars),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_registrars');
    }
};
