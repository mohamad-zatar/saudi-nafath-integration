<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('nafath.storage.table', 'nafath_transactions');
        $table = is_string($table) ? $table : 'nafath_transactions';

        Schema::create($table, function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('driver', 40);
            $table->string('trans_id');
            $table->string('service', 64)->nullable();
            $table->string('random', 16)->nullable();
            $table->string('national_id_hash', 64);
            $table->text('national_id_encrypted')->nullable();
            $table->unsignedTinyInteger('hash_version')->default(1);
            $table->string('status', 20);
            $table->string('subject_type')->nullable();
            $table->string('subject_id', 64)->nullable(); // string, so integer, UUID and ULID keys all fit
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamps();

            $table->unique(['driver', 'trans_id']);
            $table->index(['status', 'expires_at']);
            $table->index(['status', 'completed_at']);
            $table->index(['national_id_hash']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        $table = config('nafath.storage.table', 'nafath_transactions');
        Schema::dropIfExists(is_string($table) ? $table : 'nafath_transactions');
    }
};
