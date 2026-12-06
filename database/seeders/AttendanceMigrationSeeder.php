<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\BasketballMatch;
use App\Models\ClubEvent;
use App\Models\Training;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AttendanceMigrationSeeder extends Seeder
{
    private const LEGACY_ACTUAL_ATTENDANCE_CHUNK_SIZE = 1000;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $oldDb = config('database.old_database');
        if (! $oldDb) {
            $this->command->error('Databáze pro migraci nebyla nalezena (DB_DATABASE_OLD ani DB_DATABASE).');

            return;
        }

        $isFresh = config('app.seed_fresh', false);

        if ($isFresh) {
            $this->command->warn('Režim FRESH: Mažu existující docházku...');
            Schema::disableForeignKeyConstraints();
            Attendance::truncate();
            Schema::enableForeignKeyConstraints();
        }

        $this->command->info('Načítám data o docházce ze staré DB...');

        try {
            // 1. Mapování uživatelů
            $users = User::all();

            $usersById = $users->mapWithKeys(function ($user) {
                $legacyId = $user->metadata['legacy_r_id'] ?? null;

                return $legacyId ? [$legacyId => $user] : [];
            });

            $usersByName = $users->keyBy('name');

            // 2. Mapování událostí
            $matches = BasketballMatch::all()->mapWithKeys(function ($match) {
                $legacyId = $match->metadata['legacy_z_id'] ?? null;

                return $legacyId ? [(int) $legacyId => $match] : [];
            });

            $trainings = Training::all()->mapWithKeys(function ($training) {
                $legacyId = $training->metadata['legacy_z_id'] ?? null;

                return $legacyId ? [(int) $legacyId => $training] : [];
            });

            $clubEvents = ClubEvent::all()->mapWithKeys(function ($event) {
                $legacyId = $event->metadata['legacy_z_id'] ?? null;

                return $legacyId ? [(int) $legacyId => $event] : [];
            });

            // 2.5 Mapování plátců (pro reálnou docházku)
            $platiciToRid = DB::connection('old_mysql')->table('web_platici')
                ->select('id', 'r_id')
                ->get()
                ->pluck('r_id', 'id');

            // 3. Migrace docházky (tabulka dochazka)
            $this->migrateRsvp($oldDb, $usersById, $matches, $trainings, $clubEvents);

            // 4. Migrace reality (tabulka web_realna_dochazka)
            $this->migrateActualAttendance($oldDb, $usersById, $usersByName, $matches, $trainings, $clubEvents, $platiciToRid);

            $this->command->info('Migrace docházky dokončena.');

        } catch (\Exception $e) {
            $this->command->error('Chyba při migraci docházky: '.$e->getMessage());
            $this->command->error($e->getTraceAsString());
        }
    }

    protected function migrateRsvp($oldDb, $usersById, $matches, $trainings, $clubEvents)
    {
        $this->command->info('Migruji docházku (plánovanou)...');
        $query = DB::connection('old_mysql')->table('dochazka');
        $total = $query->count();

        $bar = $this->command->getOutput()->createProgressBar($total);
        $bar->start();

        DB::connection('old_mysql')->disableQueryLog();

        $query->orderBy('id')->chunk(1000, function ($rsvps) use ($usersById, $matches, $trainings, $clubEvents, $bar) {
            $batch = [];
            $now = now();

            foreach ($rsvps as $rsvp) {
                $user = $usersById->get($rsvp->r_id);
                if (! $user) {
                    $bar->advance();

                    continue;
                }

                $event = $matches->get($rsvp->id_zap) ?: ($trainings->get($rsvp->id_zap) ?: $clubEvents->get($rsvp->id_zap));
                if (! $event) {
                    $bar->advance();

                    continue;
                }

                $plannedStatus = match ($rsvp->dochazka) {
                    '1', 'ucast', 'ano' => 'confirmed',
                    '0', 'omluva', 'ne', 'omluven' => 'declined',
                    default => 'pending',
                };

                $batch[] = [
                    'user_id' => $user->id,
                    'attendable_id' => $event->id,
                    'attendable_type' => get_class($event),
                    'planned_status' => $plannedStatus,
                    'actual_status' => null,
                    'is_mismatch' => false, // Zatím nevíme realitu
                    'note' => $rsvp->dochazka === 'omluven' ? 'Omluven ze starého systému' : null,
                    'internal_note' => null,
                    'responded_at' => Carbon::parse($rsvp->na),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $bar->advance();
            }

            if (! empty($batch)) {
                try {
                    DB::table('attendances')->upsert(
                        $batch,
                        ['user_id', 'attendable_id', 'attendable_type'],
                        ['planned_status', 'note', 'responded_at', 'updated_at']
                    );
                } catch (\Exception $e) {
                    $this->command->error('Chyba při upsertu dávky: '.$e->getMessage());
                }
            }

            unset($batch);
            gc_collect_cycles();
        });

        $bar->finish();
        $this->command->info('');
    }

    protected function migrateActualAttendance($oldDb, $usersById, $usersByName, $matches, $trainings, $clubEvents, $platiciToRid)
    {
        $this->command->info('Migruji reálnou docházku (zápisy trenéra)...');
        $query = DB::connection('old_mysql')->table('web_realna_dochazka');

        $bar = $this->command->getOutput()->createProgressBar((clone $query)->count());
        $bar->start();

        DB::connection('old_mysql')->disableQueryLog();

        $query->chunkById(self::LEGACY_ACTUAL_ATTENDANCE_CHUNK_SIZE, function (Collection $actualRecords) use ($usersById, $usersByName, $matches, $trainings, $clubEvents, $platiciToRid, $bar): void {
            // Keš je záměrně omezená na jednu dávku. Opakované zápisy k téže
            // události tak nenačítají docházku znovu, aniž by import držel
            // v paměti data všech událostí z celé staré databáze.
            $attendancesByEvent = [];

            foreach ($actualRecords as $actual) {
                $event = $matches->get($actual->zap_id) ?: ($trainings->get($actual->zap_id) ?: $clubEvents->get($actual->zap_id));
                if (! $event) {
                    $bar->advance();

                    continue;
                }

                $eventKey = get_class($event).':'.$event->getKey();
                $eventAttendances = $attendancesByEvent[$eventKey] ??= Attendance::query()
                    ->where('attendable_id', $event->getKey())
                    ->where('attendable_type', get_class($event))
                    ->get()
                    ->keyBy('user_id');

                // A. Přítomní (podle ID z web_platici)
                $platiciIds = array_filter(explode('-', $actual->dochazka));
                foreach ($platiciIds as $pId) {
                    $rId = $platiciToRid->get($pId);
                    if ($rId && ($user = $usersById->get($rId))) {
                        $this->updateActualStatus($user, $event, 'attended', $actual->datum, $eventAttendances);
                    }
                }

                // A2. Přítomní (pokud jsou ve staré DB uloženi jako 1 v poli ucast nebo podobně - ošetření různých formátů)
                // Poznámka: Zadání zmiňuje ucast -> 1. Pokud je to v jiné tabulce, je to už ošetřeno v docházce výše.
                // Zde v realné docházce jsou ID plátců v pomlčkovém seznamu.

                // B. Nepřítomní bez omluvy (podle jména)
                $absentNames = array_filter(explode('-', $actual->nebili));
                foreach ($absentNames as $name) {
                    if ($user = $usersByName->get(trim($name))) {
                        $this->updateActualStatus($user, $event, 'absent', $actual->datum, $eventAttendances);
                    }
                }

                // C. Omluvení (podle jména)
                $excusedNames = array_filter(explode('-', ($actual->omluveno ?? '').'-'.($actual->pokuta_zrusena ?? '')));
                foreach ($excusedNames as $name) {
                    if ($user = $usersByName->get(trim($name))) {
                        $this->updateActualStatus($user, $event, 'excused', $actual->datum, $eventAttendances);
                    }
                }

                $bar->advance();
            }
        });

        $bar->finish();
        $this->command->info('');
    }

    protected function updateActualStatus($user, $event, $status, $recordedAt, Collection $eventAttendances): void
    {
        $attendance = $eventAttendances->get($user->id);

        if ($attendance) {
            // The caller has already resolved this exact event. Reusing the relation
            // avoids another morph lookup from Attendance::shouldTrackAttendance().
            $attendance->setRelation('attendable', $event);
            $attendance->actual_status = $status;
            if ($recordedAt) {
                $metadata = $attendance->metadata ?? [];
                $metadata['legacy_recorded_at'] = Carbon::createFromTimestamp($recordedAt)->toDateTimeString();
                $attendance->metadata = $metadata;
            }
            // is_mismatch se spočítá automaticky v booted() metodě při save()
            $attendance->save();
        } else {
            $attendance = new Attendance([
                'user_id' => $user->id,
                'attendable_id' => $event->id,
                'attendable_type' => get_class($event),
                'planned_status' => 'pending',
                'actual_status' => $status,
                'metadata' => $recordedAt ? [
                    'legacy_recorded_at' => Carbon::createFromTimestamp($recordedAt)->toDateTimeString(),
                ] : null,
            ]);
            $attendance->setRelation('attendable', $event);
            $attendance->save();

            $eventAttendances->put($user->id, $attendance);
        }
    }
}
