<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_operations', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_user');
            $table->string('operation', 40);
            $table->string('request_key', 100);
            $table->char('request_hash', 64);
            $table->json('response_body');
            $table->unsignedSmallInteger('response_status');
            $table->timestamps();

            $table->foreign('id_user')
                ->references('id_user')
                ->on('users')
                ->cascadeOnDelete();

            $table->unique(
                ['id_user', 'operation', 'request_key'],
                'api_operations_user_operation_key_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_operations');
    }
};
