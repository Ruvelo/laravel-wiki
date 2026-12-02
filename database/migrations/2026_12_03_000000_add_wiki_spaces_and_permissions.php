<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spaces, page and space permissions, and the chunk index used by AI search.
 *
 * Additive only: every existing page is moved into the default space, which
 * is public, so an upgraded wiki behaves exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('wiki.table_prefix', 'wiki_');

        Schema::create($prefix.'spaces', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            // public: everyone, guests included. members: signed-in users.
            // private: only people and roles granted access.
            $table->string('visibility', 16)->default('public');
            $table->timestamps();
        });

        Schema::table($prefix.'pages', function (Blueprint $table) use ($prefix) {
            $table->foreignId('space_id')->nullable()->after('id')->constrained($prefix.'spaces');
            // Null: as the space. Otherwise it can only make the page stricter.
            $table->string('visibility', 16)->nullable()->after('slug');
        });

        Schema::create($prefix.'grants', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('subject_type', 16); // space | page
            $table->unsignedBigInteger('subject_id');
            $table->string('grantee_type', 16); // user | role
            $table->string('grantee_id', 191);
            $table->string('ability', 16); // view | edit | admin
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id', 'grantee_type', 'grantee_id'], $prefix.'grants_unique');
            $table->index(['grantee_type', 'grantee_id']);
        });

        Schema::create($prefix.'chunks', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->foreignId('page_id')->constrained($prefix.'pages')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('heading')->nullable();
            $table->text('text');
            $table->string('hash', 64);
            $table->longText('embedding')->nullable();
            $table->string('model')->nullable();
            $table->timestamps();

            $table->unique(['page_id', 'position']);
        });

        $now = now();
        $spaceId = DB::table($prefix.'spaces')->insertGetId([
            'name' => (string) config('wiki.spaces.default_name', 'General'),
            'slug' => (string) config('wiki.spaces.default', 'general'),
            'visibility' => 'public',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table($prefix.'pages')->whereNull('space_id')->update(['space_id' => $spaceId]);
    }

    public function down(): void
    {
        $prefix = config('wiki.table_prefix', 'wiki_');

        Schema::dropIfExists($prefix.'chunks');
        Schema::dropIfExists($prefix.'grants');

        Schema::table($prefix.'pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('space_id');
            $table->dropColumn('visibility');
        });

        Schema::dropIfExists($prefix.'spaces');
    }
};
