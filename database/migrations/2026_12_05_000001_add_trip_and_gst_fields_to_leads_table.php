<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('leads', 'trip_type')) Schema::table('leads', fn (Blueprint $t) => $t->string('trip_type', 50)->nullable()->after('trip_route')->index());
        if (!Schema::hasColumn('leads', 'base_amount')) Schema::table('leads', fn (Blueprint $t) => $t->decimal('base_amount', 12, 2)->default(0)->after('customer_contact'));
        if (!Schema::hasColumn('leads', 'is_gst')) Schema::table('leads', fn (Blueprint $t) => $t->boolean('is_gst')->default(false)->after('base_amount'));
        if (!Schema::hasColumn('leads', 'gst_percent')) Schema::table('leads', fn (Blueprint $t) => $t->decimal('gst_percent', 5, 2)->default(0)->after('is_gst'));
        if (!Schema::hasColumn('leads', 'tax_amount')) Schema::table('leads', fn (Blueprint $t) => $t->decimal('tax_amount', 12, 2)->default(0)->after('gst_percent'));
        if (!Schema::hasColumn('leads', 'total_with_tax')) Schema::table('leads', fn (Blueprint $t) => $t->decimal('total_with_tax', 12, 2)->default(0)->after('tax_amount'));

        $sourceAmount = Schema::hasColumn('leads', 'total_amount') ? 'total_amount' : (Schema::hasColumn('leads', 'quoted_amount') ? 'quoted_amount' : null);
        if ($sourceAmount) {
            DB::table('leads')->where('base_amount', 0)->update(['base_amount' => DB::raw($sourceAmount)]);
            DB::table('leads')->where('total_with_tax', 0)->update(['total_with_tax' => DB::raw($sourceAmount)]);
        }

        if (!Schema::hasColumn('trips', 'trip_type')) Schema::table('trips', fn (Blueprint $t) => $t->string('trip_type', 50)->nullable()->after('trip_route')->index());
    }

    public function down(): void
    {
        if (Schema::hasColumn('trips', 'trip_type')) Schema::table('trips', function (Blueprint $table) {
            $table->dropIndex(['trip_type']); $table->dropColumn('trip_type');
        });
        Schema::table('leads', function (Blueprint $table) {
            if (Schema::hasColumn('leads', 'trip_type')) { $table->dropIndex(['trip_type']); $table->dropColumn('trip_type'); }
            foreach (['base_amount', 'is_gst', 'gst_percent', 'tax_amount', 'total_with_tax'] as $column) {
                if (Schema::hasColumn('leads', $column)) $table->dropColumn($column);
            }
        });
    }
};
