<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->timestamp('published_expires_at')->nullable()->index();
        });
        foreach (DB::table('proposals')->whereNotNull('published_version_id')->get() as $proposal) {
            $version = DB::table('proposal_versions')->find($proposal->published_version_id);
            $date = json_decode($version->snapshot, true)['expires_at'] ?? null;
            DB::table('proposals')->where('id', $proposal->id)->update([
                'published_expires_at' => $date ? \Carbon\Carbon::parse($date)->format('Y-m-d H:i:s') : null,
            ]);
        }
    }
    public function down(): void
    {
        Schema::table('proposals', fn (Blueprint $table) => $table->dropColumn('published_expires_at'));
    }
};
