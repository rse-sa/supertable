<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('super_table_preferences', function (Blueprint $table) {
            $table->id();

            // plain string morph, same reason as super_table_filters: int ids and ULIDs both fit
            $table->string('userable_type');
            $table->string('userable_id');
            $table->string('key');
            $table->json('value');
            $table->timestamps();

            $table->unique(['userable_type', 'userable_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('super_table_preferences');
    }
};
