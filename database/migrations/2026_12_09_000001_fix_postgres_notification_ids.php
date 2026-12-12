<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function (): void {
            DB::statement('LOCK TABLE notifications IN ACCESS EXCLUSIVE MODE');
            $type = DB::scalar("SELECT format_type(a.atttypid, a.atttypmod) FROM pg_attribute a WHERE a.attrelid = 'notifications'::regclass AND a.attname = 'id' AND NOT a.attisdropped");
            if (in_array($type, ['text', 'character varying', 'uuid'], true)) {
                return;
            }
            if ($type !== 'bigint') {
                throw new RuntimeException('Unsupported notifications id type; refusing conversion.');
            }
            $references = DB::scalar("SELECT count(*) FROM pg_constraint WHERE contype = 'f' AND confrelid = 'notifications'::regclass AND (SELECT attnum FROM pg_attribute WHERE attrelid = confrelid AND attname = 'id') = ANY(confkey)");
            if ($references) {
                throw new RuntimeException('Foreign keys reference notifications.id; refusing unsafe conversion.');
            }
            DB::statement('ALTER TABLE notifications ALTER COLUMN id DROP DEFAULT');
            DB::statement('ALTER TABLE notifications ALTER COLUMN id TYPE text USING id::text');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Notification UUIDs cannot be safely converted back to bigint.');
    }
};
