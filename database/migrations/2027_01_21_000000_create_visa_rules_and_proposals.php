<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('visa_rules')) {
            Schema::create('visa_rules', function (Blueprint $t) {
                $t->id();
                $t->string('from_code', 12)->index();
                $t->string('to_code', 12);
                $t->string('status', 12)->default('conditional'); // open, conditional, forbidden
                $t->unsignedSmallInteger('min_months')->default(0);
                $t->text('conditions')->nullable(); // one per line
                $t->string('source_url', 500)->nullable();
                $t->date('checked_on')->nullable();
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->unique(['from_code', 'to_code']);
            });

            // Starting points for an admin to check. Members see a rule only once it is marked checked.
            $rules = [
                ['D-4', 'D-2', 6, 'डिग्री कार्यक्रममा भर्ना'],
                ['D-2', 'D-10', 24, "degree >= 1 | डिग्री पूरा"],
                ['D-2', 'E-7', 24, "degree >= 1 | डिग्री पूरा\nमिल्ने पेसामा जागिरको प्रस्ताव"],
                ['D-10', 'E-7', 1, 'मिल्ने पेसामा जागिरको प्रस्ताव'],
                ['E-9', 'E-7-4', 48, "years_korea >= 4 | कोरियामा ४ वर्ष काम\nअंक परीक्षणमा आवश्यक अंक\nरोजगारदाताको सिफारिस"],
                ['E-7-4', 'F-2', 36, 'बसाइ अवधि र आम्दानीको शर्त'],
                ['E-7', 'F-2', 12, 'अंक प्रणालीमा आवश्यक अंक'],
                ['E-7', 'F-5', 60, "kiip >= 5 | KIIP तह ५\nआम्दानीको शर्त"],
                ['F-2', 'F-5', 36, "kiip >= 5 | KIIP तह ५\nआम्दानीको शर्त"],
                ['F-6', 'F-5', 24, "married >= 1 | कोरियन नागरिकसँग विवाह"],
                ['E-9', 'F-6', 0, "married >= 1 | कोरियन नागरिकसँग साँचो विवाह"],
            ];
            foreach ($rules as [$from, $to, $months, $conditions]) {
                DB::table('visa_rules')->insert(['from_code' => $from, 'to_code' => $to, 'min_months' => $months, 'conditions' => $conditions,
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }
        if (!Schema::hasTable('visa_proposals')) {
            Schema::create('visa_proposals', function (Blueprint $t) {
                $t->id();
                $t->string('visa_code', 12);
                $t->string('source_label', 200);
                $t->string('source_url', 500)->nullable();
                $t->json('items');
                $t->string('status', 10)->default('pending')->index(); // pending, applied, rejected
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('decided_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('visa_proposals');
        Schema::dropIfExists('visa_rules');
    }
};
