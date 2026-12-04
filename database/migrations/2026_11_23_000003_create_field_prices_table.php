<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_id')->constrained()->cascadeOnDelete();
            $table->string('day_type', 20);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('price');
            $table->timestamps();

            $table->index(['field_id', 'day_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_prices');
    }
};
