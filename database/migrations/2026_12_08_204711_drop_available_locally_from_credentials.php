<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A local session returns every credential of its project, so the per-credential flag is gone. The column may not
     * exist on a vault that never ran the migration that added it.
     */
    public function up(): void
    {
        if (Schema::hasColumn('credentials', 'available_locally')) {
            Schema::table('credentials', function (Blueprint $table) {
                $table->dropColumn('available_locally');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('credentials', 'available_locally')) {
            Schema::table('credentials', function (Blueprint $table) {
                $table->boolean('available_locally')->default(false)->after('notes');
            });
        }
    }
};
