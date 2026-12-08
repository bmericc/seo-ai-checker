<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_audit_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('domain_id')->constrained()->cascadeOnDelete();
            $t->string('status')->default('queued');
            $t->unsignedInteger('version')->default(1);
            $t->unsignedInteger('total_urls')->default(0);
            $t->json('groups')->nullable();
            $t->json('links')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['domain_id', 'id']);
        });
        Schema::create('page_audit_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('page_audit_run_id')->constrained()->cascadeOnDelete();
            $t->text('url');
            $t->string('url_hash', 64);
            $t->boolean('in_sitemap')->default(false);
            $t->json('data')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
            $t->unique(['page_audit_run_id', 'url_hash']);
        });
        Schema::create('page_audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('domain_id')->constrained()->cascadeOnDelete();
            $t->foreignId('page_audit_result_id')->constrained()->cascadeOnDelete();
            $t->string('rule');
            $t->string('direction');
            $t->string('severity');
            $t->json('data');
            $t->timestamps();
            $t->unique(['page_audit_result_id', 'rule', 'direction']);
        });
        Schema::create('gsc_opportunity_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('domain_id')->constrained()->cascadeOnDelete();
            $t->string('status');
            $t->json('data')->nullable();
            $t->timestamps();
            $t->index(['domain_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gsc_opportunity_snapshots');
        Schema::dropIfExists('page_audit_events');
        Schema::dropIfExists('page_audit_results');
        Schema::dropIfExists('page_audit_runs');
    }
};
