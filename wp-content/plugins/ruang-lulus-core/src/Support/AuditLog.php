<?php

declare(strict_types=1);

namespace RuangLulus\Core\Support;

use RuangLulus\Core\Database\Table;

/** Catatan tindakan penting. Jangan memasukkan nama, email, atau kata sandi ke $detail. */
final class AuditLog
{
    public static function record(string $action, string $objectType = '', int $objectId = 0, string $detail = ''): void
    {
        global $wpdb;

        $wpdb->insert(Table::AuditLog->name(), [
            'actor_id' => get_current_user_id(),
            'action' => $action,
            'object_type' => $objectType,
            'object_id' => $objectId,
            'detail' => mb_substr($detail, 0, 500),
            'created_at' => Time::now(),
        ]);
    }

    /** @return list<object> */
    public static function latest(int $limit = 8): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i ORDER BY id DESC LIMIT %d',
            Table::AuditLog->name(),
            $limit,
        ));
    }
}
