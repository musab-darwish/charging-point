<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Several strips can be wired to the same socket.
     */
    public function up(): void
    {
        // The plain index first: the foreign key always needs one.
        Schema::table('strips', fn (Blueprint $table) => $table->index('parent_socket_id'));
        Schema::table('strips', fn (Blueprint $table) => $table->dropUnique(['parent_socket_id']));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('strips', fn (Blueprint $table) => $table->unique('parent_socket_id'));
        Schema::table('strips', fn (Blueprint $table) => $table->dropIndex(['parent_socket_id']));
    }
};
