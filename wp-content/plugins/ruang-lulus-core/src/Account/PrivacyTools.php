<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Assistant\UsageLog;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Learning\Bookmarks;
use RuangLulus\Core\Learning\StudentStats;
use RuangLulus\Core\Contact\MessageKind;
use RuangLulus\Core\Growth\Newsletter;
use RuangLulus\Core\Contact\MessageRepository;
use RuangLulus\Core\Marketing\Attribution;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Payments\OrderStatus;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Rewards\Badge;
use RuangLulus\Core\Rewards\Badges;
use RuangLulus\Core\Rewards\Experience;
use RuangLulus\Core\Rewards\Leaderboard;
use RuangLulus\Core\Store\Library;
use RuangLulus\Core\Support\Time;

/** Melengkapi menu Tools > Export/Erase Personal Data bawaan WordPress dengan data plugin ini. */
final class PrivacyTools
{
    public static function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', static function (array $exporters): array {
            $exporters['ruang-lulus'] = [
                'exporter_friendly_name' => 'RUANG LULUS',
                'callback' => self::export(...),
            ];

            return $exporters;
        });

        add_filter('wp_privacy_personal_data_erasers', static function (array $erasers): array {
            $erasers['ruang-lulus'] = [
                'eraser_friendly_name' => 'RUANG LULUS',
                'callback' => self::erase(...),
            ];

            return $erasers;
        });
    }

    /** @return list<array<string, mixed>> */
    private static function newsletter(string $email): array
    {
        $row = Newsletter::find($email);

        return $row === null ? [] : [[
            'group_id' => 'ruang-lulus-newsletter',
            'group_label' => 'Newsletter',
            'item_id' => "kabar-{$row->id}",
            'data' => [['name' => 'Email', 'value' => $row->email], ['name' => 'Status', 'value' => $row->status === 'active' ? 'Berlangganan' : 'Belum dikonfirmasi']],
        ]];
    }

    /** @return array{data: list<array<string, mixed>>, done: bool} */
    private static function export(string $email): array
    {
        $user = get_user_by('email', $email);

        if (! $user) {
            return ['data' => [...self::newsletter($email), ...self::messages($email)], 'done' => true];
        }

        $targets = array_map(static fn (Category $target): string => $target->name, Profile::targets($user->ID));

        return [
            'data' => [[
                'group_id' => 'ruang-lulus',
                'group_label' => 'RUANG LULUS',
                'item_id' => "siswa-{$user->ID}",
                'data' => [
                    ['name' => 'Tanggal lahir', 'value' => (string) get_user_meta($user->ID, 'rl_birth_date', true)],
                    ['name' => 'Status akun', 'value' => AccountStatus::of($user->ID)->label()],
                    ['name' => 'Email wali', 'value' => (string) GuardianConsents::find($user->ID)?->guardian_email],
                    ['name' => 'Target ujian', 'value' => implode(', ', $targets)],
                    ['name' => 'Asal iklan', 'value' => Attribution::originOf($user->ID)],
                    ['name' => 'Target harian', 'value' => Profile::dailyGoal($user->ID) . ' soal'],
                ],
            ], ...self::attempts($user->ID), ...self::entitlements($user->ID), ...self::orders($user->ID), ...self::ebooks($user->ID), ...self::bookmarks($user->ID), ...self::rewards($user->ID), ...self::newsletter($email), ...self::messages($email)],
            'done' => true,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function attempts(int $userId): array
    {
        return array_map(static fn (object $attempt): array => [
            'group_id' => 'ruang-lulus-latihan',
            'group_label' => 'Riwayat simulasi dan latihan',
            'item_id' => "pengerjaan-{$attempt->id}",
            'data' => [
                ['name' => 'Judul', 'value' => $attempt->title ?? 'Latihan ' . (Catalog::find((int) $attempt->term_id)->name ?? '')],
                ['name' => 'Selesai', 'value' => Time::show($attempt->submitted_at, 'j F Y, H.i')],
                ['name' => 'Nilai', 'value' => (int) $attempt->percent . '%'],
            ],
        ], StudentStats::recentAttempts($userId, PHP_INT_MAX));
    }

    /** @return list<array<string, mixed>> */
    private static function entitlements(int $userId): array
    {
        return array_map(static fn (object $access): array => [
            'group_id' => 'ruang-lulus-akses',
            'group_label' => 'Riwayat membership',
            'item_id' => "akses-{$access->id}",
            'data' => [
                ['name' => 'Tingkat', 'value' => Tier::from((int) $access->tier)->label()],
                ['name' => 'Mulai', 'value' => Time::show($access->starts_at, 'j F Y')],
                ['name' => 'Berakhir', 'value' => Time::show($access->revoked_at ?? $access->ends_at, 'j F Y')],
            ],
        ], Entitlements::forUser($userId));
    }

    /** @return list<array<string, mixed>> */
    private static function orders(int $userId): array
    {
        return array_map(static fn (object $order): array => [
            'group_id' => 'ruang-lulus-pesanan',
            'group_label' => 'Pesanan',
            'item_id' => "pesanan-{$order->id}",
            'data' => [
                ['name' => 'Nomor pesanan', 'value' => $order->code],
                ['name' => 'Isi', 'value' => OrderRepository::title($order)],
                ['name' => 'Jumlah', 'value' => Plan::rupiah((int) $order->amount)],
                ['name' => 'Nama pengirim', 'value' => $order->payer_name],
                ['name' => 'Status', 'value' => OrderStatus::from($order->status)->label()],
                ['name' => 'Dibuat', 'value' => Time::show($order->created_at, 'j F Y, H.i')],
            ],
        ], OrderRepository::forUser($userId, 1000));
    }

    /** @return list<array<string, mixed>> */
    private static function ebooks(int $userId): array
    {
        return array_map(static fn (object $item): array => [
            'group_id' => 'ruang-lulus-ebook',
            'group_label' => 'E-book',
            'item_id' => "ebook-{$item->ebook->id}",
            'data' => [
                ['name' => 'Judul', 'value' => $item->ebook->title],
                ['name' => 'Didapat', 'value' => Time::show($item->created_at, 'j F Y')],
            ],
        ], Library::ownedBy($userId));
    }

    /** @return list<array<string, mixed>> */
    private static function bookmarks(int $userId): array
    {
        $ids = Bookmarks::ids($userId);

        return $ids === [] ? [] : [[
            'group_id' => 'ruang-lulus-tersimpan',
            'group_label' => 'Soal tersimpan',
            'item_id' => "tersimpan-{$userId}",
            'data' => [['name' => 'Kode soal', 'value' => implode(', ', array_column(QuestionRepository::findMany($ids), 'code'))]],
        ]];
    }

    /** @return list<array<string, mixed>> */
    private static function rewards(int $userId): array
    {
        return [[
            'group_id' => 'ruang-lulus-pencapaian',
            'group_label' => 'Pencapaian',
            'item_id' => "pencapaian-{$userId}",
            'data' => [
                ['name' => 'Total XP', 'value' => (string) Experience::total($userId)],
                ['name' => 'Lencana', 'value' => implode(', ', array_filter(array_map(static fn (string $code): ?string => Badge::tryFrom($code)?->label(), array_keys(Badges::owned($userId)))))],
                ['name' => 'Nama samaran di papan peringkat', 'value' => Leaderboard::alias($userId) ?: 'Tidak ikut'],
                ['name' => 'Pertanyaan ke asisten belajar', 'value' => UsageLog::countFor($userId) . ' kali. Isinya tidak disimpan.'],
            ],
        ]];
    }

    /** @return list<array<string, mixed>> Pesan bisa dikirim tanpa akun, jadi dicari lewat emailnya. */
    private static function messages(string $email): array
    {
        return array_map(static fn (object $message): array => [
            'group_id' => 'ruang-lulus-pesan',
            'group_label' => 'Pesan ke pengembang',
            'item_id' => "pesan-{$message->id}",
            'data' => [
                ['name' => 'Perihal', 'value' => MessageKind::tryFrom($message->kind)?->label() ?? ''],
                ['name' => 'Pesan', 'value' => $message->message],
                ['name' => 'Dikirim', 'value' => Time::show($message->created_at, 'j F Y, H.i')],
            ],
        ], MessageRepository::byEmail($email));
    }

    /** @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool} */
    private static function erase(string $email): array
    {
        $user = get_user_by('email', $email);
        $isStudent = $user && in_array(Roles::STUDENT, $user->roles, true);

        $messages = MessageRepository::deleteByEmail($email);
        $isSubscriber = Newsletter::remove($email);

        if ($isStudent) {
            Registration::delete($user->ID);
        }

        return [
            'items_removed' => $isStudent || $isSubscriber || $messages > 0,
            'items_retained' => false,
            'messages' => [],
            'done' => true,
        ];
    }
}
