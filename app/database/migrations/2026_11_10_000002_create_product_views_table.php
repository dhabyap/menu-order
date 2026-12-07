<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('session_id', 64);
            $table->date('view_date');
            $table->unsignedInteger('count')->default(1);
            $table->unique(['product_id', 'session_id', 'view_date']);
            $table->index(['product_id', 'view_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_views');
    }
};
