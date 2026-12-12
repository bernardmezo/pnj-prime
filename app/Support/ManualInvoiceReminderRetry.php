<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\ManualInvoiceReminder;
use Illuminate\Contracts\Database\ModelIdentifier;
use Illuminate\Database\Connection;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

final class ManualInvoiceReminderRetry
{
    /** Requeue one failed channel without recreating its deadline snapshot. */
    public function retry(Connection $db, DatabaseQueue $queue, string $queueConnection, string $failedTable, string $uuid): void
    {
        if (! Str::isUuid($uuid) || $queue->getDatabase() !== $db || $db->getDriverName() !== 'pgsql') {
            throw new LogicException('A UUID and a PostgreSQL database queue on the failed-job connection are required.');
        }

        $db->transaction(function () use ($db, $queue, $queueConnection, $failedTable, $uuid): void {
            $failed = $db->table($failedTable)->where('uuid', $uuid)->lockForUpdate()->first();
            if (! $failed || $failed->connection !== $queueConnection || ! is_string($failed->queue) || $failed->queue === '' || ! self::isReminderPayload($failed->payload)) {
                throw new RuntimeException('Failed job not found or not a supported manual invoice reminder.');
            }
            $queue->pushRaw($failed->payload, $failed->queue);
            if ($db->table($failedTable)->where('uuid', $uuid)->delete() !== 1) {
                throw new RuntimeException('Failed job could not be removed.');
            }
        });
    }

    /** Inspect as inert incomplete objects: never instantiate classes from a stored payload. */
    public static function isReminderPayload(string $payload): bool
    {
        try {
            if (strlen($payload) > 65536) {
                return false;
            }
            $data = json_decode($payload, true, 32, JSON_THROW_ON_ERROR);
            if (! is_array($data) || ($data['displayName'] ?? null) !== ManualInvoiceReminder::class
                || ($data['job'] ?? null) !== 'Illuminate\\Queue\\CallQueuedHandler@call'
                || ($data['data']['commandName'] ?? null) !== SendQueuedNotifications::class
                || ! is_string($data['data']['command'] ?? null)
                || ($data['retryUntil'] ?? null) !== null || isset($data['attempts'])
                || array_key_exists('illuminate:log:context', $data)) {
                return false;
            }
            $command = $data['data']['command'];
            $job = @unserialize($command, ['allowed_classes' => false, 'max_depth' => 16]);
            if (serialize($job) !== $command || ! self::objectIs($job, SendQueuedNotifications::class)) {
                return false;
            }
            $j = (array) $job;
            if (! self::keysAre($j, ['__PHP_Incomplete_Class_Name', 'notifiables', 'notification', 'channels', 'afterCommit'])
                || $j['afterCommit'] !== false || ! in_array($j['channels'], [['mail'], ['database']], true)
                || ! self::modelIdentifier($j['notifiables'], User::class, true)
                || ! self::objectIs($j['notification'], ManualInvoiceReminder::class)) {
                return false;
            }
            $n = (array) $j['notification'];
            $deadline = "\0".ManualInvoiceReminder::class."\0deadline";

            return self::keysAre($n, ['__PHP_Incomplete_Class_Name', $deadline, 'invoice', 'id', 'afterCommit'])
                && is_string($n[$deadline]) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z\z/D', $n[$deadline]) === 1
                && is_string($n['id']) && Str::isUuid($n['id']) && $n['afterCommit'] === false
                && self::modelIdentifier($n['invoice'], Invoice::class, false);
        } catch (Throwable) {
            return false;
        }
    }

    private static function objectIs(mixed $value, string $class): bool
    {
        return $value instanceof \__PHP_Incomplete_Class && ((array) $value)['__PHP_Incomplete_Class_Name'] === $class;
    }

    private static function keysAre(array $value, array $keys): bool
    {
        sort($keys);
        $actual = array_keys($value);
        sort($actual);

        return $actual === $keys;
    }

    private static function modelIdentifier(mixed $value, string $class, bool $collection): bool
    {
        if (! self::objectIs($value, ModelIdentifier::class)) {
            return false;
        }
        $v = (array) $value;
        if (! self::keysAre($v, ['__PHP_Incomplete_Class_Name', 'class', 'id', 'relations', 'connection', 'collectionClass'])
            || $v['class'] !== $class || $v['relations'] !== [] || $v['connection'] !== null || $v['collectionClass'] !== null) {
            return false;
        }
        $id = $collection && is_array($v['id']) && array_keys($v['id']) === [0] ? $v['id'][0] : ($collection ? null : $v['id']);

        return (is_int($id) && $id > 0) || (is_string($id) && preg_match('/\A[1-9][0-9]*\z/D', $id) === 1);
    }
}
