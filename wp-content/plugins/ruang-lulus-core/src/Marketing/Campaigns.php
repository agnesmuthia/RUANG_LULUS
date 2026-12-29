<?php

declare(strict_types=1);

namespace RuangLulus\Core\Marketing;

use DateTimeImmutable;
use DateTimeZone;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Time;

/** Iklan yang dipasang pemilik situs, dengan jumlah kunjungan, pendaftaran, biaya, dan pembelian yang datang darinya. */
final class Campaigns
{
    /** Bentuk kode di tautan iklan. */
    public const string CODE = '/^[a-z0-9-]{3,40}$/';

    /** Dibaca di setiap halaman, jadi disimpan sebagai pengaturan yang selalu termuat. */
    private const string HAS_ANY = 'rl_has_campaigns';

    public static function exist(): bool
    {
        return (bool) get_option(self::HAS_ANY, false);
    }

    /** @return list<object> Yang terbaru lebih dulu. */
    public static function all(): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC', Table::Campaigns->name()));
    }

    public static function find(int $id): ?object
    {
        global $wpdb;

        return $id <= 0 ? null : $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Table::Campaigns->name(), $id));
    }

    public static function findByCode(string $code): ?object
    {
        global $wpdb;

        return preg_match(self::CODE, $code) !== 1 ? null : $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE code = %s', Table::Campaigns->name(), $code));
    }

    public static function create(string $name, Channel $channel, string $landing): object
    {
        global $wpdb;

        $base = trim(substr($channel->value . '-' . sanitize_title($name), 0, 34), '-');
        $code = $base;

        // Dua iklan boleh bernama sama, kodenya tetap berbeda.
        for ($number = 2; self::findByCode($code) !== null; $number++) {
            $code = "{$base}-{$number}";
        }

        $wpdb->insert(Table::Campaigns->name(), [
            'code' => $code, 'name' => $name, 'channel' => $channel->value, 'landing' => $landing, 'created_at' => Time::now(),
        ]);
        // Dibaca sebelum menyimpan pengaturan, karena itu juga mengganti insert_id.
        $id = (int) $wpdb->insert_id;
        self::remember();

        return self::find($id) ?? throw new \RuntimeException('Iklan belum tersimpan. Coba lagi.');
    }

    /** Iklan yang sudah menghasilkan pesanan tidak dihapus, supaya catatan uangnya tetap utuh. */
    public static function delete(int $id): bool
    {
        global $wpdb;

        if ((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE campaign_id = %d', Table::Orders->name(), $id)) > 0) {
            return false;
        }

        $wpdb->delete(Table::CampaignDays->name(), ['campaign_id' => $id]);
        $isDeleted = $wpdb->delete(Table::Campaigns->name(), ['id' => $id]) === 1;
        self::remember();

        return $isDeleted;
    }

    /** Tautan yang ditempel di iklan. */
    public static function link(object $campaign): string
    {
        $channel = Channel::tryFrom($campaign->channel) ?? Channel::Other;

        return add_query_arg([
            'utm_source' => $channel->value,
            'utm_medium' => $channel->medium(),
            'utm_campaign' => $campaign->code,
        ], $campaign->landing);
    }

    public static function countVisit(int $id): void
    {
        self::add($id, 'visits');
    }

    public static function countSignup(int $id): void
    {
        self::add($id, 'signups');
    }

    /** Mengisi tanggal yang sama lagi menggantikan angkanya, jadi salah ketik mudah diperbaiki. */
    public static function saveSpend(int $id, string $day, int $amount): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (campaign_id, day, spend) VALUES (%d, %s, %d) ON DUPLICATE KEY UPDATE spend = VALUES(spend)',
            Table::CampaignDays->name(),
            $id,
            $day,
            $amount,
        ));
    }

    /** @return list<object> Catatan biaya terakhir, untuk diperiksa ulang. */
    public static function spendLog(int $limit = 10): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT d.day, d.spend, c.name FROM %i d JOIN %i c ON c.id = d.campaign_id WHERE d.spend > 0 ORDER BY d.day DESC, c.id DESC LIMIT %d',
            Table::CampaignDays->name(),
            Table::Campaigns->name(),
            $limit,
        ));
    }

    /**
     * Hasil setiap iklan. Hanya pesanan lunas yang dihitung sebagai uang masuk.
     *
     * @param int $days Jumlah hari terakhir termasuk hari ini, 0 berarti sejak awal.
     * @return array<int, CampaignResult> Kuncinya id iklan. Kunci 0 berisi pembelian yang tidak berasal dari iklan.
     */
    public static function results(int $days): array
    {
        global $wpdb;

        $start = $days === 0 ? new DateTimeImmutable('2000-01-01', wp_timezone()) : current_datetime()->setTime(0, 0)->modify('-' . ($days - 1) . ' days');
        $counted = $wpdb->get_results($wpdb->prepare(
            'SELECT campaign_id, SUM(visits) visits, SUM(signups) signups, SUM(spend) spend FROM %i WHERE day >= %s GROUP BY campaign_id',
            Table::CampaignDays->name(),
            $start->format('Y-m-d'),
        ), OBJECT_K);
        $paid = $wpdb->get_results($wpdb->prepare(
            "SELECT campaign_id, COUNT(*) orders, SUM(amount) revenue FROM %i WHERE status = 'paid' AND decided_at >= %s GROUP BY campaign_id",
            Table::Orders->name(),
            $start->setTimezone(new DateTimeZone('UTC'))->format(Time::DB_FORMAT),
        ), OBJECT_K);
        $empty = (object) ['spend' => 0, 'visits' => 0, 'signups' => 0, 'orders' => 0, 'revenue' => 0];
        $results = [];

        foreach ([0, ...array_map(static fn (object $campaign): int => (int) $campaign->id, self::all())] as $id) {
            $results[$id] = CampaignResult::fromRow((object) [...(array) $empty, ...(array) ($counted[$id] ?? []), ...(array) ($paid[$id] ?? [])]);
        }

        return $results;
    }

    /** @param 'visits'|'signups' $column */
    private static function add(int $id, string $column): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (campaign_id, day, %i) VALUES (%d, %s, 1) ON DUPLICATE KEY UPDATE %i = %i + 1',
            Table::CampaignDays->name(),
            $column,
            $id,
            current_datetime()->format('Y-m-d'),
            $column,
            $column,
        ));
    }

    private static function remember(): void
    {
        update_option(self::HAS_ANY, self::all() === [] ? 0 : 1);
        // Halaman yang sudah disimpan cache hosting belum memuat pencatat kunjungannya.
        do_action('litespeed_purge_all');
    }
}
