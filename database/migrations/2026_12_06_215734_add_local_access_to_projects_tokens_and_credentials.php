<?php

use App\Enums\AdminRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Local access is off everywhere until someone switches it on, so nothing changes for the
     * projects and tokens that exist. The Admin role gets the new permission to create local tokens, like it already
     * manages server tokens.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('local_access_enabled')->default(false)->after('notes');
            $table->json('production_addresses')->nullable()->after('local_access_enabled');
        });

        Schema::table('credentials', function (Blueprint $table) {
            $table->boolean('available_locally')->default(false)->after('notes');
        });

        Schema::table('access_tokens', function (Blueprint $table) {
            $table->string('kind', 20)->default('server')->after('name');
        });

        $admin = DB::table('roles')->where('slug', AdminRole::Admin->value)->where('is_system', true)->first();

        if ($admin !== null) {
            $permissions = json_decode($admin->permissions, true) ?: [];

            if (! in_array('tokens.local', $permissions, true)) {
                $permissions[] = 'tokens.local';

                DB::table('roles')->where('id', $admin->id)->update(['permissions' => json_encode($permissions)]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('access_tokens', function (Blueprint $table) {
            $table->dropColumn('kind');
        });

        Schema::table('credentials', function (Blueprint $table) {
            $table->dropColumn('available_locally');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['local_access_enabled', 'production_addresses']);
        });
    }
};
