<?php

// Creates or removes the website used by tests/load/run.mjs, only in a database whose name ends in _test.

use App\Models\Website;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDERR, "Refusing: the database name must end in _test.\n");
    exit(1);
}
if ($argv[1] === 'create') {
    Artisan::call('migrate', ['--force' => true]);
    echo Website::factory()->create(['domain' => 'load.example', 'url' => 'https://load.example'])->public_id;
} elseif ($argv[1] === 'count') {
    $id = Website::query()->where('public_id', $argv[2])->value('id');
    echo json_encode(['events' => DB::table('tracking_events')->where('website_id', $id)->count(), 'waiting' => DB::table('tracking_events')->where('website_id', $id)->whereIn('processing_status', ['stored', 'queued', 'processing'])->count()]);
} else {
    $id = Website::query()->where('public_id', $argv[2])->value('id');
    // The queue table is only used by this test; the suite runs its jobs directly.
    DB::table('jobs')->delete();
    while (DB::table('tracking_events')->where('website_id', $id)->limit(5000)->delete()) {
    }
    Website::query()->whereKey($id)->delete();
}
