<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('lotes_situaciones_finales', function (Blueprint $table) {
            $table->id();
            $table->string('archivo_zip');
            $table->timestamps();
        });

        Schema::table('situaciones_finales', function (Blueprint $table) {
            $table->foreignId('lote_id')->nullable()->constrained('lotes_situaciones_finales')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('situaciones_finales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lote_id');
        });
        Schema::dropIfExists('lotes_situaciones_finales');
    }
};
