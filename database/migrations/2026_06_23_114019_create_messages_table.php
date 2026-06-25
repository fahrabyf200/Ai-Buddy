<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->string('sender');//menggirim pengirim user atau ai apalah itu terserah
            $table->text('content');// menyimpan isi chat
            $table->text('gramar_correction')->nullable();// Menimpan koreksi gramar (bisa kosong atau nggak ya anjier)
            $table->timestamps();
            
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
