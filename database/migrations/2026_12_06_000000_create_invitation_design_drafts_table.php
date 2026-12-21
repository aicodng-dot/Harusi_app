<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workflow 04: the customer's unfinished invitation edits, kept apart from the saved
 * design in invitation_designs. A draft never replaces the saved card; only an explicit
 * Save does. `revision` lets the website and the Android app detect that the other one
 * changed the draft meanwhile, and `base_version` records which saved version the draft
 * started from. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invitation_design_drafts')) {
            return;
        }
        Schema::create('invitation_design_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->string('template_key', 40);
            $table->longText('document');
            $table->unsignedInteger('base_version')->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_design_drafts');
    }
};
