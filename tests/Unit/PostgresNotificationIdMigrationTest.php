<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PostgresNotificationIdMigrationTest extends TestCase
{
    public function test_referencing_foreign_key_aborts_without_changing_existing_data(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires isolated PostgreSQL.');
        }
        $this->assertStringStartsWith('pnj_notif_disposable_', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        try {
            DB::statement('CREATE TABLE notifications (id bigserial PRIMARY KEY, data text NOT NULL)');
            DB::statement('CREATE TABLE notification_refs (notification_id bigint REFERENCES notifications(id))');
            DB::statement("INSERT INTO notifications (id, data) VALUES (42, 'preserve')");
            DB::statement('INSERT INTO notification_refs VALUES (42)');
            $migration = require database_path('migrations/2026_12_09_000001_fix_postgres_notification_ids.php');
            try {
                $migration->up();
                $this->fail('Expected migration to refuse referencing foreign keys.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('Foreign keys reference', $exception->getMessage());
            }
            $this->assertSame('bigint', DB::scalar("SELECT format_type(atttypid, atttypmod) FROM pg_attribute WHERE attrelid = 'notifications'::regclass AND attname = 'id'"));
            $this->assertSame('preserve', DB::table('notifications')->where('id', 42)->value('data'));
            $this->assertSame(1, DB::table('notification_refs')->count());
        } finally {
            DB::rollBack();
        }
    }

    public function test_legacy_ids_and_indexes_survive_and_uuid_inserts_work(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires isolated PostgreSQL.');
        }
        $this->assertStringStartsWith('pnj_notif_disposable_', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        try {
            DB::statement('CREATE TABLE notifications (id bigserial PRIMARY KEY, data text NOT NULL)');
            DB::statement('CREATE INDEX notifications_data_idx ON notifications(data)');
            DB::statement("INSERT INTO notifications (id, data) VALUES (42, 'preserve')");
            $migration = require database_path('migrations/2026_12_09_000001_fix_postgres_notification_ids.php');
            $migration->up();
            $this->assertSame('42', DB::table('notifications')->where('data', 'preserve')->value('id'));
            $id = (string) Str::uuid();
            DB::table('notifications')->insert(['id' => $id, 'data' => 'new']);
            $this->assertSame($id, DB::table('notifications')->where('data', 'new')->value('id'));
            $this->assertSame(2, DB::table('notifications')->count());
            $this->assertNotNull(DB::selectOne("SELECT 1 FROM pg_indexes WHERE tablename = 'notifications' AND indexname = 'notifications_data_idx'"));
        } finally {
            DB::rollBack();
        }
    }
}
