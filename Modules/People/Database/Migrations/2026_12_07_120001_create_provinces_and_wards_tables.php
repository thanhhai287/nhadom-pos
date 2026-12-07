<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('provinces')) {
            Schema::create('provinces', function (Blueprint $table) {
                $table->string('code', 10)->primary();
                $table->string('name', 150);
                $table->string('type', 60)->nullable();
                $table->string('codename', 150)->nullable()->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wards')) {
            Schema::create('wards', function (Blueprint $table) {
                $table->string('code', 10)->primary();
                $table->string('province_code', 10);
                $table->string('name', 150);
                $table->string('type', 60)->nullable();
                $table->string('codename', 150)->nullable()->index();
                $table->timestamps();

                $table->index('province_code', 'wards_province_code_index');
                $table->foreign('province_code', 'wards_province_code_foreign')
                    ->references('code')
                    ->on('provinces')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wards');
        Schema::dropIfExists('provinces');
    }
};
