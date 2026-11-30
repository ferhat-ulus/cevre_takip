<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->string('firm_id')->nullable()->index();
            $table->string('customer_type', 20)->default('prospect');
            $table->string('customer_name');
            $table->string('tax_office')->nullable();
            $table->string('tax_number', 32)->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 50)->nullable();
            $table->string('contact_email')->nullable();
            $table->text('address')->nullable();
            $table->json('tags');
            $table->string('source_type', 30);
            $table->string('source_detail')->nullable();
            $table->date('inquiry_date');
            $table->date('sent_date')->nullable()->index();
            $table->date('follow_up_date')->nullable()->index();
            $table->foreignId('preparer_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('bekleniyor')->index();
            $table->decimal('net_amount', 14, 2)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('offer_price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->decimal('old_net_amount', 14, 2)->nullable();
            $table->decimal('new_net_amount', 14, 2)->nullable();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        $moduleValues = [
            'name' => 'Teklif Takip', 'description' => 'Teklif yönetimi modülü.',
            'is_active' => true, 'sort_order' => 30, 'updated_at' => now(),
        ];
        if (DB::table('modules')->where('key', 'offers')->exists()) {
            DB::table('modules')->where('key', 'offers')->update($moduleValues);
        } else {
            DB::table('modules')->insert($moduleValues + ['key' => 'offers', 'created_at' => now()]);
        }
        $moduleId = DB::table('modules')->where('key', 'offers')->value('id');
        if ($moduleId) {
            DB::table('users')->where('role', 'employee')->where('active', true)->orderBy('id')->each(function (object $user) use ($moduleId) {
                DB::table('module_user_accesses')->insertOrIgnore([
                    'user_id' => $user->id,
                    'module_id' => $moduleId,
                    'role' => 'advisor',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_price_histories');
        Schema::dropIfExists('offers');
        DB::table('modules')->where('key', 'offers')->update(['is_active' => false, 'updated_at' => now()]);
        $moduleId = DB::table('modules')->where('key', 'offers')->value('id');
        if ($moduleId) DB::table('module_user_accesses')->where('module_id', $moduleId)->delete();
    }
};
