<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('certificado_processamentos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('certificado_id');
            $table->uuid('lote');
            $table->unsignedBigInteger('destinatario_id');
            $table->string('nome')->nullable();
            $table->string('email')->nullable();
            $table->string('geracao')->default('pendente');
            $table->string('envio')->default('pendente');
            $table->unsignedInteger('tentativas')->default(0);
            $table->text('erro')->nullable();
            $table->timestamp('gerado_em')->nullable();
            $table->timestamp('enviado_em')->nullable();
            $table->timestamps();
            $table->index(['certificado_id', 'lote']);
            $table->index(['certificado_id', 'envio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificado_processamentos');
    }
};
