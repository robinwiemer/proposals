<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('member');
            $table->boolean('active')->default(true);
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->json('data');
            $table->timestamps();
        });
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name');
            $table->string('role')->default('member');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('company');
            $table->text('address')->nullable();
            $table->string('website')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(19);
            $table->string('billing')->default('once');
            $table->timestamps();
        });
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category')->default('Projekt');
            $table->json('content');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('content_snippets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind')->default('block');
            $table->json('content');
            $table->timestamps();
        });
        Schema::create('assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained();
            $table->string('path');
            $table->string('name');
            $table->string('mime');
            $table->unsignedInteger('size');
            $table->timestamps();
        });
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('number')->unique();
            $table->string('status')->default('draft')->index();
            $table->string('currency', 3)->default('EUR');
            $table->json('content');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('published_version_id')->nullable();
            $table->unsignedInteger('published_revision')->nullable();
            $table->json('selections')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        Schema::create('proposal_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->json('snapshot');
            $table->string('hash', 64);
            $table->timestamp('created_at');
            $table->unique(['proposal_id', 'number']);
        });
        Schema::create('recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->boolean('is_signer')->default(false);
            $table->text('token');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();
        });
        Schema::create('proposal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->json('data')->nullable();
            $table->string('event_key')->nullable()->unique();
            $table->timestamp('created_at')->index();
        });
        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->unique()->constrained();
            $table->foreignId('proposal_version_id')->constrained();
            $table->foreignId('recipient_id')->constrained();
            $table->string('name');
            $table->string('email');
            $table->string('method');
            $table->longText('drawing')->nullable();
            $table->text('consent');
            $table->json('selections');
            $table->json('totals');
            $table->string('document_hash', 64);
            $table->string('evidence_hash', 64);
            $table->text('ip_address');
            $table->text('user_agent');
            $table->timestamp('signed_at');
        });
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained()->cascadeOnDelete();
            $table->string('subject');
            $table->text('message');
            $table->string('status')->default('queued');
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['deliveries', 'signatures', 'proposal_events', 'recipients', 'proposal_versions', 'proposals', 'assets', 'content_snippets', 'templates', 'products', 'contacts', 'customers', 'invitations', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['role', 'active']));
    }
};
