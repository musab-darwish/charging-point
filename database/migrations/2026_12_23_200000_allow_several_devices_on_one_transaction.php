<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * «جوال ×3» is one movement and three devices, each on its own socket.
     */
    public function up(): void
    {
        // The plain index first: the foreign key always needs one.
        Schema::table('devices', fn (Blueprint $table) => $table->index('transaction_id'));
        Schema::table('devices', fn (Blueprint $table) => $table->dropUnique(['transaction_id']));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('devices', fn (Blueprint $table) => $table->unique('transaction_id'));
        Schema::table('devices', fn (Blueprint $table) => $table->dropIndex(['transaction_id']));
    }
};
