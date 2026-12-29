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
        Schema::table('complaints', function (Blueprint $table) {
            if (!Schema::hasColumn('complaints', 'verification_status')) {
                $table->string('verification_status', 30)
                    ->nullable()
                    ->after('complaint_status')
                    ->index('complaints_verification_status_index');
            }

            if (!Schema::hasColumn('complaints', 'pre_verification_status')) {
                $table->unsignedTinyInteger('pre_verification_status')
                    ->nullable()
                    ->after('verification_status');
            }

            if (!Schema::hasColumn('complaints', 'latest_submission_id')) {
                $table->unsignedBigInteger('latest_submission_id')
                    ->nullable()
                    ->after('pre_verification_status')
                    ->index('complaints_latest_submission_id_index');
            }

            if (!Schema::hasColumn('complaints', 'submitted_for_verification_by')) {
                $table->unsignedBigInteger('submitted_for_verification_by')
                    ->nullable()
                    ->after('latest_submission_id');
            }

            if (!Schema::hasColumn('complaints', 'submitted_for_verification_at')) {
                $table->dateTime('submitted_for_verification_at')
                    ->nullable()
                    ->after('submitted_for_verification_by');
            }

            if (!Schema::hasColumn('complaints', 'verified_by')) {
                $table->unsignedBigInteger('verified_by')
                    ->nullable()
                    ->after('submitted_for_verification_at');
            }

            if (!Schema::hasColumn('complaints', 'verified_at')) {
                $table->dateTime('verified_at')
                    ->nullable()
                    ->after('verified_by');
            }

            if (!Schema::hasColumn('complaints', 'verified_via_override')) {
                $table->boolean('verified_via_override')
                    ->default(false)
                    ->after('verified_at');
            }

            if (!Schema::hasColumn('complaints', 'verification_return_count')) {
                $table->unsignedSmallInteger('verification_return_count')
                    ->default(0)
                    ->after('verified_via_override');
            }
        });

        Schema::table('complaint_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('complaint_logs', 'submission_id')) {
                $table->unsignedBigInteger('submission_id')
                    ->nullable()
                    ->after('department_id')
                    ->index('complaint_logs_submission_id_index');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('complaint_logs', function (Blueprint $table) {
            if (Schema::hasColumn('complaint_logs', 'submission_id')) {
                $table->dropIndex('complaint_logs_submission_id_index');
                $table->dropColumn('submission_id');
            }
        });

        Schema::table('complaints', function (Blueprint $table) {
            $columns = array_values(array_filter([
                'verification_status',
                'pre_verification_status',
                'latest_submission_id',
                'submitted_for_verification_by',
                'submitted_for_verification_at',
                'verified_by',
                'verified_at',
                'verified_via_override',
                'verification_return_count',
            ], fn (string $col) => Schema::hasColumn('complaints', $col)));

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
