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
        if (!Schema::hasTable('complaint_resolution_submissions')) {
            Schema::create('complaint_resolution_submissions', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedBigInteger('complaint_id');
                $table->unsignedSmallInteger('submission_no')->default(1);
                $table->unsignedBigInteger('source_id')->nullable();
                $table->unsignedBigInteger('department_id')->nullable();
                $table->unsignedTinyInteger('pre_submission_status')->default(0);
                $table->unsignedBigInteger('submitted_by');
                $table->dateTime('submitted_at');
                $table->text('department_remarks');
                $table->string('review_status', 20)->default('pending');
                $table->unsignedBigInteger('assigned_supervisor_id')->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->dateTime('reviewed_at')->nullable();
                $table->boolean('is_super_admin_override')->default(false);
                $table->text('supervisor_remarks')->nullable();
                $table->timestamps();

                $table->foreign('complaint_id', 'crs_complaint_id_foreign')
                    ->references('id')
                    ->on('complaints')
                    ->cascadeOnDelete();

                $table->foreign('source_id', 'crs_source_id_foreign')
                    ->references('id')
                    ->on('sources')
                    ->nullOnDelete();

                $table->unique(['complaint_id', 'submission_no'], 'crs_complaint_submission_unique');
                $table->index(['complaint_id', 'review_status'], 'crs_complaint_review_status_idx');
                $table->index(['review_status', 'source_id'], 'crs_review_status_source_idx');
                $table->index('reviewed_by', 'crs_reviewed_by_idx');
                $table->index('submitted_by', 'crs_submitted_by_idx');
            });
        }

        if (!Schema::hasTable('complaint_resolution_attachments')) {
            Schema::create('complaint_resolution_attachments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('submission_id');
                $table->unsignedBigInteger('complaint_id')->index('cra_complaint_id_idx');
                $table->string('file_path', 255);
                $table->string('original_name', 255);
                $table->string('mime_type', 100)->nullable();
                $table->unsignedBigInteger('file_size')->nullable();
                $table->unsignedTinyInteger('slot')->default(1);
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamps();

                $table->foreign('submission_id', 'cra_submission_id_foreign')
                    ->references('id')
                    ->on('complaint_resolution_submissions')
                    ->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('source_verification_logs')) {
            Schema::create('source_verification_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('source_id');
                $table->unsignedBigInteger('changed_by')->index('svl_changed_by_idx');
                $table->boolean('old_requires_verification')->nullable();
                $table->boolean('new_requires_verification');
                $table->unsignedBigInteger('old_supervisor_id')->nullable();
                $table->unsignedBigInteger('new_supervisor_id')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('source_id', 'svl_source_id_foreign')
                    ->references('id')
                    ->on('sources')
                    ->cascadeOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('source_verification_logs');
        Schema::dropIfExists('complaint_resolution_attachments');
        Schema::dropIfExists('complaint_resolution_submissions');
    }
};
