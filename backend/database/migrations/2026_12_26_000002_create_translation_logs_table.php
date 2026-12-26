<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('visitor_id', 64)->index();
            $table->string('type', 16)->index(); // text | document
            $table->string('source_lang', 10);
            $table->string('target_lang', 10);
            $table->string('tone', 16);
            $table->unsignedInteger('char_count')->default(0);
            $table->string('provider', 32)->default('demo');
            $table->string('file_extension', 10)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_logs');
    }
};
