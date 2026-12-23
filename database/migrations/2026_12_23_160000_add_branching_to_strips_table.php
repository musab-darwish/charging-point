<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A strip can be plugged into a socket of another one: by its cable (it
     * keeps its own letter), or as an adapter sitting right on the socket
     * (its sockets take that socket's name: 15-1, 15-2, 15-3).
     */
    public function up(): void
    {
        Schema::table('strips', function (Blueprint $table) {
            // Unique: a socket feeds one strip only.
            $table->foreignId('parent_socket_id')->nullable()->unique()->after('prefix')->constrained('sockets')->restrictOnDelete();
            $table->boolean('is_adapter')->default(false)->after('parent_socket_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('strips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_socket_id');
            $table->dropColumn('is_adapter');
        });
    }
};
