<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->index(['status', 'booking_date'], 'bookings_status_date_idx');
            $table->index(['booking_date', 'status'], 'bookings_date_status_idx');
            $table->index('needs_review', 'bookings_needs_review_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_status_date_idx');
            $table->dropIndex('bookings_date_status_idx');
            $table->dropIndex('bookings_needs_review_idx');
        });
    }
};
