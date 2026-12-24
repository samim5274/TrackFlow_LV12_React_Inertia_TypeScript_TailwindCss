<?php

namespace Tests\Feature;

use App\Jobs\ProcessTrackingEvent;
use App\Services\Tracking\EventProcessor;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PDO;
use PDOException;
use Tests\TestCase;

class SqliteQueueTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'trackflow-queue-');
        (new PDO("sqlite:{$this->file}"))->exec('pragma journal_mode=wal');
        config([
            'database.connections.queue_file' => ['database' => $this->file, 'url' => null] + config('database.connections.sqlite'),
            'queue.connections.database.connection' => 'queue_file',
            'queue.failed.database' => 'queue_file',
        ]);
        $this->artisan('migrate', ['--database' => 'queue_file', '--path' => 'database/migrations/0001_01_01_000002_create_jobs_table.php'])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        DB::purge('queue_file');
        array_map('unlink', glob($this->file.'*') ?: []);
        parent::tearDown();
    }

    /** Laravel fails a job for good, whatever its tries, when reserving it throws. */
    public function test_a_write_by_another_process_while_a_job_is_reserved_does_not_fail_the_job(): void
    {
        Queue::connection('database')->push(new ProcessTrackingEvent(1));
        $other = new PDO("sqlite:{$this->file}", options: [PDO::ATTR_TIMEOUT => 0]);
        $tried = false;
        DB::connection('queue_file')->listen(function (QueryExecuted $query) use ($other, &$tried) {
            if (! $tried && str_starts_with($query->sql, 'select') && str_contains($query->sql, '"jobs"')) {
                $tried = true;
                try {
                    $other->exec("insert into job_batches (id, name, total_jobs, pending_jobs, failed_jobs, failed_job_ids, created_at) values ('x', 'x', 0, 0, 0, '', 0)");
                } catch (PDOException) {
                    // Has to wait for the worker, as it should.
                }
            }
        });

        $this->mock(EventProcessor::class)->shouldReceive('process')->once()->with(1);

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0]);

        $this->assertTrue($tried);
        $this->assertSame([], DB::connection('queue_file')->table('failed_jobs')->pluck('exception')->all());
        $this->assertSame(0, DB::connection('queue_file')->table('jobs')->count());
    }
}
