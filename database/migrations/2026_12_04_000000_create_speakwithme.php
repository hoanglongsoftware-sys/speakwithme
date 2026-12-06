<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('parent');
            $table->boolean('active')->default(true);
        });
        Schema::create('children', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->decimal('voice_rate', 3, 2)->default(0.9);
        });
        Schema::create('child_user', function (Blueprint $table) {
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['child_id', 'user_id']);
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('icon', 16);
        });
        Schema::create('cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('child_id')->nullable()->constrained('children')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('label', 60);
            $table->string('spoken', 160);
            $table->string('icon', 16);
            $table->string('image')->nullable();
            $table->string('audio')->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->string('review_note', 240)->nullable();
        });
        Schema::create('favorites', function (Blueprint $table) {
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->foreignId('card_id')->constrained()->cascadeOnDelete();
            $table->primary(['child_id', 'card_id']);
        });
        Schema::create('schedule_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->date('day');
            $table->time('at');
            $table->string('title', 80);
            $table->string('icon', 16);
            $table->boolean('done')->default(false);
            $table->index(['child_id', 'day', 'at']);
        });
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->string('prompt', 200);
            $table->json('choices');
            $table->unsignedTinyInteger('answer');
            $table->boolean('published')->default(false);
        });
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->boolean('success')->nullable();
            $table->timestamp('created_at');
            $table->index(['child_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['activities', 'lessons', 'schedule_items', 'favorites', 'cards', 'categories', 'child_user', 'children'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['role', 'active']));
    }
};
