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
        Schema::table('sources', function (Blueprint $table) {
            if (!Schema::hasColumn('sources', 'requires_verification')) {
                $table->boolean('requires_verification')
                    ->default(false)
                    ->after('is_active')
                    ->index('sources_requires_verification_index');
            }

            if (!Schema::hasColumn('sources', 'primary_supervisor_id')) {
                $table->unsignedBigInteger('primary_supervisor_id')
                    ->nullable()
                    ->after('requires_verification')
                    ->index('sources_primary_supervisor_id_index');

                $table->foreign('primary_supervisor_id', 'sources_primary_supervisor_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('sources', 'verification_updated_by')) {
                $table->unsignedBigInteger('verification_updated_by')
                    ->nullable()
                    ->after('primary_supervisor_id')
                    ->index('sources_verification_updated_by_index');
            }

            if (!Schema::hasColumn('sources', 'verification_updated_at')) {
                $table->timestamp('verification_updated_at')
                    ->nullable()
                    ->after('verification_updated_by');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            if (Schema::hasColumn('sources', 'primary_supervisor_id')) {
                $table->dropForeign('sources_primary_supervisor_id_foreign');
            }

            $columns = array_values(array_filter([
                'requires_verification',
                'primary_supervisor_id',
                'verification_updated_by',
                'verification_updated_at',
            ], fn (string $col) => Schema::hasColumn('sources', $col)));

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
