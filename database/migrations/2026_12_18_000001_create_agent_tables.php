<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_admin')->default(false);
            $t->text('claude_key')->nullable();
            $t->string('model')->nullable();
            $t->string('effort')->nullable();
            $t->string('api_token_hash', 64)->nullable()->unique();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('invite_codes', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('note')->nullable();
            $t->unsignedInteger('uses_left')->default(1);
            $t->unsignedInteger('used')->default(0);
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });

        Schema::create('systems', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('kind');
            $t->string('slug');
            $t->string('name');
            $t->string('base_url')->nullable();
            $t->string('auth_header')->nullable();
            $t->text('auth_value')->nullable();
            $t->string('source')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'kind']);
        });

        Schema::create('tools', function (Blueprint $t) {
            $t->id();
            $t->foreignId('system_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('method')->nullable();
            $t->string('path')->nullable();
            $t->json('input_schema');
            $t->json('meta')->nullable();
            $t->string('rule')->default('ask');
            $t->timestamps();
            $t->unique(['system_id', 'name']);
        });

        Schema::create('runs', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('visitor', 64)->nullable()->index();
            $t->string('source')->default('web');
            $t->string('task')->nullable();
            $t->string('title');
            $t->json('system_ids')->nullable();
            $t->json('context')->nullable();
            $t->string('status')->default('running');
            $t->longText('messages');
            $t->json('pending')->nullable();
            $t->string('model');
            $t->string('effort');
            $t->string('key_source');
            $t->unsignedInteger('steps')->default(0);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->text('error')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });

        Schema::create('run_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignUlid('run_id')->constrained('runs')->cascadeOnDelete();
            $t->string('kind');
            $t->string('tool')->nullable();
            $t->string('system')->nullable();
            $t->string('tool_use_id')->nullable();
            $t->json('input')->nullable();
            $t->text('output')->nullable();
            $t->string('status')->default('ok');
            $t->unsignedInteger('ms')->nullable();
            $t->timestamps();
            $t->index(['run_id', 'id']);
        });

        Schema::create('sample_records', function (Blueprint $t) {
            $t->id();
            $t->string('system');
            $t->string('collection');
            $t->string('visitor', 64)->nullable();
            $t->string('record_id');
            $t->json('data');
            $t->timestamps();
            $t->index(['system', 'collection', 'visitor']);
        });

        Schema::create('connectors', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind');
            $t->text('secrets');
            $t->json('settings')->nullable();
            $t->string('status')->default('new');
            $t->text('last_error')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'kind']);
        });

        Schema::create('lead_settings', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->string('level')->default('draft');
            $t->json('rules');
            $t->text('business_info')->nullable();
            $t->string('handoff_contact')->nullable();
            $t->string('stop_word')->default('STOP');
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });

        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('channel');
            $t->string('name')->nullable();
            $t->string('phone')->nullable();
            $t->string('external_id')->nullable();
            $t->string('rating')->nullable();
            $t->string('status')->default('new');
            $t->text('summary')->nullable();
            $t->string('crm_contact_id')->nullable();
            $t->boolean('sheet_logged')->default(false);
            $t->boolean('opted_out')->default(false);
            $t->timestamp('last_in_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'channel', 'external_id']);
        });

        Schema::create('lead_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('direction');
            $t->text('body');
            $t->string('kind')->nullable();
            $t->string('status');
            $t->string('reason')->nullable();
            $t->string('external_id')->nullable()->index();
            $t->string('run_id', 26)->nullable();
            $t->timestamps();
        });

        Schema::create('triggers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('event');
            $t->text('task');
            $t->json('system_ids')->nullable();
            $t->text('secret');
            $t->boolean('enabled')->default(true);
            $t->timestamp('last_run_at')->nullable();
            $t->string('last_status')->nullable();
            $t->timestamps();
        });

        Schema::create('embeds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('public_key', 40)->unique();
            $t->string('title')->default('Assistant');
            $t->json('origins');
            $t->json('system_ids')->nullable();
            $t->json('tasks')->nullable();
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['embeds', 'triggers', 'lead_messages', 'leads', 'lead_settings', 'connectors', 'sample_records', 'run_steps', 'runs', 'tools', 'systems', 'invite_codes', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_admin', 'claude_key', 'model', 'effort', 'api_token_hash']));
    }
};
