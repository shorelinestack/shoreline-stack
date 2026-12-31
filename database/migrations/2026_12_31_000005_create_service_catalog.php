<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('unit', 8);
            $table->unsignedBigInteger('rate_cents')->nullable();
            $table->boolean('active')->default(true);
            $table->string('tax_note', 500)->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach ([
            ['DEV-HOUR', 'Hourly development', 'hour', 5000, 'Check the actual work performed and where the customer receives it.'],
            ['FIX-SMALL', 'Small software repair', 'fixed', 2500, 'Identify whether the repair involves prewritten software or custom code.'],
            ['DEV-CUSTOM', 'Custom software development', 'fixed', null, 'Confirm whether this is exclusive to the original purchaser.'],
            ['WEB', 'Website development', 'fixed', null, 'Separate custom work from licenses, installation and hosting.'],
            ['API', 'API integration', 'fixed', null, 'Distinguish original integration code from third-party software.'],
            ['AUTOMATE', 'Business process automation', 'fixed', null, 'Identify any separately licensed tools.'],
            ['HOST', 'Website hosting', 'month', null, 'Review hosting separately from support and software licensing.'],
            ['MAINT', 'Ongoing maintenance', 'month', null, 'Review repairs, updates and advice separately.'],
            ['CONSULT', 'Technology consulting', 'hour', 5000, 'Confirm whether advice includes hands-on installation or repairs.'],
        ] as [$code, $name, $unit, $rate, $note]) {
            DB::table('service_catalog')->insert([
                'code' => $code, 'name' => $name, 'unit' => $unit, 'rate_cents' => $rate,
                'tax_note' => $note, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_catalog');
    }
};
