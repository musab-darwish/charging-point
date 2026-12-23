<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The shop drawn as it really is: areas (a floor, a cabinet), the power
     * strips in each, and every socket in its own cell of the area's grid, so
     * a strip can take any shape. Devices are what is charging on them.
     */
    public function up(): void
    {
        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();
        });

        Schema::create('strips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained()->restrictOnDelete();
            $table->string('prefix', 3)->default(''); // B in B1, B2...; empty for plain numbers
            $table->timestamps();
        });

        Schema::create('sockets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('strip_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->unsignedSmallInteger('col');
            $table->unsignedSmallInteger('row');
            $table->timestamps();

            $table->unique(['strip_id', 'number']);
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // The work it was charged for; what the device is and its price are read from there.
            $table->foreignId('transaction_id')->unique()->constrained()->restrictOnDelete();
            // Unique: the database itself refuses a second device on a socket. Empty once unplugged.
            $table->foreignId('socket_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('note', 60)->nullable();
            $table->dateTime('placed_at');
            $table->dateTime('ready_at')->nullable();
            $table->dateTime('picked_up_at')->nullable()->index();
            $table->foreignId('picked_up_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
        Schema::dropIfExists('sockets');
        Schema::dropIfExists('strips');
        Schema::dropIfExists('areas');
    }
};
