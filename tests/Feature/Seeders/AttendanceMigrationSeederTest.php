<?php

namespace Tests\Feature\Seeders;

use App\Models\Attendance;
use App\Models\Training;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\AttendanceMigrationSeeder;
use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

class AttendanceMigrationSeederTest extends TestCase
{
    public function test_actual_attendance_reuses_the_event_cache_without_per_user_attendance_or_event_selects(): void
    {
        $training = Training::factory()->create();
        $users = User::factory()->count(2)->create();

        foreach ($users as $user) {
            Attendance::withoutEvents(fn () => Attendance::create([
                'user_id' => $user->id,
                'attendable_id' => $training->id,
                'attendable_type' => Training::class,
                'planned_status' => 'pending',
                'actual_status' => null,
            ]));
        }

        $eventAttendances = Attendance::query()
            ->where('attendable_id', $training->id)
            ->where('attendable_type', Training::class)
            ->get()
            ->keyBy('user_id');
        $queries = [];

        DB::listen(function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $seeder = new class extends AttendanceMigrationSeeder
        {
            public function updateStatus($user, $event, string $status, int $recordedAt, $eventAttendances): void
            {
                $this->updateActualStatus($user, $event, $status, $recordedAt, $eventAttendances);
            }
        };

        foreach ($users as $user) {
            $seeder->updateStatus($user, $training, 'attended', 1_700_000_000, $eventAttendances);
        }

        $selects = collect($queries)->filter(fn (string $sql): bool => str_starts_with(ltrim($sql), 'select'));

        $this->assertFalse($selects->contains(fn (string $sql): bool => str_contains($sql, 'attendances')));
        $this->assertFalse($selects->contains(fn (string $sql): bool => str_contains($sql, 'trainings')));

        foreach ($eventAttendances as $attendance) {
            $this->assertSame('attended', $attendance->actual_status);
            $this->assertSame(
                Carbon::createFromTimestamp(1_700_000_000)->toDateTimeString(),
                $attendance->metadata['legacy_recorded_at']
            );
            $this->assertTrue($attendance->is_mismatch);
        }
    }

    public function test_actual_attendance_adds_a_new_record_to_the_reused_event_cache(): void
    {
        $training = Training::factory()->create();
        $user = User::factory()->create();
        $eventAttendances = collect();

        $seeder = new class extends AttendanceMigrationSeeder
        {
            public function updateStatus($user, $event, string $status, $eventAttendances): void
            {
                $this->updateActualStatus($user, $event, $status, null, $eventAttendances);
            }
        };

        $seeder->updateStatus($user, $training, 'excused', $eventAttendances);
        $seeder->updateStatus($user, $training, 'absent', $eventAttendances);

        $this->assertCount(1, $eventAttendances);
        $this->assertDatabaseCount('attendances', 1);
        $this->assertSame('absent', $eventAttendances->get($user->id)->fresh()->actual_status);
    }

    public function test_actual_attendance_reads_legacy_records_in_bounded_batches(): void
    {
        $originalConnection = config('database.connections.old_mysql');

        config(['database.connections.old_mysql' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge('old_mysql');

        try {
            $training = Training::factory()->create([
                'metadata' => ['legacy_z_id' => 42],
            ]);

            Schema::connection('old_mysql')->create('web_realna_dochazka', function ($table): void {
                $table->increments('id');
                $table->integer('zap_id');
                $table->string('dochazka')->nullable();
                $table->string('nebili')->nullable();
                $table->string('omluveno')->nullable();
                $table->string('pokuta_zrusena')->nullable();
                $table->integer('datum')->nullable();
            });

            foreach (array_chunk(range(1, 1001), 250) as $ids) {
                DB::connection('old_mysql')->table('web_realna_dochazka')->insert(array_map(fn (int $id): array => [
                    'id' => $id,
                    'zap_id' => 42,
                    'dochazka' => '',
                    'nebili' => '',
                    'omluveno' => '',
                    'pokuta_zrusena' => '',
                    'datum' => null,
                ], $ids));
            }

            $queries = [];
            DB::connection('old_mysql')->listen(function ($query) use (&$queries): void {
                $queries[] = strtolower($query->sql);
            });

            $progressBar = new ProgressBar(new NullOutput, 1001);

            $output = \Mockery::mock(OutputStyle::class);
            $output->shouldReceive('createProgressBar')->once()->with(1001)->andReturn($progressBar);

            $command = \Mockery::mock(Command::class);
            $command->shouldReceive('info')->atLeast()->once();
            $command->shouldReceive('getOutput')->once()->andReturn($output);

            $seeder = new class extends AttendanceMigrationSeeder
            {
                public function migrate($usersById, $usersByName, $matches, $trainings, $clubEvents, $platiciToRid): void
                {
                    $this->migrateActualAttendance(null, $usersById, $usersByName, $matches, $trainings, $clubEvents, $platiciToRid);
                }
            };
            $seeder->setCommand($command);
            $seeder->migrate(collect(), collect(), collect(), collect([42 => $training]), collect(), collect());

            $legacySelects = collect($queries)
                ->filter(fn (string $sql): bool => str_contains($sql, 'from "web_realna_dochazka"') && ! str_contains($sql, 'count('));

            $this->assertCount(2, $legacySelects);
            $this->assertTrue($legacySelects->every(fn (string $sql): bool => str_contains($sql, 'limit 1000')));
        } finally {
            DB::purge('old_mysql');
            config(['database.connections.old_mysql' => $originalConnection]);
        }
    }
}
